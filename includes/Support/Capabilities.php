<?php
/**
 * Capability helper.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Support;

defined( 'ABSPATH' ) || exit;

final class Capabilities {

	/**
	 * The capability needed to use the panel.
	 */
	public static function manage(): string {
		return (string) apply_filters( 'stcp_capability', 'manage_woocommerce' );
	}

	public static function can_manage(): bool {
		return current_user_can( self::manage() );
	}

	/**
	 * Managing the store is not enough to change one product: WordPress must also allow editing that product (its
	 * author, "edit others", published or private). A product that does not exist passes, so the route answers 404.
	 */
	public static function can_edit_product( int $id ): bool {
		return self::can_manage()
			&& current_user_can( 'edit_products' ) // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own capability.
			&& ( ! get_post( $id ) || current_user_can( 'edit_post', $id ) );
	}

	/**
	 * The same for one order: WooCommerce's own order capabilities. An order that does not exist passes (the route answers 404).
	 */
	public static function can_edit_order( int $id ): bool {
		return self::can_manage()
			&& current_user_can( 'edit_shop_orders' ) // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own capability.
			&& ( ! wc_get_order( $id ) || current_user_can( 'edit_shop_order', $id ) ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own capability.
	}

	/**
	 * May this person move this order to the trash? WooCommerce's own capabilities again; an order that does not exist
	 * passes (the route answers 404).
	 */
	public static function can_delete_order( int $id ): bool {
		return self::can_manage()
			&& Permissions::allows( 'orders_delete' )
			&& current_user_can( 'delete_shop_orders' ) // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own capability.
			&& ( ! wc_get_order( $id ) || current_user_can( 'delete_shop_order', $id ) ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own capability.
	}

	public static function can_view_orders(): bool {
		return self::can_manage() && current_user_can( 'read_private_shop_orders' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own capability.
	}

	/**
	 * A view-only account may read any order it may list: WordPress would otherwise ask it for the right to edit the
	 * order, because WooCommerce's order statuses are neither public nor private.
	 */
	public static function can_view_order( int $id ): bool {
		return self::can_view_orders() && ( ! wc_get_order( $id ) || Permissions::is_view_only() || current_user_can( 'read_shop_order', $id ) ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own capability.
	}
}
