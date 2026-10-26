<?php
/**
 * Builds the dashboard numbers.
 *
 * "Sales" = orders placed in the period that are processing, on hold or completed.
 * "Orders" = orders placed in the period, except cancelled, failed and refunded.
 * "Pending" = orders still to be handled: pending payment, on hold, processing.
 * "Average order" = today's sales divided by today's paid orders (processing, on hold, completed).
 * "Best sellers" = the products with the most units sold in the last 7 days, in the same orders as "Sales".
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Dashboard;

use StoreCockpit\Support\Format;
use StoreCockpit\Support\Presenter;
use StoreCockpit\Support\Stock;

defined( 'ABSPATH' ) || exit;

final class Summary {

	const TRANSIENT = 'stcp_dashboard_summary';
	const STALE     = 'stcp_dashboard_summary_stale';
	const LOCK      = 'stcp_dashboard_summary_lock';

	/** The most orders of the week that are read (50 pages of 100): a safety limit for very large shops. */
	const MAX_PAGES = 50;

	const SALES_STATUSES = array( 'processing', 'on-hold', 'completed' );
	const OPEN_STATUSES  = array( 'pending', 'on-hold', 'processing' );

	/**
	 * @return array<string, mixed>
	 */
	public static function get(): array {
		$cached = get_transient( self::TRANSIENT );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		// One request rebuilds the numbers; the others that arrive meanwhile show the last ones instead of all
		// reading the week's orders at the same time. (A lock older than a minute is treated as left behind.)
		$stale  = get_transient( self::STALE );
		$locked = add_option( self::LOCK, time(), '', false );

		if ( ! $locked && time() - (int) get_option( self::LOCK ) > MINUTE_IN_SECONDS ) {
			update_option( self::LOCK, time(), false );
			$locked = true;
		}
		if ( ! $locked && is_array( $stale ) ) {
			return $stale;
		}

		try {
			$data = self::build();
			set_transient( self::TRANSIENT, $data, MINUTE_IN_SECONDS * 5 );
			set_transient( self::STALE, $data, HOUR_IN_SECONDS );
		} finally {
			if ( $locked ) {
				delete_option( self::LOCK );
			}
		}

		return $data;
	}

	public static function flush(): void {
		delete_transient( self::TRANSIENT );
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function build(): array {
		$recent_orders = wc_get_orders(
			array(
				'limit'   => 8,
				'orderby' => 'date',
				'order'   => 'DESC',
			)
		);
		$oldest_open   = wc_get_orders(
			array(
				'status'  => self::OPEN_STATUSES,
				'limit'   => 1,
				'orderby' => 'date',
				'order'   => 'ASC',
			)
		);
		$out_of_stock  = wc_get_products(
			array_merge(
				Stock::out_args(),
				array(
					'status'   => 'publish',
					'type'     => Stock::types_with_variations(),
					'limit'    => 5,
					'paginate' => true,
				)
			)
		);
		$low_stock     = wc_get_products(
			array_merge(
				Stock::low_args(),
				array(
					'status'   => 'publish',
					'type'     => Stock::types_with_variations(),
					'limit'    => 5,
					'paginate' => true,
					'orderby'  => 'title',
					'order'    => 'ASC',
				)
			)
		);

		$products  = array();
		$week      = self::week( $products );
		$today     = $week[6];
		$yesterday = $week[5];

		$status_counts = array();
		foreach ( self::OPEN_STATUSES as $status ) {
			$status_counts[] = array(
				'status' => $status,
				'label'  => wc_get_order_status_name( $status ),
				'count'  => self::count( array( 'status' => array( $status ) ) ),
			);
		}

		$oldest = $oldest_open && $oldest_open[0] instanceof \WC_Order ? $oldest_open[0] : null;

		return array(
			'today'         => self::kpis( $today ),
			'yesterday'     => self::kpis( $yesterday ),
			'week'          => $week,
			'pending'       => array_sum( array_column( $status_counts, 'count' ) ),
			'status_counts' => $status_counts,
			'oldest_open'   => $oldest ? array_merge(
				Presenter::order_summary( $oldest ),
				array(
					/* translators: %s: time since, e.g. "3 days" */
					'waiting' => $oldest->get_date_created() ? sprintf( __( 'waiting %s', 'storecockpit' ), human_time_diff( $oldest->get_date_created()->getTimestamp() ) ) : '',
				)
			) : null,
			'low_stock'     => (int) $low_stock->total,
			'out_of_stock'  => (int) $out_of_stock->total,
			'stock_items'   => array_merge(
				array_map( array( Presenter::class, 'product' ), array_filter( $out_of_stock->products, array( __CLASS__, 'is_product' ) ) ),
				array_map( array( Presenter::class, 'product' ), array_filter( $low_stock->products, array( __CLASS__, 'is_product' ) ) )
			),
			'best_sellers'  => self::best_sellers( $products ),
			'recent'        => array_map( array( Presenter::class, 'order_summary' ), array_filter( $recent_orders, array( __CLASS__, 'is_order' ) ) ),
			'currency'      => (string) preg_replace( '/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) ),
			'updated'       => wp_date( (string) get_option( 'time_format' ) ),
		);
	}

	/**
	 * The five products with the most units sold (ties: more money first), with their picture.
	 *
	 * @param array<int, array{name: string, qty: int, sales: float}> $products Units and sales per product id.
	 * @return array<int, array<string, mixed>>
	 */
	private static function best_sellers( array $products ): array {
		uasort(
			$products,
			static function ( $a, $b ) {
				return array( $b['qty'], $b['sales'] ) <=> array( $a['qty'], $a['sales'] );
			}
		);

		$list = array();
		foreach ( array_slice( $products, 0, 5, true ) as $id => $row ) {
			$product = wc_get_product( $id );
			$image   = $product ? (int) $product->get_image_id() : 0;

			$list[] = array(
				'id'              => (int) $id,
				'name'            => $product ? Format::plain( $product->get_name() ) : Format::plain( $row['name'] ),
				'image'           => $image ? (string) wp_get_attachment_image_url( $image, 'thumbnail' ) : '',
				'qty'             => $row['qty'],
				'sales_formatted' => Format::money( $row['sales'] ),
			);
		}

		return $list;
	}

	/**
	 * A day's numbers in the shape the panel shows: sales, orders, average order value.
	 *
	 * @param array<string, mixed> $day One day from week().
	 * @return array<string, mixed>
	 */
	private static function kpis( array $day ): array {
		$average = $day['paid_orders'] ? $day['sales'] / $day['paid_orders'] : 0.0;

		return array(
			'sales'             => $day['sales'],
			'sales_formatted'   => $day['sales_formatted'],
			'orders'            => $day['orders'],
			'average'           => $average,
			'average_formatted' => Format::money( $average ),
		);
	}

	/**
	 * The last seven days, oldest first, read in one pass over the orders (100 at a time).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	/**
	 * The last 7 days, one entry per day. In the same pass over the orders, units sold per product are added to
	 * $products (product id => name, qty, sales) for the orders that count as sales.
	 *
	 * @param array<int, array{name: string, qty: int, sales: float}> $products Filled in for best sellers.
	 * @return array<int, array<string, mixed>>
	 */
	private static function week( array &$products = array() ): array {
		$tz     = wp_timezone();
		$today  = new \DateTimeImmutable( 'today', $tz );
		$start  = $today->modify( '-6 days' );
		$end    = $today->modify( '+1 day' )->getTimestamp() - 1;
		$placed = array_values( array_diff( array_keys( Presenter::order_statuses() ), array( 'cancelled', 'failed', 'refunded' ) ) );

		$days = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$date = $start->modify( '+' . $i . ' days' );
			$key  = $date->format( 'Y-m-d' );

			$days[ $key ] = array(
				'key'         => $key,
				'label'       => wp_date( 'D', $date->getTimestamp() ),
				'date'        => wp_date( (string) get_option( 'date_format' ), $date->getTimestamp() ),
				'sales'       => 0.0,
				'orders'      => 0,
				'paid_orders' => 0,
			);
		}

		$page = 1;
		do {
			$result = wc_get_orders(
				array(
					'status'       => $placed,
					'date_created' => $start->getTimestamp() . '...' . $end,
					'limit'        => 100,
					'page'         => $page,
					'paginate'     => true,
					'return'       => 'objects',
				)
			);

			foreach ( $result->orders as $order ) {
				if ( ! $order instanceof \WC_Order || ! $order->get_date_created() ) {
					continue;
				}

				$key = wp_date( 'Y-m-d', $order->get_date_created()->getTimestamp() );
				if ( ! isset( $days[ $key ] ) ) {
					continue;
				}

				++$days[ $key ]['orders'];
				if ( in_array( $order->get_status(), self::SALES_STATUSES, true ) ) {
					$days[ $key ]['sales'] += (float) $order->get_total();
					++$days[ $key ]['paid_orders'];

					foreach ( $order->get_items() as $item ) {
						if ( ! $item instanceof \WC_Order_Item_Product ) {
							continue;
						}

						// Variations count towards their product, so a shirt in three sizes is one line.
						$id                        = $item->get_product_id();
						$products[ $id ]           = $products[ $id ] ?? array(
							'name'  => $item->get_name(),
							'qty'   => 0,
							'sales' => 0.0,
						);
						$products[ $id ]['qty']   += (int) $item->get_quantity();
						$products[ $id ]['sales'] += (float) $item->get_total();
					}
				}
			}
			++$page;
		} while ( $page <= $result->max_num_pages && $page <= self::MAX_PAGES );

		foreach ( $days as $key => $day ) {
			$days[ $key ]['sales_formatted'] = Format::money( $day['sales'] );
		}

		return array_values( $days );
	}

	/**
	 * @param array<string, mixed> $args Order query args.
	 */
	private static function count( array $args ): int {
		$result = wc_get_orders(
			array_merge(
				$args,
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
	 * @param array<string, mixed> $args Product query args.
	 */
	private static function count_products( array $args ): int {
		$result = wc_get_products(
			array_merge(
				$args,
				array(
					'status'   => 'publish',
					'type'     => Stock::types_with_variations(),
					'limit'    => 1,
					'paginate' => true,
					'return'   => 'ids',
				)
			)
		);

		return (int) $result->total;
	}

	/**
	 * @param mixed $order Query result item.
	 */
	public static function is_order( $order ): bool {
		return $order instanceof \WC_Order;
	}

	/**
	 * @param mixed $product Query result item.
	 */
	public static function is_product( $product ): bool {
		return $product instanceof \WC_Product;
	}
}
