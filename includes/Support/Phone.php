<?php
/**
 * Bangladeshi mobile numbers: one canonical form (01XXXXXXXXX) so blocklists and limits match however a customer types it.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Support;

defined( 'ABSPATH' ) || exit;

final class Phone {

	/**
	 * Digits only; +880 / 880 / 0088 prefixes and a missing leading zero are fixed.
	 * Numbers that are not Bangladeshi come back as plain digits.
	 */
	public static function normalize( string $raw ): string {
		$digits = (string) preg_replace( '/\D+/', '', $raw );

		if ( 0 === strpos( $digits, '00880' ) ) {
			$digits = substr( $digits, 2 );
		}
		if ( 0 === strpos( $digits, '880' ) && 13 === strlen( $digits ) ) {
			$digits = '0' . substr( $digits, 3 );
		} elseif ( 10 === strlen( $digits ) && '1' === $digits[0] ) {
			$digits = '0' . $digits;
		}

		return $digits;
	}

	/**
	 * A valid Bangladeshi mobile number: 01 + operator digit 3-9 + 8 digits.
	 */
	public static function is_valid_bd( string $raw ): bool {
		return 1 === preg_match( '/^01[3-9]\d{8}$/', self::normalize( $raw ) );
	}
}
