<?php
/**
 * Shared one.com calendar.
 *
 * @package ControllerCalendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CM_Calendar {
	private const ACCESS_KEY = 'controller-calendar';
	private const ACCOUNT_OPTION = 'cm_one_calendar';
	private const OWNER_COLORS_OPTION = 'cm_calendar_owner_colors';
	private const MAX_RESPONSE = 4194304;

	public function init(): void {
		$icons = array(
			'192' => plugins_url( 'assets/images/icon-192.png', CM_PLUGIN_FILE ),
			'512' => plugins_url( 'assets/images/icon-512.png', CM_PLUGIN_FILE ),
		);
		pc_register_access_plugin( self::ACCESS_KEY, __( 'Kalender', 'controller-calendar' ), 'controller_calendar', $icons, CM_PLUGIN_FILE );
		if ( ! function_exists( 'pc_register_note_provider' ) || ! pc_register_note_provider( self::ACCESS_KEY, __( 'Kalender', 'controller-calendar' ), array( $this, 'live_notes' ) ) ) {
			add_action( 'admin_notices', array( $this, 'notes_notice' ) );
		}
		if ( ! function_exists( 'pc_register_pwa' ) || ! pc_register_pwa(
			array(
				'slug' => self::ACCESS_KEY,
				'name' => __( 'One Calendar', 'controller-calendar' ),
				'short_name' => __( 'Kalender', 'controller-calendar' ),
				'description' => __( 'Delt kalender for brugere af Plugin Controller.', 'controller-calendar' ),
				'shortcode' => 'controller_calendar',
				'theme_color' => '#305fb1',
				'background_color' => '#ffffff',
				'icon_192' => $icons['192'],
				'icon_512' => $icons['512'],
			)
		) ) {
			add_action( 'admin_notices', array( $this, 'pwa_notice' ) );
		}
		pc_register_admin_page(
			array(
				'slug' => self::ACCESS_KEY,
				'title' => __( 'Kalenderkonto', 'controller-calendar' ),
				'capability' => 'manage_options',
				'callback' => array( $this, 'render_admin' ),
			)
		);
		add_shortcode( 'controller_calendar', array( $this, 'render_calendar' ) );
		add_action( 'admin_post_cm_save_calendar', array( $this, 'save_account' ) );
		add_action( 'admin_post_cm_save_owner_colors', array( $this, 'save_owner_colors' ) );
		add_action( 'admin_post_cm_assign_event_owner', array( $this, 'assign_event_owner' ) );
		add_action( 'admin_post_nopriv_cm_assign_event_owner', array( $this, 'assign_event_owner' ) );
		add_action( 'admin_post_cm_create_event', array( $this, 'create_event' ) );
		add_action( 'admin_post_nopriv_cm_create_event', array( $this, 'create_event' ) );
		add_action( 'admin_post_cm_change_event', array( $this, 'change_event' ) );
		add_action( 'admin_post_nopriv_cm_change_event', array( $this, 'change_event' ) );
		add_action( 'send_headers', array( $this, 'disable_cache' ), 1000 );
		add_action( 'admin_init', array( $this, 'remove_old_mailboxes' ) );
		add_action( 'pc_local_access_plugin_fields', array( $this, 'render_access_fields' ), 10, 3 );
		add_filter( 'pc_local_access_save_entry', array( $this, 'validate_access_entry' ), 10, 2 );
	}

	public function pwa_notice(): void {
		if ( current_user_can( 'manage_options' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'One Calendar kunne ikke aktivere app-installation. Kontrollér eller opdatér Plugin Controller.', 'controller-calendar' ) . '</p></div>';
		}
	}

	public function notes_notice(): void {
		if ( current_user_can( 'manage_options' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Kalendernotater kunne ikke aktiveres. Kontrollér eller opdatér Plugin Controller.', 'controller-calendar' ) . '</p></div>';
		}
	}

	/**
	 * Identifies the configured account without exposing credentials.
	 */
	private static function account_id( $account ): string {
		if ( ! is_array( $account ) || ! isset( $account['email'], $account['url'], $account['password'] ) || ! is_string( $account['email'] ) || ! is_string( $account['url'] ) || ! is_string( $account['password'] ) || '' === $account['password'] || ! is_email( $account['email'] ) || ! self::valid_url( $account['url'] ) ) {
			return '';
		}
		if ( isset( $account['id'] ) ) {
			if ( ! is_string( $account['id'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', $account['id'] ) ) {
				return '';
			}
			return hash( 'sha256', $account['id'] . "\0" . $account['email'] . "\0" . $account['url'] );
		}
		return hash( 'sha256', $account['email'] . "\0" . $account['url'] );
	}

	/**
	 * Supplies one live note per upcoming calendar occurrence.
	 *
	 * @return array<int, array{id: string, title: string, content: string, background_color: string, event_start?: int}>|WP_Error
	 */
	public function live_notes(): array|WP_Error {
		if ( ! pc_get_local_access_user_id() || ! pc_local_user_can_access( self::ACCESS_KEY ) ) {
			return array();
		}
		if ( ! is_ssl() ) {
			return new WP_Error( 'cm_notes_https', __( 'HTTPS er påkrævet for at vise kalendernotater.', 'controller-calendar' ) );
		}
		$account = get_option( self::ACCOUNT_OPTION, false );
		$access = pc_get_local_access_plugin_data( self::ACCESS_KEY );
		$account_id = self::account_id( $account );
		if ( '' === $account_id || ! is_array( $access ) || ! isset( $access['account_id'] ) || ! is_string( $access['account_id'] ) || ! hash_equals( $account_id, $access['account_id'] ) ) {
			return new WP_Error( 'cm_notes_account', __( 'Kalendernotater kræver, at en administrator vælger din kalenderkonto under Lokal adgang.', 'controller-calendar' ) );
		}
		if ( ! is_readable( CM_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
			return new WP_Error( 'cm_notes_dependencies', __( 'Kalenderens afhængigheder mangler. Bed en administrator om at installere dem.', 'controller-calendar' ) );
		}
		require_once CM_PLUGIN_DIR . 'vendor/autoload.php';
		try {
			$now = new DateTimeImmutable( 'now', wp_timezone() );
			$start = $now->setTime( 0, 0 );
			$periods = array( '1w' => '+7 days', '2w' => '+14 days', '1m' => '+1 month' );
			$period = function_exists( 'pc_get_note_preference' ) ? pc_get_note_preference( 'calendar_period' ) : '';
			$end = $start->modify( $periods[ $period ] ?? '+7 days' );
			$utc = new DateTimeZone( 'UTC' );
			$events = self::events( self::fetch_calendar( $account, $start->setTimezone( $utc ), $end->setTimezone( $utc ) ), $start, $end );
			$notes = array();
			$owners = self::owners();
			$event_owners = array();
			foreach ( $events as $event ) {
				if ( $event['end'] <= $now || $event['start'] >= $end ) {
					continue;
				}
				$event_start = $event['start']->setTimezone( wp_timezone() );
				$event_end = $event['end']->setTimezone( wp_timezone() );
				if ( $event['all_day'] ) {
					$event_end = $event_end->modify( '-1 day' );
				}
				$format = $event['all_day'] ? get_option( 'date_format' ) : get_option( 'date_format' ) . ' H:i';
				$content = sprintf(
					/* translators: 1: start date and time, 2: end date and time. */
					__( 'Start: %1$s
Slut: %2$s', 'controller-calendar' ),
					wp_date( $format, $event_start->getTimestamp(), wp_timezone() ),
					wp_date( $format, $event_end->getTimestamp(), wp_timezone() )
				);
				if ( '' !== trim( $event['place'] ) ) {
					$content .= "\n" . sprintf( __( 'Sted: %s', 'controller-calendar' ), $event['place'] );
				}
				list( , , $owner ) = self::event_owner( $event, $account_id, $owners, $event_owners );
				$notes[] = array(
					'id'               => hash( 'sha256', $account_id . "\0" . $event['url'] . "\0" . $event['uid'] . "\0" . $event['start']->format( 'U' ) ),
					'title'            => $event_start->format( 'j/n' ) . ' - ' . $event['title'],
					'content'          => $content,
					'event_start'      => $event_start->getTimestamp(),
					'background_color' => $owner ? $owner['color'] : '#c6def9',
				);
			}
			if ( function_exists( 'pc_has_note_subscription' ) && pc_has_note_subscription( 'holiday_countdown' ) ) {
				$countdown = self::holiday_countdown( $account, $account_id, $start, $owners, $event_owners );
				if ( null !== $countdown ) {
					$notes[] = $countdown;
				}
			}
			$headings = array_column( $notes, 'title' );
			if ( $headings ) {
				$overview = "\n\n" . __( 'Kalendernotater:', 'controller-calendar' ) . "\n- " . implode( "\n- ", $headings );
				foreach ( $notes as &$note ) {
					$note['content'] .= $overview;
				}
				unset( $note );
			}
			return $notes;
		} catch ( Throwable $exception ) {
			error_log( 'Controller Calendar: calendar notes access failed.' );
			return new WP_Error( 'cm_notes_fetch', __( 'Kalendernotaterne kunne ikke hentes. Prøv igen senere.', 'controller-calendar' ) );
		}
	}

	/**
	 * Counts down to the next event within a year with "ferie" in its title.
	 * A failure here must not hide the ordinary calendar notes.
	 *
	 * @return array{id: string, title: string, content: string, background_color: string}|null
	 */
	private static function holiday_countdown( array $account, string $account_id, DateTimeImmutable $today, array $owners, array &$event_owners ): ?array {
		$holiday = array();
		try {
			$from = $today->modify( '+1 day' );
			$to = $today->modify( '+1 year' );
			$utc = new DateTimeZone( 'UTC' );
			foreach ( self::events( self::fetch_calendar( $account, $from->setTimezone( $utc ), $to->setTimezone( $utc ) ), $from, $to ) as $event ) {
				// An ongoing holiday overlaps the range, but there is nothing left to count down to.
				if ( $event['start'] < $from || false === stripos( $event['title'], 'ferie' ) ) {
					continue;
				}
				list( , , $owner ) = self::event_owner( $event, $account_id, $owners, $event_owners );
				$holiday = array(
					'id'    => hash( 'sha256', $account_id . "\0" . $event['uid'] . "\0" . $event['start']->format( 'U' ) ),
					'title' => $event['title'],
					'start' => $event['start']->setTimezone( wp_timezone() )->format( 'Y-m-d' ),
					'color' => $owner ? $owner['color'] : '#c6def9',
				);
				break;
			}
		} catch ( Throwable $exception ) {
			error_log( 'Controller Calendar: holiday countdown failed.' );
			return null;
		}
		if ( empty( $holiday ) ) {
			return null;
		}
		$start = new DateTimeImmutable( $holiday['start'], wp_timezone() );
		$days = (int) $today->diff( $start )->days;
		$format = 1 === $days ? __( '%1$s - %2$d dag til %3$s', 'controller-calendar' ) : __( '%1$s - %2$d dage til %3$s', 'controller-calendar' );
		return array(
			'id'               => 'countdown-' . $holiday['id'],
			'title'            => sprintf( $format, $start->format( 'j/n' ), $days, $holiday['title'] ),
			'content'          => sprintf( __( 'Start: %s', 'controller-calendar' ), wp_date( get_option( 'date_format' ), $start->getTimestamp(), wp_timezone() ) ),
			'background_color' => $holiday['color'],
		);
	}

	/**
	 * Returns the available owners and their administrator-selected colours.
	 *
	 * @return array<string, array{name: string, color: string}>
	 */
	private static function owners(): array {
		$colors = get_option( self::OWNER_COLORS_OPTION, array() );
		$colors = is_array( $colors ) ? $colors : array();
		$palette = array( '#c2410c', '#047857', '#b91c1c', '#1d4ed8' );
		$owners = array(
			'everyone' => array( 'name' => __( 'Alle', 'controller-calendar' ), 'color' => '#7c3aed' ),
		);
		foreach ( pc_get_local_access_users() as $user_id => $name ) {
			$owners[ 'user-' . $user_id ] = array(
				'name' => $name,
				'color' => $palette[ ( (int) $user_id - 1 ) % count( $palette ) ],
			);
		}
		foreach ( $owners as $key => $owner ) {
			if ( isset( $colors[ $key ] ) && is_string( $colors[ $key ] ) && preg_match( '/^#[a-fA-F0-9]{6}$/D', $colors[ $key ] ) ) {
				$owners[ $key ]['color'] = strtolower( $colors[ $key ] );
			}
		}
		return $owners;
	}

	/**
	 * @param array<string, mixed> $event Calendar occurrence.
	 * @param array<string, array{name: string, color: string}> $owners Available owners.
	 * @param array<string, mixed> $event_owners Cached owner keys by series.
	 * @return array{0: string, 1: string, 2: array{name: string, color: string}|null}
	 */
	private static function event_owner( array $event, string $account_id, array $owners, array &$event_owners ): array {
		$key = '' !== $account_id && isset( $event['uid'] ) && '' !== $event['uid'] ? hash( 'sha256', $account_id . "\0" . $event['uid'] ) : '';
		if ( '' !== $key && ! array_key_exists( $key, $event_owners ) ) {
			$event_owners[ $key ] = get_option( 'cm_calendar_owner_' . $key, '' );
		}
		$owner_key = '' !== $key && is_string( $event_owners[ $key ] ) ? $event_owners[ $key ] : '';
		return array( $key, $owner_key, $owners[ $owner_key ] ?? null );
	}

	/**
	 * Saves colours without changing calendar account credentials.
	 *
	 * @return void
	 */
	public function save_owner_colors(): void {
		if ( ! current_user_can( 'manage_options' ) || ! is_ssl() ) {
			wp_die( esc_html__( 'Administratoradgang via HTTPS er påkrævet.', 'controller-calendar' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'cm_save_owner_colors' );
		$submitted = isset( $_POST['cm_owner_colors'] ) && is_array( $_POST['cm_owner_colors'] ) ? wp_unslash( $_POST['cm_owner_colors'] ) : array();
		$existing = get_option( self::OWNER_COLORS_OPTION, array() );
		$colors = is_array( $existing ) ? $existing : array();
		foreach ( self::owners() as $key => $owner ) {
			if ( ! isset( $submitted[ $key ] ) || ! is_string( $submitted[ $key ] ) || 1 !== preg_match( '/^#[a-fA-F0-9]{6}$/D', $submitted[ $key ] ) ) {
				wp_die( esc_html__( 'Vælg en gyldig farve for hver ejer.', 'controller-calendar' ) );
			}
			$colors[ $key ] = strtolower( $submitted[ $key ] );
		}
		if ( $colors !== $existing && ! update_option( self::OWNER_COLORS_OPTION, $colors, false ) ) {
			wp_die( esc_html__( 'Ejerfarverne kunne ikke gemmes.', 'controller-calendar' ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=controller-calendar&cm_colors_saved=1' ) );
		exit;
	}

	/**
	 * Saves one series owner after validating the local login and event token.
	 *
	 * @return void
	 */
	public function assign_event_owner(): void {
		$user_id = function_exists( 'pc_get_local_access_user_id' ) ? pc_get_local_access_user_id() : 0;
		$account = get_option( self::ACCOUNT_OPTION, false );
		$account_id = self::account_id( $account );
		$access = function_exists( 'pc_get_local_access_plugin_data' ) ? pc_get_local_access_plugin_data( self::ACCESS_KEY ) : null;
		if ( ! is_ssl() || ! $user_id || ! function_exists( 'pc_local_user_can_access' ) || ! pc_local_user_can_access( self::ACCESS_KEY ) || '' === $account_id || ! is_array( $access ) || ! isset( $access['account_id'] ) || ! is_string( $access['account_id'] ) || ! hash_equals( $account_id, $access['account_id'] ) ) {
			wp_die( esc_html__( 'Du har ikke adgang til denne kalender.', 'controller-calendar' ), '', array( 'response' => 403 ) );
		}
		if ( true !== ( $access['can_create'] ?? false ) ) {
			wp_die( esc_html__( 'Du har ikke tilladelse til at ændre kalenderbegivenheder.', 'controller-calendar' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'cm_assign_event_owner_' . $user_id );
		$key = isset( $_POST['cm_event_key'] ) && is_string( $_POST['cm_event_key'] ) ? wp_unslash( $_POST['cm_event_key'] ) : '';
		$signature = isset( $_POST['cm_event_signature'] ) && is_string( $_POST['cm_event_signature'] ) ? wp_unslash( $_POST['cm_event_signature'] ) : '';
		$owner = isset( $_POST['cm_event_owner'] ) && is_string( $_POST['cm_event_owner'] ) ? wp_unslash( $_POST['cm_event_owner'] ) : '';
		$instance = isset( $_POST['cm_instance'] ) && is_string( $_POST['cm_instance'] ) ? wp_unslash( $_POST['cm_instance'] ) : '';
		$date = isset( $_POST['cm_date'] ) && is_string( $_POST['cm_date'] ) ? wp_unslash( $_POST['cm_date'] ) : '';
		$expected = hash_hmac( 'sha256', $account_id . "\0" . $key . "\0" . $instance . "\0" . $date, wp_salt( 'auth' ) );
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/D', $key ) || 1 !== preg_match( '/^-?[0-9]{1,15}$/D', $instance ) || ! hash_equals( $expected, $signature ) || ( '' !== $owner && ! isset( self::owners()[ $owner ] ) ) ) {
			wp_die( esc_html__( 'Ugyldigt valg af begivenhed eller ejer.', 'controller-calendar' ), '', array( 'response' => 400 ) );
		}
		try {
			self::event_date( $date, false );
			$day = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
			if ( ! $day || ! is_readable( CM_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
				throw new RuntimeException( 'Cannot check event.' );
			}
			require_once CM_PLUGIN_DIR . 'vendor/autoload.php';
			$utc = new DateTimeZone( 'UTC' );
			$end = $day->modify( '+1 day' );
			$events = self::events( self::fetch_calendar( $account, $day->setTimezone( $utc ), $end->setTimezone( $utc ) ), $day, $end );
			$matches = array_filter(
				$events,
				static fn( array $event ): bool => hash_equals( $key, hash( 'sha256', $account_id . "\0" . $event['uid'] ) ) && $event['start']->format( 'U' ) === $instance && $event['end']->getTimestamp() > time()
			);
		} catch ( RuntimeException | InvalidArgumentException | SodiumException | \Sabre\VObject\ParseException | \Sabre\VObject\InvalidDataException $exception ) {
			error_log( 'Controller Calendar: could not verify event before assigning owner.' );
			wp_die( esc_html__( 'Begivenheden kunne ikke kontrolleres. Genindlæs kalenderen, og prøv igen.', 'controller-calendar' ), '', array( 'response' => 502 ) );
		}
		if ( 1 !== count( $matches ) ) {
			wp_die( esc_html__( 'Tidligere eller utilgængelige begivenheder kan ikke ændres.', 'controller-calendar' ), '', array( 'response' => 409 ) );
		}
		$option = 'cm_calendar_owner_' . $key;
		$existing = get_option( $option, false );
		if ( '' === $owner ) {
			if ( false !== $existing && ! delete_option( $option ) ) {
				wp_die( esc_html__( 'Begivenhedens ejer kunne ikke fjernes.', 'controller-calendar' ) );
			}
		} elseif ( $owner !== $existing && ! update_option( $option, $owner, false ) ) {
			wp_die( esc_html__( 'Begivenhedens ejer kunne ikke gemmes.', 'controller-calendar' ) );
		}
		$return = isset( $_POST['cm_return'] ) && is_string( $_POST['cm_return'] ) ? wp_unslash( $_POST['cm_return'] ) : '';
		$return = wp_validate_redirect( $return, home_url( '/' ) );
		if ( 1 === preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date ) ) {
			$anchor = 1 === preg_match( '/^-?[0-9]{1,15}$/D', $instance ) ? 'cm-event-' . $key . '-' . $date . '-' . $instance : 'cm-date-' . $date;
			$return = strtok( $return, '#' ) . '#' . $anchor;
		}
		wp_safe_redirect( $return );
		exit;
	}

	private static function creation_token( string $account_id, string $request_id ): string {
		$cookie = isset( $_COOKIE['pc_local_auth'] ) && is_string( $_COOKIE['pc_local_auth'] ) ? wp_unslash( $_COOKIE['pc_local_auth'] ) : '';
		return '' === $cookie ? '' : hash_hmac( 'sha256', "cm_create_event\0" . $account_id . "\0" . $request_id . "\0" . $cookie, wp_salt( 'nonce' ) );
	}

	private static function event_date( string $value, bool $with_time ): DateTimeImmutable {
		$pattern = $with_time ? '/^(?!0000|9999)[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}(?::[0-9]{2})?$/D' : '/^(?!0000|9999)[0-9]{4}-[0-9]{2}-[0-9]{2}$/D';
		$format = $with_time ? ( 19 === strlen( $value ) ? 'Y-m-d H:i:s' : 'Y-m-d H:i' ) : 'Y-m-d';
		$timezone = $with_time ? wp_timezone() : new DateTimeZone( 'UTC' );
		$date = preg_match( $pattern, $value ) ? DateTimeImmutable::createFromFormat( '!' . $format, $value, $timezone ) : false;
		if ( ! $date || $date->format( $format ) !== $value ) {
			throw new InvalidArgumentException( 'Invalid date or time.' );
		}
		if ( $with_time ) {
			$wall = DateTimeImmutable::createFromFormat( '!' . $format, $value, new DateTimeZone( 'UTC' ) )->getTimestamp();
			$transitions = $timezone->getTransitions( $wall - 172800, $wall + 172800 );
			if ( is_array( $transitions ) ) {
				$matches = array();
				foreach ( $transitions as $transition ) {
					$candidate = ( new DateTimeImmutable( '@' . ( $wall - $transition['offset'] ) ) )->setTimezone( $timezone );
					if ( $candidate->format( $format ) === $value ) {
						$matches[ $candidate->getTimestamp() ] = true;
					}
				}
				if ( 1 !== count( $matches ) ) {
					throw new InvalidArgumentException( 'Ambiguous date or time.' );
				}
			}
		}
		return $date;
	}

	/**
	 * @return array{DateTimeImmutable, DateTimeImmutable}
	 */
	private static function event_range( string $start_value, string $end_value, bool $all_day ): array {
		$start = self::event_date( $start_value, ! $all_day );
		$end = self::event_date( $end_value, ! $all_day );
		if ( $all_day ) {
			$end = $end->modify( '+1 day' );
			$local_end = DateTimeImmutable::createFromFormat( '!Y-m-d', $end->format( 'Y-m-d' ), wp_timezone() );
		} else {
			$local_end = $end;
		}
		if ( $end <= $start || ! $local_end ) {
			throw new InvalidArgumentException( 'Invalid event range.' );
		}
		if ( $local_end->getTimestamp() <= time() ) {
			throw new DomainException( 'Event has already ended.' );
		}
		return array( $start, $end );
	}

	public function change_event(): void {
		$user_id = function_exists( 'pc_get_local_access_user_id' ) ? pc_get_local_access_user_id() : 0;
		$account = get_option( self::ACCOUNT_OPTION, false );
		$account_id = self::account_id( $account );
		$access = function_exists( 'pc_get_local_access_plugin_data' ) ? pc_get_local_access_plugin_data( self::ACCESS_KEY ) : null;
		if ( ! is_ssl() || ! $user_id || ! function_exists( 'pc_local_user_can_access' ) || ! pc_local_user_can_access( self::ACCESS_KEY ) || '' === $account_id || ! is_array( $access ) || true !== ( $access['can_create'] ?? false ) || ! isset( $access['account_id'] ) || ! is_string( $access['account_id'] ) || ! hash_equals( $account_id, $access['account_id'] ) ) {
			wp_die( esc_html__( 'Du har ikke tilladelse til at ændre kalenderbegivenheder.', 'controller-calendar' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'cm_change_event_' . $user_id );
		$fields = array( 'cm_resource', 'cm_etag', 'cm_uid', 'cm_change_token', 'cm_operation', 'cm_confirm_delete', 'cm_title', 'cm_location', 'cm_event_owner', 'cm_original_owner', 'cm_start_date', 'cm_end_date', 'cm_start_time', 'cm_end_time', 'cm_all_day', 'cm_return' );
		$input = array();
		foreach ( $fields as $field ) {
			if ( isset( $_POST[ $field ] ) && ! is_string( $_POST[ $field ] ) ) {
				wp_die( esc_html__( 'Ugyldige oplysninger om begivenheden.', 'controller-calendar' ), '', array( 'response' => 400 ) );
			}
			$input[ $field ] = isset( $_POST[ $field ] ) ? wp_unslash( $_POST[ $field ] ) : '';
		}
		$url = self::resource_url( $account['url'], $input['cm_resource'] );
		$etag = $input['cm_etag'];
		$uid = $input['cm_uid'];
		$expected = self::change_token( $account_id, $url, $etag, $uid );
		if ( '' === $url || ! self::strong_etag( $etag ) || '' === $uid || strlen( $uid ) > 1024 || '' === $expected || ! hash_equals( $expected, $input['cm_change_token'] ) || ! in_array( $input['cm_operation'], array( 'save', 'delete' ), true ) || ( 'delete' === $input['cm_operation'] && '1' !== $input['cm_confirm_delete'] ) ) {
			wp_die( esc_html__( 'Begivenhedsformularen er ugyldig eller udløbet. Genindlæs kalenderen.', 'controller-calendar' ), '', array( 'response' => 400 ) );
		}
		if ( ! is_readable( CM_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
			wp_die( esc_html__( 'Kalenderens afhængigheder mangler. Bed en administrator om at installere dem.', 'controller-calendar' ), '', array( 'response' => 500 ) );
		}
		require_once CM_PLUGIN_DIR . 'vendor/autoload.php';
		try {
			$password = self::decrypt( $account['password'], $account['email'], $account['url'] );
			$authorization = 'Basic ' . base64_encode( $account['email'] . ':' . $password );
			$response = wp_safe_remote_request(
				$url,
				array(
					'method' => 'GET',
					'timeout' => 20,
					'redirection' => 0,
					'limit_response_size' => self::MAX_RESPONSE,
					'headers' => array( 'Authorization' => $authorization ),
				)
			);
		} catch ( RuntimeException | SodiumException $exception ) {
			error_log( 'Controller Calendar: could not prepare an event change.' );
			wp_die( esc_html__( 'Ændringen kunne ikke forberedes. Bed en administrator om at kontrollere serverloggen.', 'controller-calendar' ), '', array( 'response' => 500 ) );
		}
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			wp_die( esc_html__( 'Begivenheden kunne ikke hentes. Genindlæs kalenderen, og prøv igen.', 'controller-calendar' ), '', array( 'response' => 502 ) );
		}
		if ( $etag !== wp_remote_retrieve_header( $response, 'etag' ) ) {
			wp_die( esc_html__( 'Begivenheden er blevet ændret. Genindlæs kalenderen, før du prøver igen.', 'controller-calendar' ), '', array( 'response' => 409 ) );
		}
		$body = wp_remote_retrieve_body( $response );
		if ( strlen( $body ) >= self::MAX_RESPONSE ) {
			wp_die( esc_html__( 'Begivenheden er for stor til at blive ændret.', 'controller-calendar' ), '', array( 'response' => 502 ) );
		}
		try {
			$calendar = \Sabre\VObject\Reader::read( $body );
			if ( ! $calendar instanceof \Sabre\VObject\Component\VCalendar || ! self::editable_resource( $calendar ) ) {
				throw new InvalidArgumentException( 'Unsupported calendar resource.' );
			}
			$event = $calendar->select( 'VEVENT' )[0];
			if ( ! isset( $event->UID, $event->DTSTART ) || (string) $event->UID !== $uid || strtoupper( (string) $event->STATUS ) === 'CANCELLED' ) {
				throw new InvalidArgumentException( 'Event does not match.' );
			}
			list( $old_start, $old_end ) = self::event_bounds( $event );
		} catch ( InvalidArgumentException | RuntimeException | \Sabre\VObject\ParseException | \Sabre\VObject\InvalidDataException $exception ) {
			wp_die( esc_html__( 'Begivenheden kan ikke ændres. Genindlæs kalenderen.', 'controller-calendar' ), '', array( 'response' => 409 ) );
		}
		if ( $old_end->getTimestamp() <= time() ) {
			wp_die( esc_html__( 'Tidligere begivenheder kan ikke ændres.', 'controller-calendar' ), '', array( 'response' => 409 ) );
		}
		$redirect_date = $old_start->setTimezone( wp_timezone() )->format( 'Y-m-d' );
		$owner_option = 'cm_calendar_owner_' . hash( 'sha256', $account_id . "\0" . $uid );
		$change_owner = 'save' === $input['cm_operation'] && isset( $_POST['cm_event_owner'], $_POST['cm_original_owner'] );
		if ( 'save' === $input['cm_operation'] ) {
			$title = sanitize_text_field( $input['cm_title'] );
			$location = sanitize_text_field( $input['cm_location'] );
			$all_day = '1' === $input['cm_all_day'];
			if ( '' === $title || strlen( $title ) > 512 || strlen( $location ) > 512 ) {
				wp_die( esc_html__( 'Angiv en gyldig titel og et gyldigt sted.', 'controller-calendar' ), '', array( 'response' => 400 ) );
			}
			if ( $change_owner ) {
				$current_owner = get_option( $owner_option, '' );
				if ( ! is_string( $current_owner ) || ! hash_equals( $current_owner, $input['cm_original_owner'] ) ) {
					wp_die( esc_html__( 'Begivenhedens ejer er ændret. Genindlæs kalenderen, før du prøver igen.', 'controller-calendar' ), '', array( 'response' => 409 ) );
				}
				if ( '' !== $input['cm_event_owner'] && ! isset( self::owners()[ $input['cm_event_owner'] ] ) && $input['cm_event_owner'] !== $current_owner ) {
					wp_die( esc_html__( 'Vælg en gyldig ejer til begivenheden.', 'controller-calendar' ), '', array( 'response' => 400 ) );
				}
			}
			try {
				list( $start, $end ) = self::event_range( $input['cm_start_date'] . ( $all_day ? '' : ' ' . $input['cm_start_time'] ), $input['cm_end_date'] . ( $all_day ? '' : ' ' . $input['cm_end_time'] ), $all_day );
			} catch ( DomainException $exception ) {
				wp_die( esc_html__( 'Begivenheden er allerede afsluttet. Vælg en senere slutdato eller et senere sluttidspunkt.', 'controller-calendar' ), '', array( 'response' => 400 ) );
			} catch ( InvalidArgumentException $exception ) {
				wp_die( esc_html__( 'Angiv gyldige datoer og tidspunkter, så begivenheden slutter i fremtiden. Tvetydige eller ikke-eksisterende tidspunkter ved skift til eller fra sommertid understøttes ikke.', 'controller-calendar' ), '', array( 'response' => 400 ) );
			}
			unset( $event->SUMMARY, $event->LOCATION, $event->DTSTART, $event->DTEND, $event->DURATION );
			$event->add( 'SUMMARY', $title );
			if ( '' !== $location ) {
				$event->add( 'LOCATION', $location );
			}
			if ( $all_day ) {
				$event->add( 'DTSTART', $start->format( 'Ymd' ), array( 'VALUE' => 'DATE' ) );
				$event->add( 'DTEND', $end->format( 'Ymd' ), array( 'VALUE' => 'DATE' ) );
			} else {
				$utc = new DateTimeZone( 'UTC' );
				$event->add( 'DTSTART', $start->setTimezone( $utc ) );
				$event->add( 'DTEND', $end->setTimezone( $utc ) );
			}
			$sequence = isset( $event->SEQUENCE ) ? (string) $event->SEQUENCE : '0';
			if ( 1 !== preg_match( '/^[0-9]{1,8}$/D', $sequence ) ) {
				wp_die( esc_html__( 'Begivenheden har et ugyldigt versionsnummer og kan ikke ændres.', 'controller-calendar' ), '', array( 'response' => 409 ) );
			}
			unset( $event->SEQUENCE, $event->DTSTAMP, $event->{'LAST-MODIFIED'} );
			$event->add( 'SEQUENCE', (string) ( (int) $sequence + 1 ) );
			$now = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
			$event->add( 'DTSTAMP', $now );
			$event->add( 'LAST-MODIFIED', $now );
			$body = $calendar->serialize();
			$redirect_date = $input['cm_start_date'];
		}
		if ( $old_end->getTimestamp() <= time() ) {
			wp_die( esc_html__( 'Tidligere begivenheder kan ikke ændres.', 'controller-calendar' ), '', array( 'response' => 409 ) );
		}
		$headers = array( 'Authorization' => $authorization, 'If-Match' => $etag );
		$args = array(
			'method' => 'delete' === $input['cm_operation'] ? 'DELETE' : 'PUT',
			'timeout' => 20,
			'redirection' => 0,
			'limit_response_size' => 65536,
			'headers' => $headers,
		);
		if ( 'save' === $input['cm_operation'] ) {
			$args['headers']['Content-Type'] = 'text/calendar; charset=utf-8';
			$args['body'] = $body;
		}
		$response = wp_safe_remote_request( $url, $args );
		$code = is_wp_error( $response ) ? 0 : wp_remote_retrieve_response_code( $response );
		if ( 412 === $code ) {
			wp_die( esc_html__( 'Begivenheden er blevet ændret. Genindlæs kalenderen, før du prøver igen.', 'controller-calendar' ), '', array( 'response' => 409 ) );
		}
		if ( ! in_array( $code, array( 200, 204 ), true ) ) {
			error_log( 'Controller Calendar: event change was not confirmed by one.com.' );
			wp_die( esc_html__( 'Ændringen er ikke bekræftet. Kontrollér kalenderen, før du prøver igen.', 'controller-calendar' ), '', array( 'response' => 502 ) );
		}
		if ( $change_owner && $input['cm_event_owner'] !== $current_owner ) {
			$saved = '' === $input['cm_event_owner']
				? delete_option( $owner_option )
				: update_option( $owner_option, $input['cm_event_owner'], false );
			if ( ! $saved ) {
				error_log( 'Controller Calendar: event changed but owner could not be saved.' );
				wp_die( esc_html__( 'Begivenheden blev gemt, men ejeren kunne ikke gemmes. Genindlæs kalenderen, og prøv igen.', 'controller-calendar' ), '', array( 'response' => 500 ) );
			}
		}
		$return = wp_validate_redirect( $input['cm_return'], home_url( '/' ) );
		$return = add_query_arg( 'cm_month', substr( $redirect_date, 0, 7 ), remove_query_arg( array( 'cm_month_nav', 'cm_create_date' ), strtok( $return, '#' ) ) );
		wp_safe_redirect( $return . '#cm-date-' . $redirect_date );
		exit;
	}

	public function create_event(): void {
		$user_id = function_exists( 'pc_get_local_access_user_id' ) ? pc_get_local_access_user_id() : 0;
		$account = get_option( self::ACCOUNT_OPTION, false );
		$account_id = self::account_id( $account );
		$access = function_exists( 'pc_get_local_access_plugin_data' ) ? pc_get_local_access_plugin_data( self::ACCESS_KEY ) : null;
		if ( ! is_ssl() || ! $user_id || ! function_exists( 'pc_local_user_can_access' ) || ! pc_local_user_can_access( self::ACCESS_KEY ) || '' === $account_id || ! is_array( $access ) || true !== ( $access['can_create'] ?? false ) || ! isset( $access['account_id'] ) || ! is_string( $access['account_id'] ) || ! hash_equals( $account_id, $access['account_id'] ) ) {
			wp_die( esc_html__( 'Du har ikke tilladelse til at oprette kalenderbegivenheder.', 'controller-calendar' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'cm_create_event_' . $user_id );
		$id = isset( $_POST['cm_request_id'] ) && is_string( $_POST['cm_request_id'] ) ? wp_unslash( $_POST['cm_request_id'] ) : '';
		$token = isset( $_POST['cm_create_token'] ) && is_string( $_POST['cm_create_token'] ) ? wp_unslash( $_POST['cm_create_token'] ) : '';
		$expected = self::creation_token( $account_id, $id );
		if ( 1 !== preg_match( '/^[a-f0-9]{32}$/D', $id ) || '' === $expected || ! hash_equals( $expected, $token ) ) {
			wp_die( esc_html__( 'Begivenhedsformularen er udløbet. Genindlæs kalenderen, og prøv igen.', 'controller-calendar' ), '', array( 'response' => 403 ) );
		}
		foreach ( array( 'cm_title', 'cm_location', 'cm_event_owner', 'cm_start_date', 'cm_end_date', 'cm_start_time', 'cm_end_time', 'cm_all_day' ) as $field ) {
			if ( isset( $_POST[ $field ] ) && ! is_string( $_POST[ $field ] ) ) {
				wp_die( esc_html__( 'Ugyldige oplysninger om begivenheden.', 'controller-calendar' ), '', array( 'response' => 400 ) );
			}
		}
		$title = isset( $_POST['cm_title'] ) ? sanitize_text_field( wp_unslash( $_POST['cm_title'] ) ) : '';
		$location = isset( $_POST['cm_location'] ) && is_string( $_POST['cm_location'] ) ? sanitize_text_field( wp_unslash( $_POST['cm_location'] ) ) : '';
		$owner = isset( $_POST['cm_event_owner'] ) && is_string( $_POST['cm_event_owner'] ) ? wp_unslash( $_POST['cm_event_owner'] ) : '';
		$start_date = isset( $_POST['cm_start_date'] ) && is_string( $_POST['cm_start_date'] ) ? wp_unslash( $_POST['cm_start_date'] ) : '';
		$end_date = isset( $_POST['cm_end_date'] ) && is_string( $_POST['cm_end_date'] ) ? wp_unslash( $_POST['cm_end_date'] ) : '';
		$start_time = isset( $_POST['cm_start_time'] ) && is_string( $_POST['cm_start_time'] ) ? wp_unslash( $_POST['cm_start_time'] ) : '';
		$end_time = isset( $_POST['cm_end_time'] ) && is_string( $_POST['cm_end_time'] ) ? wp_unslash( $_POST['cm_end_time'] ) : '';
		$all_day = isset( $_POST['cm_all_day'] ) && '1' === $_POST['cm_all_day'];
		if ( '' === $title || strlen( $title ) > 512 || strlen( $location ) > 512 || ( '' !== $owner && ! isset( self::owners()[ $owner ] ) ) ) {
			wp_die( esc_html__( 'Angiv en gyldig titel, et gyldigt sted og en gyldig ejer.', 'controller-calendar' ), '', array( 'response' => 400 ) );
		}
		try {
			list( $start, $end ) = self::event_range( $start_date . ( $all_day ? '' : ' ' . $start_time ), $end_date . ( $all_day ? '' : ' ' . $end_time ), $all_day );
		} catch ( DomainException $exception ) {
			wp_die( esc_html__( 'Begivenheden er allerede afsluttet. Vælg en senere slutdato eller et senere sluttidspunkt.', 'controller-calendar' ), '', array( 'response' => 400 ) );
		} catch ( InvalidArgumentException $exception ) {
			wp_die( esc_html__( 'Angiv gyldige datoer og tidspunkter, så begivenheden slutter i fremtiden. Tvetydige eller ikke-eksisterende tidspunkter ved skift til eller fra sommertid understøttes ikke.', 'controller-calendar' ), '', array( 'response' => 400 ) );
		}
		if ( ! is_readable( CM_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
			wp_die( esc_html__( 'Kalenderens afhængigheder mangler. Bed en administrator om at installere dem.', 'controller-calendar' ), '', array( 'response' => 500 ) );
		}
		require_once CM_PLUGIN_DIR . 'vendor/autoload.php';
		$uid = $id . '@one-calendar';
		try {
			$calendar = new \Sabre\VObject\Component\VCalendar();
			$event = $calendar->add( 'VEVENT', array( 'UID' => $uid, 'SUMMARY' => $title ) );
			if ( '' !== $location ) {
				$event->add( 'LOCATION', $location );
			}
			if ( $all_day ) {
				$event->add( 'DTSTART', $start->format( 'Ymd' ), array( 'VALUE' => 'DATE' ) );
				$event->add( 'DTEND', $end->format( 'Ymd' ), array( 'VALUE' => 'DATE' ) );
			} else {
				$utc = new DateTimeZone( 'UTC' );
				$event->add( 'DTSTART', $start->setTimezone( $utc ) );
				$event->add( 'DTEND', $end->setTimezone( $utc ) );
			}
			$url = rtrim( $account['url'], '/' ) . '/' . $id . '.ics';
			if ( ! self::valid_url( $url ) ) {
				throw new RuntimeException( 'Calendar resource URL is invalid.' );
			}
			$password = self::decrypt( $account['password'], $account['email'], $account['url'] );
			$response = wp_safe_remote_request(
				$url,
				array(
					'method' => 'PUT',
					'timeout' => 20,
					'redirection' => 0,
					'limit_response_size' => 65536,
					'headers' => array(
						'Authorization' => 'Basic ' . base64_encode( $account['email'] . ':' . $password ),
						'Content-Type' => 'text/calendar; charset=utf-8',
						'If-None-Match' => '*',
					),
					'body' => $calendar->serialize(),
				)
			);
		} catch ( RuntimeException | SodiumException $exception ) {
			error_log( 'Controller Calendar: event creation could not be prepared.' );
			wp_die( esc_html__( 'Begivenheden kunne ikke forberedes. Bed en administrator om at kontrollere serverloggen.', 'controller-calendar' ), '', array( 'response' => 500 ) );
		}
		if ( is_wp_error( $response ) || 201 !== wp_remote_retrieve_response_code( $response ) ) {
			error_log( 'Controller Calendar: event creation was not confirmed by one.com.' );
			wp_die( esc_html__( 'Oprettelsen af begivenheden er ikke bekræftet. Kontrollér kalenderen, før du prøver igen, så du undgår dubletter.', 'controller-calendar' ), '', array( 'response' => 502 ) );
		}
		if ( '' !== $owner && ! update_option( 'cm_calendar_owner_' . hash( 'sha256', $account_id . "\0" . $uid ), $owner, false ) ) {
			error_log( 'Controller Calendar: event created but owner could not be saved.' );
			wp_die( esc_html__( 'Begivenheden blev oprettet, men ejeren kunne ikke gemmes. Åbn kalenderen for at tildele ejeren; opret ikke begivenheden igen.', 'controller-calendar' ), '', array( 'response' => 500 ) );
		}
		$return = isset( $_POST['cm_return'] ) && is_string( $_POST['cm_return'] ) ? wp_unslash( $_POST['cm_return'] ) : '';
		$return = wp_validate_redirect( $return, home_url( '/' ) );
		$return = add_query_arg( 'cm_month', substr( $start_date, 0, 7 ), remove_query_arg( array( 'cm_month_nav', 'cm_create_date' ), strtok( $return, '#' ) ) );
		wp_safe_redirect( $return . '#cm-date-' . $start_date );
		exit;
	}

	public function render_access_fields( string $slug, int $slot, ?array $entry ): void {
		if ( self::ACCESS_KEY !== $slug ) {
			return;
		}
		$account = get_option( self::ACCOUNT_OPTION, false );
		$id = self::account_id( $account );
		$selection = isset( $entry['plugin_data'][ self::ACCESS_KEY ]['account_id'] ) && is_string( $entry['plugin_data'][ self::ACCESS_KEY ]['account_id'] ) ? $entry['plugin_data'][ self::ACCESS_KEY ]['account_id'] : '';
		$original_user = isset( $entry['user_id'] ) ? (int) $entry['user_id'] : 0;
		?>
		<p>
			<label for="cm-calendar-selection-<?php echo esc_attr( (string) $slot ); ?>"><?php esc_html_e( 'Kalenderkonto', 'controller-calendar' ); ?></label>
			<select id="cm-calendar-selection-<?php echo esc_attr( (string) $slot ); ?>" name="cm_calendar_selection[<?php echo esc_attr( (string) $slot ); ?>]">
				<option value=""><?php esc_html_e( 'Vælg en kalenderkonto', 'controller-calendar' ); ?></option>
				<?php if ( '' !== $id ) : ?>
					<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $selection, $id ); ?>><?php echo esc_html( $account['email'] ); ?></option>
				<?php endif; ?>
			</select>
			<input type="hidden" name="cm_calendar_original_user[<?php echo esc_attr( (string) $slot ); ?>]" value="<?php echo esc_attr( (string) $original_user ); ?>" />
			<input type="hidden" name="cm_calendar_original_selection[<?php echo esc_attr( (string) $slot ); ?>]" value="<?php echo esc_attr( $selection ); ?>" />
			<br />
			<label><input type="checkbox" name="cm_calendar_create[<?php echo esc_attr( (string) $slot ); ?>]" value="1" <?php checked( '' !== $id && $id === $selection && true === ( $entry['plugin_data'][ self::ACCESS_KEY ]['can_create'] ?? false ) ); ?> /> <?php esc_html_e( 'Tillad oprettelse, redigering og sletning af kalenderbegivenheder', 'controller-calendar' ); ?></label>
			<?php if ( '' === $id ) : ?>
				<span class="description"><?php esc_html_e( 'Konfigurér kalenderkontoen, før du giver adgang.', 'controller-calendar' ); ?></span>
			<?php endif; ?>
		</p>
		<?php
	}

	/**
	 * Validates the explicit calendar choice as part of the controller's save.
	 *
	 * @param array<string, mixed>|WP_Error $entry Submitted local access entry.
	 * @param int                          $slot  Access form slot.
	 * @return array<string, mixed>|WP_Error
	 */
	public function validate_access_entry( $entry, int $slot ) {
		if ( is_wp_error( $entry ) || ! is_array( $entry ) ) {
			return $entry;
		}
		if ( ! in_array( self::ACCESS_KEY, $entry['plugins'], true ) ) {
			unset( $entry['plugin_data'][ self::ACCESS_KEY ] );
			return $entry;
		}
		$selection = isset( $_POST['cm_calendar_selection'][ $slot ] ) && is_string( $_POST['cm_calendar_selection'][ $slot ] ) ? wp_unslash( $_POST['cm_calendar_selection'][ $slot ] ) : '';
		$account_id = self::account_id( get_option( self::ACCOUNT_OPTION, false ) );
		if ( '' === $account_id || '' === $selection || ! hash_equals( $account_id, $selection ) ) {
			return new WP_Error( 'cm_calendar_selection', __( 'Vælg den konfigurerede kalenderkonto for alle brugere med adgang til Kalender.', 'controller-calendar' ) );
		}
		$original_user = isset( $_POST['cm_calendar_original_user'][ $slot ] ) ? absint( $_POST['cm_calendar_original_user'][ $slot ] ) : 0;
		$original_selection = isset( $_POST['cm_calendar_original_selection'][ $slot ] ) && is_string( $_POST['cm_calendar_original_selection'][ $slot ] ) ? wp_unslash( $_POST['cm_calendar_original_selection'][ $slot ] ) : '';
		if ( $original_user && $original_user !== (int) $entry['user_id'] && $original_selection === $selection ) {
			return new WP_Error( 'cm_calendar_user_changed', __( 'Gem først den ændrede bruger uden adgang til Kalender. Vælg derefter kalenderen for brugeren.', 'controller-calendar' ) );
		}
		$can_create = isset( $_POST['cm_calendar_create'][ $slot ] ) && '1' === wp_unslash( $_POST['cm_calendar_create'][ $slot ] );
		$entry['plugin_data'][ self::ACCESS_KEY ] = array( 'account_id' => $account_id, 'can_create' => $can_create );
		return $entry;
	}

	public function remove_old_mailboxes(): void {
		if ( ! current_user_can( 'manage_options' ) || get_option( 'cm_mailboxes_removed', false ) ) {
			return;
		}
		global $wpdb;
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'cm_mailbox_' ) . '%' ) );
		if ( '' !== $wpdb->last_error ) {
			error_log( 'Controller Calendar: could not find old mailbox credentials.' );
			add_action( 'admin_notices', array( $this, 'cleanup_notice' ) );
			return;
		}
		foreach ( $names as $name ) {
			if ( preg_match( '/^cm_mailbox_[1-9][0-9]*$/', $name ) && false !== get_option( $name, false ) && ! delete_option( $name ) ) {
				error_log( 'Controller Calendar: could not remove old mailbox credentials.' );
				add_action( 'admin_notices', array( $this, 'cleanup_notice' ) );
				return;
			}
		}
		if ( ! update_option( 'cm_mailboxes_removed', '1', false ) ) {
			error_log( 'Controller Calendar: could not record mailbox cleanup.' );
			add_action( 'admin_notices', array( $this, 'cleanup_notice' ) );
		}
	}

	public function cleanup_notice(): void {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'De gamle loginoplysninger til one.com-mailboksen kunne ikke fjernes. Kontrollér serverloggen.', 'controller-calendar' ) . '</p></div>';
	}

	public function disable_cache(): void {
		$post = get_queried_object();
		if ( ! is_admin() && $post instanceof WP_Post && ( has_shortcode( $post->post_content, 'plugin_controller_apps' ) || has_shortcode( $post->post_content, 'controller_calendar' ) ) ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			nocache_headers();
			header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
			header( 'Vary: Cookie', false );
		}
	}

	private static function key(): string {
		if ( ! function_exists( 'sodium_crypto_aead_xchacha20poly1305_ietf_encrypt' ) || ! defined( 'CM_MAIL_KEY' ) || ! is_string( CM_MAIL_KEY ) ) {
			throw new RuntimeException( 'Calendar encryption is not configured.' );
		}
		$key = base64_decode( CM_MAIL_KEY, true );
		if ( ! is_string( $key ) || SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES !== strlen( $key ) ) {
			throw new RuntimeException( 'Calendar encryption key is invalid.' );
		}
		return $key;
	}

	private static function encrypt( string $password, string $email, string $url ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES );
		return base64_encode( $nonce . sodium_crypto_aead_xchacha20poly1305_ietf_encrypt( $password, $email . "\0" . $url, $nonce, self::key() ) );
	}

	private static function decrypt( string $encrypted, string $email, string $url ): string {
		$data = base64_decode( $encrypted, true );
		$size = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
		if ( ! is_string( $data ) || strlen( $data ) < $size + SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_ABYTES ) {
			throw new RuntimeException( 'Calendar credentials are invalid.' );
		}
		$password = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt( substr( $data, $size ), $email . "\0" . $url, substr( $data, 0, $size ), self::key() );
		if ( ! is_string( $password ) || '' === $password ) {
			throw new RuntimeException( 'Calendar credentials cannot be decrypted.' );
		}
		return $password;
	}

	private static function valid_url( string $url ): bool {
		$parts = wp_parse_url( $url );
		return is_array( $parts )
			&& isset( $parts['scheme'], $parts['host'], $parts['path'] )
			&& 'https' === strtolower( $parts['scheme'] )
			&& 'caldav.one.com' === strtolower( $parts['host'] )
			&& ( ! isset( $parts['port'] ) || 443 === $parts['port'] )
			&& ! isset( $parts['user'] ) && ! isset( $parts['pass'] )
			&& ! isset( $parts['query'] ) && ! isset( $parts['fragment'] )
			&& 1 === preg_match( '#^/[a-zA-Z0-9@._%/~-]+$#D', $parts['path'] )
			&& false === strpos( $parts['path'], '..' )
			&& strlen( $url ) <= 2048;
	}

	private static function resource_url( string $calendar_url, string $href ): string {
		$base = wp_parse_url( $calendar_url );
		$href = trim( $href );
		if ( str_starts_with( $href, '/' ) && ! str_starts_with( $href, '//' ) ) {
			$url = 'https://caldav.one.com' . $href;
		} elseif ( '' !== $href && ! str_contains( $href, '/' ) && ! str_contains( $href, ':' ) ) {
			$url = rtrim( $calendar_url, '/' ) . '/' . $href;
		} else {
			$url = $href;
		}
		$parts = wp_parse_url( $url );
		if ( ! self::valid_url( $url ) || ! is_array( $base ) || ! isset( $base['path'] ) || ! is_array( $parts ) || ! isset( $parts['path'] ) ) {
			return '';
		}
		if ( preg_match( '/%(?:25|2e|2f|5c)/i', $base['path'] . $parts['path'] ) ) {
			return '';
		}
		$prefix = rtrim( rawurldecode( $base['path'] ), '/' ) . '/';
		$path = rawurldecode( $parts['path'] );
		$name = str_starts_with( $path, $prefix ) ? substr( $path, strlen( $prefix ) ) : '';
		if ( '' === $name || str_contains( $name, '/' ) || preg_match( '/[\x00-\x1f\x7f\\\\]/', $path ) ) {
			return '';
		}
		return $url;
	}

	private static function strong_etag( string $etag ): bool {
		return 1 === preg_match( '/^"[\x21\x23-\x7e]*"$/D', $etag );
	}

	private static function change_token( string $account_id, string $url, string $etag, string $uid ): string {
		$cookie = isset( $_COOKIE['pc_local_auth'] ) && is_string( $_COOKIE['pc_local_auth'] ) ? wp_unslash( $_COOKIE['pc_local_auth'] ) : '';
		return '' === $cookie ? '' : hash_hmac( 'sha256', "cm_change_event\0" . $account_id . "\0" . $url . "\0" . $etag . "\0" . $uid . "\0" . $cookie, wp_salt( 'nonce' ) );
	}

	private static function editable_resource( \Sabre\VObject\Component\VCalendar $calendar ): bool {
		$events = $calendar->select( 'VEVENT' );
		if ( 1 !== count( $events ) || isset( $events[0]->RRULE ) || isset( $events[0]->RDATE ) || isset( $events[0]->EXRULE ) || isset( $events[0]->EXDATE ) || isset( $events[0]->RECURRENCE_ID ) ) {
			return false;
		}
		foreach ( $calendar->children() as $child ) {
			if ( $child instanceof \Sabre\VObject\Component && ! in_array( $child->name, array( 'VEVENT', 'VTIMEZONE' ), true ) ) {
				return false;
			}
		}
		return true;
	}

	private static function event_bounds( \Sabre\VObject\Component $event ): array {
		$start = DateTimeImmutable::createFromInterface( $event->DTSTART->getDateTime( wp_timezone() ) );
		$all_day = ! $event->DTSTART->hasTime();
		if ( isset( $event->DTEND ) ) {
			$end = DateTimeImmutable::createFromInterface( $event->DTEND->getDateTime( wp_timezone() ) );
		} elseif ( isset( $event->DURATION ) ) {
			$end = $start->add( \Sabre\VObject\DateTimeParser::parseDuration( (string) $event->DURATION ) );
		} else {
			$end = $all_day ? $start->modify( '+1 day' ) : $start;
		}
		return array( $start, $end, $all_day );
	}

	public function render_admin(): void {
		if ( ! current_user_can( 'manage_options' ) || ! is_ssl() ) {
			wp_die( esc_html__( 'Administratoradgang via HTTPS er påkrævet.', 'controller-calendar' ), '', array( 'response' => 403 ) );
		}
		$account = get_option( self::ACCOUNT_OPTION, array() );
		$account = is_array( $account ) ? $account : array();
		$email = isset( $account['email'] ) && is_string( $account['email'] ) ? $account['email'] : '';
		$url = isset( $account['url'] ) && is_string( $account['url'] ) ? $account['url'] : '';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Kalenderkonto', 'controller-calendar' ); ?></h1>
			<p><?php esc_html_e( 'Vælg denne kalender under Lokal adgang for hver bruger, der skal kunne se den. Adgangskoden kan også give adgang til din e-mail.', 'controller-calendar' ); ?></p>
			<?php
			try {
				self::key();
			} catch ( RuntimeException $exception ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Konfigurér en gyldig CM_MAIL_KEY, og aktivér sodium, før du gemmer. Se pluginnets README-fil.', 'controller-calendar' ) . '</p></div>';
			}
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cm_save_calendar" />
				<?php wp_nonce_field( 'cm_save_calendar' ); ?>
				<table class="form-table">
					<tr><th><label for="cm-calendar-email"><?php esc_html_e( 'E-mailadresse til one.com', 'controller-calendar' ); ?></label></th><td><input class="regular-text" type="email" id="cm-calendar-email" name="cm_email" value="<?php echo esc_attr( $email ); ?>" autocomplete="username" /></td></tr>
					<tr><th><label for="cm-calendar-url"><?php esc_html_e( 'CalDAV-adresse til kalenderen', 'controller-calendar' ); ?></label></th><td><input class="regular-text" type="url" id="cm-calendar-url" name="cm_url" value="<?php echo esc_attr( $url ); ?>" /><p class="description"><?php esc_html_e( 'Åbn kalenderindstillingerne i one.com Webmail, og vælg Vis CalDAV-adresse.', 'controller-calendar' ); ?></p></td></tr>
					<tr><th><label for="cm-calendar-password"><?php esc_html_e( 'Adgangskode til one.com', 'controller-calendar' ); ?></label></th><td><input class="regular-text" type="password" id="cm-calendar-password" name="cm_password" value="" autocomplete="new-password" /><p class="description"><?php esc_html_e( 'Lad feltet stå tomt for at beholde den gemte adgangskode, når e-mailadressen og kalenderadressen er uændrede.', 'controller-calendar' ); ?></p></td></tr>
				</table>
				<button class="button button-primary" type="submit" name="cm_operation" value="save"><?php esc_html_e( 'Gem kalender', 'controller-calendar' ); ?></button>
				<?php if ( '' !== $email ) : ?>
					<button class="button" type="submit" name="cm_operation" value="delete"><?php esc_html_e( 'Slet kalenderens loginoplysninger', 'controller-calendar' ); ?></button>
				<?php endif; ?>
			</form>
			<h2><?php esc_html_e( 'Farver for begivenhedsejere', 'controller-calendar' ); ?></h2>
			<p><?php esc_html_e( 'Vælg en farve for hver lokal bruger og for Alle. Begivenheder uden en ejer vises med lyseblå farve.', 'controller-calendar' ); ?></p>
			<?php if ( isset( $_GET['cm_colors_saved'] ) && is_string( $_GET['cm_colors_saved'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['cm_colors_saved'] ) ) ) : ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Ejerfarverne er gemt.', 'controller-calendar' ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cm_save_owner_colors" />
				<?php wp_nonce_field( 'cm_save_owner_colors' ); ?>
				<table class="form-table">
					<?php foreach ( self::owners() as $key => $owner ) : ?>
						<tr>
							<th><label for="cm-owner-color-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $owner['name'] ); ?></label></th>
							<td><input type="color" id="cm-owner-color-<?php echo esc_attr( $key ); ?>" name="cm_owner_colors[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $owner['color'] ); ?>" /></td>
						</tr>
					<?php endforeach; ?>
				</table>
				<button class="button button-primary" type="submit"><?php esc_html_e( 'Gem ejerfarver', 'controller-calendar' ); ?></button>
			</form>
		</div>
		<?php
	}

	public function save_account(): void {
		if ( ! current_user_can( 'manage_options' ) || ! is_ssl() ) {
			wp_die( esc_html__( 'Administratoradgang via HTTPS er påkrævet.', 'controller-calendar' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'cm_save_calendar' );
		$operation = isset( $_POST['cm_operation'] ) && is_string( $_POST['cm_operation'] ) ? wp_unslash( $_POST['cm_operation'] ) : '';
		$existing = get_option( self::ACCOUNT_OPTION, false );
		if ( 'delete' === $operation ) {
			if ( false !== $existing && ! delete_option( self::ACCOUNT_OPTION ) ) {
				wp_die( esc_html__( 'Kalenderens loginoplysninger kunne ikke slettes.', 'controller-calendar' ) );
			}
		} elseif ( 'save' === $operation ) {
			$email = isset( $_POST['cm_email'] ) && is_string( $_POST['cm_email'] ) ? trim( wp_unslash( $_POST['cm_email'] ) ) : '';
			$url = isset( $_POST['cm_url'] ) && is_string( $_POST['cm_url'] ) ? trim( wp_unslash( $_POST['cm_url'] ) ) : '';
			$password = isset( $_POST['cm_password'] ) && is_string( $_POST['cm_password'] ) ? wp_unslash( $_POST['cm_password'] ) : '';
			if ( ! is_email( $email ) || strlen( $email ) > 254 || ! self::valid_url( $url ) || strlen( $password ) > 4096 || preg_match( '/[\r\n\x00]/', $password ) ) {
				wp_die( esc_html__( 'Angiv en gyldig e-mailadresse, CalDAV-adresse til one.com og adgangskode.', 'controller-calendar' ) );
			}
			try {
				if ( '' !== $password ) {
					$encrypted = self::encrypt( $password, $email, $url );
				} elseif ( is_array( $existing ) && isset( $existing['email'], $existing['url'], $existing['password'] ) && $email === $existing['email'] && $url === $existing['url'] && is_string( $existing['password'] ) ) {
					self::decrypt( $existing['password'], $email, $url );
					$encrypted = $existing['password'];
				} else {
					wp_die( esc_html__( 'Angiv adgangskoden til denne kalender.', 'controller-calendar' ) );
				}
				$same_account = is_array( $existing ) && ( $existing['email'] ?? null ) === $email && ( $existing['url'] ?? null ) === $url && '' !== self::account_id( $existing );
				$account = array( 'email' => $email, 'url' => $url, 'password' => $encrypted );
				if ( $same_account && isset( $existing['id'] ) ) {
					$account['id'] = $existing['id'];
				} elseif ( ! $same_account ) {
					$account['id'] = bin2hex( random_bytes( 32 ) );
				}
				if ( $account !== $existing && ! update_option( self::ACCOUNT_OPTION, $account, false ) ) {
					throw new RuntimeException( 'Calendar credentials could not be saved.' );
				}
			} catch ( RuntimeException | SodiumException $exception ) {
				error_log( 'Controller Calendar: could not save calendar credentials.' );
				wp_die( esc_html__( 'Kalenderens loginoplysninger kunne ikke gemmes. Kontrollér krypteringsnøglen og serverloggen.', 'controller-calendar' ) );
			}
		} else {
			wp_die( esc_html__( 'Ugyldig handling.', 'controller-calendar' ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=controller-calendar' ) );
		exit;
	}

	/**
	 * Fetch matching iCalendar resources without downloading attachments.
	 *
	 * @return array<int, array{data: string, url: string, etag: string}> Calendar resources.
	 */
	private static function fetch_calendar( array $account, DateTimeImmutable $start, DateTimeImmutable $end ): array {
		if ( ! isset( $account['email'], $account['url'], $account['password'] ) || ! is_string( $account['email'] ) || ! is_string( $account['url'] ) || ! is_string( $account['password'] ) || ! is_email( $account['email'] ) || ! self::valid_url( $account['url'] ) ) {
			throw new RuntimeException( 'Calendar account is invalid.' );
		}
		$password = self::decrypt( $account['password'], $account['email'], $account['url'] );
		$body = '<?xml version="1.0" encoding="utf-8"?><c:calendar-query xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav"><d:prop><d:getetag/><c:calendar-data/></d:prop><c:filter><c:comp-filter name="VCALENDAR"><c:comp-filter name="VEVENT"><c:time-range start="' . $start->format( 'Ymd\THis\Z' ) . '" end="' . $end->format( 'Ymd\THis\Z' ) . '"/></c:comp-filter></c:comp-filter></c:filter></c:calendar-query>';
		$response = wp_safe_remote_request(
			$account['url'],
			array(
				'method' => 'REPORT',
				'timeout' => 20,
				'redirection' => 0,
				'limit_response_size' => self::MAX_RESPONSE,
				'headers' => array(
					'Authorization' => 'Basic ' . base64_encode( $account['email'] . ':' . $password ),
					'Content-Type' => 'application/xml; charset=utf-8',
					'Depth' => '1',
				),
				'body' => $body,
			)
		);
		if ( is_wp_error( $response ) || 207 !== wp_remote_retrieve_response_code( $response ) ) {
			throw new RuntimeException( 'one.com calendar request failed.' );
		}
		$xml = wp_remote_retrieve_body( $response );
		if ( strlen( $xml ) >= self::MAX_RESPONSE || false !== stripos( $xml, '<!DOCTYPE' ) ) {
			throw new RuntimeException( 'Calendar response is too large or invalid.' );
		}
		$document = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		try {
			if ( ! $document->loadXML( $xml, LIBXML_NONET ) ) {
				throw new RuntimeException( 'Calendar response is invalid XML.' );
			}
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );
		}
		$xpath = new DOMXPath( $document );
		$xpath->registerNamespace( 'd', 'DAV:' );
		$xpath->registerNamespace( 'c', 'urn:ietf:params:xml:ns:caldav' );
		if ( 'multistatus' !== $document->documentElement->localName || 'DAV:' !== $document->documentElement->namespaceURI ) {
			throw new RuntimeException( 'Calendar response is not a DAV multistatus.' );
		}
		$resources = array();
		foreach ( $xpath->query( '/d:multistatus/d:response' ) as $entry ) {
			$data = $xpath->query( './d:propstat[d:status[contains(., " 200 ")]]/d:prop/c:calendar-data', $entry );
			if ( ! $data || 1 !== $data->length ) {
				throw new RuntimeException( 'Calendar resource could not be read.' );
			}
			$href = $xpath->query( './d:href', $entry );
			$etag = $xpath->query( './d:propstat[d:status[contains(., " 200 ")]]/d:prop/d:getetag', $entry );
			$resources[] = array(
				'data' => $data->item( 0 )->textContent,
				'url' => $href && 1 === $href->length ? self::resource_url( $account['url'], $href->item( 0 )->textContent ) : '',
				'etag' => $etag && 1 === $etag->length ? trim( $etag->item( 0 )->textContent ) : '',
			);
		}
		return $resources;
	}

	/**
	 * Expand recurring events in the requested interval.
	 *
	 * @return array<int, array{uid: string, start: DateTimeImmutable, end: DateTimeImmutable, all_day: bool, title: string, place: string, url: string, etag: string, editable: bool}>
	 */
	private static function events( array $resources, DateTimeImmutable $start, DateTimeImmutable $end ): array {
		$events = array();
		foreach ( $resources as $resource ) {
			$calendar = \Sabre\VObject\Reader::read( is_string( $resource ) ? $resource : $resource['data'] );
			if ( ! $calendar instanceof \Sabre\VObject\Component\VCalendar ) {
				throw new RuntimeException( 'Calendar resource is not iCalendar.' );
			}
			$editable = self::editable_resource( $calendar );
			$expanded = $calendar->expand( $start->setTimezone( wp_timezone() ), $end->setTimezone( wp_timezone() ), wp_timezone() );
			foreach ( $expanded->select( 'VEVENT' ) as $event ) {
				if ( ! isset( $event->DTSTART ) || strtoupper( (string) $event->STATUS ) === 'CANCELLED' ) {
					continue;
				}
				list( $event_start, $event_end, $all_day ) = self::event_bounds( $event );
				$events[] = array(
					'uid' => isset( $event->UID ) ? (string) $event->UID : '',
					'start' => $event_start,
					'end' => $event_end,
					'all_day' => $all_day,
					'title' => isset( $event->SUMMARY ) && '' !== trim( (string) $event->SUMMARY ) ? (string) $event->SUMMARY : __( '(Ingen titel)', 'controller-calendar' ),
					'place' => isset( $event->LOCATION ) ? (string) $event->LOCATION : '',
					'url' => is_string( $resource ) ? '' : $resource['url'],
					'etag' => is_string( $resource ) ? '' : $resource['etag'],
					'editable' => $editable,
				);
			}
		}
		usort( $events, static fn( array $a, array $b ): int => $a['start'] <=> $b['start'] );
		return $events;
	}

	/**
	 * Retains existing page and launcher query parameters when changing months.
	 */
	private static function month_query_fields( array $values, string $prefix = '' ): string {
		$output = '';
		foreach ( $values as $key => $value ) {
			$name = '' === $prefix ? (string) $key : $prefix . '[' . $key . ']';
			if ( '' === $prefix && in_array( $name, array( 'cm_month', 'cm_month_nav', 'cm_create_date' ), true ) ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$output .= self::month_query_fields( $value, $name );
			} elseif ( is_string( $value ) ) {
				$output .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" />';
			}
		}
		return $output;
	}

	private static function creation_form( string $account_id, int $user_id, string $date, bool $open = false ): string {
		$id = bin2hex( random_bytes( 16 ) );
		$token = self::creation_token( $account_id, $id );
		if ( '' === $token ) {
			return '<p role="alert">' . esc_html__( 'Begivenhedsformularen kunne ikke åbnes. Log ind igen.', 'controller-calendar' ) . '</p>';
		}
		$return = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$output = '<details id="cm-calendar-create" class="cm-calendar__create"' . ( $open ? ' open' : ' hidden' ) . '><summary>' . esc_html__( 'Tilføj begivenhed', 'controller-calendar' ) . '</summary><button type="button" class="cm-calendar__create-close" hidden>' . esc_html__( 'Luk', 'controller-calendar' ) . '</button><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$output .= wp_nonce_field( 'cm_create_event_' . $user_id, '_wpnonce', false, false );
		$output .= '<input type="hidden" name="action" value="cm_create_event" /><input type="hidden" name="cm_request_id" value="' . esc_attr( $id ) . '" /><input type="hidden" name="cm_create_token" value="' . esc_attr( $token ) . '" /><input type="hidden" name="cm_return" value="' . esc_attr( $return ) . '" />';
		$output .= '<input class="cm-calendar__all-day" type="checkbox" id="cm-all-day-' . esc_attr( $id ) . '" name="cm_all_day" value="1" checked /><label class="cm-calendar__create-checkbox" for="cm-all-day-' . esc_attr( $id ) . '">' . esc_html__( 'Hele dagen (slutdato medregnet)', 'controller-calendar' ) . '</label>';
		$output .= '<label class="cm-calendar__create-wide">' . esc_html__( 'Titel', 'controller-calendar' ) . ' <input type="text" name="cm_title" maxlength="128" required /></label>';
		$output .= '<label>' . esc_html__( 'Startdato', 'controller-calendar' ) . ' <input type="date" name="cm_start_date" min="0001-01-01" max="9998-12-31" value="' . esc_attr( $date ) . '" required /></label>';
		$output .= '<label class="cm-calendar__create-time">' . esc_html__( 'Starttidspunkt', 'controller-calendar' ) . ' <input type="time" name="cm_start_time" value="09:00" /></label>';
		$output .= '<label>' . esc_html__( 'Slutdato', 'controller-calendar' ) . ' <input type="date" name="cm_end_date" min="0001-01-01" max="9998-12-31" value="' . esc_attr( $date ) . '" required /></label>';
		$output .= '<label class="cm-calendar__create-time">' . esc_html__( 'Sluttidspunkt', 'controller-calendar' ) . ' <input type="time" name="cm_end_time" value="10:00" /></label>';
		$output .= '<label class="cm-calendar__create-wide">' . esc_html__( 'Sted (valgfrit)', 'controller-calendar' ) . ' <input type="text" name="cm_location" maxlength="128" /></label>';
		$output .= '<label>' . esc_html__( 'Ejer', 'controller-calendar' ) . ' <select name="cm_event_owner"><option value="">' . esc_html__( 'Ingen ejer', 'controller-calendar' ) . '</option>';
		foreach ( self::owners() as $key => $owner ) {
			$output .= '<option value="' . esc_attr( $key ) . '">' . esc_html( $owner['name'] ) . '</option>';
		}
		$output .= '</select></label><p class="cm-calendar__create-time">' . esc_html__( 'Tidspunkter følger WordPress-webstedets tidszone.', 'controller-calendar' ) . '</p><p>' . esc_html__( 'Begivenheder skal slutte i fremtiden.', 'controller-calendar' ) . '</p><button type="submit">' . esc_html__( 'Opret begivenhed', 'controller-calendar' ) . '</button></form></details>';
		return $output;
	}

	private static function change_forms( array $event, string $account_id, int $user_id, string $date, string $return, string $owner_key, array $owners ): string {
		$url = $event['url'] ?? '';
		$etag = $event['etag'] ?? '';
		$uid = $event['uid'] ?? '';
		$token = self::change_token( $account_id, $url, $etag, $uid );
		if ( empty( $event['editable'] ) || '' === $url || ! self::strong_etag( $etag ) || '' === $uid || strlen( $uid ) > 1024 || '' === $token ) {
			return '';
		}
		$start = $event['start']->setTimezone( wp_timezone() );
		$end = $event['end']->setTimezone( wp_timezone() );
		$inclusive_end = $event['all_day'] && $end > $start ? $end->modify( '-1 day' ) : $end;
		$id = 'cm-edit-all-day-' . hash( 'sha256', $url . "\0" . $date );
		$hidden = wp_nonce_field( 'cm_change_event_' . $user_id, '_wpnonce', false, false );
		$hidden .= '<input type="hidden" name="action" value="cm_change_event" /><input type="hidden" name="cm_resource" value="' . esc_attr( $url ) . '" /><input type="hidden" name="cm_etag" value="' . esc_attr( $etag ) . '" /><input type="hidden" name="cm_uid" value="' . esc_attr( $uid ) . '" /><input type="hidden" name="cm_change_token" value="' . esc_attr( $token ) . '" /><input type="hidden" name="cm_return" value="' . esc_attr( $return ) . '" />';
		$action = esc_url( admin_url( 'admin-post.php' ) );
		$output = '<details class="cm-calendar__create cm-calendar__event-edit"><summary>' . esc_html__( 'Rediger begivenhed', 'controller-calendar' ) . '</summary><form method="post" action="' . $action . '">' . $hidden . '<input type="hidden" name="cm_operation" value="save" />';
		$output .= '<input class="cm-calendar__all-day" type="checkbox" id="' . esc_attr( $id ) . '" name="cm_all_day" value="1"' . ( $event['all_day'] ? ' checked' : '' ) . ' /><label class="cm-calendar__create-checkbox" for="' . esc_attr( $id ) . '">' . esc_html__( 'Hele dagen (slutdato medregnet)', 'controller-calendar' ) . '</label>';
		$output .= '<label class="cm-calendar__create-wide">' . esc_html__( 'Titel', 'controller-calendar' ) . ' <input type="text" name="cm_title" maxlength="128" value="' . esc_attr( $event['title'] ) . '" required /></label>';
		$output .= '<label>' . esc_html__( 'Startdato', 'controller-calendar' ) . ' <input type="date" name="cm_start_date" min="0001-01-01" max="9998-12-31" value="' . esc_attr( $start->format( 'Y-m-d' ) ) . '" required /></label>';
		$output .= '<label class="cm-calendar__create-time">' . esc_html__( 'Starttidspunkt', 'controller-calendar' ) . ' <input type="time" name="cm_start_time" step="1" value="' . esc_attr( $start->format( 'H:i:s' ) ) . '" /></label>';
		$output .= '<label>' . esc_html__( 'Slutdato', 'controller-calendar' ) . ' <input type="date" name="cm_end_date" min="0001-01-01" max="9998-12-31" value="' . esc_attr( $inclusive_end->format( 'Y-m-d' ) ) . '" required /></label>';
		$output .= '<label class="cm-calendar__create-time">' . esc_html__( 'Sluttidspunkt', 'controller-calendar' ) . ' <input type="time" name="cm_end_time" step="1" value="' . esc_attr( $end->format( 'H:i:s' ) ) . '" /></label>';
		$output .= '<label class="cm-calendar__create-wide">' . esc_html__( 'Sted (valgfrit)', 'controller-calendar' ) . ' <input type="text" name="cm_location" maxlength="128" value="' . esc_attr( $event['place'] ) . '" /></label>';
		$output .= '<input type="hidden" name="cm_original_owner" value="' . esc_attr( $owner_key ) . '" /><label>' . esc_html__( 'Ejer', 'controller-calendar' ) . ' <select name="cm_event_owner"><option value="">' . esc_html__( 'Ingen ejer', 'controller-calendar' ) . '</option>';
		if ( '' !== $owner_key && ! isset( $owners[ $owner_key ] ) ) {
			$output .= '<option value="' . esc_attr( $owner_key ) . '" selected>' . esc_html__( 'Ejer ikke længere tilgængelig', 'controller-calendar' ) . '</option>';
		}
		foreach ( $owners as $choice_key => $choice ) {
			$output .= '<option value="' . esc_attr( $choice_key ) . '"' . selected( $owner_key, $choice_key, false ) . '>' . esc_html( $choice['name'] ) . '</option>';
		}
		$output .= '</select></label><button type="submit">' . esc_html__( 'Gem ændringer', 'controller-calendar' ) . '</button><button type="button" class="cm-calendar__event-edit-cancel" hidden>' . esc_html__( 'Annuller', 'controller-calendar' ) . '</button></form></details>';
		$output .= '<details class="cm-calendar__create cm-calendar__event-delete"><summary>' . esc_html__( 'Slet begivenhed', 'controller-calendar' ) . '</summary><form method="post" action="' . $action . '">' . $hidden . '<input type="hidden" name="cm_operation" value="delete" /><label class="cm-calendar__delete-confirm"><input type="checkbox" name="cm_confirm_delete" value="1" required /> ' . esc_html__( 'Jeg vil slette denne begivenhed.', 'controller-calendar' ) . '</label><button type="submit">' . esc_html__( 'Slet begivenhed', 'controller-calendar' ) . '</button></form></details>';
		return $output;
	}

	/**
	 * Renders every day of the selected month in the site's timezone.
	 *
	 * @param DateTimeImmutable $start First day of the month.
	 * @param array             $events Events to display.
	 * @param bool              $truncated Whether some events were omitted.
	 * @param string            $account_id Calendar account identifier.
	 * @param int               $user_id Local user identifier.
	 * @param bool              $can_create Whether the user may create events.
	 * @param string            $create_date Date containing the creation form.
	 * @param string            $creation_form Rendered creation form.
	 * @return string
	 */
	private static function month_list( DateTimeImmutable $start, array $events, bool $truncated = false, string $account_id = '', int $user_id = 0, bool $can_create = false, string $create_date = '', string $creation_form = '' ): string {
		$days_in_month = (int) $start->format( 't' );
		$today = wp_date( 'Y-m-d', time(), wp_timezone() );
		$owners = self::owners();
		$return = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$create_url = $can_create ? add_query_arg( 'cm_month', $start->format( 'Y-m' ), remove_query_arg( array( 'cm_month', 'cm_month_nav', 'cm_create_date' ), wp_validate_redirect( $return, home_url( '/' ) ) ) ) : '';
		$event_owners = array();
		$output = '<ol class="cm-calendar__days" aria-label="' . esc_attr( wp_date( 'F Y', $start->getTimestamp(), wp_timezone() ) ) . '">';
		for ( $day_number = 1; $day_number <= $days_in_month; $day_number++ ) {
			$day = $start->modify( '+' . ( $day_number - 1 ) . ' days' );
			$next_day = $day->modify( '+1 day' );
			$date = $day->format( 'Y-m-d' );
			$day_content = '<time class="cm-calendar__date" datetime="' . esc_attr( $date ) . '"' . ( $date === $today ? ' aria-current="date"' : '' ) . '>';
			if ( $can_create ) {
				$day_content .= '<a class="cm-calendar__date-link" href="' . esc_url( add_query_arg( 'cm_create_date', $date, $create_url ) . '#cm-calendar-create' ) . '" data-cm-create-date="' . esc_attr( $date ) . '" aria-label="' . esc_attr( sprintf( __( 'Tilføj begivenhed den %s', 'controller-calendar' ), wp_date( 'l, j. F Y', $day->getTimestamp(), wp_timezone() ) ) ) . '">';
			}
			$day_content .= '<span class="cm-calendar__number">' . esc_html( wp_date( 'j', $day->getTimestamp(), wp_timezone() ) ) . '</span>' . ( $can_create ? '</a>' : '' ) . ' <span class="cm-calendar__weekday">' . esc_html( wp_date( 'l', $day->getTimestamp(), wp_timezone() ) ) . '</span>';
			if ( $date === $today ) {
				$day_content .= ' <span class="cm-calendar__today-label">' . esc_html__( 'I dag', 'controller-calendar' ) . '</span>';
			}
			$day_content .= '</time>';
			$items = '';
			$day_event_count = 0;
			foreach ( $events as $event_index => $event ) {
				$overlaps = $event['start'] < $next_day && ( $event['end'] > $day || ( $event['end'] <= $event['start'] && $event['start'] >= $day ) );
				if ( ! $overlaps ) {
					continue;
				}
				++$day_event_count;
				$when = $event['all_day'] ? __( 'Hele dagen', 'controller-calendar' ) : ( $event['start'] < $day ? __( 'Fortsætter', 'controller-calendar' ) : wp_date( 'H:i', $event['start']->getTimestamp(), wp_timezone() ) );
				list( $key, $owner_key, $owner ) = self::event_owner( $event, $account_id, $owners, $event_owners );
				$color = $owner ? $owner['color'] : '#c6def9';
				$owner_name = $owner ? $owner['name'] : ( '' !== $owner_key ? __( 'Ejer ikke længere tilgængelig', 'controller-calendar' ) : __( 'Ingen ejer', 'controller-calendar' ) );
				$instance = $event['start']->format( 'U' );
				$event_id = '' !== $key ? 'cm-event-' . $key . '-' . $date . '-' . $instance : '';
				$continuation = $event['start'] < $day || $event['end'] > $next_day;
				$items .= '<li class="cm-calendar__event' . ( $owner ? ' cm-calendar__event--assigned' : '' ) . '" style="border-left-color:' . esc_attr( $color ) . '"' . ( $continuation ? ' data-cm-continuation="' . esc_attr( (string) $event_index ) . '"' : '' ) . '><details class="cm-calendar__event-details"' . ( '' !== $event_id ? ' id="' . esc_attr( $event_id ) . '"' : '' ) . '><summary class="cm-calendar__event-summary">';
				$items .= '<span class="cm-calendar__event-time">' . esc_html( $when ) . '</span><strong class="cm-calendar__event-title">' . esc_html( $event['title'] ) . '</strong>';
				$items .= '<span class="cm-calendar__owner-dot" style="background-color:' . esc_attr( $color ) . '" aria-hidden="true"></span><span class="cm-calendar__sr-only">' . esc_html( sprintf( __( 'Ejer: %s', 'controller-calendar' ), $owner_name ) ) . '</span><span class="cm-calendar__event-toggle" aria-hidden="true"></span></summary>';
				$local_start = $event['start']->setTimezone( wp_timezone() );
				$local_end = $event['end']->setTimezone( wp_timezone() );
				$end_date = $event['all_day'] && $local_end > $local_start ? $local_end->modify( '-1 day' ) : $local_end;
				$date_format = get_option( 'date_format' );
				$items .= '<div class="cm-calendar__event-content"><div class="cm-calendar__event-popup-header" hidden><strong>' . esc_html__( 'Begivenhedsdetaljer', 'controller-calendar' ) . '</strong><button type="button" class="cm-calendar__event-popup-close">' . esc_html__( 'Luk', 'controller-calendar' ) . '</button></div><p class="cm-calendar__event-kind">' . esc_html( $event['all_day'] ? __( 'Hele dagen (slutdato medregnet)', 'controller-calendar' ) : __( 'Begivenhed med klokkeslæt', 'controller-calendar' ) ) . '</p><dl class="cm-calendar__event-fields">';
				$items .= '<div class="cm-calendar__event-field--wide"><dt>' . esc_html__( 'Titel', 'controller-calendar' ) . '</dt><dd>' . esc_html( $event['title'] ) . '</dd></div>';
				$items .= '<div><dt>' . esc_html__( 'Startdato', 'controller-calendar' ) . '</dt><dd>' . esc_html( wp_date( $date_format, $local_start->getTimestamp(), wp_timezone() ) ) . '</dd></div>';
				if ( ! $event['all_day'] ) {
					$items .= '<div><dt>' . esc_html__( 'Starttidspunkt', 'controller-calendar' ) . '</dt><dd>' . esc_html( wp_date( 'H:i', $local_start->getTimestamp(), wp_timezone() ) ) . '</dd></div>';
				}
				$items .= '<div><dt>' . esc_html__( 'Slutdato', 'controller-calendar' ) . '</dt><dd>' . esc_html( wp_date( $date_format, $end_date->getTimestamp(), wp_timezone() ) ) . '</dd></div>';
				if ( ! $event['all_day'] ) {
					$items .= '<div><dt>' . esc_html__( 'Sluttidspunkt', 'controller-calendar' ) . '</dt><dd>' . esc_html( wp_date( 'H:i', $local_end->getTimestamp(), wp_timezone() ) ) . '</dd></div>';
				}
				$items .= '<div class="cm-calendar__event-field--wide"><dt>' . esc_html__( 'Sted (valgfrit)', 'controller-calendar' ) . '</dt><dd>' . esc_html( '' !== $event['place'] ? $event['place'] : __( 'Ikke angivet', 'controller-calendar' ) ) . '</dd></div>';
				$items .= '<div class="cm-calendar__event-field--wide"><dt>' . esc_html__( 'Ejer', 'controller-calendar' ) . '</dt><dd>' . esc_html( $owner_name ) . '</dd></div></dl>';
				if ( '' === $key ) {
					$items .= '<span class="cm-calendar__event-place">' . esc_html__( 'Begivenheden har intet ID, så der kan ikke tildeles en ejer.', 'controller-calendar' ) . '</span>';
				}
				if ( $can_create && $user_id > 0 && $event['end']->getTimestamp() > time() ) {
					$forms = self::change_forms( $event, $account_id, $user_id, $date, $return, $owner_key, $owners );
					$items .= '' !== $forms ? $forms : '<p>' . esc_html__( 'Denne begivenhed kan ikke redigeres eller slettes.', 'controller-calendar' ) . '</p>';
				} elseif ( ! $can_create && $user_id > 0 ) {
					$items .= '<button type="button" class="cm-calendar__unavailable-action" disabled>' . esc_html__( 'Rediger begivenhed', 'controller-calendar' ) . '</button>';
					$items .= '<button type="button" class="cm-calendar__unavailable-action" disabled>' . esc_html__( 'Slet begivenhed', 'controller-calendar' ) . '</button>';
					$items .= '<p class="cm-calendar__permission-notice">' . esc_html__( 'Du har ikke tilladelse til at redigere eller slette begivenheder eller ændre deres ejer.', 'controller-calendar' ) . '</p>';
				}
				$items .= '</div></details></li>';
			}
			$day_class = '' === $items ? ' cm-calendar__day--empty' : '';
			$day_class .= (int) $day->format( 'N' ) >= 6 ? ' cm-calendar__day--weekend' : '';
			$output .= '<li id="cm-date-' . esc_attr( $date ) . '" class="cm-calendar__day' . $day_class . ( $date === $today ? ' cm-calendar__day--today' : '' ) . '" data-date="' . esc_attr( $date ) . '">';
			$output .= $day_content;
			$empty_message = $truncated ? __( 'Ingen viste begivenheder', 'controller-calendar' ) : __( 'Ingen begivenheder', 'controller-calendar' );
			$output .= '' !== $items ? '<ul class="cm-calendar__events">' . $items . '</ul>' : '<span class="cm-calendar__no-events">' . esc_html( $empty_message ) . '</span>';
			if ( $day_event_count >= 3 ) {
				$output .= '<div class="cm-calendar__day-scroll" hidden><input type="range" min="0" max="0" value="0" aria-label="' . esc_attr( sprintf( __( 'Rul begivenhederne for %s vandret', 'controller-calendar' ), wp_date( 'l, j. F Y', $day->getTimestamp(), wp_timezone() ) ) ) . '" /></div>';
			}
			if ( $date === $create_date ) {
				$output .= $creation_form;
			}
			$output .= '</li>';
		}
		return '<p class="cm-calendar__scroll-hint" hidden>' . esc_html__( 'Stryg til siden, eller brug en dags rullebjælke for at se overlappende begivenheder.', 'controller-calendar' ) . '</p><div class="cm-calendar__list">' . $output . '</ol></div>';
	}

	public function render_calendar(): string {
		if ( ! function_exists( 'pc_local_user_can_access' ) || ! function_exists( 'pc_get_local_access_user_id' ) || ! function_exists( 'pc_get_local_access_plugin_data' ) || ! pc_local_user_can_access( self::ACCESS_KEY ) || pc_get_local_access_user_id() <= 0 ) {
			return '<p>' . esc_html__( 'Du har ikke adgang til Kalender.', 'controller-calendar' ) . '</p>';
		}
		if ( ! is_ssl() ) {
			return '<p role="alert">' . esc_html__( 'HTTPS er påkrævet for at se kalenderen.', 'controller-calendar' ) . '</p>';
		}
		$account = get_option( self::ACCOUNT_OPTION, false );
		if ( ! is_array( $account ) ) {
			return '<p>' . esc_html__( 'Bed en administrator om at konfigurere one.com-kalenderen.', 'controller-calendar' ) . '</p>';
		}
		$access_data = pc_get_local_access_plugin_data( self::ACCESS_KEY );
		$account_id = self::account_id( $account );
		if ( '' === $account_id || ! is_array( $access_data ) || ! isset( $access_data['account_id'] ) || ! is_string( $access_data['account_id'] ) || ! hash_equals( $account_id, $access_data['account_id'] ) ) {
			return '<p>' . esc_html__( 'Bed en administrator om at vælge din kalenderkonto under Lokal adgang.', 'controller-calendar' ) . '</p>';
		}
		if ( ! is_readable( CM_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
			return '<p role="alert">' . esc_html__( 'Kalenderens afhængigheder mangler. Bed en administrator om at installere dem.', 'controller-calendar' ) . '</p>';
		}
		wp_enqueue_style( 'controller-calendar', plugins_url( 'assets/css/calendar.css', CM_PLUGIN_FILE ), array(), CM_PLUGIN_VERSION );
		require_once CM_PLUGIN_DIR . 'vendor/autoload.php';
		try {
			$month = isset( $_GET['cm_month'] ) && is_string( $_GET['cm_month'] ) ? wp_unslash( $_GET['cm_month'] ) : ( isset( $_GET['cm_month'] ) ? '' : wp_date( 'Y-m', time(), wp_timezone() ) );
			$start = preg_match( '/^(?!0000|9999)[0-9]{4}-(0[1-9]|1[0-2])$/D', $month ) ? DateTimeImmutable::createFromFormat( '!Y-m', $month, wp_timezone() ) : false;
			if ( ! $start || $start->format( 'Y-m' ) !== $month ) {
				return '<p role="alert">' . esc_html__( 'Vælg en gyldig måned mellem januar 0001 og december 9998.', 'controller-calendar' ) . '</p>';
			}
			$navigation = isset( $_GET['cm_month_nav'] ) && is_string( $_GET['cm_month_nav'] ) ? wp_unslash( $_GET['cm_month_nav'] ) : ( isset( $_GET['cm_month_nav'] ) ? 'invalid' : '' );
			if ( 'previous' === $navigation && '0001-01' !== $month ) {
				$start = $start->modify( '-1 month' );
			} elseif ( 'next' === $navigation && '9998-12' !== $month ) {
				$start = $start->modify( '+1 month' );
			} elseif ( '' !== $navigation && ! in_array( $navigation, array( 'previous', 'next', 'show' ), true ) ) {
				return '<p role="alert">' . esc_html__( 'Ugyldig kalendernavigation.', 'controller-calendar' ) . '</p>';
			}
			$month = $start->format( 'Y-m' );
			$end = $start->modify( '+1 month' );
			$utc = new DateTimeZone( 'UTC' );
			$events = self::events( self::fetch_calendar( $account, $start->setTimezone( $utc ), $end->setTimezone( $utc ) ), $start, $end );
			$scroll_today = $month === wp_date( 'Y-m', time(), wp_timezone() );
			wp_enqueue_script( 'controller-calendar-today', plugins_url( 'assets/js/calendar.js', CM_PLUGIN_FILE ), array(), CM_PLUGIN_VERSION, true );
			$month_form_id = wp_unique_id( 'cm-calendar-month-' );
			$output = '<section class="cm-mail"' . ( $scroll_today ? ' data-cm-scroll-today' : '' ) . '><header class="cm-mail__header"><div><p class="cm-mail__eyebrow">' . esc_html__( 'Din kalender', 'controller-calendar' ) . '</p><h2>' . esc_html__( 'Kalender', 'controller-calendar' ) . '</h2><p class="cm-mail__subtitle">' . esc_html( wp_date( 'F Y', $start->getTimestamp(), wp_timezone() ) ) . '</p></div><span class="cm-mail__header-icon" aria-hidden="true">&#128197;</span></header>';
			$output .= '<form id="' . esc_attr( $month_form_id ) . '" class="cm-mail__month" data-cm-saving="' . esc_attr__( 'Indlæser...', 'controller-calendar' ) . '" method="get">' . self::month_query_fields( wp_unslash( $_GET ) );
			$output .= '<label>' . esc_html__( 'Vælg måned', 'controller-calendar' ) . ' <input type="month" name="cm_month" min="0001-01" max="9998-12" value="' . esc_attr( $month ) . '" data-cm-auto-submit required /></label>';
			$output .= '<noscript><button type="submit" name="cm_month_nav" value="show">' . esc_html__( 'Vis måned', 'controller-calendar' ) . '</button></noscript>';
			$output .= '<button type="submit" name="cm_month_nav" value="previous"' . ( '0001-01' === $month ? ' disabled' : '' ) . '>' . esc_html__( 'Forrige måned', 'controller-calendar' ) . '</button>';
			$output .= '<span class="cm-calendar__saving" role="status"></span></form>';
			$can_create = true === ( $access_data['can_create'] ?? false );
			$create_date = '';
			$inline_creation_form = '';
			if ( $can_create ) {
				$today = wp_date( 'Y-m-d', time(), wp_timezone() );
				$create_date = isset( $_GET['cm_create_date'] ) && is_string( $_GET['cm_create_date'] ) ? wp_unslash( $_GET['cm_create_date'] ) : '';
				$create_day = preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $create_date ) ? DateTimeImmutable::createFromFormat( '!Y-m-d', $create_date, wp_timezone() ) : false;
				if ( isset( $_GET['cm_create_date'] ) && ( ! $create_day || $create_day->format( 'Y-m-d' ) !== $create_date || $create_day < $start || $create_day >= $end ) ) {
					return '<p role="alert">' . esc_html__( 'Vælg en gyldig dato i den viste måned.', 'controller-calendar' ) . '</p>';
				}
				$creation_form = self::creation_form( $account_id, pc_get_local_access_user_id(), $create_day ? $create_date : ( substr( $today, 0, 7 ) === $month ? $today : $month . '-01' ), false !== $create_day );
				if ( $create_day ) {
					$inline_creation_form = $creation_form;
				} else {
					$output .= $creation_form;
				}
			}
			$output .= self::month_list( $start, array_slice( $events, 0, 50 ), count( $events ) > 50, $account_id, pc_get_local_access_user_id(), $can_create, $create_date, $inline_creation_form );
			if ( empty( $events ) ) {
				$output .= '<p class="cm-calendar__notice">' . esc_html__( 'Ingen begivenheder i denne måned.', 'controller-calendar' ) . '</p>';
			}
			if ( count( $events ) > 50 ) {
				$output .= '<p>' . esc_html__( 'Kun de første 50 begivenheder vises.', 'controller-calendar' ) . '</p>';
			}
			$output .= '<div class="cm-mail__month cm-mail__month--bottom"><button type="submit" form="' . esc_attr( $month_form_id ) . '" name="cm_month_nav" value="next"' . ( '9998-12' === $month ? ' disabled' : '' ) . '>' . esc_html__( 'Næste måned', 'controller-calendar' ) . '</button></div>';
			return $output . '</section>';
		} catch ( Throwable $exception ) {
			error_log( 'Controller Calendar: calendar access failed.' );
			return '<p role="alert">' . esc_html__( 'Kalenderen kunne ikke åbnes. Bed en administrator om at kontrollere forbindelsen og serverloggen.', 'controller-calendar' ) . '</p>';
		}
	}
}
