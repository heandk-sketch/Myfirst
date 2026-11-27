<?php
/**
 * Daily Christmas quiz.
 *
 * @package JulekalenderQuiz
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides the daily quiz shortcode and its settings.
 */
class JKQ_Quiz {

	private const OPTION_NAME    = 'jkq_settings';
	private const ANSWERS_OPTION = 'jkq_daily_answers_v2';
	private const SCORES_OPTION  = 'jkq_scores_v2';
	private const DEMO_ANSWERS_OPTION = 'jkq_demo_answers';
	private const DEMO_SCORES_OPTION = 'jkq_demo_scores';
	private const QUESTION_SET_OPTION = 'jkq_question_set_version';
	private const CONSENT_OPTION = 'jkq_participant_consent';
	private const LEGACY_STANDINGS_OPTION = 'jkq_standings_page_id';
	private const ACCESS_KEY     = 'julekalender-quiz';
	private const SETTINGS_SLUG  = 'julekalender-quiz-settings';
	private const HIDE_INTRO_META = 'jkq_hide_intro';

	/**
	 * Registers the plugin hooks and Plugin Controller settings page.
	 *
	 * @return void
	 */
	public function init(): void {
		$this->upgrade_question_set();
		add_option(
			self::OPTION_NAME,
			array(
				'intro'    => self::default_intro(),
				'demo_day' => '0',
			),
			'',
			false
		);
		add_shortcode( 'julekalender_quiz', array( $this, 'render_shortcode' ) );
		add_action( 'init', array( $this, 'trash_legacy_standings_page' ) );
		add_action( 'init', array( $this, 'handle_answer' ) );
		add_action( 'init', array( $this, 'handle_intro' ) );
		add_action( 'init', array( $this, 'handle_consent' ) );
		wp_register_style(
			'jkq-quiz',
			plugins_url( '../assets/css/julekalender-quiz.css', __FILE__ ),
			array(),
			'1.0.6'
		);
		wp_register_script(
			'jkq-quiz',
			plugins_url( '../assets/js/julekalender-quiz.js', __FILE__ ),
			array(),
			'1.0.0',
			true
		);

		pc_register_access_plugin(
			self::ACCESS_KEY,
			__( 'Julekalender Quiz', 'julekalender-quiz' ),
			'julekalender_quiz',
			array(
				'192' => JKQ_PLUGIN_URL . 'assets/images/icon-192.png',
				'512' => JKQ_PLUGIN_URL . 'assets/images/icon-512.png',
			),
			JKQ_PLUGIN_FILE
		);
		if ( function_exists( 'pc_register_app_menu' ) ) {
			pc_register_app_menu( self::ACCESS_KEY, array( $this, 'get_menu_links' ), '❄', __( 'Quizmenu', 'julekalender-quiz' ) );
		}
		add_action( 'admin_notices', array( $this, 'render_reset_notice' ) );
		add_action( 'admin_post_jkq_reset_answers', array( $this, 'reset_answers' ) );
		add_action( 'admin_post_jkq_reset_demo_answers', array( $this, 'reset_demo_answers' ) );
		add_action( 'admin_post_jkq_restore_intro', array( $this, 'restore_intro' ) );

		pc_register_settings_page(
			array(
				'slug'        => self::SETTINGS_SLUG,
				'title'       => __( 'Julekalender Quiz', 'julekalender-quiz' ),
				'option_name' => self::OPTION_NAME,
				'fields'      => array(
					array(
						'id'          => 'intro',
						'label'       => __( 'Intro tekst', 'julekalender-quiz' ),
						'type'        => 'textarea',
						'description' => __( 'Vises på introduktionssiden før quizzen.', 'julekalender-quiz' ),
					),
					array(
						'id'          => 'demo_day',
						'label'       => __( 'Eksempeldag', 'julekalender-quiz' ),
						'type'        => 'select',
						'options'     => array(
							'0' => __( 'Brug dagens dato', 'julekalender-quiz' ),
							'1' => __( 'Eksempel 1', 'julekalender-quiz' ),
							'2' => __( 'Eksempel 2', 'julekalender-quiz' ),
							'3' => __( 'Eksempel 3', 'julekalender-quiz' ),
						),
						'description' => __( 'Vælg en dag for at vise et eksempel uden for december.', 'julekalender-quiz' ),
					),
				),
			)
		);
	}

	/**
	 * Moves the formerly managed standings page to the trash.
	 *
	 * @return void
	 */
	public function trash_legacy_standings_page(): void {
		$page_id = absint( get_option( self::LEGACY_STANDINGS_OPTION, 0 ) );
		if ( ! $page_id ) {
			return;
		}

		$page = get_post( $page_id );
		if ( $page instanceof WP_Post && 'trash' !== $page->post_status ) {
			if ( 'page' !== $page->post_type || '[julequiz_stilling]' !== trim( $page->post_content ) || ! EMPTY_TRASH_DAYS ) {
				add_action( 'admin_notices', array( $this, 'render_legacy_page_error' ) );
				return;
			}

			wp_trash_post( $page_id );
			if ( 'trash' !== get_post_status( $page_id ) ) {
				add_action( 'admin_notices', array( $this, 'render_legacy_page_error' ) );
				return;
			}
		}

		delete_option( self::LEGACY_STANDINGS_OPTION );
		if ( get_option( self::LEGACY_STANDINGS_OPTION, 0 ) ) {
			add_action( 'admin_notices', array( $this, 'render_legacy_page_error' ) );
		}
	}

	/**
	 * Reports a legacy standings page that could not be retired automatically.
	 *
	 * @return void
	 */
	public function render_legacy_page_error(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Den tidligere stillingsside kunne ikke flyttes til papirkurven automatisk. Kontrollér siden og fjern den manuelt, hvis den ikke længere bruges.', 'julekalender-quiz' ) . '</p></div>';
	}

	/**
	 * Records the participant's consent to appear in the shared standings.
	 *
	 * @return void
	 */
	public function handle_consent(): void {
		if ( ! isset( $_POST['jkq_consent_submit'] ) ) {
			return;
		}

		if ( ! $this->user_has_access() || ! function_exists( 'pc_get_local_access_user_id' ) || ! pc_get_local_access_user_id() ) {
			wp_die( esc_html__( 'Du har ikke adgang til Julekalender Quiz.', 'julekalender-quiz' ), '', array( 'response' => 403 ) );
		}

		$nonce = isset( $_POST['jkq_consent_nonce'] ) && is_string( $_POST['jkq_consent_nonce'] )
			? sanitize_text_field( wp_unslash( $_POST['jkq_consent_nonce'] ) )
			: '';
		if ( ! wp_verify_nonce( $nonce, 'jkq_consent' ) ) {
			wp_die( esc_html__( 'Sikkerhedstjekket fejlede. Genindlæs siden, og prøv igen.', 'julekalender-quiz' ), '', array( 'response' => 403 ) );
		}

		if ( ! isset( $_POST['jkq_consent_confirm'] ) || '1' !== $_POST['jkq_consent_confirm'] ) {
			wp_die( esc_html__( 'Du skal acceptere deltagelse i stillingen, før du kan fortsætte.', 'julekalender-quiz' ), '', array( 'response' => 400 ) );
		}

		$user_id = pc_get_local_access_user_id();
		$consent = get_option( self::CONSENT_OPTION, array() );
		$consent = is_array( $consent ) ? $consent : array();
		$consent[ $user_id ] = current_time( 'mysql' );
		update_option( self::CONSENT_OPTION, $consent, false );

		$return_url = isset( $_POST['jkq_consent_return_url'] ) && is_string( $_POST['jkq_consent_return_url'] )
			? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['jkq_consent_return_url'] ) ), home_url( '/' ) )
			: home_url( '/' );
		wp_safe_redirect( add_query_arg( 'jkq_consent', 'accepted', $return_url ) );
		exit;
	}

	private static function default_intro(): string {
		return __( 'Velkommen til julequizzen! Åbn dagens låge, og se, hvor meget du ved om geografi og julens traditioner og fortællinger. Vælg dit svar med omhu: Du kan kun svare én gang på hvert spørgsmål. God fornøjelse og glædelig jul!', 'julekalender-quiz' );
	}

	/**
	 * Resets the previous question set once without affecting new answers or consent.
	 *
	 * @return void
	 */
	private function upgrade_question_set(): void {
		if ( '2' === get_option( self::QUESTION_SET_OPTION ) ) {
			return;
		}

		foreach ( array( 'jkq_daily_answers', 'jkq_scores' ) as $option ) {
			if ( false !== get_option( $option ) ) {
				delete_option( $option );
				if ( false !== get_option( $option ) ) {
					wp_die( esc_html__( 'Tidligere quizresultater kunne ikke nulstilles. Kontakt en administrator.', 'julekalender-quiz' ) );
				}
			}
		}

		update_option( self::QUESTION_SET_OPTION, '2', false );
		if ( '2' !== get_option( self::QUESTION_SET_OPTION ) ) {
			wp_die( esc_html__( 'Quizzen kunne ikke opdateres. Kontakt en administrator.', 'julekalender-quiz' ) );
		}
	}

	/**
	 * Saves the local user's introduction preference and continues to the quiz.
	 *
	 * @return void
	 */
	public function handle_intro(): void {
		if ( ! isset( $_POST['jkq_intro_submit'] ) ) {
			return;
		}

		if ( ! $this->user_has_access() || ! function_exists( 'pc_get_local_access_user_id' ) || ! pc_get_local_access_user_id() ) {
			wp_die( esc_html__( 'Du har ikke adgang til Julekalender Quiz.', 'julekalender-quiz' ), '', array( 'response' => 403 ) );
		}

		$nonce = isset( $_POST['jkq_intro_nonce'] ) && is_string( $_POST['jkq_intro_nonce'] )
			? sanitize_text_field( wp_unslash( $_POST['jkq_intro_nonce'] ) )
			: '';
		if ( ! wp_verify_nonce( $nonce, 'jkq_intro' ) ) {
			wp_die( esc_html__( 'Sikkerhedstjekket fejlede. Genindlæs siden, og prøv igen.', 'julekalender-quiz' ), '', array( 'response' => 403 ) );
		}

		$user_id = pc_get_local_access_user_id();
		$hidden  = isset( $_POST['jkq_hide_intro'] ) && is_string( $_POST['jkq_hide_intro'] ) && '1' === wp_unslash( $_POST['jkq_hide_intro'] );
		$saved   = '1' === get_user_meta( $user_id, self::HIDE_INTRO_META, true );
		if ( $hidden !== $saved ) {
			if ( $hidden ) {
				$updated = update_user_meta( $user_id, self::HIDE_INTRO_META, '1' );
			} else {
				$updated = delete_user_meta( $user_id, self::HIDE_INTRO_META );
			}
			if ( false === $updated ) {
				wp_die( esc_html__( 'Dit valg kunne ikke gemmes. Prøv igen.', 'julekalender-quiz' ) );
			}
		}

		$return_url = isset( $_POST['jkq_intro_return_url'] ) && is_string( $_POST['jkq_intro_return_url'] )
			? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['jkq_intro_return_url'] ) ), home_url( '/' ) )
			: home_url( '/' );
		wp_safe_redirect( add_query_arg( 'jkq_intro', 'continue', $return_url ) );
		exit;
	}

	/**
	 * Processes an answer submitted from the shortcode.
	 *
	 * @return void
	 */
	public function handle_answer(): void {
		if ( ! isset( $_POST['jkq_submit'], $_POST['jkq_answer'], $_POST['jkq_nonce'] ) ) {
			return;
		}

		if ( ! $this->user_has_access() ) {
			return;
		}

		if ( ! $this->has_consent() ) {
			wp_die( esc_html__( 'Du skal acceptere deltagelse i stillingen, før du kan svare.', 'julekalender-quiz' ), '', array( 'response' => 403 ) );
		}

		if ( ! is_string( $_POST['jkq_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['jkq_nonce'] ) ), 'jkq_answer' ) ) {
			return;
		}

		if ( ! is_string( $_POST['jkq_answer'] ) ) {
			return;
		}

		$answer = sanitize_key( wp_unslash( $_POST['jkq_answer'] ) );
		$day    = $this->get_current_day();
		$demo   = $this->is_demo_mode();
		$quiz   = $demo ? $this->get_demo_questions() : $this->get_questions();

		$submitted_day  = isset( $_POST['jkq_day'] ) && is_string( $_POST['jkq_day'] ) ? absint( wp_unslash( $_POST['jkq_day'] ) ) : 0;
		$submitted_mode = isset( $_POST['jkq_mode'] ) && is_string( $_POST['jkq_mode'] ) ? sanitize_key( wp_unslash( $_POST['jkq_mode'] ) ) : '';
		if ( $submitted_day !== $day || $submitted_mode !== ( $demo ? 'demo' : 'daily' ) ) {
			wp_die( esc_html__( 'Spørgsmålet er ændret. Genindlæs siden, og prøv igen.', 'julekalender-quiz' ), '', array( 'response' => 409 ) );
		}

		if ( ! isset( $quiz[ $day ], $quiz[ $day ]['answers'][ $answer ] ) ) {
			return;
		}

		$stored_answer = $this->get_answer_for_day( $day );
		if ( '' !== $stored_answer ) {
			$result = $quiz[ $day ]['correct'] === $stored_answer ? 'correct' : 'wrong';
		} else {
			$this->save_answer( $day, $answer );
			$result = $quiz[ $day ]['correct'] === $answer ? 'correct' : 'wrong';
			$this->save_score( $day, $result );
		}

		$return_url = $this->get_current_quiz_url();
		$url        = add_query_arg(
			array(
				'jkq_view'   => 'standings',
				'jkq_result' => $result,
				'jkq_day'    => $day,
			),
			$return_url
		);

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Renders the daily question.
	 *
	 * @return string
	 */
	public function render_shortcode(): string {
		wp_enqueue_style( 'jkq-quiz' );
		wp_enqueue_script( 'jkq-quiz' );

		if ( ! function_exists( 'pc_get_local_access_user_id' ) || ! function_exists( 'pc_render_local_access_form' ) || ! function_exists( 'pc_local_user_can_access' ) ) {
			return '<p>' . esc_html__( 'Julekalender Quiz kræver, at Plugin Controller er aktivt.', 'julekalender-quiz' ) . '</p>';
		}

		if ( 0 === pc_get_local_access_user_id() ) {
			return pc_render_local_access_form();
		}

		if ( ! pc_local_user_can_access( self::ACCESS_KEY ) ) {
			return '<p>' . esc_html__( 'Din bruger har ikke adgang til Julekalender Quiz.', 'julekalender-quiz' ) . '</p>';
		}

		if ( ! $this->has_consent() ) {
			return $this->render_consent();
		}

		$app_view = isset( $_GET['pc_app_view'] ) && is_string( $_GET['pc_app_view'] )
			? sanitize_key( wp_unslash( $_GET['pc_app_view'] ) )
			: '';
		if ( 'about' === $app_view ) {
			ob_start();
			?>
			<div class="jkq-card">
				<?php
				$this->render_menu();
				if ( function_exists( 'pc_render_app_about' ) ) {
					echo pc_render_app_about( JKQ_PLUGIN_FILE, __( 'Julekalender Quiz', 'julekalender-quiz' ), $this->get_current_quiz_url() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is escaped by Plugin Controller.
				} else {
					esc_html_e( 'Opdatér Plugin Controller for at vise oplysningerne.', 'julekalender-quiz' );
				}
				?>
			</div>
			<?php
			return (string) ob_get_clean();
		}

		$view = isset( $_GET['jkq_view'] ) && is_string( $_GET['jkq_view'] )
			? sanitize_key( wp_unslash( $_GET['jkq_view'] ) )
			: '';
		if ( 'standings' === $view ) {
			return $this->render_standings( $this->get_current_quiz_url() );
		}

		$settings = get_option( self::OPTION_NAME, array() );
		$intro    = isset( $settings['intro'] ) && is_string( $settings['intro'] )
			? $settings['intro']
			: '';
		$return_url  = $this->get_current_quiz_url();
		$intro_state = isset( $_GET['jkq_intro'] ) && is_string( $_GET['jkq_intro'] )
			? sanitize_key( wp_unslash( $_GET['jkq_intro'] ) )
			: '';
		$hidden      = '1' === get_user_meta( pc_get_local_access_user_id(), self::HIDE_INTRO_META, true );

		if ( '' !== trim( $intro ) && ( 'show' === $intro_state || ( ! $hidden && 'continue' !== $intro_state ) ) ) {
			ob_start();
			?>
			<section class="jkq-card" aria-labelledby="jkq-intro-title">
				<?php $this->render_menu(); ?>
				<p class="jkq-eyebrow"><?php esc_html_e( 'Den store julequiz', 'julekalender-quiz' ); ?></p>
				<h2 id="jkq-intro-title"><?php esc_html_e( 'Velkommen til julequizzen', 'julekalender-quiz' ); ?></h2>
				<p class="jkq-intro"><?php echo esc_html( $intro ); ?></p>
				<form method="post">
					<?php wp_nonce_field( 'jkq_intro', 'jkq_intro_nonce' ); ?>
					<input type="hidden" name="jkq_intro_return_url" value="<?php echo esc_url( remove_query_arg( 'jkq_intro', $return_url ) ); ?>">
					<label class="jkq-intro-choice">
						<input type="checkbox" name="jkq_hide_intro" value="1" <?php checked( $hidden ); ?>>
						<?php esc_html_e( 'Vis ikke introduktionen automatisk igen', 'julekalender-quiz' ); ?>
					</label>
					<button type="submit" name="jkq_intro_submit" value="1" class="jkq-submit"><?php esc_html_e( 'Fortsæt til quizzen', 'julekalender-quiz' ); ?></button>
				</form>
			</section>
			<?php
			return (string) ob_get_clean();
		}

		$day      = $this->get_current_day();
		$demo      = $this->is_demo_mode();
		$questions = $demo ? $this->get_demo_questions() : $this->get_questions();

		if ( 0 === $day ) {
			ob_start();
			?>
			<div class="jkq-card">
				<?php $this->render_menu(); ?>
				<p><?php esc_html_e( 'Julekalenderen åbner den 1. december.', 'julekalender-quiz' ); ?></p>
			</div>
			<?php
			return (string) ob_get_clean();
		}

		if ( ! isset( $questions[ $day ] ) ) {
			ob_start();
			?>
			<div class="jkq-card">
				<?php $this->render_menu(); ?>
				<p><?php esc_html_e( 'Denne eksempeldag har endnu ikke fået et spørgsmål.', 'julekalender-quiz' ); ?></p>
			</div>
			<?php
			return (string) ob_get_clean();
		}

		$question     = $questions[ $day ];
		$stored_answer = $this->get_answer_for_day( $day );
		$result       = '' !== $stored_answer
			? ( $question['correct'] === $stored_answer ? 'correct' : 'wrong' )
			: '';

		ob_start();
		?>
		<section class="jkq-card" aria-labelledby="jkq-title">
			<?php $this->render_menu(); ?>
			<div class="jkq-garland" aria-hidden="true"><span>●</span><span>●</span><span>●</span><span>●</span><span>●</span><span>●</span><span>●</span></div>
			<div class="jkq-card__header">
				<div class="jkq-card__icon" aria-hidden="true">🎄</div>
				<div>
					<p class="jkq-eyebrow"><?php esc_html_e( 'Den store julequiz', 'julekalender-quiz' ); ?></p>
					<p class="jkq-day">
						<?php
						echo esc_html(
							sprintf(
								$demo ? __( 'Eksempel %d af 3', 'julekalender-quiz' ) : __( 'Låge %d af 24', 'julekalender-quiz' ),
								$day
							)
						);
						?>
					</p>
				</div>
			</div>
			<div class="jkq-door" aria-hidden="false">
				<button type="button" class="jkq-door__button" aria-controls="jkq-title" aria-expanded="false">
					<span class="jkq-door__number"><?php echo esc_html( (string) $day ); ?></span>
					<span class="jkq-door__label"><?php esc_html_e( 'Åbn dagens låge', 'julekalender-quiz' ); ?></span>
					<span class="jkq-door__handle" aria-hidden="true"></span>
				</button>
				<div class="jkq-question-panel">
					<h2 id="jkq-title" tabindex="-1"><?php echo esc_html( $question['question'] ); ?></h2>
				</div>
			</div>
			<div class="jkq-answer-panel">
				<?php if ( 'correct' === $result ) : ?>
					<p class="jkq-result jkq-result--correct" role="status"><?php esc_html_e( 'Rigtigt! Du svarede korrekt. Glædelig jul!', 'julekalender-quiz' ); ?></p>
				<?php elseif ( 'wrong' === $result ) : ?>
					<p class="jkq-result jkq-result--wrong" role="status"><?php echo esc_html( sprintf( __( 'Forkert. Det rigtige svar er: %s', 'julekalender-quiz' ), $question['answers'][ $question['correct'] ] ) ); ?></p>
				<?php endif; ?>
				<?php if ( '' === $stored_answer ) : ?>
					<form method="post">
						<?php wp_nonce_field( 'jkq_answer', 'jkq_nonce' ); ?>
						<input type="hidden" name="jkq_return_url" value="<?php echo esc_url( $return_url ); ?>">
						<input type="hidden" name="jkq_day" value="<?php echo esc_attr( (string) $day ); ?>">
						<input type="hidden" name="jkq_mode" value="<?php echo esc_attr( $demo ? 'demo' : 'daily' ); ?>">
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Vælg dit svar', 'julekalender-quiz' ); ?></legend>
							<?php foreach ( $question['answers'] as $key => $answer ) : ?>
								<label class="jkq-answer">
									<input type="radio" name="jkq_answer" value="<?php echo esc_attr( $key ); ?>" required>
									<span><?php echo esc_html( $answer ); ?></span>
								</label><br>
							<?php endforeach; ?>
						</fieldset>
						<button type="submit" name="jkq_submit" class="jkq-submit"><?php esc_html_e( 'Svar på spørgsmålet', 'julekalender-quiz' ); ?> <span aria-hidden="true">🎁</span></button>
					</form>
				<?php else : ?>
					<p class="jkq-locked">
						<?php
						echo esc_html( $demo
							? __( 'Du har allerede svaret på dette eksempelspørgsmål.', 'julekalender-quiz' )
							: __( 'Du har allerede svaret på dagens spørgsmål. Kom tilbage i morgen!', 'julekalender-quiz' ) );
						?><br>
						<a href="<?php echo esc_url( add_query_arg( 'jkq_view', 'standings', $this->get_current_quiz_url() ) ); ?>"><?php esc_html_e( 'Se stillingen', 'julekalender-quiz' ); ?></a>
					</p>
				<?php endif; ?>
			</div>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Renders standings with a link back to the quiz.
	 *
	 * @param string $quiz_url URL of the quiz view.
	 * @return string
	 */
	private function render_standings( string $quiz_url ): string {
		wp_enqueue_style( 'jkq-quiz' );

		if ( ! function_exists( 'pc_get_local_access_user_id' ) || ! function_exists( 'pc_render_local_access_form' ) || ! function_exists( 'pc_local_user_can_access' ) ) {
			return '<p>' . esc_html__( 'Julekalender Quiz kræver, at Plugin Controller er aktivt.', 'julekalender-quiz' ) . '</p>';
		}

		if ( 0 === pc_get_local_access_user_id() ) {
			return pc_render_local_access_form();
		}

		if ( ! pc_local_user_can_access( self::ACCESS_KEY ) ) {
			return '<p>' . esc_html__( 'Din bruger har ikke adgang til Julekalender Quiz.', 'julekalender-quiz' ) . '</p>';
		}

		$consent = get_option( self::CONSENT_OPTION, array() );
		$consent = is_array( $consent ) ? $consent : array();
		if ( ! isset( $consent[ pc_get_local_access_user_id() ] ) ) {
			return '<p>' . esc_html__( 'Du skal først acceptere deltagelse i julequizzen.', 'julekalender-quiz' ) . '</p>';
		}

		$demo   = $this->is_demo_mode();
		$scores = get_option( $demo ? self::DEMO_SCORES_OPTION : self::SCORES_OPTION, array() );
		$scores = is_array( $scores ) ? $scores : array();
		$rows   = array();

		foreach ( $consent as $user_id => $consent_date ) {
			$user = get_userdata( absint( $user_id ) );
			if ( ! $user ) {
				continue;
			}

			$user_scores = isset( $scores[ $user_id ] ) && is_array( $scores[ $user_id ] ) ? $scores[ $user_id ] : array();
			$answered    = count( $user_scores );
			$points      = count(
				array_filter(
					$user_scores,
					static function ( $score ): bool {
						return 'correct' === $score;
					}
				)
			);
			$rows[] = array(
				'name'     => $user->display_name,
				'points'   => $points,
				'answered' => $answered,
			);
		}

		usort(
			$rows,
			static function ( array $left, array $right ): int {
				return $right['points'] <=> $left['points'] ?: $right['answered'] <=> $left['answered'] ?: strcasecmp( $left['name'], $right['name'] );
			}
		);

		$result = isset( $_GET['jkq_result'] ) && is_string( $_GET['jkq_result'] )
			? sanitize_key( wp_unslash( $_GET['jkq_result'] ) )
			: '';
		ob_start();
		?>
		<section class="jkq-card jkq-standings" aria-labelledby="jkq-standings-title">
			<?php $this->render_menu(); ?>
			<p class="jkq-eyebrow"><?php esc_html_e( 'Den store julequiz', 'julekalender-quiz' ); ?></p>
			<h2 id="jkq-standings-title"><?php echo esc_html( $demo ? __( 'Teststillingen', 'julekalender-quiz' ) : __( 'Stillingen', 'julekalender-quiz' ) ); ?></h2>
			<?php if ( 'correct' === $result ) : ?>
				<p class="jkq-result jkq-result--correct" role="status"><?php esc_html_e( 'Dit svar er gemt — du fik 1 point!', 'julekalender-quiz' ); ?></p>
			<?php elseif ( 'wrong' === $result ) : ?>
				<p class="jkq-result jkq-result--wrong" role="status"><?php esc_html_e( 'Dit svar er gemt — denne gang blev det ikke til et point.', 'julekalender-quiz' ); ?></p>
			<?php endif; ?>
			<p class="jkq-intro"><?php echo esc_html( $demo ? __( 'Testpoint tæller ikke med i den rigtige stilling.', 'julekalender-quiz' ) : __( 'Her kan alle deltagere se hinandens samlede resultat.', 'julekalender-quiz' ) ); ?></p>
			<?php if ( empty( $rows ) ) : ?>
				<p class="jkq-locked"><?php esc_html_e( 'Der er endnu ingen deltagere i stillingen.', 'julekalender-quiz' ); ?></p>
			<?php else : ?>
				<div class="jkq-standings-table-wrap">
					<table class="jkq-standings-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Deltager', 'julekalender-quiz' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Point', 'julekalender-quiz' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Besvaret', 'julekalender-quiz' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $rows as $index => $row ) : ?>
								<tr>
									<th scope="row"><?php echo esc_html( sprintf( '%d. %s', $index + 1, $row['name'] ) ); ?></th>
									<td><?php echo esc_html( (string) $row['points'] ); ?></td>
									<td><?php echo esc_html( (string) $row['answered'] ); ?>/<?php echo $demo ? '3' : '24'; ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
			<?php if ( '' !== $quiz_url ) : ?>
				<p class="jkq-intro-link"><a href="<?php echo esc_url( $quiz_url ); ?>"><?php esc_html_e( 'Gå til dagens spørgsmål', 'julekalender-quiz' ); ?></a></p>
			<?php else : ?>
				<p class="jkq-intro-link"><?php esc_html_e( 'Quizsiden blev ikke fundet. Kontakt en administrator.', 'julekalender-quiz' ); ?></p>
			<?php endif; ?>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Renders the mandatory participation consent form.
	 *
	 * @return string
	 */
	private function render_consent(): string {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
		ob_start();
		?>
		<section class="jkq-card jkq-consent" aria-labelledby="jkq-consent-title">
			<p class="jkq-eyebrow"><?php esc_html_e( 'Den store julequiz', 'julekalender-quiz' ); ?></p>
			<h2 id="jkq-consent-title"><?php esc_html_e( 'Før du deltager', 'julekalender-quiz' ); ?></h2>
			<p class="jkq-intro"><?php esc_html_e( 'For at deltage skal du acceptere, at du indgår i stillingen. Alle deltagere kan se alle deltageres samlede point og antal besvarede spørgsmål.', 'julekalender-quiz' ); ?></p>
			<form method="post">
				<?php wp_nonce_field( 'jkq_consent', 'jkq_consent_nonce' ); ?>
				<input type="hidden" name="jkq_consent_return_url" value="<?php echo esc_url( home_url( $request_uri ) ); ?>">
				<label class="jkq-intro-choice">
					<input type="checkbox" name="jkq_consent_confirm" value="1" required>
					<?php esc_html_e( 'Jeg accepterer at deltage i stillingen og at andre deltagere kan se mit samlede resultat.', 'julekalender-quiz' ); ?>
				</label>
				<button type="submit" name="jkq_consent_submit" value="1" class="jkq-submit"><?php esc_html_e( 'Accepter og deltag', 'julekalender-quiz' ); ?> <span aria-hidden="true">🎄</span></button>
			</form>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Displays the reset action on the existing quiz settings page.
	 *
	 * @return void
	 */
	public function render_reset_notice(): void {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] )
			? sanitize_key( wp_unslash( $_GET['page'] ) )
			: '';
		if ( self::SETTINGS_SLUG !== $page ) {
			return;
		}

		$reset = isset( $_GET['jkq_reset'] ) && '1' === sanitize_key( wp_unslash( $_GET['jkq_reset'] ) );
		$intro_restored = isset( $_GET['jkq_intro_restored'] ) && '1' === sanitize_key( wp_unslash( $_GET['jkq_intro_restored'] ) );
		?>
		<div class="notice notice-info">
			<p><?php esc_html_e( 'Gendan standardteksten, hvis du vil bruge den danske introduktion. Dette erstatter den nuværende intro-tekst.', 'julekalender-quiz' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="jkq_restore_intro">
				<?php wp_nonce_field( 'jkq_restore_intro', 'jkq_restore_intro_nonce' ); ?>
				<?php submit_button( __( 'Gendan standardintro', 'julekalender-quiz' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<div class="notice notice-info">
			<p>
				<strong><?php esc_html_e( 'Testværktøj:', 'julekalender-quiz' ); ?></strong>
				<?php esc_html_e( 'Nulstil kun testsvar for at prøve eksemplerne igen, eller nulstil alle svar og point for at begynde helt forfra.', 'julekalender-quiz' ); ?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="jkq_reset_demo_answers">
				<?php wp_nonce_field( 'jkq_reset_demo_answers', 'jkq_reset_demo_nonce' ); ?>
				<?php submit_button( __( 'Nulstil testsvar', 'julekalender-quiz' ), 'secondary', 'submit', false ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="jkq_reset_answers">
				<?php wp_nonce_field( 'jkq_reset_answers', 'jkq_reset_nonce' ); ?>
				<?php submit_button( __( 'Nulstil alle svar', 'julekalender-quiz' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php if ( $reset ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Alle quizsvar er nulstillet.', 'julekalender-quiz' ); ?></p></div>
		<?php endif; ?>
		<?php if ( isset( $_GET['jkq_demo_reset'] ) && is_string( $_GET['jkq_demo_reset'] ) && '1' === sanitize_key( wp_unslash( $_GET['jkq_demo_reset'] ) ) ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Testsvar og testpoint er nulstillet.', 'julekalender-quiz' ); ?></p></div>
		<?php endif; ?>
		<?php if ( $intro_restored ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Standardintroen er gendannet.', 'julekalender-quiz' ); ?></p></div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Restores the default introduction without changing other settings.
	 *
	 * @return void
	 */
	public function restore_intro(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Du har ikke tilladelse til at ændre quizindstillingerne.', 'julekalender-quiz' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'jkq_restore_intro', 'jkq_restore_intro_nonce' );
		$settings = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $settings ) ) {
			wp_die( esc_html__( 'Quizindstillingerne kunne ikke læses.', 'julekalender-quiz' ) );
		}
		$settings['intro'] = self::default_intro();
		update_option( self::OPTION_NAME, $settings );
		if ( get_option( self::OPTION_NAME ) !== $settings ) {
			wp_die( esc_html__( 'Standardintroen kunne ikke gemmes.', 'julekalender-quiz' ) );
		}

		wp_safe_redirect( add_query_arg( array( 'page' => self::SETTINGS_SLUG, 'jkq_intro_restored' => '1' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Deletes all stored answers.
	 *
	 * @return void
	 */
	public function reset_answers(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Du har ikke tilladelse til at nulstille quizsvar.', 'julekalender-quiz' ) );
		}

		check_admin_referer( 'jkq_reset_answers', 'jkq_reset_nonce' );
		$this->delete_result_options( array( self::ANSWERS_OPTION, self::SCORES_OPTION, self::DEMO_ANSWERS_OPTION, self::DEMO_SCORES_OPTION ) );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => self::SETTINGS_SLUG,
					'jkq_reset'  => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Resets example answers without changing real quiz results.
	 *
	 * @return void
	 */
	public function reset_demo_answers(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Du har ikke tilladelse til at nulstille quizsvar.', 'julekalender-quiz' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'jkq_reset_demo_answers', 'jkq_reset_demo_nonce' );
		$this->delete_result_options( array( self::DEMO_ANSWERS_OPTION, self::DEMO_SCORES_OPTION ) );
		wp_safe_redirect( add_query_arg( array( 'page' => self::SETTINGS_SLUG, 'jkq_demo_reset' => '1' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Deletes result options and reports failures.
	 *
	 * @param string[] $options Options to delete.
	 * @return void
	 */
	private function delete_result_options( array $options ): void {
		foreach ( $options as $option ) {
			if ( false !== get_option( $option ) ) {
				delete_option( $option );
				if ( false !== get_option( $option ) ) {
					wp_die( esc_html__( 'Quizresultaterne kunne ikke nulstilles. Prøv igen.', 'julekalender-quiz' ) );
				}
			}
		}
	}

	/**
	 * Checks whether the current local user has accepted the standings terms.
	 *
	 * @return bool
	 */
	private function has_consent(): bool {
		$user_id = function_exists( 'pc_get_local_access_user_id' ) ? pc_get_local_access_user_id() : 0;
		$consent = get_option( self::CONSENT_OPTION, array() );
		return $user_id > 0 && is_array( $consent ) && isset( $consent[ $user_id ] );
	}

	/**
	 * Stores the result for the current user and day.
	 *
	 * @param int    $day    Quiz day.
	 * @param string $result Answer result.
	 * @return void
	 */
	private function save_score( int $day, string $result ): void {
		$user_id = pc_get_local_access_user_id();
		$option  = $this->is_demo_mode() ? self::DEMO_SCORES_OPTION : self::SCORES_OPTION;
		$scores  = get_option( $option, array() );
		$scores  = is_array( $scores ) ? $scores : array();
		$scores[ $user_id ][ $day ] = 'correct' === $result ? 'correct' : 'wrong';
		update_option( $option, $scores, false );
	}

	/**
	 * Gets the current quiz URL without standings or result parameters.
	 *
	 * @return string
	 */
	private function get_current_quiz_url(): string {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] )
			? wp_unslash( $_SERVER['REQUEST_URI'] )
			: '/';
		$url = remove_query_arg(
			array( 'jkq_view', 'jkq_result', 'jkq_day', 'pc_app_view' ),
			wp_validate_redirect( $request_uri, home_url( '/' ) )
		);
		return add_query_arg( 'jkq_intro', 'continue', $url );
	}

	/**
	 * Displays navigation to the introduction and standings.
	 *
	 * @return void
	 */
	private function render_menu(): void {
		if ( function_exists( 'pc_is_rendering_app' ) && pc_is_rendering_app( self::ACCESS_KEY ) ) {
			return;
		}
		$links = $this->get_menu_links();
		$links[] = array(
			'label' => __( 'Om appen', 'plugin-controller' ),
			'url'   => add_query_arg( 'pc_app_view', 'about', $this->get_current_quiz_url() ),
		);
		?>
		<div class="jkq-menu">
			<?php
			if ( function_exists( 'pc_render_app_menu' ) ) {
				echo pc_render_app_menu( $links, '❄', __( 'Quizmenu', 'julekalender-quiz' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Menu markup is escaped by Plugin Controller.
			} else {
				esc_html_e( 'Opdatér Plugin Controller for at vise quizmenuen.', 'julekalender-quiz' );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Provides the quiz's links for the shared menu.
	 *
	 * @return array<int, array{label: string, url: string}>
	 */
	public function get_menu_links(): array {
		if ( ! $this->has_consent() ) {
			return array();
		}
		$settings = get_option( self::OPTION_NAME, array() );
		$intro    = isset( $settings['intro'] ) && is_string( $settings['intro'] ) ? $settings['intro'] : '';
		$quiz_url = $this->get_current_quiz_url();
		$links    = array();
		if ( '' !== trim( $intro ) ) {
			$links[] = array(
				'label' => __( 'Vis introduktion', 'julekalender-quiz' ),
				'url'   => add_query_arg( 'jkq_intro', 'show', $quiz_url ),
			);
		}
		$links[] = array(
			'label' => __( 'Se stillingen', 'julekalender-quiz' ),
			'url'   => add_query_arg( 'jkq_view', 'standings', $quiz_url ),
		);
		return $links;
	}

	/**
	 * Checks whether the current local user may submit quiz answers.
	 *
	 * @return bool
	 */
	private function user_has_access(): bool {
		return function_exists( 'pc_local_user_can_access' ) && pc_local_user_can_access( self::ACCESS_KEY );
	}

	/**
	 * Gets the current quiz day, or the configured demo day.
	 *
	 * @return int
	 */
	private function get_current_day(): int {
		$settings = get_option( self::OPTION_NAME, array() );
		$demo_day = isset( $settings['demo_day'] ) ? absint( $settings['demo_day'] ) : 0;
		if ( $demo_day >= 1 && $demo_day <= 3 ) {
			return $demo_day;
		}

		$month = (int) wp_date( 'n' );
		$day   = (int) wp_date( 'j' );
		return 12 === $month && $day <= 24 ? $day : 0;
	}

	/**
	 * Checks whether a separate example is selected.
	 *
	 * @return bool
	 */
	private function is_demo_mode(): bool {
		$settings = get_option( self::OPTION_NAME, array() );
		$demo_day = isset( $settings['demo_day'] ) ? absint( $settings['demo_day'] ) : 0;
		return $demo_day >= 1 && $demo_day <= 3;
	}

	/**
	 * Gets the current local user's answer for a day.
	 *
	 * @param int $day Quiz day.
	 * @return string
	 */
	private function get_answer_for_day( int $day ): string {
		$user_id = function_exists( 'pc_get_local_access_user_id' ) ? pc_get_local_access_user_id() : 0;
		if ( 0 === $user_id ) {
			return '';
		}

		$answers = get_option( $this->is_demo_mode() ? self::DEMO_ANSWERS_OPTION : self::ANSWERS_OPTION, array() );
		$answers = is_array( $answers ) ? $answers : array();
		return isset( $answers[ $user_id ][ $day ] ) && is_string( $answers[ $user_id ][ $day ] )
			? sanitize_key( $answers[ $user_id ][ $day ] )
			: '';
	}

	/**
	 * Saves the current local user's answer for a day.
	 *
	 * @param int    $day    Quiz day.
	 * @param string $answer Answer key.
	 * @return void
	 */
	private function save_answer( int $day, string $answer ): void {
		$user_id = pc_get_local_access_user_id();
		$option  = $this->is_demo_mode() ? self::DEMO_ANSWERS_OPTION : self::ANSWERS_OPTION;
		$answers = get_option( $option, array() );
		$answers = is_array( $answers ) ? $answers : array();
		$answers[ $user_id ][ $day ] = sanitize_key( $answer );
		update_option( $option, $answers, false );
	}

	/**
	 * Returns example questions that are not part of the calendar.
	 *
	 * @return array<int, array{question: string, answers: array<string, string>, correct: string}>
	 */
	private function get_demo_questions(): array {
		return array(
			1 => array(
				'question' => __( 'Hvor bor julemanden ifølge den klassiske fortælling?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'På Nordpolen', 'julekalender-quiz' ),
					'b' => __( 'På Månen', 'julekalender-quiz' ),
					'c' => __( 'I Alperne', 'julekalender-quiz' ),
				),
				'correct' => 'a',
			),
			2 => array(
				'question' => __( 'Hvilken dato fejres Lucia traditionelt?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( '1. december', 'julekalender-quiz' ),
					'b' => __( '13. december', 'julekalender-quiz' ),
					'c' => __( '24. december', 'julekalender-quiz' ),
				),
				'correct' => 'b',
			),
			3 => array(
				'question' => __( 'Hvad hedder rensdyret med den lysende røde tud?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Rudolf', 'julekalender-quiz' ),
					'b' => __( 'Buller', 'julekalender-quiz' ),
					'c' => __( 'Kvik', 'julekalender-quiz' ),
				),
				'correct' => 'a',
			),
		);
	}

	/**
	 * Returns the daily question set.
	 *
	 * @return array<int, array{question: string, answers: array<string, string>, correct: string}>
	 */
	private function get_questions(): array {
		return array(
			1 => array(
				'question' => __( 'Hvilket land grænser både op til Norge og Rusland?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Sverige', 'julekalender-quiz' ),
					'b' => __( 'Finland', 'julekalender-quiz' ),
					'c' => __( 'Estland', 'julekalender-quiz' ),
				),
				'correct'  => 'b',
			),
			2 => array(
				'question' => __( 'Hvilken helgen er Luciaoptoget opkaldt efter?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Lucia af Syrakus', 'julekalender-quiz' ),
					'b' => __( 'Birgitta af Sverige', 'julekalender-quiz' ),
					'c' => __( 'Cecilia af Rom', 'julekalender-quiz' ),
				),
				'correct'  => 'a',
			),
			3 => array(
				'question' => __( 'Hvilken flod løber gennem Budapest?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Rhinen', 'julekalender-quiz' ),
					'b' => __( 'Elben', 'julekalender-quiz' ),
					'c' => __( 'Donau', 'julekalender-quiz' ),
				),
				'correct'  => 'c',
			),
			4 => array(
				'question' => __( 'Hvad hedder den italienske juleskikkelse, der ifølge traditionen kommer med gaver omkring helligtrekonger?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'La Befana', 'julekalender-quiz' ),
					'b' => __( 'Sankt Lucia', 'julekalender-quiz' ),
					'c' => __( 'Frau Holle', 'julekalender-quiz' ),
				),
				'correct'  => 'a',
			),
			5 => array(
				'question' => __( 'Hvilket stræde adskiller Europa fra Afrika mellem Spanien og Marokko?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Gibraltarstrædet', 'julekalender-quiz' ),
					'b' => __( 'Bosporus', 'julekalender-quiz' ),
					'c' => __( 'Øresund', 'julekalender-quiz' ),
				),
				'correct'  => 'a',
			),
			6 => array(
				'question' => __( 'Hvilken by forbindes traditionelt med Jesu fødsel?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Nazaret', 'julekalender-quiz' ),
					'b' => __( 'Jeriko', 'julekalender-quiz' ),
					'c' => __( 'Betlehem', 'julekalender-quiz' ),
				),
				'correct'  => 'c',
			),
			7 => array(
				'question' => __( 'Hvad hedder den største sø i Afrika målt på overfladeareal?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Victoriasøen', 'julekalender-quiz' ),
					'b' => __( 'Tanganyikasøen', 'julekalender-quiz' ),
					'c' => __( 'Malawisøen', 'julekalender-quiz' ),
				),
				'correct'  => 'a',
			),
			8 => array(
				'question' => __( 'Hvad hedder den tyske julekage med tørret frugt, som ofte er dækket af flormelis?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Brezel', 'julekalender-quiz' ),
					'b' => __( 'Stollen', 'julekalender-quiz' ),
					'c' => __( 'Schwarzwälder Kirschtorte', 'julekalender-quiz' ),
				),
				'correct'  => 'b',
			),
			9 => array(
				'question' => __( 'Hvilket land har flest lande som direkte naboer i Sydamerika?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Argentina', 'julekalender-quiz' ),
					'b' => __( 'Peru', 'julekalender-quiz' ),
					'c' => __( 'Brasilien', 'julekalender-quiz' ),
				),
				'correct'  => 'c',
			),
			10 => array(
				'question' => __( 'Hvem skrev fortællingen om Ebenezer Scrooge i “Et juleeventyr”?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Charles Dickens', 'julekalender-quiz' ),
					'b' => __( 'H.C. Andersen', 'julekalender-quiz' ),
					'c' => __( 'Charles Perrault', 'julekalender-quiz' ),
				),
				'correct'  => 'a',
			),
			11 => array(
				'question' => __( 'Hvilken øgruppe tilhører Ecuador?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Azorerne', 'julekalender-quiz' ),
					'b' => __( 'Kanarieøerne', 'julekalender-quiz' ),
					'c' => __( 'Galápagosøerne', 'julekalender-quiz' ),
				),
				'correct'  => 'c',
			),
			12 => array(
				'question' => __( 'Hvilken plante er det traditionelt at kysse under ved juletid?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Kristtorn', 'julekalender-quiz' ),
					'b' => __( 'Julestjerne', 'julekalender-quiz' ),
					'c' => __( 'Mistelten', 'julekalender-quiz' ),
				),
				'correct'  => 'c',
			),
			13 => array(
				'question' => __( 'Hvad hedder hovedstaden i New Zealand?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Wellington', 'julekalender-quiz' ),
					'b' => __( 'Auckland', 'julekalender-quiz' ),
					'c' => __( 'Christchurch', 'julekalender-quiz' ),
				),
				'correct'  => 'a',
			),
			14 => array(
				'question' => __( 'Hvilket land kommer den traditionelle julesang “Glade jul” oprindeligt fra?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Danmark', 'julekalender-quiz' ),
					'b' => __( 'Østrig', 'julekalender-quiz' ),
					'c' => __( 'England', 'julekalender-quiz' ),
				),
				'correct'  => 'b',
			),
			15 => array(
				'question' => __( 'Hvilket hav ligger mellem Italien og Balkanhalvøen?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Det Ægæiske Hav', 'julekalender-quiz' ),
					'b' => __( 'Det Tyrrhenske Hav', 'julekalender-quiz' ),
					'c' => __( 'Adriaterhavet', 'julekalender-quiz' ),
				),
				'correct'  => 'c',
			),
			16 => array(
				'question' => __( 'Hvad hedder det islandske gavebringende følge, som besøger børn i dagene op til jul?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'De syv dværge', 'julekalender-quiz' ),
					'b' => __( 'De 13 julesvende', 'julekalender-quiz' ),
					'c' => __( 'De tre vise mænd', 'julekalender-quiz' ),
				),
				'correct'  => 'b',
			),
			17 => array(
				'question' => __( 'Hvilket land ligger helt omsluttet af Sydafrika?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Botswana', 'julekalender-quiz' ),
					'b' => __( 'Lesotho', 'julekalender-quiz' ),
					'c' => __( 'Eswatini', 'julekalender-quiz' ),
				),
				'correct'  => 'b',
			),
			18 => array(
				'question' => __( 'Hvilken gave i fortællingen om de vise mænd er en aromatisk harpiks?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Guld', 'julekalender-quiz' ),
					'b' => __( 'Sølv', 'julekalender-quiz' ),
					'c' => __( 'Myrra', 'julekalender-quiz' ),
				),
				'correct'  => 'c',
			),
			19 => array(
				'question' => __( 'Hvilken af disse floder løber ud i Sortehavet?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Donau', 'julekalender-quiz' ),
					'b' => __( 'Seinen', 'julekalender-quiz' ),
					'c' => __( 'Po', 'julekalender-quiz' ),
				),
				'correct'  => 'a',
			),
			20 => array(
				'question' => __( 'Hvilket land forbindes særligt med julefiguren Krampus?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Portugal', 'julekalender-quiz' ),
					'b' => __( 'Østrig', 'julekalender-quiz' ),
					'c' => __( 'Irland', 'julekalender-quiz' ),
				),
				'correct'  => 'b',
			),
			21 => array(
				'question' => __( 'Hvilken bjergkæde danner en stor del af grænsen mellem Spanien og Frankrig?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Alperne', 'julekalender-quiz' ),
					'b' => __( 'Karpaterne', 'julekalender-quiz' ),
					'c' => __( 'Pyrenæerne', 'julekalender-quiz' ),
				),
				'correct'  => 'c',
			),
			22 => array(
				'question' => __( 'Hvilken komponist skrev balletten “Nøddeknækkeren”?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Johann Strauss den yngre', 'julekalender-quiz' ),
					'b' => __( 'Edvard Grieg', 'julekalender-quiz' ),
					'c' => __( 'Pjotr Tjajkovskij', 'julekalender-quiz' ),
				),
				'correct'  => 'c',
			),
			23 => array(
				'question' => __( 'Hvilken hovedstad ligger ved floden Vltava?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Bratislava', 'julekalender-quiz' ),
					'b' => __( 'Prag', 'julekalender-quiz' ),
					'c' => __( 'Warszawa', 'julekalender-quiz' ),
				),
				'correct'  => 'b',
			),
			24 => array(
				'question' => __( 'Hvilken dansk forfatter skrev eventyret “Grantræet”?', 'julekalender-quiz' ),
				'answers'  => array(
					'a' => __( 'Karen Blixen', 'julekalender-quiz' ),
					'b' => __( 'Herman Bang', 'julekalender-quiz' ),
					'c' => __( 'H.C. Andersen', 'julekalender-quiz' ),
				),
				'correct'  => 'c',
			),
		);
	}
}
