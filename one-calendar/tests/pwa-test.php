<?php
/**
 * Run with: php tests/pwa-test.php
 */

if ( 'cli' !== PHP_SAPI ) {
	http_response_code( 403 );
	exit;
}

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

$cm_pwa_posts = array(
	1 => new WP_Post( 1, '[plugin_controller_apps]' ),
	2 => new WP_Post( 2, '[controller_calendar]' ),
);
$cm_pwa_post_id = 1;
$cm_pwa_actions = array();
$cm_pwa_access = array();
$cm_pwa_fail_registration = false;

function plugin_dir_path( string $file ): string { return dirname( $file ) . DIRECTORY_SEPARATOR; }
function plugins_url( string $path, string $file ): string { return 'https://example.test/plugins/one-calendar/' . $path; }
function add_action( string $name, mixed $callback, int $priority = 10, int $accepted_args = 1 ): void { $GLOBALS['cm_pwa_actions'][ $name ][] = $callback; }
function add_filter( string $name, mixed $callback, int $priority = 10, int $accepted_args = 1 ): void {}
function add_shortcode( string $name, mixed $callback ): void {}
function pc_register_access_plugin( string $slug, string $title, string $shortcode = '', array $icons = array(), string $plugin_file = '' ): bool {
	$GLOBALS['cm_pwa_access'] = compact( 'slug', 'shortcode', 'icons' );
	return true;
}
function pc_register_admin_page( array $args ): void {}
function pc_get_local_access_plugin_data( string $slug ): ?array { return null; }
function pc_get_local_access_users(): array { return array(); }
function pc_register_pwa( array $args ): bool {
	return ! $GLOBALS['cm_pwa_fail_registration'] && PC_Plugin_Controller_Pwa::register_app( $args );
}
function __( string $text, string $domain ): string { return $text; }
function esc_html__( string $text, string $domain ): string { return esc_html( $text ); }
function esc_html( string $text ): string { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( string $text ): string { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( string $url ): string { return htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' ); }
function esc_url_raw( string $url ): string { return $url; }
function sanitize_key( string $value ): string { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) ); }
function sanitize_text_field( string $value ): string { return $value; }
function sanitize_hex_color( string $value ): string { return $value; }
function wp_unslash( mixed $value ): mixed { return $value; }
function absint( mixed $value ): int { return abs( (int) $value ); }
function get_option( string $name, mixed $default = false ): mixed { return 'permalink_structure' === $name ? '/%postname%/' : $default; }
function home_url( string $path ): string { return 'https://example.test' . $path; }
function trailingslashit( string $value ): string { return rtrim( $value, '/' ) . '/'; }
function wp_parse_url( string $url ): array { return parse_url( $url ); }
function wp_json_encode( mixed $value ): string { return json_encode( $value ); }
function nocache_headers(): void {}
function status_header( int $status ): void { throw new RuntimeException( 'HTTP ' . $status ); }
function is_singular(): bool { return true; }
function current_user_can( string $capability ): bool { return true; }
function get_bloginfo( string $field ): string { return 'Example'; }
function get_queried_object_id(): int { return $GLOBALS['cm_pwa_post_id']; }
function get_post( int $id = 0 ): ?WP_Post { return $GLOBALS['cm_pwa_posts'][ $id ?: $GLOBALS['cm_pwa_post_id'] ] ?? null; }
function get_permalink( WP_Post $post ): string { return home_url( 1 === $post->ID ? '/apps/' : '/calendar/' ); }
function has_shortcode( string $content, string $shortcode ): bool { return str_contains( $content, '[' . $shortcode . ']' ); }
function add_query_arg( array|string $key, mixed $value, ?string $url = null ): string {
	$args = is_array( $key ) ? $key : array( $key => $value );
	$url = is_array( $key ) ? $value : $url;
	return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . http_build_query( $args );
}

require dirname( __DIR__, 2 ) . DIRECTORY_SEPARATOR . 'plugin-controller' . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'class-plugin-controller-pwa.php';
require dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'one-calendar.php';
foreach ( $cm_pwa_actions['plugins_loaded'] as $callback ) {
	$callback();
}
$controller = new PC_Plugin_Controller_Pwa();

if ( isset( $argv[1], $argv[2] ) ) {
	$_GET = array( 'pc_pwa' => $argv[1], 'pc_app' => 'controller-calendar', 'pc_page' => $argv[2] );
	$controller->maybe_serve();
	throw new RuntimeException( 'PWA response was not served.' );
}

function cm_pwa_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

function cm_pwa_response( string $type, int $page ): string {
	$command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $type ) . ' ' . $page;
	exec( $command, $output, $status );
	cm_pwa_assert( 0 === $status, 'PWA request failed.' );
	return implode( "\n", $output );
}

$manifest = json_decode( cm_pwa_response( 'manifest', 1 ), true );
cm_pwa_assert( is_array( $manifest ) && 'One Calendar' === $manifest['name'] && 'standalone' === $manifest['display'], 'The launcher must provide an installable Calendar manifest.' );
cm_pwa_assert( 'https://example.test/pc-app/1/controller-calendar/' === $manifest['start_url'] && $manifest['start_url'] === $manifest['scope'], 'The Calendar launcher must have its own app URL and scope.' );
cm_pwa_assert( 'https://example.test/apps/?pc_app=controller-calendar' === $manifest['id'], 'The Calendar app identity must use its access slug.' );
$direct = json_decode( cm_pwa_response( 'manifest', 2 ), true );
cm_pwa_assert( is_array( $direct ) && 'https://example.test/calendar/' === $direct['start_url'], 'A direct Calendar page must also be installable.' );
foreach ( array( 192, 512 ) as $index => $size ) {
	$url = "https://example.test/plugins/one-calendar/assets/images/icon-{$size}.png";
	$icon = $manifest['icons'][ $index ];
	$dimensions = getimagesize( dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . "icon-{$size}.png" );
	cm_pwa_assert( $url === $icon['src'] && "{$size}x{$size}" === $icon['sizes'] && 'image/png' === $icon['type'] && false !== $dimensions && $size === $dimensions[0] && $size === $dimensions[1] && IMAGETYPE_PNG === $dimensions[2], 'The manifest must reference correctly sized PNG icons.' );
	cm_pwa_assert( $url === $cm_pwa_access['icons'][ (string) $size ], 'The app launcher must use the Calendar icon.' );
}
cm_pwa_assert( 'controller-calendar' === $cm_pwa_access['slug'] && 'controller_calendar' === $cm_pwa_access['shortcode'], 'The installable app must retain the existing Calendar access grant.' );
$_GET = array( 'pc_app' => 'controller-calendar' );
ob_start();
$controller->render_head_tags();
$head = ob_get_clean();
cm_pwa_assert( str_contains( $head, 'pc_app=controller-calendar' ) && str_contains( $head, wp_json_encode( $manifest['scope'] ) ), 'The launcher must load the Calendar manifest and service worker.' );
$request = new WP( 'pc-app/1/controller-calendar/' );
$controller->parse_app_request( $request );
cm_pwa_assert( array( 'page_id' => 1 ) === $request->query_vars && 'controller-calendar' === $_GET['pc_app'], 'The installed app URL must resolve to the Calendar launcher.' );
$worker = cm_pwa_response( 'sw', 1 );
cm_pwa_assert( str_contains( $worker, 'fetch(event.request)' ) && ! str_contains( $worker, 'caches.open' ) && ! str_contains( $worker, 'cache.put' ), 'Private calendar pages must not be cached by the service worker.' );
$cm_pwa_fail_registration = true;
( new CM_Calendar() )->init();
cm_pwa_assert( isset( $cm_pwa_actions['admin_notices'] ), 'Failed app registration must notify administrators.' );
ob_start();
end( $cm_pwa_actions['admin_notices'] )();
$notice = ob_get_clean();
cm_pwa_assert( str_contains( $notice, 'kunne ikke aktivere app-installation' ), 'The registration failure notice must explain the problem.' );
echo "One Calendar PWA tests passed.\n";
