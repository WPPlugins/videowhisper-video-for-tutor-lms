<?php
/**
 * Plugin Name: VideoWhisper Video for Tutor LMS
 * Description: Capture local media through Tutor Course Builder's native Media Library controls.
 * Version: 0.1.1
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: tutor
 * Author: VideoWhisper
 * Author URI: https://videowhisper.com/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: videowhisper-video-for-tutor-lms
 *
 * Copyright (C) 2026 VideoWhisper.
 * @package VideoWhisper\TutorVideo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The optional CRM companion provides the connection. The native entry is local.
require_once __DIR__ . '/includes/class-videowhisper-connect-entry.php';
\VideoWhisper_Connect_Entry_V1::register(
	'videowhisper-video-for-tutor-lms',
	'admin.php?page=videowhisper-tutor-lms&tab=connect',
	__FILE__,
	static function () {
		return array(
			'notice'  => __( 'Video for Tutor LMS: Connect for easier support and check for an eligible Pro trial.', 'videowhisper-video-for-tutor-lms' ),
			'connect' => __( 'Open Connect', 'videowhisper-video-for-tutor-lms' ),
			'day'     => __( 'Remind me tomorrow', 'videowhisper-video-for-tutor-lms' ),
			'week'    => __( 'Remind me in a week', 'videowhisper-video-for-tutor-lms' ),
			'forever' => __( 'Dismiss permanently', 'videowhisper-video-for-tutor-lms' ),
		);
	}
);


define( 'VWVTL_VERSION', '0.1.1' );
define( 'VWVTL_FILE', __FILE__ );
define( 'VWVTL_DIR', plugin_dir_path( __FILE__ ) );
define( 'VWVTL_URL', plugin_dir_url( __FILE__ ) );

require_once VWVTL_DIR . 'includes/class-dependencies.php';
require_once VWVTL_DIR . 'includes/class-settings.php';
require_once VWVTL_DIR . 'includes/class-media-capture-adapter.php';
require_once VWVTL_DIR . 'includes/class-plugin.php';

add_action(
	'plugins_loaded',
	static function () {
		$plugin = new \VideoWhisper\TutorVideo\Plugin();
		$plugin->boot();
	},
	20
);
