<?php
/**
 * Ranking quiz functionality.
 *
 * @package RangeringQuiz
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the Plugin Controller integration and renders the quiz shortcode.
 */
class RQ_Quiz {

	private const ACCESS_KEY   = 'rangering-quiz';
	private const SETTINGS_SLUG = 'rangering-quiz-settings';
	private const OPTION_NAME  = 'rq_settings';
	private const DB_VERSION   = '9';

	private static function countries_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'rq_countries';
	}

	private static function animals_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'rq_animals';
	}

	private static function inventions_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'rq_inventions';
	}

	/**
	 * Loads the bundled data used to seed the database.
	 *
	 * @param string $filename Data filename.
	 * @return array
	 */
	private static function load_seed_data( string $filename ): array {
		$file = RQ_PLUGIN_DIR . 'hemmeligheder' . DIRECTORY_SEPARATOR . $filename;
		if ( ! is_readable( $file ) ) {
			wp_die( esc_html__( 'Quizens datafil mangler eller kan ikke læses. Kontrollér pluginets mappe hemmeligheder.', 'rangering-quiz' ), '', array( 'response' => 500 ) );
		}
		$data = require $file;
		if ( ! is_array( $data ) || empty( $data ) ) {
			wp_die( esc_html__( 'Quizens datafil er ugyldig. Kontrollér pluginets mappe hemmeligheder.', 'rangering-quiz' ), '', array( 'response' => 500 ) );
		}
		return $data;
	}

	/**
	 * Creates the data tables and inserts missing starter data.
	 *
	 * @return void
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();

		$countries_table = self::countries_table();
		dbDelta(
			"CREATE TABLE $countries_table (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				country_code CHAR(2) NOT NULL,
				country_name VARCHAR(191) NOT NULL,
				land_area BIGINT UNSIGNED NOT NULL,
				population BIGINT UNSIGNED NOT NULL,
				gdp_usd_millions BIGINT UNSIGNED DEFAULT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY country_code (country_code)
			) $charset;"
		);

		$animals_table = self::animals_table();
		dbDelta(
			"CREATE TABLE $animals_table (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				animal_key VARCHAR(64) NOT NULL,
				animal_name VARCHAR(191) NOT NULL,
				icon_key VARCHAR(16) NOT NULL,
				weight_kg DECIMAL(12,5) NOT NULL,
				speed_kmh DECIMAL(8,2) NOT NULL,
				lifespan_years DECIMAL(8,2) NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY animal_key (animal_key)
			) $charset;"
		);

		$inventions_table = self::inventions_table();
		dbDelta(
			"CREATE TABLE $inventions_table (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				invention_key VARCHAR(64) NOT NULL,
				invention_name VARCHAR(191) NOT NULL,
				invention_year SMALLINT UNSIGNED NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY invention_key (invention_key)
			) $charset;"
		);

		self::seed_countries();
		self::seed_animals();
		self::seed_inventions();
		update_option( 'rq_db_version', self::DB_VERSION );
	}

	/**
	 * Inserts missing invention milestones without overwriting existing rows.
	 *
	 * @return void
	 */
	private static function seed_inventions(): void {
		global $wpdb;

		foreach ( self::load_seed_data( 'opfindelser.php' ) as $invention ) {
			$existing = $wpdb->get_var(
				$wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::inventions_table() . ' WHERE invention_key = %s', $invention[0] )
			);
			if ( null === $existing ) {
				wp_die( esc_html__( 'Opfindelserne kunne ikke indlæses fra databasen.', 'rangering-quiz' ), '', array( 'response' => 500 ) );
			}
			if ( 0 < (int) $existing ) {
				continue;
			}
			$inserted = $wpdb->insert(
				self::inventions_table(),
				array(
					'invention_key'  => $invention[0],
					'invention_name' => $invention[1],
					'invention_year' => $invention[2],
				),
				array( '%s', '%s', '%d' )
			);
			if ( false === $inserted ) {
				wp_die( esc_html__( 'Opfindelserne kunne ikke gemmes i databasen.', 'rangering-quiz' ), '', array( 'response' => 500 ) );
			}
		}
	}

	/**
	 * Inserts missing animal data without overwriting existing rows.
	 *
	 * @return void
	 */
	private static function seed_animals(): void {
		global $wpdb;

		foreach ( self::load_seed_data( 'dyr.php' ) as $animal ) {
			$existing = $wpdb->get_var(
				$wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::animals_table() . ' WHERE animal_key = %s', $animal[0] )
			);
			if ( null === $existing ) {
				wp_die( esc_html__( 'Dyredata kunne ikke indlæses fra databasen.', 'rangering-quiz' ), '', array( 'response' => 500 ) );
			}
			if ( 0 < (int) $existing ) {
				continue;
			}
			$inserted = $wpdb->insert(
				self::animals_table(),
				array(
					'animal_key'     => $animal[0],
					'animal_name'    => $animal[1],
					'icon_key'       => $animal[5],
					'weight_kg'      => number_format( $animal[2], 5, '.', '' ),
					'speed_kmh'      => number_format( $animal[3], 2, '.', '' ),
					'lifespan_years' => number_format( $animal[4], 2, '.', '' ),
				),
				array( '%s', '%s', '%s', '%s', '%s', '%s' )
			);
			if ( false === $inserted ) {
				wp_die( esc_html__( 'Dyredata kunne ikke gemmes i databasen.', 'rangering-quiz' ), '', array( 'response' => 500 ) );
			}
		}
	}

	/**
	 * Adds World Bank 2023 figures without overwriting existing country data.
	 *
	 * @return void
	 */
	private static function seed_countries(): void {
		global $wpdb;

		$countries = self::load_seed_data( 'lande.php' );
		foreach ( $countries as $country ) {
			$existing = $wpdb->get_var(
				$wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::countries_table() . ' WHERE country_code = %s', $country[0] )
			);
			if ( null === $existing ) {
				wp_die( esc_html__( 'Landedata kunne ikke indlæses fra databasen.', 'rangering-quiz' ), '', array( 'response' => 500 ) );
			}
			if ( 0 < (int) $existing ) {
				$updated = $wpdb->update(
					self::countries_table(),
					array( 'gdp_usd_millions' => $country[4] ),
					array(
						'country_code'     => $country[0],
						'gdp_usd_millions' => null,
					),
					array( '%d' ),
					array( '%s', '%d' )
				);
				if ( false === $updated ) {
					wp_die( esc_html__( 'BNP-data kunne ikke gemmes i databasen.', 'rangering-quiz' ), '', array( 'response' => 500 ) );
				}
				continue;
			}
			$inserted = $wpdb->insert(
				self::countries_table(),
				array(
					'country_code'     => $country[0],
					'country_name'     => $country[1],
					'land_area'        => $country[2],
					'population'       => $country[3],
					'gdp_usd_millions' => $country[4],
				),
				array( '%s', '%s', '%d', '%d', '%d' )
			);
			if ( false === $inserted ) {
				wp_die( esc_html__( 'Landedata kunne ikke gemmes i databasen.', 'rangering-quiz' ), '', array( 'response' => 500 ) );
			}
		}
	}

	/**
	 * Registers the quiz, assets, and Plugin Controller pages.
	 *
	 * @return void
	 */
	public function init(): void {
		if ( self::DB_VERSION !== get_option( 'rq_db_version' ) ) {
			self::install();
		}

		add_option(
			self::OPTION_NAME,
			array(
				'intro' => __( 'Rangér de fire muligheder fra mindst til størst. Der er ingen tidsbegrænsning — tag dig god tid.', 'rangering-quiz' ),
			),
			'',
			false
		);

		pc_register_access_plugin(
			self::ACCESS_KEY,
			__( 'Rangering Quiz', 'rangering-quiz' ),
			'rangering_quiz',
			array(
				'192' => RQ_PLUGIN_URL . 'assets/images/icon.svg?ver=' . RQ_PLUGIN_VERSION,
			),
			RQ_PLUGIN_FILE
		);
		if ( function_exists( 'pc_register_app_menu' ) ) {
			pc_register_app_menu( self::ACCESS_KEY, array( $this, 'get_menu_links' ), '☰', __( 'Quizmenu', 'rangering-quiz' ) );
		}
		pc_register_settings_page(
			array(
				'slug'        => self::SETTINGS_SLUG,
				'title'       => __( 'Rangering Quiz', 'rangering-quiz' ),
				'option_name' => self::OPTION_NAME,
				'fields'      => array(
					array(
						'id'          => 'intro',
						'label'       => __( 'Introduktion', 'rangering-quiz' ),
						'type'        => 'textarea',
						'description' => __( 'Teksten vises over spørgsmålene.', 'rangering-quiz' ),
					),
				),
			)
		);

		wp_register_style(
			'rq-quiz',
			RQ_PLUGIN_URL . 'assets/css/rq-quiz.css',
			array(),
			RQ_PLUGIN_VERSION
		);
		wp_register_script(
			'rq-quiz',
			RQ_PLUGIN_URL . 'assets/js/rq-quiz.js',
			array(),
			RQ_PLUGIN_VERSION,
			true
		);
		add_action( 'wp_ajax_rq_check_answer', array( $this, 'handle_check_answer' ) );
		add_action( 'wp_ajax_nopriv_rq_check_answer', array( $this, 'handle_check_answer' ) );
		add_action( 'wp_ajax_rq_generate_country_question', array( $this, 'handle_generate_country_question' ) );
		add_action( 'wp_ajax_nopriv_rq_generate_country_question', array( $this, 'handle_generate_country_question' ) );
		add_shortcode( 'rangering_quiz', array( $this, 'render_shortcode' ) );
	}

	/**
	 * Adds a direct return link while the Plugin Controller about view is open.
	 *
	 * @return array<int, array{label: string, url: string}>
	 */
	public function get_menu_links(): array {
		$app_view = isset( $_GET['pc_app_view'] ) && is_string( $_GET['pc_app_view'] )
			? sanitize_key( wp_unslash( $_GET['pc_app_view'] ) )
			: '';
		if ( 'about' !== $app_view ) {
			return array();
		}

		return array(
			array(
				'label' => __( 'Tilbage til quizzen', 'rangering-quiz' ),
				'url'   => remove_query_arg( 'pc_app_view' ),
			),
		);
	}

	/**
	 * Renders the ranking quiz.
	 *
	 * @return string
	 */
	public function render_shortcode(): string {
		if ( ! function_exists( 'pc_get_local_access_user_id' ) || ! function_exists( 'pc_render_local_access_form' ) || ! function_exists( 'pc_local_user_can_access' ) ) {
			return '<p>' . esc_html__( 'Rangering Quiz kræver, at Plugin Controller er aktivt.', 'rangering-quiz' ) . '</p>';
		}

		if ( 0 === pc_get_local_access_user_id() ) {
			return pc_render_local_access_form();
		}

		if ( ! pc_local_user_can_access( self::ACCESS_KEY ) ) {
			return '<p>' . esc_html__( 'Din bruger har ikke adgang til Rangering Quiz.', 'rangering-quiz' ) . '</p>';
		}

		wp_enqueue_style( 'rq-quiz' );
		wp_enqueue_script( 'rq-quiz' );
		wp_localize_script(
			'rq-quiz',
			'rqQuiz',
			array(
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'nonce'         => wp_create_nonce( 'rq_check_answer' ),
				'generateNonce' => wp_create_nonce( 'rq_generate_country_question' ),
				'correct'       => __( 'Helt korrekt! Alle fire muligheder står i rigtig rækkefølge.', 'rangering-quiz' ),
				'partial'       => __( '%s af 4 muligheder står på den rigtige plads. Se den korrekte rækkefølge herunder.', 'rangering-quiz' ),
				'checking'      => __( 'Tjekker svar …', 'rangering-quiz' ),
				'requestError'  => __( 'Svaret kunne ikke tjekkes. Prøv igen.', 'rangering-quiz' ),
				'progress'      => __( 'Spørgsmål %1$s af %2$s', 'rangering-quiz' ),
				'generateError' => __( 'Et nyt spørgsmål kunne ikke oprettes. Prøv igen.', 'rangering-quiz' ),
			)
		);

		$settings = get_option( self::OPTION_NAME, array() );
		$intro    = isset( $settings['intro'] ) && is_string( $settings['intro'] )
			? $settings['intro']
			: '';

		ob_start();
		?>
		<div class="rq-quiz">
			<header class="rq-quiz__header">
				<div class="rq-quiz__heading">
					<h2><?php esc_html_e( 'Rangering Quiz', 'rangering-quiz' ); ?></h2>
					<div class="rq-quiz__badge" aria-hidden="true">
						<span></span><span></span><span></span><span></span>
					</div>
				</div>
				<?php if ( '' !== trim( $intro ) ) : ?>
					<p><?php echo esc_html( $intro ); ?></p>
				<?php endif; ?>
			</header>

			<form class="rq-generate" hidden>
				<label><?php esc_html_e( 'Opret en ny rangering', 'rangering-quiz' ); ?>
					<select name="statistic">
						<optgroup label="<?php esc_attr_e( 'Lande', 'rangering-quiz' ); ?>">
						<option value="area"><?php esc_html_e( 'Landareal', 'rangering-quiz' ); ?></option>
						<option value="population"><?php esc_html_e( 'Befolkningstal', 'rangering-quiz' ); ?></option>
						<option value="density"><?php esc_html_e( 'Befolkningstæthed', 'rangering-quiz' ); ?></option>
						<option value="gdp"><?php esc_html_e( 'Samlet BNP', 'rangering-quiz' ); ?></option>
						</optgroup>
						<optgroup label="<?php esc_attr_e( 'Dyr', 'rangering-quiz' ); ?>">
						<option value="animalweight"><?php esc_html_e( 'Voksenvægt', 'rangering-quiz' ); ?></option>
						<option value="animalspeed"><?php esc_html_e( 'Tophastighed', 'rangering-quiz' ); ?></option>
						<option value="animallife"><?php esc_html_e( 'Levetid i naturen', 'rangering-quiz' ); ?></option>
						</optgroup>
						<optgroup label="<?php esc_attr_e( 'Opfindelser', 'rangering-quiz' ); ?>">
						<option value="inventionyear"><?php esc_html_e( 'Årstal', 'rangering-quiz' ); ?></option>
						</optgroup>
					</select>
				</label>
				<button type="submit" class="rq-generate__button"><?php esc_html_e( 'Nyt spørgsmål', 'rangering-quiz' ); ?></button>
				<button type="button" class="rq-generate__button rq-generate__random"><?php esc_html_e( 'Tilfældig kategori', 'rangering-quiz' ); ?></button>
				<p class="rq-generate__feedback" aria-live="polite"></p>
			</form>
			<nav class="rq-question-nav" aria-label="<?php esc_attr_e( 'Quiznavigation', 'rangering-quiz' ); ?>" hidden>
				<button type="button" class="rq-nav-button" data-rq-previous disabled><?php esc_html_e( 'Forrige spørgsmål', 'rangering-quiz' ); ?></button>
				<p class="rq-question-progress" aria-live="polite"></p>
				<button type="button" class="rq-nav-button rq-nav-button--next" data-rq-next><?php esc_html_e( 'Næste spørgsmål', 'rangering-quiz' ); ?></button>
			</nav>
			<noscript><p><?php esc_html_e( 'Aktivér JavaScript for at oprette og besvare spørgsmål.', 'rangering-quiz' ); ?></p></noscript>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Renders a generated question.
	 *
	 * @param array<string, mixed> $question Question to render.
	 * @return string
	 */
	private function render_question( array $question ): string {
		$icons = array(
			'african-elephant'   => '🐘',
			'african-wild-dog'   => '🐕',
			'american-bison'     => '🦬',
			'armadillo'          => '🦔',
			'asian-elephant'     => '🐘',
			'barn-owl'           => '🦉',
			'beluga'             => '🐳',
			'blue-footed-booby'  => '🐦',
			'blue-whale'         => '🐋',
			'bottlenose-dolphin' => '🐬',
			'camel'              => '🐪',
			'capybara'           => '🐹',
			'cassowary'          => '🐦',
			'cheetah'            => '🐆',
			'chimpanzee'         => '🐒',
			'common-warthog'     => '🐗',
			'cougar'             => '🐈',
			'coyote'             => '🐺',
			'desert-tortoise'    => '🐢',
			'dragonfly'          => '🪰',
			'dugong'             => '🦭',
			'eagle'              => '🦅',
			'emperor-penguin'    => '🐧',
			'emu'                => '🦤',
			'galapagos-tortoise' => '🐢',
			'giant-anteater'     => '🐜',
			'giraffe'            => '🦒',
			'gorilla'            => '🦍',
			'great-white-shark'  => '🦈',
			'greater-rhea'       => '🦃',
			'grizzly-bear'       => '🐻',
			'harbor-seal'        => '🦭',
			'harpy-eagle'        => '🦅',
			'hippopotamus'       => '🦛',
			'humpback-whale'     => '🐋',
			'jaguar'             => '🐆',
			'kingfisher'         => '🐦',
			'komodo-dragon'      => '🦎',
			'leafcutter-ant'     => '🐜',
			'leopard'            => '🐆',
			'lion'               => '🦁',
			'mallard'            => '🦆',
			'sea-lion'           => '🦭',
			'moorish-idol'       => '🐠',
			'moose'              => '🫎',
			'orca'               => '🐋',
			'ostrich'            => '🦤',
			'puffin'             => '🐧',
			'tuna'               => '🐟',
			'whale-shark'        => '🦈',
			'fox'                => '🦊',
			'gila-monster'       => '🦎',
			'hammerhead-shark'   => '🦈',
			'kangaroo'           => '🦘',
			'manatee'            => '🐋',
			'mandrill'           => '🐒',
			'narwhal'            => '🐳',
			'okapi'              => '🦓',
			'olive-baboon'       => '🐒',
			'otter'              => '🦦',
			'owl'                => '🦉',
			'peacock'            => '🦚',
			'polar-bear'         => '🐻‍❄️',
			'pronghorn'          => '🦌',
			'rhinoceros'         => '🦏',
			'roadrunner'         => '🐦',
			'sea-turtle'         => '🐢',
			'snow-leopard'       => '🐆',
			'spotted-hyena'      => '🐕',
			'swan'               => '🦢',
			'tasmanian-devil'    => '🐾',
			'tiger'              => '🐅',
			'walrus'             => '🦭',
			'wandering-albatross' => '🐦',
			'zebra'              => '🦓',
		);
		ob_start();
		?>
				<section class="rq-question" data-question-key="<?php echo esc_attr( $question['key'] ); ?>" aria-labelledby="<?php echo esc_attr( $question['key'] ); ?>-title" hidden>
					<h3 id="<?php echo esc_attr( $question['key'] ); ?>-title" tabindex="-1"><?php echo esc_html( $question['title'] ); ?></h3>
					<p class="rq-question__instruction"><?php echo esc_html( $question['instruction'] ); ?></p>
					<p class="rq-drag-hint">
						<span class="rq-drag-hint__desktop"><?php esc_html_e( 'Træk i et svar med musen, eller brug Op/Ned-knapperne.', 'rangering-quiz' ); ?></span>
						<span class="rq-drag-hint__phone"><?php esc_html_e( 'Træk i håndtaget for at flytte et svar, eller brug Op/Ned-knapperne.', 'rangering-quiz' ); ?></span>
					</p>
					<ol class="rq-items">
						<?php foreach ( $question['items'] as $item_index => $item ) : ?>
							<li class="rq-item" data-item-id="<?php echo esc_attr( (string) $item['id'] ); ?>">
								<span class="rq-item__handle" aria-hidden="true">&#8942;&#8942;</span>
								<?php if ( isset( $item['icon'], $icons[ $item['icon'] ] ) ) : ?>
									<button type="button" class="rq-item__icon" aria-pressed="false" aria-label="<?php echo esc_attr( sprintf( __( 'Forstør eller formindsk ikonet for %s', 'rangering-quiz' ), $item['label'] ) ); ?>"><span aria-hidden="true"><?php echo esc_html( $icons[ $item['icon'] ] ); ?></span></button>
								<?php endif; ?>
								<div class="rq-item__main">
									<span class="rq-item__label"><?php echo esc_html( $item['label'] ); ?></span>
									<span class="rq-item__scale" aria-hidden="true">
										<span></span><span></span><span></span><span></span>
									</span>
								</div>
								<span class="rq-item__controls">
									<button type="button" class="rq-move rq-move--up" aria-label="<?php echo esc_attr( sprintf( __( 'Flyt %s op', 'rangering-quiz' ), $item['label'] ) ); ?>"><?php esc_html_e( 'Op', 'rangering-quiz' ); ?></button>
									<button type="button" class="rq-move rq-move--down" aria-label="<?php echo esc_attr( sprintf( __( 'Flyt %s ned', 'rangering-quiz' ), $item['label'] ) ); ?>"><?php esc_html_e( 'Ned', 'rangering-quiz' ); ?></button>
								</span>
							</li>
						<?php endforeach; ?>
					</ol>
					<button type="button" class="rq-check"><?php esc_html_e( 'Tjek rækkefølgen', 'rangering-quiz' ); ?></button>
					<p class="rq-feedback" aria-live="polite"></p>
					<ol class="rq-correct-order" hidden></ol>
					<p class="rq-source" hidden></p>
				</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Creates a random ranking question without exposing its answer values.
	 *
	 * @return void
	 */
	public function handle_generate_country_question(): void {
		check_ajax_referer( 'rq_generate_country_question', 'nonce' );
		$this->require_quiz_access();

		$statistic = isset( $_POST['statistic'] ) && is_string( $_POST['statistic'] )
			? sanitize_key( wp_unslash( $_POST['statistic'] ) )
			: '';
		if ( ! in_array( $statistic, array( 'area', 'population', 'density', 'gdp', 'animalweight', 'animalspeed', 'animallife', 'inventionyear' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Vælg en gyldig kategori.', 'rangering-quiz' ) ), 400 );
		}

		global $wpdb;
		$is_animal = str_starts_with( $statistic, 'animal' );
		$query = match ( true ) {
			$is_animal => 'SELECT id, animal_name AS country_name, animal_key AS icon_key, weight_kg, speed_kmh, lifespan_years FROM ' . self::animals_table(),
			'inventionyear' === $statistic => 'SELECT id, invention_name AS country_name, invention_year FROM ' . self::inventions_table(),
			default => 'SELECT id, country_name, land_area, population, gdp_usd_millions FROM ' . self::countries_table(),
		};
		$rows = $wpdb->get_results( $query, ARRAY_A );
		if ( null === $rows ) {
			wp_send_json_error( array( 'message' => __( 'Data kunne ikke indlæses fra databasen.', 'rangering-quiz' ) ), 500 );
		}
		shuffle( $rows );
		$chosen = array();
		$values = array();
		foreach ( $rows as $row ) {
			$value = $this->ranking_statistic_value( $row, $statistic );
			if ( null === $value || in_array( $value, $values, true ) ) {
				continue;
			}
			$chosen[] = $row;
			$values[] = $value;
			if ( 4 === count( $chosen ) ) {
				break;
			}
		}
		if ( 4 !== count( $chosen ) ) {
			wp_send_json_error( array( 'message' => __( 'Der er ikke nok muligheder med forskellige værdier til at oprette et spørgsmål.', 'rangering-quiz' ) ), 500 );
		}

		$ids     = array_map( 'intval', wp_list_pluck( $chosen, 'id' ) );
		$payload = 'rqg-' . $statistic . '-' . implode( '-', $ids ) . '-' . strtolower( wp_generate_password( 12, false, false ) );
		$key     = $payload . '-' . $this->question_signature( $payload );
		$items   = array();
		foreach ( $chosen as $row ) {
			$item = array(
				'id'    => (int) $row['id'],
				'label' => $row['country_name'],
			);
			if ( $is_animal ) {
				$item['icon'] = $row['icon_key'];
			}
			$items[] = $item;
		}
		$question = array(
			'key'         => $key,
			'title'       => match ( $statistic ) {
				'area'       => __( 'Geografi: Rangér efter landareal', 'rangering-quiz' ),
				'population' => __( 'Geografi: Rangér efter befolkningstal', 'rangering-quiz' ),
				'density'    => __( 'Geografi: Rangér efter befolkningstæthed', 'rangering-quiz' ),
				'gdp'        => __( 'Geografi: Rangér efter samlet BNP', 'rangering-quiz' ),
				'animalweight' => __( 'Dyr: Rangér efter voksenvægt', 'rangering-quiz' ),
				'animalspeed'  => __( 'Dyr: Rangér efter tophastighed', 'rangering-quiz' ),
				'animallife'   => __( 'Dyr: Rangér efter levetid', 'rangering-quiz' ),
				'inventionyear' => __( 'Opfindelser: Rangér efter årstal', 'rangering-quiz' ),
			},
			'instruction' => match ( $statistic ) {
				'area'       => __( 'Sæt landene fra mindst til størst landareal. Tallene er fra Verdensbanken, 2023.', 'rangering-quiz' ),
				'population' => __( 'Sæt landene fra færrest til flest indbyggere. Tallene er fra Verdensbanken, 2023.', 'rangering-quiz' ),
				'density'    => __( 'Sæt landene fra færrest til flest indbyggere pr. km² landareal. Beregnet ud fra Verdensbankens tal for 2023.', 'rangering-quiz' ),
				'gdp'        => __( 'Sæt landene fra lavest til højest samlet BNP i løbende amerikanske dollar. Tallene er fra Verdensbanken, 2023.', 'rangering-quiz' ),
				'animalweight' => __( 'Sæt dyrene fra lavest til højest maksimal voksenvægt. Tallene er omtrentlige.', 'rangering-quiz' ),
				'animalspeed'  => __( 'Sæt dyrene fra lavest til højest anslået tophastighed. Hastighederne kan være i løb, svømning eller flugt, inklusive styrtdyk.', 'rangering-quiz' ),
				'animallife'   => __( 'Sæt dyrene fra kortest til længst anslået maksimal levetid i naturen.', 'rangering-quiz' ),
				'inventionyear' => __( 'Sæt opfindelsernes angivne milepæle i rækkefølge fra tidligst til senest.', 'rangering-quiz' ),
			},
			'items'       => $items,
		);
		wp_send_json_success( array( 'html' => $this->render_question( $question ) ) );
	}

	private function ranking_statistic_value( array $row, string $statistic ): int|float|null {
		if ( 'inventionyear' === $statistic ) {
			$year = (int) $row['invention_year'];
			return 0 < $year ? $year : null;
		}
		return str_starts_with( $statistic, 'animal' )
			? $this->animal_statistic_value( $row, $statistic )
			: $this->country_statistic_value( $row, $statistic );
	}

	private function animal_statistic_value( array $animal, string $statistic ): ?float {
		$column = match ( $statistic ) {
			'animalweight' => 'weight_kg',
			'animalspeed'  => 'speed_kmh',
			'animallife'   => 'lifespan_years',
		};
		$value = (float) $animal[ $column ];
		return 0 < $value ? $value : null;
	}

	/**
	 * Calculates the displayed value used for both selection and scoring.
	 *
	 * @param array<string, mixed> $country Country data.
	 * @param string               $statistic Selected statistic.
	 * @return int|float|null
	 */
	private function country_statistic_value( array $country, string $statistic ): int|float|null {
		$area       = (int) $country['land_area'];
		$population = (int) $country['population'];
		if ( 'area' === $statistic ) {
			return 0 < $area ? $area : null;
		}
		if ( 'population' === $statistic ) {
			return 0 < $population ? $population : null;
		}
		if ( 'gdp' === $statistic ) {
			$gdp = (int) $country['gdp_usd_millions'];
			return 0 < $gdp ? round( $gdp / 1000, 2 ) : null;
		}
		return 0 < $area && 0 < $population ? round( $population / $area, 2 ) : null;
	}

	/**
	 * Binds generated questions to the current local user.
	 */
	private function question_signature( string $payload ): string {
		return substr( hash_hmac( 'sha256', $payload . '|' . pc_get_local_access_user_id(), wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Requires access to the quiz for AJAX requests.
	 */
	private function require_quiz_access(): void {
		if (
			! function_exists( 'pc_get_local_access_user_id' ) ||
			! function_exists( 'pc_local_user_can_access' ) ||
			0 === pc_get_local_access_user_id() ||
			! pc_local_user_can_access( self::ACCESS_KEY )
		) {
			wp_send_json_error( array( 'message' => __( 'Du har ikke adgang til Rangering Quiz.', 'rangering-quiz' ) ), 403 );
		}
	}

	/**
	 * Loads the answer for a signed generated question.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function get_ranking_answers( string $key ): array {
		if ( ! preg_match( '/^(rqg-(area|population|density|gdp|animalweight|animalspeed|animallife|inventionyear)-([0-9]+)-([0-9]+)-([0-9]+)-([0-9]+)-[a-z0-9]{12})-([a-f0-9]{32})$/', $key, $matches )
			|| ! hash_equals( $this->question_signature( $matches[1] ), $matches[7] ) ) {
			wp_send_json_error( array( 'message' => __( 'Spørgsmålet er ugyldigt. Opret et nyt spørgsmål.', 'rangering-quiz' ) ), 400 );
		}
		$ids = array_map( 'intval', array_slice( $matches, 3, 4 ) );
		if ( 4 !== count( array_unique( $ids ) ) || in_array( 0, $ids, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Spørgsmålet er ugyldigt. Opret et nyt spørgsmål.', 'rangering-quiz' ) ), 400 );
		}
		global $wpdb;
		$query = match ( true ) {
			str_starts_with( $matches[2], 'animal' ) => 'SELECT id, animal_name AS country_name, weight_kg, speed_kmh, lifespan_years FROM ' . self::animals_table(),
			'inventionyear' === $matches[2] => 'SELECT id, invention_name AS country_name, invention_year FROM ' . self::inventions_table(),
			default => 'SELECT id, country_name, land_area, population, gdp_usd_millions FROM ' . self::countries_table(),
		};
		$query .= ' WHERE id IN (%d, %d, %d, %d)';
		$rows = $wpdb->get_results( $wpdb->prepare( $query, $ids ), ARRAY_A );
		if ( null === $rows ) {
			wp_send_json_error( array( 'message' => __( 'Svaret kunne ikke tjekkes på grund af en databasefejl.', 'rangering-quiz' ) ), 500 );
		}
		if ( 4 !== count( $rows ) ) {
			wp_send_json_error( array( 'message' => __( 'Data er ændret. Opret et nyt spørgsmål.', 'rangering-quiz' ) ), 400 );
		}
		$values = array();
		foreach ( $rows as &$row ) {
			$row['value'] = $this->ranking_statistic_value( $row, $matches[2] );
			if ( null === $row['value'] || in_array( $row['value'], $values, true ) ) {
				wp_send_json_error( array( 'message' => __( 'Data er ændret. Opret et nyt spørgsmål.', 'rangering-quiz' ) ), 400 );
			}
			$values[] = $row['value'];
		}
		unset( $row );
		usort( $rows, static fn( $a, $b ) => $a['value'] <=> $b['value'] );
		$answers = array();
		foreach ( $rows as $row ) {
			$value = match ( $matches[2] ) {
				'area'       => number_format_i18n( $row['value'] ) . ' km²',
				'population' => number_format_i18n( $row['value'] ),
				'density'    => sprintf( __( '%s indbyggere pr. km²', 'rangering-quiz' ), number_format_i18n( $row['value'], 2 ) ),
				'gdp'        => sprintf( __( '%s mia. USD', 'rangering-quiz' ), number_format_i18n( $row['value'], 2 ) ),
				'animalweight' => sprintf( __( '%s kg', 'rangering-quiz' ), self::format_animal_value( $row['value'] ) ),
				'animalspeed'  => sprintf( __( '%s km/t', 'rangering-quiz' ), self::format_animal_value( $row['value'] ) ),
				'animallife'   => sprintf( __( '%s år', 'rangering-quiz' ), self::format_animal_value( $row['value'] ) ),
				'inventionyear' => (string) $row['value'],
			};
			$answers[] = array(
				'id'           => $row['id'],
				'option_label' => $row['country_name'],
				'option_value' => $value,
			);
		}
		return $answers;
	}

	private static function format_animal_value( float $value ): string {
		$decimal = rtrim( sprintf( '%.5F', $value ), '0' );
		$dot     = strpos( $decimal, '.' );
		$places  = false === $dot ? 0 : strlen( $decimal ) - $dot - 1;
		return number_format_i18n( $value, $places );
	}

	/**
	 * Checks a submitted ordering and only then returns the answer data.
	 *
	 * @return void
	 */
	public function handle_check_answer(): void {
		check_ajax_referer( 'rq_check_answer', 'nonce' );

		$this->require_quiz_access();

		$question_key = isset( $_POST['question_key'] ) && is_string( $_POST['question_key'] )
			? sanitize_key( wp_unslash( $_POST['question_key'] ) )
			: '';
		$raw_ids      = isset( $_POST['item_ids'] ) && is_array( $_POST['item_ids'] )
			? wp_unslash( $_POST['item_ids'] )
			: array();
		if ( '' === $question_key || empty( $raw_ids ) ) {
			wp_send_json_error( array( 'message' => __( 'Spørgsmålet eller rækkefølgen er ugyldig.', 'rangering-quiz' ) ), 400 );
		}

		$submitted_ids = array();
		foreach ( $raw_ids as $raw_id ) {
			if ( ! is_scalar( $raw_id ) || 0 === absint( $raw_id ) ) {
				wp_send_json_error( array( 'message' => __( 'Rækkefølgen indeholder et ugyldigt svar.', 'rangering-quiz' ) ), 400 );
			}
			$submitted_ids[] = absint( $raw_id );
		}
		if ( count( $submitted_ids ) !== count( array_unique( $submitted_ids ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Rækkefølgen indeholder det samme svar flere gange.', 'rangering-quiz' ) ), 400 );
		}

		$rows = $this->get_ranking_answers( $question_key );

		$correct_ids  = array_map( 'intval', wp_list_pluck( $rows, 'id' ) );
		$expected_ids = $correct_ids;
		$received_ids = $submitted_ids;
		sort( $expected_ids );
		sort( $received_ids );
		if ( $expected_ids !== $received_ids ) {
			wp_send_json_error( array( 'message' => __( 'Send venligst alle svarmuligheder for spørgsmålet.', 'rangering-quiz' ) ), 400 );
		}

		$correct_positions = 0;
		foreach ( $correct_ids as $index => $correct_id ) {
			if ( $correct_id === $submitted_ids[ $index ] ) {
				$correct_positions += 1;
			}
		}

		$answer_items = array();
		foreach ( $rows as $row ) {
			$answer_items[] = array(
				'id'    => (int) $row['id'],
				'label' => $row['option_label'],
				'value' => $row['option_value'],
			);
		}

		$statistic = explode( '-', $question_key )[1] ?? '';

		wp_send_json_success(
			array(
				'correctPositions' => $correct_positions,
				'correctOrder'     => $answer_items,
				'source'           => match ( $statistic ) {
					'area'         => __( 'Kilde: Verdensbanken, landareal (AG.LND.TOTL.K2), 2023. Landareal tæller ikke søer og floder med.', 'rangering-quiz' ),
					'population'   => __( 'Kilde: Verdensbanken, befolkningstal (SP.POP.TOTL), 2023.', 'rangering-quiz' ),
					'density'      => __( 'Kilde: Beregnet ud fra Verdensbankens tal for befolkning og landareal, 2023.', 'rangering-quiz' ),
					'gdp'          => __( 'Kilde: Verdensbanken, samlet BNP i løbende USD (NY.GDP.MKTP.CD), 2023.', 'rangering-quiz' ),
					'animalweight',
					'animalspeed',
					'animallife'   => __( 'Kilde: WildlifeDB-datasættet (CC BY 4.0), wildlifedb.com/dataset. Tallene er omtrentlige.', 'rangering-quiz' ),
					'inventionyear' => __( 'Kilde: PBS American Experience, Technology Timeline. Årstallene angiver de nævnte milepæle, ikke nødvendigvis den første idé til hver opfindelse.', 'rangering-quiz' ),
					default        => '',
				},
			)
		);
	}
}
