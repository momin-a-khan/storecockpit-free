<?php
/**
 * Finds the available couriers.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Couriers;

defined( 'ABSPATH' ) || exit;

final class CourierRegistry {

	/**
	 * @var array<string, CourierInterface>|null
	 */
	private static $couriers = null;

	/**
	 * All registered couriers, keyed by id.
	 *
	 * @return array<string, CourierInterface>
	 */
	public static function all(): array {
		if ( null !== self::$couriers ) {
			return self::$couriers;
		}

		self::$couriers = array();

		/**
		 * Register couriers. Add instances (or class names) of CourierInterface.
		 *
		 * @param array $couriers Couriers so far.
		 */
		foreach ( (array) apply_filters( 'stcp_couriers', array() ) as $item ) {
			$courier = is_string( $item ) && class_exists( $item ) ? new $item() : $item;

			if ( $courier instanceof CourierInterface ) {
				self::$couriers[ $courier->id() ] = $courier;
			}
		}

		return self::$couriers;
	}

	public static function get( string $id ): ?CourierInterface {
		$all = self::all();

		return $all[ $id ] ?? null;
	}
}
