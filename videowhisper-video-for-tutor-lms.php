<?php
/**
 * Plugin Name: VideoWhisper Video for Tutor LMS
 * Description: Capture local media through Tutor Course Builder's native Media Library controls.
 * Version: 0.1.3.1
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

require_once __DIR__ . '/includes/class-videowhisper-connect.php';
\VideoWhisper\Connect\TutorVideo\CRM_Connection::boot( __FILE__ );


define( 'VWVTL_VERSION', '0.1.3.1' );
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
