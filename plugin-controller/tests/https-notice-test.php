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
);

function current_user_can( string $capability ): bool {
	return $GLOBALS['pc_https_test']['admin'];
}
function home_url( string $path = '/' ): string {
	return $GLOBALS['pc_https_test']['home'] . '://example.test' . $path;
}
function site_url( string $path = '/' ): string {
	return $GLOBALS['pc_https_test']['site'] . '://example.test' . $path;
}
function wp_parse_url( string $url, int $component = -1 ) {
	return parse_url( $url, $component );
}
function is_ssl(): bool {
	return $GLOBALS['pc_https_test']['ssl'];
}
function esc_html_e( string $text, string $domain ): void {
	echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}
function pc_https_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

require dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'class-plugin-controller.php';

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

$GLOBALS['pc_https_test']['admin'] = false;
ob_start();
$controller->display_https_notice();
$output = (string) ob_get_clean();
pc_https_assert( '' === $output, 'The warning should be hidden from non-administrators.' );

echo "Plugin Controller HTTPS notice tests passed.\n";
