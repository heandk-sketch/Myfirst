<?php
/**
 * Standalone checks for local-access passcodes and login limits.
 *
 * Run with: php tests/local-access-test.php
 */

if ( 'cli' !== PHP_SAPI ) {
	http_response_code( 403 );
	exit;
}

define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );

$pc_test_options = array();

class PC_Test_Database {
	public string $prefix = 'wp_';

	public function prepare( string $query, string $value ): string {
		return $query;
	}

	public function get_var( string $query ): string {
		return '1';
	}
}

$wpdb = new PC_Test_Database();

function get_option( $name, $default = false ) {
	global $pc_test_options;
	return $pc_test_options[ $name ] ?? $default;
}

function add_option( $name, $value, $deprecated = '', $autoload = null ): bool {
	global $pc_test_options;
	if ( isset( $pc_test_options[ $name ] ) ) {
		return false;
	}
	$pc_test_options[ $name ] = $value;
	return true;
}

function update_option( $name, $value, $autoload = null ): bool {
	global $pc_test_options;
	$pc_test_options[ $name ] = $value;
	return true;
}

function delete_option( $name ): bool {
	global $pc_test_options;
	unset( $pc_test_options[ $name ] );
	return true;
}

function wp_check_password( $password, $hash ): bool {
	return password_verify( $password, $hash );
}

function wp_hash_password( $password ): string {
	return password_hash( $password, PASSWORD_DEFAULT );
}

function current_user_can( $capability ): bool {
	return true;
}

function check_admin_referer( $action, $name ): void {}
function wp_unslash( $value ) { return $value; }
function absint( $value ): int { return abs( (int) $value ); }
function get_userdata( $user_id ) { return $user_id > 0 ? (object) array( 'ID' => $user_id, 'display_name' => 'User ' . $user_id ) : false; }
function sanitize_key( $value ): string { return $value; }
function sanitize_text_field( $value ): string { return $value; }
function wp_nonce_field( $action, $name, $referer = true, $echo = true ): string { return '<input type="hidden" name="' . $name . '" value="nonce-' . $action . '" />'; }
function wp_salt( $scheme ): string { return 'test-salt'; }
function is_ssl(): bool { return true; }
function esc_html__( $text, $domain ): string { return $text; }
function esc_url( $url ): string { return htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' ); }
function home_url( $path = '/' ): string { return 'https://example.test' . $path; }
function wp_validate_redirect( $url, $fallback ): string { return str_starts_with( $url, 'https://example.test/' ) ? $url : $fallback; }
function wp_die( $message ): void { throw new RuntimeException( $message ); }
function admin_url( $path ): string { return $path; }
function add_query_arg( $args, $url ): string { return $url; }
function wp_safe_redirect( $url ): void { throw new RuntimeException( 'redirect' ); }
function apply_filters( $name, $value, ...$args ) { return isset( $GLOBALS['pc_test_filter'] ) ? $GLOBALS['pc_test_filter']( $value, ...$args ) : $value; }
function is_wp_error( $value ): bool { return false; }

require_once dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'class-plugin-controller-access.php';

function pc_test_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

$pc_test_authenticate = new ReflectionMethod( PC_Plugin_Controller_Access::class, 'authenticate_local_user' );
$pc_test_hash         = wp_hash_password( 'existing-short' );
for ( $pc_test_attempt = 1; $pc_test_attempt <= 4; $pc_test_attempt++ ) {
	pc_test_assert( 'invalid' === $pc_test_authenticate->invoke( null, 1, 'wrong', $pc_test_hash ), 'Failed attempt should be rejected.' );
}
pc_test_assert( 'locked' === $pc_test_authenticate->invoke( null, 1, 'wrong', $pc_test_hash ), 'Fifth failure must lock the account.' );
pc_test_assert( $pc_test_options['pc_local_attempts_1']['locked_until'] >= time() + 899, 'Lock must last 15 minutes.' );
pc_test_assert( 'locked' === $pc_test_authenticate->invoke( null, 1, 'existing-short', $pc_test_hash ), 'Correct passcode must not bypass the lock.' );
for ( $pc_test_attempt = 1; $pc_test_attempt <= 4; $pc_test_attempt++ ) {
	pc_test_assert( 'invalid' === $pc_test_authenticate->invoke( null, 2, 'wrong', $pc_test_hash ), 'Another account must have its own counter.' );
}
pc_test_assert( 'success' === $pc_test_authenticate->invoke( null, 2, 'existing-short', $pc_test_hash ), 'Correct fifth attempt on another account must succeed.' );
$pc_test_options['pc_local_attempts_1']['locked_until'] = time() - 1;
$pc_test_options['pc_local_attempts_1']['expires']      = time() - 1;
pc_test_assert( 'success' === $pc_test_authenticate->invoke( null, 1, 'existing-short', $pc_test_hash ), 'Existing short passcode should work after the lock expires.' );
pc_test_assert( ! isset( $pc_test_options['pc_local_attempts_1'] ), 'Successful login must clear failures.' );
pc_test_assert( 'invalid' === $pc_test_authenticate->invoke( null, 1, 'wrong', $pc_test_hash ), 'Failure after successful login should start over.' );
pc_test_assert( 1 === $pc_test_options['pc_local_attempts_1']['count'], 'Failure counter did not reset.' );

$pc_test_options['pc_local_access_entries'] = array(
	array( 'user_id' => 1, 'passcode_hash' => $pc_test_hash, 'plugins' => array() ),
);
$_POST = array(
	'pc_local_user'     => array( 1 => '1' ),
	'pc_local_passcode' => array( 1 => '' ),
);
$pc_test_access = new PC_Plugin_Controller_Access();
foreach ( array( array( '', true ), array( '12345678901234', false ), array( '123456789012345', true ), array( ' 123456789012345', false ), array( str_repeat( 'a', 4097 ), false ), array( str_repeat( "\xc3\xa6", 14 ), false ), array( str_repeat( "\xc3\xa6", 15 ), true ) ) as $pc_test_case ) {
	list( $pc_test_passcode, $pc_test_valid ) = $pc_test_case;
	$_POST['pc_local_passcode'][1] = $pc_test_passcode;
	try {
		$pc_test_access->save_settings();
		throw new RuntimeException( 'Save unexpectedly returned.' );
	} catch ( RuntimeException $pc_test_exception ) {
		$pc_test_expected = $pc_test_valid ? 'redirect' : 'Nye adgangskoder skal indeholde mindst 15 tegn, højst 4096 bytes og må ikke begynde eller slutte med mellemrum.';
		pc_test_assert( $pc_test_expected === $pc_test_exception->getMessage(), 'Passcode length validation returned an unexpected result.' );
	}
	if ( '' === $pc_test_passcode ) {
		pc_test_assert( $pc_test_hash === $pc_test_options['pc_local_access_entries'][0]['passcode_hash'], 'Blank passcode must preserve the existing hash.' );
	}
}

$pc_test_options['pc_local_access_entries'] = array(
	array( 'user_id' => 1, 'passcode_hash' => $pc_test_hash, 'plugins' => array( 'inactive-plugin' ), 'plugin_data' => array( 'inactive-plugin' => array( 'account_id' => 'one' ) ) ),
	array( 'user_id' => 2, 'passcode_hash' => $pc_test_hash, 'plugins' => array(), 'plugin_data' => array( 'another-plugin' => array( 'account_id' => 'two' ) ) ),
);
$_POST = array(
	'pc_local_user'     => array( 1 => '2', 2 => '1' ),
	'pc_local_passcode' => array( 1 => '', 2 => '' ),
);
try {
	$pc_test_access->save_settings();
	throw new RuntimeException( 'Save unexpectedly returned.' );
} catch ( RuntimeException $pc_test_exception ) {
	pc_test_assert( 'redirect' === $pc_test_exception->getMessage(), 'Moving users between slots must succeed.' );
}
pc_test_assert( 'two' === $pc_test_options['pc_local_access_entries'][0]['plugin_data']['another-plugin']['account_id'], 'Plugin data must follow the user, not the slot.' );
pc_test_assert( 'one' === $pc_test_options['pc_local_access_entries'][1]['plugin_data']['inactive-plugin']['account_id'], 'Inactive plugin data must be retained for its user.' );
pc_test_assert( in_array( 'inactive-plugin', $pc_test_options['pc_local_access_entries'][1]['plugins'], true ), 'Inactive plugin grants must be retained.' );
pc_test_assert( array( 2 => 'User 2', 1 => 'User 1' ) === PC_Plugin_Controller_Access::get_local_users(), 'Local user lookup must return names and IDs without exposing access data.' );

$pc_test_set_cookie = new ReflectionMethod( PC_Plugin_Controller_Access::class, 'set_auth_cookie' );
$pc_test_set_cookie->invoke( null, 1, $pc_test_hash );
$pc_test_cookie = $_COOKIE['pc_local_auth'];
pc_test_assert( 1 === PC_Plugin_Controller_Access::get_authenticated_user_id(), 'A new signed session must authenticate.' );
$_SERVER['REQUEST_URI'] = '/pc-app/7/controller-calendar/?cm_month=2026-12';
$pc_test_logout_form = PC_Plugin_Controller_Access::render_logout_form();
pc_test_assert( str_contains( $pc_test_logout_form, 'name="pc_local_action" value="logout"' ) && str_contains( $pc_test_logout_form, 'name="pc_local_nonce" value="nonce-pc_local_logout"' ) && str_contains( $pc_test_logout_form, 'https://example.test/pc-app/7/controller-calendar/?cm_month=2026-12' ) && str_contains( $pc_test_logout_form, '>Log ud</button>' ), 'Authenticated app menus must render a nonce-protected logout form returning to the current app URL.' );

$_POST = array(
	'pc_local_user'     => array( 1 => '1', 2 => '2' ),
	'pc_local_passcode' => array( 1 => '', 2 => '' ),
);
try {
	$pc_test_access->save_settings();
} catch ( RuntimeException $pc_test_exception ) {
	pc_test_assert( 'redirect' === $pc_test_exception->getMessage(), 'Saving unchanged passcodes must succeed.' );
}
pc_test_assert( 1 === PC_Plugin_Controller_Access::get_authenticated_user_id(), 'Saving an unchanged passcode must preserve the session.' );

$_POST['pc_local_passcode'][1] = 'new-secure-passcode';
try {
	$pc_test_access->save_settings();
} catch ( RuntimeException $pc_test_exception ) {
	pc_test_assert( 'redirect' === $pc_test_exception->getMessage(), 'Changing the passcode must succeed.' );
}
pc_test_assert( 0 === PC_Plugin_Controller_Access::get_authenticated_user_id(), 'Changing the passcode must revoke the old session.' );
$pc_test_new_hash = $pc_test_options['pc_local_access_entries'][0]['passcode_hash'];
$pc_test_set_cookie->invoke( null, 1, $pc_test_new_hash );
pc_test_assert( 1 === PC_Plugin_Controller_Access::get_authenticated_user_id(), 'A session signed with the new passcode hash must authenticate.' );

$pc_test_parts = explode( '|', $pc_test_cookie );
$pc_test_payload = $pc_test_parts[0] . '|' . $pc_test_parts[1];
$_COOKIE['pc_local_auth'] = $pc_test_payload . '|' . hash_hmac( 'sha256', $pc_test_payload, wp_salt( 'auth' ) );
pc_test_assert( 0 === PC_Plugin_Controller_Access::get_authenticated_user_id(), 'Legacy sessions must not bypass passcode-bound signatures.' );
unset( $pc_test_options['pc_local_access_entries'][0] );
$pc_test_set_cookie->invoke( null, 1, $pc_test_new_hash );
pc_test_assert( 0 === PC_Plugin_Controller_Access::get_authenticated_user_id(), 'Removing a local user must revoke the session.' );
pc_test_assert( '' === PC_Plugin_Controller_Access::render_logout_form(), 'Logged-out users must not receive a logout form.' );

echo "Local access tests passed.\n";
