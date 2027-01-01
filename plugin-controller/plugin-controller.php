<?php
/**
 * Plugin Name:       Plugin Controller
 * Description:       Fælles admin-menu og indstillings-API til WordPress-plugins.
 * Version:           1.2.1
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Plugin Controller
 * License:           GPL-2.0-or-later
 * Text Domain:       plugin-controller
 * Domain Path:       /languages
 *
 * @package PluginController
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PC_PLUGIN_VERSION', '1.2.1' );
define( 'PC_PLUGIN_FILE', __FILE__ );
define( 'PC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once PC_PLUGIN_DIR . 'includes/class-plugin-controller.php';
require_once PC_PLUGIN_DIR . 'includes/class-plugin-controller-access.php';
require_once PC_PLUGIN_DIR . 'includes/class-plugin-controller-pwa.php';
require_once PC_PLUGIN_DIR . 'includes/class-plugin-controller-notes.php';

/**
 * Registers a source of live notes. The slug is the source's local-access key.
 *
 * @param string   $slug Local-access key.
 * @param string   $label Source label shown on the board.
 * @param callable $callback Returns notes with id, title and content, or WP_Error.
 * @return bool
 */
function pc_register_note_provider( string $slug, string $label, callable $callback ): bool {
	return PC_Plugin_Controller_Notes::register( $slug, $label, $callback );
}

/**
 * Returns live notes the current local user is allowed to see, and any errors.
 *
 * @return array{notes: array, errors: array}
 */
function pc_get_live_notes(): array {
	return PC_Plugin_Controller_Notes::get_notes();
}

/**
 * Saves the current local user's subscription to an automatic note.
 *
 * @param string $key     Subscription key.
 * @param bool   $enabled Whether the user subscribes.
 * @return void
 */
function pc_set_note_subscription( string $key, bool $enabled ): void {
	PC_Plugin_Controller_Notes::set_subscription( $key, $enabled );
}

/**
 * Checks whether the current local user subscribes to an automatic note.
 *
 * @param string $key Subscription key.
 * @return bool
 */
function pc_has_note_subscription( string $key ): bool {
	return PC_Plugin_Controller_Notes::has_subscription( $key );
}

/**
 * Saves a choice about the current local user's automatic notes.
 *
 * @param string $key   Preference key.
 * @param string $value Value already validated by the caller.
 * @return void
 */
function pc_set_note_preference( string $key, string $value ): void {
	PC_Plugin_Controller_Notes::set_preference( $key, $value );
}

/**
 * Returns a note choice for the current local user, or an empty string.
 *
 * @param string $key Preference key.
 * @return string
 */
function pc_get_note_preference( string $key ): string {
	return PC_Plugin_Controller_Notes::get_preference( $key );
}

/**
 * Registers an app that can be installed on a phone, without clashing with other apps.
 *
 * Required arguments: slug, name, shortcode. Optional: short_name, description,
 * theme_color, background_color, icon_192, icon_512, orientation, scope.
 *
 * @param array<string, mixed> $args App configuration.
 * @return bool Whether the app was registered.
 */
function pc_register_pwa( array $args ): bool {
	return PC_Plugin_Controller_Pwa::register_app( $args );
}

/**
 * Runs when the plugin is activated.
 *
 * @return void
 */
function pc_activate_plugin() {
	set_transient( 'pc_activation_notice', true, 5 * MINUTE_IN_SECONDS );
}
register_activation_hook( PC_PLUGIN_FILE, 'pc_activate_plugin' );

/**
 * Runs when the plugin is deactivated.
 *
 * @return void
 */
function pc_deactivate_plugin() {
	delete_transient( 'pc_activation_notice' );
}
register_deactivation_hook( PC_PLUGIN_FILE, 'pc_deactivate_plugin' );

/**
 * Starts the plugin.
 *
 * @return void
 */
function pc_bootstrap_plugin() {
	$plugin = new PC_Plugin_Controller();
	$plugin->init();

	$access = new PC_Plugin_Controller_Access();
	$access->init();

	$pwa = new PC_Plugin_Controller_Pwa();
	$pwa->init();
}
add_action( 'plugins_loaded', 'pc_bootstrap_plugin' );

/**
 * Registers a plugin admin page under the shared Plugin Controller menu.
 *
 * Required arguments: slug, title, callback. Optional arguments: capability.
 *
 * @param array<string, mixed> $args Admin page configuration.
 * @return bool Whether the page was registered.
 */
function pc_register_admin_page( array $args ): bool {
	return PC_Plugin_Controller::register_admin_page( $args );
}

/**
 * Registers a settings page under the shared Plugin Controller menu.
 *
 * Required arguments: slug, title, option_name, fields. Optional argument: capability.
 * Supported field types are text, textarea, checkbox, and select.
 *
 * @param array<string, mixed> $args Settings page configuration.
 * @return bool Whether the page was registered.
 */
function pc_register_settings_page( array $args ): bool {
	return PC_Plugin_Controller::register_settings_page( $args );
}

/**
 * Gets the authenticated local user's WordPress user ID.
 *
 * @return int Zero when no valid local login is active.
 */
function pc_get_local_access_user_id(): int {
	return PC_Plugin_Controller_Access::get_authenticated_user_id();
}

/**
 * Renders the shared local login form for a frontend plugin.
 *
 * @return string Login form markup.
 */
function pc_render_local_access_form(): string {
	return PC_Plugin_Controller_Access::render_login_form();
}

/**
 * Renders a reusable app navigation menu.
 *
 * @param array<int, array{label: string, url: string, browser_only?: bool}> $links Menu links.
 * @param string                                         $icon  Text or symbol shown on the toggle.
 * @param string                                         $label Accessible menu name.
 * @return string Menu markup, or an empty string for invalid input.
 */
function pc_render_app_menu( array $links, string $icon = '☰', string $label = '' ): string {
	if ( empty( $links ) || '' === trim( $icon ) ) {
		_doing_it_wrong( __FUNCTION__, esc_html__( 'Menuen skal have et ikon og mindst ét link.', 'plugin-controller' ), PC_PLUGIN_VERSION );
		return '';
	}

	foreach ( $links as $link ) {
		if ( ! is_array( $link ) || ! isset( $link['label'], $link['url'] ) || ! is_string( $link['label'] ) || ! is_string( $link['url'] ) || ( isset( $link['browser_only'] ) && ! is_bool( $link['browser_only'] ) ) || '' === trim( $link['label'] ) || '' === esc_url( $link['url'] ) ) {
			_doing_it_wrong( __FUNCTION__, esc_html__( 'Hvert menupunkt skal have en tekst og en gyldig URL.', 'plugin-controller' ), PC_PLUGIN_VERSION );
			return '';
		}
	}

	$label = '' !== trim( $label ) ? $label : __( 'Menu', 'plugin-controller' );
	wp_enqueue_style( 'pc-app-launcher', PC_PLUGIN_URL . 'assets/css/plugin-controller-apps.css', array(), PC_PLUGIN_VERSION );

	ob_start();
	?>
	<details class="pc-app-menu">
		<summary class="pc-app-menu__toggle" aria-label="<?php echo esc_attr( $label ); ?>"><span aria-hidden="true"><?php echo esc_html( $icon ); ?></span></summary>
		<nav class="pc-app-menu__links" aria-label="<?php echo esc_attr( $label ); ?>">
			<?php foreach ( $links as $link ) : ?>
				<a<?php echo ! empty( $link['browser_only'] ) ? ' class="pc-app-menu__browser-only"' : ''; ?> href="<?php echo esc_url( $link['url'] ); ?>"><?php echo esc_html( $link['label'] ); ?></a>
			<?php endforeach; ?>
			<?php echo PC_Plugin_Controller_Access::render_logout_form(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Form fields and labels are escaped; nonce is generated by WordPress. ?>
		</nav>
	</details>
	<?php
	return (string) ob_get_clean();
}

/**
 * Renders information about an app and Plugin Controller.
 *
 * @param string $plugin_file Main app plugin file, if registered.
 * @param string $app_title   Registered app title.
 * @param string $return_url  URL back to the app.
 * @return string
 */
function pc_render_app_about( string $plugin_file, string $app_title, string $return_url ): string {
	$headers = array(
		'name'        => 'Plugin Name',
		'version'     => 'Version',
		'author'      => 'Author',
		'description' => 'Description',
	);
	$app        = '' !== $plugin_file && is_readable( $plugin_file ) ? get_file_data( $plugin_file, $headers ) : array();
	$controller = get_file_data( PC_PLUGIN_FILE, $headers );
	$plugins    = array(
		array( 'title' => $app_title, 'data' => $app ),
		array( 'title' => __( 'Plugin Controller', 'plugin-controller' ), 'data' => $controller ),
	);

	wp_enqueue_style( 'pc-app-launcher', PC_PLUGIN_URL . 'assets/css/plugin-controller-apps.css', array(), PC_PLUGIN_VERSION );
	ob_start();
	?>
	<section class="pc-app-about" aria-labelledby="pc-app-about-title">
		<h2 id="pc-app-about-title"><?php esc_html_e( 'Om appen', 'plugin-controller' ); ?></h2>
		<?php foreach ( $plugins as $plugin ) : ?>
			<h3><?php echo esc_html( $plugin['title'] ); ?></h3>
			<?php if ( empty( $plugin['data'] ) ) : ?>
				<p><?php esc_html_e( 'Pluginoplysninger er ikke tilgængelige.', 'plugin-controller' ); ?></p>
			<?php else : ?>
				<dl>
					<dt><?php esc_html_e( 'Version', 'plugin-controller' ); ?></dt>
					<dd><?php echo esc_html( '' !== $plugin['data']['version'] ? $plugin['data']['version'] : __( 'Ikke angivet', 'plugin-controller' ) ); ?></dd>
					<dt><?php esc_html_e( 'Udvikler', 'plugin-controller' ); ?></dt>
					<dd><?php echo esc_html( '' !== $plugin['data']['author'] ? $plugin['data']['author'] : __( 'Ikke angivet', 'plugin-controller' ) ); ?></dd>
				</dl>
				<?php if ( '' !== $plugin['data']['description'] ) : ?>
					<p><?php echo esc_html( $plugin['data']['description'] ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		<?php endforeach; ?>
		<p><a href="<?php echo esc_url( $return_url ); ?>"><?php esc_html_e( 'Tilbage til appen', 'plugin-controller' ); ?></a></p>
	</section>
	<?php
	return (string) ob_get_clean();
}

/**
 * Registers app-specific links and a menu icon for the shared launcher.
 *
 * @param string   $slug     Registered app key.
 * @param callable $callback Returns an array of menu links for the current request.
 * @param string   $icon     Menu toggle symbol.
 * @param string   $label    Accessible menu name.
 * @return bool
 */
function pc_register_app_menu( string $slug, callable $callback, string $icon = '☰', string $label = '' ): bool {
	return PC_Plugin_Controller_Access::register_app_menu( $slug, $callback, $icon, $label );
}

/**
 * Checks whether an app shortcode is currently rendered in the launcher.
 *
 * @param string $slug Registered app key.
 * @return bool
 */
function pc_is_rendering_app( string $slug ): bool {
	return PC_Plugin_Controller_Access::is_rendering_app( $slug );
}

/**
 * Registers a plugin that local users can be granted access to.
 *
 * @param string $slug  Unique plugin key.
 * @param string               $title     Name shown on the Local Access page.
 * @param string               $shortcode Frontend shortcode rendered by the app launcher.
 * @param array<string, string> $icons     Optional icon URLs with 192 and 512 keys.
 * @param string               $plugin_file Main plugin file for the about view.
 * @return bool Whether the plugin was registered.
 */
function pc_register_access_plugin( string $slug, string $title, string $shortcode = '', array $icons = array(), string $plugin_file = '' ): bool {
	return PC_Plugin_Controller_Access::register_plugin( $slug, $title, $shortcode, $icons, $plugin_file );
}

/**
 * Checks whether the logged-in local user has access to a registered plugin.
 *
 * @param string $slug Plugin key.
 * @return bool
 */
function pc_local_user_can_access( string $slug ): bool {
	return PC_Plugin_Controller_Access::user_can_access( $slug );
}

/**
 * Returns a plugin's access settings for the authenticated local user.
 *
 * @param string $slug Plugin key.
 * @return array<string, mixed>|null
 */
function pc_get_local_access_plugin_data( string $slug ): ?array {
	return PC_Plugin_Controller_Access::get_user_plugin_data( $slug );
}

/**
 * Returns configured local users without exposing their access credentials.
 *
 * @return array<int, string> User IDs and display names.
 */
function pc_get_local_access_users(): array {
	return PC_Plugin_Controller_Access::get_local_users();
}
