<?php
/**
 * Serves the print view of an invoice or packing slip.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Receipts;

use StoreCockpit\Settings;
use StoreCockpit\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

final class Receipt {

	/**
	 * admin-post.php handler. Needs the panel capability and a nonce tied to the order.
	 */
	public static function handle_print_request(): void {
		if ( ! Capabilities::can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'storecockpit' ), '', array( 'response' => 403 ) );
		}

		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified on the next line.
		check_admin_referer( 'stcp_print_' . $order_id );

		$type  = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'invoice';
		$type  = isset( self::types()[ $type ] ) ? $type : 'invoice';
		$order = wc_get_order( $order_id );

		if ( ! $order instanceof \WC_Order ) {
			wp_die( esc_html__( 'This order does not exist.', 'storecockpit' ), '', array( 'response' => 404 ) );
		}

		if ( ! Capabilities::can_view_order( $order_id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'storecockpit' ), '', array( 'response' => 403 ) );
		}

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );

		self::render( $order, $type );
		exit;
	}

	/**
	 * The kinds of receipt that can be printed. Add-ons (Pro) add their own with the `stcp_receipt_types` filter.
	 *
	 * @return array<string, array{label: string, template: string, style: string}> type => label, absolute template path and the handle of its stylesheet.
	 */
	public static function types(): array {
		return (array) apply_filters(
			'stcp_receipt_types',
			array(
				'invoice' => array(
					'label'    => __( 'Invoice', 'storecockpit' ),
					'template' => STCP_PATH . 'modules/receipts/templates/invoice.php',
					'style'    => 'stcp-receipt',
				),
				'packing' => array(
					'label'    => __( 'Packing slip', 'storecockpit' ),
					'template' => STCP_PATH . 'modules/receipts/templates/packing-slip.php',
					'style'    => 'stcp-receipt',
				),
			)
		);
	}

	/**
	 * Include the template. A theme can override it with storecockpit/{file name}.
	 */
	public static function render( \WC_Order $order, string $type ): void {
		$types    = self::types();
		$entry    = $types[ $type ] ?? $types['invoice'];
		$template = locate_template( 'storecockpit/' . basename( $entry['template'] ) );

		if ( ! $template ) {
			$template = $entry['template'];
		}

		$store = Settings::all( 'receipts' );

		include $template;
	}

	/**
	 * The print pages are standalone documents, so their stylesheet and the print-button script are registered here
	 * and printed by WordPress's own functions. A bulk print renders many templates in one request, and WordPress prints
	 * a handle only once per request, so each call first marks the handles as not yet printed.
	 *
	 * @param string $style Handle of the stylesheet: stcp-receipt (A4) or stcp-thermal.
	 */
	public static function print_assets( string $style ): void {
		wp_register_style( 'stcp-receipt', STCP_URL . 'assets/css/receipt.css', array(), STCP_VERSION );
		wp_register_style( 'stcp-thermal', STCP_URL . 'assets/css/thermal.css', array(), STCP_VERSION );
		wp_register_script( 'stcp-print', STCP_URL . 'assets/js/print.js', array(), STCP_VERSION, true );

		wp_styles()->done  = array_values( array_diff( wp_styles()->done, array( $style ) ) );
		wp_scripts()->done = array_values( array_diff( wp_scripts()->done, array( 'stcp-print' ) ) );

		wp_print_styles( $style );
		wp_print_scripts( 'stcp-print' );
	}
}
