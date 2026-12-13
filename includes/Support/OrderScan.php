<?php
/**
 * For code that reads every order once (the customer list, the reports): WordPress keeps each order it loads in memory
 * for the rest of the request, about 50 KB an order, so a few thousand orders could use up a small server's memory.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Support;

defined( 'ABSPATH' ) || exit;

final class OrderScan {

	const GROUPS = array( 'orders', 'order-items', 'order_item_meta' );

	/**
	 * Call after each batch of orders has been used: lets go of what loading them put in the object cache. It does
	 * nothing when the cache cannot drop one group at a time (a persistent cache keeps its own memory, not this request's).
	 */
	public static function forget(): void {
		if ( ! function_exists( 'wp_cache_supports' ) || ! wp_cache_supports( 'flush_group' ) ) {
			return;
		}

		$groups = self::GROUPS;
		// Orders kept as posts live in the post caches, which also hold the products the reports look up: only a store
		// that keeps orders in its own tables can drop those without slowing the reports down.
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) || ! \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$groups = array_merge( $groups, array( 'posts', 'post_meta' ) );
		}

		foreach ( $groups as $group ) {
			wp_cache_flush_group( $group );
		}
	}
}
