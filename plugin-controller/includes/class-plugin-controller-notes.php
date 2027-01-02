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
	 * Saves whether the current local user subscribes to an automatic note.
	 */
	public static function set_subscription( string $key, bool $enabled ): void {
		$user_id = pc_get_local_access_user_id();
		if ( $user_id <= 0 || '' === $key || sanitize_key( $key ) !== $key ) {
			return;
		}
		if ( $enabled ) {
			update_user_meta( $user_id, 'pc_note_subscription_' . $key, '1' );
		} else {
			delete_user_meta( $user_id, 'pc_note_subscription_' . $key );
		}
	}

	public static function has_subscription( string $key ): bool {
		$user_id = pc_get_local_access_user_id();
		return $user_id > 0 && '1' === get_user_meta( $user_id, 'pc_note_subscription_' . $key, true );
	}

	/**
	 * Saves a choice about the current local user's automatic notes.
	 */
	public static function set_preference( string $key, string $value ): void {
		$user_id = pc_get_local_access_user_id();
		if ( $user_id > 0 && '' !== $key && sanitize_key( $key ) === $key ) {
			update_user_meta( $user_id, 'pc_note_preference_' . $key, $value );
		}
	}

	public static function get_preference( string $key ): string {
		$user_id = pc_get_local_access_user_id();
		return $user_id > 0 ? (string) get_user_meta( $user_id, 'pc_note_preference_' . $key, true ) : '';
	}

	/**
	 * @return array{notes: array<string, array{title: string, content: string, source: string, event_start?: int, background_color?: string}>, errors: array<int, string>}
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
					if ( array_key_exists( 'event_start', $note ) && ! is_int( $note['event_start'] ) ) {
						$prepared = false;
						break;
					}
					if ( array_key_exists( 'background_color', $note ) && ( ! is_string( $note['background_color'] ) || ! preg_match( '/^#[0-9a-f]{6}$/iD', $note['background_color'] ) ) ) {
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
					if ( array_key_exists( 'event_start', $note ) ) {
						$prepared[ $key ]['event_start'] = $note['event_start'];
					}
					if ( array_key_exists( 'background_color', $note ) ) {
						$prepared[ $key ]['background_color'] = strtolower( $note['background_color'] );
					}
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
