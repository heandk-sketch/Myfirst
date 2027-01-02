<?php
/**
 * Standalone regression test: php tests/board-test.php
 */

define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'NOTATER_PLUGIN_FILE', __FILE__ );
define( 'NOTATER_PLUGIN_URL', 'https://example.test/notater/' );
define( 'NOTATER_VERSION', '0.1.0' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

class Notater_Test_Stop extends RuntimeException {}
class Notater_Test_Json extends RuntimeException {
	public function __construct( public bool $success, public array $data, public int $status ) {}
}
class WP_Error {
	public function __construct( private string $code, private string $message, private int $status ) {}
	public function get_error_code(): string { return $this->code; }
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
	public bool $has_lock = false;
	public bool $has_deleted_at = false;
	public bool $has_position = false;
	public bool $has_layer = false;
	public bool $fail_delete = false;
	public bool $fail_live_update = false;
	public ?int $fail_position_id = null;
	public string $engine = 'InnoDB';
	private ?array $transaction_notes = null;
	private ?array $transaction_live_positions = null;
	public int $insert_id = 0;
	public array $notes = array();
	public array $live_positions = array();

	public function get_charset_collate(): string { return ''; }
	public function get_row( string $sql, string $format ): ?array {
		if ( str_starts_with( $sql, 'SHOW TABLE STATUS WHERE Name =' ) ) {
			return array( 'Engine' => $this->engine );
		}
		throw new RuntimeException( 'Unexpected row query: ' . $sql );
	}
	public function prepare( string $sql, mixed ...$values ): string {
		foreach ( $values as $value ) {
			$sql = preg_replace( '/%[sd]/', is_int( $value ) ? (string) $value : "'$value'", $sql, 1 );
		}
		return $sql;
	}
	public function get_var( string $sql ): ?string {
		if ( str_contains( $sql, 'notater_live_positions' ) && str_contains( $sql, "'note_key'" ) ) {
			return $this->has_position ? 'note_key' : null;
		}
		if ( preg_match( '/SELECT id FROM .* WHERE id = (\d+) AND deleted_at IS NULL AND position_x = (\d+) AND position_y = (\d+)/', $sql, $matches ) ) {
			$this->last_error = $this->fail_read ? 'read failed' : '';
			foreach ( $this->notes as $note ) {
				if ( ! $this->fail_read && (int) $note['id'] === (int) $matches[1] && null === $note['deleted_at'] && $note['position_x'] === (int) $matches[2] && $note['position_y'] === (int) $matches[3] ) {
					return (string) $note['id'];
				}
			}
			return null;
		}
		if ( str_contains( $sql, "'title'" ) ) {
			return $this->has_title ? 'title' : null;
		}
		if ( str_contains( $sql, "'deleted_at'" ) ) {
			return $this->has_deleted_at ? 'deleted_at' : null;
		}
		if ( str_contains( $sql, "'position_x'" ) ) {
			return $this->has_position ? 'position_x' : null;
		}
		if ( str_contains( $sql, "'position_y'" ) ) {
			return $this->has_position ? 'position_y' : null;
		}
		if ( str_contains( $sql, "'layer_order'" ) ) {
			return $this->has_layer ? 'layer_order' : null;
		}
		return $this->has_lock ? 'is_locked' : null;
	}

	public function insert( string $table, array $data, array $formats ): int|false {
		if ( $this->fail_insert ) {
			return false;
		}
		if ( str_ends_with( $table, 'notater_live_positions' ) ) {
			if ( isset( $this->live_positions[ $data['note_key'] ] ) ) {
				return false;
			}
			$this->live_positions[ $data['note_key'] ] = $data;
			return 1;
		}
		$data['id'] = count( $this->notes ) + 1;
		$data['deleted_at'] = null;
		$data['position_x'] = null;
		$data['position_y'] = null;
		$data['layer_order'] = 0;
		$this->insert_id = $data['id'];
		$this->notes[] = $data;
		return 1;
	}

	public function query( string $sql ): int|false {
		if ( 'ROLLBACK' === $sql ) {
			if ( null !== $this->transaction_notes ) {
				$this->notes = $this->transaction_notes;
				$this->transaction_notes = null;
				$this->live_positions = $this->transaction_live_positions;
				$this->transaction_live_positions = null;
			}
			return 0;
		}
		if ( $this->fail_delete ) {
			return false;
		}
		if ( 'START TRANSACTION' === $sql ) {
			$this->transaction_notes = $this->notes;
			$this->transaction_live_positions = $this->live_positions;
			return 0;
		}
		if ( 'COMMIT' === $sql ) {
			$this->transaction_notes = null;
			$this->transaction_live_positions = null;
			return 0;
		}
		if ( str_starts_with( $sql, 'INSERT INTO `wp_notater_live_positions`' ) && str_contains( $sql, "'__notater_layout_lock__'" ) ) {
			return 1;
		}
		if ( preg_match( "/UPDATE `wp_notater_live_positions` SET position_x = (\\d+), position_y = (\\d+), layer_order = (\\d+) WHERE note_key = '([a-f0-9]+)'/", $sql, $matches ) ) {
			if ( $this->fail_live_update ) {
				return false;
			}
			$this->live_positions[ $matches[4] ]['position_x'] = (int) $matches[1];
			$this->live_positions[ $matches[4] ]['position_y'] = (int) $matches[2];
			$this->live_positions[ $matches[4] ]['layer_order'] = (int) $matches[3];
			return 1;
		}
		if ( preg_match( "/UPDATE `wp_notater_live_positions` SET layer_order = (\\d+) WHERE note_key = '([a-f0-9]+)'/", $sql, $matches ) ) {
			$this->live_positions[ $matches[2] ]['layer_order'] = (int) $matches[1];
			return 1;
		}
		if ( preg_match( "/DELETE FROM .* WHERE deleted_at IS NOT NULL AND deleted_at <= '([^']+)'/", $sql, $matches ) ) {
			$before = count( $this->notes );
			$this->notes = array_values( array_filter( $this->notes, static fn( $note ) => null === $note['deleted_at'] || $note['deleted_at'] > $matches[1] ) );
			return $before - count( $this->notes );
		}
		if ( preg_match( "/SET deleted_at = '([^']+)' WHERE id = (\d+) AND deleted_at IS NULL AND \(is_locked = 0 OR user_id = (\d+)\)/", $sql, $matches ) ) {
			foreach ( $this->notes as &$note ) {
				if ( (int) $note['id'] === (int) $matches[2] && null === $note['deleted_at'] && ( 0 === (int) $note['is_locked'] || (int) $note['user_id'] === (int) $matches[3] ) ) {
					$note['deleted_at'] = $matches[1];
					return 1;
				}
			}
			return 0;
		}
		if ( preg_match( "/SET deleted_at = NULL WHERE id = (\d+) AND deleted_at > '([^']+)' AND \(is_locked = 0 OR user_id = (\d+)\)/", $sql, $matches ) ) {
			foreach ( $this->notes as &$note ) {
				if ( (int) $note['id'] === (int) $matches[1] && null !== $note['deleted_at'] && $note['deleted_at'] > $matches[2] && ( 0 === (int) $note['is_locked'] || (int) $note['user_id'] === (int) $matches[3] ) ) {
					$note['deleted_at'] = null;
					return 1;
				}
			}
			return 0;
		}
		if ( preg_match( '/SET position_x = (\d+), position_y = (\d+), layer_order = (\d+) WHERE id = (\d+) AND deleted_at IS NULL/', $sql, $matches ) ) {
			if ( $this->fail_position_id === (int) $matches[4] ) {
				return false;
			}
			foreach ( $this->notes as &$note ) {
				if ( (int) $note['id'] === (int) $matches[4] && null === $note['deleted_at'] ) {
					if ( $note['position_x'] === (int) $matches[1] && $note['position_y'] === (int) $matches[2] && $note['layer_order'] === (int) $matches[3] ) {
						return 0;
					}
					$note['position_x'] = (int) $matches[1];
					$note['position_y'] = (int) $matches[2];
					$note['layer_order'] = (int) $matches[3];
					return 1;
				}
			}
			return 0;
		}
		if ( preg_match( '/SET layer_order = (\d+) WHERE id = (\d+) AND deleted_at IS NULL/', $sql, $matches ) ) {
			if ( $this->fail_position_id === (int) $matches[2] ) {
				return false;
			}
			foreach ( $this->notes as &$note ) {
				if ( (int) $note['id'] === (int) $matches[2] && null === $note['deleted_at'] ) {
					if ( $note['layer_order'] === (int) $matches[1] ) {
						return 0;
					}
					$note['layer_order'] = (int) $matches[1];
					return 1;
				}
			}
			return 0;
		}
		throw new RuntimeException( 'Unexpected query: ' . $sql );
	}

	public function get_results( string $sql, string $format ): ?array {
		$this->last_error = $this->fail_read ? 'read failed' : '';
		if ( $this->fail_read ) {
			return null;
		}
		if ( str_contains( $sql, 'FROM `wp_notater_live_positions`' ) ) {
			preg_match_all( "/'([a-f0-9]{64})'/", $sql, $matches );
			return array_values( array_intersect_key( $this->live_positions, array_flip( $matches[1] ) ) );
		}
		if ( preg_match( "/WHERE deleted_at > '([^']+)'/", $sql, $matches ) ) {
			return array_values( array_filter( array_reverse( $this->notes ), static fn( $note ) => null !== $note['deleted_at'] && $note['deleted_at'] > $matches[1] ) );
		}
		if ( str_contains( $sql, 'WHERE deleted_at IS NULL' ) ) {
			return array_values( array_filter( array_reverse( $this->notes ), static fn( $note ) => null === $note['deleted_at'] ) );
		}
		throw new RuntimeException( 'Unexpected select: ' . $sql );
	}
}

$wpdb = new Notater_Test_DB();
$notater_test_user = 1;
$notater_test_access = true;
$notater_test_options = array();
$notater_test_hooks = array();
$notater_test_ajax = false;
$notater_test_live = array( 'notes' => array(), 'errors' => array() );
$notater_test_launcher = true;
$notater_test_menu = null;
$notater_test_user_meta = array();
$notater_test_transients = array();
$notater_test_weather_requests = array();
$notater_test_football_responses = array();
$notater_test_football_requests = array();
$notater_test_football_args = array();
$notater_test_weather_response = array(
	'status' => 200,
	'body' => json_encode( array(
		'ranges' => array(
			'temperature-2m' => array( 'values' => array( 278.15, 281.15 ) ),
			'fraction-of-cloud-cover' => array( 'values' => array( 0.2, 0.8 ) ),
			'rain-precipitation-rate' => array( 'values' => array( 0.0, 1.2 ) ),
			'gust-wind-speed-10m' => array( 'values' => array( 3.0, 8.5 ) ),
		),
	) ),
);
function dbDelta( string $sql ): void {
	global $wpdb;
	if ( $wpdb->fail_upgrade ) {
		return;
	}
	$wpdb->has_title = true;
	$wpdb->has_lock = true;
	$wpdb->has_deleted_at = true;
	$wpdb->has_position = true;
	$wpdb->has_layer = true;
	foreach ( $wpdb->notes as &$note ) {
		$note['title'] = $note['title'] ?? '';
		$note['is_locked'] = $note['is_locked'] ?? 0;
		$note['deleted_at'] = $note['deleted_at'] ?? null;
		$note['position_x'] = $note['position_x'] ?? null;
		$note['position_y'] = $note['position_y'] ?? null;
		$note['layer_order'] = $note['layer_order'] ?? 0;
	}
}
function update_option( string $name, mixed $value ): void { $GLOBALS['notater_test_options'][ $name ] = $value; }
function get_option( string $name ): mixed { return $GLOBALS['notater_test_options'][ $name ] ?? false; }
function get_user_meta( int $user_id, string $key, bool $single = false ): mixed { return $GLOBALS['notater_test_user_meta'][ $user_id ][ $key ] ?? ''; }
function update_user_meta( int $user_id, string $key, mixed $value ): bool {
	$GLOBALS['notater_test_user_meta'][ $user_id ][ $key ] = (string) $value;
	return true;
}
function delete_user_meta( int $user_id, string $key ): bool {
	unset( $GLOBALS['notater_test_user_meta'][ $user_id ][ $key ] );
	return true;
}
function get_transient( string $key ): mixed { return $GLOBALS['notater_test_transients'][ $key ] ?? false; }
function set_transient( string $key, mixed $value, int $expiration ): bool { $GLOBALS['notater_test_transients'][ $key ] = $value; return true; }
function wp_safe_remote_request( string $url, array $args ): array {
	if ( str_starts_with( $url, 'https://site.api.espn.com/' ) ) {
		$GLOBALS['notater_test_football_requests'][] = $url;
		$GLOBALS['notater_test_football_args'][] = $args;
		return $GLOBALS['notater_test_football_responses'][ $url ] ?? array( 'status' => 503, 'body' => '' );
	}
	$GLOBALS['notater_test_weather_requests'][] = $url;
	return $GLOBALS['notater_test_weather_response'];
}
function wp_remote_retrieve_response_code( array $response ): int { return $response['status']; }
function wp_remote_retrieve_body( array $response ): string { return $response['body']; }
function add_action( string $name, mixed $callback ): void {
	$GLOBALS['notater_test_hooks'][] = $name;
	$GLOBALS['notater_test_callbacks'][ $name ][] = $callback;
}
function add_shortcode( string $name, mixed $callback ): void {}
function pc_register_access_plugin( mixed ...$args ): bool { $GLOBALS['notater_test_access_registration'] = $args; return true; }
function pc_register_pwa( array $args ): bool {
	$GLOBALS['notater_test_pwa'] = $args;
	return empty( $GLOBALS['notater_test_pwa_failure'] );
}
function pc_register_app_menu( string $slug, callable $callback, string $icon, string $label ): bool {
	$GLOBALS['notater_test_menu'] = array( 'slug' => $slug, 'callback' => $callback );
	return true;
}
function pc_is_rendering_app( string $slug ): bool { return $GLOBALS['notater_test_launcher']; }
function pc_render_app_menu( array $links, string $icon, string $label ): string {
	return '<nav><a href="' . esc_url( $links[0]['url'] ) . '">' . esc_html( $links[0]['label'] ) . '</a></nav>';
}
function pc_get_local_access_user_id(): int { return $GLOBALS['notater_test_user']; }
function pc_local_user_can_access( string $slug ): bool { return 'notater' === $slug && $GLOBALS['notater_test_access']; }
function pc_get_live_notes(): array { return $GLOBALS['notater_test_live']; }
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
function wp_create_nonce( string $action ): string { return 'nonce-' . $action; }
function wp_nonce_field( string $action, string $name ): void { echo '<input name="' . esc_attr( $name ) . '" />'; }
function wp_die( string $message, string $title, array $args ): void { throw new Notater_Test_Stop( $message, $args['response'] ); }
function current_time( string $format ): string { return '2026-12-29 12:00:00'; }
function home_url( string $path ): string { return 'https://example.test' . $path; }
function wp_validate_redirect( string $url, string $fallback ): string { return str_starts_with( $url, 'https://example.test/' ) ? $url : $fallback; }
function wp_timezone(): DateTimeZone { return new DateTimeZone( 'Europe/Copenhagen' ); }
function wp_date( string $format, int $timestamp, ?DateTimeZone $timezone = null ): string {
	return ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( $timezone ?? wp_timezone() )->format( $format );
}
function add_query_arg( string|array $key, string|array|null $value = null, ?string $url = null ): string {
	if ( null === $url && is_string( $value ) ) {
		$url = $value;
		$value = null;
	}
	$url = $url ?? '';
	$add = is_array( $key ) ? $key : array( $key => $value );
	$parts = parse_url( $url );
	parse_str( $parts['query'] ?? '', $query );
	foreach ( $add as $name => $item ) {
		$query[ $name ] = $item;
	}
	$base = ( $parts['scheme'] ?? 'https' ) . '://' . ( $parts['host'] ?? 'example.test' ) . ( $parts['path'] ?? '/' );
	return $base . ( $query ? '?' . http_build_query( $query ) : '' );
}
function remove_query_arg( array|string $keys, string $url ): string {
	$parts = parse_url( $url );
	parse_str( $parts['query'] ?? '', $query );
	foreach ( (array) $keys as $key ) {
		unset( $query[ $key ] );
	}
	$base = ( $parts['scheme'] ?? 'https' ) . '://' . ( $parts['host'] ?? 'example.test' ) . ( $parts['path'] ?? '/' );
	return $base . ( $query ? '?' . http_build_query( $query ) : '' );
}
function wp_safe_redirect( string $url ): void { throw new Notater_Test_Stop( $url ); }
function wp_enqueue_style( string $handle, string $url, array $deps, string $version ): void {}
function wp_enqueue_script( string $handle, string $url, array $deps, string $version, bool $footer ): void {}
function esc_attr_e( string $text, string $domain ): void { echo esc_attr( $text ); }
function checked( bool $value ): void { if ( $value ) { echo 'checked="checked"'; } }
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

function notater_test_ajax_delete( array $data ): Notater_Test_Json {
	$_POST = $data;
	try {
		( new Notater_Board() )->handle_ajax_delete();
	} catch ( Notater_Test_Json $result ) {
		return $result;
	}
	throw new RuntimeException( 'AJAX delete did not return JSON.' );
}

function notater_test_ajax_move( array $data ): Notater_Test_Json {
	$_POST = $data;
	try {
		( new Notater_Board() )->handle_ajax_move();
	} catch ( Notater_Test_Json $result ) {
		return $result;
	}
	throw new RuntimeException( 'AJAX move did not return JSON.' );
}

function notater_test_move_data( array $changes, int $user_id = 2, array $layers = array() ): array {
	global $wpdb;
	$positions = array();
	foreach ( $wpdb->notes as $note ) {
		if ( null !== $note['deleted_at'] ) {
			continue;
		}
		$id = (string) $note['id'];
		$positions[] = array(
			'id'    => $id,
			'old_x' => $note['position_x'],
			'old_y' => $note['position_y'],
			'x'     => $changes[ $id ][0] ?? $note['position_x'],
			'y'     => $changes[ $id ][1] ?? $note['position_y'],
			'old_layer' => $note['layer_order'],
			'layer'     => $layers[ $id ] ?? $note['layer_order'],
		);
	}
	return array( 'notater_move_nonce' => 'nonce-notater_move_' . $user_id, 'notater_positions' => json_encode( $positions ) );
}

function notater_test_trash_request( string $action, array $data ): Notater_Test_Json {
	$_POST = $data;
	try {
		if ( 'list' === $action ) {
			( new Notater_Board() )->handle_ajax_trash();
		} else {
			( new Notater_Board() )->handle_ajax_restore();
		}
	} catch ( Notater_Test_Json $result ) {
		return $result;
	}
	throw new RuntimeException( 'Trash request did not return JSON.' );
}

$_SERVER['REQUEST_URI'] = '/apps/?pc_app=notater';
$_GET = array();
$wpdb->notes = array( array( 'id' => 1, 'user_id' => 1, 'content' => 'En gammel seddel' ) );
$wpdb->fail_upgrade = true;
( new Notater_Board() )->init();
notater_test_assert( false === get_option( 'notater_db_version' ) && in_array( 'admin_notices', $notater_test_hooks, true ), 'A failed upgrade must be reported and remain retryable.' );
$wpdb->fail_upgrade = false;
( new Notater_Board() )->init();
notater_test_assert( '7' === get_option( 'notater_db_version' ) && 'En gammel seddel' === $wpdb->notes[0]['content'] && 0 === $wpdb->notes[0]['is_locked'] && null === $wpdb->notes[0]['deleted_at'] && null === $wpdb->notes[0]['position_x'] && null === $wpdb->notes[0]['position_y'] && 0 === $wpdb->notes[0]['layer_order'], 'The schema upgrade must preserve existing notes without changing their order.' );
notater_test_assert( 'notater' === $notater_test_menu['slug'] && is_callable( $notater_test_menu['callback'] ), 'Notater must register its shared app menu.' );
notater_test_assert( 'notater' === $notater_test_pwa['slug'] && 'notater_board' === $notater_test_pwa['shortcode'], 'The installable app must use the Notater access key and board shortcode.' );
foreach ( array( 192, 512 ) as $size ) {
	$icon = dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'icon-' . $size . '.png';
	$dimensions = getimagesize( $icon );
	notater_test_assert( is_array( $dimensions ) && $size === $dimensions[0] && $size === $dimensions[1] && IMAGETYPE_PNG === $dimensions[2], 'Each app icon must be a PNG in the registered size.' );
	notater_test_assert( NOTATER_PLUGIN_URL . 'assets/images/icon-' . $size . '.png' === $notater_test_pwa[ 'icon_' . $size ] && $notater_test_pwa[ 'icon_' . $size ] === $notater_test_access_registration[3][ (string) $size ], 'The app and launcher must use the same icon.' );
}
$notater_test_pwa_failure = true;
( new Notater_Board() )->init();
$notater_test_pwa_failure = false;
notater_test_assert( (bool) array_filter( $notater_test_callbacks['admin_notices'], static fn( $callback ): bool => is_array( $callback ) && 'pwa_notice' === $callback[1] ), 'A failed PWA registration must report an administrator notice.' );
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
preg_match( '/<article class="notater-note"[^>]*>.*?Kun overskrift.*?<\/article>/s', $rendered, $title_only );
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

$response = notater_test_ajax_submit( array_merge( $ajax_data, array( 'notater_locked' => '1' ) ) );
$locked_id = $wpdb->insert_id;
notater_test_assert( $response->success && 1 === end( $wpdb->notes )['is_locked'] && str_contains( $response->data['html'], 'notater-note__drag' ), 'The creator must be able to move a locked note.' );
$notater_test_user = 2;
$rendered = ( new Notater_Board() )->render();
preg_match( '/<article class="notater-note"[^>]*>(?:(?!<\/article>).)*name="notater_id" value="' . $locked_id . '".*?<\/article>/s', $rendered, $locked_control );
notater_test_assert( empty( $locked_control ), 'Other users must not receive a drag control for a locked note.' );
$move = notater_test_move_data( array( (string) $locked_id => array( 7500, 250 ) ), 2, array( (string) $locked_id => 1 ) );
$notater_test_access = false;
$response = notater_test_ajax_move( $move );
notater_test_assert( ! $response->success && 403 === $response->status, 'Users without access must not move notes.' );
$notater_test_access = true;
$response = notater_test_ajax_move( array_merge( $move, array( 'notater_move_nonce' => 'invalid' ) ) );
notater_test_assert( ! $response->success && 403 === $response->status, 'Moving a note requires the current local user nonce.' );
foreach ( array( array( 'x' => -1 ), array( 'x' => 10001 ), array( 'y' => 10001 ), array( 'id' => '0' ) ) as $invalid_move ) {
	$invalid_items = json_decode( $move['notater_positions'], true );
	$invalid_items[0] = array_merge( $invalid_items[0], $invalid_move );
	$response = notater_test_ajax_move( array_merge( $move, array( 'notater_positions' => json_encode( $invalid_items ) ) ) );
	notater_test_assert( ! $response->success && 400 === $response->status, 'Invalid note positions must be rejected.' );
}
$duplicate = json_decode( $move['notater_positions'], true );
$duplicate[] = $duplicate[0];
$response = notater_test_ajax_move( array_merge( $move, array( 'notater_positions' => json_encode( $duplicate ) ) ) );
notater_test_assert( ! $response->success && 400 === $response->status, 'A batch must not contain duplicate note IDs.' );
$wpdb->fail_delete = true;
$response = notater_test_ajax_move( $move );
notater_test_assert( ! $response->success && 500 === $response->status, 'Moving must report database failures.' );
$wpdb->fail_delete = false;
$response = notater_test_ajax_move( $move );
notater_test_assert( $response->success && 7500 === end( $wpdb->notes )['position_x'] && 250 === end( $wpdb->notes )['position_y'] && 1 === end( $wpdb->notes )['layer_order'], 'Other authorized users can move locked notes to the top.' );
$response = notater_test_ajax_move( $move );
notater_test_assert( ! $response->success && 409 === $response->status, 'A stale board must not overwrite newer positions.' );
$move = notater_test_move_data( array( (string) $locked_id => array( 7500, 250 ) ) );
$response = notater_test_ajax_move( $move );
notater_test_assert( $response->success, 'Saving an unchanged position is successful.' );
$stale_layer = notater_test_move_data( array() );
$wpdb->notes[ array_key_last( $wpdb->notes ) ]['layer_order'] = 2;
$response = notater_test_ajax_move( $stale_layer );
notater_test_assert( ! $response->success && 409 === $response->status, 'A stale layer must not overwrite another user’s stacking change.' );
$wpdb->notes[ array_key_last( $wpdb->notes ) ]['layer_order'] = 1;
$layer_only = notater_test_move_data( array(), 2, array( '1' => 2 ) );
$response = notater_test_ajax_move( $layer_only );
notater_test_assert( $response->success && null === $wpdb->notes[0]['position_x'] && 2 === $wpdb->notes[0]['layer_order'], 'A layer can be updated without giving an unpositioned note a position.' );
$layer_only = notater_test_move_data( array(), 2, array( '1' => 0 ) );
$response = notater_test_ajax_move( $layer_only );
notater_test_assert( $response->success, 'An unpositioned note’s layer can be reset.' );
$batch = notater_test_move_data( array( '1' => array( 2000, 100 ), (string) $locked_id => array( 5000, 500 ) ), 2, array( '1' => 2, (string) $locked_id => 3 ) );
$wpdb->fail_position_id = $locked_id;
$response = notater_test_ajax_move( $batch );
notater_test_assert( ! $response->success && null === $wpdb->notes[0]['position_x'] && 0 === $wpdb->notes[0]['layer_order'] && 7500 === end( $wpdb->notes )['position_x'] && 1 === end( $wpdb->notes )['layer_order'], 'A failed multi-note save must roll back every position and layer.' );
$wpdb->fail_position_id = null;
$response = notater_test_ajax_move( $batch );
notater_test_assert( $response->success && 2000 === $wpdb->notes[0]['position_x'] && 5000 === end( $wpdb->notes )['position_x'] && 3 === end( $wpdb->notes )['layer_order'], 'Displaced notes and their layers must be saved together.' );
$move = notater_test_move_data( array( (string) $locked_id => array( 7500, 250 ) ), 2, array( (string) $locked_id => 4 ) );
$response = notater_test_ajax_move( $move );
notater_test_assert( $response->success, 'A subsequent move must use the current shared positions.' );
$wpdb->engine = 'MyISAM';
$response = notater_test_ajax_move( $move );
notater_test_assert( ! $response->success && 500 === $response->status, 'Nontransactional tables must not accept multi-note moves.' );
$wpdb->engine = 'InnoDB';
$notater_test_user = 1;
$rendered = ( new Notater_Board() )->render();
notater_test_assert( str_contains( $rendered, 'data-position-x="7500" data-position-y="250"' ) && str_contains( $rendered, 'data-layer="4"' ), 'The saved position and layer must be available to another authorized user.' );
$notater_test_user = 2;
$delete = array( 'notater_id' => (string) $locked_id, 'notater_delete_nonce' => 'nonce-notater_delete_2' );
$response = notater_test_ajax_delete( $delete );
notater_test_assert( ! $response->success && 403 === $response->status, 'Other users must not delete locked notes, even by direct request.' );
$notater_test_access = false;
$response = notater_test_ajax_delete( $delete );
notater_test_assert( ! $response->success && 403 === $response->status, 'A user without access must not delete notes.' );
$notater_test_access = true;
$response = notater_test_ajax_delete( array_merge( $delete, array( 'notater_delete_nonce' => 'invalid' ) ) );
notater_test_assert( ! $response->success && 403 === $response->status, 'Deleting requires a valid nonce.' );
$response = notater_test_ajax_delete( array_merge( $delete, array( 'notater_id' => 'nope' ) ) );
notater_test_assert( ! $response->success && 400 === $response->status, 'Invalid note IDs must be rejected.' );
$wpdb->fail_delete = true;
$response = notater_test_ajax_delete( array_merge( $delete, array( 'notater_id' => '1' ) ) );
notater_test_assert( ! $response->success && 500 === $response->status, 'Database deletion failures must be reported.' );
$wpdb->fail_delete = false;
$response = notater_test_ajax_delete( array_merge( $delete, array( 'notater_id' => '1' ) ) );
notater_test_assert( $response->success, 'Any authorized user can delete an unlocked note.' );
$deleted_at = $wpdb->notes[0]['deleted_at'];
notater_test_assert( null !== $deleted_at && ! str_contains( ( new Notater_Board() )->render(), '&lt;img' ), 'A deleted note must be retained but not displayed on the board.' );
$response = notater_test_ajax_delete( array_merge( $delete, array( 'notater_id' => '1' ) ) );
notater_test_assert( ! $response->success && $deleted_at === $wpdb->notes[0]['deleted_at'], 'Repeated deletion must not extend the retention period.' );
$notater_test_user = 1;
$response = notater_test_ajax_delete( array( 'notater_id' => (string) $locked_id, 'notater_delete_nonce' => 'nonce-notater_delete_1' ) );
notater_test_assert( $response->success, 'The creator can delete their locked note.' );
$response = notater_test_ajax_move( array_merge( $move, array( 'notater_move_nonce' => 'nonce-notater_move_1' ) ) );
notater_test_assert( ! $response->success && 409 === $response->status, 'Deleted notes must not be moved by a stale board.' );

$notater_test_user = 2;
$trash = array( 'notater_trash_nonce' => 'nonce-notater_trash_2' );
$response = notater_test_trash_request( 'list', $trash );
notater_test_assert( $response->success && 2 === count( $response->data['notes'] ), 'The trash must show recently deleted notes.' );
$locked_item = array_values( array_filter( $response->data['notes'], static fn( $note ) => $note['id'] === $locked_id ) )[0];
notater_test_assert( ! $locked_item['can_restore'], 'Other users must not be offered restoration of locked notes.' );
$response = notater_test_trash_request( 'restore', array_merge( $trash, array( 'notater_id' => (string) $locked_id ) ) );
notater_test_assert( ! $response->success && 403 === $response->status, 'Other users must not restore a locked note by direct request.' );
$response = notater_test_trash_request( 'restore', array_merge( $trash, array( 'notater_id' => '1' ) ) );
notater_test_assert( $response->success && null === $wpdb->notes[0]['deleted_at'] && '<script>alert("x")</script>' === $wpdb->notes[0]['content'], 'Any authorized user must be able to restore an unlocked note with its content intact.' );
$response = notater_test_trash_request( 'restore', array_merge( $trash, array( 'notater_id' => '1' ) ) );
notater_test_assert( ! $response->success, 'An already restored note must not be restored again.' );
$response = notater_test_trash_request( 'list', array( 'notater_trash_nonce' => 'invalid' ) );
notater_test_assert( ! $response->success && 403 === $response->status, 'The trash requires a valid nonce.' );
$response = notater_test_trash_request( 'restore', array_merge( $trash, array( 'notater_id' => 'invalid' ) ) );
notater_test_assert( ! $response->success && 400 === $response->status, 'Restoration must reject invalid note IDs.' );
$notater_test_access = false;
$response = notater_test_trash_request( 'list', $trash );
notater_test_assert( ! $response->success && 403 === $response->status, 'Users without access cannot read the trash.' );
$response = notater_test_trash_request( 'restore', array_merge( $trash, array( 'notater_id' => (string) $locked_id ) ) );
notater_test_assert( ! $response->success && 403 === $response->status, 'Users without access cannot restore notes.' );
$notater_test_access = true;
$wpdb->fail_read = true;
$response = notater_test_trash_request( 'list', $trash );
notater_test_assert( ! $response->success && 500 === $response->status, 'Trash read failures must be reported.' );
$wpdb->fail_read = false;
$wpdb->fail_delete = true;
$response = notater_test_trash_request( 'restore', array_merge( $trash, array( 'notater_id' => (string) $locked_id ) ) );
notater_test_assert( ! $response->success && 500 === $response->status, 'Restoration database failures must be reported.' );
$wpdb->fail_delete = false;
$notater_test_user = 1;
$owner_trash = array( 'notater_trash_nonce' => 'nonce-notater_trash_1', 'notater_id' => (string) $locked_id );
$response = notater_test_trash_request( 'list', $owner_trash );
$locked_item = array_values( array_filter( $response->data['notes'], static fn( $note ) => $note['id'] === $locked_id ) )[0];
notater_test_assert( $locked_item['can_restore'], 'The creator must be offered restoration of their locked note.' );
$locked_index = array_key_last( $wpdb->notes );
$wpdb->notes[ $locked_index ]['deleted_at'] = gmdate( 'Y-m-d H:i:s', time() - 14 * 24 * 60 * 60 + 60 );
$response = notater_test_trash_request( 'restore', $owner_trash );
notater_test_assert( $response->success && null === end( $wpdb->notes )['deleted_at'] && 7500 === end( $wpdb->notes )['position_x'] && 4 === end( $wpdb->notes )['layer_order'], 'Restoring a locked note must preserve its position and layer.' );

$response = notater_test_ajax_delete( array( 'notater_id' => (string) $locked_id, 'notater_delete_nonce' => 'nonce-notater_delete_1' ) );
notater_test_assert( $response->success, 'A restored note must be deletable again.' );
$wpdb->notes[ $locked_index ]['deleted_at'] = gmdate( 'Y-m-d H:i:s', time() - 14 * 24 * 60 * 60 );
$response = notater_test_trash_request( 'restore', $owner_trash );
notater_test_assert( ! $response->success, 'A note cannot be restored at or after the 14-day boundary, even before cleanup.' );
$count_before_cleanup = count( $wpdb->notes );
$response = notater_test_trash_request( 'list', array( 'notater_trash_nonce' => 'nonce-notater_trash_1' ) );
notater_test_assert( $response->success && $count_before_cleanup - 1 === count( $wpdb->notes ), 'Opening the trash must permanently remove expired notes.' );
notater_test_assert( null === $wpdb->notes[0]['deleted_at'], 'Cleanup must preserve active notes.' );

$live_key = str_repeat( 'a', 64 );
$notater_test_live['notes'] = array(
	$live_key => array( 'title' => '<Aftale>', 'content' => "Start: i morgen\nSted: hjemme", 'source' => 'Kalender', 'event_start' => 1798761600 ),
);
$rendered = ( new Notater_Board() )->render();
notater_test_assert( str_contains( $rendered, '&lt;Aftale&gt;' ) && str_contains( $rendered, 'data-notater-live="1"' ) && str_contains( $rendered, '>Kalender</p>' ), 'Live notes must be escaped and identify their source.' );
notater_test_assert( str_contains( $rendered, 'data-event-start="1798761600"' ), 'The event timestamp must be available to the board.' );
$live_article = substr( $rendered, strpos( $rendered, 'data-notater-id="e' . $live_key ), strpos( $rendered, '</article>', strpos( $rendered, 'data-notater-id="e' . $live_key ) ) - strpos( $rendered, 'data-notater-id="e' . $live_key ) );
notater_test_assert( str_contains( $live_article, 'notater-note__move' ) && ! str_contains( $live_article, 'notater-note__delete' ), 'A live note must be movable but not deletable.' );
foreach ( array( '#000000' => '#ffffff', '#ffffff' => '#000000', '#757575' => '#ffffff', '#777777' => '#000000' ) as $background => $foreground ) {
	$notater_test_live['notes'][ $live_key ]['background_color'] = $background;
	$rendered = ( new Notater_Board() )->render();
	$live_article = substr( $rendered, strpos( $rendered, 'data-notater-id="e' . $live_key ), strpos( $rendered, '</article>', strpos( $rendered, 'data-notater-id="e' . $live_key ) ) - strpos( $rendered, 'data-notater-id="e' . $live_key ) );
	notater_test_assert( str_contains( $live_article, 'background-color: ' . $background . ';' ) && str_contains( $live_article, 'data-notater-foreground="' . $foreground . '"' ) && str_contains( $live_article, '--notater-note-layer:' ), 'Calendar colours must retain the exact background, contrast and layer.' );
}
$notater_test_live['notes'][ $live_key ]['background_color'] = '#123456; color:red';
$rendered = ( new Notater_Board() )->render();
$live_article = substr( $rendered, strpos( $rendered, 'data-notater-id="e' . $live_key ), strpos( $rendered, '</article>', strpos( $rendered, 'data-notater-id="e' . $live_key ) ) - strpos( $rendered, 'data-notater-id="e' . $live_key ) );
notater_test_assert( ! str_contains( $live_article, 'background-color:' ) && ! str_contains( $live_article, 'data-notater-foreground' ), 'Unsafe colours must not reach inline styles.' );
unset( $notater_test_live['notes'][ $live_key ]['background_color'] );
$move = notater_test_move_data( array( '1' => array( 2500, 100 ) ), 1 );
$items = json_decode( $move['notater_positions'], true );
$items[] = array( 'id' => 'e' . $live_key, 'old_x' => null, 'old_y' => null, 'x' => 5000, 'y' => 300, 'old_layer' => 0, 'layer' => 2 );
$move['notater_positions'] = json_encode( $items );
$response = notater_test_ajax_move( $move );
notater_test_assert( $response->success && 5000 === $wpdb->live_positions[ $live_key ]['position_x'] && 2500 === $wpdb->notes[0]['position_x'], 'Live and saved positions must be committed together.' );
$rendered = ( new Notater_Board() )->render();
notater_test_assert( str_contains( $rendered, 'data-position-x="5000" data-position-y="300"' ), 'The saved live position must be shared on reload.' );
$notater_test_user = 2;
$second_move = notater_test_move_data( array( '1' => array( 4000, 200 ) ), 2 );
$second_items = json_decode( $second_move['notater_positions'], true );
$second_items[] = array( 'id' => 'e' . $live_key, 'old_x' => 5000, 'old_y' => 300, 'x' => 6000, 'y' => 400, 'old_layer' => 2, 'layer' => 3 );
$second_move['notater_positions'] = json_encode( $second_items );
$wpdb->fail_live_update = true;
$response = notater_test_ajax_move( $second_move );
notater_test_assert( ! $response->success && 2500 === $wpdb->notes[0]['position_x'] && 5000 === $wpdb->live_positions[ $live_key ]['position_x'], 'A failed live position update must roll back saved-note positions.' );
$wpdb->fail_live_update = false;
$response = notater_test_ajax_move( $second_move );
notater_test_assert( $response->success && 6000 === $wpdb->live_positions[ $live_key ]['position_x'], 'Another authorized user must be able to update the same live position.' );
$notater_test_user = 1;
$response = notater_test_ajax_move( $move );
notater_test_assert( ! $response->success && 409 === $response->status, 'A stale live position must conflict.' );
$notater_test_live['notes'] = array();
$response = notater_test_ajax_move( $move );
notater_test_assert( ! $response->success && 409 === $response->status, 'An unavailable live note cannot be moved using a stale request.' );
$response = notater_test_ajax_delete( array( 'notater_id' => 'e' . $live_key, 'notater_delete_nonce' => 'nonce-notater_delete_1' ) );
notater_test_assert( ! $response->success && 400 === $response->status, 'Live notes cannot be deleted through the saved-note endpoint.' );
$notater_test_live['errors'] = array( 'Kalenderen er utilgængelig.' );
notater_test_assert( str_contains( ( new Notater_Board() )->render(), 'Kalenderen er utilgængelig.' ), 'Live source errors must be visible.' );
$response = notater_test_ajax_move( notater_test_move_data( array(), 1 ) );
notater_test_assert( ! $response->success && 503 === $response->status, 'Movement must not discard unavailable live notes.' );

$notater_test_live['errors'] = array();
$_GET = array();
$_SERVER['REQUEST_URI'] = '/apps/?pc_app=notater';
$board = new Notater_Board();
$board->init();
$links = $board->get_menu_links();
notater_test_assert( 'Abonnementer' === $links[0]['label'] && 'https://example.test/apps/?pc_app=notater&notater_view=settings' === $links[0]['url'] && 'Sådan bruger du tavlen' === $links[1]['label'] && 'https://example.test/apps/?pc_app=notater&notater_view=help' === $links[1]['url'], 'The app menu must link to weather settings and help while keeping the app selected.' );
$rendered = $board->render();
notater_test_assert( ! str_contains( $rendered, 'Du kan sætte dine egne sedler på opslagstavlen.' ) && ! str_contains( $rendered, 'Notatets placering er gemt for alle.' ) && ! str_contains( $rendered, '<nav>' ), 'The board must omit explanatory texts and avoid a duplicate launcher menu.' );
$_GET['notater_view'] = 'help';
$_SERVER['REQUEST_URI'] = '/apps/?pc_app=notater&notater_view=help';
$wpdb->fail_read = true;
$help = $board->render();
notater_test_assert( str_contains( $help, 'Du kan sætte dine egne sedler på opslagstavlen.' ) && str_contains( $help, 'Tavlen kan også vise kommende begivenheder fra kalenderen, hvis du har adgang til den.' ) && str_contains( $help, 'DMI' ) && str_contains( $help, 'Marielyst på Falster' ) && str_contains( $help, 'Når du flytter et notat, gemmes placeringen for alle.' ) && ! str_contains( $help, 'køleskab' ) && ! str_contains( $help, 'notater-surface' ), 'The help page must explain board, calendar and weather notes without loading the board.' );
$links = $board->get_menu_links();
notater_test_assert( 'Tilbage til tavlen' === $links[0]['label'] && 'https://example.test/apps/?pc_app=notater' === $links[0]['url'], 'Help must link back to the selected board.' );
$notater_test_access = false;
notater_test_assert( ! str_contains( $board->render(), 'Du kan sætte dine egne sedler på opslagstavlen.' ), 'The help page requires board access.' );
$notater_test_access = true;
$notater_test_launcher = true;
$_GET = array( 'pc_app_view' => 'about' );
$_SERVER['REQUEST_URI'] = '/apps/?pc_app=notater&pc_app_view=about';
notater_test_assert( 'https://example.test/apps/?pc_app=notater' === $board->get_menu_links()[0]['url'], 'The about view must offer a clean return to the board.' );
$notater_test_launcher = false;
$_GET = array( 'notater_view' => 'help' );
$_SERVER['REQUEST_URI'] = '/pc-app/notater/?notater_view=help';
notater_test_assert( str_contains( $board->render(), '<nav><a href="https://example.test/pc-app/notater/">Tilbage til tavlen</a></nav>' ), 'Standalone shortcode navigation must retain the app path.' );
$wpdb->fail_read = false;

$notater_test_user_meta[1]['notater_show_weather_bagsvaerd'] = '1';
$notater_test_user_meta[1]['notater_show_weather_marielyst'] = '1';
$weather_notes = ( new Notater_Board() )->weather_note();
notater_test_assert( 2 === count( $weather_notes ), 'Both selected weather locations must produce live weather notes.' );
notater_test_assert( str_contains( $weather_notes[0]['content'], '4320.0 mm/t' ), 'DMI rain rates per second must be shown per hour.' );
notater_test_assert( 'Bagsværd – dagens vejr' === $weather_notes[0]['title'] && 'Marielyst på Falster – dagens vejr' === $weather_notes[1]['title'] && str_contains( $weather_notes[0]['content'], 'Bagsværd' ) && str_contains( $weather_notes[1]['content'], 'Marielyst på Falster' ), 'Weather note titles must show the location first.' );
notater_test_assert( 2 === count( $notater_test_weather_requests ) && str_contains( $notater_test_weather_requests[0], '55.765314' ) && str_contains( $notater_test_weather_requests[1], '54.697780' ), 'Weather requests must use both selected coordinates.' );
unset( $notater_test_user_meta[1]['notater_show_weather_bagsvaerd'] );
unset( $notater_test_user_meta[1]['notater_show_weather_marielyst'] );
$weather_notes = ( new Notater_Board() )->weather_note();
notater_test_assert( 0 === count( $weather_notes ), 'No weather notes must appear until a location is selected.' );
$notater_test_user_meta[1]['notater_show_weather_bagsvaerd'] = '1';
$_GET = array( 'notater_view' => 'settings' );
$weather_settings = ( new Notater_Board() )->render();
notater_test_assert( str_contains( $weather_settings, 'name="notater_show_weather_bagsvaerd"' ) && str_contains( $weather_settings, 'name="notater_show_weather_marielyst"' ) && str_contains( $weather_settings, 'Marielyst på Falster' ), 'The settings page must offer both locations independently.' );
notater_test_assert( str_contains( $weather_settings, 'name="notater_show_football_liverpool"' ) && str_contains( $weather_settings, 'name="notater_show_football_manchester_united"' ), 'Both football clubs must be offered independently.' );
$links = ( new Notater_Board() )->get_menu_links();
notater_test_assert( 'Tilbage til tavlen' === $links[0]['label'], 'The settings page must link back to the board.' );

$notater_test_user_meta[1]['notater_show_savings_tip'] = '1';
$notater_test_transients = array();
$notater_test_weather_response = array( 'status' => 429, 'body' => '' );
$subscribed = ( new Notater_Board() )->subscription_notes();
notater_test_assert( 2 === count( $subscribed ) && str_contains( $subscribed[0]['content'], 'kunne ikke hentes' ) && 'savings-tip' === $subscribed[1]['id'], 'A DMI failure must not block the other subscribed notes.' );

$race = ( new Notater_Board() )->biathlon_note( new DateTimeImmutable( '2026-12-30 21:00', wp_timezone() ) );
notater_test_assert( '2/1 - 3 dage til skiskydning' === $race['title'] && str_contains( $race['content'], 'Pokljuka' ) && str_contains( $race['content'], 'Søndag 3/1' ) && ! str_contains( $race['content'], '6/1' ), 'The countdown must show the whole programme of the next event only.' );
$race = ( new Notater_Board() )->biathlon_note( new DateTimeImmutable( '2027-01-02 12:00', wp_timezone() ) );
notater_test_assert( '2/1 - skiskydning i dag' === $race['title'] && str_contains( $race['content'], '11:25' ), 'Races already started must stay in the programme.' );
notater_test_assert( null === ( new Notater_Board() )->biathlon_note( new DateTimeImmutable( '2027-03-22', wp_timezone() ) ), 'No countdown after the last listed race.' );

$notater_test_user = 1;
$notater_test_ajax = false;
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = array(
	'notater_subscription_action' => 'save_subscriptions',
	'notater_subscription_nonce'  => 'nonce-notater_subscriptions_1',
	'notater_show_football_liverpool' => '1',
);
try {
	( new Notater_Board() )->handle_subscriptions();
} catch ( Notater_Test_Stop $stop ) {
	notater_test_assert( str_contains( $stop->getMessage(), 'subscriptions_saved' ), 'Saving subscriptions must redirect back to settings.' );
}
notater_test_assert( '1' === get_user_meta( 1, 'notater_show_football_liverpool', true ) && '' === get_user_meta( 1, 'notater_show_football_manchester_united', true ) && '' === get_user_meta( 2, 'notater_show_football_liverpool', true ), 'Club selections must be independent and personal.' );
$_POST['notater_subscription_nonce'] = 'invalid';
$_POST['notater_show_football_manchester_united'] = '1';
try {
	( new Notater_Board() )->handle_subscriptions();
	notater_test_assert( false, 'An invalid subscription nonce must fail.' );
} catch ( Notater_Test_Stop $stop ) {
	notater_test_assert( 403 === $stop->getCode() && '' === get_user_meta( 1, 'notater_show_football_manchester_united', true ), 'An invalid nonce must not change club subscriptions.' );
}
$_POST = array();
$_SERVER['REQUEST_METHOD'] = 'GET';

$football_event = static function ( string $date, string $state, string $home, string $away, ?string $home_score, ?string $away_score ): array {
	return array(
		'date' => $date,
		'timeValid' => true,
		'season' => array( 'displayName' => 'Cup' ),
		'competitions' => array( array(
			'status' => array( 'type' => array( 'name' => $state, 'completed' => 'STATUS_FULL_TIME' === $state ) ),
			'competitors' => array(
				array( 'homeAway' => 'home', 'team' => array( 'id' => '364', 'displayName' => $home ), 'score' => array( 'displayValue' => $home_score ) ),
				array( 'homeAway' => 'away', 'team' => array( 'id' => '360', 'displayName' => $away ), 'score' => array( 'displayValue' => $away_score ) ),
			),
		) ),
	);
};
$football_base = 'https://site.api.espn.com/apis/site/v2/sports/soccer/all/teams/364/schedule';
$fixture = $football_event( gmdate( 'Y-m-d\TH:i:s\Z', time() + DAY_IN_SECONDS ), 'STATUS_SCHEDULED', 'Liverpool', 'Manchester United', null, null );
$later_fixture = $football_event( gmdate( 'Y-m-d\TH:i:s\Z', time() + 2 * DAY_IN_SECONDS ), 'STATUS_SCHEDULED', 'Liverpool', 'Later opponent', null, null );
$result = $football_event( gmdate( 'Y-m-d\TH:i:s\Z', time() - DAY_IN_SECONDS ), 'STATUS_FULL_TIME', 'Liverpool', 'Manchester United', '2', '1' );
$notater_test_football_responses[ $football_base . '?fixture=true' ] = array( 'status' => 200, 'body' => json_encode( array( 'team' => array( 'id' => '364' ), 'events' => array( $later_fixture, $fixture ) ) ) );
$notater_test_football_responses[ $football_base ] = array( 'status' => 200, 'body' => json_encode( array( 'team' => array( 'id' => '364' ), 'events' => array( $result ) ) ) );
$table_url = 'https://site.api.espn.com/apis/v2/sports/soccer/eng.1/standings';
$notater_test_football_responses[ $table_url ] = array( 'status' => 200, 'body' => json_encode( array( 'children' => array( array( 'standings' => array( 'entries' => array(
	array( 'team' => array( 'displayName' => 'Liverpool' ), 'stats' => array( array( 'name' => 'rank', 'value' => 1 ), array( 'name' => 'points', 'value' => 40 ), array( 'name' => 'gamesPlayed', 'value' => 20 ) ) ),
) ) ) ) ) ) );
$notater_test_transients = array();
$notater_test_football_requests = array();
$football_notes = ( new Notater_Board() )->subscription_notes();
notater_test_assert( 1 === count( $football_notes ) && 'football-liverpool' === $football_notes[0]['id'] && 'Liverpool' === $football_notes[0]['title'], 'Only the subscribed club must produce a football note: ' . json_encode( array_column( $football_notes, 'id' ) ) );
notater_test_assert( str_contains( $football_notes[0]['content'], 'Næste kamp' ) && str_contains( $football_notes[0]['content'], 'Liverpool – Manchester United 2–1' ) && str_contains( $football_notes[0]['content'], '1. Liverpool – 40 point (20 kampe)' ) && str_contains( $football_notes[0]['content'], 'Kilde: ESPN' ), 'The club note must include fixture, result, table and source.' );
notater_test_assert( ! str_contains( $football_notes[0]['content'], 'Later opponent' ), 'The earliest upcoming fixture must be selected even when the feed is unordered.' );
notater_test_assert( 3 === count( $notater_test_football_requests ), 'Only the selected club and shared table should be requested.' );
notater_test_assert( 'Notater/' . NOTATER_VERSION === $notater_test_football_args[0]['user-agent'], 'Football requests must identify Notater rather than use the rejected default WordPress user agent.' );
( new Notater_Board() )->subscription_notes();
notater_test_assert( 3 === count( $notater_test_football_requests ), 'Football data must be cached across board loads.' );
$notater_test_user = 2;
notater_test_assert( array() === ( new Notater_Board() )->subscription_notes() && 3 === count( $notater_test_football_requests ), 'Another user must not receive unsubscribed club notes.' );
$notater_test_user = 1;
$notater_test_user_meta[1]['notater_show_football_manchester_united'] = '1';
$football_notes = ( new Notater_Board() )->subscription_notes();
notater_test_assert( 2 === count( $football_notes ) && 'football-manchester-united' === $football_notes[1]['id'] && str_contains( $football_notes[1]['content'], 'Næste kamp: Kunne ikke hentes.' ) && str_contains( $football_notes[1]['content'], '1. Liverpool' ), 'A failed club feed must report the affected sections without hiding other notes or standings.' );
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = array(
	'notater_subscription_action' => 'save_subscriptions',
	'notater_subscription_nonce' => 'nonce-notater_subscriptions_1',
	'notater_show_football_manchester_united' => '1',
);
try {
	( new Notater_Board() )->handle_subscriptions();
} catch ( Notater_Test_Stop $stop ) {
	notater_test_assert( str_contains( $stop->getMessage(), 'subscriptions_saved' ), 'Changing the selected club must be saved.' );
}
notater_test_assert( '' === get_user_meta( 1, 'notater_show_football_liverpool', true ) && '1' === get_user_meta( 1, 'notater_show_football_manchester_united', true ), 'Users must be able to unsubscribe from one club while retaining the other.' );

echo "Notater board tests passed.\n";
