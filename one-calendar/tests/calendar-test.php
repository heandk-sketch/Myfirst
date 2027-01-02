<?php
/**
 * Run with: php tests/calendar-test.php
 */

if ( 'cli' !== PHP_SAPI ) {
	http_response_code( 403 );
	exit;
}

define( 'ABSPATH', __DIR__ );
define( 'CM_PLUGIN_DIR', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
define( 'CM_PLUGIN_FILE', CM_PLUGIN_DIR . 'one-calendar.php' );
define( 'CM_PLUGIN_VERSION', '0.3.0' );
define( 'CM_MAIL_KEY', base64_encode( str_repeat( 'k', 32 ) ) );

$cm_test_options = array( 'date_format' => 'Y-m-d', 'time_format' => 'H:i' );
$cm_test_access = true;
$cm_test_user = 1;
$cm_test_ssl = true;
$cm_test_requests = array();
$cm_test_selections = array();
$cm_test_users = array( 1 => 'User One', 2 => 'User Two' );

class WP_Error {
	private string $message;
	public function __construct( string $code, string $message ) { $this->message = $message; }
	public function get_error_message(): string { return $this->message; }
}

class WP_Post {
	public function __construct( public string $post_content ) {}
}

function get_queried_object() { return $GLOBALS['cm_test_queried_object'] ?? null; }
function is_admin(): bool { return $GLOBALS['cm_test_is_admin'] ?? false; }
function has_shortcode( $content, $shortcode ): bool { return str_contains( $content, '[' . $shortcode . ']' ); }
function nocache_headers(): void { $GLOBALS['cm_test_nocache_calls'] = ( $GLOBALS['cm_test_nocache_calls'] ?? 0 ) + 1; }
function pc_local_user_can_access( $slug ): bool { return $GLOBALS['cm_test_access']; }
function pc_get_local_access_user_id(): int { return $GLOBALS['cm_test_user']; }
function pc_get_note_preference( string $key ): string { return 'calendar_period' === $key ? $GLOBALS['cm_test_period'] ?? '' : ''; }
function pc_has_note_subscription( string $key ): bool { return 'holiday_countdown' === $key && ! empty( $GLOBALS['cm_test_subscribed'] ); }
function pc_get_local_access_plugin_data( $slug ): ?array { return $GLOBALS['cm_test_selections'][ $GLOBALS['cm_test_user'] ] ?? null; }
function pc_get_local_access_users(): array { return $GLOBALS['cm_test_users']; }
function current_user_can( $capability ): bool { return $GLOBALS['cm_test_admin'] ?? true; }
function is_ssl(): bool { return $GLOBALS['cm_test_ssl']; }
function get_option( $name, $default = false ) { return $GLOBALS['cm_test_options'][ $name ] ?? $default; }
function update_option( $name, $value, $autoload = null ): bool {
	if ( ! empty( $GLOBALS['cm_test_fail_owner_save'] ) && str_starts_with( $name, 'cm_calendar_owner_' ) ) { return false; }
	$GLOBALS['cm_test_options'][ $name ] = $value;
	return true;
}
function delete_option( $name ): bool { unset( $GLOBALS['cm_test_options'][ $name ] ); return true; }
function wp_parse_url( $url ) { return parse_url( $url ); }
function is_email( $email ): bool { return false !== filter_var( $email, FILTER_VALIDATE_EMAIL ); }
function check_admin_referer( $action ): void {
	if ( ( $_POST['_wpnonce'] ?? '' ) !== $action ) {
		throw new RuntimeException( 'bad nonce' );
	}
}
function wp_unslash( $value ) { return $value; }
function sanitize_text_field( $value ): string { return trim( preg_replace( '/[\r\n\t]+/', ' ', strip_tags( $value ) ) ); }
function cm_test_query_url( string $url, array $add, array $remove ): string {
	$parts = parse_url( $url );
	parse_str( $parts['query'] ?? '', $query );
	foreach ( $remove as $key ) { unset( $query[ $key ] ); }
	$query = array_merge( $query, $add );
	$base = isset( $parts['host'] ) ? ( $parts['scheme'] ?? 'https' ) . '://' . $parts['host'] : '';
	$base .= $parts['path'] ?? '';
	return $base . ( $query ? '?' . http_build_query( $query ) : '' ) . ( isset( $parts['fragment'] ) ? '#' . $parts['fragment'] : '' );
}
function add_query_arg( $key, $value, $url ): string { return cm_test_query_url( $url, array( $key => $value ), array() ); }
function remove_query_arg( $key, $url ): string { return cm_test_query_url( $url, array(), (array) $key ); }
function is_wp_error( $value ): bool { return $value instanceof WP_Error; }
function absint( $value ): int { return abs( (int) $value ); }
function wp_remote_retrieve_response_code( $response ): int { return $response['status']; }
function wp_remote_retrieve_body( $response ): string { return $response['body']; }
function wp_remote_retrieve_header( $response, $name ): string { return $response['headers'][ strtolower( $name ) ] ?? ''; }
function wp_safe_remote_request( $url, $args ): array {
	$GLOBALS['cm_test_requests'][] = array( $url, $args );
	if ( isset( $GLOBALS['cm_test_http_handler'] ) ) {
		return $GLOBALS['cm_test_http_handler']( $url, $args );
	}
	return array( 'status' => $GLOBALS['cm_test_status'] ?? 207, 'body' => $GLOBALS['cm_test_xml'] );
}
function wp_enqueue_style( ...$args ): void {}
function wp_enqueue_script( ...$args ): void { $GLOBALS['cm_test_scripts'][] = $args[0]; }
function wp_unique_id( $prefix = '' ): string { static $id = 0; return $prefix . ++$id; }
function wp_salt( $scheme ): string { return 'test-salt'; }
function wp_nonce_field( $action, $name = '_wpnonce', $referer = true, $echo = true ): string { return '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $action ) . '" />'; }
function selected( $value, $current, $echo = true ): string { return $value === $current ? ' selected="selected"' : ''; }
function plugins_url( $path, $file ): string { return $path; }
function esc_url( $value ): string { return esc_attr( $value ); }
function home_url( $path ): string { return 'https://example.test' . $path; }
function wp_validate_redirect( $url, $fallback ): string { return str_starts_with( $url, '/' ) && ! str_starts_with( $url, '//' ) ? $url : $fallback; }
function esc_html__( $text, $domain ): string { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $text ): string { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ): string { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr__( $text, $domain ): string { return esc_attr( $text ); }
function __( $text, $domain ): string { return $text; }
function wp_die( $message, $title = '', $args = array() ): void { throw new RuntimeException( $message ); }
function wp_safe_redirect( $url ): void { $GLOBALS['cm_test_last_redirect'] = $url; throw new RuntimeException( 'redirect' ); }
function admin_url( $path ): string { return $path; }
function wp_timezone(): DateTimeZone { return new DateTimeZone( 'Europe/Copenhagen' ); }
function wp_date( $format, $time, $timezone = null ): string { return ( new DateTimeImmutable( '@' . $time ) )->setTimezone( $timezone )->format( $format ); }

require_once CM_PLUGIN_DIR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
require_once CM_PLUGIN_DIR . 'includes' . DIRECTORY_SEPARATOR . 'class-one-calendar.php';

function cm_test_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

function cm_test_calendar_dom( string $html ): DOMXPath {
	$document = new DOMDocument();
	$previous = libxml_use_internal_errors( true );
	$document->loadHTML( '<?xml encoding="UTF-8">' . $html );
	libxml_clear_errors();
	libxml_use_internal_errors( $previous );
	return new DOMXPath( $document );
}

function cm_test_result( callable $action, string $expected ): void {
	try {
		$action();
		throw new RuntimeException( 'Action unexpectedly returned.' );
	} catch ( RuntimeException $exception ) {
		cm_test_assert( $expected === $exception->getMessage(), 'Unexpected action result: ' . $exception->getMessage() );
	}
}

function cm_test_save( CM_Calendar $calendar, string $email, string $url, string $password, string $operation = 'save' ): void {
	$_POST = array( '_wpnonce' => 'cm_save_calendar', 'cm_email' => $email, 'cm_url' => $url, 'cm_password' => $password, 'cm_operation' => $operation );
	try {
		$calendar->save_account();
		throw new RuntimeException( 'Save unexpectedly returned.' );
	} catch ( RuntimeException $exception ) {
		cm_test_assert( 'redirect' === $exception->getMessage(), 'Save failed: ' . $exception->getMessage() );
	}
}

$calendar = new CM_Calendar();
$cm_test_queried_object = new WP_Post( '[unrelated]' );
$calendar->disable_cache();
cm_test_assert( ! defined( 'DONOTCACHEPAGE' ) && empty( $cm_test_nocache_calls ), 'Unrelated pages must not disable caching.' );
$cm_test_queried_object = new WP_Post( '[controller_calendar]' );
$cm_test_is_admin = true;
$calendar->disable_cache();
cm_test_assert( ! defined( 'DONOTCACHEPAGE' ) && empty( $cm_test_nocache_calls ), 'Admin requests must not disable caching.' );
$cm_test_is_admin = false;
$calendar->disable_cache();
cm_test_assert( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE && 1 === $cm_test_nocache_calls, 'Calendar pages must disable compatible page caches.' );
$cm_test_queried_object = new WP_Post( '[plugin_controller_apps]' );
$calendar->disable_cache();
cm_test_assert( 2 === $cm_test_nocache_calls, 'Launcher and app-route pages must receive no-cache headers.' );
$url = 'https://caldav.one.com/calendars/users/user@example.com/calendar';
cm_test_save( $calendar, 'user@example.com', $url, 'example password' );
$account = $cm_test_options['cm_one_calendar'];
cm_test_assert( ! str_contains( $account['password'], 'example password' ), 'Password must be encrypted.' );
cm_test_save( $calendar, 'user@example.com', $url, '' );
cm_test_assert( $account['password'] === $cm_test_options['cm_one_calendar']['password'], 'Blank password must preserve credentials.' );
$_POST = array( '_wpnonce' => 'cm_save_calendar', 'cm_email' => 'another@example.com', 'cm_url' => $url, 'cm_password' => '', 'cm_operation' => 'save' );
try {
	$calendar->save_account();
	throw new RuntimeException( 'Changing account without password succeeded.' );
} catch ( RuntimeException $exception ) {
	cm_test_assert( 'Changing account without password succeeded.' !== $exception->getMessage() && 'redirect' !== $exception->getMessage(), 'Changing account must require a password.' );
}
cm_test_assert( $account === $cm_test_options['cm_one_calendar'], 'Rejected changes must not alter saved credentials.' );

$account_id_method = new ReflectionMethod( CM_Calendar::class, 'account_id' );
$account_id = $account_id_method->invoke( null, $account );
$entry = array( 'user_id' => 1, 'plugins' => array( 'controller-calendar' ), 'plugin_data' => array() );
$_POST = array();
cm_test_assert( is_wp_error( $calendar->validate_access_entry( $entry, 1 ) ), 'Existing grants must require an explicit account selection.' );
$_POST['cm_calendar_selection'][1] = 'invalid';
cm_test_assert( is_wp_error( $calendar->validate_access_entry( $entry, 1 ) ), 'Invalid calendar selection must be rejected.' );
$_POST['cm_calendar_selection'][1] = $account_id;
$selected = $calendar->validate_access_entry( $entry, 1 );
cm_test_assert( ! is_wp_error( $selected ) && $account_id === $selected['plugin_data']['controller-calendar']['account_id'], 'Explicit selection must be saved.' );
cm_test_assert( false === $selected['plugin_data']['controller-calendar']['can_create'], 'Calendar access must not grant event creation by default.' );
$_POST['cm_calendar_create'][1] = '1';
$selected_creator = $calendar->validate_access_entry( $entry, 1 );
cm_test_assert( true === $selected_creator['plugin_data']['controller-calendar']['can_create'], 'Event creation must require an explicit grant.' );
unset( $_POST['cm_calendar_create'] );
$entry['user_id'] = 2;
$selected_second = $calendar->validate_access_entry( $entry, 1 );
cm_test_assert( ! is_wp_error( $selected_second ) && $selected['plugin_data'] === $selected_second['plugin_data'], 'Two users may select the same calendar.' );
$_POST['cm_calendar_original_user'][1] = 1;
$_POST['cm_calendar_original_selection'][1] = $account_id;
cm_test_assert( is_wp_error( $calendar->validate_access_entry( $entry, 1 ) ), 'A changed user must not inherit a slot selection.' );
$selected['plugins'] = array();
$revoked = $calendar->validate_access_entry( $selected, 1 );
cm_test_assert( ! isset( $revoked['plugin_data']['controller-calendar'] ), 'Revoking Calendar access must clear its selection.' );
$cm_test_selections = array( 1 => array( 'account_id' => $account_id ), 2 => array( 'account_id' => $account_id ) );

$_POST = array(
	'_wpnonce' => 'cm_save_owner_colors',
	'cm_owner_colors' => array( 'everyone' => '#123456', 'user-1' => '#b12233', 'user-2' => '#128855' ),
);
cm_test_result( array( $calendar, 'save_owner_colors' ), 'redirect' );
cm_test_assert( '#123456' === $cm_test_options['cm_calendar_owner_colors']['everyone'] && '#b12233' === $cm_test_options['cm_calendar_owner_colors']['user-1'], 'Admin-selected owner colours must be saved.' );
$_POST['cm_owner_colors']['user-1'] = '#abc;url(test)';
cm_test_result( array( $calendar, 'save_owner_colors' ), 'Vælg en gyldig farve for hver ejer.' );
cm_test_assert( '#b12233' === $cm_test_options['cm_calendar_owner_colors']['user-1'], 'Invalid colours must not change saved colours.' );
$cm_test_admin = false;
cm_test_result( array( $calendar, 'save_owner_colors' ), 'Administratoradgang via HTTPS er påkrævet.' );
$cm_test_admin = true;
$_POST['_wpnonce'] = 'wrong';
cm_test_result( array( $calendar, 'save_owner_colors' ), 'bad nonce' );

$valid_url = new ReflectionMethod( CM_Calendar::class, 'valid_url' );
foreach ( array( 'http://caldav.one.com/a', 'https://caldav.one.com.evil.example/a', 'https://evil.example/a', 'https://user@caldav.one.com/a', 'https://caldav.one.com:8443/a', 'https://caldav.one.com/a?redirect=1' ) as $bad_url ) {
	cm_test_assert( ! $valid_url->invoke( null, $bad_url ), 'Unsafe calendar URL was accepted.' );
}
cm_test_assert( $valid_url->invoke( null, $url ), 'Valid one.com calendar URL was rejected.' );
$resource_method = new ReflectionMethod( CM_Calendar::class, 'resource_url' );
cm_test_assert( $url . '/event.ics' === $resource_method->invoke( null, $url, 'event.ics' ), 'Relative resource names must resolve inside the selected calendar.' );
cm_test_assert( '' !== $resource_method->invoke( null, $url, str_replace( '@', '%40', wp_parse_url( $url )['path'] ) . '/event.ics' ), 'Encoded account names in DAV hrefs must be supported.' );
foreach ( array( 'https://evil.example/event.ics', '//evil.example/event.ics', '/other/event.ics', wp_parse_url( $url )['path'] . '/%2e%2e/other.ics', wp_parse_url( $url )['path'] . '/name%2fother.ics', wp_parse_url( $url )['path'] . '/name%00.ics' ) as $bad_href ) {
	cm_test_assert( '' === $resource_method->invoke( null, $url, $bad_href ), 'Unsafe DAV resource href must be rejected.' );
}

$events_method = new ReflectionMethod( CM_Calendar::class, 'events' );
$start = new DateTimeImmutable( '2026-03-27T00:00:00Z' );
$end = new DateTimeImmutable( '2026-04-04T00:00:00Z' );
$ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VEVENT\r\nUID:recurring\r\nDTSTART;TZID=Europe/Copenhagen:20260328T100000\r\nDTEND;TZID=Europe/Copenhagen:20260328T110000\r\nRRULE:FREQ=DAILY;COUNT=4\r\nEXDATE;TZID=Europe/Copenhagen:20260329T100000\r\nSUMMARY:Daily meeting\r\nEND:VEVENT\r\nBEGIN:VEVENT\r\nUID:all-day\r\nDTSTART;VALUE=DATE:20260330\r\nDTEND;VALUE=DATE:20260331\r\nSUMMARY:All day\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
$events = $events_method->invoke( null, array( $ics ), $start, $end );
cm_test_assert( 4 === count( $events ), 'Recurring and all-day events must be expanded; exclusions respected.' );
cm_test_assert( $events[1]['all_day'] && 'All day' === $events[1]['title'], 'All-day events must retain their date.' );
cm_test_assert( '10:00' === $events[2]['start']->setTimezone( wp_timezone() )->format( 'H:i' ), 'Recurring events must retain local time across daylight saving.' );
cm_test_assert( 'recurring' === $events[0]['uid'] && 'recurring' === $events[2]['uid'] && 'recurring' === $events[3]['uid'], 'Recurring instances must retain the series UID for owner assignments.' );
$end_of_day = $events_method->invoke( null, array( $ics ), new DateTimeImmutable( '2026-03-30T22:30:00Z' ), new DateTimeImmutable( '2026-03-31T23:00:00Z' ) );
cm_test_assert( ! in_array( 'All day', array_column( $end_of_day, 'title' ), true ), 'Ended all-day events must respect the local timezone.' );

$future = ( new DateTimeImmutable( 'tomorrow', wp_timezone() ) )->setTime( 0, 30 )->setTimezone( new DateTimeZone( 'UTC' ) );
$ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VEVENT\r\nUID:test\r\nDTSTART:" . $future->format( 'Ymd\THis\Z' ) . "\r\nDTEND:" . $future->modify( '+1 hour' )->format( 'Ymd\THis\Z' ) . "\r\nSUMMARY:<script>Event</script>\r\nLOCATION:<script>Place</script>\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
$cm_test_xml = '<?xml version="1.0"?><d:multistatus xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav"><d:response><d:propstat><d:prop><c:calendar-data>' . htmlspecialchars( $ics, ENT_XML1, 'UTF-8' ) . '</c:calendar-data></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response></d:multistatus>';
$_GET = array( 'cm_month' => $future->setTimezone( wp_timezone() )->format( 'Y-m' ) );
$cm_test_selections[1] = null;
cm_test_assert( str_contains( $calendar->render_calendar(), 'vælge din kalenderkonto' ) && empty( $cm_test_requests ), 'Old grants must not fetch events before explicit selection.' );
$cm_test_selections[1] = array( 'account_id' => 'invalid' );
cm_test_assert( str_contains( $calendar->render_calendar(), 'vælge din kalenderkonto' ) && empty( $cm_test_requests ), 'Invalid selections must not fetch events.' );
$cm_test_selections[1] = array( 'account_id' => $account_id );
$html = $calendar->render_calendar();
cm_test_assert( str_contains( $html, '&lt;script&gt;Event&lt;/script&gt;' ) && str_contains( $html, '&lt;script&gt;Place&lt;/script&gt;' ) && ! str_contains( $html, '<script>' ), 'Calendar data must be escaped.' );
cm_test_assert( $url === $cm_test_requests[0][0] && 'REPORT' === $cm_test_requests[0][1]['method'] && 0 === $cm_test_requests[0][1]['redirection'], 'Calendar fetch must use read-only REPORT without redirects.' );

$cm_test_requests = array();
$live = $calendar->live_notes();
$live_prefix = $future->setTimezone( wp_timezone() )->format( 'j/n' ) . ' - ';
cm_test_assert( 1 === count( $live ) && $live_prefix . '<script>Event</script>' === $live[0]['title'] && str_contains( $live[0]['content'], '<script>Place</script>' ), 'A timed event note title must start with its local start date.' );
cm_test_assert( $future->getTimestamp() === $live[0]['event_start'], 'A calendar note must include its actual start timestamp.' );
cm_test_assert( '#c6def9' === $live[0]['background_color'], 'An unassigned event must use the calendar fallback colour.' );
$live_owner_key = 'cm_calendar_owner_' . hash( 'sha256', $account_id . "\0test" );
$cm_test_options[ $live_owner_key ] = 'user-1';
cm_test_assert( '#b12233' === $calendar->live_notes()[0]['background_color'], 'A live note must use its event owner colour.' );
$cm_test_options['cm_calendar_owner_colors']['user-1'] = '#102030';
cm_test_assert( '#102030' === $calendar->live_notes()[0]['background_color'], 'Changing an owner colour must update the note.' );
$cm_test_options[ $live_owner_key ] = 'user-2';
cm_test_assert( '#128855' === $calendar->live_notes()[0]['background_color'], 'Changing an event owner must update the note.' );
$cm_test_options[ $live_owner_key ] = 'user-999';
cm_test_assert( '#c6def9' === $calendar->live_notes()[0]['background_color'], 'An unavailable owner must use the calendar fallback colour.' );
unset( $cm_test_options[ $live_owner_key ] );
$cm_test_options['cm_calendar_owner_colors']['user-1'] = '#b12233';
$live_id = $live[0]['id'];
$cm_test_access = false;
$cm_test_requests = array();
cm_test_assert( array() === $calendar->live_notes() && empty( $cm_test_requests ), 'A user without calendar access must not fetch live notes.' );
$cm_test_access = true;
$cm_test_selections[1] = array( 'account_id' => 'invalid' );
cm_test_assert( is_wp_error( $calendar->live_notes() ) && empty( $cm_test_requests ), 'The selected calendar must be checked before fetching live notes.' );
$cm_test_selections[1] = array( 'account_id' => $account_id );
$cm_test_ssl = false;
cm_test_assert( is_wp_error( $calendar->live_notes() ) && empty( $cm_test_requests ), 'Live calendar notes require HTTPS.' );
$cm_test_ssl = true;
cm_test_assert( $live_id === $calendar->live_notes()[0]['id'], 'A calendar occurrence must keep the same note identity across requests.' );
$original_xml = $cm_test_xml;
$cm_test_xml = str_replace( 'Event', 'Changed event', $original_xml );
$changed_live = $calendar->live_notes();
cm_test_assert( $live_id === $changed_live[0]['id'] && $live_prefix . '<script>Changed event</script>' === $changed_live[0]['title'], 'Editing an event must refresh its note without losing the position identity.' );
$cm_test_status = 500;
cm_test_assert( is_wp_error( $calendar->live_notes() ), 'Calendar connection errors must not be presented as an empty list.' );
unset( $cm_test_status );
$today = ( new DateTimeImmutable( 'now', wp_timezone() ) )->setTime( 0, 0 );
$live_ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\n"
	. "BEGIN:VEVENT\r\nUID:ongoing\r\nDTSTART;VALUE=DATE:" . $today->modify( '-1 day' )->format( 'Ymd' ) . "\r\nDTEND;VALUE=DATE:" . $today->modify( '+1 day' )->format( 'Ymd' ) . "\r\nSUMMARY:Ongoing\r\nEND:VEVENT\r\n"
	. "BEGIN:VEVENT\r\nUID:today\r\nDTSTART;VALUE=DATE:" . $today->format( 'Ymd' ) . "\r\nDTEND;VALUE=DATE:" . $today->modify( '+1 day' )->format( 'Ymd' ) . "\r\nSUMMARY:Today\r\nEND:VEVENT\r\n"
	. "BEGIN:VEVENT\r\nUID:repeat\r\nDTSTART;VALUE=DATE:" . $today->modify( '+1 day' )->format( 'Ymd' ) . "\r\nDTEND;VALUE=DATE:" . $today->modify( '+2 days' )->format( 'Ymd' ) . "\r\nRRULE:FREQ=DAILY;COUNT=2\r\nSUMMARY:Repeat\r\nEND:VEVENT\r\n"
	. "BEGIN:VEVENT\r\nUID:past\r\nDTSTART;VALUE=DATE:" . $today->modify( '-1 day' )->format( 'Ymd' ) . "\r\nDTEND;VALUE=DATE:" . $today->format( 'Ymd' ) . "\r\nSUMMARY:Past\r\nEND:VEVENT\r\n"
	. "BEGIN:VEVENT\r\nUID:outside\r\nDTSTART;VALUE=DATE:" . $today->modify( '+7 days' )->format( 'Ymd' ) . "\r\nDTEND;VALUE=DATE:" . $today->modify( '+8 days' )->format( 'Ymd' ) . "\r\nSUMMARY:Outside\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
$cm_test_xml = '<?xml version="1.0"?><d:multistatus xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav"><d:response><d:propstat><d:prop><c:calendar-data>' . htmlspecialchars( $live_ics, ENT_XML1, 'UTF-8' ) . '</c:calendar-data></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response></d:multistatus>';
$repeat_owner_key = 'cm_calendar_owner_' . hash( 'sha256', $account_id . "\0repeat" );
$cm_test_options[ $repeat_owner_key ] = 'user-2';
$live = $calendar->live_notes();
cm_test_assert( array(
	$today->modify( '-1 day' )->format( 'j/n' ) . ' - Ongoing',
	$today->format( 'j/n' ) . ' - Today',
	$today->modify( '+1 day' )->format( 'j/n' ) . ' - Repeat',
	$today->modify( '+2 days' )->format( 'j/n' ) . ' - Repeat',
) === array_column( $live, 'title' ) && 4 === count( array_unique( array_column( $live, 'id' ) ) ), 'Ongoing, all-day and recurring notes must show each occurrence start date.' );
cm_test_assert( array( '#c6def9', '#c6def9', '#128855', '#128855' ) === array_column( $live, 'background_color' ), 'Each recurring occurrence must use its series owner colour.' );
$overview = "Kalendernotater:\n- " . implode( "\n- ", array_column( $live, 'title' ) );
foreach ( $live as $note ) {
	cm_test_assert( str_contains( $note['content'], 'Start:' ) && str_contains( $note['content'], 'Slut:' ) && str_ends_with( $note['content'], $overview ), 'Every calendar note must preserve its details and list exactly the displayed headings.' );
}
cm_test_assert( ! str_contains( $overview, 'Outside' ) && ! str_contains( $overview, 'Past' ), 'Events outside the selected period or already ended must not appear in the overview.' );
unset( $cm_test_options[ $repeat_owner_key ] );
$cm_test_period = '2w';
$extended_live = $calendar->live_notes();
cm_test_assert( in_array( $today->modify( '+7 days' )->format( 'j/n' ) . ' - Outside', array_column( $extended_live, 'title' ), true ), 'A longer chosen period must include later events.' );
cm_test_assert( str_ends_with( $extended_live[0]['content'], "Kalendernotater:\n- " . implode( "\n- ", array_column( $extended_live, 'title' ) ) ), 'The overview must follow the selected calendar period.' );
$cm_test_period = '';
$cm_test_xml = $original_xml;

$cm_test_subscribed = true;
$holiday_start = $today->modify( '+12 days' );
$holiday_ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\n"
	. "BEGIN:VEVENT\r\nUID:ongoing-holiday\r\nDTSTART;VALUE=DATE:" . $today->format( 'Ymd' ) . "\r\nDTEND;VALUE=DATE:" . $today->modify( '+2 days' )->format( 'Ymd' ) . "\r\nSUMMARY:Juleferie\r\nEND:VEVENT\r\n"
	. "BEGIN:VEVENT\r\nUID:next-holiday\r\nDTSTART;VALUE=DATE:" . $holiday_start->format( 'Ymd' ) . "\r\nDTEND;VALUE=DATE:" . $holiday_start->modify( '+7 days' )->format( 'Ymd' ) . "\r\nSUMMARY:Vinterferie\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
$cm_test_xml = '<?xml version="1.0"?><d:multistatus xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav"><d:response><d:propstat><d:prop><c:calendar-data>' . htmlspecialchars( $holiday_ics, ENT_XML1, 'UTF-8' ) . '</c:calendar-data></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response></d:multistatus>';
$holiday_owner_key = 'cm_calendar_owner_' . hash( 'sha256', $account_id . "\0next-holiday" );
$cm_test_options[ $holiday_owner_key ] = 'user-1';
$live = $calendar->live_notes();
cm_test_assert( $holiday_start->format( 'j/n' ) . ' - 12 dage til Vinterferie' === $live[ count( $live ) - 1 ]['title'], 'Subscribers must see a countdown to the next holiday that has not started.' );
cm_test_assert( '#b12233' === $live[ count( $live ) - 1 ]['background_color'], 'The holiday countdown must use the selected holiday owner colour.' );
$overview = "Kalendernotater:\n- " . implode( "\n- ", array_column( $live, 'title' ) );
foreach ( $live as $note ) {
	cm_test_assert( str_contains( $note['content'], 'Start:' ) && str_ends_with( $note['content'], $overview ), 'Each calendar note, including the holiday countdown, must list all displayed calendar headings.' );
}
unset( $cm_test_options[ $holiday_owner_key ] );
$cm_test_subscribed = false;
cm_test_assert( ! str_contains( implode( ' ', array_column( $calendar->live_notes(), 'title' ) ), 'dage til' ), 'The countdown must require a subscription.' );
$cm_test_xml = $original_xml;
$cm_test_requests = array();
$saved_xml = $cm_test_xml;
$_GET = array();
$html = $calendar->render_calendar();
$current_month = ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m' );
cm_test_assert( str_contains( $html, 'name="cm_month"' ) && str_contains( $html, 'value="' . $current_month . '"' ), 'Without a selection the current local month must be displayed.' );
$today = ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
$today_dom = cm_test_calendar_dom( $html );
cm_test_assert( 1 === $today_dom->query( '//li[contains(@class, "cm-calendar__day--today") and @data-date="' . $today . '"]/time[@aria-current="date"]/span[contains(@class, "cm-calendar__today-label") and text()="I dag"]' )->length, 'Today must be highlighted and labelled in the site timezone.' );
cm_test_assert( str_contains( $html, 'data-cm-scroll-today' ) && in_array( 'controller-calendar-today', $cm_test_scripts ?? array(), true ), 'Opening the default month must enable scrolling to today.' );
$cm_test_scripts = array();
$_GET = array( 'cm_month' => $current_month );
$manual_month_html = $calendar->render_calendar();
cm_test_assert( str_contains( $manual_month_html, 'data-cm-scroll-today' ) && in_array( 'controller-calendar-today', $cm_test_scripts, true ) && str_contains( $manual_month_html, 'cm-calendar__today-label' ), 'Opening the current month explicitly must enable scrolling to today.' );
$next_month = ( new DateTimeImmutable( 'first day of next month', wp_timezone() ) )->format( 'Y-m' );
$_GET = array( 'cm_month' => $next_month, 'cm_month_nav' => 'previous' );
cm_test_assert( str_contains( $calendar->render_calendar(), 'data-cm-scroll-today' ), 'Navigating to the current month must enable scrolling to today.' );
$_GET = array( 'cm_month' => $next_month );
cm_test_assert( ! str_contains( $calendar->render_calendar(), 'data-cm-scroll-today' ), 'A different month must not scroll to today.' );
$cm_test_requests = array();
$month_ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VEVENT\r\nUID:march\r\nDTSTART;TZID=Europe/Copenhagen:20930329T100000\r\nDTEND;TZID=Europe/Copenhagen:20930329T110000\r\nSUMMARY:March event\r\nEND:VEVENT\r\nBEGIN:VEVENT\r\nUID:april\r\nDTSTART;TZID=Europe/Copenhagen:20930401T100000\r\nDTEND;TZID=Europe/Copenhagen:20930401T110000\r\nSUMMARY:April event\r\nEND:VEVENT\r\nBEGIN:VEVENT\r\nUID:multi\r\nDTSTART;VALUE=DATE:20930228\r\nDTEND;VALUE=DATE:20930303\r\nSUMMARY:Trip\r\nEND:VEVENT\r\nBEGIN:VEVENT\r\nUID:duration\r\nDTSTART;TZID=Europe/Copenhagen:20930328T230000\r\nDURATION:PT3H\r\nSUMMARY:Night event\r\nEND:VEVENT\r\nBEGIN:VEVENT\r\nUID:single\r\nDTSTART;VALUE=DATE:20930315\r\nSUMMARY:Single day\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
$month_ics = str_replace( "END:VCALENDAR\r\n", "BEGIN:VEVENT\r\nUID:series\r\nDTSTART;TZID=Europe/Copenhagen:20930310T090000\r\nDTEND;TZID=Europe/Copenhagen:20930310T100000\r\nRRULE:FREQ=DAILY;COUNT=2\r\nSUMMARY:Repeating event\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n", $month_ics );
$cm_test_xml = '<?xml version="1.0"?><d:multistatus xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav"><d:response><d:propstat><d:prop><c:calendar-data>' . htmlspecialchars( $month_ics, ENT_XML1, 'UTF-8' ) . '</c:calendar-data></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response></d:multistatus>';
$_GET = array( 'cm_month' => '2093-03', 'pc_app' => 'controller-calendar', 'page_id' => '42', 'other' => array( 'test' => '<value>' ) );
$_SERVER['REQUEST_URI'] = '/calendar/?pc_app=controller-calendar&cm_month=2093-03';
$html = $calendar->render_calendar();
cm_test_assert( str_contains( $html, 'March event' ) && ! str_contains( $html, 'April event' ), 'Only events overlapping the selected month should appear.' );
cm_test_assert( str_contains( $html, 'data-cm-scroll-today' ) === ( '2093-03' === $current_month ), 'Scrolling to today must depend on the displayed month.' );
$list = cm_test_calendar_dom( $html );
cm_test_assert( 31 === $list->query( '//ol[contains(@class, "cm-calendar__days")]/li/time[@datetime]' )->length && '2093-03-01' === $list->evaluate( 'string(//ol[contains(@class, "cm-calendar__days")]/li[1]/time/@datetime)' ) && '2093-03-31' === $list->evaluate( 'string(//ol[contains(@class, "cm-calendar__days")]/li[last()]/time/@datetime)' ), 'Every date must appear once in chronological order.' );
cm_test_assert( '1' === $list->evaluate( 'string(//li[@data-date="2093-03-01"]/time/span[1])' ) && 'Sunday' === $list->evaluate( 'string(//li[@data-date="2093-03-01"]/time/span[2])' ) && 'Monday' === $list->evaluate( 'string(//li[@data-date="2093-03-02"]/time/span[2])' ), 'Each date must show its number before the correct weekday.' );
cm_test_assert( 1 === $list->query( '//li[@data-date="2093-03-07" and contains(@class, "cm-calendar__day--weekend") and contains(@class, "cm-calendar__day--empty")]' )->length && 1 === $list->query( '//li[@data-date="2093-03-29" and contains(@class, "cm-calendar__day--weekend")]/ul' )->length && 0 === $list->query( '//li[@data-date="2093-03-02" and contains(@class, "cm-calendar__day--weekend")]' )->length, 'Saturday and Sunday must be marked as weekends, with or without events, but weekdays must not.' );
cm_test_assert( 1 === $list->query( '//li[@data-date="2093-03-04" and contains(@class, "cm-calendar__day--empty")]/span[contains(., "Ingen begivenheder")]' )->length, 'Days without events must remain visible and be marked for compact styling.' );
cm_test_assert( 0 === $list->query( '//li[@data-date="2093-03-29" and contains(@class, "cm-calendar__day--empty")]' )->length, 'Days with events must retain the regular row layout.' );
cm_test_assert( 1 === $list->query( '//li[@data-date="2093-03-29"]//li[contains(., "March event")]' )->length, 'Event must appear on its local calendar date.' );
cm_test_assert( 0 === $list->query( '//li[@data-date="2093-03-29"]/div[contains(@class, "cm-calendar__day-scroll")]' )->length, 'A day with two events must not have a scroll control.' );
cm_test_assert( 2 === $list->query( '//li[@data-date="2093-03-29"]/ul/li[contains(@class, "cm-calendar__event")]' )->length, 'Multiple events on the same day must each be displayed.' );
cm_test_assert( 1 === $list->query( '//li[@data-date="2093-03-29"]//li[contains(@class, "cm-calendar__event")]/details[not(@open)]/summary[contains(., "March event")]' )->length && 1 === $list->query( '//li[@data-date="2093-03-29"]//li[contains(., "March event")]/details/div/dl/div[dt="Ejer"]' )->length, 'Events must start collapsed with a read-only owner field inside the details.' );
cm_test_assert( 1 === $list->query( '//li[@data-date="2093-03-29"]//li[details/summary/strong="March event"]/details/div/div[contains(@class, "cm-calendar__event-popup-header") and @hidden]/button[@type="button" and text()="Luk"]' )->length, 'The popup close control must be hidden in the inline fallback.' );
cm_test_assert( 1 === $list->query( '//li[@data-date="2093-03-01"]//li[contains(., "Trip")]' )->length && 1 === $list->query( '//li[@data-date="2093-03-02"]//li[contains(., "Trip")]' )->length && 0 === $list->query( '//li[@data-date="2093-03-03"]//li[contains(., "Trip")]' )->length, 'All-day events must appear on every overlapping date but not their exclusive end date.' );
cm_test_assert( '' !== $list->evaluate( 'string(//li[@data-date="2093-03-01"]//li[contains(., "Trip")]/@data-cm-continuation)' ) && $list->evaluate( 'string(//li[@data-date="2093-03-01"]//li[contains(., "Trip")]/@data-cm-continuation)' ) === $list->evaluate( 'string(//li[@data-date="2093-03-02"]//li[contains(., "Trip")]/@data-cm-continuation)' ), 'The same multi-day occurrence must share a connector key across dates.' );
cm_test_assert( '' !== $list->evaluate( 'string(//li[@data-date="2093-03-28"]//li[contains(., "Night event")]/@data-cm-continuation)' ) && $list->evaluate( 'string(//li[@data-date="2093-03-28"]//li[contains(., "Night event")]/@data-cm-continuation)' ) === $list->evaluate( 'string(//li[@data-date="2093-03-29"]//li[contains(., "Night event")]/@data-cm-continuation)' ) && 0 === $list->query( '//li[contains(., "Repeating event") and @data-cm-continuation] | //li[contains(., "Single day") and @data-cm-continuation] | //li[contains(., "March event") and @data-cm-continuation]' )->length, 'Only occurrences crossing local date boundaries may have connectors.' );
cm_test_assert( 1 === $list->query( '//li[@data-date="2093-03-28"]//li[contains(., "Night event") and contains(., "23:00")]' )->length && 1 === $list->query( '//li[@data-date="2093-03-29"]//li[contains(., "Night event") and contains(., "Fortsætter")]' )->length, 'Duration events must continue across local midnight and daylight saving.' );
cm_test_assert( 1 === $list->query( '//li[@data-date="2093-03-15"]//li[contains(., "Single day") and contains(., "Hele dagen")]' )->length && 0 === $list->query( '//li[@data-date="2093-03-16"]//li[contains(., "Single day")]' )->length, 'All-day events without an end must last one day.' );
$trip_fields = '//li[@data-date="2093-03-01"]/ul/li[details/summary/strong="Trip"]/details/div/dl/div';
cm_test_assert( '2093-02-28' === $list->evaluate( 'string(' . $trip_fields . '[dt="Startdato"]/dd)' ) && '2093-03-02' === $list->evaluate( 'string(' . $trip_fields . '[dt="Slutdato"]/dd)' ) && 0 === $list->query( $trip_fields . '[dt="Starttidspunkt" or dt="Sluttidspunkt"]' )->length && 'Ikke angivet' === $list->evaluate( 'string(' . $trip_fields . '[dt="Sted (valgfrit)"]/dd)' ), 'All-day details must show the inclusive date range and an empty location, without times.' );
$night_fields = '//li[@data-date="2093-03-29"]/ul/li[details/summary/strong="Night event"]/details/div/dl/div';
cm_test_assert( '2093-03-28' === $list->evaluate( 'string(' . $night_fields . '[dt="Startdato"]/dd)' ) && '23:00' === $list->evaluate( 'string(' . $night_fields . '[dt="Starttidspunkt"]/dd)' ) && '2093-03-29' === $list->evaluate( 'string(' . $night_fields . '[dt="Slutdato"]/dd)' ) && '03:00' === $list->evaluate( 'string(' . $night_fields . '[dt="Sluttidspunkt"]/dd)' ) && 'Night event' === $list->evaluate( 'string(' . $night_fields . '[dt="Titel"]/dd)' ), 'Timed details must show the full event dates and local times across daylight saving.' );
$list_method = new ReflectionMethod( CM_Calendar::class, 'month_list' );
$cm_test_options['time_format'] = 'g:i a';
foreach ( array( array( '2026-12', '20261215T080000Z' ), array( '2026-07', '20260715T070000Z' ) ) as $time_case ) {
	$timed_ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VEVENT\r\nUID:utc-event\r\nDTSTART:" . $time_case[1] . "\r\nDURATION:PT4H15M\r\nSUMMARY:UTC event\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
	$local_month = new DateTimeImmutable( $time_case[0] . '-01', wp_timezone() );
	$timed_events = $events_method->invoke( null, array( $timed_ics ), $local_month, $local_month->modify( '+1 month' ) );
	$timed_list = cm_test_calendar_dom( $list_method->invoke( null, $local_month, $timed_events ) );
	$timed_event = '//li[@data-date="' . $time_case[0] . '-15"]/ul/li[details/summary/strong="UTC event"]/details';
	cm_test_assert( '09:00' === $timed_list->evaluate( 'string(' . $timed_event . '/summary/span[contains(@class, "cm-calendar__event-time")])' ) && '09:00' === $timed_list->evaluate( 'string(' . $timed_event . '/div/dl/div[dt="Starttidspunkt"]/dd)' ) && '13:15' === $timed_list->evaluate( 'string(' . $timed_event . '/div/dl/div[dt="Sluttidspunkt"]/dd)' ), 'UTC events must use the site timezone and 24-hour time in summaries and details, regardless of the WordPress time format.' );
}
$cm_test_options['time_format'] = 'H:i';
$scroll_events = array();
foreach ( array( array( 22, 26 ), array( 23, 24 ), array( 24, 25 ), array( 24, 25 ), array( 25, 26 ), array( 25, 26 ), array( 25, 26 ) ) as $dates ) {
	$scroll_events[] = array(
		'start' => new DateTimeImmutable( '2093-03-' . $dates[0], wp_timezone() ),
		'end' => new DateTimeImmutable( '2093-03-' . $dates[1], wp_timezone() ),
		'all_day' => true,
		'title' => 'Event',
		'place' => '',
	);
}
$scroll_list = cm_test_calendar_dom( $list_method->invoke( null, new DateTimeImmutable( '2093-03-01', wp_timezone() ), $scroll_events ) );
cm_test_assert( 0 === $scroll_list->query( '//li[@data-date="2093-03-22" or @data-date="2093-03-23" or @data-date="2093-03-26"]/div[contains(@class, "cm-calendar__day-scroll")]' )->length && 2 === $scroll_list->query( '//li[@data-date="2093-03-24" or @data-date="2093-03-25"]/div[contains(@class, "cm-calendar__day-scroll") and @hidden]/input[@type="range" and @aria-label]' )->length, 'Only dates with three or more events may have a labelled scroll control.' );
$truncated_list = $list_method->invoke( null, new DateTimeImmutable( '2093-03-01', wp_timezone() ), array(), true );
cm_test_assert( str_contains( $truncated_list, 'Ingen viste begivenheder' ), 'Days in a truncated list must not falsely claim to have no events.' );
cm_test_assert( str_contains( $html, 'value="2093-03"' ) && str_contains( $html, 'name="pc_app" value="controller-calendar"' ) && str_contains( $html, 'name="other[test]" value="&lt;value&gt;"' ), 'Month form must preserve and escape page query parameters.' );
cm_test_assert( 1 === $list->query( '//form[contains(@class, "cm-mail__month")]/label/input[@data-cm-auto-submit]' )->length && 1 === $list->query( '//form[contains(@class, "cm-mail__month")]/noscript/button[@value="show"]' )->length, 'Month selection must auto-submit with a no-JavaScript fallback.' );
$month_form_id = $list->evaluate( 'string(//form[contains(@class, "cm-mail__month")]/@id)' );
cm_test_assert( '' !== $month_form_id && 1 === $list->query( '//form[@id="' . $month_form_id . '"]/button[@name="cm_month_nav" and @value="previous"]' )->length && 1 === $list->query( '//div[contains(@class, "cm-calendar__list")]/following-sibling::div[contains(@class, "cm-mail__month--bottom")]/button[@type="submit" and @name="cm_month_nav" and @value="next" and @form="' . $month_form_id . '"]' )->length && 0 === $list->query( '//form[@id="' . $month_form_id . '"]/button[@value="next"]' )->length, 'Previous and next navigation must appear above and below the calendar and submit the same form.' );
$second_calendar = cm_test_calendar_dom( $calendar->render_calendar() );
cm_test_assert( $month_form_id !== $second_calendar->evaluate( 'string(//form[contains(@class, "cm-mail__month")]/@id)' ), 'Multiple calendars must use distinct month form IDs.' );
$body = $cm_test_requests[0][1]['body'];
cm_test_assert( str_contains( $body, 'start="20930228T230000Z"' ) && str_contains( $body, 'end="20930331T220000Z"' ), 'The complete local month must be requested across daylight saving.' );
cm_test_assert( 1 === $list->query( '//li[@data-date="2093-03-29"]//li[contains(., "March event") and contains(@style, "#c6def9")]' )->length, 'Unassigned events must be light blue.' );
$key = hash( 'sha256', $account_id . "\0march" );
$instance = ( new DateTimeImmutable( '2093-03-29 10:00', wp_timezone() ) )->format( 'U' );
$signature = hash_hmac( 'sha256', $account_id . "\0" . $key . "\0" . $instance . "\0" . '2093-03-29', wp_salt( 'auth' ) );
$cm_test_selections[1]['can_create'] = true;
$cm_test_selections[2]['can_create'] = true;
$_POST = array(
	'_wpnonce' => 'cm_assign_event_owner_1',
	'cm_event_key' => $key,
	'cm_event_signature' => $signature,
	'cm_event_owner' => 'user-1',
	'cm_return' => '/calendar/?pc_app=controller-calendar&cm_month=2093-03',
	'cm_date' => '2093-03-29',
	'cm_instance' => $instance,
);
cm_test_result( array( $calendar, 'assign_event_owner' ), 'redirect' );
cm_test_assert( 'user-1' === $cm_test_options[ 'cm_calendar_owner_' . $key ] && str_ends_with( $cm_test_last_redirect, '#cm-event-' . $key . '-2093-03-29-' . $instance ), 'An authorized local user must be able to save an owner and return to the specific event.' );
$owned = cm_test_calendar_dom( $calendar->render_calendar() );
cm_test_assert( 1 === $owned->query( '//li[@data-date="2093-03-29"]//li[contains(., "March event") and contains(., "User One") and contains(@style, "#b12233")]' )->length, 'Saved owner name and colour must appear on the event.' );
$first_post = $_POST;
$_POST['cm_event_key'] = hash( 'sha256', $account_id . "\0duration" );
$_POST['cm_instance'] = ( new DateTimeImmutable( '2093-03-28 23:00', wp_timezone() ) )->format( 'U' );
$_POST['cm_event_signature'] = hash_hmac( 'sha256', $account_id . "\0" . $_POST['cm_event_key'] . "\0" . $_POST['cm_instance'] . "\0" . $_POST['cm_date'], wp_salt( 'auth' ) );
$_POST['cm_event_owner'] = 'user-2';
cm_test_result( array( $calendar, 'assign_event_owner' ), 'redirect' );
$owned = cm_test_calendar_dom( $calendar->render_calendar() );
cm_test_assert( 1 === $owned->query( '//li[@data-date="2093-03-29"]//li[contains(., "March event") and contains(., "User One") and contains(@style, "#b12233")]' )->length && 1 === $owned->query( '//li[@data-date="2093-03-29"]//li[contains(., "Night event") and contains(., "User Two") and contains(@style, "#128855")]' )->length, 'Events on the same day must retain separate owners and colours.' );
unset( $cm_test_users[2] );
$former_owner = cm_test_calendar_dom( $calendar->render_calendar() );
cm_test_assert( 1 === $former_owner->query( '//li[@data-date="2093-03-29"]//li[contains(., "Night event") and contains(., "Ejer ikke længere tilgængelig")]' )->length, 'Removed local users must not be silently shown as unassigned.' );
$cm_test_users[2] = 'User Two';
$_POST['cm_event_key'] = hash( 'sha256', $account_id . "\0series" );
$_POST['cm_instance'] = ( new DateTimeImmutable( '2093-03-10 09:00', wp_timezone() ) )->format( 'U' );
$_POST['cm_date'] = '2093-03-10';
$_POST['cm_event_signature'] = hash_hmac( 'sha256', $account_id . "\0" . $_POST['cm_event_key'] . "\0" . $_POST['cm_instance'] . "\0" . $_POST['cm_date'], wp_salt( 'auth' ) );
cm_test_result( array( $calendar, 'assign_event_owner' ), 'redirect' );
$owned = cm_test_calendar_dom( $calendar->render_calendar() );
cm_test_assert( 2 === $owned->query( '//li[@data-date="2093-03-10" or @data-date="2093-03-11"]//li[contains(., "Repeating event") and contains(., "User Two") and contains(@style, "#128855")]' )->length, 'Changing one occurrence must update the entire series.' );
$_POST = $first_post;
$_POST['cm_event_owner'] = 'everyone';
$_POST['cm_event_signature'] = str_repeat( '0', 64 );
cm_test_result( array( $calendar, 'assign_event_owner' ), 'Ugyldigt valg af begivenhed eller ejer.' );
cm_test_assert( 'user-1' === $cm_test_options[ 'cm_calendar_owner_' . $key ], 'Tampered event tokens must not change the owner.' );
$_POST['cm_event_signature'] = $signature;
$_POST['cm_event_owner'] = 'user-999';
cm_test_result( array( $calendar, 'assign_event_owner' ), 'Ugyldigt valg af begivenhed eller ejer.' );
$_POST['cm_event_owner'] = 'everyone';
$_POST['_wpnonce'] = 'wrong';
cm_test_result( array( $calendar, 'assign_event_owner' ), 'bad nonce' );
$_POST['_wpnonce'] = 'cm_assign_event_owner_1';
$cm_test_ssl = false;
cm_test_result( array( $calendar, 'assign_event_owner' ), 'Du har ikke adgang til denne kalender.' );
$cm_test_ssl = true;
$cm_test_access = false;
cm_test_result( array( $calendar, 'assign_event_owner' ), 'Du har ikke adgang til denne kalender.' );
$cm_test_access = true;
$cm_test_selections[1] = null;
cm_test_result( array( $calendar, 'assign_event_owner' ), 'Du har ikke adgang til denne kalender.' );
$cm_test_selections[1] = array( 'account_id' => $account_id, 'can_create' => true );
$original_account = $cm_test_options['cm_one_calendar'];
$cm_test_options['cm_one_calendar']['id'] = str_repeat( 'f', 64 );
$cm_test_selections[1] = array( 'account_id' => $account_id_method->invoke( null, $cm_test_options['cm_one_calendar'] ), 'can_create' => true );
cm_test_result( array( $calendar, 'assign_event_owner' ), 'Ugyldigt valg af begivenhed eller ejer.' );
$cm_test_options['cm_one_calendar'] = $original_account;
$cm_test_selections[1] = array( 'account_id' => $account_id, 'can_create' => true );
$cm_test_user = 2;
$_POST['_wpnonce'] = 'cm_assign_event_owner_2';
cm_test_result( array( $calendar, 'assign_event_owner' ), 'redirect' );
$owned = cm_test_calendar_dom( $calendar->render_calendar() );
cm_test_assert( 1 === $owned->query( '//li[@data-date="2093-03-29"]//li[contains(., "March event") and contains(., "Alle") and contains(@style, "#123456")]' )->length, 'Another calendar user must be able to assign Alle with its configured colour.' );
$_POST['cm_event_owner'] = '';
$_POST['cm_return'] = 'https://evil.example/';
unset( $_POST['cm_instance'] );
cm_test_result( array( $calendar, 'assign_event_owner' ), 'Ugyldigt valg af begivenhed eller ejer.' );
$_POST['cm_instance'] = $instance;
cm_test_result( array( $calendar, 'assign_event_owner' ), 'redirect' );
cm_test_assert( ! isset( $cm_test_options[ 'cm_calendar_owner_' . $key ] ) && str_starts_with( $cm_test_last_redirect, 'https://example.test/' ), 'Removing the owner must clear it and reject an external redirect.' );
$cm_test_user = 1;
$_GET['cm_month_nav'] = 'next';
$html = $calendar->render_calendar();
cm_test_assert( str_contains( $html, 'April event' ) && ! str_contains( $html, 'March event' ) && str_contains( $html, 'value="2093-04"' ), 'Next navigation must display the next month.' );
$_GET['cm_month'] = '2093-01';
$_GET['cm_month_nav'] = 'previous';
$html = $calendar->render_calendar();
cm_test_assert( str_contains( $html, 'value="2092-12"' ) && str_contains( $html, 'Ingen begivenheder i denne måned.' ) && 31 === cm_test_calendar_dom( $html )->query( '//ol[contains(@class, "cm-calendar__days")]/li/time[@datetime]' )->length, 'Previous navigation must cross the year boundary and show every day of an empty month.' );
$_GET = array( 'cm_month' => '2024-02' );
$leap_list = cm_test_calendar_dom( $calendar->render_calendar() );
cm_test_assert( 29 === $leap_list->query( '//ol[contains(@class, "cm-calendar__days")]/li/time[@datetime]' )->length && 1 === $leap_list->query( '//li[@data-date="2024-02-29"]/time[@datetime="2024-02-29"]' )->length, 'Leap day must appear in the list.' );
$month_test_xml = $cm_test_xml;
$cm_test_xml = '<?xml version="1.0"?><d:multistatus xmlns:d="DAV:"/>';
foreach ( array( '0001-01' => 'previous', '9998-12' => 'next' ) as $boundary_month => $disabled_navigation ) {
	$_GET = array( 'cm_month' => $boundary_month );
	$boundary_list = cm_test_calendar_dom( $calendar->render_calendar() );
	cm_test_assert( 1 === $boundary_list->query( '//button[@name="cm_month_nav" and @value="' . $disabled_navigation . '" and @disabled]' )->length, 'Month navigation must remain disabled at the supported date boundaries.' );
}
$cm_test_xml = $month_test_xml;
$cm_test_requests = array();
foreach ( array( '2093-13', '2093-00', '0000-01', '9999-12', '2093-03<script>', array( '2093-03' ) ) as $bad_month ) {
	$_GET = array( 'cm_month' => $bad_month );
	cm_test_assert( str_contains( $calendar->render_calendar(), 'Vælg en gyldig måned' ) && empty( $cm_test_requests ), 'Invalid month must be rejected before requesting the calendar.' );
}
$_GET = array( 'cm_month' => '2093-03', 'cm_month_nav' => array( 'next' ) );
cm_test_assert( str_contains( $calendar->render_calendar(), 'Ugyldig kalendernavigation' ) && empty( $cm_test_requests ), 'Invalid navigation must be rejected before requesting the calendar.' );
$_GET = array( 'cm_month' => $future->setTimezone( wp_timezone() )->format( 'Y-m' ) );
$cm_test_xml = $saved_xml;

$cm_test_requests = array();
$cm_test_user = 2;
cm_test_assert( str_contains( $calendar->render_calendar(), '&lt;script&gt;Event&lt;/script&gt;' ), 'Both authorized users should see the shared calendar.' );
$cm_test_requests = array();
$cm_test_access = false;
cm_test_assert( str_contains( $calendar->render_calendar(), 'ikke adgang til Kalender' ) && empty( $cm_test_requests ), 'Unauthorized user must not connect.' );
$cm_test_access = true;
$cm_test_ssl = false;
cm_test_assert( str_contains( $calendar->render_calendar(), 'HTTPS er påkrævet' ) && empty( $cm_test_requests ), 'HTTP calendar access must fail.' );
$cm_test_ssl = true;

$cm_test_xml = '<!DOCTYPE x [<!ENTITY x SYSTEM "file:///test">]><d:multistatus xmlns:d="DAV:"/>';
cm_test_assert( str_contains( $calendar->render_calendar(), 'Kalenderen kunne ikke åbnes' ), 'XML external entity payload must be rejected.' );
cm_test_save( $calendar, 'user@example.com', $url, 'new password' );
cm_test_assert( $account_id === $account_id_method->invoke( null, $cm_test_options['cm_one_calendar'] ), 'Changing the password must preserve selections for the same account.' );
$changed_account = $cm_test_options['cm_one_calendar'];
$changed_account['url'] = 'https://caldav.one.com/calendar/another';
cm_test_assert( $account_id !== $account_id_method->invoke( null, $changed_account ), 'A changed calendar URL must not keep the same identity.' );
$cm_test_options['cm_one_calendar']['url'] = 'https://evil.example/calendar';
$cm_test_requests = array();
cm_test_assert( str_contains( $calendar->render_calendar(), 'vælge din kalenderkonto' ) && empty( $cm_test_requests ), 'Tampered URL must never receive credentials.' );
cm_test_save( $calendar, '', '', '', 'delete' );
cm_test_assert( ! isset( $cm_test_options['cm_one_calendar'] ), 'Calendar credentials must be deletable.' );
cm_test_assert( is_wp_error( $calendar->validate_access_entry( $entry, 1 ) ), 'A missing account must not be selectable.' );
cm_test_save( $calendar, 'user@example.com', $url, 'example password' );
cm_test_assert( $account_id !== $account_id_method->invoke( null, $cm_test_options['cm_one_calendar'] ), 'Recreating an account must require new selections.' );
$cm_test_requests = array();
cm_test_assert( str_contains( $calendar->render_calendar(), 'vælge din kalenderkonto' ) && empty( $cm_test_requests ), 'An old selection must not access a recreated account.' );
cm_test_save( $calendar, 'another@example.com', $url, 'example password' );
cm_test_assert( $account_id !== $account_id_method->invoke( null, $cm_test_options['cm_one_calendar'] ), 'A replacement account must require new selections.' );

$account_id = $account_id_method->invoke( null, $cm_test_options['cm_one_calendar'] );
$cm_test_user = 1;
$cm_test_access = true;
$cm_test_ssl = true;
$cm_test_selections[1] = array( 'account_id' => $account_id, 'can_create' => true );
$_COOKIE['pc_local_auth'] = 'test-local-session';
$cm_test_xml = $saved_xml;
$_GET = array( 'cm_month' => '2026-03' );
$cm_test_selections[1]['can_create'] = false;
$readonly_html = $calendar->render_calendar();
cm_test_assert( ! str_contains( $readonly_html, 'name="cm_title"' ) && ! str_contains( $readonly_html, 'data-cm-create-date' ), 'Read-only users must not see creation controls.' );
$cm_test_selections[1]['can_create'] = true;
$creation_form = cm_test_calendar_dom( $calendar->render_calendar() );
cm_test_assert( 1 === $creation_form->query( '//form[input[@name="action" and @value="cm_create_event"]]/input[@name="cm_create_token"]' )->length && 1 === $creation_form->query( '//form//select[@name="cm_event_owner"]/option[@value="user-2"]' )->length, 'Creators must receive a session-bound form with owner choices.' );
cm_test_assert( 1 === $creation_form->query( '//details[@id="cm-calendar-create" and @hidden and not(@open)]' )->length, 'The separate control for adding an event must be hidden until a date is selected.' );
cm_test_assert( 1 === $creation_form->query( '//form//input[@name="cm_all_day" and @checked]' )->length, 'New events must default to all-day.' );
cm_test_assert( 1 === $creation_form->query( '//details[@id="cm-calendar-create"]/button[@type="button" and @hidden and contains(@class, "cm-calendar__create-close")]' )->length, 'The creation popup must have a close button hidden in the no-JavaScript fallback.' );
cm_test_assert( 2 === $creation_form->query( '//input[@name="cm_all_day"]/following-sibling::label[contains(@class, "cm-calendar__create-time")]/input[@type="time"]' )->length, 'Time fields must follow the all-day control so they can be hidden without JavaScript.' );
cm_test_assert( 31 === $creation_form->query( '//li/time/a[@data-cm-create-date]' )->length && str_contains( $creation_form->evaluate( 'string(//a[@data-cm-create-date="2026-03-15"]/@href)' ), 'cm_create_date=2026-03-15#cm-calendar-create' ), 'Each date must link to the creation form, including without JavaScript.' );
cm_test_assert( 1 === $creation_form->query( '//li[@data-date="2026-03-15"]/time/a/span[contains(@class, "cm-calendar__number")]' )->length && 1 === $creation_form->query( '//li[@data-date="2026-03-15"]/time/span[contains(@class, "cm-calendar__weekday")]' )->length, 'Only the date control, not the whole date row, must open the creation form.' );
$_GET['cm_create_date'] = '2026-03-15';
$chosen_date_form = cm_test_calendar_dom( $calendar->render_calendar() );
cm_test_assert( 1 === $chosen_date_form->query( '//details[@id="cm-calendar-create" and @open]//input[@name="cm_start_date" and @value="2026-03-15"]' )->length && 1 === $chosen_date_form->query( '//details[@id="cm-calendar-create"]//input[@name="cm_end_date" and @value="2026-03-15"]' )->length && 0 === $chosen_date_form->query( '//form[contains(@class, "cm-mail__month")]//input[@name="cm_create_date"]' )->length, 'Selecting a date must open the form with both dates set and must not affect month navigation.' );
cm_test_assert( 1 === $chosen_date_form->query( '//details[@id="cm-calendar-create" and @open and not(@hidden)]' )->length, 'A date-selected form must remain visible without JavaScript.' );
cm_test_assert( 1 === $chosen_date_form->query( '//li[@data-date="2026-03-15"]/details[@id="cm-calendar-create" and @open]' )->length, 'Without JavaScript the selected day must contain the open creation form.' );
$_GET['cm_create_date'] = '2026-04-01';
cm_test_assert( str_contains( $calendar->render_calendar(), 'Vælg en gyldig dato i den viste måned.' ), 'Dates outside the displayed month must be rejected.' );
$_GET = array( 'cm_month' => '2026-03' );
$token_method = new ReflectionMethod( CM_Calendar::class, 'creation_token' );
$request_id = str_repeat( 'a', 32 );
$local_today = new DateTimeImmutable( 'today', wp_timezone() );
$creation_start = $local_today->modify( '+3 days' )->setTime( 12, 0 );
$creation_end = $creation_start->modify( '+1 hour' );
$_POST = array(
	'_wpnonce' => 'cm_create_event_1',
	'cm_request_id' => $request_id,
	'cm_create_token' => $token_method->invoke( null, $account_id, $request_id ),
	'cm_title' => 'Meeting, planning; review',
	'cm_location' => 'Room 1',
	'cm_start_date' => $creation_start->format( 'Y-m-d' ),
	'cm_end_date' => $creation_end->format( 'Y-m-d' ),
	'cm_start_time' => $creation_start->format( 'H:i' ),
	'cm_end_time' => $creation_end->format( 'H:i' ),
	'cm_event_owner' => 'user-2',
	'cm_return' => '/calendar/',
);
$create_post = $_POST;
$cm_test_requests = array();
$cm_test_selections[1]['can_create'] = false;
cm_test_result( array( $calendar, 'create_event' ), 'Du har ikke tilladelse til at oprette kalenderbegivenheder.' );
cm_test_assert( empty( $cm_test_requests ), 'Read-only users must not write to one.com.' );
$cm_test_selections[1]['can_create'] = true;
$cm_test_ssl = false;
cm_test_result( array( $calendar, 'create_event' ), 'Du har ikke tilladelse til at oprette kalenderbegivenheder.' );
$cm_test_ssl = true;
$cm_test_access = false;
cm_test_result( array( $calendar, 'create_event' ), 'Du har ikke tilladelse til at oprette kalenderbegivenheder.' );
$cm_test_access = true;
$cm_test_selections[1]['account_id'] = 'another-account';
cm_test_result( array( $calendar, 'create_event' ), 'Du har ikke tilladelse til at oprette kalenderbegivenheder.' );
$cm_test_selections[1]['account_id'] = $account_id;
cm_test_assert( empty( $cm_test_requests ), 'Insecure, revoked or mismatched access must never send a write.' );
$_POST['cm_create_token'] = 'invalid';
cm_test_result( array( $calendar, 'create_event' ), 'Begivenhedsformularen er udløbet. Genindlæs kalenderen, og prøv igen.' );
cm_test_assert( empty( $cm_test_requests ), 'Invalid session-bound tokens must not write to one.com.' );
$_POST = $create_post;
$_POST['_wpnonce'] = 'invalid';
cm_test_result( array( $calendar, 'create_event' ), 'bad nonce' );
$_POST = $create_post;
$_POST['cm_event_owner'] = 'user-999';
cm_test_result( array( $calendar, 'create_event' ), 'Angiv en gyldig titel, et gyldigt sted og en gyldig ejer.' );
$_POST = $create_post;
$_POST['cm_event_owner'] = array( 'user-2' );
cm_test_result( array( $calendar, 'create_event' ), 'Ugyldige oplysninger om begivenheden.' );
$_POST = $create_post;
$_COOKIE['pc_local_auth'] = 'another-session';
cm_test_result( array( $calendar, 'create_event' ), 'Begivenhedsformularen er udløbet. Genindlæs kalenderen, og prøv igen.' );
$_COOKIE['pc_local_auth'] = 'test-local-session';
$_POST = $create_post;
$_POST['cm_start_date'] = '2026-03-29';
$_POST['cm_end_date'] = '2026-03-29';
$_POST['cm_start_time'] = '02:30';
cm_test_result( array( $calendar, 'create_event' ), 'Angiv gyldige datoer og tidspunkter, så begivenheden slutter i fremtiden. Tvetydige eller ikke-eksisterende tidspunkter ved skift til eller fra sommertid understøttes ikke.' );
cm_test_assert( empty( $cm_test_requests ), 'Nonexistent local times must not be written.' );
$_POST = $create_post;
$_POST['cm_start_date'] = '2026-10-25';
$_POST['cm_end_date'] = '2026-10-25';
$_POST['cm_start_time'] = '02:30';
$_POST['cm_end_time'] = '03:30';
cm_test_result( array( $calendar, 'create_event' ), 'Angiv gyldige datoer og tidspunkter, så begivenheden slutter i fremtiden. Tvetydige eller ikke-eksisterende tidspunkter ved skift til eller fra sommertid understøttes ikke.' );
$_POST = $create_post;
$_POST['cm_start_date'] = $local_today->modify( '-3 days' )->format( 'Y-m-d' );
$_POST['cm_end_date'] = $local_today->modify( '-2 days' )->format( 'Y-m-d' );
cm_test_result( array( $calendar, 'create_event' ), 'Begivenheden er allerede afsluttet. Vælg en senere slutdato eller et senere sluttidspunkt.' );
$recent_start = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '-10 minutes' );
$recent_end = $recent_start->modify( '+5 minutes' );
$_POST['cm_start_date'] = $recent_start->format( 'Y-m-d' );
$_POST['cm_end_date'] = $recent_end->format( 'Y-m-d' );
$_POST['cm_start_time'] = $recent_start->format( 'H:i:s' );
$_POST['cm_end_time'] = $recent_end->format( 'H:i:s' );
cm_test_result( array( $calendar, 'create_event' ), 'Begivenheden er allerede afsluttet. Vælg en senere slutdato eller et senere sluttidspunkt.' );
$_POST['cm_all_day'] = '1';
$_POST['cm_start_date'] = $local_today->modify( '-3 days' )->format( 'Y-m-d' );
$_POST['cm_end_date'] = $local_today->modify( '-1 day' )->format( 'Y-m-d' );
cm_test_result( array( $calendar, 'create_event' ), 'Begivenheden er allerede afsluttet. Vælg en senere slutdato eller et senere sluttidspunkt.' );
cm_test_assert( empty( $cm_test_requests ), 'Ended timed and all-day events must be rejected before writing to one.com.' );
$_POST = $create_post;
$_POST['cm_end_time'] = '11:00';
cm_test_result( array( $calendar, 'create_event' ), 'Angiv gyldige datoer og tidspunkter, så begivenheden slutter i fremtiden. Tvetydige eller ikke-eksisterende tidspunkter ved skift til eller fra sommertid understøttes ikke.' );
cm_test_assert( empty( $cm_test_requests ), 'An end time before the start must remain invalid.' );
$cm_test_status = 201;
$_POST = $create_post;
$_POST['cm_start_date'] = $local_today->modify( '-2 days' )->format( 'Y-m-d' );
$_POST['cm_end_date'] = $local_today->modify( '+2 days' )->format( 'Y-m-d' );
cm_test_result( array( $calendar, 'create_event' ), 'redirect' );
cm_test_assert( 1 === count( $cm_test_requests ) && 'PUT' === $cm_test_requests[0][1]['method'], 'An ongoing timed event must still be creatable.' );
$_POST['cm_all_day'] = '1';
$_POST['cm_end_date'] = $local_today->format( 'Y-m-d' );
$cm_test_requests = array();
cm_test_result( array( $calendar, 'create_event' ), 'redirect' );
cm_test_assert( 1 === count( $cm_test_requests ) && 'PUT' === $cm_test_requests[0][1]['method'], 'An all-day event ending today must still be creatable.' );
$_POST = $create_post;
$cm_test_requests = array();
cm_test_result( array( $calendar, 'create_event' ), 'redirect' );
$write = $cm_test_requests[0];
$created = \Sabre\VObject\Reader::read( $write[1]['body'] );
cm_test_assert( $url . '/' . $request_id . '.ics' === $write[0] && 'PUT' === $write[1]['method'] && '*' === $write[1]['headers']['If-None-Match'] && 0 === $write[1]['redirection'], 'Creation must target a new one.com resource without redirects or overwrites.' );
cm_test_assert( $request_id . '@one-calendar' === (string) $created->VEVENT->UID && 'Meeting, planning; review' === (string) $created->VEVENT->SUMMARY && 'Room 1' === (string) $created->VEVENT->LOCATION, 'Created event must preserve escaped text and its generated UID.' );
cm_test_assert( $creation_start->getTimestamp() === $created->VEVENT->DTSTART->getDateTime()->getTimestamp(), 'Timed events must use the site timezone.' );
cm_test_assert( 'user-2' === $cm_test_options[ 'cm_calendar_owner_' . hash( 'sha256', $account_id . "\0" . $request_id . '@one-calendar' ) ], 'The chosen owner must be saved for the created event.' );
cm_test_assert( str_ends_with( $cm_test_last_redirect, '#cm-date-' . $creation_start->format( 'Y-m-d' ) ), 'Creation must return to the event date.' );
$_POST = $create_post;
$_POST['cm_all_day'] = '1';
$_POST['cm_end_date'] = $creation_start->modify( '+1 day' )->format( 'Y-m-d' );
$_POST['cm_event_owner'] = '';
unset( $_POST['cm_start_time'], $_POST['cm_end_time'] );
$cm_test_requests = array();
cm_test_result( array( $calendar, 'create_event' ), 'redirect' );
$created = \Sabre\VObject\Reader::read( $cm_test_requests[0][1]['body'] );
cm_test_assert( ! $created->VEVENT->DTSTART->hasTime() && $creation_start->modify( '+2 days' )->format( 'Ymd' ) === (string) $created->VEVENT->DTEND, 'All-day end dates must be inclusive in the form and exclusive in iCalendar.' );
$cm_test_status = 412;
cm_test_result( array( $calendar, 'create_event' ), 'Oprettelsen af begivenheden er ikke bekræftet. Kontrollér kalenderen, før du prøver igen, så du undgår dubletter.' );
$cm_test_status = 201;
$cm_test_fail_owner_save = true;
$_POST['cm_event_owner'] = 'user-1';
cm_test_result( array( $calendar, 'create_event' ), 'Begivenheden blev oprettet, men ejeren kunne ikke gemmes. Åbn kalenderen for at tildele ejeren; opret ikke begivenheden igen.' );
unset( $cm_test_fail_owner_save, $cm_test_status );

$future_start = ( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) )->modify( '+2 days' )->setTime( 12, 0, 37 );
$future_end = $future_start->modify( '+1 hour' );
$resource_url = $url . '/event.ics';
$resource_href = wp_parse_url( $resource_url )['path'];
$etag = '"event-v1"';
$live_ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VEVENT\r\nUID:change-test\r\nDTSTART:" . $future_start->format( 'Ymd\THis\Z' ) . "\r\nDTEND:" . $future_end->format( 'Ymd\THis\Z' ) . "\r\nSUMMARY:Original\r\nLOCATION:Room\r\nDESCRIPTION:Keep this description\r\nSEQUENCE:2\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
$report = static function ( string $ics ) use ( $resource_href, $etag ): string {
	return '<d:multistatus xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav"><d:response><d:href>' . htmlspecialchars( $resource_href, ENT_XML1, 'UTF-8' ) . '</d:href><d:propstat><d:prop><d:getetag>' . htmlspecialchars( $etag, ENT_XML1, 'UTF-8' ) . '</d:getetag><c:calendar-data>' . htmlspecialchars( $ics, ENT_XML1, 'UTF-8' ) . '</c:calendar-data></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response></d:multistatus>';
};
$get_etag = $etag;
$write_status = 204;
$cm_test_http_handler = static function ( $request_url, $args ) use ( &$live_ics, &$get_etag, &$write_status, $report ): array {
	if ( 'REPORT' === $args['method'] ) {
		return array( 'status' => 207, 'body' => $report( $live_ics ) );
	}
	if ( 'GET' === $args['method'] ) {
		return array( 'status' => 200, 'body' => $live_ics, 'headers' => array( 'etag' => $get_etag ) );
	}
	return array( 'status' => $write_status, 'body' => '' );
};
$_GET = array( 'cm_month' => $future_start->setTimezone( wp_timezone() )->format( 'Y-m' ) );
$cm_test_selections[1]['can_create'] = true;
$event_dom = cm_test_calendar_dom( $calendar->render_calendar() );
$edit_form = $event_dom->query( '//form[input[@name="cm_operation" and @value="save"]]' )->item( 0 );
cm_test_assert( null !== $edit_form && 1 === $event_dom->query( '//form[input[@name="cm_operation" and @value="delete"]]//input[@name="cm_confirm_delete" and @required]' )->length, 'Future non-recurring events must expose edit and confirmed delete forms.' );
cm_test_assert( 1 === $event_dom->query( './/button[@type="button" and @hidden and contains(@class, "cm-calendar__event-edit-cancel")]', $edit_form )->length, 'The edit form must provide a cancel control for in-place editing.' );
cm_test_assert( 0 === $event_dom->query( '//button[contains(@class, "cm-calendar__unavailable-action")]' )->length, 'Users with permission must see active controls for editable events.' );
cm_test_assert( 1 === $event_dom->query( './/select[@name="cm_event_owner" and not(@data-cm-auto-submit)]/option[@value="user-2"]', $edit_form )->length && 1 === $event_dom->query( '//dl/div[dt="Ejer"]/dd[text()="Ingen ejer"]' )->length, 'The owner must be shown as text and editable only in the event form.' );
$_POST = array();
foreach ( $event_dom->query( './/input[@type="hidden"]', $edit_form ) as $input ) {
	$_POST[ $input->getAttribute( 'name' ) ] = $input->getAttribute( 'value' );
}
$_POST += array(
	'cm_title' => 'Updated',
	'cm_location' => 'New room',
	'cm_start_date' => $future_start->setTimezone( wp_timezone() )->format( 'Y-m-d' ),
	'cm_start_time' => $future_start->setTimezone( wp_timezone() )->format( 'H:i:s' ),
	'cm_end_date' => $future_end->setTimezone( wp_timezone() )->format( 'Y-m-d' ),
	'cm_end_time' => $future_end->setTimezone( wp_timezone() )->format( 'H:i:s' ),
	'cm_event_owner' => 'user-2',
);
$change_post = $_POST;
$cm_test_requests = array();
$cm_test_selections[1]['can_create'] = false;
cm_test_result( array( $calendar, 'change_event' ), 'Du har ikke tilladelse til at ændre kalenderbegivenheder.' );
cm_test_assert( empty( $cm_test_requests ), 'Read-only users must never send a write or fetch a resource for editing.' );
$readonly_event = cm_test_calendar_dom( $calendar->render_calendar() );
cm_test_assert( 0 === $readonly_event->query( '//form[input[@name="action" and (@value="cm_change_event" or @value="cm_assign_event_owner")]] | //select[@name="cm_event_owner"]' )->length && 1 === $readonly_event->query( '//dl/div[dt="Ejer"]/dd[text()="Ingen ejer"]' )->length, 'Read-only users must see the owner without an editable control.' );
cm_test_assert( 1 === $readonly_event->query( '//button[@disabled and normalize-space(.)="Rediger begivenhed"]' )->length && 1 === $readonly_event->query( '//button[@disabled and normalize-space(.)="Slet begivenhed"]' )->length, 'Read-only users must see disabled edit and delete buttons.' );
cm_test_assert( 1 === $readonly_event->query( '//p[contains(@class, "cm-calendar__permission-notice")]' )->length, 'Read-only users must see why the controls are disabled.' );
$cm_test_requests = array();
$cm_test_selections[1]['can_create'] = true;
$_POST['cm_resource'] = 'https://caldav.one.com/other/event.ics';
cm_test_result( array( $calendar, 'change_event' ), 'Begivenhedsformularen er ugyldig eller udløbet. Genindlæs kalenderen.' );
cm_test_assert( empty( $cm_test_requests ), 'A resource outside the selected calendar must be rejected.' );
$_POST = $change_post;
$_POST['_wpnonce'] = 'invalid';
cm_test_result( array( $calendar, 'change_event' ), 'bad nonce' );
$_POST = $change_post;
$_COOKIE['pc_local_auth'] = 'another-session';
cm_test_result( array( $calendar, 'change_event' ), 'Begivenhedsformularen er ugyldig eller udløbet. Genindlæs kalenderen.' );
$_COOKIE['pc_local_auth'] = 'test-local-session';
cm_test_assert( empty( $cm_test_requests ), 'Invalid nonce or session must not access the event resource.' );
$get_etag = '"changed"';
cm_test_result( array( $calendar, 'change_event' ), 'Begivenheden er blevet ændret. Genindlæs kalenderen, før du prøver igen.' );
cm_test_assert( 1 === count( $cm_test_requests ) && 'GET' === $cm_test_requests[0][1]['method'], 'A changed version must not be overwritten.' );
$get_etag = $etag;
$cm_test_requests = array();
$_POST['cm_event_owner'] = 'user-999';
cm_test_result( array( $calendar, 'change_event' ), 'Vælg en gyldig ejer til begivenheden.' );
cm_test_assert( 1 === count( $cm_test_requests ) && 'GET' === $cm_test_requests[0][1]['method'], 'An invalid owner must be rejected before the event is written.' );
$_POST = $change_post;
$cm_test_requests = array();
cm_test_result( array( $calendar, 'change_event' ), 'redirect' );
cm_test_assert( 2 === count( $cm_test_requests ) && 'PUT' === $cm_test_requests[1][1]['method'] && $etag === $cm_test_requests[1][1]['headers']['If-Match'] && 0 === $cm_test_requests[1][1]['redirection'], 'Saving must use the original strong ETag and disallow redirects.' );
cm_test_assert( 'user-2' === $cm_test_options[ 'cm_calendar_owner_' . hash( 'sha256', $account_id . "\0change-test" ) ], 'Saving an event must also save the selected owner.' );
$updated = \Sabre\VObject\Reader::read( $cm_test_requests[1][1]['body'] );
cm_test_assert( 'Updated' === (string) $updated->VEVENT->SUMMARY && 'New room' === (string) $updated->VEVENT->LOCATION && 'Keep this description' === (string) $updated->VEVENT->DESCRIPTION && '3' === (string) $updated->VEVENT->SEQUENCE && $future_start->getTimestamp() === $updated->VEVENT->DTSTART->getDateTime()->getTimestamp(), 'Editing must preserve unrelated properties and time precision and advance its sequence.' );
$owner_after_save = cm_test_calendar_dom( $calendar->render_calendar() );
cm_test_assert( 1 === $owner_after_save->query( '//dl/div[dt="Ejer"]/dd[text()="User Two"]' )->length && 1 === $owner_after_save->query( '//details[contains(@class, "cm-calendar__event-edit")]//option[@value="user-2" and @selected]' )->length, 'Saved owners must appear in both event details and the edit form.' );
$_POST = $change_post;
cm_test_result( array( $calendar, 'change_event' ), 'Begivenhedens ejer er ændret. Genindlæs kalenderen, før du prøver igen.' );
$change_post['cm_original_owner'] = 'user-2';
unset( $cm_test_users[2] );
$former_owner_edit = cm_test_calendar_dom( $calendar->render_calendar() );
cm_test_assert( 1 === $former_owner_edit->query( '//details[contains(@class, "cm-calendar__event-edit")]//option[@value="user-2" and @selected and text()="Ejer ikke længere tilgængelig"]' )->length, 'An unavailable owner must remain selected in the edit form.' );
$_POST = $change_post;
cm_test_result( array( $calendar, 'change_event' ), 'redirect' );
cm_test_assert( 'user-2' === $cm_test_options[ 'cm_calendar_owner_' . hash( 'sha256', $account_id . "\0change-test" ) ], 'Saving other fields must preserve an unavailable owner.' );
$cm_test_users[2] = 'User Two';
$_POST = $change_post;
$_POST['cm_event_owner'] = 'everyone';
$cm_test_fail_owner_save = true;
cm_test_result( array( $calendar, 'change_event' ), 'Begivenheden blev gemt, men ejeren kunne ikke gemmes. Genindlæs kalenderen, og prøv igen.' );
unset( $cm_test_fail_owner_save );
cm_test_assert( 'user-2' === $cm_test_options[ 'cm_calendar_owner_' . hash( 'sha256', $account_id . "\0change-test" ) ], 'A failed owner save must not report success or change the old owner.' );
$_POST = $change_post;
$_POST['cm_all_day'] = '1';
$cm_test_requests = array();
cm_test_result( array( $calendar, 'change_event' ), 'redirect' );
$updated_all_day = \Sabre\VObject\Reader::read( $cm_test_requests[1][1]['body'] );
cm_test_assert( ! $updated_all_day->VEVENT->DTSTART->hasTime() && (string) $updated_all_day->VEVENT->DTEND === ( new DateTimeImmutable( $_POST['cm_end_date'], new DateTimeZone( 'UTC' ) ) )->modify( '+1 day' )->format( 'Ymd' ), 'Edited all-day end dates must remain inclusive in the form.' );
$_POST = $change_post;
$_POST['cm_event_owner'] = '';
cm_test_result( array( $calendar, 'change_event' ), 'redirect' );
cm_test_assert( ! isset( $cm_test_options[ 'cm_calendar_owner_' . hash( 'sha256', $account_id . "\0change-test" ) ] ), 'Selecting Ingen ejer must remove the existing assignment.' );
$_POST = $change_post;
$_POST['cm_original_owner'] = '';
cm_test_result( array( $calendar, 'change_event' ), 'redirect' );
$_POST = $change_post;
$_POST['cm_end_date'] = '2000-01-01';
$_POST['cm_start_date'] = '2000-01-01';
$cm_test_requests = array();
cm_test_result( array( $calendar, 'change_event' ), 'Begivenheden er allerede afsluttet. Vælg en senere slutdato eller et senere sluttidspunkt.' );
cm_test_assert( 1 === count( $cm_test_requests ), 'Saving cannot move an event entirely into the past.' );
$_POST = $change_post;
$_POST['cm_operation'] = 'delete';
$cm_test_requests = array();
cm_test_result( array( $calendar, 'change_event' ), 'Begivenhedsformularen er ugyldig eller udløbet. Genindlæs kalenderen.' );
cm_test_assert( empty( $cm_test_requests ), 'Deletion requires explicit confirmation.' );
$_POST['cm_confirm_delete'] = '1';
cm_test_result( array( $calendar, 'change_event' ), 'redirect' );
cm_test_assert( 'DELETE' === $cm_test_requests[1][1]['method'] && $etag === $cm_test_requests[1][1]['headers']['If-Match'], 'Deletion must be conditional on the original version.' );
$_POST = $change_post;
$write_status = 412;
cm_test_result( array( $calendar, 'change_event' ), 'Begivenheden er blevet ændret. Genindlæs kalenderen, før du prøver igen.' );
$write_status = 204;
$live_ics = str_replace( 'SUMMARY:Original', "RRULE:FREQ=DAILY;COUNT=2\r\nSUMMARY:Original", $live_ics );
cm_test_result( array( $calendar, 'change_event' ), 'Begivenheden kan ikke ændres. Genindlæs kalenderen.' );
$recurring_dom = cm_test_calendar_dom( $calendar->render_calendar() );
cm_test_assert( 0 === $recurring_dom->query( '//form[input[@name="action" and @value="cm_change_event"]]' )->length, 'Recurring events must not expose editing or deletion controls.' );
$cm_test_selections[1]['can_create'] = false;
$readonly_recurring = cm_test_calendar_dom( $calendar->render_calendar() );
cm_test_assert( 1 <= $readonly_recurring->query( '//button[@disabled and normalize-space(.)="Rediger begivenhed"]' )->length && 1 <= $readonly_recurring->query( '//button[@disabled and normalize-space(.)="Slet begivenhed"]' )->length, 'Read-only users must see disabled controls for recurring events.' );
$cm_test_selections[1]['can_create'] = true;
$live_ics = str_replace( "RRULE:FREQ=DAILY;COUNT=2\r\n", '', $live_ics );
$ongoing_start = ( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) )->modify( '-1 hour' );
$ongoing_end = $ongoing_start->modify( '+2 hours' );
$live_ics = str_replace( array( $future_start->format( 'Ymd\THis\Z' ), $future_end->format( 'Ymd\THis\Z' ) ), array( $ongoing_start->format( 'Ymd\THis\Z' ), $ongoing_end->format( 'Ymd\THis\Z' ) ), $live_ics );
$_GET['cm_month'] = $ongoing_start->setTimezone( wp_timezone() )->format( 'Y-m' );
$ongoing_dom = cm_test_calendar_dom( $calendar->render_calendar() );
cm_test_assert( 1 <= $ongoing_dom->query( '//form[input[@name="cm_operation" and @value="save"]]/label/select[@name="cm_event_owner"]' )->length, 'Ongoing events must retain an owner selector in the edit form.' );
$ongoing_key = hash( 'sha256', $account_id . "\0change-test" );
$ongoing_instance = $ongoing_start->format( 'U' );
$ongoing_date = $ongoing_start->setTimezone( wp_timezone() )->format( 'Y-m-d' );
$_POST = array(
	'_wpnonce' => 'cm_assign_event_owner_1',
	'cm_event_key' => $ongoing_key,
	'cm_event_signature' => hash_hmac( 'sha256', $account_id . "\0" . $ongoing_key . "\0" . $ongoing_instance . "\0" . $ongoing_date, wp_salt( 'auth' ) ),
	'cm_instance' => $ongoing_instance,
	'cm_date' => $ongoing_date,
	'cm_event_owner' => 'user-1',
);
$cm_test_selections[1]['can_create'] = false;
cm_test_result( array( $calendar, 'assign_event_owner' ), 'Du har ikke tilladelse til at ændre kalenderbegivenheder.' );
cm_test_assert( 'user-2' === $cm_test_options[ 'cm_calendar_owner_' . $ongoing_key ], 'A read-only user must not change the owner through a legacy request.' );
$cm_test_selections[1]['can_create'] = true;
cm_test_result( array( $calendar, 'assign_event_owner' ), 'redirect' );
$live_ics = str_replace( $ongoing_end->format( 'Ymd\THis\Z' ), $ongoing_start->modify( '+30 minutes' )->format( 'Ymd\THis\Z' ), $live_ics );
cm_test_result( array( $calendar, 'assign_event_owner' ), 'Tidligere eller utilgængelige begivenheder kan ikke ændres.' );
$live_ics = str_replace( array( $ongoing_start->format( 'Ymd\THis\Z' ), $ongoing_start->modify( '+30 minutes' )->format( 'Ymd\THis\Z' ) ), array( $future_start->format( 'Ymd\THis\Z' ), $future_end->format( 'Ymd\THis\Z' ) ), $live_ics );
$past_start = ( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) )->modify( '-3 hours' );
$past_end = $past_start->modify( '+1 hour' );
$live_ics = str_replace( array( $future_start->format( 'Ymd\THis\Z' ), $future_end->format( 'Ymd\THis\Z' ) ), array( $past_start->format( 'Ymd\THis\Z' ), $past_end->format( 'Ymd\THis\Z' ) ), $live_ics );
$_POST = $change_post;
cm_test_result( array( $calendar, 'change_event' ), 'Tidligere begivenheder kan ikke ændres.' );
$_GET['cm_month'] = $past_start->setTimezone( wp_timezone() )->format( 'Y-m' );
$past_dom = cm_test_calendar_dom( $calendar->render_calendar() );
cm_test_assert( 0 === $past_dom->query( '//form[input[@name="action" and (@value="cm_change_event" or @value="cm_assign_event_owner")]]' )->length, 'Past events must not expose editing, deletion or owner controls.' );
$cm_test_selections[1]['can_create'] = false;
$readonly_past = cm_test_calendar_dom( $calendar->render_calendar() );
cm_test_assert( 1 <= $readonly_past->query( '//button[@disabled and normalize-space(.)="Rediger begivenhed"]' )->length && 1 <= $readonly_past->query( '//button[@disabled and normalize-space(.)="Slet begivenhed"]' )->length, 'Read-only users must see disabled controls for past events.' );
$cm_test_selections[1]['can_create'] = true;
$past_key = hash( 'sha256', $account_id . "\0change-test" );
$past_date = $past_start->setTimezone( wp_timezone() )->format( 'Y-m-d' );
$past_instance = $past_start->format( 'U' );
$_POST = array(
	'_wpnonce' => 'cm_assign_event_owner_1',
	'cm_event_key' => $past_key,
	'cm_event_signature' => hash_hmac( 'sha256', $account_id . "\0" . $past_key . "\0" . $past_instance . "\0" . $past_date, wp_salt( 'auth' ) ),
	'cm_instance' => $past_instance,
	'cm_date' => $past_date,
	'cm_event_owner' => 'user-1',
);
cm_test_result( array( $calendar, 'assign_event_owner' ), 'Tidligere eller utilgængelige begivenheder kan ikke ændres.' );
unset( $cm_test_http_handler );

echo "One Calendar tests passed.\n";
