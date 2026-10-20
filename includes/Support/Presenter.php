<?php
/**
 * Shapes WooCommerce orders and products into the plain arrays the panel receives.
 * Everything is text (no HTML), because the panel only ever sets textContent.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Support;

defined( 'ABSPATH' ) || exit;

final class Presenter {

	/**
	 * @return array<string, mixed>
	 */
	public static function order_summary( \WC_Order $order ): array {
		$name = trim( $order->get_formatted_billing_full_name() );

		$summary = array(
			'id'           => $order->get_id(),
			'number'       => (string) $order->get_order_number(),
			'status'       => $order->get_status(),
			'status_label' => wc_get_order_status_name( $order->get_status() ),
			'date'         => Format::datetime( $order->get_date_created() ),
			'customer'     => '' !== $name ? $name : __( 'Guest', 'storecockpit' ),
			'phone'        => (string) $order->get_billing_phone(),
			'total'        => Format::money( $order->get_total(), $order->get_currency() ),
			'items'        => (int) $order->get_item_count(),
		);

		/**
		 * Lets modules add small coloured `tags` ({ label, tone: success|warning|danger|info, title }) to an order's row.
		 *
		 * @param array     $summary The order's row.
		 * @param \WC_Order $order   The order.
		 */
		return (array) apply_filters( 'stcp_order_summary', $summary, $order );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function order_detail( \WC_Order $order ): array {
		$currency = $order->get_currency();
		$items    = array();

		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$product = $item->get_product();
			$items[] = array(
				'name'  => $item->get_name(),
				'sku'   => $product ? (string) $product->get_sku() : '',
				'qty'   => (int) $item->get_quantity(),
				'total' => Format::money( $item->get_total(), $currency ),
			);
		}

		$notes = array();
		foreach ( wc_get_order_notes(
			array(
				'order_id' => $order->get_id(),
				'limit'    => 30,
			)
		) as $note ) {
			$notes[] = array(
				'id'            => (int) $note->id,
				'note'          => Format::plain( (string) $note->content ),
				'customer_note' => (bool) $note->customer_note,
				'by'            => 'system' === $note->added_by ? __( 'System', 'storecockpit' ) : (string) $note->added_by,
				'date'          => Format::datetime( $note->date_created ),
			);
		}

		$statuses = array();
		foreach ( self::order_statuses() as $slug => $label ) {
			$statuses[] = array(
				'slug'  => $slug,
				'label' => $label,
			);
		}

		$is_cod = 'cod' === $order->get_payment_method();

		return array_merge(
			self::order_summary( $order ),
			array(
				'email'          => (string) $order->get_billing_email(),
				'billing'        => Format::plain( (string) $order->get_formatted_billing_address( '' ) ),
				'shipping'       => Format::plain( (string) $order->get_formatted_shipping_address( '' ) ),
				'customer_note'  => (string) $order->get_customer_note(),
				'payment'        => (string) $order->get_payment_method_title(),
				'is_cod'         => $is_cod,
				'cod_amount'     => $is_cod ? Format::money( $order->get_total(), $currency ) : '',
				'line_items'     => $items,
				'subtotal'       => Format::money( $order->get_subtotal(), $currency ),
				'shipping_total' => Format::money( $order->get_shipping_total(), $currency ),
				'discount'       => $order->get_total_discount() > 0 ? Format::money( $order->get_total_discount(), $currency ) : '',
				'notes'          => $notes,
				'statuses'       => $statuses,
			)
		);
	}

	/**
	 * Order detail as the panel receives it, after other modules had their say (print links, block actions…).
	 *
	 * @return array<string, mixed>
	 */
	public static function order_detail_for_panel( \WC_Order $order ): array {
		/**
		 * Lets modules add to the order detail: `print` links, `actions` (buttons), `notices`.
		 *
		 * @param array     $detail Order detail.
		 * @param \WC_Order $order  The order.
		 */
		return (array) apply_filters( 'stcp_order_detail', self::order_detail( $order ), $order );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function product( \WC_Product $product, bool $with_variations = false ): array {
		$is_variable  = $product->is_type( 'variable' );
		$managed      = $product->managing_stock();
		$image_id     = $product->get_image_id();
		$is_variation = $product->is_type( 'variation' );

		$item = array(
			'id'             => $product->get_id(),
			'parent_id'      => $product->get_parent_id(),
			'name'           => $is_variation && $product->get_attribute_summary() ? $product->get_attribute_summary() : $product->get_name(),
			'parent_name'    => $is_variation ? get_the_title( $product->get_parent_id() ) : '',
			'sku'            => (string) $product->get_sku(),
			'type'           => $product->get_type(),
			'status'         => $product->get_status(),
			'image'          => $image_id ? (string) wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '',
			'price_label'    => $is_variable ? self::variable_price_label( $product ) : ( '' === $product->get_price() ? '' : Format::money( $product->get_price() ) ),
			'price_editable' => in_array( $product->get_type(), array( 'simple', 'variation', 'external' ), true ),
			'regular_price'  => (string) $product->get_regular_price(),
			'sale_price'     => (string) $product->get_sale_price(),
			'manage_stock'   => $managed,
			'stock_qty'      => $managed ? (int) $product->get_stock_quantity() : null,
			'stock_status'   => $product->get_stock_status(),
			'variations'     => array(),
		);

		if ( $with_variations && $is_variable ) {
			foreach ( array_slice( $product->get_children(), 0, 50 ) as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child instanceof \WC_Product ) {
					$item['variations'][] = self::product( $child );
				}
			}
		}

		return $item;
	}

	/**
	 * Order statuses people can use, as slug (no "wc-") => label. Leaves out WooCommerce's internal checkout draft.
	 *
	 * @return array<string, string>
	 */
	public static function order_statuses(): array {
		$list = array();

		foreach ( wc_get_order_statuses() as $slug => $label ) {
			$slug = self::strip_prefix( $slug );
			if ( 'checkout-draft' !== $slug ) {
				$list[ $slug ] = $label;
			}
		}

		return $list;
	}

	private static function variable_price_label( \WC_Product $product ): string {
		$min = $product->get_variation_price( 'min', true );
		$max = $product->get_variation_price( 'max', true );

		if ( '' === $min || '' === $max ) {
			return '';
		}

		return $min === $max ? Format::money( $min ) : Format::money( $min ) . ' – ' . Format::money( $max );
	}

	public static function strip_prefix( string $status ): string {
		return 0 === strpos( $status, 'wc-' ) ? substr( $status, 3 ) : $status;
	}
}
