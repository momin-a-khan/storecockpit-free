<?php
/**
 * Shared stock rules: the low-stock threshold and the product queries behind "low" and "out of stock".
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Support;

defined( 'ABSPATH' ) || exit;

final class Stock {

	/**
	 * Low-stock threshold: the Stock module's setting, otherwise WooCommerce's own.
	 * Read straight from the option so it also works while the Stock module is off.
	 */
	public static function threshold(): int {
		$saved = get_option( 'stcp_settings_stock' );

		if ( is_array( $saved ) && isset( $saved['low_stock_threshold'] ) ) {
			return max( 0, (int) $saved['low_stock_threshold'] );
		}

		return self::default_threshold();
	}

	public static function default_threshold(): int {
		return max( 0, (int) get_option( 'woocommerce_notify_low_stock_amount', 2 ) );
	}

	/**
	 * Product types including variations, so a low variation is not missed.
	 *
	 * @return string[]
	 */
	public static function types_with_variations(): array {
		return array_merge( array_keys( wc_get_product_types() ), array( 'variation' ) );
	}

	/**
	 * Query args: tracks quantity and 0 < quantity <= threshold.
	 * wc_get_products() ignores a plain meta_query, so the range is added by a filter that reacts to our own arg.
	 *
	 * @return array<string, mixed>
	 */
	public static function low_args(): array {
		if ( ! has_filter( 'woocommerce_product_data_store_cpt_get_products_query', array( __CLASS__, 'add_low_stock_range' ) ) ) {
			add_filter( 'woocommerce_product_data_store_cpt_get_products_query', array( __CLASS__, 'add_low_stock_range' ), 10, 2 );
		}

		return array(
			'manage_stock'   => true,
			'stcp_low_stock' => self::threshold(),
		);
	}

	/**
	 * @param array<string, mixed> $wp_query_args WP_Query args built by WooCommerce.
	 * @param array<string, mixed> $query_vars    The wc_get_products() args.
	 * @return array<string, mixed>
	 */
	public static function add_low_stock_range( $wp_query_args, $query_vars ): array {
		if ( isset( $query_vars['stcp_low_stock'] ) ) {
			$wp_query_args['meta_query'][] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded by pagination; there is no other way to compare quantities.
				'key'     => '_stock',
				'value'   => array( 0, (int) $query_vars['stcp_low_stock'] ),
				'compare' => 'BETWEEN',
				'type'    => 'NUMERIC',
			);
			// BETWEEN includes 0, so exclude it explicitly: low means some left, not none.
			$wp_query_args['meta_query'][] = array(
				'key'     => '_stock',
				'value'   => 0,
				'compare' => '>',
				'type'    => 'NUMERIC',
			);
		}

		return (array) $wp_query_args;
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function out_args(): array {
		return array( 'stock_status' => 'outofstock' );
	}
}
