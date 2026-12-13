<?php
/**
 * Delivery charge rules: a default charge, optional free delivery over an amount, and named areas
 * (groups of districts) with their own charge. Stored in one option; never offered until the owner has saved it once,
 * so a half-set-up store cannot give away free delivery by accident.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Shipping;

defined( 'ABSPATH' ) || exit;

final class Rates {

	const OPTION    = 'stcp_settings_shipping_rates';
	const MAX_RULES = 30;

	public static function is_configured(): bool {
		return is_array( get_option( self::OPTION ) );
	}

	/**
	 * The countries a store can ship to, as code => name, sorted by name.
	 *
	 * @return array<string, string>
	 */
	public static function countries(): array {
		$list = WC()->countries->get_shipping_countries();
		$list = is_array( $list ) ? $list : array();
		asort( $list );

		return $list;
	}

	/**
	 * The country the charge is offered for. Rates saved before the country could be chosen were for Bangladesh;
	 * a store that has not saved anything yet starts with its own country (or the first one it ships to).
	 */
	public static function country(): string {
		$saved = get_option( self::OPTION );

		if ( is_array( $saved ) ) {
			return isset( $saved['country'] ) && '' !== $saved['country'] ? (string) $saved['country'] : 'BD';
		}

		$countries = self::countries();
		$base      = (string) WC()->countries->get_base_country();

		if ( isset( $countries[ $base ] ) ) {
			return $base;
		}

		return $countries ? (string) array_key_first( $countries ) : $base;
	}

	public static function country_name( string $code ): string {
		$all = WC()->countries->get_countries();

		return isset( $all[ $code ] ) ? html_entity_decode( (string) $all[ $code ], ENT_QUOTES, 'UTF-8' ) : $code;
	}

	/**
	 * @return array{country: string, title: string, default_charge: string, free_over: string, rules: array<int, array<string, mixed>>}
	 */
	public static function get(): array {
		$saved = get_option( self::OPTION );
		$saved = is_array( $saved ) ? $saved : array();

		return array(
			'country'        => self::country(),
			'title'          => isset( $saved['title'] ) && '' !== $saved['title'] ? (string) $saved['title'] : __( 'Delivery charge', 'storecockpit' ),
			'default_charge' => isset( $saved['default_charge'] ) ? (string) $saved['default_charge'] : '0',
			'free_over'      => isset( $saved['free_over'] ) ? (string) $saved['free_over'] : '0',
			'rules'          => isset( $saved['rules'] ) && is_array( $saved['rules'] ) ? array_values( $saved['rules'] ) : array(),
		);
	}

	/**
	 * A country's states, provinces or districts as code => name, sorted by name (empty for countries without any).
	 *
	 * @return array<string, string>
	 */
	public static function regions( string $country ): array {
		$states = WC()->countries->get_states( $country );
		$states = is_array( $states ) ? $states : array();
		asort( $states );

		return $states;
	}

	/**
	 * Check and save new rates.
	 *
	 * @param array<string, mixed> $input Posted values.
	 * @param bool                 $dry   Only check: return what would be saved, and save nothing.
	 * @return array<string, mixed>|\WP_Error The saved rates.
	 */
	public static function save( array $input, bool $dry = false ) {
		$countries = self::countries();
		$country   = sanitize_text_field( (string) ( $input['country'] ?? self::country() ) );

		if ( ! isset( $countries[ $country ] ) ) {
			return self::invalid( __( 'Choose a country you ship to.', 'storecockpit' ) );
		}

		$districts = self::regions( $country );
		$clean     = array(
			'country'        => $country,
			'title'          => mb_substr( sanitize_text_field( (string) ( $input['title'] ?? '' ) ), 0, 60 ),
			'default_charge' => self::money( $input['default_charge'] ?? null ),
			'free_over'      => self::money( $input['free_over'] ?? 0, true ),
			'rules'          => array(),
		);

		if ( null === $clean['default_charge'] || null === $clean['free_over'] ) {
			return self::invalid( __( 'Enter charges as numbers, like 60 or 120.50.', 'storecockpit' ) );
		}

		$rules = isset( $input['rules'] ) && is_array( $input['rules'] ) ? $input['rules'] : array();
		if ( count( $rules ) > self::MAX_RULES ) {
			return self::invalid( __( 'Too many areas. Please keep it to 30 or fewer.', 'storecockpit' ) );
		}

		if ( $rules && ! $districts ) {
			return self::invalid( __( 'This country has no regions to choose from, so it cannot have areas.', 'storecockpit' ) );
		}

		$used = array();
		foreach ( $rules as $rule ) {
			$rule   = is_array( $rule ) ? $rule : array();
			$name   = mb_substr( sanitize_text_field( (string) ( $rule['name'] ?? '' ) ), 0, 60 );
			$charge = self::money( $rule['charge'] ?? null );
			$codes  = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', (array) ( $rule['districts'] ?? array() ) ) ) ) ) );

			if ( '' === $name ) {
				return self::invalid( __( 'Give every area a name.', 'storecockpit' ) );
			}
			if ( null === $charge ) {
				/* translators: %s: area name */
				return self::invalid( sprintf( __( 'Enter the charge for "%s" as a number.', 'storecockpit' ), $name ) );
			}
			if ( ! $codes ) {
				/* translators: %s: area name */
				return self::invalid( sprintf( __( 'Choose at least one region for "%s".', 'storecockpit' ), $name ) );
			}

			foreach ( $codes as $code ) {
				if ( ! isset( $districts[ $code ] ) ) {
					return self::invalid( __( 'One of the regions is not valid.', 'storecockpit' ) );
				}
				if ( isset( $used[ $code ] ) ) {
					/* translators: %s: region name */
					return self::invalid( sprintf( __( '%s is in more than one area. A region can only be in one.', 'storecockpit' ), $districts[ $code ] ) );
				}
				$used[ $code ] = true;
			}

			$clean['rules'][] = array(
				'name'      => $name,
				'districts' => $codes,
				'charge'    => $charge,
			);
		}

		if ( $dry ) {
			return $clean;
		}

		update_option( self::OPTION, $clean, false );

		// WooCommerce remembers shipping quotes per cart; make it ask again.
		if ( class_exists( 'WC_Cache_Helper' ) ) {
			\WC_Cache_Helper::get_transient_version( 'shipping', true );
		}

		return self::get();
	}

	/**
	 * Charge for a destination. Null means "do not offer this method".
	 *
	 * @param string $state    Region code, e.g. BD-13.
	 * @param float  $subtotal Cart contents cost.
	 * @return array{label: string, cost: float}|null
	 */
	public static function quote( string $state, float $subtotal ): ?array {
		if ( ! self::is_configured() ) {
			return null;
		}

		$rates = self::get();
		$label = $rates['title'];
		$cost  = (float) $rates['default_charge'];

		foreach ( $rates['rules'] as $rule ) {
			if ( in_array( $state, (array) $rule['districts'], true ) ) {
				$label = (string) $rule['name'];
				$cost  = (float) $rule['charge'];
				break;
			}
		}

		$free_over = (float) $rates['free_over'];
		if ( $free_over > 0 && $subtotal >= $free_over ) {
			$label = __( 'Free delivery', 'storecockpit' );
			$cost  = 0.0;
		}

		return array(
			'label' => $label,
			'cost'  => $cost,
		);
	}

	/**
	 * @param mixed $value         Raw amount.
	 * @param bool  $blank_is_zero Treat a blank as 0.
	 * @return string|null Clean decimal string, or null if invalid.
	 */
	private static function money( $value, bool $blank_is_zero = false ): ?string {
		if ( is_string( $value ) ) {
			$value = trim( $value );
		}
		if ( '' === $value || null === $value ) {
			// A blank charge is a mistake (it would mean free delivery), except where blank naturally means "off".
			return $blank_is_zero ? '0' : null;
		}

		return is_numeric( $value ) && is_finite( (float) $value ) && (float) $value >= 0 && (float) $value <= 1000000000 ? wc_format_decimal( $value ) : null;
	}

	private static function invalid( string $message ): \WP_Error {
		return new \WP_Error( 'stcp_invalid_rates', $message, array( 'status' => 400 ) );
	}
}
