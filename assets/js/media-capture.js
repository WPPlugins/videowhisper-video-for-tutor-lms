/* global jQuery, wp, VideoWhisperRecorder, vwvtlMediaCapture */
( function( $, settings ) {
	'use strict';

	if ( ! settings || ! window.wp || ! wp.media || ! window.VideoWhisperRecorder ) {
		return;
	}

	var captureMode = 'vwvtl-capture';
	var lastFrame = null;
	var nextContext = 'media';
	var activeQuizActionTarget = null;

	/* Tutor can load its translation catalog with a lazy Course Builder chunk. */
	function tutorUploadVideoLabel() {
		return wp.i18n && 'function' === typeof wp.i18n.__ ? wp.i18n.__( 'Upload Video', 'tutor' ) : 'Upload Video';
	}

	function escapeHtml( value ) {
		return $( '<div />' ).text( value || '' ).html();
	}

	function captureIcon( mode ) {
		if ( 'audio' === mode ) {
			return 'dashicons-microphone';
		}
		if ( 'screen' === mode || 'screen-microphone' === mode || 'screenshot' === mode ) {
			return 'dashicons-desktop';
		}
		return 'dashicons-camera';
	}

	function captureAttachmentId( result ) {
		var metadata = result && result.metadata ? result.metadata : {};
		var attachment = metadata.attachment || {};
		var serverMediaId = result && result.serverMediaId ? String( result.serverMediaId ).split( '.', 1 )[ 0 ] : 0;
		return parseInt( metadata.attachmentId || attachment.id || serverMediaId, 10 ) || 0;
	}

	function currentCourseId() {
		var parameters = new URLSearchParams( window.location.search );
		return parseInt( parameters.get( 'course_id' ), 10 ) || parseInt( settings.courseId, 10 ) || 0;
	}

	function modesForContext( context ) {
		if ( 'thumbnail' === context || 'image' === context ) {
			return [ 'photo', 'screenshot' ];
		}
		if ( 'video' === context ) {
			return [ 'video', 'screen-microphone' ];
		}
		return Object.keys( settings.modes || {} );
	}

	function isCurriculumRoute() {
		return /#\/curriculum(?:$|[/?])/.test( window.location.hash );
	}

	function isIntegrationEnabledForContext( context ) {
		if ( 'quiz' === context ) {
			return Boolean( settings.quizIntegration );
		}

		return isCurriculumRoute() ? Boolean( settings.lessonIntegration ) : Boolean( settings.courseIntegration );
	}

	function selectCapturedAttachment( frame, result ) {
		var attachmentId = captureAttachmentId( result );
		var context = frame.vwvtlCaptureContext || 'media';
		if ( ! attachmentId ) {
			return;
		}

		wp.media.attachment( attachmentId ).fetch().always( function() {
			var attachment = wp.media.attachment( attachmentId );
			if ( 'quiz' === context && insertCapturedAttachmentInQuizDescription( frame, attachment, context ) ) {
				return;
			}
			if ( 'media' === context && insertCapturedAttachmentInDescription( frame, attachment, context ) ) {
				return;
			}
			selectAttachmentInFrame( frame, attachment, context, result );
		} );
	}

	function captureDurationSeconds( result ) {
		var metadata = result && result.metadata ? result.metadata : {};
		var candidates = [ result && result.durationSeconds, metadata.durationSeconds, metadata.attachment && metadata.attachment.durationSeconds ];
		var index;
		var duration;
		for ( index = 0; index < candidates.length; index += 1 ) {
			duration = Number( candidates[ index ] );
			if ( Number.isFinite( duration ) && duration > 0 ) {
				return duration;
			}
		}
		return 0;
	}

	function setTutorInputValue( input, value ) {
		var setter = Object.getOwnPropertyDescriptor( window.HTMLInputElement.prototype, 'value' );
		if ( ! setter || ! setter.set ) {
			return;
		}
		setter.set.call( input, String( value ) );
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}

	function setTutorVideoDuration( seconds ) {
		var safeSeconds = Number.isFinite( Number( seconds ) ) && Number( seconds ) > 0 ? Math.round( Number( seconds ) ) : 0;
		var hours = Math.floor( safeSeconds / 3600 );
		var minutes = Math.floor( ( safeSeconds % 3600 ) / 60 );
		var remainingSeconds = safeSeconds % 60;
		var values = {
			'duration.hour': hours,
			'duration.minute': minutes,
			'duration.second': remainingSeconds
		};

		$( 'input[name="duration.hour"], input[name="duration.minute"], input[name="duration.second"]' ).each( function() {
			setTutorInputValue( this, values[ this.name ] );
		} );
	}

	function applyTutorCapturedVideoDuration( result, context ) {
		var duration;
		if ( 'video' !== context ) {
			return;
		}
		duration = captureDurationSeconds( result );
		/* Tutor reads the selected WebM asynchronously; keep the measured value authoritative. */
		[ 0, 80, 300, 900, 2000, 4000 ].forEach( function( delay ) {
			window.setTimeout( function() {
				setTutorVideoDuration( duration );
			}, delay );
		} );
	}

	function insertCapturedAttachmentInDescription( frame, attachment, context ) {
		var state = frame.state && frame.state();
		var display;
		if ( ! state || ! state.display || ! wp.media.editor || ! wp.media.editor.send || 'function' !== typeof wp.media.editor.send.attachment || 'function' !== typeof wp.media.editor.insert ) {
			return false;
		}

		display = state.display( attachment ).toJSON();
		wp.media.editor.send.attachment( display, attachment.toJSON() ).done( function( html ) {
			wp.media.editor.insert( html );
			syncTutorDescriptionEditor();
			if ( frame.close ) {
				frame.close();
			}
			showCourseMediaStatus( context, attachment.id );
		} ).fail( function() {
			selectAttachmentInFrame( frame, attachment, context );
		} );

		return true;
	}

	function quizDescriptionEditor( editorId ) {
		var editor = window.tinymce && window.tinymce.get && editorId ? window.tinymce.get( editorId ) : null;
		return editor && ( 'function' !== typeof editor.isHidden || ! editor.isHidden() ) ? editor : null;
	}

	function quizDescriptionTarget( fieldId ) {
		var editor = quizDescriptionEditor( fieldId );
		var field = fieldId ? document.getElementById( fieldId ) : null;
		if ( editor ) {
			return { editor: editor };
		}
		return field && 'TEXTAREA' === field.tagName ? { field: field } : null;
	}

	function quizAttachmentData( attachment ) {
		return attachment && attachment.toJSON ? attachment.toJSON() : ( attachment && attachment.attributes ? attachment.attributes : {} );
	}

	function quizCaptureMarkup( attachment ) {
		var data = quizAttachmentData( attachment );
		var attachmentId = parseInt( data.id, 10 ) || 0;
		var url = escapeHtml( data.url || '' );
		var title = escapeHtml( data.title || data.filename || settings.quizCaptureLabel );
		var mime = String( data.mime || data.mime_type || '' );
		var media = '<a href="' + url + '">' + title + '</a>';

		if ( /^image\//.test( mime ) ) {
			media = '<img src="' + url + '" alt="' + title + '" />';
		} else if ( /^audio\//.test( mime ) ) {
			media = '<audio controls src="' + url + '"></audio>';
		} else if ( /^video\//.test( mime ) ) {
			media = '<video controls src="' + url + '"></video>';
		}

		return '<figure class="vwvtl-quiz-capture" data-vwvtl-capture-id="' + attachmentId + '">' + media + '</figure>';
	}

	function updateQuizDescriptionEditor( target, content ) {
		var body;
		var setter;
		if ( ! target ) {
			return false;
		}

		if ( target.editor ) {
			target.editor.setContent( content );
			target.editor.save();
			target.editor.fire( 'input' );
			target.editor.fire( 'change' );
			body = target.editor.getBody ? target.editor.getBody() : null;
			if ( body ) {
				body.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				body.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
			return true;
		}

		setter = Object.getOwnPropertyDescriptor( window.HTMLTextAreaElement.prototype, 'value' );
		if ( ! target.field || ! setter || ! setter.set ) {
			return false;
		}
		setter.set.call( target.field, content );
		target.field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		target.field.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		return true;
	}

	function quizDescriptionContent( target ) {
		if ( target && target.editor && target.editor.getContent ) {
			return target.editor.getContent();
		}
		return target && target.field ? target.field.value : '';
	}

	function removeQuizCaptureMarkup( content, attachmentId ) {
		var holder = document.createElement( 'div' );
		holder.innerHTML = content || '';
		$( holder ).find( '[data-vwvtl-capture-id="' + attachmentId + '"]' ).remove();
		return holder.innerHTML;
	}

	function quizCapturePreviewMarkup( attachment ) {
		var data = quizAttachmentData( attachment );
		var url = escapeHtml( data.url || '' );
		var title = escapeHtml( data.title || data.filename || settings.quizCaptureLabel );
		var mime = String( data.mime || data.mime_type || '' );
		if ( /^image\//.test( mime ) ) {
			return '<img src="' + url + '" alt="' + title + '" />';
		}
		if ( /^audio\//.test( mime ) ) {
			return '<audio controls src="' + url + '"></audio>';
		}
		if ( /^video\//.test( mime ) ) {
			return '<video controls src="' + url + '"></video>';
		}
		return '<a href="' + url + '" target="_blank" rel="noopener noreferrer">' + title + '</a>';
	}

	function showQuizCapturePreview( actionTarget, editorId, attachment ) {
		var id = 'vwvtl-tutor-overlay-quiz-question-preview';
		var card = $( '#' + id );
		var target = actionTarget && $.contains( document, actionTarget ) ? $( actionTarget ) : quizDescriptionActionTarget();
		var data = quizAttachmentData( attachment );
		var attachmentId = parseInt( data.id, 10 ) || 0;

		if ( ! target.length || ! attachmentId ) {
			return;
		}
		if ( ! card.length ) {
			card = $( '<aside class="vwvtl-quiz-capture-preview" aria-live="polite"></aside>' ).attr( 'id', id );
			$( document.body ).append( card );
		}
		card.empty()
			.append( $( '<strong></strong>' ).text( settings.quizCaptureLabel ) )
			.append( $( '<div class="vwvtl-quiz-capture-preview__media"></div>' ).html( quizCapturePreviewMarkup( attachment ) ) );
		var actions = $( '<div class="vwvtl-quiz-capture-preview__actions"></div>' );
		var replace = $( '<button type="button" class="button button-secondary"></button>' ).text( settings.replaceCaptureLabel );
		var remove = $( '<button type="button" class="button-link-delete"></button>' ).text( 'Remove Capture' );
		replace.data( 'vwvtl-quiz-editor-id', editorId ).data( 'vwvtl-quiz-attachment-id', attachmentId ).on( 'click', function( event ) {
			event.preventDefault();
			openQuizCapturePicker( $( this ) );
		} );
		remove.data( 'vwvtl-quiz-editor-id', editorId ).data( 'vwvtl-quiz-attachment-id', attachmentId ).on( 'click', function( event ) {
			var descriptionTarget;
			event.preventDefault();
			descriptionTarget = quizDescriptionTarget( $( this ).data( 'vwvtl-quiz-editor-id' ) );
			if ( descriptionTarget ) {
				updateQuizDescriptionEditor( descriptionTarget, removeQuizCaptureMarkup( quizDescriptionContent( descriptionTarget ), attachmentId ) );
			}
			card.remove();
		} );
		card.append( actions.append( replace, remove ) );
		positionTutorOverlay( card, target, 'below' );
	}

	function insertCapturedAttachmentInQuizDescription( frame, attachment, context ) {
		var descriptionTarget = quizDescriptionTarget( frame.vwvtlQuizEditorId );
		var content;
		var replacementId = parseInt( frame.vwvtlQuizReplaceAttachmentId, 10 ) || 0;
		if ( ! descriptionTarget ) {
			return false;
		}

		content = quizDescriptionContent( descriptionTarget );
		if ( replacementId ) {
			content = removeQuizCaptureMarkup( content, replacementId );
		}
		if ( ! updateQuizDescriptionEditor( descriptionTarget, content + quizCaptureMarkup( attachment ) ) ) {
			return false;
		}
		showQuizCapturePreview( frame.vwvtlQuizActionTarget, frame.vwvtlQuizEditorId, attachment );
		if ( frame.close ) {
			frame.close();
		}
		showCourseMediaStatus( context, attachment.id );
		return true;
	}

	/**
	 * Tutor Course Builder keeps the description in React state and only updates
	 * that state after TinyMCE emits a change event. WordPress's media helper
	 * inserts the generated markup, but does not emit that event itself.
	 *
	 * @return void
	 */
	function syncTutorDescriptionEditor() {
		var editorId = wp.media.editor.activeEditor || window.wpActiveEditor;
		var editor = window.tinymce && window.tinymce.get ? window.tinymce.get( editorId ) : null;

		if ( ! editor ) {
			return;
		}

		editor.save();
		editor.fire( 'change' );
	}

	function selectAttachmentInFrame( frame, attachment, context, result ) {
		var state = frame.state && frame.state();
		var selection = state && state.get ? state.get( 'selection' ) : null;
		if ( selection ) {
			selection.reset( [ attachment ] );
			selection.trigger( 'selection:toggle', selection );
		}
		if ( frame.content && frame.content.mode ) {
			frame.content.mode( 'browse' );
		}
		window.setTimeout( function() {
			var primaryAction = frame.$( '.media-frame-toolbar .media-button-select' ).not( '[disabled]' ).first();
			if ( primaryAction.length ) {
				primaryAction.trigger( 'click' );
				applyTutorCapturedVideoDuration( result, context );
				showCourseMediaStatus( context, attachment.id );
				return;
			}

			frame.trigger( 'select' );
			if ( frame.close ) {
				frame.close();
			}
			applyTutorCapturedVideoDuration( result, context );
			showCourseMediaStatus( context, attachment.id );
		}, 0 );
	}

	function mediaContextLabel( context ) {
		if ( 'thumbnail' === context ) {
			return 'Featured Image';
		}
		if ( 'video' === context ) {
			return 'Intro Video';
		}
		if ( 'replacement' === context ) {
			return 'Video media';
		}
		if ( 'image' === context ) {
			return 'Lesson Image';
		}
		if ( 'quiz' === context ) {
			return 'Quiz question description';
		}
		return 'Description';
	}

	function showCourseMediaStatus( context, attachmentId ) {
		var notice = $( '#vwvtl-course-media-status' );
		var previewUrl = settings.previewUrl || '';
		var message = 'Media captured and selected for ' + mediaContextLabel( context ) + '.';

		if ( ! notice.length ) {
			notice = $( '<div id="vwvtl-course-media-status" class="vwvtl-course-media-status" role="status" aria-live="polite"></div>' );
			$( document.body ).append( notice );
		}

		notice.empty().append( $( '<strong></strong>' ).text( message + ' ' ) );
		notice.append( document.createTextNode( 'quiz' === context ? 'Review the description, click Tutor’s Ok button, then save the quiz.' : 'Update the course, then preview it as a learner.' ) );
		if ( previewUrl ) {
			notice.append( $( '<a target="_blank" rel="noopener noreferrer"></a>' ).attr( 'href', previewUrl ).text( ' Preview as learner' ) );
		}
		notice.attr( 'data-attachment-id', attachmentId );
		window.setTimeout( function() {
			notice.fadeOut( 250, function() {
				$( this ).remove();
			} );
		}, 12000 );
	}

	function hasExistingCapture( frame ) {
		if ( frame.vwvtlMediaCaptureInstalled || frame.vwCaptureInstalled ) {
			return true;
		}
		return Boolean( frame.router && frame.router.get && ( frame.router.get( captureMode ) || frame.router.get( 'vw-capture' ) ) );
	}

	var CaptureView = wp.media.View.extend( {
		className: 'vwvtl-media-capture',

		events: {
			'click [data-vwvtl-capture-mode]': 'startCapture'
		},

		initialize: function( options ) {
			this.controller = options.controller;
			this.recorder = null;
		},

		render: function() {
			var context = this.controller.vwvtlCaptureContext || 'media';
			var choices = '';
			modesForContext( context ).forEach( function( mode ) {
				if ( ! settings.modes[ mode ] ) {
					return;
				}
				choices += '<button type="button" class="button button-secondary vwvtl-media-capture__choice" data-vwvtl-capture-mode="' + escapeHtml( mode ) + '">';
				choices += '<span class="dashicons ' + captureIcon( mode ) + '" aria-hidden="true"></span>' + escapeHtml( settings.modes[ mode ] ) + '</button>';
			} );

			this.$el.html(
				'<div class="vwvtl-media-capture__picker">' +
				'<h2>' + escapeHtml( settings.captureTitle ) + '</h2>' +
				'<p>' + escapeHtml( settings.chooseFormat ) + '</p>' +
				'<div class="vwvtl-media-capture__choices">' + choices + '</div></div>' +
				'<div class="vwvtl-media-capture__recorder" aria-live="polite"></div>'
			);
			return this;
		},

		startCapture: function( event ) {
			event.preventDefault();
			var mode = $( event.currentTarget ).data( 'vwvtl-capture-mode' );
			var target = this.$( '.vwvtl-media-capture__recorder' ).empty().get( 0 );
			var view = this;
			var completed = false;
			this.$( '.vwvtl-media-capture__picker' ).prop( 'hidden', true );
			this.$el.addClass( 'vwvtl-media-capture--capturing' );
			var onCaptured = function( result ) {
				if ( completed || ! captureAttachmentId( result ) ) {
					return;
				}
				completed = true;
				selectCapturedAttachment( view.controller, result );
			};
			var config = {
				target: target,
				mode: mode,
				renderMode: 'container',
				ui: {
					theme: settings.skin || 'light',
					title: settings.recorderTitle || 'VideoWhisper Capture',
					skipPreparation: ! settings.showIntro
				},
				limits: {
					maxBytes: parseInt( settings.maxBytes, 10 ) || undefined
				},
				upload: {
					enabled: true,
					endpoint: settings.endpoint,
					deleteEndpoint: settings.deleteEndpoint,
					fieldName: 'media',
					csrfToken: settings.nonce,
					ownerToken: settings.ownerToken,
					headers: {
						'X-WP-Nonce': settings.nonce
					},
					metadata: {
						integration: 'videowhisper-video-for-tutor-lms',
						courseId: currentCourseId(),
						captureContext: view.controller.vwvtlCaptureContext || 'media'
					}
				},
				completion: {
					mode: 'stay-open'
				},
				callbacks: {
					onSaved: onCaptured
				}
			};

			if ( ! target || ! mode ) {
				return;
			}
			if ( this.recorder && this.recorder.unmount ) {
				this.recorder.unmount();
			}
			$( target ).off( 'videowhisper-recorder:saved.vwvtlMediaCapture' ).on( 'videowhisper-recorder:saved.vwvtlMediaCapture', function( captureEvent ) {
				onCaptured( captureEvent.originalEvent ? captureEvent.originalEvent.detail : captureEvent.detail );
			} );
			this.recorder = window.VideoWhisperRecorder.mount( config );
		},

		remove: function() {
			if ( this.recorder && this.recorder.unmount ) {
				this.recorder.unmount();
			}
			return wp.media.View.prototype.remove.apply( this, arguments );
		}
	} );

	function enhanceFrame( frame, context ) {
		if ( ! frame ) {
			return null;
		}
		if ( ! isIntegrationEnabledForContext( context || nextContext ) ) {
			return frame;
		}

		lastFrame = frame;
		frame.vwvtlCaptureContext = context || frame.vwvtlCaptureContext || nextContext || 'media';
		if ( frame.vwvtlMediaCaptureInstalled || hasExistingCapture( frame ) ) {
			return frame;
		}

		frame.vwvtlMediaCaptureInstalled = true;
		frame.on( 'router:render:browse', function( router ) {
			router.set( {
				'vwvtl-capture': {
					text: settings.captureTitle,
					priority: 30
				}
			} );
		} );
		frame.on( 'content:create:' + captureMode, function( content ) {
			content.view = new CaptureView( { controller: frame } );
		} );
		frame.on( 'content:deactivate:' + captureMode, function() {
			var view = frame.content.get();
			if ( view && view.remove ) {
				view.remove();
			}
		} );

		if ( frame.router && frame.router.mode ) {
			frame.router.render( frame.router.mode() || 'browse' );
		}
		return frame;
	}

	function activateExistingCaptureTab() {
		var captureTab = $( '#wp-media-modal [role="tab"]' ).filter( function() {
			var text = $( this ).text().trim();
			return 'Capture Media' === text || settings.captureTitle === text;
		} ).first();
		if ( captureTab.length ) {
			/*
			 * Tutor listens for a browser click on its tab. jQuery's synthetic
			 * trigger can select the router state before that listener renders the
			 * content view, leaving a selected but empty panel.
			 */
			captureTab.get( 0 ).click();
			return true;
		}
		return false;
	}

	function capturePickerIsRendered() {
		return $( '#wp-media-modal .vwvtl-media-capture__choices' ).length > 0;
	}

	function activateCapture( frame, context ) {
		frame = enhanceFrame( frame, context );
		if ( ! frame ) {
			return activateExistingCaptureTab();
		}

		/*
		 * Let WordPress's media-frame tab handler create and render the view. A
		 * direct content.mode() call can select the tab while its content region
		 * is still being initialised, leaving an empty panel until the user clicks
		 * the title again.
		 */
		if ( activateExistingCaptureTab() ) {
			return true;
		}

		if ( hasExistingCapture( frame ) ) {
			if ( frame.content && frame.content.mode ) {
				frame.content.mode( 'vw-capture' );
			}
			return true;
		}

		return false;
	}

	function activateCaptureWhenReady( context, attempts ) {
		var frame = lastFrame;
		if ( ! frame || ! $( '#wp-media-modal' ).length ) {
			if ( attempts > 0 ) {
				window.setTimeout( function() {
					activateCaptureWhenReady( context, attempts - 1 );
				}, 50 );
			}
			return;
		}

		if ( capturePickerIsRendered() ) {
			return;
		}

		activateCapture( frame, context );
		if ( ! capturePickerIsRendered() && attempts > 0 ) {
			window.setTimeout( function() {
				activateCaptureWhenReady( context, attempts - 1 );
			}, 50 );
		}
	}

	function wrapMediaFactory() {
		var originalMedia = wp.media;
		var property;
		if ( 'function' !== typeof originalMedia || originalMedia.vwvtlMediaCaptureWrapped ) {
			return;
		}

		function mediaFactory() {
			var frame = originalMedia.apply( this, arguments );
			return enhanceFrame( frame, nextContext );
		}

		for ( property in originalMedia ) {
			if ( Object.prototype.hasOwnProperty.call( originalMedia, property ) ) {
				mediaFactory[ property ] = originalMedia[ property ];
			}
		}
		mediaFactory.vwvtlMediaCaptureWrapped = true;
		wp.media = mediaFactory;
	}

	function openNativePicker( trigger, context ) {
		if ( ! isIntegrationEnabledForContext( context ) ) {
			return;
		}
		nextContext = context;
		/*
		 * Tutor's React upload controls need a browser-native click. A jQuery
		 * trigger opens neither Tutor's picker nor its state update in Curriculum.
		 */
		if ( trigger.length && trigger.get( 0 ) ) {
			trigger.get( 0 ).click();
		}
		activateCaptureWhenReady( context, 30 );
	}

	function addMediaShortcut( trigger, className, label, context ) {
		if ( ! trigger.length || trigger.siblings( '.' + className ).length ) {
			return;
		}

		var button = $( '<button type="button" class="button ' + className + '" aria-haspopup="dialog"><span class="dashicons dashicons-camera" aria-hidden="true"></span></button>' );
		button.append( document.createTextNode( ' ' + label ) );
		button.on( 'click', function( event ) {
			event.preventDefault();
			openNativePicker( trigger, context );
		} );
		trigger.after( button );
	}

	function openQuizCapturePicker( button ) {
		var frame;
		if ( ! isIntegrationEnabledForContext( 'quiz' ) ) {
			return;
		}
		nextContext = 'quiz';
		frame = wp.media( {
			title: settings.quizCaptureLabel,
			button: {
				text: settings.useCapturedMedia
			},
			multiple: false
		} );
		/* Bind this media frame to the exact question editor, never TinyMCE's global active editor. */
		frame.vwvtlQuizEditorId = button.data( 'vwvtl-quiz-editor-id' ) || '';
		frame.vwvtlQuizActionTarget = button.data( 'vwvtl-quiz-action-target' ) || null;
		frame.vwvtlQuizReplaceAttachmentId = parseInt( button.data( 'vwvtl-quiz-attachment-id' ), 10 ) || 0;
		enhanceFrame( frame, 'quiz' );
		frame.open();
		lastFrame = frame;
		activateCaptureWhenReady( 'quiz', 30 );
	}

	function quizDescriptionInputForTarget( target ) {
		return target.parent().find( 'textarea[name$=".question_description"], textarea[name="question_description"], textarea.wp-editor-area' ).first();
	}

	function isQuizDescriptionActionTarget( target ) {
		var buttons = target.find( 'button' );
		return target.is( ':visible' ) && 'Cancel' === buttons.first().text().trim() && 'Ok' === buttons.last().text().trim() && quizDescriptionInputForTarget( target ).length > 0;
	}

	function quizDescriptionActionTargetFor( element ) {
		var target = $( element ).closest( '[data-action-buttons]' );
		var questionEditor;
		if ( isQuizDescriptionActionTarget( target ) ) {
			return target;
		}

		questionEditor = $( element ).closest( '[aria-hidden="false"]' );
		target = questionEditor.find( '[data-action-buttons]' ).filter( function() {
			return isQuizDescriptionActionTarget( $( this ) );
		} ).last();
		return target;
	}

	function quizDescriptionActionTarget() {
		var targets = $( '[data-action-buttons]' ).filter( function() {
			return isQuizDescriptionActionTarget( $( this ) );
		} );
		var activeTarget = activeQuizActionTarget && $.contains( document, activeQuizActionTarget ) ? $( activeQuizActionTarget ) : $();
		var focusedTarget = quizDescriptionActionTargetFor( document.activeElement );

		if ( focusedTarget.length ) {
			return focusedTarget;
		}
		if ( activeTarget.length && activeTarget.is( targets.last() ) && isQuizDescriptionActionTarget( activeTarget ) ) {
			return activeTarget;
		}
		/* When a question opens without receiving focus, Tutor appends its action
		 * row after earlier open questions. The final visible row is that editor. */
		return targets.last();
	}

	function quizDescriptionEditorId( target ) {
		var input = quizDescriptionInputForTarget( target );
		if ( ! input.length ) {
			input = target.closest( '[class]' ).find( 'textarea[name$=".question_description"], textarea[name="question_description"], textarea.wp-editor-area' ).first();
		}
		return input.attr( 'id' ) || '';
	}

	function syncQuizCaptureControl() {
		var id = 'vwvtl-tutor-overlay-quiz-question';
		var button = $( '#' + id );
		var preview = $( '#vwvtl-tutor-overlay-quiz-question-preview' );
		var target = quizDescriptionActionTarget();
		var styleButton;
		var editorId;

		if ( ! settings.quizIntegration || ! target.length ) {
			button.remove();
			preview.remove();
			return;
		}

		styleButton = target.find( 'button' ).last();
		if ( ! button.length ) {
			button = $( '<button type="button" aria-haspopup="dialog"></button>' )
				.attr( 'id', id )
				.attr( 'aria-label', settings.quizCaptureLabel )
				.attr( 'title', settings.quizCaptureLabel )
				.addClass( styleButton.attr( 'class' ) || 'button button-secondary' )
				.addClass( 'vwvtl-tutor-overlay vwvtl-capture-quiz-button' )
				.append( $( '<span class="dashicons dashicons-camera" aria-hidden="true"></span>' ) )
				.append( document.createTextNode( ' ' + settings.quizCaptureLabel ) );
			button.on( 'click', function( event ) {
				event.preventDefault();
				event.stopPropagation();
				openQuizCapturePicker( $( this ) );
			} );
			$( document.body ).append( button );
		}

		editorId = quizDescriptionEditorId( target );
		button.data( 'vwvtl-quiz-editor-id', editorId );
		button.data( 'vwvtl-quiz-action-target', target.get( 0 ) );
		/* Tutor's action row spans the question editor but aligns Cancel/Ok at its
		 * right edge. Put Capture in the row's unused left side, inside the same
		 * title/description column rather than in the neighbouring question list. */
		positionTutorOverlay( button, target, 'inside-start' );
		if ( preview.length ) {
			positionTutorOverlay( preview, target, 'below' );
		}
	}

	/* Tutor's empty HTML5 video field is a vertical action stack. Add our own
	 * button without wrapping, moving or removing any React-owned children. */
	function syncTutorVideoShortcut( trigger ) {
		var button = $( '#vwvtl-tutor-overlay-video' );
		if ( button.length && ( ! trigger.length || button.prev().get( 0 ) !== trigger.get( 0 ) ) ) {
			button.parent().removeClass( 'vwvtl-video-capture-field' );
			button.remove();
			button = $();
		}
		if ( ! trigger.length ) {
			return;
		}

		trigger.parent().addClass( 'vwvtl-video-capture-field' );
		if ( ! button.length ) {
			button = $( '<button type="button" aria-haspopup="dialog"></button>' )
				.attr( 'id', 'vwvtl-tutor-overlay-video' )
				.addClass( trigger.attr( 'class' ) || 'button' )
				.addClass( 'vwvtl-capture-video-button' )
				.append( '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="2" y="6" width="13" height="12" rx="2"/><path d="M15 10l6-3v10l-6-3z"/></svg>' )
				.append( $( '<span></span>' ).text( settings.captureVideoLabel ) );
			if ( trigger.attr( 'data-size' ) ) {
				button.attr( 'data-size', trigger.attr( 'data-size' ) );
			}
			button.on( 'click', function( event ) {
				event.preventDefault();
				event.stopPropagation();
				openNativePicker( trigger, 'video' );
			} );
			trigger.after( button );
		}
		button.prop( 'disabled', trigger.prop( 'disabled' ) );
	}

	/* Image replacement and question actions sit over their native previews.
	 * Keep these positioned controls outside Tutor's React-owned action stacks. */
	function syncTutorOverlay( key, trigger, className, label, context, placement, anchor, offset, styleTrigger ) {
		var id = 'vwvtl-tutor-overlay-' + key;
		var button = $( '#' + id );
		var labelElement;
		anchor = anchor && anchor.length ? anchor : trigger;
		styleTrigger = styleTrigger && styleTrigger.length ? styleTrigger : trigger;
		offset = offset || 0;
		if ( ! trigger.length ) {
			button.remove();
			return button;
		}

		if ( ! button.length ) {
			labelElement = styleTrigger.children().first();
			button = $( '<button type="button" aria-haspopup="dialog"></button>' )
				.attr( 'id', id )
				.addClass( styleTrigger.attr( 'class' ) || '' )
				.addClass( 'vwvtl-tutor-overlay ' + className );
			if ( styleTrigger.attr( 'data-size' ) ) {
				button.attr( 'data-size', styleTrigger.attr( 'data-size' ) );
			}
			/* Clone Tutor's icon wrapper so capture matches its native control. */
			labelElement = labelElement.clone();
			labelElement.contents().filter( function() {
				return 3 === this.nodeType;
			} ).remove();
			labelElement.append( document.createTextNode( label ) );
			button.append( labelElement );
			button.on( 'click', function( event ) {
				event.preventDefault();
				event.stopPropagation();
				openTutorOverlayPicker( $( this ), context );
			} );
			$( document.body ).append( button );
		}

		button.data( 'vwvtl-trigger', trigger.get( 0 ) );
		positionTutorOverlay( button, anchor, placement, offset );
		return button;
	}

	/* Refresh a trigger that Tutor React may have replaced after an overlay rendered. */
	function openTutorOverlayPicker( button, context ) {
		var trigger = $( button.data( 'vwvtl-trigger' ) );
		if ( trigger.length && $.contains( document, trigger.get( 0 ) ) ) {
			openNativePicker( trigger, context );
			return;
		}

		installTutorShortcuts();
		trigger = $( button.data( 'vwvtl-trigger' ) );
		if ( trigger.length && $.contains( document, trigger.get( 0 ) ) ) {
			openNativePicker( trigger, context );
		}
	}

	/*
	 * Tutor fades native image actions in only while their image is hovered.
	 * The capture action must stay outside the React tree, but follows that same
	 * state so it never masks or replaces Tutor's own controls.
	 */
	function bindTutorHoverOverlay( button, trigger ) {
		var hoverButtons = trigger.closest( '[data-hover-buttons-wrapper]' );
		var hoverHost = hoverButtons.length ? hoverButtons.parent() : trigger.parent();
		var namespace = '.vwvtl-' + button.attr( 'id' );
		var hideTimer;

		if ( ! button.length || ! hoverHost.length ) {
			return;
		}

		function show() {
			window.clearTimeout( hideTimer );
			button.addClass( 'vwvtl-tutor-overlay--visible' );
		}

		function hide() {
			hideTimer = window.setTimeout( function() {
				if ( ! button.is( ':hover' ) && ! hoverHost.is( ':hover' ) ) {
					button.removeClass( 'vwvtl-tutor-overlay--visible' );
				}
			}, 80 );
		}

		button.addClass( 'vwvtl-tutor-overlay--hover-only' );
		hoverHost.off( 'mouseenter' + namespace + ' mouseleave' + namespace + ' focusin' + namespace + ' focusout' + namespace )
			.on( 'mouseenter' + namespace + ' focusin' + namespace, show )
			.on( 'mouseleave' + namespace + ' focusout' + namespace, hide );
		button.off( 'mouseenter' + namespace + ' mouseleave' + namespace + ' focusin' + namespace + ' focusout' + namespace )
			.on( 'mouseenter' + namespace + ' focusin' + namespace, show )
			.on( 'mouseleave' + namespace + ' focusout' + namespace, hide );
	}

	function positionTutorOverlay( button, trigger, placement, offset ) {
		var rect = trigger.get( 0 ).getBoundingClientRect();
		var width = button.outerWidth();
		var height = button.outerHeight();
		var left = rect.right + 8;
		var top = rect.top + ( rect.height - height ) / 2;

		if ( 'before' === placement ) {
			left = rect.left - width - 8 - offset;
		}
		if ( 'above' === placement ) {
			left = rect.left + ( rect.width - width ) / 2;
			top = rect.top - height - 8 - offset;
		}
		if ( 'below' === placement ) {
			left = rect.left + ( rect.width - width ) / 2;
			top = rect.bottom + 8 + offset;
		}
		if ( 'below-start' === placement ) {
			left = rect.left;
			top = rect.bottom + 8 + offset;
		}
		if ( 'inside-start' === placement ) {
			left = rect.left;
		}

		button.css( {
			left: Math.max( 8, left + window.scrollX ) + 'px',
			top: Math.max( 8, top + window.scrollY ) + 'px'
		} );
	}

	function installTutorShortcuts() {
		var curriculum = isCurriculumRoute();
		var enabled = curriculum ? settings.lessonIntegration : settings.courseIntegration;
		if ( ! enabled ) {
			syncTutorVideoShortcut( $() );
			$( '.vwvtl-capture-media-button, #vwvtl-tutor-overlay-thumbnail, #vwvtl-tutor-overlay-image, #vwvtl-tutor-overlay-replace-featured-image, #vwvtl-tutor-overlay-replace-intro-thumbnail' ).remove();
			syncQuizCaptureControl();
			return;
		}

		addMediaShortcut( $( 'button.insert-media.add_media' ).first(), 'vwvtl-capture-media-button', settings.captureButtonLabel, 'media' );

		/* Upload Thumbnail opens WordPress's enhanced Media dialog, including the
		 * Media Capture tab. A second empty-state button only crowds Tutor's file
		 * type/size hint; retain Replace Capture once an image is selected. */
		$( '#vwvtl-tutor-overlay-thumbnail' ).remove();

		var videoLabel = tutorUploadVideoLabel();
		var videoButton = $( 'button[data-cy="upload-media"]:visible' ).filter( function() {
			return $( this ).text().trim() === videoLabel;
		} ).last();
		syncTutorVideoShortcut( videoButton );

		var imageButton = $( 'button[data-cy="upload-media"]' ).filter( function() {
			return 'Upload Image' === $( this ).text().trim();
		} ).first();
		syncTutorOverlay( 'image', imageButton, 'vwvtl-capture-image-button', settings.captureImageLabel, 'image', 'below' );

		var featuredImagePreview = $( '[data-cy="media-preview"]' ).filter( function() {
			return 'Replace Image' === $( this ).find( 'button[data-cy="replace-media"]' ).text().trim();
		} ).first();
		var replaceImageButton = featuredImagePreview.find( 'button[data-cy="replace-media"]' ).first();
		var clearImageButton = featuredImagePreview.find( 'button[data-cy="clear-media"]' ).first();
		/*
		 * Tutor renders image actions in a centered vertical stack. Shift only its
		 * native Remove action so the React-safe capture overlay occupies the
		 * middle slot: Replace Image, Replace Capture, Remove.
		 */
		clearImageButton.addClass( 'vwvtl-tutor-native-remove--with-capture' );
		/* Tutor's replacement-button class applies a 16 px vertical transform. */
		var replaceFeaturedImageCapture = syncTutorOverlay( 'replace-featured-image', replaceImageButton, 'vwvtl-replace-capture-button', settings.replaceCaptureLabel, 'thumbnail', 'below', replaceImageButton, -16 );
		bindTutorHoverOverlay( replaceFeaturedImageCapture, replaceImageButton );

		var introVideoPreview = $( '[data-cy="media-preview"]' ).filter( function() {
			return $( this ).find( 'button[data-cy="remove-video"]' ).length > 0;
		} ).first();
		var replaceVideoThumbnailButton = introVideoPreview.find( 'button[data-cy="replace-media"]' ).filter( function() {
			return 'Replace Thumbnail' === $( this ).text().trim();
		} ).first();

		/* Tutor exposes only a thumbnail-labelled replacement trigger here. Do not
		 * assume the teacher wants an image-only capture; offer all local modes. */
		var replaceIntroThumbnailCapture = syncTutorOverlay( 'replace-intro-thumbnail', replaceVideoThumbnailButton, 'vwvtl-replace-capture-button', settings.replaceCaptureLabel, 'replacement', 'below' );
		bindTutorHoverOverlay( replaceIntroThumbnailCapture, replaceVideoThumbnailButton );

		/* Clean up controls from earlier versions that obscured Tutor's actions. */
		$( '#vwvtl-tutor-overlay-replace-thumbnail, #vwvtl-tutor-overlay-replace-intro-video' ).remove();

		removeInvalidTutorVideoDuration();
		syncQuizCaptureControl();
	}

	var tutorShortcutSyncQueued = false;

	function scheduleTutorShortcuts() {
		if ( tutorShortcutSyncQueued ) {
			return;
		}

		tutorShortcutSyncQueued = true;
		window.requestAnimationFrame( function() {
			tutorShortcutSyncQueued = false;
			installTutorShortcuts();
			normalizeTutorVideoDurationInputs();
		} );
	}

	/* Tutor copies an unindexed WebM duration into controlled lesson inputs. */
	function normalizeTutorVideoDurationInputs() {
		$( 'input[name="duration.hour"], input[name="duration.minute"], input[name="duration.second"]' ).each( function() {
			var input = this;
			var value = String( input.value || '' );
			var parsed = Number( value );
			if ( ! /Infinity|NaN/i.test( value ) && Number.isFinite( parsed ) ) {
				return;
			}
			setTutorInputValue( input, '0' );
		} );
	}

	/**
	 * MediaRecorder WebM files can lack indexed duration metadata. Tutor then
	 * renders its own calculated duration as "Infinityh NaNm NaNs". New uploads
	 * receive the recorder's measured duration on the server; hide only this
	 * malformed legacy value when Tutor has already rendered it.
	 *
	 * @return void
	 */
	function removeInvalidTutorVideoDuration() {
		$( '[data-cy="media-preview"]' ).filter( function() {
			return $( this ).find( 'button[data-cy="remove-video"]' ).length > 0;
		} ).find( 'div, span' ).filter( function() {
			var value = $( this ).text().trim();
			return 0 === $( this ).children().length && /Infinity|NaN/.test( value );
		} ).css( 'display', 'none' );
	}

	wrapMediaFactory();
	$( function() {
		installTutorShortcuts();
		new MutationObserver( scheduleTutorShortcuts ).observe( document.body, { childList: true, subtree: true } );
		$( window ).on( 'resize.vwvtlMediaCapture scroll.vwvtlMediaCapture', scheduleTutorShortcuts );
		/* Tutor scrolls its Course Builder container while document.body is locked. */
		window.addEventListener( 'scroll', scheduleTutorShortcuts, true );
		$( document ).on( 'click', 'button.insert-media.add_media', function() {
			nextContext = 'media';
			window.setTimeout( function() {
				enhanceFrame( lastFrame, 'media' );
			}, 0 );
		} );
		$( document ).on( 'click', 'button[data-cy="upload-media"]', function() {
			var label = $( this ).text().trim();
			if ( 'Upload Thumbnail' === label ) {
				nextContext = 'thumbnail';
			}
			if ( tutorUploadVideoLabel() === label ) {
				nextContext = 'video';
			}
			if ( 'Upload Image' === label ) {
				nextContext = 'image';
			}
		} );
		$( document ).on( 'focusin click', 'textarea[name$=".question_title"], textarea[name$=".question_description"], [data-action-buttons] button', function() {
			var target = quizDescriptionActionTargetFor( this );
			if ( target.length ) {
				activeQuizActionTarget = target.get( 0 );
				scheduleTutorShortcuts();
			}
		} );
	} );
} )( jQuery, window.vwvtlMediaCapture );
