<?php
/**
 * Football subscription data.
 *
 * @package Notater
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Notater_Football {
	/**
	 * @return array<string, array{id: string, name: string, meta: string}>
	 */
	public static function clubs(): array {
		return array(
			'liverpool' => array( 'id' => '364', 'name' => 'Liverpool', 'meta' => 'notater_show_football_liverpool' ),
			'manchester-united' => array( 'id' => '360', 'name' => 'Manchester United', 'meta' => 'notater_show_football_manchester_united' ),
		);
	}

	/**
	 * @return array<int, array{id: string, title: string, content: string}>
	 */
	public static function notes( int $user_id ): array {
		$selected = array_filter(
			self::clubs(),
			static fn( array $club ): bool => '1' === get_user_meta( $user_id, $club['meta'], true )
		);
		if ( empty( $selected ) ) {
			return array();
		}

		$table = self::table();
		$notes = array();
		foreach ( $selected as $slug => $club ) {
			$base = 'https://site.api.espn.com/apis/site/v2/sports/soccer/all/teams/' . $club['id'] . '/schedule';
			$fixtures = self::request( $base . '?fixture=true', 'fixtures_' . $club['id'] );
			$results = self::request( $base, 'results_' . $club['id'] );
			$notes[] = array(
				'id'      => 'football-' . $slug,
				'title'   => $club['name'],
				'content' => implode(
					"\n\n",
					array(
						self::next_match( $fixtures, $club['id'] ),
						self::recent_results( $results, $club['id'] ),
						$table,
						__( 'Kilde: ESPN. Kamptider og resultater kan ændre sig.', 'notater' ),
					)
				),
			);
		}
		return $notes;
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	private static function request( string $url, string $key ): array|WP_Error {
		$cache_key = 'notater_football_v2_' . $key;
		$cached = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		if ( 'unavailable' === $cached ) {
			return new WP_Error( 'notater_football_request', __( 'Fodbolddata kunne ikke hentes.', 'notater' ), 503 );
		}
		$response = wp_safe_remote_request(
			$url,
			array(
				'timeout'             => 5,
				'redirection'         => 0,
				'limit_response_size' => 4194304,
				'user-agent'          => 'Notater/' . NOTATER_VERSION,
			)
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			set_transient( $cache_key, 'unavailable', 2 * MINUTE_IN_SECONDS );
			return new WP_Error( 'notater_football_request', __( 'Fodbolddata kunne ikke hentes.', 'notater' ), 503 );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			set_transient( $cache_key, 'unavailable', 2 * MINUTE_IN_SECONDS );
			return new WP_Error( 'notater_football_response', __( 'Fodbolddata kunne ikke læses.', 'notater' ), 503 );
		}
		set_transient( $cache_key, $data, 10 * MINUTE_IN_SECONDS );
		return $data;
	}

	/**
	 * @param array<string, mixed>|WP_Error $data ESPN schedule response.
	 * @return array<int, array{timestamp: int, date: string, time_known: bool, match: string, competition: string}>|WP_Error
	 */
	private static function matches( array|WP_Error $data, string $team_id, bool $finished ): array|WP_Error {
		if ( is_wp_error( $data ) || ! isset( $data['team']['id'], $data['events'] ) || $team_id !== (string) $data['team']['id'] || ! is_array( $data['events'] ) ) {
			return new WP_Error( 'notater_football_schedule', __( 'Kampe kunne ikke hentes.', 'notater' ), 503 );
		}
		$matches = array();
		$invalid = false;
		foreach ( $data['events'] as $event ) {
			$status = $event['competitions'][0]['status']['type'] ?? null;
			if ( ! is_array( $event ) || ! is_array( $status ) || ! isset( $status['name'], $status['completed'] ) ) {
				$invalid = true;
				continue;
			}
			if ( $finished ? true !== $status['completed'] : 'STATUS_SCHEDULED' !== $status['name'] ) {
				continue;
			}
			$timestamp = isset( $event['date'] ) && is_string( $event['date'] ) ? strtotime( $event['date'] ) : false;
			$competitors = $event['competitions'][0]['competitors'] ?? null;
			$teams = array();
			if ( is_array( $competitors ) ) {
				foreach ( $competitors as $competitor ) {
					if ( is_array( $competitor ) && isset( $competitor['homeAway'], $competitor['team']['id'], $competitor['team']['displayName'] ) && in_array( $competitor['homeAway'], array( 'home', 'away' ), true ) && is_string( $competitor['team']['displayName'] ) ) {
						$teams[ $competitor['homeAway'] ] = $competitor;
					}
				}
			}
			if ( false === $timestamp || ! isset( $teams['home'], $teams['away'] ) || ! in_array( $team_id, array( (string) $teams['home']['team']['id'], (string) $teams['away']['team']['id'] ), true ) ) {
				$invalid = true;
				continue;
			}
			$match = $teams['home']['team']['displayName'] . ' – ' . $teams['away']['team']['displayName'];
			if ( $finished ) {
				$home_score = $teams['home']['score']['displayValue'] ?? null;
				$away_score = $teams['away']['score']['displayValue'] ?? null;
				if ( ! is_numeric( $home_score ) || ! is_numeric( $away_score ) ) {
					$invalid = true;
					continue;
				}
				$match .= ' ' . $home_score . '–' . $away_score;
				if ( 'STATUS_FINAL_PEN' === $status['name'] ) {
					$winner = ! empty( $teams['home']['winner'] ) ? $teams['home']['team']['displayName'] : ( ! empty( $teams['away']['winner'] ) ? $teams['away']['team']['displayName'] : '' );
					$match .= '' !== $winner ? ' (' . sprintf( __( '%s vandt efter straffespark', 'notater' ), $winner ) . ')' : ' (' . __( 'afgjort efter straffespark', 'notater' ) . ')';
				}
			}
			$competition = $event['season']['displayName'] ?? '';
			$matches[] = array(
				'timestamp'   => $timestamp,
				'date'       => wp_date( ! $finished && ! empty( $event['timeValid'] ) ? 'j/n H:i' : 'j/n', $timestamp, wp_timezone() ),
				'time_known' => ! empty( $event['timeValid'] ),
				'match'      => $match,
				'competition' => is_string( $competition ) ? $competition : '',
			);
		}
		if ( $invalid ) {
			return new WP_Error( 'notater_football_schedule', __( 'Kampe kunne ikke læses.', 'notater' ), 503 );
		}
		usort( $matches, static fn( array $a, array $b ): int => $a['timestamp'] <=> $b['timestamp'] );
		return $matches;
	}

	private static function next_match( array|WP_Error $data, string $team_id ): string {
		$matches = self::matches( $data, $team_id, false );
		if ( is_wp_error( $matches ) ) {
			return __( 'Næste kamp: Kunne ikke hentes.', 'notater' );
		}
		foreach ( $matches as $match ) {
			if ( $match['timestamp'] >= time() || ( ! $match['time_known'] && wp_date( 'Y-m-d', $match['timestamp'], wp_timezone() ) === wp_date( 'Y-m-d', time(), wp_timezone() ) ) ) {
				return __( 'Næste kamp', 'notater' ) . "\n" . $match['date'] . ( $match['time_known'] ? '' : ' (' . __( 'tidspunkt ikke fastlagt', 'notater' ) . ')' ) . ' – ' . $match['match'] . ( '' !== $match['competition'] ? "\n" . $match['competition'] : '' );
			}
		}
		return __( 'Næste kamp: Ingen kommende kamp fundet.', 'notater' );
	}

	private static function recent_results( array|WP_Error $data, string $team_id ): string {
		$matches = self::matches( $data, $team_id, true );
		if ( is_wp_error( $matches ) ) {
			return __( 'Seneste resultater: Kunne ikke hentes.', 'notater' );
		}
		$matches = array_slice( array_reverse( $matches ), 0, 3 );
		if ( empty( $matches ) ) {
			return __( 'Seneste resultater: Ingen resultater fundet.', 'notater' );
		}
		$lines = array( __( 'Seneste resultater', 'notater' ) );
		foreach ( $matches as $match ) {
			$lines[] = $match['date'] . ' ' . $match['match'] . ( '' !== $match['competition'] ? ' (' . $match['competition'] . ')' : '' );
		}
		return implode( "\n", $lines );
	}

	private static function table(): string {
		$data = self::request( 'https://site.api.espn.com/apis/v2/sports/soccer/eng.1/standings', 'premier_league_table' );
		$entries = is_array( $data ) ? ( $data['children'][0]['standings']['entries'] ?? null ) : null;
		if ( ! is_array( $entries ) || empty( $entries ) ) {
			return __( 'Premier League-tabellen kunne ikke hentes.', 'notater' );
		}
		$rows = array();
		foreach ( $entries as $entry ) {
			$name = $entry['team']['displayName'] ?? null;
			$stats = array();
			if ( ! isset( $entry['stats'] ) || ! is_array( $entry['stats'] ) ) {
				return __( 'Premier League-tabellen kunne ikke læses.', 'notater' );
			}
			foreach ( $entry['stats'] as $stat ) {
				if ( is_array( $stat ) && isset( $stat['name'], $stat['value'] ) && is_string( $stat['name'] ) && is_numeric( $stat['value'] ) ) {
					$stats[ $stat['name'] ] = (int) $stat['value'];
				}
			}
			if ( ! is_string( $name ) || '' === $name || ! isset( $stats['rank'], $stats['points'], $stats['gamesPlayed'] ) ) {
				return __( 'Premier League-tabellen kunne ikke læses.', 'notater' );
			}
			$rows[] = array( 'rank' => $stats['rank'], 'text' => sprintf( '%d. %s – %d point (%d kampe)', $stats['rank'], $name, $stats['points'], $stats['gamesPlayed'] ) );
		}
		usort( $rows, static fn( array $a, array $b ): int => $a['rank'] <=> $b['rank'] );
		return __( 'Premier League', 'notater' ) . "\n" . implode( "\n", array_column( $rows, 'text' ) );
	}
}
