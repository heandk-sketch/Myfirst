<?php
/**
 * Isolated administrator-only Julekalender Quiz functional checks.
 *
 * @package PluginControllerTest
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PCT_Julekalender_Test_Redirect extends Exception {}
class PCT_Julekalender_Test_Die extends Exception {}

function pct_julekalender_test_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

/**
 * Run the real form handler until its redirect, without leaving the test page.
 */
function pct_julekalender_test_submit( callable $handler ): void {
	try {
		$handler();
		throw new RuntimeException( 'The form did not redirect.' );
	} catch ( PCT_Julekalender_Test_Redirect $exception ) {
		// The redirect marks the end of a successful form submission.
	}
}

/**
 * @return array<int, array{label: string, passed: bool, detail: string}>|WP_Error
 */
function pct_julekalender_run_tests() {
	if ( ! function_exists( 'pc_get_local_access_user_id' ) || ! function_exists( 'pc_local_user_can_access' ) ||
		! pc_get_local_access_user_id() || ! pc_local_user_can_access( 'julekalender-quiz' ) ) {
		return new WP_Error( 'julekalender_access', __( 'Sign in through the Plugin Controller app launcher as a local user with Julekalender Quiz access, then return to this page.', 'plugin-controller-test' ) );
	}

	$user_id = pc_get_local_access_user_id();
	$quiz    = new JKQ_Quiz();
	$values  = array(
		'jkq_settings'            => array( 'intro' => 'Test introduction', 'demo_day' => '1' ),
		'jkq_participant_consent' => array(),
		'jkq_demo_answers'        => array(),
		'jkq_demo_scores'         => array(),
		'jkq_daily_answers_v2'    => array( $user_id => array( 1 => 'b' ) ),
		'jkq_scores_v2'           => array( $user_id => array( 1 => 'wrong' ) ),
	);
	$filters = array();
	foreach ( array_keys( $values ) as $option ) {
		$read = static function () use ( &$values, $option ) {
			return $values[ $option ];
		};
		$write = static function ( $value, $old_value ) use ( &$values, $option ) {
			$values[ $option ] = $value;
			return $old_value;
		};
		add_filter( 'pre_option_' . $option, $read, PHP_INT_MAX );
		add_filter( 'pre_update_option_' . $option, $write, PHP_INT_MAX, 2 );
		$filters[ $option ] = array( $read, $write );
	}
	$prevent_write = static function ( $value, $option, $old_value ) use ( &$values ) {
		return array_key_exists( $option, $values ) ? $old_value : $value;
	};
	$redirect = static function (): void {
		throw new PCT_Julekalender_Test_Redirect();
	};
	$die_handler = static function (): string {
		return 'pct_julekalender_test_die';
	};
	add_filter( 'pre_update_option', $prevent_write, PHP_INT_MAX, 3 );
	add_filter( 'wp_redirect', $redirect, PHP_INT_MAX );
	add_filter( 'wp_die_handler', $die_handler, PHP_INT_MAX );

	$old_post = $_POST;
	$old_get  = $_GET;
	$_POST    = array();
	$_GET     = array();
	$results  = array();
	$step     = 'Check shortcode and hooks';
	$passed   = static function ( string $label ) use ( &$results ): void {
		$results[] = array( 'label' => $label, 'passed' => true, 'detail' => '' );
	};

	try {
		pct_julekalender_test_assert( shortcode_exists( 'julekalender_quiz' ), 'The quiz shortcode is not registered.' );
		foreach ( array( 'handle_answer', 'handle_consent', 'handle_intro' ) as $method ) {
			$hooks = $GLOBALS['wp_filter']['init'] ?? null;
			$found = false;
			if ( $hooks instanceof WP_Hook ) {
				foreach ( $hooks->callbacks as $callbacks ) {
					foreach ( $callbacks as $callback ) {
						$fn = $callback['function'];
						if ( is_array( $fn ) && $fn[0] instanceof JKQ_Quiz && $method === $fn[1] ) {
							$found = true;
						}
					}
				}
			}
			pct_julekalender_test_assert( $found, 'Missing init handler: ' . $method );
		}
		$passed( $step );

		$step = 'Consent and introduction';
		pct_julekalender_test_assert( str_contains( $quiz->render_shortcode(), 'jkq_consent_submit' ), 'The consent form was not shown.' );
		$_POST = array(
			'jkq_submit' => '1',
			'jkq_answer' => 'a',
			'jkq_nonce'  => wp_create_nonce( 'jkq_answer' ),
		);
		try {
			$quiz->handle_answer();
			throw new RuntimeException( 'An answer without consent was accepted.' );
		} catch ( PCT_Julekalender_Test_Die $exception ) {
			pct_julekalender_test_assert( 403 === $exception->getCode(), 'Missing consent returned the wrong error.' );
		}
		pct_julekalender_test_assert( empty( $values['jkq_demo_answers'] ) && empty( $values['jkq_demo_scores'] ), 'An answer without consent was saved.' );
		$_POST = array(
			'jkq_consent_submit'  => '1',
			'jkq_consent_confirm' => '1',
			'jkq_consent_nonce'   => wp_create_nonce( 'jkq_consent' ),
		);
		pct_julekalender_test_submit( array( $quiz, 'handle_consent' ) );
		pct_julekalender_test_assert( isset( $values['jkq_participant_consent'][ $user_id ] ), 'Consent was not saved.' );
		$_POST = array();
		$_GET  = array( 'jkq_intro' => 'show' );
		pct_julekalender_test_assert( str_contains( $quiz->render_shortcode(), 'Test introduction' ), 'The introduction was not shown.' );
		$_GET = array( 'jkq_intro' => 'continue' );
		pct_julekalender_test_assert( str_contains( $quiz->render_shortcode(), 'name="jkq_answer"' ), 'The example question was not shown.' );
		$passed( $step );

		$step = 'Reject invalid answers';
		$_POST = array(
			'jkq_submit' => '1',
			'jkq_answer' => 'a',
			'jkq_nonce'  => 'invalid',
			'jkq_day'    => '1',
			'jkq_mode'   => 'demo',
		);
		$quiz->handle_answer();
		pct_julekalender_test_assert( empty( $values['jkq_demo_answers'] ) && empty( $values['jkq_demo_scores'] ), 'An invalid nonce saved an answer.' );
		$_POST['jkq_nonce'] = wp_create_nonce( 'jkq_answer' );
		$_POST['jkq_day']   = '2';
		try {
			$quiz->handle_answer();
			throw new RuntimeException( 'An outdated question was accepted.' );
		} catch ( PCT_Julekalender_Test_Die $exception ) {
			pct_julekalender_test_assert( 409 === $exception->getCode(), 'An outdated question returned the wrong error.' );
		}
		pct_julekalender_test_assert( empty( $values['jkq_demo_answers'] ) && empty( $values['jkq_demo_scores'] ), 'An outdated question saved an answer.' );
		$_POST['jkq_day']  = '1';
		$_POST['jkq_mode'] = 'daily';
		try {
			$quiz->handle_answer();
			throw new RuntimeException( 'An outdated quiz mode was accepted.' );
		} catch ( PCT_Julekalender_Test_Die $exception ) {
			pct_julekalender_test_assert( 409 === $exception->getCode(), 'An outdated quiz mode returned the wrong error.' );
		}
		$_POST['jkq_mode']   = 'demo';
		$_POST['jkq_answer'] = 'invalid';
		$quiz->handle_answer();
		pct_julekalender_test_assert( empty( $values['jkq_demo_answers'] ) && empty( $values['jkq_demo_scores'] ), 'An invalid answer was saved.' );
		$passed( $step );

		$step = 'Save correct answer';
		$_POST['jkq_answer'] = 'a';
		pct_julekalender_test_submit( array( $quiz, 'handle_answer' ) );
		pct_julekalender_test_assert( 'a' === ( $values['jkq_demo_answers'][ $user_id ][1] ?? null ) && 'correct' === ( $values['jkq_demo_scores'][ $user_id ][1] ?? null ), 'The correct answer or point was not saved.' );
		$passed( $step );

		$step = 'Prevent duplicate answer';
		$_POST['jkq_answer'] = 'b';
		pct_julekalender_test_submit( array( $quiz, 'handle_answer' ) );
		pct_julekalender_test_assert( 'a' === ( $values['jkq_demo_answers'][ $user_id ][1] ?? null ) && 'correct' === ( $values['jkq_demo_scores'][ $user_id ][1] ?? null ), 'A second answer replaced the first.' );
		pct_julekalender_test_assert( ! str_contains( $quiz->render_shortcode(), 'name="jkq_answer"' ), 'The answered question still accepts answers.' );
		$passed( $step );

		$step = 'Save wrong answer';
		$values['jkq_settings']['demo_day'] = '2';
		$_POST['jkq_day']    = '2';
		$_POST['jkq_answer'] = 'a';
		pct_julekalender_test_submit( array( $quiz, 'handle_answer' ) );
		pct_julekalender_test_assert( 'a' === ( $values['jkq_demo_answers'][ $user_id ][2] ?? null ) && 'wrong' === ( $values['jkq_demo_scores'][ $user_id ][2] ?? null ), 'The wrong answer was not recorded correctly.' );
		$passed( $step );

		$step = 'Display test standings';
		$_GET = array( 'jkq_view' => 'standings' );
		$html = $quiz->render_shortcode();
		pct_julekalender_test_assert( str_contains( $html, 'jkq-standings-table' ) && str_contains( $html, '2/3' ) && str_contains( $html, '<td>1</td>' ), 'Test standings did not show one point and two answers.' );
		$passed( $step );

		$step = 'Keep real results separate';
		pct_julekalender_test_assert( array( $user_id => array( 1 => 'b' ) ) === $values['jkq_daily_answers_v2'] && array( $user_id => array( 1 => 'wrong' ) ) === $values['jkq_scores_v2'], 'Example answers changed real quiz results.' );
		$values['jkq_settings']['demo_day'] = '0';
		$html = $quiz->render_shortcode();
		pct_julekalender_test_assert( str_contains( $html, '1/24' ) && str_contains( $html, '<td>0</td>' ), 'Real standings include example answers.' );
		$passed( $step );
	} catch ( Throwable $exception ) {
		$results[] = array( 'label' => $step, 'passed' => false, 'detail' => $exception->getMessage() );
	} finally {
		$_POST = $old_post;
		$_GET  = $old_get;
		remove_filter( 'pre_update_option', $prevent_write, PHP_INT_MAX );
		remove_filter( 'wp_redirect', $redirect, PHP_INT_MAX );
		remove_filter( 'wp_die_handler', $die_handler, PHP_INT_MAX );
		foreach ( $filters as $option => $callbacks ) {
			remove_filter( 'pre_option_' . $option, $callbacks[0], PHP_INT_MAX );
			remove_filter( 'pre_update_option_' . $option, $callbacks[1], PHP_INT_MAX );
		}
	}

	return $results;
}

function pct_julekalender_test_die( $message, $title = '', $args = array() ): void {
	throw new PCT_Julekalender_Test_Die( wp_strip_all_tags( (string) $message ), (int) ( $args['response'] ?? 500 ) );
}
