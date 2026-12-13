<?php
/**
 * What a product costs the shop (the "cost price"), kept in the product's own meta so it works without any WooCommerce
 * setting. When WooCommerce's Cost of Goods Sold feature is on, the same figure is written there too, so the two agree.
 *
 * An order line keeps the unit cost it had when the line was made, so changing a cost later does not rewrite the profit
 * of past orders. A line made before that (or before a cost was set) uses the product's cost as it is now, and an order
 * with a product that has no cost at all is reported as missing a cost.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Support;

defined( 'ABSPATH' ) || exit;

final class Cost {

	const META = '_stcp_cost_price';
	const ITEM = '_stcp_unit_cost';

	/**
	 * The current cost of each product looked at in this request (product id => cost or null), so a report over
	 * thousands of order lines does not load the same product again for every line.
	 *
	 * @var array<int, float|null>
	 */
	private static $now = array();

	public static function register(): void {
		add_action( 'woocommerce_new_order_item', array( __CLASS__, 'snapshot' ), 10, 3 );
	}

	/**
	 * The cost of one unit, or null when none was set. A variation without a cost of its own uses its parent's.
	 */
	public static function get( \WC_Product $product ): ?float {
		$value = $product->get_meta( self::META, true );

		if ( '' === (string) $value && $product->get_parent_id() ) {
			$parent = wc_get_product( $product->get_parent_id() );
			$value  = $parent ? $parent->get_meta( self::META, true ) : '';
		}

		return '' === (string) $value ? null : (float) $value;
	}

	/**
	 * Set (or clear, with null) the cost on a product that will be saved by the caller.
	 */
	public static function set( \WC_Product $product, ?float $value ): void {
		self::$now = array();
		if ( null === $value ) {
			$product->delete_meta_data( self::META );
		} else {
			$product->update_meta_data( self::META, wc_format_decimal( $value ) );
		}

		if ( self::wc_enabled() && method_exists( $product, 'set_cogs_value' ) ) {
			$product->set_cogs_value( $value );
		}
	}

	/**
	 * Whether WooCommerce's own Cost of Goods Sold feature is turned on.
	 */
	public static function wc_enabled(): bool {
		return class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' )
			&& \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'cost_of_goods_sold' );
	}

	/**
	 * When an order line is made, keep the unit cost it has now.
	 *
	 * @param int                   $item_id  Order item id.
	 * @param \WC_Order_Item|object $item     The item.
	 * @param int                   $order_id Order id.
	 */
	public static function snapshot( $item_id, $item, $order_id ): void {
		unset( $order_id );

		if ( ! $item instanceof \WC_Order_Item_Product ) {
			return;
		}

		$product = $item->get_product();
		$cost    = $product instanceof \WC_Product ? self::get( $product ) : null;

		if ( null !== $cost && '' === (string) wc_get_order_item_meta( (int) $item_id, self::ITEM, true ) ) {
			wc_add_order_item_meta( (int) $item_id, self::ITEM, wc_format_decimal( $cost ), true );
		}
	}

	/**
	 * The cost of an order's goods and whether some line had no known cost.
	 *
	 * @return array{cost: float, missing: bool}
	 */
	public static function of_order( \WC_Order $order ): array {
		$total   = 0.0;
		$missing = false;

		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}

			$unit = $item->get_meta( self::ITEM, true );

			if ( '' === (string) $unit ) {
				$id = (int) ( $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id() );
				if ( ! array_key_exists( $id, self::$now ) ) {
					$product          = $item->get_product();
					self::$now[ $id ] = $product instanceof \WC_Product ? self::get( $product ) : null;
				}
				$unit = self::$now[ $id ];
			}

			if ( null === $unit || '' === (string) $unit ) {
				$missing = true;
				continue;
			}

			$total += (float) $unit * (float) $item->get_quantity();
		}

		return array(
			'cost'    => $total,
			'missing' => $missing,
		);
	}
}
