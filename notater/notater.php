<?php
/**
 * Plugin Name:       Notater
 * Description:       En fælles opslagstavle til lokale Plugin Controller-brugere.
 * Version:           0.14.2
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * License:           GPL-2.0-or-later
 * Text Domain:       notater
 *
 * @package Notater
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NOTATER_PLUGIN_FILE', __FILE__ );
define( 'NOTATER_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'NOTATER_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'NOTATER_VERSION', '0.14.2' );

require_once NOTATER_PLUGIN_DIR . 'includes/class-notater-board.php';

register_activation_hook( NOTATER_PLUGIN_FILE, array( 'Notater_Board', 'install' ) );
register_deactivation_hook( NOTATER_PLUGIN_FILE, array( 'Notater_Board', 'unschedule_cleanup' ) );
add_action( 'init', array( 'Notater_Board', 'schedule_cleanup' ) );
add_action( 'notater_cleanup_expired', array( 'Notater_Board', 'cleanup_expired' ) );

function notater_bootstrap(): void {
	if ( ! function_exists( 'pc_register_access_plugin' ) || ! function_exists( 'pc_local_user_can_access' ) || ! function_exists( 'pc_get_local_access_user_id' ) || ! function_exists( 'pc_render_local_access_form' ) ) {
		add_action( 'admin_notices', 'notater_controller_missing_notice' );
		return;
	}

	( new Notater_Board() )->init();
}
add_action( 'plugins_loaded', 'notater_bootstrap', 20 );

function notater_controller_missing_notice(): void {
	if ( current_user_can( 'manage_options' ) ) {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Notater kræver, at Plugin Controller er installeret og aktivt.', 'notater' ) . '</p></div>';
	}
}
