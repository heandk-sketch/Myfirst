<?php
/**
 * Run with: php tests/notes-test.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
define( 'ABSPATH', __DIR__ );
define( 'PC_PLUGIN_VERSION', '1.0.8' );

class WP_Error {
	public function __construct( private string $message ) {}
	public function get_error_message(): string { return $this->message; }
}
function is_wp_error( mixed $value ): bool { return $value instanceof WP_Error; }
function sanitize_key( string $value ): string { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) ); }
function __( string $value, string $domain ): string { return $value; }
function esc_html__( string $value, string $domain ): string { return $value; }
function _doing_it_wrong( string $function, string $message, string $version ): void {}
function pc_get_local_access_user_id(): int { return $GLOBALS['pc_notes_user']; }
function pc_local_user_can_access( string $slug ): bool { return in_array( $slug, $GLOBALS['pc_notes_access'], true ); }
function pc_notes_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

require dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'class-plugin-controller-notes.php';

$pc_notes_user = 1;
$pc_notes_access = array( 'calendar' );
$calls = 0;
pc_notes_assert( PC_Plugin_Controller_Notes::register( 'calendar', 'Kalender', static function () use ( &$calls ): array {
	++$calls;
	return array( array( 'id' => 'event-1', 'title' => 'Aftale', 'content' => 'Indhold', 'event_start' => 1798761600, 'background_color' => '#A1b2C3' ) );
} ), 'Provider should register.' );
pc_notes_assert( ! PC_Plugin_Controller_Notes::register( 'calendar', 'Duplicate', static fn(): array => array() ), 'Duplicate providers must be rejected.' );
pc_notes_assert( PC_Plugin_Controller_Notes::register( 'other', 'Other', static fn(): array => array( array( 'id' => 'event-1', 'title' => 'Other', 'content' => '' ) ) ), 'Other provider should register.' );
$result = PC_Plugin_Controller_Notes::get_notes();
$key = hash( 'sha256', "calendar\0event-1" );
pc_notes_assert( 1 === $calls && 1 === count( $result['notes'] ) && 'Aftale' === $result['notes'][ $key ]['title'], 'Only authorized providers may return notes.' );
pc_notes_assert( 1798761600 === $result['notes'][ $key ]['event_start'], 'Event timestamps must pass through the controller.' );
pc_notes_assert( '#a1b2c3' === $result['notes'][ $key ]['background_color'], 'Valid background colours must pass through the controller.' );
$pc_notes_user = 0;
pc_notes_assert( array() === PC_Plugin_Controller_Notes::get_notes()['notes'] && 1 === $calls, 'No provider may run without local authentication.' );
$pc_notes_user = 1;
$pc_notes_access[] = 'other';
$result = PC_Plugin_Controller_Notes::get_notes();
pc_notes_assert( 2 === count( $result['notes'] ), 'Providers must not share identifiers.' );
PC_Plugin_Controller_Notes::register( 'broken', 'Broken', static fn(): WP_Error => new WP_Error( 'Source failed' ) );
$pc_notes_access[] = 'broken';
$result = PC_Plugin_Controller_Notes::get_notes();
pc_notes_assert( array( 'Source failed' ) === $result['errors'], 'Provider failures must be reported.' );
PC_Plugin_Controller_Notes::register( 'invalid-date', 'Invalid date', static fn(): array => array( array( 'id' => 'event', 'title' => 'Event', 'content' => '', 'event_start' => 'invalid' ) ) );
$pc_notes_access[] = 'invalid-date';
$result = PC_Plugin_Controller_Notes::get_notes();
pc_notes_assert( in_array( 'Notater fra Invalid date kunne ikke hentes.', $result['errors'], true ), 'Invalid event timestamps must be reported.' );
PC_Plugin_Controller_Notes::register( 'invalid-color', 'Invalid color', static fn(): array => array( array( 'id' => 'event', 'title' => 'Event', 'content' => '', 'background_color' => $GLOBALS['pc_notes_color'] ) ) );
$pc_notes_access[] = 'invalid-color';
foreach ( array( '#abc', '#123456; color:red', "#123456\n", 123456 ) as $pc_notes_color ) {
	$result = PC_Plugin_Controller_Notes::get_notes();
	pc_notes_assert( in_array( 'Notater fra Invalid color kunne ikke hentes.', $result['errors'], true ) && ! isset( $result['notes'][ hash( 'sha256', "invalid-color\0event" ) ] ), 'Invalid background colours must be rejected and reported.' );
}
echo "Plugin Controller notes tests passed.\n";
