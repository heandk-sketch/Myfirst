<?php
/**
 * Collects live notes from registered plugins for the current local user.
 *
 * @package PluginController
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PC_Plugin_Controller_Notes {
	private static array $providers = array();

	public static function register( string $slug, string $label, callable $callback ): bool {
		if ( '' === $slug || sanitize_key( $slug ) !== $slug || '' === trim( $label ) || isset( self::$providers[ $slug ] ) ) {
			_doing_it_wrong( __METHOD__, esc_html__( 'Ugyldig eller duplikeret notatkilde.', 'plugin-controller' ), PC_PLUGIN_VERSION );
			return false;
		}
		self::$providers[ $slug ] = array( 'label' => $label, 'callback' => $callback );
		return true;
	}

	/**
	 * @return array{notes: array<string, array{title: string, content: string, source: string}>, errors: array<int, string>}
	 */
	public static function get_notes(): array {
		$result = array( 'notes' => array(), 'errors' => array() );
		if ( pc_get_local_access_user_id() <= 0 ) {
			return $result;
		}
		foreach ( self::$providers as $slug => $provider ) {
			if ( ! pc_local_user_can_access( $slug ) ) {
				continue;
			}
			try {
				$notes = call_user_func( $provider['callback'] );
			} catch ( Throwable $exception ) {
				error_log( 'Plugin Controller: live note provider failed.' );
				$result['errors'][] = sprintf( __( 'Notater fra %s kunne ikke hentes.', 'plugin-controller' ), $provider['label'] );
				continue;
			}
			if ( is_wp_error( $notes ) ) {
				$result['errors'][] = $notes->get_error_message();
				continue;
			}
			$prepared = array();
			if ( is_array( $notes ) ) {
				foreach ( $notes as $note ) {
					if ( ! is_array( $note ) || ! isset( $note['id'], $note['title'], $note['content'] ) || ! is_string( $note['id'] ) || '' === $note['id'] || ! is_string( $note['title'] ) || '' === trim( $note['title'] ) || ! is_string( $note['content'] ) ) {
						$prepared = false;
						break;
					}
					$key = hash( 'sha256', $slug . "\0" . $note['id'] );
					if ( isset( $prepared[ $key ] ) ) {
						$prepared = false;
						break;
					}
					$prepared[ $key ] = array(
						'title'   => $note['title'],
						'content' => $note['content'],
						'source'  => $provider['label'],
					);
				}
			} else {
				$prepared = false;
			}
			if ( false === $prepared ) {
				error_log( 'Plugin Controller: invalid live note provider response.' );
				$result['errors'][] = sprintf( __( 'Notater fra %s kunne ikke hentes.', 'plugin-controller' ), $provider['label'] );
				continue;
			}
			$result['notes'] += $prepared;
		}
		return $result;
	}
}
