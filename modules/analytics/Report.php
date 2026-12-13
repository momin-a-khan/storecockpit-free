<?php
/**
 * Period helpers shared by the Analytics reports and the orders download: the date check, which orders count (processing,
 * on hold or completed, placed in the period in the site's time zone), and the payment-method split.
 * Orders are read in pages of 100 so a long period cannot exhaust memory; a period with more than MAX_ORDERS orders
 * is refused with a clear message instead of a slow page.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Analytics;

use StoreCockpit\Support\Format;
use StoreCockpit\Support\OrderScan;

defined( 'ABSPATH' ) || exit;

final class Report {

	const MAX_ORDERS = 5000;
	const MAX_DAYS   = 366;
	const STATUSES   = array( 'processing', 'on-hold', 'completed' );

	/**
	 * Turn two Y-m-d dates into timestamps of the start and end of those days in the site's time zone.
	 *
	 * @return array{0: int, 1: int}|\WP_Error
	 */
	public static function range( string $from, string $to ) {
		$tz    = wp_timezone();
		$start = \DateTimeImmutable::createFromFormat( '!Y-m-d', $from, $tz );
		$end   = \DateTimeImmutable::createFromFormat( '!Y-m-d', $to, $tz );

		if ( ! $start || ! $end || $start->format( 'Y-m-d' ) !== $from || $end->format( 'Y-m-d' ) !== $to ) {
			return new \WP_Error( 'stcp_invalid_dates', __( 'Choose valid dates.', 'storecockpit' ), array( 'status' => 400 ) );
		}
		if ( $end < $start ) {
			return new \WP_Error( 'stcp_invalid_dates', __( 'The end date is before the start date.', 'storecockpit' ), array( 'status' => 400 ) );
		}
		if ( $end->diff( $start )->days >= self::MAX_DAYS ) {
			return new \WP_Error( 'stcp_range_too_long', __( 'Please choose a period of one year or less.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		return array( $start->getTimestamp(), $end->modify( '+1 day' )->getTimestamp() - 1 );
	}

	/**
	 * Query args for the orders of a period.
	 *
	 * @return array<string, mixed>
	 */
	public static function order_args( int $start, int $end ): array {
		return array(
			'status'       => self::STATUSES,
			'date_created' => $start . '...' . $end,
		);
	}

	public static function count_orders( int $start, int $end ): int {
		$result = wc_get_orders(
			array_merge(
				self::order_args( $start, $end ),
				array(
					'limit'    => 1,
					'paginate' => true,
					'return'   => 'ids',
				)
			)
		);

		return (int) $result->total;
	}

	/**
	 * Orders and sales per payment method for a period, the best seller first.
	 *
	 * @return array<int, array<string, mixed>>|\WP_Error
	 */
	public static function payments( int $start, int $end ) {
		if ( self::count_orders( $start, $end ) > self::MAX_ORDERS ) {
			/* translators: %s: maximum number of orders */
			return new \WP_Error( 'stcp_range_too_big', sprintf( __( 'That period has more than %s orders. Please choose a shorter one.', 'storecockpit' ), number_format_i18n( self::MAX_ORDERS ) ), array( 'status' => 400 ) );
		}

		$payments = array();
		$total    = 0.0;
		$page     = 1;

		do {
			$result = wc_get_orders(
				array_merge(
					self::order_args( $start, $end ),
					array(
						'limit'    => 100,
						'page'     => $page,
						'paginate' => true,
						'return'   => 'objects',
					)
				)
			);

			foreach ( $result->orders as $order ) {
				if ( ! $order instanceof \WC_Order ) {
					continue;
				}

				$label = '' !== $order->get_payment_method_title() ? $order->get_payment_method_title() : __( 'Other', 'storecockpit' );
				$sales = (float) $order->get_total();

				$payments[ $label ] = $payments[ $label ] ?? array(
					'orders' => 0,
					'sales'  => 0.0,
				);
				++$payments[ $label ]['orders'];
				$payments[ $label ]['sales'] += $sales;
				$total                       += $sales;
			}

			++$page;
			OrderScan::forget();
		} while ( $page <= $result->max_num_pages );

		uasort(
			$payments,
			static function ( $a, $b ) {
				return $b['sales'] <=> $a['sales'];
			}
		);

		$list = array();
		foreach ( $payments as $label => $row ) {
			$list[] = array(
				'label'  => (string) $label,
				'orders' => $row['orders'],
				'sales'  => Format::money( $row['sales'] ),
				'share'  => $total > 0 ? (int) round( $row['sales'] / $total * 100 ) : 0,
			);
		}

		return $list;
	}
}
