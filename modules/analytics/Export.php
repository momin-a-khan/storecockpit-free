<?php
/**
 * CSV download of the orders in a period. Needs the panel capability and a nonce.
 *
 * Cells that start with = + - @ or a control character are prefixed with a quote so a spreadsheet never runs a
 * customer-supplied value as a formula. The file starts with a UTF-8 byte order mark so Excel shows Bengali correctly.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Analytics;

use StoreCockpit\Support\Capabilities;
use StoreCockpit\Support\Format;
use StoreCockpit\Support\Permissions;

defined( 'ABSPATH' ) || exit;

final class Export {

	const ACTION = 'stcp_export_orders';

	/**
	 * URL for the download, with a nonce.
	 */
	public static function url( string $from, string $to ): string {
		return esc_url_raw(
			add_query_arg(
				array(
					'action'   => self::ACTION,
					'from'     => $from,
					'to'       => $to,
					'_wpnonce' => wp_create_nonce( self::ACTION ),
				),
				admin_url( 'admin-post.php' )
			)
		);
	}

	/**
	 * The file holds names, phones and addresses of orders, so it needs what the Analytics screen needs and the right
	 * to read orders (the REST route behind the screen asks for the same).
	 */
	public static function allowed(): bool {
		return Capabilities::can_view_orders() && Permissions::allows( 'analytics_overview' );
	}

	public static function handle(): void {
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'storecockpit' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );

		$from  = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
		$to    = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
		$range = Report::range( $from, $to );

		if ( is_wp_error( $range ) ) {
			wp_die( esc_html( $range->get_error_message() ), '', array( 'response' => 400 ) );
		}
		if ( Report::count_orders( $range[0], $range[1] ) > Report::MAX_ORDERS ) {
			wp_die( esc_html__( 'That period has too many orders for one file. Please choose a shorter one.', 'storecockpit' ), '', array( 'response' => 400 ) );
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="orders-' . $from . '-to-' . $to . '.csv"' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming the download.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		fputcsv( $out, self::headings() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv

		$page = 1;
		do {
			$result = wc_get_orders(
				array_merge(
					Report::order_args( $range[0], $range[1] ),
					array(
						'limit'    => 100,
						'page'     => $page,
						'paginate' => true,
						'return'   => 'objects',
						'orderby'  => 'date',
						'order'    => 'ASC',
					)
				)
			);

			foreach ( $result->orders as $order ) {
				if ( $order instanceof \WC_Order ) {
					fputcsv( $out, array_map( array( __CLASS__, 'safe' ), self::row( $order ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
				}
			}
			++$page;
		} while ( $page <= $result->max_num_pages );

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * @return string[]
	 */
	public static function headings(): array {
		return array(
			__( 'Order', 'storecockpit' ),
			__( 'Date', 'storecockpit' ),
			__( 'Status', 'storecockpit' ),
			__( 'Customer', 'storecockpit' ),
			__( 'Phone', 'storecockpit' ),
			__( 'Address', 'storecockpit' ),
			__( 'District', 'storecockpit' ),
			__( 'Payment', 'storecockpit' ),
			__( 'Items', 'storecockpit' ),
			__( 'Shipping', 'storecockpit' ),
			__( 'Total', 'storecockpit' ),
			__( 'Courier tracking', 'storecockpit' ),
		);
	}

	/**
	 * @return string[]
	 */
	public static function row( \WC_Order $order ): array {
		$states   = WC()->countries->get_states( $order->get_billing_country() );
		$state    = $order->get_billing_state();
		$district = is_array( $states ) && isset( $states[ $state ] ) ? $states[ $state ] : $state;
		$booking  = $order->get_meta( '_stcp_courier' );

		return array(
			(string) $order->get_order_number(),
			wp_date( 'Y-m-d H:i', $order->get_date_created() ? $order->get_date_created()->getTimestamp() : time() ),
			wc_get_order_status_name( $order->get_status() ),
			trim( $order->get_formatted_billing_full_name() ),
			(string) $order->get_billing_phone(),
			Format::plain( (string) $order->get_formatted_billing_address( '' ) ),
			(string) $district,
			(string) $order->get_payment_method_title(),
			(string) $order->get_item_count(),
			wc_format_decimal( $order->get_shipping_total(), 2 ),
			wc_format_decimal( $order->get_total(), 2 ),
			is_array( $booking ) && ! empty( $booking['tracking_code'] ) ? (string) $booking['tracking_code'] : '',
		);
	}

	/**
	 * Stop a spreadsheet treating customer text as a formula.
	 */
	public static function safe( string $cell ): string {
		// A formula character may sit behind spaces or a line break, which a spreadsheet still skips.
		return 1 === preg_match( '/^[\s\x00-\x1f]*[=+\-@]|^[\t\r]/', $cell ) ? "'" . $cell : $cell;
	}
}
