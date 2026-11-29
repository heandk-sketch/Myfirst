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
		public string $post_password = ''
	) {}
}

$rq_test_posts = array(
	1 => new WP_Post( 1, '[plugin_controller_apps]' ),
	2 => new WP_Post( 2, '[rangering_quiz]' ),
);
$rq_test_post_id = 1;

function plugin_dir_path( string $file ): string { return dirname( $file ) . DIRECTORY_SEPARATOR; }
function plugin_dir_url( string $file ): string { return 'https://example.test/plugins/rangering-quiz/'; }
function register_activation_hook( string $file, array $callback ): void {}
function add_action( string $hook, mixed $callback, int $priority = 10 ): void {}
function add_shortcode( string $name, mixed $callback ): void {}
function get_option( string $name ): string { return '7'; }
function add_option( string $name, mixed $value, string $deprecated, bool $autoload ): void {}
function pc_register_access_plugin( mixed ...$args ): bool { return true; }
function pc_register_settings_page( array $args ): void {}
function wp_register_style( mixed ...$args ): void {}
function wp_register_script( mixed ...$args ): void {}
function __( string $text, string $domain ): string { return $text; }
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
function get_post( int $id = 0 ): ?WP_Post {
	global $rq_test_posts, $rq_test_post_id;
	return $rq_test_posts[ $id ?: $rq_test_post_id ] ?? null;
}
function get_permalink( WP_Post $post ): string {
	return 1 === $post->ID ? home_url( '/apps/' ) : home_url( '/ranking/' );
}
function has_shortcode( string $content, string $shortcode ): bool {
	return str_contains( $content, '[' . $shortcode . ']' );
}
function add_query_arg( array|string $key, mixed $value, ?string $url = null ): string {
	$args = is_array( $key ) ? $key : array( $key => $value );
	$url  = is_array( $key ) ? $value : $url;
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

$ranking = rq_pwa_test_manifest( 'rangering-quiz', 1 );
$christmas = rq_pwa_test_manifest( 'julekalender-quiz', 1 );
$direct = rq_pwa_test_manifest( 'rangering-quiz', 2 );
rq_pwa_test_assert( 'Rangering Quiz' === $ranking['name'], 'Incorrect app name' );
rq_pwa_test_assert( 'https://example.test/apps/?pc_app=rangering-quiz' === $ranking['start_url'], 'Launcher must reopen the ranking quiz' );
rq_pwa_test_assert( $ranking['id'] !== $christmas['id'], 'The two quizzes must have distinct app identities' );
rq_pwa_test_assert( 'https://example.test/ranking/' === $direct['start_url'], 'Direct page must reopen the ranking quiz' );
foreach ( array( 192, 512 ) as $index => $size ) {
	$icon = $ranking['icons'][ $index ];
	rq_pwa_test_assert( $icon['sizes'] === "{$size}x{$size}" && 'image/png' === $icon['type'], 'Incorrect icon metadata' );
	$dimensions = getimagesize( dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . "icon-{$size}.png" );
	rq_pwa_test_assert( false !== $dimensions && $dimensions[0] === $size && $dimensions[1] === $size && IMAGETYPE_PNG === $dimensions[2], 'Incorrect icon file' );
}
echo "PWA regression tests passed.\n";
