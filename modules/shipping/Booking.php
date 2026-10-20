<?php
/**
 * The courier booking saved on an order (order meta `_stcp_courier`), through the CRUD API.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Shipping;

defined( 'ABSPATH' ) || exit;

final class Booking {

	const META  = '_stcp_courier';
	const INDEX = '_stcp_courier_cid';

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
		// The consignment number on its own, so a courier's status message can be matched to its order.
		$order->update_meta_data( self::INDEX, (string) ( $data['courier'] ?? '' ) . ':' . (string) ( $data['consignment_id'] ?? '' ) );
		$order->save();
	}

	public static function clear( \WC_Order $order ): void {
		$order->delete_meta_data( self::META );
		$order->delete_meta_data( self::INDEX );
		$order->save();
	}

	/**
	 * The order that holds a courier's consignment, or null.
	 */
	public static function find( string $courier, string $consignment_id ): ?\WC_Order {
		if ( '' === $consignment_id ) {
			return null;
		}

		$ids = wc_get_orders(
			array(
				'limit'      => 1,
				'return'     => 'ids',
				'status'     => array_keys( wc_get_order_statuses() ),
				'meta_key'   => self::INDEX, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => $courier . ':' . $consignment_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		return $ids ? ( wc_get_order( (int) $ids[0] ) ?: null ) : null; // phpcs:ignore Universal.Operators.DisallowShortTernary
	}
}
