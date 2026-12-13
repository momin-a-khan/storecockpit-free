<?php
/**
 * Phone numbers in one canonical form, so blocklists and order limits match however a customer types the number.
 *
 * Bangladesh keeps its local form (01XXXXXXXXX), which is what earlier versions stored. Every other country gets its
 * international digits without the plus (447700900123 for a UK number typed as 07700 900123 or +44 7700 900123).
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Support;

defined( 'ABSPATH' ) || exit;

final class Phone {

	/**
	 * Digits only, in the canonical form of the number's country.
	 *
	 * @param string $raw     The number as typed.
	 * @param string $country Two-letter country of the customer; empty means the store's own country.
	 */
	public static function normalize( string $raw, string $country = '' ): string {
		$raw     = trim( $raw );
		$digits  = (string) preg_replace( '/\D+/', '', $raw );
		$country = '' !== $country ? strtoupper( $country ) : self::base_country();
		$abroad  = 0 === strpos( $raw, '+' );

		if ( 0 === strpos( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
			$abroad = true;
		}

		// A Bangladeshi number, however it arrives: +880 / 880 / 0088 prefixes and a missing leading zero are fixed.
		if ( 0 === strpos( $digits, '880' ) && 13 === strlen( $digits ) ) {
			return '0' . substr( $digits, 3 );
		}
		if ( 'BD' === $country && ! $abroad ) {
			return 10 === strlen( $digits ) && '1' === $digits[0] ? '0' . $digits : $digits;
		}
		if ( $abroad || '' === $digits ) {
			return $digits;
		}

		$code = self::calling_code( $country );
		if ( '' === $code ) {
			return $digits;
		}
		if ( '0' === $digits[0] ) {
			return $code . substr( $digits, 1 );
		}

		// Typed with the country code but without the plus (447700900123): already international.
		return 0 === strpos( $digits, $code ) && strlen( $digits ) > strlen( $code ) + 6 ? $digits : $code . $digits;
	}

	/**
	 * A valid Bangladeshi mobile number: 01 + operator digit 3-9 + 8 digits.
	 */
	public static function is_valid_bd( string $raw ): bool {
		return 1 === preg_match( '/^01[3-9]\d{8}$/', self::normalize( $raw, 'BD' ) );
	}

	/**
	 * Whether a number looks usable. Bangladesh is checked strictly (operator digit and length); other countries only
	 * for what every country shares: digits, spaces and the usual separators, 6 to 15 digits (the international limit).
	 *
	 * @param string $raw     The number as typed.
	 * @param string $country Two-letter country of the customer; empty means the store's own country.
	 */
	public static function is_valid( string $raw, string $country = '' ): bool {
		$country = '' !== $country ? strtoupper( $country ) : self::base_country();

		if ( 'BD' === $country ) {
			return self::is_valid_bd( $raw );
		}
		if ( 1 !== preg_match( '/^\+?[\d\s().\-\/]+$/', trim( $raw ) ) ) {
			return false;
		}
		$length = strlen( (string) preg_replace( '/\D+/', '', $raw ) );

		return $length >= 6 && $length <= 15;
	}

	/**
	 * The store's own country, when WooCommerce is there to say.
	 */
	private static function base_country(): string {
		return function_exists( 'WC' ) && WC() && WC()->countries ? (string) WC()->countries->get_base_country() : '';
	}

	/**
	 * The country's calling code as digits ("44"), or '' when WooCommerce does not know it. A country that shares a
	 * code with others (the United States) gives its first one.
	 */
	private static function calling_code( string $country ): string {
		if ( '' === $country || ! function_exists( 'WC' ) || ! WC() || ! WC()->countries ) {
			return '';
		}
		$code = WC()->countries->get_country_calling_code( $country );
		$code = is_array( $code ) ? (string) reset( $code ) : (string) $code;

		return (string) preg_replace( '/\D+/', '', $code );
	}
}
