<?php
/**
 * Local recorder preferences for the Tutor LMS integration.
 *
 * @package VideoWhisper\TutorVideo
 */

namespace VideoWhisper\TutorVideo;

class Settings {
	const OPTION_NAME = 'vwvtl_media_capture_settings';
	const PAGE_SLUG   = 'videowhisper-tutor-lms';

	/**
	 * Register the settings page and its WordPress option.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_menu', array( $this, 'add_menu' ), 99 );
		add_filter( 'plugin_action_links_' . plugin_basename( VWVTL_FILE ), array( $this, 'add_settings_link' ) );
	}

	/**
	 * Register the namespaced option.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'vwvtl_media_capture',
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => $this->defaults(),
			)
		);
	}

	/**
	 * Add VideoWhisper below Tutor LMS in wp-admin.
	 *
	 * @return void
	 */
	public function add_menu() {
		add_submenu_page(
			'tutor',
			__( 'VideoWhisper', 'videowhisper-video-for-tutor-lms' ),
			__( 'VideoWhisper', 'videowhisper-video-for-tutor-lms' ),
			// phpcs:ignore WordPress.WP.Capabilities.Unknown -- Tutor LMS registers this administrator capability.
			'manage_tutor',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Add the conventional Settings shortcut on the Plugins screen.
	 *
	 * @param string[] $links Existing plugin action links.
	 * @return string[]
	 */
	public function add_settings_link( $links ) {
		$links[] = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ),
			esc_html__( 'Settings', 'videowhisper-video-for-tutor-lms' )
		);

		return $links;
	}

	/**
	 * Get the effective capture preferences.
	 *
	 * @return array{course_integration: bool, lesson_integration: bool, quiz_integration: bool, skin: string, show_intro: bool}
	 */
	public function get_settings() {
		$settings = get_option( self::OPTION_NAME, array() );
		$settings = is_array( $settings ) ? $settings : array();
		$settings = wp_parse_args( $settings, $this->defaults() );

		return $this->sanitize_settings( $settings );
	}

	/**
	 * Validate recorder preferences before they are stored or used.
	 *
	 * @param mixed $settings Submitted settings.
	 * @return array{course_integration: bool, lesson_integration: bool, quiz_integration: bool, skin: string, show_intro: bool}
	 */
	public function sanitize_settings( $settings ) {
		$settings = is_array( $settings ) ? $settings : array();
		$skin     = isset( $settings['skin'] ) ? sanitize_key( $settings['skin'] ) : 'light';

		if ( ! in_array( $skin, array( 'light', 'dark', 'auto' ), true ) ) {
			$skin = 'light';
		}

		return array(
			'course_integration' => ! empty( $settings['course_integration'] ),
			'lesson_integration' => ! empty( $settings['lesson_integration'] ),
			'quiz_integration'   => ! empty( $settings['quiz_integration'] ),
			'skin'               => $skin,
			'show_intro'         => ! empty( $settings['show_intro'] ),
		);
	}

	/**
	 * Return the local Media Library size limit shared with the upload route.
	 *
	 * @return int
	 */
	public function get_upload_limit_bytes() {
		return $this->get_wordpress_upload_limit_bytes();
	}

	/**
	 * Return WordPress's effective Media Library upload limit for this site.
	 *
	 * Tutor Course Builder displays this same WordPress limit for course media.
	 *
	 * @return int
	 */
	public function get_wordpress_upload_limit_bytes() {
		return max( 0, (int) wp_max_upload_size() );
	}

	/**
	 * Render the lightweight local recorder preferences screen.
	 *
	 * @return void
	 */
	public function render_page() {
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- Tutor LMS registers this administrator capability.
		if ( ! current_user_can( 'manage_tutor' ) ) {
			return;
		}

		$settings                = $this->get_settings();
		$wordpress_upload_limit  = $this->get_wordpress_upload_limit_bytes();
		$wordpress_limit_label   = $wordpress_upload_limit > 0 ? size_format( $wordpress_upload_limit ) : __( 'No limit reported', 'videowhisper-video-for-tutor-lms' );
		$wordpress_limit_message = sprintf(
			/* translators: %s: maximum allowed captured media upload size. */
			__( 'Current WordPress Media Library upload limit: %s.', 'videowhisper-video-for-tutor-lms' ),
			$wordpress_limit_label
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'VideoWhisper Video for Tutor LMS', 'videowhisper-video-for-tutor-lms' ); ?></h1>
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only settings navigation.
			$active_tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings';
			?>
			<h2 class="nav-tab-wrapper">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=videowhisper-tutor-lms' ) ); ?>" class="nav-tab <?php echo 'connect' !== $active_tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Settings', 'videowhisper-video-for-tutor-lms' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=videowhisper-tutor-lms&tab=connect' ) ); ?>" class="nav-tab <?php echo 'connect' === $active_tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Connect', 'videowhisper-video-for-tutor-lms' ); ?></a>
</h2>
<?php
if ( 'connect' === $active_tab ) {
	\VideoWhisper_Connect_Entry_V1::render(
		'videowhisper-video-for-tutor-lms',
		__( 'Connect for support with your website and product filled in, access to your previous conversations, and eligible bonus Pro trials.', 'videowhisper-video-for-tutor-lms' ),
		__( 'Install and activate the optional VideoWhisper CRM Connection companion to connect this website.', 'videowhisper-video-for-tutor-lms' ),
		__( 'Get the CRM Connection companion', 'videowhisper-video-for-tutor-lms' )
	);
	echo '</div>';
	return;
}
?>

			<p><?php esc_html_e( 'Choose how the local recorder opens from Tutor Course Builder media controls.', 'videowhisper-video-for-tutor-lms' ); ?></p>
			<form action="options.php" method="post">
				<?php settings_fields( 'vwvtl_media_capture' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Course Builder media integration', 'videowhisper-video-for-tutor-lms' ); ?></th>
						<td>
							<label for="vwvtl-course-integration">
								<input id="vwvtl-course-integration" name="vwvtl_media_capture_settings[course_integration]" type="checkbox" value="1" <?php checked( $settings['course_integration'] ); ?> />
								<?php esc_html_e( 'Add VideoWhisper Media Capture controls to Tutor Course Builder.', 'videowhisper-video-for-tutor-lms' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Enabled by default. Disable temporarily to compare Tutor’s original Course Builder media controls without this integration.', 'videowhisper-video-for-tutor-lms' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Lesson media integration', 'videowhisper-video-for-tutor-lms' ); ?></th>
						<td>
							<label for="vwvtl-lesson-integration">
								<input id="vwvtl-lesson-integration" name="vwvtl_media_capture_settings[lesson_integration]" type="checkbox" value="1" <?php checked( $settings['lesson_integration'] ); ?> />
								<?php esc_html_e( 'Add VideoWhisper capture controls to Curriculum lesson media and lesson description.', 'videowhisper-video-for-tutor-lms' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Enabled by default. Disable to test Tutor’s original lesson editor controls.', 'videowhisper-video-for-tutor-lms' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Quiz question media integration', 'videowhisper-video-for-tutor-lms' ); ?></th>
						<td>
							<label for="vwvtl-quiz-integration">
								<input id="vwvtl-quiz-integration" name="vwvtl_media_capture_settings[quiz_integration]" type="checkbox" value="1" <?php checked( $settings['quiz_integration'] ); ?> />
								<?php esc_html_e( 'Add Media Capture to a quiz question description for photo, audio, video, or screen prompts.', 'videowhisper-video-for-tutor-lms' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Enabled by default. Captured media is added as the teacher’s question prompt; it does not collect learner media responses.', 'videowhisper-video-for-tutor-lms' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="vwvtl-media-capture-skin"><?php esc_html_e( 'Skin', 'videowhisper-video-for-tutor-lms' ); ?></label></th>
						<td>
							<select id="vwvtl-media-capture-skin" name="vwvtl_media_capture_settings[skin]">
								<option value="light" <?php selected( 'light', $settings['skin'] ); ?>><?php esc_html_e( 'Light', 'videowhisper-video-for-tutor-lms' ); ?></option>
								<option value="dark" <?php selected( 'dark', $settings['skin'] ); ?>><?php esc_html_e( 'Dark', 'videowhisper-video-for-tutor-lms' ); ?></option>
								<option value="auto" <?php selected( 'auto', $settings['skin'] ); ?>><?php esc_html_e( 'Auto', 'videowhisper-video-for-tutor-lms' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Light is the default. Auto follows the device preference.', 'videowhisper-video-for-tutor-lms' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Show introductory screen', 'videowhisper-video-for-tutor-lms' ); ?></th>
						<td>
							<label for="vwvtl-media-capture-show-intro">
								<input id="vwvtl-media-capture-show-intro" name="vwvtl_media_capture_settings[show_intro]" type="checkbox" value="1" <?php checked( $settings['show_intro'] ); ?> />
								<?php esc_html_e( 'Show the introductory screen before opening the live device preview.', 'videowhisper-video-for-tutor-lms' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Enabled by default. Continue opens the live preview with the recorder’s browser capture settings.', 'videowhisper-video-for-tutor-lms' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<div class="notice notice-info inline">
				<p><strong><?php echo esc_html( $wordpress_limit_message ); ?></strong> <?php esc_html_e( 'Tutor LMS uses the WordPress effective Media Library limit for Course Builder Featured Image, Intro Video, and Description media.', 'videowhisper-video-for-tutor-lms' ); ?></p>
				<p><?php esc_html_e( 'Check Tools > Site Health > Info for the maximum upload and post-data sizes. A site administrator or host can raise the PHP upload_max_filesize and post_max_size values; a WordPress multisite network can also apply a lower network limit. This plugin cannot raise a server policy.', 'videowhisper-video-for-tutor-lms' ); ?></p>
				<p><?php esc_html_e( 'The recorder checks the same site limit before upload, and WordPress independently rejects an over-limit upload. Browser quality, selected device, and screen content affect the final file size.', 'videowhisper-video-for-tutor-lms' ); ?></p>
			</div>
			<p><a href="https://consult.videowhisper.com" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Contact VideoWhisper support', 'videowhisper-video-for-tutor-lms' ); ?></a><?php esc_html_e( ' for clarifications, assistance, suggestions, or extra services.', 'videowhisper-video-for-tutor-lms' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Return default recorder preferences.
	 *
	 * @return array{course_integration: bool, lesson_integration: bool, quiz_integration: bool, skin: string, show_intro: bool}
	 */
	private function defaults() {
		return array(
			'course_integration' => true,
			'lesson_integration' => true,
			'quiz_integration'   => true,
			'skin'               => 'light',
			'show_intro'         => true,
		);
	}
}
