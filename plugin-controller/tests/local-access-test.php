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
function get_userdata( $user_id ) { return $user_id > 0 ? (object) array( 'ID' => $user_id ) : false; }
function sanitize_key( $value ): string { return $value; }
function esc_html__( $text, $domain ): string { return $text; }
function wp_die( $message ): void { throw new RuntimeException( $message ); }
function admin_url( $path ): string { return $path; }
function add_query_arg( $args, $url ): string { return $url; }
function wp_safe_redirect( $url ): void { throw new RuntimeException( 'redirect' ); }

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

echo "Local access tests passed.\n";
