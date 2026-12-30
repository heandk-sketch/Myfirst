<?php
/**
 * Run with: php tests/https-notice-test.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ );

$pc_https_test = array(
	'admin' => true,
	'home'  => 'https',
	'site'  => 'https',
	'ssl'   => true,
	'admin_context' => false,
	'entries' => array(
		array(
			'user_id'       => 1,
			'passcode_hash' => 'test-hash',
			'plugins'       => array(),
			'plugin_data'   => array(),
		),
	),
);

function current_user_can( string $capability ): bool {
	return $GLOBALS['pc_https_test']['admin'];
}
function get_option( string $name, $default = false ) {
	return 'pc_local_access_entries' === $name ? $GLOBALS['pc_https_test']['entries'] : $default;
}
function get_userdata( int $user_id ) {
	return 1 === $user_id ? (object) array( 'ID' => 1, 'display_name' => 'Test user' ) : false;
}
function absint( $value ): int {
	return abs( (int) $value );
}
function sanitize_key( string $value ): string {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) );
}
function home_url( string $path = '/', ?string $scheme = null ): string {
	return ( $scheme ?? $GLOBALS['pc_https_test']['home'] ) . '://example.test' . $path;
}
function site_url( string $path = '/', ?string $scheme = null ): string {
	return ( $scheme ?? $GLOBALS['pc_https_test']['site'] ) . '://admin.example.test' . $path;
}
function wp_parse_url( string $url, int $component = -1 ) {
	return parse_url( $url, $component );
}
function is_admin(): bool {
	return $GLOBALS['pc_https_test']['admin_context'];
}
function is_ssl(): bool {
	return $GLOBALS['pc_https_test']['ssl'];
}
function wp_unslash( string $value ): string {
	return $value;
}
function wp_validate_redirect( string $url, string $fallback ): string {
	return $url;
}
function esc_url( string $url ): string {
	return htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' );
}
function esc_attr( string $value ): string {
	return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' );
}
function wp_nonce_field( string $action, string $name ): string {
	return '<input type="hidden" name="' . esc_attr( $name ) . '" />';
}
function esc_html_e( string $text, string $domain ): void {
	echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}
function esc_html( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}
function esc_html__( string $text, string $domain ): string {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}
function pc_https_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

require dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'class-plugin-controller.php';
require dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'class-plugin-controller-access.php';

$controller = new PC_Plugin_Controller();
ob_start();
$controller->display_https_notice();
$output = (string) ob_get_clean();
pc_https_assert( '' === $output, 'HTTPS should not produce a warning.' );

$GLOBALS['pc_https_test']['home'] = 'http';
ob_start();
$controller->display_https_notice();
$output = (string) ob_get_clean();
pc_https_assert( str_contains( $output, 'notice-warning' ), 'An HTTP site URL should produce a warning.' );

$GLOBALS['pc_https_test']['home'] = 'https';
$GLOBALS['pc_https_test']['ssl']  = false;
ob_start();
$controller->display_https_notice();
$output = (string) ob_get_clean();
pc_https_assert( str_contains( $output, 'notice-warning' ), 'An insecure current connection should produce a warning.' );

$GLOBALS['pc_https_test']['home'] = 'http';
$_SERVER['REQUEST_URI'] = '/pc-app/123/calendar/?a=1&b=2';
$login_markup = PC_Plugin_Controller_Access::render_login_form();
pc_https_assert(
	str_contains( $login_markup, 'pc-https-warning' ) && str_contains( $login_markup, '<form method="post">'),
	'The login form should show the HTTPS warning before login.'
);
pc_https_assert(
	str_contains( $login_markup, 'href="https://example.test/pc-app/123/calendar/?a=1&amp;b=2">Til HTTPS</a>' ),
	'The warning should link to the current page over HTTPS, preserving the query.'
);

$_SERVER['REQUEST_URI'] = '//evil.example/path';
pc_https_assert(
	str_contains( PC_Plugin_Controller::get_https_notice(), 'href="https://example.test/"' ),
	'An invalid request URI must fall back to the trusted site URL.'
);

$GLOBALS['pc_https_test']['admin_context'] = true;
$_SERVER['REQUEST_URI'] = '/wp-admin/options-general.php';
pc_https_assert(
	str_contains( PC_Plugin_Controller::get_https_notice(), 'href="https://admin.example.test/wp-admin/options-general.php"' ),
	'The admin link should use the WordPress site host.'
);

$GLOBALS['pc_https_test']['home'] = 'https';
$GLOBALS['pc_https_test']['admin'] = false;
ob_start();
$controller->display_https_notice();
$output = (string) ob_get_clean();
pc_https_assert( '' === $output, 'The warning should be hidden from non-administrators.' );

echo "Plugin Controller HTTPS notice tests passed.\n";
