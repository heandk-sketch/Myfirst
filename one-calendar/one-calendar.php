<?php
/**
 * Plugin Name:       One Calendar
 * Description:       Delt one.com-kalender til lokale brugere i Plugin Controller.
 * Version:           0.9.18
 * Requires at least: 6.0
 * Requires PHP:      8.2
 * License:           GPL-2.0-or-later
 * Text Domain:       controller-calendar
 *
 * @package ControllerCalendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CM_PLUGIN_FILE', __FILE__ );
define( 'CM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CM_PLUGIN_VERSION', '0.9.18' );
require_once CM_PLUGIN_DIR . 'includes/class-one-calendar.php';

add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! function_exists( 'pc_register_access_plugin' ) || ! function_exists( 'pc_register_admin_page' ) || ! function_exists( 'pc_get_local_access_plugin_data' ) || ! function_exists( 'pc_get_local_access_users' ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'One Calendar kræver Plugin Controller 1.0.7 eller nyere.', 'controller-calendar' ) . '</p></div>';
				}
			);
			return;
		}
		( new CM_Calendar() )->init();
	},
	20
);
