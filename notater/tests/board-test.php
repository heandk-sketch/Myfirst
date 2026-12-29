<?php
/**
 * Standalone regression test: php tests/board-test.php
 */

define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'NOTATER_PLUGIN_FILE', __FILE__ );
define( 'NOTATER_PLUGIN_URL', 'https://example.test/notater/' );
define( 'NOTATER_VERSION', '0.1.0' );

class Notater_Test_Stop extends RuntimeException {}
class Notater_Test_Json extends RuntimeException {
	public function __construct( public bool $success, public array $data, public int $status ) {}
}
class WP_Error {
	public function __construct( private string $code, private string $message, private int $status ) {}
	public function get_error_message(): string { return $this->message; }
	public function get_error_data(): int { return $this->status; }
}

class Notater_Test_DB {
	public string $prefix = 'wp_';
	public string $last_error = '';
	public bool $fail_insert = false;
	public bool $fail_read = false;
	public bool $fail_upgrade = false;
	public bool $has_title = false;
	public array $notes = array();

	public function get_charset_collate(): string { return ''; }
	public function prepare( string $sql, string $value ): string { return str_replace( '%s', "'$value'", $sql ); }
	public function get_var( string $sql ): ?string { return $this->has_title ? 'title' : null; }

	public function insert( string $table, array $data, array $formats ): int|false {
		if ( $this->fail_insert ) {
			return false;
		}
		$data['id'] = count( $this->notes ) + 1;
		$this->notes[] = $data;
		return 1;
	}

	public function get_results( string $sql, string $format ): ?array {
		$this->last_error = $this->fail_read ? 'read failed' : '';
		return $this->fail_read ? null : array_reverse( $this->notes );
	}
}

$wpdb = new Notater_Test_DB();
$notater_test_user = 1;
$notater_test_access = true;
$notater_test_options = array();
$notater_test_hooks = array();
$notater_test_ajax = false;
function dbDelta( string $sql ): void {
	global $wpdb;
	if ( $wpdb->fail_upgrade ) {
		return;
	}
	$wpdb->has_title = true;
	foreach ( $wpdb->notes as &$note ) {
		$note['title'] = $note['title'] ?? '';
	}
}
function update_option( string $name, mixed $value ): void { $GLOBALS['notater_test_options'][ $name ] = $value; }
function get_option( string $name ): mixed { return $GLOBALS['notater_test_options'][ $name ] ?? false; }
function add_action( string $name, mixed $callback ): void { $GLOBALS['notater_test_hooks'][] = $name; }
function add_shortcode( string $name, mixed $callback ): void {}
function pc_register_access_plugin( mixed ...$args ): bool { return true; }
function pc_get_local_access_user_id(): int { return $GLOBALS['notater_test_user']; }
function pc_local_user_can_access( string $slug ): bool { return 'notater' === $slug && $GLOBALS['notater_test_access']; }
function pc_render_local_access_form(): string { return 'login form'; }
function wp_doing_ajax(): bool { return $GLOBALS['notater_test_ajax']; }
function is_wp_error( mixed $value ): bool { return $value instanceof WP_Error; }
function wp_send_json_error( array $data, int $status ): void { throw new Notater_Test_Json( false, $data, $status ); }
function wp_send_json_success( array $data ): void { throw new Notater_Test_Json( true, $data, 200 ); }
function admin_url( string $path ): string { return 'https://example.test/wp-admin/' . $path; }
function __( string $text, string $domain ): string { return $text; }
function esc_html__( string $text, string $domain ): string { return esc_html( $text ); }
function esc_html_e( string $text, string $domain ): void { echo esc_html( $text ); }
function esc_html( string $text ): string { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( string $text ): string { return esc_html( $text ); }
function esc_textarea( string $text ): string { return esc_html( $text ); }
function esc_url( string $url ): string { return esc_html( $url ); }
function esc_url_raw( string $url ): string { return $url; }
function wp_unslash( mixed $value ): mixed { return $value; }
function sanitize_text_field( string $value ): string { return trim( strip_tags( $value ) ); }
function sanitize_textarea_field( string $value ): string { return strip_tags( $value ); }
function sanitize_key( string $value ): string { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) ); }
function wp_verify_nonce( string $nonce, string $action ): bool { return $nonce === 'nonce-' . $action; }
function wp_nonce_field( string $action, string $name ): void { echo '<input name="' . esc_attr( $name ) . '" />'; }
function wp_die( string $message, string $title, array $args ): void { throw new Notater_Test_Stop( $message, $args['response'] ); }
function current_time( string $format ): string { return '2026-12-29 12:00:00'; }
function home_url( string $path ): string { return 'https://example.test' . $path; }
function wp_validate_redirect( string $url, string $fallback ): string { return str_starts_with( $url, 'https://example.test/' ) ? $url : $fallback; }
function add_query_arg( string $key, string $value, string $url ): string { return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . $key . '=' . $value; }
function remove_query_arg( string $key, string $url ): string { return $url; }
function wp_safe_redirect( string $url ): void { throw new Notater_Test_Stop( $url ); }
function wp_enqueue_style( string $handle, string $url, array $deps, string $version ): void {}
function wp_enqueue_script( string $handle, string $url, array $deps, string $version, bool $footer ): void {}
function esc_attr_e( string $text, string $domain ): void { echo esc_attr( $text ); }
function get_userdata( int $id ): object|false { return (object) array( 'display_name' => 1 === $id ? 'Anna' : 'Bo' ); }

require dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'class-notater-board.php';

function notater_test_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

function notater_test_submit( Notater_Board $board, string $content, string $nonce = 'nonce-notater_add_1', string $title = 'Indkøb' ): ?Notater_Test_Stop {
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_POST = array(
		'notater_action'     => 'add_note',
		'notater_nonce'      => $nonce,
		'notater_title'      => $title,
		'notater_content'    => $content,
		'notater_return_url' => 'https://example.test/apps/?pc_app=notater',
	);
	try {
		$board->handle_submission();
	} catch ( Notater_Test_Stop $stop ) {
		return $stop;
	}
	return null;
}

function notater_test_ajax_submit( array $data ): Notater_Test_Json {
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_POST = $data;
	try {
		( new Notater_Board() )->handle_ajax_submission();
	} catch ( Notater_Test_Json $result ) {
		return $result;
	}
	throw new RuntimeException( 'AJAX submission did not return JSON.' );
}

$_SERVER['REQUEST_URI'] = '/apps/?pc_app=notater';
$_GET = array();
$wpdb->notes = array( array( 'id' => 1, 'user_id' => 1, 'content' => 'En gammel seddel' ) );
$wpdb->fail_upgrade = true;
( new Notater_Board() )->init();
notater_test_assert( false === get_option( 'notater_db_version' ) && in_array( 'admin_notices', $notater_test_hooks, true ), 'A failed upgrade must be reported and remain retryable.' );
$wpdb->fail_upgrade = false;
( new Notater_Board() )->init();
notater_test_assert( '2' === get_option( 'notater_db_version' ) && 'En gammel seddel' === $wpdb->notes[0]['content'], 'The schema upgrade must preserve existing notes.' );
notater_test_assert( in_array( 'wp_ajax_notater_create', $notater_test_hooks, true ) && in_array( 'wp_ajax_nopriv_notater_create', $notater_test_hooks, true ), 'Local users must be able to submit whether or not they are logged in to WordPress.' );
$legacy = ( new Notater_Board() )->render();
notater_test_assert( str_contains( $legacy, '>Ældre notat</h3>' ) && str_contains( $legacy, '>En gammel seddel</p>' ), 'Legacy content must remain available under a generic title.' );
$wpdb->notes = array();
$board = new Notater_Board();
$result = notater_test_submit( $board, "Husk mælk\nog brød" );
notater_test_assert( $result && str_contains( $result->getMessage(), 'pc_app=notater&notater_status=saved' ), 'A successful save must return to the selected app.' );
notater_test_assert( 1 === count( $wpdb->notes ) && 'Indkøb' === $wpdb->notes[0]['title'] && "Husk mælk\nog brød" === $wpdb->notes[0]['content'], 'A note must be persisted with its title and line breaks.' );

$notater_test_user = 2;
$rendered = ( new Notater_Board() )->render();
notater_test_assert( str_contains( $rendered, '>Indkøb</h3>' ) && str_contains( $rendered, 'Husk mælk' ), 'Another authorized user must see the shared note.' );
notater_test_assert( str_contains( $rendered, '<details class="notater-note__details">' ) && str_contains( $rendered, '<dialog class="notater-dialog"' ), 'Content must be closed by default and readable without JavaScript.' );
notater_test_assert( str_contains( $rendered, '<details class="notater-compose"' ) && str_contains( $rendered, '<form class="notater-compose__form"' ) && str_contains( $rendered, '<dialog class="notater-compose-dialog"' ), 'The creation form must work without JavaScript and provide a dialog for enhancement.' );
$notater_test_access = false;
notater_test_assert( ! str_contains( ( new Notater_Board() )->render(), 'Husk mælk' ), 'A user without access must not see the note.' );
$denied = notater_test_submit( new Notater_Board(), 'No access' );
notater_test_assert( $denied && 403 === $denied->getCode() && 1 === count( $wpdb->notes ), 'A user without access must not create notes.' );
$notater_test_user = 0;
notater_test_assert( 'login form' === ( new Notater_Board() )->render(), 'Visitors must be prompted to log in.' );

$notater_test_user = 1;
$notater_test_access = true;
$denied = notater_test_submit( new Notater_Board(), 'Invalid nonce', 'wrong' );
notater_test_assert( $denied && 403 === $denied->getCode() && 1 === count( $wpdb->notes ), 'Invalid nonces must be rejected.' );
foreach ( array( str_repeat( 'ø', 1001 ) ) as $invalid ) {
	$board = new Notater_Board();
	notater_test_submit( $board, $invalid );
	notater_test_assert( str_contains( $board->render(), 'højst 120 tegn' ) && 1 === count( $wpdb->notes ), 'Overlong content must be rejected.' );
}
foreach ( array( ' ', str_repeat( 'ø', 121 ) ) as $invalid_title ) {
	$board = new Notater_Board();
	notater_test_submit( $board, 'Indhold', 'nonce-notater_add_1', $invalid_title );
	notater_test_assert( str_contains( $board->render(), 'højst 120 tegn' ) && 1 === count( $wpdb->notes ), 'Empty and overlong titles must be rejected.' );
}

$result = notater_test_submit( new Notater_Board(), ' ', 'nonce-notater_add_1', 'Kun overskrift' );
notater_test_assert( $result && '' === $wpdb->notes[1]['content'], 'A note with a title and no content must be saved.' );
$rendered = ( new Notater_Board() )->render();
preg_match( '/<article class="notater-note">.*?Kun overskrift.*?<\/article>/s', $rendered, $title_only );
notater_test_assert( isset( $title_only[0] ) && ! str_contains( $title_only[0], 'notater-note__open' ) && ! str_contains( $title_only[0], 'notater-note__details' ), 'A note without content must not be openable.' );
$result = notater_test_submit( new Notater_Board(), str_repeat( 'ø', 1000 ), 'nonce-notater_add_1', str_repeat( 'ø', 120 ) );
notater_test_assert( $result && count( $wpdb->notes ) === 3, 'Titles of 120 characters and content of 1000 characters must be accepted.' );

$wpdb->fail_insert = true;
$board = new Notater_Board();
notater_test_submit( $board, 'Behold dette udkast' );
$output = $board->render();
notater_test_assert( str_contains( $output, 'kunne ikke gemmes' ) && str_contains( $output, 'Behold dette udkast' ), 'A failed save must show an error and keep the draft.' );
notater_test_assert( str_contains( $output, 'value="Indkøb"' ), 'A failed save must keep the title.' );
$wpdb->fail_insert = false;
$wpdb->notes[0]['content'] = '<script>alert("x")</script>';
$wpdb->notes[0]['title'] = '<img src=x onerror=alert(1)>';
$output = ( new Notater_Board() )->render();
notater_test_assert( ! str_contains( $output, '<script>' ) && ! str_contains( $output, '<img' ), 'Stored titles and content must be escaped.' );
$wpdb->fail_read = true;
notater_test_assert( str_contains( ( new Notater_Board() )->render(), 'kunne ikke hentes' ), 'Read failures must be visible.' );
$wpdb->fail_read = false;

$ajax_data = array(
	'notater_action'  => 'add_note',
	'notater_nonce'   => 'nonce-notater_add_1',
	'notater_title'   => '<b>Ny seddel</b>',
	'notater_content' => 'Fælles besked',
);
$count = count( $wpdb->notes );
$notater_test_ajax = true;
$_POST = $ajax_data;
( new Notater_Board() )->handle_submission();
notater_test_assert( $count === count( $wpdb->notes ), 'The regular form handler must not intercept AJAX requests.' );
$notater_test_access = false;
$response = notater_test_ajax_submit( $ajax_data );
notater_test_assert( ! $response->success && 403 === $response->status && $count === count( $wpdb->notes ), 'AJAX requests must enforce local access.' );
$notater_test_access = true;
$response = notater_test_ajax_submit( array_merge( $ajax_data, array( 'notater_nonce' => 'invalid' ) ) );
notater_test_assert( ! $response->success && 403 === $response->status && $count === count( $wpdb->notes ), 'AJAX requests must verify the nonce.' );
$response = notater_test_ajax_submit( array_merge( $ajax_data, array( 'notater_title' => ' ' ) ) );
notater_test_assert( ! $response->success && 400 === $response->status && $count === count( $wpdb->notes ), 'AJAX requests must validate the title.' );
$wpdb->fail_insert = true;
$response = notater_test_ajax_submit( $ajax_data );
notater_test_assert( ! $response->success && 500 === $response->status && $count === count( $wpdb->notes ), 'AJAX must report database errors without inserting a note.' );
$wpdb->fail_insert = false;
$response = notater_test_ajax_submit( $ajax_data );
notater_test_assert( $response->success && $count + 1 === count( $wpdb->notes ) && str_contains( $response->data['html'], '>Ny seddel</h3>' ) && ! str_contains( $response->data['html'], '<b>' ), 'AJAX must return one safely rendered saved note.' );
$response = notater_test_ajax_submit( array_merge( $ajax_data, array( 'notater_content' => '' ) ) );
notater_test_assert( $response->success && ! str_contains( $response->data['html'], 'notater-note__open' ), 'A note without content returned by AJAX must not be openable.' );

echo "Notater board tests passed.\n";
