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
			'status_label' => 'trash' === $order->get_status() ? __( 'Trash', 'storecockpit' ) : wc_get_order_status_name( $order->get_status() ),
			'date'         => Format::datetime( $order->get_date_created() ),
			'customer'     => '' !== $name ? $name : __( 'Guest', 'storecockpit' ),
			'phone'        => (string) $order->get_billing_phone(),
			'total'        => Format::money( $order->get_total(), $order->get_currency() ),
			'amount'       => (float) $order->get_total(),
			'items'        => (int) $order->get_item_count(),
			'method'       => (string) $order->get_payment_method_title(),
			'guest'        => 0 === (int) $order->get_customer_id(),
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
				'invoice'        => self::invoice( $order ),
				'statuses'       => $statuses,
				// Only to the trash (never for good), so only where the site's trash is on.
				'can_delete'     => 'trash' !== $order->get_status() && EMPTY_TRASH_DAYS > 0 && Capabilities::can_delete_order( $order->get_id() ),
				// An order in the trash can be put back (by the same people who may trash it).
				'can_restore'    => 'trash' === $order->get_status() && Capabilities::can_delete_order( $order->get_id() ),
				// Deleting for good is offered only for an order that is already in the trash.
				'can_purge'      => 'trash' === $order->get_status() && Capabilities::can_delete_order( $order->get_id() ),
			)
		);
	}

	/**
	 * The figures of an order laid out like an invoice, for the details window of the order list: who, what, how it was
	 * paid and how the total is made up.
	 *
	 * @param \WC_Order $order Order.
	 * @return array<string, mixed>
	 */
	public static function invoice( \WC_Order $order ): array {
		$currency = $order->get_currency();
		$money    = static function ( $amount ) use ( $currency ): string {
			return Format::money( (float) $amount, $currency );
		};
		$lines    = array();

		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$qty     = max( 1, (float) $item->get_quantity() );
			$lines[] = array(
				'name'     => $item->get_name(),
				'sku'      => (string) ( $item->get_product() ? $item->get_product()->get_sku() : '' ),
				'qty'      => (float) $item->get_quantity(),
				'unit'     => $money( (float) $item->get_subtotal() / $qty ),
				'discount' => $money( (float) $item->get_subtotal() - (float) $item->get_total() ),
				'tax'      => $money( $item->get_total_tax() ),
				'total'    => $money( (float) $item->get_total() + (float) $item->get_total_tax() ),
			);
		}

		$total    = (float) $order->get_total();
		$refunded = (float) $order->get_total_refunded();
		$paid     = $order->is_paid() ? max( 0.0, $total - $refunded ) : 0.0;
		$name     = trim( $order->get_formatted_billing_full_name() );

		return array(
			'store'          => self::store(),
			// The layout the owner chose (Receipts), so the order window looks like the printed invoice.
			'design'         => sanitize_key( (string) apply_filters( 'stcp_receipt_design', 'classic' ) ),
			'number'         => (string) $order->get_order_number(),
			'date'           => Format::datetime( $order->get_date_created() ),
			'status_label'   => wc_get_order_status_name( $order->get_status() ),
			'paid'           => $order->is_paid(),
			'customer'       => '' !== $name ? $name : __( 'Guest', 'storecockpit' ),
			'phone'          => (string) $order->get_billing_phone(),
			'email'          => (string) $order->get_billing_email(),
			'address'        => Format::plain( (string) $order->get_formatted_billing_address( '' ) ),
			'ship_address'   => Format::plain( (string) $order->get_formatted_shipping_address( '' ) ),
			'lines'          => $lines,
			'payment'        => array(
				'date'      => $order->get_date_paid() ? Format::datetime( $order->get_date_paid() ) : '',
				'method'    => (string) $order->get_payment_method_title(),
				'reference' => (string) $order->get_transaction_id(),
				'amount'    => $money( $paid ),
			),
			'subtotal'       => $money( $order->get_subtotal() ),
			'discount'       => $money( $order->get_total_discount() ),
			'tax'            => $money( $order->get_total_tax() ),
			'shipping_total' => $money( (float) $order->get_shipping_total() + (float) $order->get_shipping_tax() ),
			'refunded'       => $refunded > 0 ? $money( $refunded ) : '',
			'total'          => $money( $total ),
			'paid_total'     => $money( $paid ),
			'due'            => $money( max( 0.0, $total - $refunded - $paid ) ),
			'customer_note'  => (string) $order->get_customer_note(),
		);
	}

	/**
	 * The shop's name, logo and contact lines as the invoice shows them: what was typed in Receipts, else the site's own.
	 *
	 * @return array<string, string>
	 */
	public static function store(): array {
		$saved = (array) \StoreCockpit\Settings::all( 'receipts' );
		$logo  = (string) ( $saved['logo_url'] ?? '' );

		if ( '' === $logo ) {
			$id   = (int) get_theme_mod( 'custom_logo' );
			$logo = $id ? (string) wp_get_attachment_image_url( $id, 'medium' ) : (string) get_site_icon_url( 96 );
		}

		$name = trim( (string) ( $saved['store_name'] ?? '' ) );

		return array(
			'name'    => '' !== $name ? $name : (string) get_bloginfo( 'name' ),
			'logo'    => esc_url_raw( $logo, array( 'http', 'https' ) ),
			'address' => trim( (string) ( $saved['store_address_multiline'] ?? '' ) ),
			'phone'   => trim( (string) ( $saved['phone'] ?? '' ) ),
			'email'   => trim( (string) ( $saved['email'] ?? '' ) ),
			'footer'  => trim( (string) ( $saved['footer_note_multiline'] ?? '' ) ),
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
