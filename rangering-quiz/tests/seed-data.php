<?php
/**
 * Standalone regression test: php tests/seed-data.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ );
define( 'RQ_PLUGIN_DIR', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );

class RQ_Seed_Test_DB {
	public string $prefix = 'wp_';
	public array $countries = array();
	public array $animals = array();
	public array $inventions = array();
	public bool $fail_update = false;

	public function prepare( string $query, mixed ...$args ): string {
		return vsprintf( str_replace( '%s', "'%s'", $query ), $args );
	}

	public function get_var( string $query ): string {
		if ( preg_match( "/country_code = '([^']+)'/", $query, $matches ) ) {
			return isset( $this->countries[ $matches[1] ] ) ? '1' : '0';
		}
		if ( preg_match( "/animal_key = '([^']+)'/", $query, $matches ) ) {
			return isset( $this->animals[ $matches[1] ] ) ? '1' : '0';
		}
		if ( preg_match( "/invention_key = '([^']+)'/", $query, $matches ) ) {
			return isset( $this->inventions[ $matches[1] ] ) ? '1' : '0';
		}
		throw new RuntimeException( 'Unexpected query' );
	}

	public function insert( string $table, array $data, array $formats ): int {
		if ( 'wp_rq_countries' === $table ) {
			$this->countries[ $data['country_code'] ] = $data;
		} elseif ( 'wp_rq_animals' === $table ) {
			$this->animals[ $data['animal_key'] ] = $data;
		} elseif ( 'wp_rq_inventions' === $table ) {
			$this->inventions[ $data['invention_key'] ] = $data;
		} else {
			throw new RuntimeException( 'Unexpected table' );
		}
		return 1;
	}

	public function update( string $table, array $data, array $where, array $formats, array $where_formats ): int|false {
		if ( $this->fail_update ) {
			return false;
		}
		$code = $where['country_code'];
		if ( null === $this->countries[ $code ]['gdp_usd_millions'] ) {
			$this->countries[ $code ]['gdp_usd_millions'] = $data['gdp_usd_millions'];
			return 1;
		}
		return 0;
	}
}

function __( string $text, string $domain ): string { return $text; }
function esc_html__( string $text, string $domain ): string { return $text; }
function wp_die( string $message, string $title, array $args ): void { throw new RuntimeException( $message ); }

require RQ_PLUGIN_DIR . 'includes' . DIRECTORY_SEPARATOR . 'class-rq-quiz.php';

function rq_seed_test_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

$wpdb = new RQ_Seed_Test_DB();
$seed_countries = new ReflectionMethod( RQ_Quiz::class, 'seed_countries' );
$seed_countries->invoke( null );
$countries = require RQ_PLUGIN_DIR . 'hemmeligheder' . DIRECTORY_SEPARATOR . 'lande.php';
rq_seed_test_assert( 75 === count( $countries ) && 75 === count( $wpdb->countries ), 'Expected 75 distinct countries' );
foreach ( $countries as $country ) {
	rq_seed_test_assert(
		$wpdb->countries[ $country[0] ] === array(
			'country_code'     => $country[0],
			'country_name'     => $country[1],
			'land_area'        => $country[2],
			'population'       => $country[3],
			'gdp_usd_millions' => $country[4],
		),
		'Country data was not imported correctly'
	);
}
foreach ( array_slice( $countries, 50 ) as $country ) {
	unset( $wpdb->countries[ $country[0] ] );
}
$wpdb->countries['DK']['population'] = 123;
$wpdb->countries['DK']['gdp_usd_millions'] = 456;
$wpdb->countries['IS']['gdp_usd_millions'] = null;
$seed_countries->invoke( null );
rq_seed_test_assert( 75 === count( $wpdb->countries ) && 123 === $wpdb->countries['DK']['population'], 'Country upgrade failed or existing country was overwritten' );
rq_seed_test_assert( 456 === $wpdb->countries['DK']['gdp_usd_millions'], 'Existing GDP was overwritten' );
rq_seed_test_assert( $countries[1][4] === $wpdb->countries['IS']['gdp_usd_millions'], 'Missing GDP was not filled' );
$wpdb->fail_update = true;
try {
	$seed_countries->invoke( null );
	throw new RuntimeException( 'GDP update failure was not reported' );
} catch ( RuntimeException $error ) {
	rq_seed_test_assert( str_contains( $error->getMessage(), 'BNP-data' ), 'Unexpected GDP update error' );
}
$wpdb->fail_update = false;

$seed_animals = new ReflectionMethod( RQ_Quiz::class, 'seed_animals' );
$seed_animals->invoke( null );
$animals = require RQ_PLUGIN_DIR . 'hemmeligheder' . DIRECTORY_SEPARATOR . 'dyr.php';
rq_seed_test_assert( 75 === count( $animals ) && 75 === count( $wpdb->animals ), 'Expected 75 distinct animals' );
foreach ( $animals as $animal ) {
	$row = $wpdb->animals[ $animal[0] ];
	rq_seed_test_assert( $row['animal_name'] === $animal[1] && (float) $row['weight_kg'] === (float) $animal[2] && (float) $row['speed_kmh'] === (float) $animal[3] && (float) $row['lifespan_years'] === (float) $animal[4] && $row['icon_key'] === $animal[5], 'Animal data was not imported correctly' );
}
foreach ( array_slice( $animals, 50 ) as $animal ) {
	unset( $wpdb->animals[ $animal[0] ] );
}
$wpdb->animals['lion']['weight_kg'] = '111';
$seed_animals->invoke( null );
rq_seed_test_assert( '111' === $wpdb->animals['lion']['weight_kg'] && 75 === count( $wpdb->animals ), 'Animal upgrade failed or existing animal was overwritten' );

$seed_inventions = new ReflectionMethod( RQ_Quiz::class, 'seed_inventions' );
$seed_inventions->invoke( null );
$inventions = require RQ_PLUGIN_DIR . 'hemmeligheder' . DIRECTORY_SEPARATOR . 'opfindelser.php';
rq_seed_test_assert( 25 === count( $inventions ) && 25 === count( $wpdb->inventions ), 'Expected 25 distinct inventions' );
foreach ( $inventions as $invention ) {
	rq_seed_test_assert(
		$wpdb->inventions[ $invention[0] ] === array(
			'invention_key'  => $invention[0],
			'invention_name' => $invention[1],
			'invention_year' => $invention[2],
		),
		'Invention data was not imported correctly'
	);
}
unset( $wpdb->inventions['telephone'] );
$wpdb->inventions['laser']['invention_year'] = 1959;
$seed_inventions->invoke( null );
rq_seed_test_assert( 25 === count( $wpdb->inventions ) && 1959 === $wpdb->inventions['laser']['invention_year'] && isset( $wpdb->inventions['telephone'] ), 'Invention upgrade failed or existing invention was overwritten' );

$load = new ReflectionMethod( RQ_Quiz::class, 'load_seed_data' );
try {
	$load->invoke( null, 'missing.php' );
	throw new RuntimeException( 'Missing file was not reported' );
} catch ( RuntimeException $error ) {
	rq_seed_test_assert( str_contains( $error->getMessage(), 'datafil mangler' ), 'Unexpected missing-file error' );
}
echo "Seed data tests passed.\n";
