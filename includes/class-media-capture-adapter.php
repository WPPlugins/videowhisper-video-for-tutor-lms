<?php
/**
 * Local WordPress media-frame recorder integration for Tutor Course Builder.
 *
 * @package VideoWhisper\TutorVideo
 */

namespace VideoWhisper\TutorVideo;

class Media_Capture_Adapter {

	const REST_NAMESPACE             = 'videowhisper-tutor-lms/v1';
	const ATTACHMENT_ORIGIN_META_KEY = '_vwvtl_capture_origin';
	const ATTACHMENT_OWNER_META_KEY  = '_vwvtl_capture_owner';
	const ATTACHMENT_INFO_META_KEY   = '_vwvtl_capture_media_info';

	/**
	 * Local recorder preference provider.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Set up the adapter's recorder preferences.
	 *
	 * @param Settings $settings Local recorder preference provider.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Register the verified Tutor builder and WordPress REST extension points.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'wp_get_attachment_metadata', array( $this, 'complete_captured_video_metadata_on_read' ), 10, 2 );

		$settings = $this->settings->get_settings();
		if ( empty( $settings['course_integration'] ) && empty( $settings['lesson_integration'] ) && empty( $settings['quiz_integration'] ) ) {
			return;
		}

		add_action( 'tutor_after_course_builder_load', array( $this, 'enqueue_builder_media_capture' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
	}

	/**
	 * Load the local recorder only where Tutor's Course Builder is present.
	 *
	 * @return void
	 */
	public function enqueue_builder_media_capture() {
		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}

		$capture_settings = $this->settings->get_settings();

		wp_enqueue_media();
		wp_enqueue_style(
			'vwvtl-recorder',
			VWVTL_URL . 'assets/recorder/videowhisper-recorder.css',
			array(),
			VWVTL_VERSION
		);
		wp_enqueue_script(
			'vwvtl-recorder',
			VWVTL_URL . 'assets/recorder/videowhisper-recorder.browser.js',
			array( 'wp-element', 'react-jsx-runtime' ),
			VWVTL_VERSION,
			true
		);
		wp_enqueue_style(
			'vwvtl-media-capture',
			VWVTL_URL . 'assets/css/media-capture.css',
			array( 'vwvtl-recorder' ),
			VWVTL_VERSION
		);
		wp_enqueue_script(
			'vwvtl-media-capture',
			VWVTL_URL . 'assets/js/media-capture.js',
			array( 'jquery', 'media-editor', 'media-views', 'vwvtl-recorder' ),
			VWVTL_VERSION,
			true
		);

		wp_localize_script(
			'vwvtl-media-capture',
			'vwvtlMediaCapture',
			array(
				'captureTitle'        => __( 'Media Capture', 'videowhisper-video-for-tutor-lms' ),
				'captureButtonLabel'  => __( 'Media Capture', 'videowhisper-video-for-tutor-lms' ),
				'captureVideoLabel'   => __( 'Capture Video', 'videowhisper-video-for-tutor-lms' ),
				'captureImageLabel'   => __( 'Capture Image', 'videowhisper-video-for-tutor-lms' ),
				'capturePhotoLabel'   => __( 'Capture Thumbnail', 'videowhisper-video-for-tutor-lms' ),
				'quizCaptureLabel'    => __( 'Capture Question Media', 'videowhisper-video-for-tutor-lms' ),
				'replaceCaptureLabel' => __( 'Replace Capture', 'videowhisper-video-for-tutor-lms' ),
				'replaceVideoLabel'   => __( 'Replace Video', 'videowhisper-video-for-tutor-lms' ),
				'replaceVideoConfirm' => __( 'Replace this intro video? Its current selection will be removed, then you can upload or capture a replacement.', 'videowhisper-video-for-tutor-lms' ),
				'chooseFormat'        => __( 'Choose a format to capture. Accepted media is added to the WordPress Media Library.', 'videowhisper-video-for-tutor-lms' ),
				'capturedMessage'     => __( 'Media was captured. Select it below to use it in this course.', 'videowhisper-video-for-tutor-lms' ),
				'useCapturedMedia'    => __( 'Use captured media', 'videowhisper-video-for-tutor-lms' ),
				'maxBytes'            => $this->media_capture_max_upload_bytes(),
				'courseId'            => $this->current_course_id(),
				'previewUrl'          => esc_url_raw( get_preview_post_link( $this->current_course_id() ) ),
				'endpoint'            => esc_url_raw( rest_url( self::REST_NAMESPACE . '/media-upload' ) ),
				'deleteEndpoint'      => esc_url_raw( rest_url( self::REST_NAMESPACE . '/media-delete' ) ),
				'nonce'               => wp_create_nonce( 'wp_rest' ),
				'ownerToken'          => $this->media_capture_owner_token(),
				'modes'               => $this->media_capture_mode_labels(),
				'skin'                => $capture_settings['skin'],
				'recorderTitle'       => __( 'VideoWhisper Capture', 'videowhisper-video-for-tutor-lms' ),
				'showIntro'           => $capture_settings['show_intro'],
				'courseIntegration'   => ! empty( $capture_settings['course_integration'] ),
				'lessonIntegration'   => ! empty( $capture_settings['lesson_integration'] ),
				'quizIntegration'     => ! empty( $capture_settings['quiz_integration'] ),
			)
		);
	}

	/**
	 * Register local attachment-upload and deletion endpoints.
	 *
	 * @return void
	 */
	public function register_rest_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/media-upload',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'upload_media' ),
				'permission_callback' => array( $this, 'can_manage_media_capture' ),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/media-delete',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'delete_media' ),
				'permission_callback' => array( $this, 'can_manage_media_capture' ),
			)
		);
	}

	/**
	 * Restrict recorder attachment actions to users who can use the media library.
	 *
	 * @return bool
	 */
	public function can_manage_media_capture() {
		return current_user_can( 'upload_files' );
	}

	/**
	 * Store a local recording as a WordPress attachment.
	 *
	 * @param  \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function upload_media( $request ) {
		$owner_token = sanitize_text_field( (string) $request->get_param( 'ownerToken' ) );
		if ( ! $this->owner_token_matches_current_user( $owner_token ) ) {
			return new \WP_Error( 'vwvtl_capture_session', __( 'The capture session has expired. Reload the Course Builder and try again.', 'videowhisper-video-for-tutor-lms' ), array( 'status' => 403 ) );
		}

		$files = $request->get_file_params();
		$file  = isset( $files['media'] ) ? $files['media'] : null;
		if ( ! is_array( $file ) || empty( $file['tmp_name'] ) || ! empty( $file['error'] ) ) {
			return new \WP_Error( 'vwvtl_capture_file', __( 'No valid captured media was uploaded.', 'videowhisper-video-for-tutor-lms' ), array( 'status' => 400 ) );
		}

		$max_upload_bytes = $this->media_capture_max_upload_bytes();
		if ( $max_upload_bytes > 0 && (int) $file['size'] > $max_upload_bytes ) {
			return new \WP_Error( 'vwvtl_capture_size', __( 'The captured media is larger than this site allows.', 'videowhisper-video-for-tutor-lms' ), array( 'status' => 413 ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		$upload = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'mimes'     => $this->media_capture_mimes(),
			)
		);
		if ( ! empty( $upload['error'] ) ) {
			return new \WP_Error( 'vwvtl_capture_upload', sanitize_text_field( $upload['error'] ), array( 'status' => 400 ) );
		}

		$metadata  = $this->media_capture_request_metadata( $request );
		$file_type = wp_check_filetype( $upload['file'], $this->media_capture_mimes() );
		$mime_type = $file_type['type'] ? $file_type['type'] : $upload['type'];
		require_once ABSPATH . 'wp-admin/includes/media.php';
		// WebM uses the same extension for audio and video. Classify by the file's tracks.
		if ( 'webm' === $file_type['ext'] ) {
			$webm      = wp_read_video_metadata( $upload['file'] );
			$detected  = $webm['mime_type'] ?? '';
			$mime_type = in_array( $detected, array( 'audio/webm', 'video/webm' ), true ) ? $detected : '';
		}
		if ( ! $mime_type || ! $this->media_capture_context_allows_mime( $metadata, $mime_type ) ) {
			wp_delete_file( $upload['file'] );
			return new \WP_Error( 'vwvtl_capture_context', __( 'That capture type cannot be used by this course media control.', 'videowhisper-video-for-tutor-lms' ), array( 'status' => 400 ) );
		}
		$attachment_id = wp_insert_attachment(
			array(
				'guid'           => esc_url_raw( $upload['url'] ),
				'post_mime_type' => sanitize_mime_type( $mime_type ),
				'post_parent'    => $this->media_capture_parent_course( $metadata ),
				'post_title'     => sanitize_file_name( pathinfo( $upload['file'], PATHINFO_FILENAME ) ),
				'post_status'    => 'inherit',
			),
			$upload['file']
		);
		if ( ! $attachment_id || is_wp_error( $attachment_id ) ) {
			return new \WP_Error( 'vwvtl_capture_attachment', __( 'The captured media could not be added to the WordPress Media Library.', 'videowhisper-video-for-tutor-lms' ), array( 'status' => 500 ) );
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';
		$attachment_metadata = wp_generate_attachment_metadata( $attachment_id, $upload['file'] );
		wp_update_attachment_metadata( $attachment_id, $this->complete_attachment_metadata( $attachment_metadata, $metadata, $mime_type ) );
		update_post_meta( $attachment_id, self::ATTACHMENT_ORIGIN_META_KEY, 'videowhisper-video-for-tutor-lms' );
		update_post_meta( $attachment_id, self::ATTACHMENT_OWNER_META_KEY, $this->media_capture_owner_data( $owner_token ) );
		update_post_meta( $attachment_id, self::ATTACHMENT_INFO_META_KEY, $this->media_capture_attachment_info( $metadata, $mime_type ) );

		$capture_info = $this->media_capture_attachment_info( $metadata, $mime_type );

		return rest_ensure_response(
			array(
				'uploadId'      => (string) $attachment_id,
				'serverMediaId' => $this->media_capture_signed_id( $attachment_id, $owner_token ),
				'remoteUrl'     => esc_url_raw( $upload['url'] ),
				'playbackUrl'   => esc_url_raw( $upload['url'] ),
				'status'        => 'ready',
				'metadata'      => array(
					'attachmentId'    => $attachment_id,
					'durationSeconds' => isset( $capture_info['duration_seconds'] ) ? (float) $capture_info['duration_seconds'] : 0,
					'attachment'      => array(
						'id'       => $attachment_id,
						'title'    => get_the_title( $attachment_id ),
						'mimeType' => get_post_mime_type( $attachment_id ),
						'url'      => esc_url_raw( $upload['url'] ),
					),
				),
			)
		);
	}

	/**
	 * Delete only a recording created by this user in the current capture session.
	 *
	 * @param  \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_media( $request ) {
		$owner_token = sanitize_text_field( (string) $request->get_param( 'ownerToken' ) );
		if ( ! $this->owner_token_matches_current_user( $owner_token ) ) {
			return new \WP_Error( 'vwvtl_capture_session', __( 'The capture session has expired. Reload the Course Builder and try again.', 'videowhisper-video-for-tutor-lms' ), array( 'status' => 403 ) );
		}

		$attachment_id = $this->media_capture_attachment_id_from_signed_id( sanitize_text_field( (string) $request->get_param( 'serverMediaId' ) ), $owner_token );
		$owner         = $attachment_id ? get_post_meta( $attachment_id, self::ATTACHMENT_OWNER_META_KEY, true ) : array();
		if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) || 'videowhisper-video-for-tutor-lms' !== get_post_meta( $attachment_id, self::ATTACHMENT_ORIGIN_META_KEY, true ) || ! is_array( $owner ) || get_current_user_id() !== (int) ( $owner['user_id'] ?? 0 ) || ! current_user_can( 'delete_post', $attachment_id ) ) {
			return new \WP_Error( 'vwvtl_capture_media', __( 'The captured Media Library item was not found.', 'videowhisper-video-for-tutor-lms' ), array( 'status' => 404 ) );
		}

		if ( ! wp_delete_attachment( $attachment_id, true ) ) {
			return new \WP_Error( 'vwvtl_capture_delete', __( 'The captured Media Library item could not be removed.', 'videowhisper-video-for-tutor-lms' ), array( 'status' => 500 ) );
		}

		return rest_ensure_response(
			array(
				'deleted'      => true,
				'attachmentId' => $attachment_id,
			)
		);
	}

	/**
	 * Get a time-limited opaque token tying capture uploads to the current user.
	 *
	 * @return string
	 */
	private function media_capture_owner_token() {
		$token = wp_generate_password( 40, false, false );
		set_transient(
			'vwvtl_capture_owner_' . hash( 'sha256', $token ),
			array( 'user_id' => get_current_user_id() ),
			HOUR_IN_SECONDS
		);

		return $token;
	}

	/**
	 * Confirm that a token belongs to the authenticated current user.
	 *
	 * @param  string $token Opaque owner token.
	 * @return bool
	 */
	private function owner_token_matches_current_user( $token ) {
		if ( '' === $token ) {
			return false;
		}

		$owner = get_transient( 'vwvtl_capture_owner_' . hash( 'sha256', $token ) );
		return is_array( $owner ) && get_current_user_id() === (int) ( $owner['user_id'] ?? 0 );
	}

	/**
	 * Resolve the currently edited course only when the user can edit it.
	 *
	 * @return int
	 */
	private function current_course_id() {
		$course_id = isset( $_GET['course_id'] ) ? absint( wp_unslash( $_GET['course_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request context.
		if ( ! $course_id || tutor()->course_post_type !== get_post_type( $course_id ) || ! current_user_can( 'edit_post', $course_id ) ) {
			return 0;
		}

		return $course_id;
	}

	/**
	 * Validate a client-provided parent against the current Tutor course permissions.
	 *
	 * @param  array $metadata Browser-provided capture metadata.
	 * @return int
	 */
	private function media_capture_parent_course( $metadata ) {
		$upload_metadata = isset( $metadata['uploadMetadata'] ) && is_array( $metadata['uploadMetadata'] ) ? $metadata['uploadMetadata'] : array();
		$course_id       = isset( $upload_metadata['courseId'] ) ? absint( $upload_metadata['courseId'] ) : 0;
		if ( ! $course_id || tutor()->course_post_type !== get_post_type( $course_id ) || ! current_user_can( 'edit_post', $course_id ) ) {
			return 0;
		}

		return $course_id;
	}

	/**
	 * Read the recorder metadata as an array without trusting its contents.
	 *
	 * @param  \WP_REST_Request $request REST request.
	 * @return array
	 */
	private function media_capture_request_metadata( $request ) {
		$metadata = json_decode( (string) $request->get_param( 'metadata' ), true );
		return is_array( $metadata ) ? $metadata : array();
	}

	/**
	 * Keep a compact, safe summary of browser-reported capture information.
	 *
	 * @param  array  $metadata  Browser-provided metadata.
	 * @param  string $mime_type Verified upload MIME type.
	 * @return array
	 */
	private function media_capture_attachment_info( $metadata, $mime_type ) {
		$duration = isset( $metadata['durationSeconds'] ) ? (float) $metadata['durationSeconds'] : 0;
		if ( ! is_finite( $duration ) || $duration <= 0 ) {
			$duration = 0;
		}

		return array_filter(
			array(
				'type'             => isset( $metadata['type'] ) ? sanitize_key( $metadata['type'] ) : '',
				'mime_type'        => sanitize_mime_type( $mime_type ),
				'size_bytes'       => isset( $metadata['sizeBytes'] ) ? absint( $metadata['sizeBytes'] ) : 0,
				'duration_seconds' => $duration,
				'width'            => isset( $metadata['width'] ) ? absint( $metadata['width'] ) : 0,
				'height'           => isset( $metadata['height'] ) ? absint( $metadata['height'] ) : 0,
				'created_at'       => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * Fill missing WordPress metadata for local audio and video recordings.
	 * Preserve values obtained from the file and use dimensions only for video.
	 *
	 * @param  mixed  $attachment_metadata Metadata generated by WordPress.
	 * @param  array  $request_metadata    Recorder-provided request metadata.
	 * @param  string $mime_type           Verified attachment MIME type.
	 * @return array
	 */
	private function complete_attachment_metadata( $attachment_metadata, $request_metadata, $mime_type ) {
		$attachment_metadata = is_array( $attachment_metadata ) ? $attachment_metadata : array();
		$is_video = 0 === strpos( $mime_type, 'video/' );
		if ( ! $is_video && 0 !== strpos( $mime_type, 'audio/' ) ) {
			return $attachment_metadata;
		}

		$info     = $this->media_capture_attachment_info( $request_metadata, $mime_type );
		$duration = isset( $info['duration_seconds'] ) ? (float) $info['duration_seconds'] : 0;
		if ( empty( $attachment_metadata['length'] ) && is_finite( $duration ) && $duration > 0 ) {
			$attachment_metadata['length'] = (int) round( min( DAY_IN_SECONDS, $duration ) );
		}
		if ( ! isset( $attachment_metadata['length_formatted'] ) ) {
			$attachment_metadata['length_formatted'] = $this->format_capture_duration( isset( $attachment_metadata['length'] ) ? $attachment_metadata['length'] : 0 );
		}
		if ( $is_video && empty( $attachment_metadata['width'] ) && ! empty( $info['width'] ) ) {
			$attachment_metadata['width'] = $info['width'];
		}
		if ( $is_video && empty( $attachment_metadata['height'] ) && ! empty( $info['height'] ) ) {
			$attachment_metadata['height'] = $info['height'];
		}
		if ( empty( $attachment_metadata['filesize'] ) && ! empty( $info['size_bytes'] ) ) {
			$attachment_metadata['filesize'] = $info['size_bytes'];
		}

		return $attachment_metadata;
	}

	/**
	 * Supply missing finite duration text for this plugin's older video captures.
	 *
	 * Tutor LMS 4.0.1 reads length_formatted without checking it exists. New
	 * captures store it during upload; this read-time compatibility layer prevents
	 * legacy VideoWhisper attachments from emitting a frontend PHP warning.
	 *
	 * @param  mixed $attachment_metadata WordPress attachment metadata.
	 * @param  int   $attachment_id       Attachment ID.
	 * @return mixed
	 */
	public function complete_captured_video_metadata_on_read( $attachment_metadata, $attachment_id ) {
		if ( ! is_array( $attachment_metadata ) || isset( $attachment_metadata['length_formatted'] ) || 0 !== strpos( (string) get_post_mime_type( $attachment_id ), 'video/' ) || 'videowhisper-video-for-tutor-lms' !== get_post_meta( $attachment_id, self::ATTACHMENT_ORIGIN_META_KEY, true ) ) {
			return $attachment_metadata;
		}

		$length = isset( $attachment_metadata['length'] ) ? absint( $attachment_metadata['length'] ) : 0;
		if ( ! $length ) {
			$info     = get_post_meta( $attachment_id, self::ATTACHMENT_INFO_META_KEY, true );
			$duration = is_array( $info ) && isset( $info['duration_seconds'] ) ? (float) $info['duration_seconds'] : 0;
			if ( is_finite( $duration ) && $duration > 0 ) {
				$length                        = (int) round( min( DAY_IN_SECONDS, $duration ) );
				$attachment_metadata['length'] = $length;
			}
		}

		$attachment_metadata['length_formatted'] = $this->format_capture_duration( $length );
		return $attachment_metadata;
	}

	/**
	 * Format a safe finite duration in WordPress Media Library notation.
	 *
	 * @param  int $seconds Duration in seconds.
	 * @return string
	 */
	private function format_capture_duration( $seconds ) {
		$seconds = max( 0, min( DAY_IN_SECONDS, absint( $seconds ) ) );
		$hours   = (int) floor( $seconds / HOUR_IN_SECONDS );
		$minutes = (int) floor( ( $seconds % HOUR_IN_SECONDS ) / MINUTE_IN_SECONDS );
		$seconds = $seconds % MINUTE_IN_SECONDS;

		if ( $hours ) {
			return sprintf( '%d:%02d:%02d', $hours, $minutes, $seconds );
		}

		return sprintf( '%d:%02d', $minutes, $seconds );
	}

	/**
	 * Enforce the native Tutor control's media type after WordPress validates it.
	 *
	 * @param  array  $metadata  Browser-provided metadata.
	 * @param  string $mime_type Verified upload MIME type.
	 * @return bool
	 */
	private function media_capture_context_allows_mime( $metadata, $mime_type ) {
		$upload_metadata = isset( $metadata['uploadMetadata'] ) && is_array( $metadata['uploadMetadata'] ) ? $metadata['uploadMetadata'] : array();
		$context         = isset( $upload_metadata['captureContext'] ) ? sanitize_key( $upload_metadata['captureContext'] ) : 'media';

		if ( 'thumbnail' === $context || 'image' === $context ) {
			return 0 === strpos( $mime_type, 'image/' );
		}
		if ( 'video' === $context ) {
			return 0 === strpos( $mime_type, 'video/' );
		}

		return true;
	}

	/**
	 * Sign an attachment ID with the capture-session token.
	 *
	 * @param  int    $attachment_id WordPress attachment ID.
	 * @param  string $token         Opaque owner token.
	 * @return string
	 */
	private function media_capture_signed_id( $attachment_id, $token ) {
		return $attachment_id . '.' . hash_hmac( 'sha256', $attachment_id . '|' . $token, wp_salt( 'auth' ) );
	}

	/**
	 * Resolve a signed attachment ID for the capture-session token.
	 *
	 * @param  string $media_id Signed media ID.
	 * @param  string $token    Opaque owner token.
	 * @return int
	 */
	private function media_capture_attachment_id_from_signed_id( $media_id, $token ) {
		$parts         = explode( '.', $media_id, 2 );
		$attachment_id = isset( $parts[0] ) ? absint( $parts[0] ) : 0;
		$signature     = isset( $parts[1] ) ? $parts[1] : '';
		$expected      = hash_hmac( 'sha256', $attachment_id . '|' . $token, wp_salt( 'auth' ) );

		return $attachment_id && hash_equals( $expected, $signature ) ? $attachment_id : 0;
	}

	/**
	 * Store only the non-secret owner data needed for deletion authorisation.
	 *
	 * @param  string $token Opaque owner token.
	 * @return array
	 */
	private function media_capture_owner_data( $token ) {
		return array(
			'user_id'    => get_current_user_id(),
			'token_hash' => wp_hash( $token ),
			'created_at' => time(),
		);
	}

	/**
	 * Use WordPress's configured Media Library limit.
	 *
	 * @return int
	 */
	private function media_capture_max_upload_bytes() {
		return $this->settings->get_upload_limit_bytes();
	}

	/**
	 * Media types emitted by the local recorder.
	 *
	 * @return array
	 */
	private function media_capture_mimes() {
		return array(
			'webm'     => 'video/webm',
			'mp4'      => 'video/mp4',
			'm4a'      => 'audio/mp4',
			'ogg'      => 'audio/ogg',
			'opus'     => 'audio/ogg',
			'mp3'      => 'audio/mpeg',
			'jpg|jpeg' => 'image/jpeg',
			'png'      => 'image/png',
			'webp'     => 'image/webp',
		);
	}

	/**
	 * Labels exposed by the media-frame capture tab.
	 *
	 * @return array
	 */
	private function media_capture_mode_labels() {
		return array(
			'video'             => __( 'Webcam Video', 'videowhisper-video-for-tutor-lms' ),
			'audio'             => __( 'Microphone Audio', 'videowhisper-video-for-tutor-lms' ),
			'screen-microphone' => __( 'Screen Capture', 'videowhisper-video-for-tutor-lms' ),
			'photo'             => __( 'Webcam Photo', 'videowhisper-video-for-tutor-lms' ),
			'screenshot'        => __( 'Screenshot', 'videowhisper-video-for-tutor-lms' ),
		);
	}
}
