<?php
/**
 * Tutor LMS dependency checks for the media-capture integration.
 *
 * @package VideoWhisper\TutorVideo
 */

namespace VideoWhisper\TutorVideo;

class Dependencies {
	/**
	 * Determine whether the tested Tutor runtime is available.
	 *
	 * @return bool
	 */
	public function has_tutor() {
		return defined( 'TUTOR_VERSION' ) && function_exists( 'tutor' ) && function_exists( 'tutor_utils' );
	}

	/**
	 * Render a capability-safe administrator notice when Tutor is unavailable.
	 *
	 * @return void
	 */
	public function render_missing_tutor_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		echo '<div class="notice notice-warning"><p>';
		echo esc_html__( 'VideoWhisper Video for Tutor LMS requires Tutor LMS. Media Capture has not loaded.', 'videowhisper-video-for-tutor-lms' );
		echo '</p></div>';
	}
}
