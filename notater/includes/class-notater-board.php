<?php
/**
 * The shared notes board.
 *
 * @package Notater
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Notater_Board {
	private const ACCESS_KEY = 'notater';
	private const DB_VERSION = '2';
	private const MAX_TITLE_LENGTH = 120;
	private const MAX_LENGTH = 1000;

	private string $error = '';
	private string $draft_title = '';
	private string $draft = '';

	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'notater_notes';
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
				created_at DATETIME NOT NULL,
				PRIMARY KEY  (id)
			) $charset;"
		);

		$column = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `$table` LIKE %s", 'title' ) );
		if ( 'title' !== $column || '' !== $wpdb->last_error ) {
			return false;
		}
		update_option( 'notater_db_version', self::DB_VERSION );
		return true;
	}

	public function init(): void {
		if ( self::DB_VERSION !== get_option( 'notater_db_version' ) && ! self::install() ) {
			add_action( 'admin_notices', array( $this, 'database_notice' ) );
		}
		pc_register_access_plugin( self::ACCESS_KEY, __( 'Notater', 'notater' ), 'notater_board', array(), NOTATER_PLUGIN_FILE );
		add_action( 'init', array( $this, 'handle_submission' ) );
		add_action( 'wp_ajax_notater_create', array( $this, 'handle_ajax_submission' ) );
		add_action( 'wp_ajax_nopriv_notater_create', array( $this, 'handle_ajax_submission' ) );
		add_shortcode( 'notater_board', array( $this, 'render' ) );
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
				wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403 ) );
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
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s' )
		);
		if ( false === $inserted ) {
			return new WP_Error( 'notater_save', __( 'Notatet kunne ikke gemmes. Prøv igen.', 'notater' ), 500 );
		}

		return array(
			'user_id' => $user_id,
			'title'   => $this->draft_title,
			'content' => $this->draft,
		);
	}

	/**
	 * Renders one note for both the board and newly saved notes.
	 *
	 * @param array<string, mixed> $note Saved note.
	 * @return string
	 */
	private function render_note( array $note ): string {
		$note_title = '' !== $note['title'] ? $note['title'] : __( 'Ældre notat', 'notater' );
		$author     = get_userdata( (int) $note['user_id'] );
		ob_start();
		?>
		<article class="notater-note">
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
			<?php endif; ?>
			<?php if ( '' !== trim( $note['content'] ) ) : ?>
				<button type="button" class="notater-note__open" aria-label="<?php echo esc_attr( sprintf( __( 'Åbn notat: %s', 'notater' ), $note_title ) ); ?>" hidden><span><?php esc_html_e( 'Åbn notat', 'notater' ); ?></span></button>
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
		wp_enqueue_script( 'notater-board', NOTATER_PLUGIN_URL . 'assets/js/notater.js', array(), NOTATER_VERSION, true );

		global $wpdb;
		$table = self::table();
		$notes = $wpdb->get_results( "SELECT id, user_id, title, content FROM $table ORDER BY id DESC", ARRAY_A );
		$read_error = '' !== $wpdb->last_error || ! is_array( $notes );
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
		$return_url = remove_query_arg( 'notater_status', wp_validate_redirect( home_url( $request_uri ), home_url( '/' ) ) );
		$saved = isset( $_GET['notater_status'] ) && is_string( $_GET['notater_status'] ) && 'saved' === sanitize_key( wp_unslash( $_GET['notater_status'] ) );

		ob_start();
		?>
		<section class="notater-board" aria-labelledby="notater-title">
			<header class="notater-header">
				<div>
					<p class="notater-eyebrow"><?php esc_html_e( 'Et lille sted til det vigtige', 'notater' ); ?></p>
					<h2 id="notater-title"><?php esc_html_e( 'Notater', 'notater' ); ?></h2>
					<p><?php esc_html_e( 'Sæt en seddel på køleskabet, så alle med adgang kan læse den.', 'notater' ); ?></p>
				</div>
			</header>

			<?php if ( '' !== $this->error ) : ?>
				<p class="notater-message notater-message--error" role="alert"><?php echo esc_html( $this->error ); ?></p>
			<?php elseif ( $saved ) : ?>
				<p class="notater-message" role="status"><?php esc_html_e( 'Dit notat er sat på tavlen.', 'notater' ); ?></p>
			<?php endif; ?>

			<details class="notater-compose"<?php echo '' !== $this->error ? ' open' : ''; ?>>
				<summary><?php esc_html_e( '+ Skriv et notat', 'notater' ); ?></summary>
				<form class="notater-compose__form" method="post" action="<?php echo esc_url( $return_url ); ?>">
					<label for="notater-note-title"><?php esc_html_e( 'Overskrift', 'notater' ); ?></label>
					<input type="text" id="notater-note-title" name="notater_title" maxlength="120" value="<?php echo esc_attr( $this->draft_title ); ?>" required />
					<label for="notater-content"><?php esc_html_e( 'Indhold (valgfrit)', 'notater' ); ?></label>
					<textarea id="notater-content" name="notater_content" rows="5" maxlength="1000"><?php echo esc_textarea( $this->draft ); ?></textarea>
					<p><?php esc_html_e( 'Alle med adgang til Notater kan se sedlen. Overskriften må højst have 120 tegn, og indholdet 1000 tegn.', 'notater' ); ?></p>
					<input type="hidden" name="notater_action" value="add_note" />
					<input type="hidden" name="notater_return_url" value="<?php echo esc_url( $return_url ); ?>" />
					<?php wp_nonce_field( 'notater_add_' . $user_id, 'notater_nonce' ); ?>
					<p class="notater-compose__error" role="alert" hidden></p>
					<button type="submit"><?php esc_html_e( 'Sæt på tavlen', 'notater' ); ?></button>
				</form>
			</details>

			<p class="notater-live-status" role="status" aria-live="polite"></p>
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
				<?php endif; ?>
			</div>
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
