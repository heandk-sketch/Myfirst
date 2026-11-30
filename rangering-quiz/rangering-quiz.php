<?php
/**
 * Plugin Name:       Rangering Quiz
 * Description:       Rangér lande, dyr og opfindelser efter forskellige fakta — helt uden tidspres.
 * Version:           1.5.7
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * License:           GPL-2.0-or-later
 * Text Domain:       rangering-quiz
 *
 * @package RangeringQuiz
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RQ_PLUGIN_FILE', __FILE__ );
define( 'RQ_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'RQ_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'RQ_PLUGIN_VERSION', '1.5.7' );

require_once RQ_PLUGIN_DIR . 'includes/class-rq-quiz.php';

register_activation_hook( RQ_PLUGIN_FILE, array( 'RQ_Quiz', 'install' ) );

/**
 * Starts the quiz after Plugin Controller has loaded.
 *
 * @return void
 */
function rq_bootstrap_plugin(): void {
	if ( ! function_exists( 'pc_register_settings_page' ) || ! function_exists( 'pc_register_access_plugin' ) ) {
		add_action( 'admin_notices', 'rq_controller_missing_notice' );
		return;
	}

	$quiz = new RQ_Quiz();
	$quiz->init();

	if ( function_exists( 'pc_register_pwa' ) ) {
		pc_register_pwa(
			array(
				'slug'             => 'rangering-quiz',
				'name'             => __( 'Rangering Quiz', 'rangering-quiz' ),
				'short_name'       => __( 'Rangering Quiz', 'rangering-quiz' ),
				'description'      => __( 'Rangér lande, dyr og opfindelser efter forskellige fakta uden tidspres.', 'rangering-quiz' ),
				'shortcode'        => 'rangering_quiz',
				'theme_color'      => '#2563eb',
				'background_color' => '#ffffff',
				'icon_192'         => RQ_PLUGIN_URL . 'assets/images/icon-192.png',
				'icon_512'         => RQ_PLUGIN_URL . 'assets/images/icon-512.png',
			)
		);
	}
}
add_action( 'plugins_loaded', 'rq_bootstrap_plugin', 20 );

/**
 * Tells administrators that Plugin Controller is required.
 *
 * @return void
 */
function rq_controller_missing_notice(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<div class="notice notice-error">
		<p><?php esc_html_e( 'Rangering Quiz kræver, at Plugin Controller er installeret og aktivt.', 'rangering-quiz' ); ?></p>
	</div>
	<?php
}
