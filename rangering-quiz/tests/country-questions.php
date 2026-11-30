<?php
/**
 * Standalone regression test: php tests/country-questions.php
 */

define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );

class RQ_Test_Response extends Exception {
	public function __construct( public bool $success, public array $data, public int $status = 200 ) {
		parent::__construct();
	}
}

class RQ_Test_DB {
	public string $prefix = 'wp_';
	public bool $fail = false;
	public array $countries = array(
		array( 'id' => 1, 'country_name' => 'A', 'land_area' => 100, 'population' => 400, 'gdp_usd_millions' => 400000 ),
		array( 'id' => 2, 'country_name' => 'B', 'land_area' => 200, 'population' => 300, 'gdp_usd_millions' => 100000 ),
		array( 'id' => 3, 'country_name' => 'C', 'land_area' => 300, 'population' => 200, 'gdp_usd_millions' => 300000 ),
		array( 'id' => 4, 'country_name' => 'D', 'land_area' => 400, 'population' => 100, 'gdp_usd_millions' => 200000 ),
		array( 'id' => 5, 'country_name' => 'E', 'land_area' => 500, 'population' => 500, 'gdp_usd_millions' => 500000 ),
	);
	public array $animals = array(
		array( 'id' => 1, 'country_name' => 'A', 'icon_key' => 'barn-owl', 'weight_kg' => 0.00006, 'speed_kmh' => 10, 'lifespan_years' => 3 ),
		array( 'id' => 2, 'country_name' => 'B', 'icon_key' => 'lion', 'weight_kg' => 2, 'speed_kmh' => 50, 'lifespan_years' => 2 ),
		array( 'id' => 3, 'country_name' => 'C', 'icon_key' => 'tuna', 'weight_kg' => 3, 'speed_kmh' => 30, 'lifespan_years' => 4 ),
		array( 'id' => 4, 'country_name' => 'D', 'icon_key' => 'leafcutter-ant', 'weight_kg' => 4, 'speed_kmh' => 40, 'lifespan_years' => 1 ),
	);
	public array $inventions = array(
		array( 'id' => 1, 'country_name' => 'A', 'invention_year' => 1900 ),
		array( 'id' => 2, 'country_name' => 'B', 'invention_year' => 1800 ),
		array( 'id' => 3, 'country_name' => 'C', 'invention_year' => 2000 ),
		array( 'id' => 4, 'country_name' => 'D', 'invention_year' => 1950 ),
		array( 'id' => 5, 'country_name' => 'E', 'invention_year' => 1800 ),
	);

	public function prepare( string $query, array|string $args ): string {
		return vsprintf( str_replace( array( '%d', '%s' ), array( '%d', "'%s'" ), $query ), is_array( $args ) ? $args : array( $args ) );
	}

	public function get_results( string $query, string $format ): ?array {
		if ( $this->fail ) {
			return null;
		}
		$source = match ( true ) {
			str_contains( $query, 'rq_animals' ) => $this->animals,
			str_contains( $query, 'rq_inventions' ) => $this->inventions,
			default => $this->countries,
		};
		if ( ! str_contains( $query, 'WHERE id IN' ) ) {
			return $source;
		}
		preg_match( '/WHERE id IN \(([^)]+)\)/', $query, $matches );
		$ids    = array_map( 'intval', explode( ',', $matches[1] ) );
		$rows   = array();
		foreach ( $source as $country ) {
			if ( in_array( $country['id'], $ids, true ) ) {
				$rows[] = $country;
			}
		}
		return $rows;
	}
}

$wpdb = new RQ_Test_DB();
$rq_test_user = 1;
$rq_test_access = true;
function pc_get_local_access_user_id(): int { global $rq_test_user; return $rq_test_user; }
function pc_local_user_can_access( string $slug ): bool { global $rq_test_access; return $rq_test_access; }
function pc_render_local_access_form(): string { return 'login'; }
function wp_enqueue_style( string $handle ): void {}
function wp_enqueue_script( string $handle ): void {}
function wp_localize_script( string $handle, string $name, array $data ): void {}
function admin_url( string $path ): string { return $path; }
function wp_create_nonce( string $action ): string { return 'nonce'; }
function get_option( string $name, mixed $default ): mixed { return $default; }
function check_ajax_referer( string $action, string $name ): void {}
function wp_send_json_error( array $data, int $status = 200 ): void { throw new RQ_Test_Response( false, $data, $status ); }
function wp_send_json_success( array $data ): void { throw new RQ_Test_Response( true, $data ); }
function __( string $text, string $domain ): string { return $text; }
function esc_html_e( string $text, string $domain ): void { echo esc_html( $text ); }
function esc_attr_e( string $text, string $domain ): void { echo esc_attr( $text ); }
function esc_html( string $text ): string { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( string $text ): string { return esc_html( $text ); }
function sanitize_key( string $key ): string { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ); }
function wp_unslash( mixed $value ): mixed { return $value; }
function absint( mixed $value ): int { return abs( (int) $value ); }
function wp_list_pluck( array $rows, string $key ): array { return array_column( $rows, $key ); }
function wp_generate_password( int $length, bool $special, bool $extra ): string { return str_repeat( 'a', $length ); }
function wp_salt( string $scheme ): string { return 'test-salt'; }
function number_format_i18n( int|float $value, int $decimals = 0 ): string { return number_format( $value, $decimals ); }

require dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'class-rq-quiz.php';

function rq_test_request( callable $handler, array $post ): RQ_Test_Response {
	$_POST = $post;
	try {
		$handler();
	} catch ( RQ_Test_Response $response ) {
		return $response;
	}
	throw new RuntimeException( 'No JSON response' );
}

function rq_test_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

$quiz = new RQ_Quiz();
$wpdb->fail = true;
$markup = $quiz->render_shortcode();
rq_test_assert( str_contains( $markup, 'value="gdp"' ) && str_contains( $markup, 'rq-generate' ) && ! str_contains( $markup, 'class="rq-question"' ), 'Quiz must offer GDP without fixed questions' );
rq_test_assert( str_contains( $markup, 'type="button" class="rq-generate__button rq-generate__random"' ), 'Random category button missing or submits the form' );
rq_test_assert( str_contains( $markup, 'value="inventionyear"' ), 'Invention category missing' );
foreach ( array( 'animalweight', 'animalspeed', 'animallife' ) as $category ) {
	rq_test_assert( str_contains( $markup, 'value="' . $category . '"' ), 'Animal category missing' );
}
$wpdb->fail = false;
$generated = rq_test_request( array( $quiz, 'handle_generate_country_question' ), array( 'statistic' => 'inventionyear' ) );
rq_test_assert( $generated->success && ! preg_match( '/\b(?:1800|1900|1950|2000)\b/', $generated->data['html'] ), 'Invention generation failed or revealed a year' );
preg_match( '/data-question-key="([^"]+)"/', $generated->data['html'], $key_match );
preg_match_all( '/data-item-id="(\d+)"/', $generated->data['html'], $id_matches );
$invention_key = $key_match[1];
$invention_ids = array_map( 'intval', $id_matches[1] );
rq_test_assert( 4 === count( array_unique( $invention_ids ) ) && ! ( in_array( 2, $invention_ids, true ) && in_array( 5, $invention_ids, true ) ), 'Same-year inventions selected together' );
$expected_inventions = array_values( array_filter( $wpdb->inventions, fn( $row ) => in_array( $row['id'], $invention_ids, true ) ) );
usort( $expected_inventions, fn( $a, $b ) => $a['invention_year'] <=> $b['invention_year'] );
$checked = rq_test_request( array( $quiz, 'handle_check_answer' ), array( 'question_key' => $invention_key, 'item_ids' => array_column( $expected_inventions, 'id' ) ) );
rq_test_assert( $checked->success && 4 === $checked->data['correctPositions'] && array_map( 'strval', array_column( $expected_inventions, 'invention_year' ) ) === array_column( $checked->data['correctOrder'], 'value' ) && str_contains( $checked->data['source'], 'PBS' ), 'Invention order, years or source incorrect' );
$reversed = rq_test_request( array( $quiz, 'handle_check_answer' ), array( 'question_key' => $invention_key, 'item_ids' => array_reverse( array_column( $expected_inventions, 'id' ) ) ) );
rq_test_assert( $reversed->success && 0 === $reversed->data['correctPositions'], 'Incorrect invention order was scored as correct' );
$tampered_invention = rq_test_request( array( $quiz, 'handle_check_answer' ), array( 'question_key' => str_replace( 'inventionyear', 'area', $invention_key ), 'item_ids' => $invention_ids ) );
rq_test_assert( ! $tampered_invention->success && 400 === $tampered_invention->status, 'Changed invention category accepted' );
$missing_invention = rq_test_request( array( $quiz, 'handle_check_answer' ), array( 'question_key' => $invention_key, 'item_ids' => array_slice( $invention_ids, 0, 3 ) ) );
rq_test_assert( ! $missing_invention->success && 400 === $missing_invention->status, 'Incomplete invention answer accepted' );
$original_inventions = $wpdb->inventions;
foreach ( $wpdb->inventions as &$invention ) {
	if ( in_array( $invention['id'], array_slice( $invention_ids, 0, 2 ), true ) ) {
		$invention['invention_year'] = 1901;
	}
}
unset( $invention );
$tied_inventions = rq_test_request( array( $quiz, 'handle_check_answer' ), array( 'question_key' => $invention_key, 'item_ids' => $invention_ids ) );
rq_test_assert( ! $tied_inventions->success && 400 === $tied_inventions->status, 'Changed tied invention years accepted' );
foreach ( $wpdb->inventions as &$invention ) {
	$invention['invention_year'] = 1901;
}
unset( $invention );
$too_few_years = rq_test_request( array( $quiz, 'handle_generate_country_question' ), array( 'statistic' => 'inventionyear' ) );
rq_test_assert( ! $too_few_years->success && 500 === $too_few_years->status, 'Insufficient distinct invention years accepted' );
$wpdb->inventions = $original_inventions;
foreach ( array( 'area' => 'land_area', 'population' => 'population', 'density' => 'density', 'gdp' => 'gdp' ) as $statistic => $column ) {
	$generated = rq_test_request( array( $quiz, 'handle_generate_country_question' ), array( 'statistic' => $statistic ) );
	rq_test_assert( $generated->success, 'Generation failed: ' . $statistic );
	preg_match( '/data-question-key="([^"]+)"/', $generated->data['html'], $key_match );
	preg_match_all( '/data-item-id="(\d+)"/', $generated->data['html'], $id_matches );
	$key = $key_match[1];
	$ids = array_map( 'intval', $id_matches[1] );
	rq_test_assert( 4 === count( array_unique( $ids ) ), 'Expected four distinct countries' );
	rq_test_assert( ! str_contains( $generated->data['html'], 'rq-correct-order__value' ), 'Answer values leaked into generated markup' );

	$check = rq_test_request( array( $quiz, 'handle_check_answer' ), array( 'question_key' => $key, 'item_ids' => $ids ) );
	rq_test_assert( $check->success, 'Answer check failed' );
	$expected = array_values( array_filter( $wpdb->countries, fn( $row ) => in_array( $row['id'], $ids, true ) ) );
	$value = fn( $row ) => match ( $column ) {
		'density' => round( $row['population'] / $row['land_area'], 2 ),
		'gdp'     => round( $row['gdp_usd_millions'] / 1000, 2 ),
		default   => $row[ $column ],
	};
	usort( $expected, fn( $a, $b ) => $value( $a ) <=> $value( $b ) );
	rq_test_assert( array_column( $expected, 'id' ) === array_column( $check->data['correctOrder'], 'id' ), 'Wrong answer order' );
	if ( 'density' === $statistic ) {
		rq_test_assert( str_contains( $check->data['correctOrder'][0]['value'], number_format( $value( $expected[0] ), 2 ) . ' indbyggere pr. km²' ), 'Density value or units incorrect' );
		$original = $wpdb->countries;
		$first_id = $ids[0];
		$second_id = $ids[1];
		foreach ( $wpdb->countries as &$country ) {
			if ( in_array( $country['id'], array( $first_id, $second_id ), true ) ) {
				$country['population'] = $country['land_area'];
			}
		}
		unset( $country );
		$tied = rq_test_request( array( $quiz, 'handle_check_answer' ), array( 'question_key' => $key, 'item_ids' => $ids ) );
		rq_test_assert( ! $tied->success && 400 === $tied->status, 'Changed tied densities accepted' );
		$wpdb->countries = $original;
	}
	if ( 'gdp' === $statistic ) {
		rq_test_assert( $check->data['correctOrder'][0]['value'] === number_format( $value( $expected[0] ), 2 ) . ' mia. USD', 'GDP value or units incorrect' );
		$original = $wpdb->countries;
		foreach ( $wpdb->countries as &$country ) {
			if ( in_array( $country['id'], array_slice( $ids, 0, 2 ), true ) ) {
				$country['gdp_usd_millions'] = 100000;
			}
		}
		unset( $country );
		$tied = rq_test_request( array( $quiz, 'handle_check_answer' ), array( 'question_key' => $key, 'item_ids' => $ids ) );
		rq_test_assert( ! $tied->success && 400 === $tied->status, 'Changed tied GDP values accepted' );
		$wpdb->countries = $original;
	}
	$correct = rq_test_request( array( $quiz, 'handle_check_answer' ), array( 'question_key' => $key, 'item_ids' => array_column( $expected, 'id' ) ) );
	rq_test_assert( 4 === $correct->data['correctPositions'], 'Correct answer was not scored correctly' );
	$missing = rq_test_request( array( $quiz, 'handle_check_answer' ), array( 'question_key' => $key, 'item_ids' => array_slice( $ids, 0, 3 ) ) );
	rq_test_assert( ! $missing->success && 400 === $missing->status, 'Missing country accepted' );
	$tampered = rq_test_request( array( $quiz, 'handle_check_answer' ), array( 'question_key' => $key . '0', 'item_ids' => $ids ) );
	rq_test_assert( ! $tampered->success && 400 === $tampered->status, 'Tampered key accepted' );
	$rq_test_user = 2;
	$other_user = rq_test_request( array( $quiz, 'handle_check_answer' ), array( 'question_key' => $key, 'item_ids' => $ids ) );
	rq_test_assert( ! $other_user->success && 400 === $other_user->status, 'Other user accepted' );
	$rq_test_user = 1;
}

foreach ( array( 'animalweight' => 'weight_kg', 'animalspeed' => 'speed_kmh', 'animallife' => 'lifespan_years' ) as $statistic => $column ) {
	$generated = rq_test_request( array( $quiz, 'handle_generate_country_question' ), array( 'statistic' => $statistic ) );
	rq_test_assert( $generated->success, 'Animal generation failed' );
	preg_match( '/data-question-key="([^"]+)"/', $generated->data['html'], $key_match );
	preg_match_all( '/data-item-id="(\d+)"/', $generated->data['html'], $id_matches );
	rq_test_assert( 4 === count( $id_matches[1] ) && 4 === substr_count( $generated->data['html'], 'class="rq-item__icon"' ), 'Four animal icons required' );
	rq_test_assert( 4 === substr_count( $generated->data['html'], 'aria-pressed="false"' ), 'Animal icons must be interactive' );
	$key = $key_match[1];
	$check = rq_test_request( array( $quiz, 'handle_check_answer' ), array( 'question_key' => $key, 'item_ids' => $id_matches[1] ) );
	$changed_category = rq_test_request( array( $quiz, 'handle_check_answer' ), array( 'question_key' => str_replace( $statistic, 'area', $key ), 'item_ids' => $id_matches[1] ) );
	rq_test_assert( ! $changed_category->success && 400 === $changed_category->status, 'Animal key accepted after changing category' );
	$expected = $wpdb->animals;
	usort( $expected, fn( $a, $b ) => $a[ $column ] <=> $b[ $column ] );
	rq_test_assert( $check->success && array_column( $expected, 'id' ) === array_column( $check->data['correctOrder'], 'id' ), 'Animal ranking order incorrect' );
	$correct = rq_test_request( array( $quiz, 'handle_check_answer' ), array( 'question_key' => $key, 'item_ids' => array_column( $expected, 'id' ) ) );
	rq_test_assert( 4 === $correct->data['correctPositions'], 'Animal answer not scored correctly' );
	if ( 'animalweight' === $statistic ) {
		rq_test_assert( '0.00006 kg' === $check->data['correctOrder'][0]['value'], 'Small animal weight lost precision' );
	}
	$original_animals = $wpdb->animals;
	$wpdb->animals[0][ $column ] = $wpdb->animals[1][ $column ];
	$tied = rq_test_request( array( $quiz, 'handle_check_answer' ), array( 'question_key' => $key, 'item_ids' => $id_matches[1] ) );
	rq_test_assert( ! $tied->success && 400 === $tied->status, 'Changed tied animal values accepted' );
	$wpdb->animals = $original_animals;
}

$new_animals = array_slice( require dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'hemmeligheder' . DIRECTORY_SEPARATOR . 'dyr.php', 50 );
$render_question = new ReflectionMethod( RQ_Quiz::class, 'render_question' );
$animal_markup = $render_question->invoke(
	$quiz,
	array(
		'key'         => 'test',
		'title'       => 'Test',
		'instruction' => 'Test',
		'items'       => array_map( fn( $animal ) => array( 'id' => 1, 'label' => $animal[1], 'icon' => $animal[0] ), $new_animals ),
	)
);
rq_test_assert( 25 === substr_count( $animal_markup, 'class="rq-item__icon"' ), 'Each new animal must have an interactive icon' );

$original_animals = $wpdb->animals;
$wpdb->animals = array();
foreach ( array( 0, 1, 3, 6 ) as $index ) {
	$animal = $new_animals[ $index ];
	$wpdb->animals[] = array(
		'id'             => $index + 1,
		'country_name'   => $animal[1],
		'icon_key'       => $animal[0],
		'weight_kg'      => $animal[2],
		'speed_kmh'      => $animal[3],
		'lifespan_years' => $animal[4],
	);
}
foreach ( array( 'animalweight', 'animalspeed', 'animallife' ) as $statistic ) {
	$generated = rq_test_request( array( $quiz, 'handle_generate_country_question' ), array( 'statistic' => $statistic ) );
	preg_match( '/data-question-key="([^"]+)"/', $generated->data['html'], $key_match );
	preg_match_all( '/data-item-id="(\d+)"/', $generated->data['html'], $id_matches );
	$check = rq_test_request( array( $quiz, 'handle_check_answer' ), array( 'question_key' => $key_match[1], 'item_ids' => $id_matches[1] ) );
	rq_test_assert( $generated->success && $check->success && 4 === count( $check->data['correctOrder'] ), 'New animals must generate and score in every animal category' );
}
$wpdb->animals = $original_animals;
$wpdb->animals[0]['speed_kmh'] = 0;
$no_speed = rq_test_request( array( $quiz, 'handle_generate_country_question' ), array( 'statistic' => 'animalspeed' ) );
rq_test_assert( ! $no_speed->success && 500 === $no_speed->status, 'Missing animal speed accepted' );
$wpdb->animals = $original_animals;

$original = $wpdb->countries;
$wpdb->countries[0]['land_area'] = 0;
$density = rq_test_request( array( $quiz, 'handle_generate_country_question' ), array( 'statistic' => 'density' ) );
rq_test_assert( $density->success && ! str_contains( $density->data['html'], 'data-item-id="1"' ), 'Zero-area country selected for density' );
$wpdb->countries[1]['population'] = 201;
$wpdb->countries[4]['population'] = 503;
$tied = rq_test_request( array( $quiz, 'handle_generate_country_question' ), array( 'statistic' => 'density' ) );
rq_test_assert( ! $tied->success && 500 === $tied->status, 'Countries with equal rounded densities accepted' );
$wpdb->countries = $original;

$wpdb->countries[0]['gdp_usd_millions'] = null;
$gdp = rq_test_request( array( $quiz, 'handle_generate_country_question' ), array( 'statistic' => 'gdp' ) );
rq_test_assert( $gdp->success && ! str_contains( $gdp->data['html'], 'data-item-id="1"' ), 'Country without GDP selected' );
$wpdb->countries[1]['gdp_usd_millions'] = 100003;
$wpdb->countries[4]['gdp_usd_millions'] = 100004;
$gdp_tie = rq_test_request( array( $quiz, 'handle_generate_country_question' ), array( 'statistic' => 'gdp' ) );
rq_test_assert( ! $gdp_tie->success && 500 === $gdp_tie->status, 'Countries with equal rounded GDP accepted' );
$wpdb->countries = $original;

$invalid = rq_test_request( array( $quiz, 'handle_generate_country_question' ), array( 'statistic' => 'invalid' ) );
rq_test_assert( ! $invalid->success && 400 === $invalid->status, 'Invalid statistic accepted' );
$rq_test_access = false;
$denied = rq_test_request( array( $quiz, 'handle_generate_country_question' ), array( 'statistic' => 'area' ) );
rq_test_assert( ! $denied->success && 403 === $denied->status, 'Access denial failed' );
$rq_test_access = true;
$wpdb->fail = true;
$failure = rq_test_request( array( $quiz, 'handle_generate_country_question' ), array( 'statistic' => 'area' ) );
rq_test_assert( ! $failure->success && 500 === $failure->status, 'Database error not surfaced' );
$wpdb->fail = false;
$wpdb->countries = array_slice( $wpdb->countries, 0, 3 );
$insufficient = rq_test_request( array( $quiz, 'handle_generate_country_question' ), array( 'statistic' => 'area' ) );
rq_test_assert( ! $insufficient->success && 500 === $insufficient->status, 'Insufficient countries accepted' );
$old = rq_test_request( array( $quiz, 'handle_check_answer' ), array( 'question_key' => 'animal-weight', 'item_ids' => array( 10, 11 ) ) );
rq_test_assert( ! $old->success && 400 === $old->status, 'Old fixed question accepted' );
echo "Country question tests passed.\n";
