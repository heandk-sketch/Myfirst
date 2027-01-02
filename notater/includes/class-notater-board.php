<?php
/**
 * The shared notes board.
 *
 * @package Notater
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-notater-football.php';

class Notater_Board {
	private const ACCESS_KEY = 'notater';
	private const DB_VERSION = '7';
	private const RETENTION_SECONDS = 14 * 24 * 60 * 60;
	private const MAX_TITLE_LENGTH = 120;
	private const MAX_LENGTH = 1000;
	private const WEATHER_BAGSVAERD_META_KEY = 'notater_show_weather_bagsvaerd';
	private const WEATHER_MARIELYST_META_KEY = 'notater_show_weather_marielyst';
	private const WEATHER_LEGACY_META_KEY = 'notater_show_weather';
	private const SAVINGS_TIP_META_KEY = 'notater_show_savings_tip';
	private const BIATHLON_META_KEY = 'notater_show_biathlon';

	private string $error = '';
	private string $draft_title = '';
	private string $draft = '';
	private bool $draft_locked = false;
	private bool $menu_registered = false;

	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'notater_notes';
	}

	private static function live_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'notater_live_positions';
	}

	public static function install(): bool {
		global $wpdb;
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE $table (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				user_id BIGINT UNSIGNED NOT NULL,
				title VARCHAR(120) NOT NULL DEFAULT '',
				content TEXT NOT NULL,
				is_locked TINYINT UNSIGNED NOT NULL DEFAULT 0,
				created_at DATETIME NOT NULL,
				deleted_at DATETIME DEFAULT NULL,
				position_x SMALLINT UNSIGNED DEFAULT NULL,
				position_y INT UNSIGNED DEFAULT NULL,
				layer_order INT UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY  (id)
			) $charset;"
		);
		$live_table = self::live_table();
		dbDelta(
			"CREATE TABLE $live_table (
				note_key CHAR(64) NOT NULL,
				position_x SMALLINT UNSIGNED DEFAULT NULL,
				position_y INT UNSIGNED DEFAULT NULL,
				layer_order INT UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY  (note_key)
			) $charset;"
		);

		foreach ( array( 'title', 'is_locked', 'deleted_at', 'position_x', 'position_y', 'layer_order' ) as $name ) {
			$column = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `$table` LIKE %s", $name ) );
			if ( $name !== $column || '' !== $wpdb->last_error ) {
				return false;
			}
		}
		foreach ( array( 'note_key', 'position_x', 'position_y', 'layer_order' ) as $name ) {
			$column = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `$live_table` LIKE %s", $name ) );
			if ( $name !== $column || '' !== $wpdb->last_error ) {
				return false;
			}
		}
		update_option( 'notater_db_version', self::DB_VERSION );
		return true;
	}

	public function init(): void {
		if ( self::DB_VERSION !== get_option( 'notater_db_version' ) && ! self::install() ) {
			add_action( 'admin_notices', array( $this, 'database_notice' ) );
		}
		$icons = array(
			'192' => NOTATER_PLUGIN_URL . 'assets/images/icon-192.png',
			'512' => NOTATER_PLUGIN_URL . 'assets/images/icon-512.png',
		);
		pc_register_access_plugin( self::ACCESS_KEY, __( 'Notater', 'notater' ), 'notater_board', $icons, NOTATER_PLUGIN_FILE );
		if ( ! function_exists( 'pc_register_pwa' ) || ! pc_register_pwa(
			array(
				'slug'             => self::ACCESS_KEY,
				'name'             => __( 'Notater', 'notater' ),
				'short_name'       => __( 'Notater', 'notater' ),
				'description'      => __( 'En fælles opslagstavle til lokale Plugin Controller-brugere.', 'notater' ),
				'shortcode'        => 'notater_board',
				'theme_color'      => '#315e55',
				'background_color' => '#edf5f2',
				'icon_192'         => $icons['192'],
				'icon_512'         => $icons['512'],
			)
		) ) {
			add_action( 'admin_notices', array( $this, 'pwa_notice' ) );
		}
		if ( function_exists( 'pc_register_app_menu' ) ) {
			$this->menu_registered = pc_register_app_menu( self::ACCESS_KEY, array( $this, 'get_menu_links' ), '☰', __( 'Notatmenu', 'notater' ) );
		}
		if ( function_exists( 'pc_register_note_provider' ) ) {
			pc_register_note_provider( self::ACCESS_KEY, __( 'Abonnement', 'notater' ), array( $this, 'subscription_notes' ) );
		}
		add_action( 'init', array( $this, 'handle_submission' ) );
		add_action( 'init', array( $this, 'handle_subscriptions' ) );
		add_action( 'wp_ajax_notater_create', array( $this, 'handle_ajax_submission' ) );
		add_action( 'wp_ajax_nopriv_notater_create', array( $this, 'handle_ajax_submission' ) );
		add_action( 'wp_ajax_notater_delete', array( $this, 'handle_ajax_delete' ) );
		add_action( 'wp_ajax_nopriv_notater_delete', array( $this, 'handle_ajax_delete' ) );
		add_action( 'wp_ajax_notater_trash', array( $this, 'handle_ajax_trash' ) );
		add_action( 'wp_ajax_nopriv_notater_trash', array( $this, 'handle_ajax_trash' ) );
		add_action( 'wp_ajax_notater_restore', array( $this, 'handle_ajax_restore' ) );
		add_action( 'wp_ajax_nopriv_notater_restore', array( $this, 'handle_ajax_restore' ) );
		add_action( 'wp_ajax_notater_move', array( $this, 'handle_ajax_move' ) );
		add_action( 'wp_ajax_nopriv_notater_move', array( $this, 'handle_ajax_move' ) );
		add_shortcode( 'notater_board', array( $this, 'render' ) );
		add_action( 'send_headers', array( $this, 'disable_cache' ), 1000 );
	}

	private function board_url(): string {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
		return remove_query_arg( array( 'notater_view', 'notater_status', 'pc_app_view' ), wp_validate_redirect( home_url( $request_uri ), home_url( '/' ) ) );
	}

	/**
	 * Saves the automatic note subscriptions of the authenticated local user.
	 */
	public function handle_subscriptions(): void {
		if ( wp_doing_ajax() || ! isset( $_SERVER['REQUEST_METHOD'], $_POST['notater_subscription_action'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] || 'save_subscriptions' !== sanitize_key( wp_unslash( $_POST['notater_subscription_action'] ) ) ) {
			return;
		}
		$user_id = pc_get_local_access_user_id();
		if ( ! $user_id || ! pc_local_user_can_access( self::ACCESS_KEY ) ) {
			wp_die( esc_html__( 'Du har ikke adgang til Notater.', 'notater' ), '', array( 'response' => 403 ) );
		}
		$nonce = isset( $_POST['notater_subscription_nonce'] ) && is_string( $_POST['notater_subscription_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['notater_subscription_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'notater_subscriptions_' . $user_id ) ) {
			wp_die( esc_html__( 'Sikkerhedstjekket fejlede. Genindlæs siden, og prøv igen.', 'notater' ), '', array( 'response' => 403 ) );
		}
		$fields = array(
			'notater_show_weather_bagsvaerd' => self::WEATHER_BAGSVAERD_META_KEY,
			'notater_show_weather_marielyst' => self::WEATHER_MARIELYST_META_KEY,
			'notater_show_savings_tip'       => self::SAVINGS_TIP_META_KEY,
			'notater_show_biathlon'          => self::BIATHLON_META_KEY,
		);
		foreach ( Notater_Football::clubs() as $club ) {
			$fields[ $club['meta'] ] = $club['meta'];
		}
		foreach ( $fields as $field => $meta_key ) {
			if ( isset( $_POST[ $field ] ) && is_string( $_POST[ $field ] ) && '1' === sanitize_key( wp_unslash( $_POST[ $field ] ) ) ) {
				update_user_meta( $user_id, $meta_key, '1' );
			} else {
				delete_user_meta( $user_id, $meta_key );
			}
		}
		delete_user_meta( $user_id, self::WEATHER_LEGACY_META_KEY );
		if ( $this->can_subscribe_to_countdown() ) {
			pc_set_note_subscription( 'holiday_countdown', isset( $_POST['notater_show_holiday_countdown'] ) && '1' === sanitize_key( wp_unslash( $_POST['notater_show_holiday_countdown'] ) ) );
			$period = isset( $_POST['notater_calendar_period'] ) && is_string( $_POST['notater_calendar_period'] ) ? sanitize_key( wp_unslash( $_POST['notater_calendar_period'] ) ) : '';
			if ( function_exists( 'pc_set_note_preference' ) && isset( self::calendar_periods()[ $period ] ) ) {
				pc_set_note_preference( 'calendar_period', $period );
			}
		}
		$return_url = isset( $_POST['notater_subscription_return_url'] ) && is_string( $_POST['notater_subscription_return_url'] )
			? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['notater_subscription_return_url'] ) ), home_url( '/' ) )
			: home_url( '/' );
		wp_safe_redirect( add_query_arg( 'notater_status', 'subscriptions_saved', $return_url ) );
		exit;
	}

	/**
	 * @return array<string, string> Period keys read by One Calendar, with their labels.
	 */
	private static function calendar_periods(): array {
		return array(
			'1w' => __( '1 uge', 'notater' ),
			'2w' => __( '2 uger', 'notater' ),
			'1m' => __( '1 måned', 'notater' ),
		);
	}

	private function can_subscribe_to_countdown(): bool {
		return function_exists( 'pc_set_note_subscription' ) && pc_local_user_can_access( 'controller-calendar' );
	}

	/**
	 * @return array<int, array{label: string, url: string}>
	 */
	public function get_menu_links(): array {
		$view = isset( $_GET['notater_view'] ) && is_string( $_GET['notater_view'] ) ? sanitize_key( wp_unslash( $_GET['notater_view'] ) ) : '';
		$app_view = isset( $_GET['pc_app_view'] ) && is_string( $_GET['pc_app_view'] ) ? sanitize_key( wp_unslash( $_GET['pc_app_view'] ) ) : '';
		if ( 'help' === $view || 'settings' === $view || 'about' === $app_view ) {
			return array( array( 'label' => __( 'Tilbage til tavlen', 'notater' ), 'url' => $this->board_url() ) );
		}
		return array(
			array( 'label' => __( 'Abonnementer', 'notater' ), 'url' => add_query_arg( 'notater_view', 'settings', $this->board_url() ) ),
			array( 'label' => __( 'Sådan bruger du tavlen', 'notater' ), 'url' => add_query_arg( 'notater_view', 'help', $this->board_url() ) ),
		);
	}

	private function render_menu(): string {
		if ( $this->menu_registered && function_exists( 'pc_is_rendering_app' ) && pc_is_rendering_app( self::ACCESS_KEY ) ) {
			return '';
		}
		$links = $this->get_menu_links();
		if ( ! function_exists( 'pc_render_app_menu' ) ) {
			return '<p><a href="' . esc_url( $links[0]['url'] ) . '">' . esc_html( $links[0]['label'] ) . '</a></p>';
		}
		return '<div class="notater-menu">' . pc_render_app_menu( $links, '☰', __( 'Notatmenu', 'notater' ) ) . '</div>';
	}

	private function render_help(): string {
		ob_start();
		?>
		<section class="notater-board" aria-labelledby="notater-help-title">
			<?php echo $this->render_menu(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Menu markup is escaped by Plugin Controller. ?>
			<header class="notater-header">
				<h2 id="notater-help-title"><?php esc_html_e( 'Sådan bruger du tavlen', 'notater' ); ?></h2>
			</header>
			<p><?php esc_html_e( 'Du kan sætte dine egne sedler på opslagstavlen.', 'notater' ); ?></p>
			<p><?php esc_html_e( 'Tavlen kan også vise kommende begivenheder fra kalenderen, hvis du har adgang til den.', 'notater' ); ?></p>
			<p><?php esc_html_e( 'Under Abonnementer i menuen kan du vælge automatiske notater: dagens vejr fra DMI for Bagsværd eller Marielyst på Falster, dagens sparetip, nedtælling til skiskydning, fodboldklubber og nedtælling til næste ferie i kalenderen. Valget gælder kun dig.', 'notater' ); ?></p>
			<p><?php esc_html_e( 'Når du flytter et notat, gemmes placeringen for alle.', 'notater' ); ?></p>
			<p><?php esc_html_e( 'Knappen Ryk sedlerne sammen flytter sedlerne op og sorterer kalenderbegivenheder efter starttidspunkt.', 'notater' ); ?></p>
			<p><a href="<?php echo esc_url( $this->board_url() ); ?>"><?php esc_html_e( 'Tilbage til tavlen', 'notater' ); ?></a></p>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	private function render_subscriptions(): string {
		$user_id = pc_get_local_access_user_id();
		$bagsvaerd = '1' === get_user_meta( $user_id, self::WEATHER_BAGSVAERD_META_KEY, true );
		$marielyst = '1' === get_user_meta( $user_id, self::WEATHER_MARIELYST_META_KEY, true );
		if ( ! $bagsvaerd && ! $marielyst && '1' === get_user_meta( $user_id, self::WEATHER_LEGACY_META_KEY, true ) ) {
			$bagsvaerd = true;
		}
		$savings_tip = '1' === get_user_meta( $user_id, self::SAVINGS_TIP_META_KEY, true );
		$saved = isset( $_GET['notater_status'] ) && 'subscriptions_saved' === sanitize_key( wp_unslash( $_GET['notater_status'] ) );
		ob_start();
		?>
		<section class="notater-board" aria-labelledby="notater-subscriptions-title">
			<?php echo $this->render_menu(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Menu markup is escaped by Plugin Controller. ?>
			<header class="notater-header">
				<h2 id="notater-subscriptions-title"><?php esc_html_e( 'Abonnementer', 'notater' ); ?></h2>
			</header>
			<?php if ( $saved ) : ?>
				<p class="notater-message" role="status"><?php esc_html_e( 'Dine abonnementer er gemt.', 'notater' ); ?></p>
			<?php endif; ?>
			<form class="notater-subscriptions" method="post" action="<?php echo esc_url( $this->board_url() ); ?>">
				<p><?php esc_html_e( 'Vælg de automatiske notater, du vil se på tavlen.', 'notater' ); ?></p>
				<fieldset>
					<legend><?php esc_html_e( 'Dagens vejr fra DMI', 'notater' ); ?></legend>
					<label><input type="checkbox" name="notater_show_weather_bagsvaerd" value="1" <?php checked( $bagsvaerd ); ?> /> <?php esc_html_e( 'Bagsværd', 'notater' ); ?></label>
					<label><input type="checkbox" name="notater_show_weather_marielyst" value="1" <?php checked( $marielyst ); ?> /> <?php esc_html_e( 'Marielyst på Falster', 'notater' ); ?></label>
				</fieldset>
				<fieldset>
					<legend><?php esc_html_e( 'Fodboldklubber', 'notater' ); ?></legend>
					<?php foreach ( Notater_Football::clubs() as $club ) : ?>
						<label><input type="checkbox" name="<?php echo esc_attr( $club['meta'] ); ?>" value="1" <?php checked( '1' === get_user_meta( $user_id, $club['meta'], true ) ); ?> /> <?php echo esc_html( $club['name'] ); ?></label>
					<?php endforeach; ?>
					<p><?php esc_html_e( 'Næste kamp, seneste resultater og Premier League-tabellen. Kilde: ESPN.', 'notater' ); ?></p>
				</fieldset>
				<fieldset>
					<legend><?php esc_html_e( 'Andet', 'notater' ); ?></legend>
					<label><input type="checkbox" name="notater_show_savings_tip" value="1" <?php checked( $savings_tip ); ?> /> <?php esc_html_e( 'Dagens sparetip', 'notater' ); ?></label>
					<label><input type="checkbox" name="notater_show_biathlon" value="1" <?php checked( '1' === get_user_meta( $user_id, self::BIATHLON_META_KEY, true ) ); ?> /> <?php esc_html_e( 'Skiskydning: nedtælling til næste konkurrence', 'notater' ); ?></label>
					<?php if ( $this->can_subscribe_to_countdown() ) : ?>
						<label><input type="checkbox" name="notater_show_holiday_countdown" value="1" <?php checked( pc_has_note_subscription( 'holiday_countdown' ) ); ?> /> <?php esc_html_e( 'Nedtælling til ferie', 'notater' ); ?></label>
						<p><?php esc_html_e( 'Nedtællingen bruger næste begivenhed med “ferie” i titlen i din kalender.', 'notater' ); ?></p>
					<?php endif; ?>
				</fieldset>
				<?php if ( $this->can_subscribe_to_countdown() && function_exists( 'pc_get_note_preference' ) ) : ?>
					<?php $period = pc_get_note_preference( 'calendar_period' ); ?>
					<fieldset>
						<legend><?php esc_html_e( 'Kalenderopslag på tavlen', 'notater' ); ?></legend>
						<?php foreach ( self::calendar_periods() as $value => $label ) : ?>
							<label><input type="radio" name="notater_calendar_period" value="<?php echo esc_attr( $value ); ?>" <?php checked( isset( self::calendar_periods()[ $period ] ) ? $period === $value : '1w' === $value ); ?> /> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
					</fieldset>
				<?php endif; ?>
				<input type="hidden" name="notater_subscription_action" value="save_subscriptions" />
				<input type="hidden" name="notater_subscription_return_url" value="<?php echo esc_url( add_query_arg( 'notater_view', 'settings', $this->board_url() ) ); ?>" />
				<?php wp_nonce_field( 'notater_subscriptions_' . $user_id, 'notater_subscription_nonce' ); ?>
				<button type="submit"><?php esc_html_e( 'Gem abonnementer', 'notater' ); ?></button>
			</form>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Supplies all subscribed notes that Notater generates itself.
	 *
	 * @return array<int, array{id: string, title: string, content: string}>|WP_Error
	 */
	public function subscription_notes(): array|WP_Error {
		$notes = $this->weather_note();
		if ( is_wp_error( $notes ) ) {
			return $notes;
		}
		$user_id = pc_get_local_access_user_id();
		if ( $user_id && pc_local_user_can_access( self::ACCESS_KEY ) && '1' === get_user_meta( $user_id, self::SAVINGS_TIP_META_KEY, true ) ) {
			$notes[] = $this->savings_tip_note();
		}
		if ( $user_id && pc_local_user_can_access( self::ACCESS_KEY ) && '1' === get_user_meta( $user_id, self::BIATHLON_META_KEY, true ) ) {
			$race = $this->biathlon_note( new DateTimeImmutable( 'now', wp_timezone() ) );
			if ( null !== $race ) {
				$notes[] = $race;
			}
		}
		if ( $user_id && pc_local_user_can_access( self::ACCESS_KEY ) ) {
			$notes = array_merge( $notes, Notater_Football::notes( $user_id ) );
		}
		return $notes;
	}

	/**
	 * Counts down to the next race. Returns null when the listed season is over.
	 *
	 * @return array{id: string, title: string, content: string}|null
	 */
	public function biathlon_note( DateTimeImmutable $now ): ?array {
		$zone = new DateTimeZone( 'Europe/Copenhagen' );
		$schedule = require __DIR__ . '/biathlon-schedule.php';
		foreach ( $schedule as list( $time, $venue ) ) {
			$start = new DateTimeImmutable( $time, $zone );
			if ( $start <= $now ) {
				continue;
			}
			$days = (int) $now->setTimezone( $zone )->setTime( 0, 0 )->diff( $start->setTime( 0, 0 ) )->days;
			if ( 0 === $days ) {
				$countdown = __( 'skiskydning i dag', 'notater' );
			} elseif ( 1 === $days ) {
				$countdown = __( 'skiskydning i morgen', 'notater' );
			} else {
				$countdown = sprintf( __( '%d dage til skiskydning', 'notater' ), $days );
			}
			return array(
				'id'      => 'biathlon-next',
				'title'   => $start->format( 'j/n' ) . ' - ' . $countdown,
				'content' => $this->biathlon_programme( $schedule, $venue, $start->format( 'o-W' ), $zone ),
			);
		}
		return null;
	}

	/**
	 * Lists every race at the venue in that week, grouped by day. The World Championships span two weeks.
	 *
	 * @param array<int, array{0: string, 1: string, 2: string}> $schedule All races.
	 */
	private function biathlon_programme( array $schedule, string $venue, string $week, DateTimeZone $zone ): string {
		$weekdays = array( 1 => 'Mandag', 'Tirsdag', 'Onsdag', 'Torsdag', 'Fredag', 'Lørdag', 'Søndag' );
		$lines = array( $venue );
		$day = '';
		foreach ( $schedule as list( $time, $race_venue, $race ) ) {
			$start = new DateTimeImmutable( $time, $zone );
			if ( $venue !== $race_venue || $week !== $start->format( 'o-W' ) ) {
				continue;
			}
			if ( $day !== $start->format( 'j/n' ) ) {
				$day = $start->format( 'j/n' );
				$lines[] = "\n" . $weekdays[ (int) $start->format( 'N' ) ] . ' ' . $day;
			}
			$lines[] = $start->format( 'H:i' ) . ' ' . $race;
		}
		$lines[] = "\n" . __( 'Tider kan ændres.', 'notater' );
		return implode( "\n", $lines );
	}

	/**
	 * A general tip which changes daily. The fixed id keeps the note where the user put it.
	 *
	 * @return array{id: string, title: string, content: string}
	 */
	private function savings_tip_note(): array {
		$tips = array(
			__( 'Skriv en indkøbsliste, og hold dig til den.', 'notater' ),
			__( 'Gennemgå dine abonnementer, og opsig dem, du ikke bruger.', 'notater' ),
			__( 'Sluk for standby med en stikdåse med afbryder.', 'notater' ),
			__( 'Vask ved 30 grader, når tøjet tillader det.', 'notater' ),
			__( 'Kig i køleskabet, før du handler, så du ikke køber dobbelt.', 'notater' ),
			__( 'Vent et døgn, før du køber noget større, du ikke havde planlagt.', 'notater' ),
			__( 'Sammenlign kilopriser og ikke kun pakkepriser.', 'notater' ),
			__( 'Frys rester ned i stedet for at smide dem ud.', 'notater' ),
			__( 'Skru en grad ned for varmen. Det kan mærkes på regningen.', 'notater' ),
			__( 'Tag kortere brusebade.', 'notater' ),
			__( 'Start først vaske- og opvaskemaskinen, når den er fyldt.', 'notater' ),
			__( 'Tjek en gang om året, om din forsikring kan fås billigere.', 'notater' ),
			__( 'Sæt et fast beløb til side, lige når pengene går ind.', 'notater' ),
			__( 'Tør tøjet på snor i stedet for i tørretumbler.', 'notater' ),
			__( 'Planlæg ugens aftensmad, før du handler.', 'notater' ),
			__( 'Undgå at handle, når du er sulten.', 'notater' ),
			__( 'Prøv butikkens egne mærker. De er ofte billigere.', 'notater' ),
			__( 'Køb frugt og grønt, der er i sæson.', 'notater' ),
			__( 'Lav dobbelt portion, og gem den ene til en anden dag.', 'notater' ),
			__( 'Smør madpakke i stedet for at købe frokost ude.', 'notater' ),
			__( 'Tag kaffe eller te med hjemmefra.', 'notater' ),
			__( 'Fyld en vandflaske hjemme i stedet for at købe drikkevarer.', 'notater' ),
			__( 'Brug resterne, før du køber nyt ind.', 'notater' ),
			__( 'Se på datoen, og spis de varer først, der udløber først.', 'notater' ),
			__( 'Læg låg på gryden, når du koger vand.', 'notater' ),
			__( 'Kog kun den mængde vand, du skal bruge.', 'notater' ),
			__( 'Afrim fryseren, når der er kommet is i den.', 'notater' ),
			__( 'Sæt køleskabet til 5 grader og fryseren til minus 18.', 'notater' ),
			__( 'Skift til LED-pærer, når de gamle går i stykker.', 'notater' ),
			__( 'Sluk lyset, når du forlader rummet.', 'notater' ),
			__( 'Luft ud med gennemtræk i kort tid i stedet for at have vinduet på klem.', 'notater' ),
			__( 'Træk gardinerne for om aftenen for at holde på varmen.', 'notater' ),
			__( 'Stil ikke møbler foran radiatoren.', 'notater' ),
			__( 'Få repareret en dryppende vandhane eller et løbende toilet.', 'notater' ),
			__( 'Rens filteret i tørretumbleren efter hver brug.', 'notater' ),
			__( 'Dosér vaskemidlet efter pakkens anvisning, ikke på slump.', 'notater' ),
			__( 'Tag cyklen eller gå på de korte ture.', 'notater' ),
			__( 'Tjek dæktrykket. Korrekt tryk giver længere på literen eller opladningen.', 'notater' ),
			__( 'Saml dine ærinder på én køretur.', 'notater' ),
			__( 'Lån bøger og film på biblioteket.', 'notater' ),
			__( 'Kig efter brugt, før du køber nyt.', 'notater' ),
			__( 'Lån eller lej værktøj, du kun skal bruge én gang.', 'notater' ),
			__( 'Sælg eller byt de ting, du ikke længere bruger.', 'notater' ),
			__( 'Reparer tøj og ting, før du skifter dem ud.', 'notater' ),
			__( 'Frameld reklamemails, der frister dig til at købe.', 'notater' ),
			__( 'Tilmeld faste regninger til automatisk betaling, så du undgår rykkergebyrer.', 'notater' ),
			__( 'Læg et budget for måneden, og følg op på det.', 'notater' ),
			__( 'Betal dyr gæld af først.', 'notater' ),
			__( 'Sæt lidt til side hver måned til uforudsete udgifter.', 'notater' ),
			__( 'Køb julegaver og fødselsdagsgaver i god tid.', 'notater' ),
		);
		return array(
			'id'      => 'savings-tip',
			'title'   => __( 'Dagens sparetip', 'notater' ),
			'content' => $tips[ (int) wp_date( 'z', time(), wp_timezone() ) % count( $tips ) ],
		);
	}

	/**
	 * @return array<string, array{name: string, lat: string, lon: string}>
	 */
	private function weather_locations(): array {
		return array(
			'bagsvaerd' => array( 'name' => __( 'Bagsværd', 'notater' ), 'lat' => '55.765314', 'lon' => '12.457244' ),
			'marielyst' => array( 'name' => __( 'Marielyst på Falster', 'notater' ), 'lat' => '54.697780', 'lon' => '11.956670' ),
		);
	}

	/**
	 * Supplies zero, one or two live weather notes for the local user.
	 *
	 * @return array<int, array{id: string, title: string, content: string}>|WP_Error
	 */
	public function weather_note(): array|WP_Error {
		$user_id = pc_get_local_access_user_id();
		if ( ! $user_id || ! pc_local_user_can_access( self::ACCESS_KEY ) ) {
			return array();
		}
		$enabled = array();
		foreach ( $this->weather_locations() as $slug => $location ) {
			$meta_key = 'bagsvaerd' === $slug ? self::WEATHER_BAGSVAERD_META_KEY : self::WEATHER_MARIELYST_META_KEY;
			if ( '1' === get_user_meta( $user_id, $meta_key, true ) ) {
				$enabled[ $slug ] = $location;
			}
		}
		if ( empty( $enabled ) && '1' === get_user_meta( $user_id, self::WEATHER_LEGACY_META_KEY, true ) ) {
			$enabled['bagsvaerd'] = $this->weather_locations()['bagsvaerd'];
		}
		if ( empty( $enabled ) ) {
			return array();
		}
		$today_key = wp_date( 'Y-m-d', time(), wp_timezone() );
		$notes = array();
		foreach ( $enabled as $slug => $location ) {
			$cached = get_transient( 'notater_dmi_weather_v3_' . $slug . '_' . $today_key );
			if ( is_array( $cached ) ) {
				$notes[] = $cached;
				continue;
			}
			$start = DateTimeImmutable::createFromFormat( '!Y-m-d', $today_key, wp_timezone() );
			if ( ! $start ) {
				return new WP_Error( 'notater_weather_date', __( 'Dagens vejr kunne ikke beregnes.', 'notater' ), 500 );
			}
			$end = $start->modify( '+1 day' );
			$url = add_query_arg(
				array(
					'coords'         => 'POINT(' . $location['lon'] . ' ' . $location['lat'] . ')',
					'crs'            => 'crs84',
					'parameter-name' => 'temperature-2m,fraction-of-cloud-cover,rain-precipitation-rate,gust-wind-speed-10m,precipitation-type',
					'datetime'       => $start->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' ) . '/' . $end->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' ),
				),
				'https://opendataapi.dmi.dk/v1/forecastedr/collections/harmonie_dini_sf/position'
			);
			$response = wp_safe_remote_request( $url, array( 'timeout' => 15, 'redirection' => 0, 'limit_response_size' => 4194304 ) );
			$data = ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ? json_decode( wp_remote_retrieve_body( $response ), true ) : null;
			$ranges = isset( $data['ranges'] ) && is_array( $data['ranges'] ) ? $data['ranges'] : array();
			$temperatures = isset( $ranges['temperature-2m']['values'] ) && is_array( $ranges['temperature-2m']['values'] ) ? array_values( array_filter( $ranges['temperature-2m']['values'], 'is_numeric' ) ) : array();
			if ( empty( $temperatures ) ) {
				// An error result would hide every live note on the board, so report it on this note instead.
				$note = array(
					'id'      => 'weather-' . $slug . '-' . $today_key,
					'title'   => sprintf( __( '%1$s – dagens vejr', 'notater' ), $location['name'] ),
					'content' => __( 'Vejret kunne ikke hentes fra DMI lige nu. Prøv igen om lidt.', 'notater' ),
				);
				set_transient( 'notater_dmi_weather_v3_' . $slug . '_' . $today_key, $note, 2 * MINUTE_IN_SECONDS );
				$notes[] = $note;
				continue;
			}
			$min_c = (int) round( min( $temperatures ) - 273.15 );
			$max_c = (int) round( max( $temperatures ) - 273.15 );
			$cloud_values = isset( $ranges['fraction-of-cloud-cover']['values'] ) && is_array( $ranges['fraction-of-cloud-cover']['values'] ) ? array_values( array_filter( $ranges['fraction-of-cloud-cover']['values'], 'is_numeric' ) ) : array();
			$rain_values = isset( $ranges['rain-precipitation-rate']['values'] ) && is_array( $ranges['rain-precipitation-rate']['values'] ) ? array_values( array_filter( $ranges['rain-precipitation-rate']['values'], 'is_numeric' ) ) : array();
			$gust_values = isset( $ranges['gust-wind-speed-10m']['values'] ) && is_array( $ranges['gust-wind-speed-10m']['values'] ) ? array_values( array_filter( $ranges['gust-wind-speed-10m']['values'], 'is_numeric' ) ) : array();
			$content = sprintf( __( 'Temperatur: %1$s til %2$s °C', 'notater' ), $min_c, $max_c );
			if ( ! empty( $cloud_values ) ) {
				$cloud = (int) round( max( $cloud_values ) * 100 );
				$content .= "\n" . sprintf( __( 'Mest skyet: %d%%', 'notater' ), min( 100, max( 0, $cloud ) ) );
			}
			if ( ! empty( $rain_values ) ) {
				// DMI reports kg/m²/s, which is mm per second.
				$content .= "\n" . sprintf( __( 'Maks. regn: %.1f mm/t', 'notater' ), max( $rain_values ) * HOUR_IN_SECONDS );
			}
			if ( ! empty( $gust_values ) ) {
				$content .= "\n" . sprintf( __( 'Vindstød op til: %.1f m/s', 'notater' ), max( $gust_values ) );
			}
			$content .= "\n" . sprintf( __( 'Sted: %s', 'notater' ), $location['name'] ) . "\n" . __( 'Kilde: DMI HARMONIE', 'notater' );
			$note = array(
				'id'      => 'weather-' . $slug . '-' . $today_key,
				'title'   => sprintf( __( '%1$s – dagens vejr', 'notater' ), $location['name'] ),
				'content' => $content,
			);
			set_transient( 'notater_dmi_weather_v3_' . $slug . '_' . $today_key, $note, 30 * MINUTE_IN_SECONDS );
			$notes[] = $note;
		}
		return $notes;
	}

	public function disable_cache(): void {
		$post = get_queried_object();
		if ( ! is_admin() && $post instanceof WP_Post && ( has_shortcode( $post->post_content, 'notater_board' ) || has_shortcode( $post->post_content, 'plugin_controller_apps' ) ) ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			nocache_headers();
			header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
			header( 'Vary: Cookie', false );
		}
	}

	/**
	 * @return array<string, array<string, mixed>>|WP_Error
	 */
	private function live_notes(): array|WP_Error {
		if ( ! function_exists( 'pc_get_live_notes' ) ) {
			return array();
		}
		$result = pc_get_live_notes();
		if ( ! empty( $result['errors'] ) ) {
			return new WP_Error( 'notater_live_source', implode( ' ', $result['errors'] ), 503 );
		}
		return $result['notes'];
	}

	/**
	 * @param array<int, string> $keys Keys available to the current user.
	 * @return array<string, array<string, mixed>>|WP_Error
	 */
	private function live_positions( array $keys, bool $lock = false ): array|WP_Error {
		if ( empty( $keys ) ) {
			return array();
		}
		global $wpdb;
		$table = self::live_table();
		$placeholders = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
		$sql = "SELECT note_key, position_x, position_y, layer_order FROM `$table` WHERE note_key IN ($placeholders)" . ( $lock ? ' FOR UPDATE' : '' );
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$keys ), ARRAY_A );
		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			return new WP_Error( 'notater_live_storage', __( 'Kalendernotaternes placeringer kunne ikke hentes.', 'notater' ), 500 );
		}
		$positions = array();
		foreach ( $rows as $row ) {
			$positions[ $row['note_key'] ] = $row;
		}
		return $positions;
	}

	private static function retention_cutoff(): string {
		return gmdate( 'Y-m-d H:i:s', time() - self::RETENTION_SECONDS );
	}

	public static function schedule_cleanup(): void {
		if ( self::DB_VERSION === get_option( 'notater_db_version' ) && ! wp_next_scheduled( 'notater_cleanup_expired' ) ) {
			$scheduled = wp_schedule_event( time(), 'daily', 'notater_cleanup_expired', array(), true );
			if ( is_wp_error( $scheduled ) ) {
				error_log( 'Notater: Kunne ikke planlægge oprydning i skraldespanden.' );
			}
		}
	}

	public static function cleanup_expired(): bool {
		global $wpdb;
		$table = self::table();
		$result = $wpdb->query( $wpdb->prepare( "DELETE FROM `$table` WHERE deleted_at IS NOT NULL AND deleted_at <= %s", self::retention_cutoff() ) );
		if ( false === $result ) {
			error_log( 'Notater: Kunne ikke rydde op i skraldespanden.' );
			return false;
		}
		return true;
	}

	public static function unschedule_cleanup(): void {
		$result = wp_clear_scheduled_hook( 'notater_cleanup_expired', array(), true );
		if ( is_wp_error( $result ) ) {
			error_log( 'Notater: Kunne ikke fjerne planlagt oprydning i skraldespanden.' );
		}
	}

	public function pwa_notice(): void {
		if ( current_user_can( 'manage_options' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Notater kunne ikke aktivere app-installation. Kontrollér eller opdatér Plugin Controller.', 'notater' ) . '</p></div>';
		}
	}

	public function database_notice(): void {
		if ( current_user_can( 'manage_options' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Notaters database kunne ikke opdateres. Kontrollér databaseadgangen, og prøv igen.', 'notater' ) . '</p></div>';
		}
	}

	public function handle_submission(): void {
		if ( wp_doing_ajax() || ! isset( $_SERVER['REQUEST_METHOD'], $_POST['notater_action'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] || ! is_string( $_POST['notater_action'] ) || 'add_note' !== wp_unslash( $_POST['notater_action'] ) ) {
			return;
		}

		$result = $this->create_note();
		if ( is_wp_error( $result ) ) {
			$status = $result->get_error_data();
			if ( 403 === $status ) {
				wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => $status ) );
			}
			$this->error = $result->get_error_message();
			return;
		}

		$return_url = isset( $_POST['notater_return_url'] ) && is_string( $_POST['notater_return_url'] )
			? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['notater_return_url'] ) ), home_url( '/' ) )
			: home_url( '/' );
		wp_safe_redirect( add_query_arg( 'notater_status', 'saved', $return_url ) );
		exit;
	}

	public function handle_ajax_submission(): void {
		$result = $this->create_note();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), $result->get_error_data() );
		}
		wp_send_json_success( array( 'html' => $this->render_note( $result ) ) );
	}

	public function handle_ajax_delete(): void {
		$result = $this->delete_note();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), $result->get_error_data() );
		}
		wp_send_json_success( array() );
	}

	public function handle_ajax_move(): void {
		$result = $this->move_notes();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message(), 'code' => $result->get_error_code() ), $result->get_error_data() );
		}
		wp_send_json_success( array() );
	}

	private function rollback_move( WP_Error $error ): WP_Error {
		global $wpdb;
		if ( false === $wpdb->query( 'ROLLBACK' ) ) {
			return new WP_Error( 'notater_move_uncertain', __( 'Placeringen kunne ikke bekræftes. Genindlæs tavlen for at kontrollere den.', 'notater' ), 500 );
		}
		return $error;
	}

	private function move_notes(): bool|WP_Error {
		$user_id = pc_get_local_access_user_id();
		if ( ! $user_id || ! pc_local_user_can_access( self::ACCESS_KEY ) ) {
			return new WP_Error( 'notater_access', __( 'Du har ikke adgang til Notater.', 'notater' ), 403 );
		}
		$nonce = isset( $_POST['notater_move_nonce'] ) && is_string( $_POST['notater_move_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['notater_move_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'notater_move_' . $user_id ) ) {
			return new WP_Error( 'notater_nonce', __( 'Sikkerhedstjekket fejlede. Genindlæs siden, og prøv igen.', 'notater' ), 403 );
		}
		$raw = isset( $_POST['notater_positions'] ) && is_string( $_POST['notater_positions'] ) ? wp_unslash( $_POST['notater_positions'] ) : '';
		$items = json_decode( $raw, true );
		if ( ! is_array( $items ) || empty( $items ) ) {
			return new WP_Error( 'notater_invalid_position', __( 'Ugyldig placering.', 'notater' ), 400 );
		}
		$positions = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['id'] ) || ! is_string( $item['id'] ) || ( ! preg_match( '/^e[a-f0-9]{64}$/D', $item['id'] ) && ( ! ctype_digit( $item['id'] ) || (int) $item['id'] <= 0 || (string) (int) $item['id'] !== $item['id'] ) ) ) {
				return new WP_Error( 'notater_invalid_position', __( 'Ugyldig placering.', 'notater' ), 400 );
			}
			foreach ( array( 'old_x', 'old_y', 'x', 'y' ) as $key ) {
				if ( ! array_key_exists( $key, $item ) || ( null !== $item[ $key ] && ( ! is_int( $item[ $key ] ) || $item[ $key ] < 0 || $item[ $key ] > 10000 ) ) ) {
					return new WP_Error( 'notater_invalid_position', __( 'Ugyldig placering.', 'notater' ), 400 );
				}
			}
			foreach ( array( 'old_layer', 'layer' ) as $key ) {
				if ( ! isset( $item[ $key ] ) || ! is_int( $item[ $key ] ) || $item[ $key ] < 0 || $item[ $key ] > 2147483646 ) {
					return new WP_Error( 'notater_invalid_position', __( 'Ugyldig placering.', 'notater' ), 400 );
				}
			}
			if ( ( null === $item['old_x'] ) !== ( null === $item['old_y'] ) || ( null === $item['x'] ) !== ( null === $item['y'] ) || ( null !== $item['old_x'] && null === $item['x'] ) || isset( $positions[ $item['id'] ] ) ) {
				return new WP_Error( 'notater_invalid_position', __( 'Ugyldig placering.', 'notater' ), 400 );
			}
			$positions[ $item['id'] ] = $item;
		}
		$live_notes = $this->live_notes();
		if ( is_wp_error( $live_notes ) ) {
			return $live_notes;
		}
		global $wpdb;
		$table = self::table();
		$status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS WHERE Name = %s', $table ), ARRAY_A );
		if ( ! is_array( $status ) || ! isset( $status['Engine'] ) || ! in_array( strtoupper( $status['Engine'] ), array( 'INNODB', 'XTRADB' ), true ) ) {
			return new WP_Error( 'notater_move_storage', __( 'Databasen understøtter ikke sikker flytning af flere notater.', 'notater' ), 500 );
		}
		if ( ! empty( $live_notes ) ) {
			$status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS WHERE Name = %s', self::live_table() ), ARRAY_A );
			if ( ! is_array( $status ) || ! isset( $status['Engine'] ) || ! in_array( strtoupper( $status['Engine'] ), array( 'INNODB', 'XTRADB' ), true ) ) {
				return new WP_Error( 'notater_move_storage', __( 'Databasen understøtter ikke sikker flytning af flere notater.', 'notater' ), 500 );
			}
		}
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return new WP_Error( 'notater_move_failed', __( 'Placeringen kunne ikke gemmes. Prøv igen.', 'notater' ), 500 );
		}
		$notes = $wpdb->get_results( "SELECT id, position_x, position_y, layer_order FROM `$table` WHERE deleted_at IS NULL FOR UPDATE", ARRAY_A );
		if ( '' !== $wpdb->last_error || ! is_array( $notes ) ) {
			return $this->rollback_move( new WP_Error( 'notater_move_failed', __( 'Placeringen kunne ikke kontrolleres. Prøv igen.', 'notater' ), 500 ) );
		}
		$conflict = new WP_Error( 'notater_move_conflict', __( 'Tavlen er ændret af en anden bruger. Genindlæs siden, og prøv igen.', 'notater' ), 409 );
		if ( ! empty( $live_notes ) ) {
			$live_table = self::live_table();
			// Serialize layouts even when no saved or live position rows exist yet.
			$locked = $wpdb->query( "INSERT INTO `$live_table` (note_key, position_x, position_y, layer_order) VALUES ('__notater_layout_lock__', NULL, NULL, 0) ON DUPLICATE KEY UPDATE note_key = note_key" );
			if ( false === $locked ) {
				return $this->rollback_move( new WP_Error( 'notater_move_failed', __( 'Placeringen kunne ikke kontrolleres. Prøv igen.', 'notater' ), 500 ) );
			}
		}
		$live_positions = $this->live_positions( array_keys( $live_notes ), true );
		if ( is_wp_error( $live_positions ) ) {
			return $this->rollback_move( $live_positions );
		}
		if ( count( $notes ) + count( $live_notes ) !== count( $positions ) ) {
			return $this->rollback_move( $conflict );
		}
		foreach ( $notes as $note ) {
			$id = (string) $note['id'];
			$old_x = null === $note['position_x'] ? null : (int) $note['position_x'];
			$old_y = null === $note['position_y'] ? null : (int) $note['position_y'];
			if ( ! isset( $positions[ $id ] ) || $positions[ $id ]['old_x'] !== $old_x || $positions[ $id ]['old_y'] !== $old_y || $positions[ $id ]['old_layer'] !== (int) $note['layer_order'] ) {
				return $this->rollback_move( $conflict );
			}
		}
		foreach ( $live_notes as $key => $note ) {
			$id = 'e' . $key;
			$saved = $live_positions[ $key ] ?? array( 'position_x' => null, 'position_y' => null, 'layer_order' => 0 );
			$old_x = null === $saved['position_x'] ? null : (int) $saved['position_x'];
			$old_y = null === $saved['position_y'] ? null : (int) $saved['position_y'];
			if ( ! isset( $positions[ $id ] ) || $positions[ $id ]['old_x'] !== $old_x || $positions[ $id ]['old_y'] !== $old_y || $positions[ $id ]['old_layer'] !== (int) $saved['layer_order'] ) {
				return $this->rollback_move( $conflict );
			}
		}
		foreach ( $positions as $id => $position ) {
			if ( $position['x'] === $position['old_x'] && $position['y'] === $position['old_y'] && $position['layer'] === $position['old_layer'] ) {
				continue;
			}
			if ( str_starts_with( (string) $id, 'e' ) ) {
				$key = substr( (string) $id, 1 );
				$live_table = self::live_table();
				if ( isset( $live_positions[ $key ] ) ) {
					if ( null === $position['x'] ) {
						$updated = $wpdb->query( $wpdb->prepare( "UPDATE `$live_table` SET layer_order = %d WHERE note_key = %s", $position['layer'], $key ) );
					} else {
						$updated = $wpdb->query( $wpdb->prepare( "UPDATE `$live_table` SET position_x = %d, position_y = %d, layer_order = %d WHERE note_key = %s", $position['x'], $position['y'], $position['layer'], $key ) );
					}
				} else {
					$updated = $wpdb->insert(
						$live_table,
						array( 'note_key' => $key, 'position_x' => $position['x'], 'position_y' => $position['y'], 'layer_order' => $position['layer'] ),
						array( '%s', '%d', '%d', '%d' )
					);
				}
				if ( false === $updated || 0 === $updated ) {
					return $this->rollback_move( new WP_Error( 'notater_move_failed', __( 'Placeringen kunne ikke gemmes. Prøv igen.', 'notater' ), 500 ) );
				}
				continue;
			}
			if ( null === $position['x'] ) {
				$updated = $wpdb->query( $wpdb->prepare( "UPDATE `$table` SET layer_order = %d WHERE id = %d AND deleted_at IS NULL", $position['layer'], (int) $id ) );
			} else {
				$updated = $wpdb->query( $wpdb->prepare( "UPDATE `$table` SET position_x = %d, position_y = %d, layer_order = %d WHERE id = %d AND deleted_at IS NULL", $position['x'], $position['y'], $position['layer'], (int) $id ) );
			}
			if ( false === $updated || 0 === $updated ) {
				return $this->rollback_move( new WP_Error( 'notater_move_failed', __( 'Placeringen kunne ikke gemmes. Prøv igen.', 'notater' ), 500 ) );
			}
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			return new WP_Error( 'notater_move_uncertain', __( 'Placeringen kunne ikke bekræftes. Genindlæs tavlen for at kontrollere den.', 'notater' ), 500 );
		}
		return true;
	}

	private function delete_note(): bool|WP_Error {
		$user_id = pc_get_local_access_user_id();
		if ( ! $user_id || ! pc_local_user_can_access( self::ACCESS_KEY ) ) {
			return new WP_Error( 'notater_access', __( 'Du har ikke adgang til Notater.', 'notater' ), 403 );
		}
		$nonce = isset( $_POST['notater_delete_nonce'] ) && is_string( $_POST['notater_delete_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['notater_delete_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'notater_delete_' . $user_id ) ) {
			return new WP_Error( 'notater_nonce', __( 'Sikkerhedstjekket fejlede. Genindlæs siden, og prøv igen.', 'notater' ), 403 );
		}
		$id = isset( $_POST['notater_id'] ) && is_string( $_POST['notater_id'] ) ? wp_unslash( $_POST['notater_id'] ) : '';
		if ( ! ctype_digit( $id ) || (int) $id <= 0 ) {
			return new WP_Error( 'notater_invalid_id', __( 'Ugyldigt notat.', 'notater' ), 400 );
		}
		global $wpdb;
		$table = self::table();
		$deleted = $wpdb->query( $wpdb->prepare( "UPDATE `$table` SET deleted_at = %s WHERE id = %d AND deleted_at IS NULL AND (is_locked = 0 OR user_id = %d)", gmdate( 'Y-m-d H:i:s' ), (int) $id, $user_id ) );
		if ( false === $deleted ) {
			return new WP_Error( 'notater_delete_failed', __( 'Notatet kunne ikke slettes. Prøv igen.', 'notater' ), 500 );
		}
		if ( 0 === $deleted ) {
			return new WP_Error( 'notater_delete_denied', __( 'Notatet findes ikke længere, eller du har ikke lov til at slette det.', 'notater' ), 403 );
		}
		return true;
	}

	private function trash_user(): int|WP_Error {
		$user_id = pc_get_local_access_user_id();
		if ( ! $user_id || ! pc_local_user_can_access( self::ACCESS_KEY ) ) {
			return new WP_Error( 'notater_access', __( 'Du har ikke adgang til Notater.', 'notater' ), 403 );
		}
		$nonce = isset( $_POST['notater_trash_nonce'] ) && is_string( $_POST['notater_trash_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['notater_trash_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'notater_trash_' . $user_id ) ) {
			return new WP_Error( 'notater_nonce', __( 'Sikkerhedstjekket fejlede. Genindlæs siden, og prøv igen.', 'notater' ), 403 );
		}
		return $user_id;
	}

	public function handle_ajax_trash(): void {
		$user_id = $this->trash_user();
		if ( is_wp_error( $user_id ) ) {
			wp_send_json_error( array( 'message' => $user_id->get_error_message() ), $user_id->get_error_data() );
		}
		if ( ! self::cleanup_expired() ) {
			wp_send_json_error( array( 'message' => __( 'Skraldespanden kunne ikke ryddes op. Prøv igen senere.', 'notater' ) ), 500 );
		}
		global $wpdb;
		$table = self::table();
		$notes = $wpdb->get_results( $wpdb->prepare( "SELECT id, user_id, title, is_locked, deleted_at FROM `$table` WHERE deleted_at > %s ORDER BY deleted_at DESC, id DESC", self::retention_cutoff() ), ARRAY_A );
		if ( '' !== $wpdb->last_error || ! is_array( $notes ) ) {
			wp_send_json_error( array( 'message' => __( 'Skraldespanden kunne ikke hentes. Prøv igen senere.', 'notater' ) ), 500 );
		}
		$items = array();
		foreach ( $notes as $note ) {
			$items[] = array(
				'id'          => (int) $note['id'],
				'title'       => '' !== $note['title'] ? $note['title'] : __( 'Ældre notat', 'notater' ),
				'can_restore' => 0 === (int) $note['is_locked'] || (int) $note['user_id'] === $user_id,
			);
		}
		wp_send_json_success( array( 'notes' => $items ) );
	}

	public function handle_ajax_restore(): void {
		$user_id = $this->trash_user();
		if ( is_wp_error( $user_id ) ) {
			wp_send_json_error( array( 'message' => $user_id->get_error_message() ), $user_id->get_error_data() );
		}
		$id = isset( $_POST['notater_id'] ) && is_string( $_POST['notater_id'] ) ? wp_unslash( $_POST['notater_id'] ) : '';
		if ( ! ctype_digit( $id ) || (int) $id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Ugyldigt notat.', 'notater' ) ), 400 );
		}
		global $wpdb;
		$table = self::table();
		$restored = $wpdb->query( $wpdb->prepare( "UPDATE `$table` SET deleted_at = NULL WHERE id = %d AND deleted_at > %s AND (is_locked = 0 OR user_id = %d)", (int) $id, self::retention_cutoff(), $user_id ) );
		if ( false === $restored ) {
			wp_send_json_error( array( 'message' => __( 'Notatet kunne ikke gendannes. Prøv igen.', 'notater' ) ), 500 );
		}
		if ( 0 === $restored ) {
			wp_send_json_error( array( 'message' => __( 'Notatet er ikke længere i skraldespanden, eller du har ikke lov til at gendanne det.', 'notater' ) ), 403 );
		}
		wp_send_json_success( array() );
	}

	/**
	 * Validates and stores a note for the current local user.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	private function create_note(): array|WP_Error {
		$user_id = pc_get_local_access_user_id();
		if ( ! $user_id || ! pc_local_user_can_access( self::ACCESS_KEY ) ) {
			return new WP_Error( 'notater_access', __( 'Du har ikke adgang til Notater.', 'notater' ), 403 );
		}

		$nonce = isset( $_POST['notater_nonce'] ) && is_string( $_POST['notater_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['notater_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'notater_add_' . $user_id ) ) {
			return new WP_Error( 'notater_nonce', __( 'Sikkerhedstjekket fejlede. Genindlæs siden, og prøv igen.', 'notater' ), 403 );
		}

		$this->draft_title = isset( $_POST['notater_title'] ) && is_string( $_POST['notater_title'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['notater_title'] ) ) ) : '';
		$this->draft       = isset( $_POST['notater_content'] ) && is_string( $_POST['notater_content'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['notater_content'] ) ) ) : '';
		$this->draft_locked = isset( $_POST['notater_locked'] ) && is_string( $_POST['notater_locked'] ) && '1' === wp_unslash( $_POST['notater_locked'] );
		$title_length      = preg_match_all( '/./us', $this->draft_title );
		$length            = preg_match_all( '/./us', $this->draft );
		if ( '' === $this->draft_title || false === $title_length || $title_length > self::MAX_TITLE_LENGTH || false === $length || $length > self::MAX_LENGTH ) {
			return new WP_Error( 'notater_invalid', __( 'Skriv en overskrift på højst 120 tegn. Indholdet må højst have 1000 tegn.', 'notater' ), 400 );
		}

		global $wpdb;
		$inserted = $wpdb->insert(
			self::table(),
			array(
				'user_id'    => $user_id,
				'title'      => $this->draft_title,
				'content'    => $this->draft,
				'is_locked'  => $this->draft_locked ? 1 : 0,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%d', '%s' )
		);
		if ( false === $inserted ) {
			return new WP_Error( 'notater_save', __( 'Notatet kunne ikke gemmes. Prøv igen.', 'notater' ), 500 );
		}

		return array(
			'id'      => (int) $wpdb->insert_id,
			'user_id' => $user_id,
			'title'   => $this->draft_title,
			'content' => $this->draft,
			'is_locked' => $this->draft_locked ? 1 : 0,
		);
	}

	/**
	 * Selects the higher-contrast black or white text for a six-digit sRGB color.
	 */
	private static function note_foreground( string $color ): string {
		$channels = array();
		foreach ( array( 1, 3, 5 ) as $offset ) {
			$channel = hexdec( substr( $color, $offset, 2 ) ) / 255;
			$channels[] = $channel <= 0.04045 ? $channel / 12.92 : ( ( $channel + 0.055 ) / 1.055 ) ** 2.4;
		}
		$luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
		return $luminance >= 0.1791287847 ? '#000000' : '#ffffff';
	}

	/**
	 * Renders one note for both the board and newly saved notes.
	 *
	 * @param array<string, mixed> $note Saved note.
	 * @return string
	 */
	private function render_note( array $note ): string {
		$note_title = '' !== $note['title'] ? $note['title'] : __( 'Ældre notat', 'notater' );
		$is_live    = ! empty( $note['is_live'] );
		$author     = $is_live ? false : get_userdata( (int) $note['user_id'] );
		$locked     = 1 === (int) $note['is_locked'];
		$can_delete = ! $is_live && ( ! $locked || (int) $note['user_id'] === pc_get_local_access_user_id() );
		$background = '';
		if ( $is_live && array_key_exists( 'background_color', $note ) ) {
			if ( is_string( $note['background_color'] ) && preg_match( '/^#[0-9a-f]{6}$/iD', $note['background_color'] ) ) {
				$background = $note['background_color'];
			} else {
				error_log( 'Notater: invalid live note background colour.' );
			}
		}
		$foreground = '' !== $background ? self::note_foreground( $background ) : '';
		ob_start();
		?>
		<article class="notater-note" data-notater-id="<?php echo esc_attr( (string) $note['id'] ); ?>"<?php if ( $is_live ) : ?> data-notater-live="1"<?php endif; ?><?php if ( $is_live && isset( $note['event_start'] ) && is_int( $note['event_start'] ) ) : ?> data-event-start="<?php echo esc_attr( (string) $note['event_start'] ); ?>"<?php endif; ?><?php if ( '' !== $background ) : ?> data-notater-foreground="<?php echo esc_attr( $foreground ); ?>"<?php endif; ?> data-layer="<?php echo esc_attr( (string) ( $note['layer_order'] ?? 0 ) ); ?>" style="--notater-note-layer: <?php echo esc_attr( (string) ( $note['layer_order'] ?? 0 ) ); ?>;<?php if ( '' !== $background ) : ?> background-color: <?php echo esc_attr( $background ); ?>; --notater-note-foreground: <?php echo esc_attr( $foreground ); ?>; --notater-accent: <?php echo esc_attr( $foreground ); ?>;<?php endif; ?>"<?php if ( isset( $note['position_x'], $note['position_y'] ) ) : ?> data-position-x="<?php echo esc_attr( (string) $note['position_x'] ); ?>" data-position-y="<?php echo esc_attr( (string) $note['position_y'] ); ?>"<?php endif; ?>>
			<span class="notater-magnet" aria-hidden="true"></span>
			<h3 class="notater-note__title"><?php echo esc_html( $note_title ); ?></h3>
			<?php if ( '' !== trim( $note['content'] ) ) : ?>
				<details class="notater-note__details">
					<summary><?php esc_html_e( 'Vis indhold', 'notater' ); ?></summary>
					<p class="notater-note__content"><?php echo esc_html( $note['content'] ); ?></p>
				</details>
			<?php endif; ?>
			<?php if ( $author ) : ?>
				<p class="notater-note__author"><?php echo esc_html( $author->display_name ); ?></p>
			<?php elseif ( $is_live ) : ?>
				<p class="notater-note__author"><?php echo esc_html( $note['source'] ); ?></p>
			<?php endif; ?>
			<?php if ( '' !== trim( $note['content'] ) ) : ?>
				<button type="button" class="notater-note__open" aria-label="<?php echo esc_attr( sprintf( __( 'Åbn notat: %s', 'notater' ), $note_title ) ); ?>" hidden><span><?php esc_html_e( 'Åbn notat', 'notater' ); ?></span></button>
			<?php endif; ?>
			<?php if ( $locked ) : ?>
				<span class="notater-note__lock" aria-label="<?php esc_attr_e( 'Kun opretteren kan slette notatet', 'notater' ); ?>">&#128274;</span>
			<?php endif; ?>
			<button type="button" class="notater-note__move" aria-label="<?php echo esc_attr( sprintf( __( 'Flyt notat på tavlen: %s', 'notater' ), $note_title ) ); ?>" aria-pressed="false" hidden><?php esc_html_e( 'Flyt på tavlen', 'notater' ); ?></button>
			<?php if ( $can_delete ) : ?>
				<button type="button" class="notater-note__drag" aria-label="<?php echo esc_attr( sprintf( __( 'Flyt notat til skraldespanden: %s', 'notater' ), $note_title ) ); ?>" hidden><?php esc_html_e( 'Flyt til skraldespanden', 'notater' ); ?></button>
				<form class="notater-note__delete" hidden>
					<input type="hidden" name="notater_action" value="delete_note" />
					<input type="hidden" name="notater_id" value="<?php echo esc_attr( (string) $note['id'] ); ?>" />
					<?php wp_nonce_field( 'notater_delete_' . pc_get_local_access_user_id(), 'notater_delete_nonce' ); ?>
				</form>
			<?php endif; ?>
		</article>
		<?php
		return (string) ob_get_clean();
	}

	public function render(): string {
		$user_id = pc_get_local_access_user_id();
		if ( ! $user_id ) {
			return pc_render_local_access_form();
		}
		if ( ! pc_local_user_can_access( self::ACCESS_KEY ) ) {
			return '<p>' . esc_html__( 'Du har ikke adgang til Notater.', 'notater' ) . '</p>';
		}

		wp_enqueue_style( 'notater-board', NOTATER_PLUGIN_URL . 'assets/css/notater.css', array(), NOTATER_VERSION );
		$view = isset( $_GET['notater_view'] ) && is_string( $_GET['notater_view'] ) ? sanitize_key( wp_unslash( $_GET['notater_view'] ) ) : '';
		if ( 'help' === $view ) {
			return $this->render_help();
		}
		if ( 'settings' === $view ) {
			return $this->render_subscriptions();
		}
		wp_enqueue_script( 'notater-board', NOTATER_PLUGIN_URL . 'assets/js/notater.js', array(), NOTATER_VERSION, true );

		global $wpdb;
		$table = self::table();
		$notes = $wpdb->get_results( "SELECT id, user_id, title, content, is_locked, position_x, position_y, layer_order FROM $table WHERE deleted_at IS NULL ORDER BY id DESC", ARRAY_A );
		$read_error = '' !== $wpdb->last_error || ! is_array( $notes );
		$live_error = '';
		$live_notes = $this->live_notes();
		if ( is_wp_error( $live_notes ) ) {
			$live_error = $live_notes->get_error_message();
			$live_notes = array();
		}
		$live_positions = $this->live_positions( array_keys( $live_notes ) );
		if ( is_wp_error( $live_positions ) ) {
			$live_error = $live_positions->get_error_message();
			$live_notes = array();
			$live_positions = array();
		}
		if ( ! $read_error ) {
			foreach ( $live_notes as $key => $note ) {
				$notes[] = array_merge(
					$note,
					$live_positions[ $key ] ?? array(),
					array( 'id' => 'e' . $key, 'user_id' => 0, 'is_locked' => 0, 'is_live' => true )
				);
			}
		}
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
		$return_url = remove_query_arg( 'notater_status', wp_validate_redirect( home_url( $request_uri ), home_url( '/' ) ) );
		$saved = isset( $_GET['notater_status'] ) && is_string( $_GET['notater_status'] ) && 'saved' === sanitize_key( wp_unslash( $_GET['notater_status'] ) );

		ob_start();
		?>
		<section class="notater-board" aria-labelledby="notater-title">
			<?php echo $this->render_menu(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Menu markup is escaped by Plugin Controller. ?>
			<header class="notater-header">
				<div>
					<p class="notater-eyebrow"><?php esc_html_e( 'Et lille sted til det vigtige', 'notater' ); ?></p>
					<h2 id="notater-title"><?php esc_html_e( 'Notater', 'notater' ); ?></h2>
				</div>
			</header>

			<?php if ( '' !== $this->error ) : ?>
				<p class="notater-message notater-message--error" role="alert"><?php echo esc_html( $this->error ); ?></p>
			<?php elseif ( $saved ) : ?>
				<p class="notater-message" role="status"><?php esc_html_e( 'Dit notat er sat på tavlen.', 'notater' ); ?></p>
			<?php endif; ?>
			<?php if ( '' !== $live_error ) : ?>
				<p class="notater-message notater-message--error" role="alert"><?php echo esc_html( $live_error ); ?></p>
			<?php endif; ?>

			<div class="notater-actions">
				<details class="notater-compose"<?php echo '' !== $this->error ? ' open' : ''; ?>>
					<summary><?php esc_html_e( '+ Skriv et notat', 'notater' ); ?></summary>
					<form class="notater-compose__form" method="post" action="<?php echo esc_url( $return_url ); ?>">
						<label for="notater-note-title"><?php esc_html_e( 'Overskrift', 'notater' ); ?></label>
						<input type="text" id="notater-note-title" name="notater_title" maxlength="120" value="<?php echo esc_attr( $this->draft_title ); ?>" required />
						<label for="notater-content"><?php esc_html_e( 'Indhold (valgfrit)', 'notater' ); ?></label>
						<textarea id="notater-content" name="notater_content" rows="5" maxlength="1000"><?php echo esc_textarea( $this->draft ); ?></textarea>
						<label class="notater-compose__lock"><input type="checkbox" name="notater_locked" value="1" <?php checked( $this->draft_locked ); ?> /> <?php esc_html_e( 'Lås: Kun jeg kan slette notatet', 'notater' ); ?></label>
						<p><?php esc_html_e( 'Alle med adgang til Notater kan se sedlen. Overskriften må højst have 120 tegn, og indholdet 1000 tegn.', 'notater' ); ?></p>
						<input type="hidden" name="notater_action" value="add_note" />
						<input type="hidden" name="notater_return_url" value="<?php echo esc_url( $return_url ); ?>" />
						<?php wp_nonce_field( 'notater_add_' . $user_id, 'notater_nonce' ); ?>
						<p class="notater-compose__error" role="alert" hidden></p>
						<button type="submit"><?php esc_html_e( 'Sæt på tavlen', 'notater' ); ?></button>
					</form>
				</details>

				<button type="button" class="notater-pack" hidden><?php esc_html_e( 'Ryk sedlerne sammen', 'notater' ); ?></button>
			</div>

			<p class="notater-live-status" role="status" aria-live="polite"></p>
			<span class="notater-move-announcement" role="status" aria-live="polite"></span>
			<div class="notater-surface">
				<?php if ( $read_error ) : ?>
					<p class="notater-empty" role="alert"><?php esc_html_e( 'Notaterne kunne ikke hentes. Prøv igen senere.', 'notater' ); ?></p>
				<?php else : ?>
					<?php if ( empty( $notes ) ) : ?>
						<p class="notater-empty"><?php esc_html_e( 'Her er plads til den første seddel.', 'notater' ); ?></p>
					<?php endif; ?>
					<div class="notater-notes">
						<?php foreach ( $notes as $note ) : ?>
							<?php echo $this->render_note( $note ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Note fields are escaped in render_note(). ?>
						<?php endforeach; ?>
					</div>
					<button type="button" class="notater-trash" aria-label="<?php esc_attr_e( 'Åbn skraldespanden, eller slip det valgte notat her', 'notater' ); ?>" hidden>
						<span aria-hidden="true">&#128465;</span>
						<span><?php esc_html_e( 'Træk hertil for at slette · Tryk for at gendanne', 'notater' ); ?></span>
					</button>
				<?php endif; ?>
			</div>
			<div class="notater-delete-settings" hidden
				data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
				data-move-nonce="<?php echo esc_attr( wp_create_nonce( 'notater_move_' . $user_id ) ); ?>"
				data-move-ready="<?php esc_attr_e( 'Brug piletasterne til at flytte notatet. Tryk Enter for at gemme eller Escape for at annullere.', 'notater' ); ?>"
				data-move-announcement="<?php esc_attr_e( 'Placeringen er gemt.', 'notater' ); ?>"
				data-move-uncertain="<?php esc_attr_e( 'Placeringen kunne ikke bekræftes. Genindlæs tavlen for at kontrollere den.', 'notater' ); ?>"
				data-move-no-space="<?php esc_attr_e( 'Der er ikke plads til at flytte notaterne uden for meget overlap.', 'notater' ); ?>"
				data-move-busy="<?php esc_attr_e( 'Vent, mens tavlen opdateres.', 'notater' ); ?>"
				data-delete-locked="<?php esc_attr_e( 'Kun opretteren kan slette dette notat.', 'notater' ); ?>"
				data-delete-live="<?php esc_attr_e( 'Automatiske notater kan ikke slettes fra tavlen.', 'notater' ); ?>"
				data-deleted="<?php esc_attr_e( 'Notatet er flyttet til skraldespanden og kan gendannes i 14 dage.', 'notater' ); ?>"
				data-lifted="<?php esc_attr_e( 'Notatet er løftet. Vælg skraldespanden for at slippe det, eller tryk Escape for at annullere.', 'notater' ); ?>"
				data-cancelled="<?php esc_attr_e( 'Flytning annulleret.', 'notater' ); ?>"
				data-empty="<?php esc_attr_e( 'Her er plads til den første seddel.', 'notater' ); ?>"
				data-uncertain="<?php esc_attr_e( 'Sletningen kunne ikke bekræftes. Genindlæs tavlen for at kontrollere notatet.', 'notater' ); ?>"></div>
			<dialog class="notater-trash-dialog"
				aria-label="<?php esc_attr_e( 'Skraldespand', 'notater' ); ?>"
				data-nonce="<?php echo esc_attr( wp_create_nonce( 'notater_trash_' . $user_id ) ); ?>"
				data-loading="<?php esc_attr_e( 'Henter skraldespanden…', 'notater' ); ?>"
				data-empty="<?php esc_attr_e( 'Skraldespanden er tom.', 'notater' ); ?>"
				data-restore="<?php esc_attr_e( 'Gendan', 'notater' ); ?>"
				data-locked="<?php esc_attr_e( 'Kun opretteren kan gendanne', 'notater' ); ?>"
				data-uncertain="<?php esc_attr_e( 'Gendannelsen kunne ikke bekræftes. Genindlæs tavlen for at kontrollere notatet.', 'notater' ); ?>"
				data-read-error="<?php esc_attr_e( 'Skraldespanden kunne ikke hentes. Prøv igen.', 'notater' ); ?>">
				<button type="button" class="notater-trash-dialog__close" aria-label="<?php esc_attr_e( 'Luk skraldespanden', 'notater' ); ?>">&times;</button>
				<h3><?php esc_html_e( 'Skraldespand', 'notater' ); ?></h3>
				<p><?php esc_html_e( 'Slettede notater kan gendannes i 14 dage.', 'notater' ); ?></p>
				<p class="notater-trash-dialog__status" role="status" aria-live="polite"></p>
				<ul class="notater-trash-dialog__list"></ul>
			</dialog>
			<dialog class="notater-compose-dialog"
				aria-label="<?php esc_attr_e( 'Skriv et notat', 'notater' ); ?>"
				data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
				data-saving="<?php esc_attr_e( 'Gemmer…', 'notater' ); ?>"
				data-uncertain="<?php esc_attr_e( 'Gemningen kunne ikke bekræftes. Genindlæs tavlen og kontrollér, om notatet findes, før du prøver igen.', 'notater' ); ?>"
				data-saved="<?php esc_attr_e( 'Dit notat er sat på tavlen.', 'notater' ); ?>">
				<button type="button" class="notater-compose-dialog__close" aria-label="<?php esc_attr_e( 'Luk formular', 'notater' ); ?>">&times;</button>
				<h3><?php esc_html_e( 'Skriv et notat', 'notater' ); ?></h3>
			</dialog>
			<dialog class="notater-dialog" aria-label="<?php esc_attr_e( 'Notat', 'notater' ); ?>">
				<div class="notater-dialog__paper">
					<div class="notater-dialog__face notater-dialog__front" aria-hidden="true">
						<p class="notater-dialog__title notater-dialog__front-title"></p>
						<p class="notater-dialog__author notater-dialog__front-author"></p>
					</div>
					<div class="notater-dialog__face notater-dialog__back">
						<button type="button" class="notater-dialog__close" aria-label="<?php esc_attr_e( 'Luk notat', 'notater' ); ?>">&times;</button>
						<h3 class="notater-dialog__title notater-dialog__back-title"></h3>
						<p class="notater-dialog__content"></p>
						<p class="notater-dialog__author notater-dialog__back-author"></p>
					</div>
				</div>
			</dialog>
		</section>
		<?php
		return (string) ob_get_clean();
	}
}
