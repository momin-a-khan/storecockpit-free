<?php
/**
 * The courier booking saved on an order (order meta `_stcp_courier`), through the CRUD API.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Shipping;

defined( 'ABSPATH' ) || exit;

final class Booking {

	const META = '_stcp_courier';

	/**
	 * @return array<string, mixed>|null
	 */
	public static function get( \WC_Order $order ): ?array {
		$data = $order->get_meta( self::META );

		return is_array( $data ) && ! empty( $data['courier'] ) ? $data : null;
	}

	/**
	 * @param array<string, mixed> $data Booking record.
	 */
	public static function save( \WC_Order $order, array $data ): void {
		$order->update_meta_data( self::META, $data );
		$order->save();
	}

	public static function clear( \WC_Order $order ): void {
		$order->delete_meta_data( self::META );
		$order->save();
	}
}
