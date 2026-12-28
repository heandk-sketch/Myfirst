<?php
/**
 * Standalone regression test: php tests/pwa.php
 */

define( 'ABSPATH', __DIR__ );

class WP_Post {
	public function __construct(
		public int $ID,
		public string $post_content,
		public string $post_status = 'publish',
		public string $post_password = '',
		public string $post_type = 'page'
	) {}
}

class WP {
	public array $query_vars = array( 'error' => '404' );
	public function __construct( public string $request ) {}
}

$rq_test_posts = array(
	1 => new WP_Post( 1, '[plugin_controller_apps]' ),
	2 => new WP_Post( 2, '[rangering_quiz]' ),
	3 => new WP_Post( 3, '[plugin_controller_apps]', 'draft' ),
	4 => new WP_Post( 4, '[rangering_quiz]' ),
	5 => new WP_Post( 5, '[rangering_quiz]' ),
);
$rq_test_post_id = 1;
$rq_test_pretty_permalinks = true;
$rq_test_access = array( 'rangering-quiz', 'other-plugin' );

function plugin_dir_path( string $file ): string { return dirname( $file ) . DIRECTORY_SEPARATOR; }
function plugin_dir_url( string $file ): string { return 'https://example.test/plugins/rangering-quiz/'; }
function register_activation_hook( string $file, array $callback ): void {}
function add_action( string $hook, mixed $callback, int $priority = 10 ): void {}
function add_shortcode( string $name, mixed $callback ): void {}
function get_option( string $name, mixed $default = false ): mixed {
	global $rq_test_pretty_permalinks, $rq_test_access;
	if ( 'permalink_structure' === $name ) {
		return $rq_test_pretty_permalinks ? '/%postname%/' : '';
	}
	if ( 'pc_local_access_entries' === $name ) {
		return array( array( 'user_id' => 1, 'passcode_hash' => 'hash', 'plugins' => $rq_test_access ) );
	}
	return 'rq_db_version' === $name ? '9' : $default;
}
function add_option( string $name, mixed $value, string $deprecated, bool $autoload ): void {}
function pc_register_access_plugin( mixed ...$args ): bool { return true; }
function pc_register_settings_page( array $args ): void {}
function wp_register_style( mixed ...$args ): void {}
function wp_register_script( mixed ...$args ): void {}
function wp_enqueue_style( string $handle ): void {}
function __( string $text, string $domain ): string { return $text; }
function esc_html__( string $text, string $domain ): string { return $text; }
function esc_html_e( string $text, string $domain ): void { echo esc_html( $text ); }
function esc_html( string $text ): string { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function sanitize_key( string $value ): string { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) ); }
function sanitize_text_field( string $value ): string { return $value; }
function sanitize_hex_color( string $value ): string { return $value; }
function esc_url_raw( string $url ): string { return $url; }
function esc_url( string $url ): string { return htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( string $value ): string { return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' ); }
function wp_unslash( mixed $value ): mixed { return $value; }
function absint( mixed $value ): int { return abs( (int) $value ); }
function home_url( string $path ): string { return 'https://example.test' . $path; }
function trailingslashit( string $value ): string { return rtrim( $value, '/' ) . '/'; }
function wp_parse_url( string $url ): array { return parse_url( $url ); }
function wp_json_encode( mixed $value ): string { return json_encode( $value ); }
function nocache_headers(): void {}
function status_header( int $status ): void { throw new RuntimeException( 'HTTP ' . $status ); }
function is_singular(): bool { return true; }
function get_queried_object_id(): int { global $rq_test_post_id; return $rq_test_post_id; }
function get_userdata( int $id ): object|false { return 1 === $id ? (object) array( 'ID' => 1 ) : false; }
function wp_salt( string $scheme ): string { return 'test-salt'; }
function do_shortcode( string $shortcode ): string { return $shortcode; }
function remove_query_arg( array|string $key, ?string $url = null ): string { return $url ?? home_url( '/apps/' ); }
function pc_render_app_menu( array $links, string $icon, string $label ): string {
	global $rq_test_menu_links;
	$rq_test_menu_links = $links;
	return 'menu';
}
function get_post( int $id = 0 ): ?WP_Post {
	global $rq_test_posts, $rq_test_post_id;
	return $rq_test_posts[ $id ?: $rq_test_post_id ] ?? null;
}
function get_permalink( ?WP_Post $post = null ): string {
	$post = $post ?? get_post();
	if ( 4 === $post->ID ) {
		return home_url( '/ranking' );
	}
	if ( 5 === $post->ID ) {
		return home_url( '/?page_id=5' );
	}
	return 1 === $post->ID ? home_url( '/apps/' ) : home_url( '/ranking/' );
}
function has_shortcode( string $content, string $shortcode ): bool {
	return str_contains( $content, '[' . $shortcode . ']' );
}
function add_query_arg( array|string $key, mixed $value, ?string $url = null ): string {
	$args = is_array( $key ) ? $key : array( $key => $value );
	$url  = is_array( $key ) ? $value : ( $url ?? home_url( '/apps/' ) );
	return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . http_build_query( $args );
}

require dirname( __DIR__, 2 ) . DIRECTORY_SEPARATOR . 'plugin-controller' . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'class-plugin-controller-pwa.php';
function pc_register_pwa( array $args ): bool { return PC_Plugin_Controller_Pwa::register_app( $args ); }
require dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'rangering-quiz.php';

rq_bootstrap_plugin();
pc_register_pwa(
	array(
		'slug'      => 'julekalender-quiz',
		'name'      => 'Julekalender Quiz',
		'shortcode' => 'julekalender_quiz',
	)
);
pc_register_pwa(
	array(
		'slug'      => 'ev-charge-log',
		'name'      => 'EV Charge Log',
		'shortcode' => 'ev_charge_log',
	)
);
$rq_test_pwa = new PC_Plugin_Controller_Pwa();

if ( isset( $argv[1], $argv[2] ) ) {
	$_GET = array(
		'pc_pwa'  => 'manifest',
		'pc_app'  => $argv[1],
		'pc_page' => $argv[2],
	);
	$rq_test_pwa->maybe_serve();
	throw new RuntimeException( 'Manifest was not served' );
}

function rq_pwa_test_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

function rq_pwa_test_manifest( string $slug, int $page ): array {
	$command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $slug ) . ' ' . $page;
	exec( $command, $output, $status );
	rq_pwa_test_assert( 0 === $status, 'Manifest request failed' );
	$manifest = json_decode( implode( "\n", $output ), true );
	rq_pwa_test_assert( is_array( $manifest ), 'Manifest is not valid JSON' );
	return $manifest;
}

$_GET = array( 'pc_app' => 'rangering-quiz' );
ob_start();
$rq_test_pwa->render_head_tags();
$head = ob_get_clean();
rq_pwa_test_assert( str_contains( $head, 'pc_app=rangering-quiz' ), 'Launcher must select the ranking manifest' );

$rq_test_post_id = 2;
$_GET = array();
ob_start();
$rq_test_pwa->render_head_tags();
$head = ob_get_clean();
rq_pwa_test_assert( str_contains( $head, 'pc_app=rangering-quiz' ), 'Direct page must select the ranking manifest' );

$ranking = rq_pwa_test_manifest( 'rangering-quiz', 1 );
$christmas = rq_pwa_test_manifest( 'julekalender-quiz', 1 );
$ev = rq_pwa_test_manifest( 'ev-charge-log', 1 );
$direct = rq_pwa_test_manifest( 'rangering-quiz', 2 );
$no_trailing_slash = rq_pwa_test_manifest( 'rangering-quiz', 4 );
$plain = rq_pwa_test_manifest( 'rangering-quiz', 5 );
rq_pwa_test_assert( 'Rangering Quiz' === $ranking['name'], 'Incorrect app name' );
rq_pwa_test_assert( 'https://example.test/pc-app/1/rangering-quiz/' === $ranking['start_url'], 'Launcher must use a separate ranking URL' );
rq_pwa_test_assert( $ranking['start_url'] === $ranking['scope'], 'Ranking scope must contain only its app path' );
rq_pwa_test_assert( 'https://example.test/apps/?pc_app=rangering-quiz' === $ranking['id'], 'Existing launcher app identity must be preserved' );
rq_pwa_test_assert( 'https://example.test/apps/?pc_app=julekalender-quiz' === $christmas['id'], 'Existing Christmas app identity must be preserved' );
rq_pwa_test_assert( $ranking['id'] !== $christmas['id'], 'The two quizzes must have distinct app identities' );
rq_pwa_test_assert( 'https://example.test/pc-app/1/julekalender-quiz/' === $christmas['scope'], 'Christmas quiz must have its own scope' );
rq_pwa_test_assert( ! str_starts_with( $ranking['start_url'], $christmas['scope'] ) && ! str_starts_with( $christmas['start_url'], $ranking['scope'] ), 'App scopes must not overlap' );
rq_pwa_test_assert( 'https://example.test/pc-app/1/ev-charge-log/' === $ev['scope'] && ! str_starts_with( $ranking['start_url'], $ev['scope'] ), 'EV Charge Log must have a separate scope' );
rq_pwa_test_assert( 'https://example.test/ranking/' === $direct['start_url'], 'Direct page must reopen the ranking quiz' );
rq_pwa_test_assert( 'https://example.test/ranking' === $no_trailing_slash['scope'], 'Scope must contain a direct start URL without a trailing slash' );
rq_pwa_test_assert( 'https://example.test/' === $plain['scope'], 'Plain permalink scope must cover the start URL' );
foreach ( array( 192, 512 ) as $index => $size ) {
	$icon = $ranking['icons'][ $index ];
	rq_pwa_test_assert( $icon['sizes'] === "{$size}x{$size}" && 'image/png' === $icon['type'], 'Incorrect icon metadata' );
	rq_pwa_test_assert( $icon['src'] === "https://example.test/plugins/rangering-quiz/assets/images/icon-{$size}.png", 'Incorrect icon URL' );
	$dimensions = getimagesize( dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . "icon-{$size}.png" );
	rq_pwa_test_assert( false !== $dimensions && $dimensions[0] === $size && $dimensions[1] === $size && IMAGETYPE_PNG === $dimensions[2], 'Incorrect icon file' );
}

foreach ( array( 'pc-app/1/unknown/', 'pc-app/2/rangering-quiz/', 'pc-app/3/rangering-quiz/' ) as $path ) {
	$request = new WP( $path );
	$rq_test_pwa->parse_app_request( $request );
	rq_pwa_test_assert( array( 'error' => '404' ) === $request->query_vars, 'Invalid routes must not resolve to a launcher' );
}
rq_pwa_test_assert( 'https://example.test/other/' === $rq_test_pwa->filter_canonical_redirect( 'https://example.test/other/' ), 'Normal canonical redirects must remain enabled' );
$request = new WP( 'pc-app/1/rangering-quiz/' );
$_GET    = array( 'pc_app' => 'julekalender-quiz' );
$rq_test_pwa->parse_app_request( $request );
rq_pwa_test_assert( array( 'page_id' => 1 ) === $request->query_vars && 'rangering-quiz' === $_GET['pc_app'], 'App route must select the launcher and the path app' );
rq_pwa_test_assert( false === $rq_test_pwa->filter_canonical_redirect( 'https://example.test/apps/' ), 'App route must not be redirected to the launcher' );
$rq_test_post_id = 1;
ob_start();
$rq_test_pwa->render_head_tags();
$head = ob_get_clean();
rq_pwa_test_assert( str_contains( $head, 'pc_app=rangering-quiz' ) && str_contains( $head, wp_json_encode( $ranking['scope'] ) ), 'App route must use the ranking manifest and worker scope' );
$rq_test_pretty_permalinks = false;
rq_pwa_test_assert( '' === PC_Plugin_Controller_Pwa::launcher_url( 1, 'rangering-quiz' ), 'Plain permalinks must retain the legacy launcher' );
$rq_test_pretty_permalinks = true;

require dirname( __DIR__, 2 ) . DIRECTORY_SEPARATOR . 'plugin-controller' . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'class-plugin-controller-access.php';
PC_Plugin_Controller_Access::register_plugin( 'rangering-quiz', 'Rangering Quiz', 'rangering_quiz' );
PC_Plugin_Controller_Access::register_plugin( 'other-plugin', 'Other Plugin', 'other_shortcode' );
$expires = time() + 3600;
$payload = "1|{$expires}";
$_COOKIE['pc_local_auth'] = $payload . '|' . hash_hmac( 'sha256', $payload . '|hash', wp_salt( 'auth' ) );
$access = new PC_Plugin_Controller_Access();
$_GET = array();
$launcher = $access->render_app_launcher();
rq_pwa_test_assert( str_contains( $launcher, 'https://example.test/pc-app/1/rangering-quiz/' ), 'Launcher card must use the separate app path' );
rq_pwa_test_assert( str_contains( $launcher, 'pc_app=other-plugin' ), 'Non-PWA launcher cards must retain their original URL' );
$_GET = array( 'pc_app' => 'rangering-quiz' );
rq_pwa_test_assert( str_contains( $access->render_app_launcher(), '[rangering_quiz]' ), 'The app route must render the selected shortcode' );
rq_pwa_test_assert( 'https://example.test/apps/' === end( $rq_test_menu_links )['url'], 'Back link must return to the original launcher' );
$rq_test_access = array();
rq_pwa_test_assert( str_contains( $access->render_app_launcher(), 'Du har ikke adgang' ), 'App routes must still enforce access grants' );
echo "PWA regression tests passed.\n";
