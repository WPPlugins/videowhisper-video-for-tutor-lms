<?php
/**
 * Bootstrap for the Tutor LMS media-capture integration.
 *
 * @package VideoWhisper\TutorVideo
 */

namespace VideoWhisper\TutorVideo;

class Plugin {
	/**
	 * Boot only when Tutor LMS is active.
	 *
	 * @return void
	 */
	public function boot() {
		$dependencies = new Dependencies();

		if ( ! $dependencies->has_tutor() ) {
			add_action( 'admin_notices', array( $dependencies, 'render_missing_tutor_notice' ) );
			return;
		}

		$settings = new Settings();
		$settings->register();

		$media_capture_adapter = new Media_Capture_Adapter( $settings );
		$media_capture_adapter->register();
	}
}
