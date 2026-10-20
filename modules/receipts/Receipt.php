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

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );

		self::render( $order, $type );
		exit;
	}

	/**
	 * The kinds of receipt that can be printed. Add-ons (Pro) add their own with the `stcp_receipt_types` filter.
	 *
	 * @return array<string, array{label: string, template: string}> type => label and absolute template path.
	 */
	public static function types(): array {
		return (array) apply_filters(
			'stcp_receipt_types',
			array(
				'invoice' => array(
					'label'    => __( 'Invoice', 'storecockpit' ),
					'template' => STCP_PATH . 'modules/receipts/templates/invoice.php',
				),
				'packing' => array(
					'label'    => __( 'Packing slip', 'storecockpit' ),
					'template' => STCP_PATH . 'modules/receipts/templates/packing-slip.php',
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
		$css   = (string) file_get_contents( STCP_PATH . 'modules/receipts/templates/receipt.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file.

		include $template;
	}
}
