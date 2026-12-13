<?php
/**
 * Which courier region the store belongs to. The couriers built in (Steadfast, and later Pathao and RedX) work in
 * Bangladesh only, so they are shown only to stores based in Bangladesh, or to stores whose owner chose to show them.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Couriers;

defined( 'ABSPATH' ) || exit;

final class Region {

	const OPTION = 'stcp_show_bd_couriers';

	/**
	 * Country code of the store's base location, e.g. "BD" (empty when WooCommerce is not ready).
	 */
	public static function store_country(): string {
		if ( ! function_exists( 'wc_get_base_location' ) ) {
			return '';
		}
		$base = wc_get_base_location();

		return isset( $base['country'] ) ? (string) $base['country'] : '';
	}

	/**
	 * The country's name for messages ("Bangladesh"), or the code when WooCommerce does not know it.
	 */
	public static function store_country_name(): string {
		$code = self::store_country();
		$all  = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_countries() : array();

		return isset( $all[ $code ] ) ? (string) $all[ $code ] : $code;
	}

	/**
	 * True when the owner chose to show the Bangladesh couriers although the store is elsewhere.
	 */
	public static function chosen(): bool {
		return 'yes' === get_option( self::OPTION, 'no' );
	}

	public static function choose( bool $show ): void {
		update_option( self::OPTION, $show ? 'yes' : 'no', false );
	}

	/**
	 * Should the Bangladesh couriers be offered? Yes for a store based in Bangladesh, or when the owner chose so.
	 * A site that already has courier keys saved keeps them (see Steadfast::available()).
	 */
	public static function bangladesh(): bool {
		$show = 'BD' === self::store_country() || self::chosen();

		/**
		 * Show or hide the Bangladesh couriers.
		 *
		 * @param bool $show True to offer them.
		 */
		return (bool) apply_filters( 'stcp_show_bangladesh_couriers', $show );
	}
}
