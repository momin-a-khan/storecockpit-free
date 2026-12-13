<?php
/**
 * Settings storage. Scope 'general' lives in `stcp_settings`; a module's scope in `stcp_settings_{module}`.
 * Only keys that have a default are stored, and values are cast to the type of their default.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit;

use StoreCockpit\Support\Secrets;

defined( 'ABSPATH' ) || exit;

final class Settings {

	const GENERAL = 'general';

	/**
	 * Values that are kept encrypted in the database (see Support\Secrets): scope => keys. The courier keys; the
	 * webhook token is left out on purpose, the owner has to copy it to Steadfast.
	 */
	const SECRETS = array(
		'steadfast' => array( 'api_key', 'secret_key' ),
		'pathao'    => array( 'client_id', 'client_secret', 'access_token', 'refresh_token' ),
		'redx'      => array( 'token' ),
	);

	public static function option_name( string $scope ): string {
		return self::GENERAL === $scope ? 'stcp_settings' : 'stcp_settings_' . $scope;
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults( string $scope = self::GENERAL ): array {
		$base = self::GENERAL === $scope
			? array(
				// Off by default: nothing is deleted without the owner's consent.
				'delete_data_on_uninstall' => false,
			)
			: array();

		return (array) apply_filters( 'stcp_settings_defaults_' . $scope, $base );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function all( string $scope = self::GENERAL ): array {
		$defaults = self::defaults( $scope );
		$saved    = get_option( self::option_name( $scope ), array() );

		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$all = array_merge( $defaults, array_intersect_key( $saved, $defaults ) );

		foreach ( self::SECRETS[ $scope ] ?? array() as $key ) {
			if ( isset( $all[ $key ] ) && is_string( $all[ $key ] ) ) {
				$all[ $key ] = Secrets::decrypt( $all[ $key ] );
			}
		}

		return $all;
	}

	/**
	 * @param mixed $default_value Returned when the key is unknown.
	 * @return mixed
	 */
	public static function get( string $key, $default_value = null, string $scope = self::GENERAL ) {
		$all = self::all( $scope );

		return array_key_exists( $key, $all ) ? $all[ $key ] : $default_value;
	}

	/**
	 * Save the given values; unknown keys are ignored.
	 *
	 * @param array<string, mixed> $values New values.
	 * @return array<string, mixed> The settings after saving.
	 */
	public static function update( string $scope, array $values ): array {
		$defaults = self::defaults( $scope );
		$current  = self::all( $scope );

		foreach ( $defaults as $key => $default_value ) {
			if ( array_key_exists( $key, $values ) ) {
				$current[ $key ] = self::cast( $values[ $key ], $default_value, $key );
			}
		}

		$stored = $current;

		foreach ( self::SECRETS[ $scope ] ?? array() as $key ) {
			if ( isset( $stored[ $key ] ) && is_string( $stored[ $key ] ) ) {
				$stored[ $key ] = Secrets::encrypt( $stored[ $key ] );
			}
		}

		update_option( self::option_name( $scope ), $stored, self::GENERAL === $scope ? null : false );

		return $current;
	}

	/**
	 * Once: encrypt secrets that an older version saved as plain text. Reading already works for both forms, so
	 * nothing breaks if this has not run yet.
	 */
	public static function encrypt_saved(): void {
		foreach ( array_keys( self::SECRETS ) as $scope ) {
			$saved = get_option( self::option_name( $scope ), null );

			if ( ! is_array( $saved ) ) {
				continue;
			}

			$changed = false;

			foreach ( self::SECRETS[ $scope ] as $key ) {
				if ( isset( $saved[ $key ] ) && is_string( $saved[ $key ] ) && '' !== $saved[ $key ] && ! Secrets::is_encrypted( $saved[ $key ] ) ) {
					$saved[ $key ] = Secrets::encrypt( $saved[ $key ] );
					$changed       = true;
				}
			}

			if ( $changed ) {
				update_option( self::option_name( $scope ), $saved, false );
			}
		}
	}

	/**
	 * @param mixed $value         Incoming value.
	 * @param mixed  $default_value Default that decides the type.
	 * @param string $key           Key; "*_url" is kept as a URL, "*_multiline" keeps line breaks.
	 * @return mixed
	 */
	private static function cast( $value, $default_value, string $key ) {
		if ( is_array( $default_value ) ) {
			return is_array( $value ) ? array_values( array_unique( array_map( 'sanitize_text_field', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) ) ) ) : $default_value;
		}
		if ( is_bool( $default_value ) ) {
			return rest_sanitize_boolean( $value );
		}
		if ( is_int( $default_value ) ) {
			return (int) $value;
		}
		if ( is_float( $default_value ) ) {
			return (float) $value;
		}

		if ( ! is_scalar( $value ) ) {
			return $default_value;
		}
		if ( '_url' === substr( $key, -4 ) ) {
			return esc_url_raw( (string) $value );
		}
		if ( '_multiline' === substr( $key, -10 ) ) {
			return sanitize_textarea_field( (string) $value );
		}

		return sanitize_text_field( (string) $value );
	}
}
