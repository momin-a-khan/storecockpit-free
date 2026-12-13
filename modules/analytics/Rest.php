<?php
/**
 * GET /analytics/{report}: WooCommerce Analytics' own figures, asked of its REST reports from inside the same
 * request, tidied into what the panel shows. Nothing is calculated again here.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Analytics;

use StoreCockpit\Rest\Controller;
use StoreCockpit\Support\Format;

defined( 'ABSPATH' ) || exit;

final class Rest extends Controller {

	/**
	 * Most orders the plain Overview figures (no WooCommerce Analytics) will add up.
	 */
	const FALLBACK_LIMIT = 2000;

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/analytics/payments',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'payments' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'from' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'to'   => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/analytics/(?P<report>overview|revenue|products|categories|coupons|taxes|customers)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'report' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'from'     => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'to'       => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'interval' => array(
						'type'    => 'string',
						'default' => '',
						'enum'    => array( '', 'day', 'week', 'month', 'quarter' ),
					),
					'compare'  => array(
						'type'    => 'string',
						'default' => 'period',
						'enum'    => array( 'period', 'year' ),
					),
				),
			)
		);
	}

	/**
	 * Payment methods for a period, read from the orders themselves (not from WooCommerce Analytics), with the link
	 * to download those orders as a CSV file.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function payments( \WP_REST_Request $request ) {
		$from  = (string) $request['from'];
		$to    = (string) $request['to'];
		$range = Report::range( $from, $to );

		if ( is_wp_error( $range ) ) {
			return $range;
		}

		$list = Report::payments( $range[0], $range[1] );

		if ( is_wp_error( $list ) ) {
			return $list;
		}

		return rest_ensure_response(
			array(
				'payments'   => $list,
				'export_url' => Export::url( $from, $to ),
			)
		);
	}

	/**
	 * Is WooCommerce Analytics there, and has it been filled?
	 *
	 * @return array{available: bool, ready: bool, wc_url: string}
	 */
	private function status(): array {
		global $wpdb;

		// WooCommerce registers its Analytics routes only when a request for them is dispatched, so ask for one
		// rather than looking the route up: a missing route answers "no route".
		$probe     = rest_do_request( new \WP_REST_Request( 'GET', '/wc-analytics/reports/revenue/stats' ) );
		$missing   = $probe->is_error() && 'rest_no_route' === $probe->as_error()->get_error_code();
		$available = ! $missing;
		$ready     = false;

		if ( $available ) {
			$table = $wpdb->prefix . 'wc_order_stats';
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Only asking whether WooCommerce's own table has rows.
			$has_table = $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
			$rows      = $has_table ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wc_order_stats" ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix.
			// phpcs:enable
			$orders = wc_get_orders(
				array(
					'limit'  => 1,
					'return' => 'ids',
				)
			);
			$ready  = $has_table && ( $rows > 0 || ! $orders );
		}

		return array(
			'available' => $available,
			'ready'     => $ready,
			'wc_url'    => esc_url_raw( admin_url( 'admin.php?page=wc-admin&path=%2Fanalytics%2Foverview' ) ),
		);
	}

	/**
	 * One WooCommerce Analytics report, as data.
	 *
	 * @param string               $route  e.g. /wc-analytics/reports/products.
	 * @param array<string, mixed> $params Query.
	 * @return array<mixed>
	 */
	private function ask( string $route, array $params ): array {
		$request = new \WP_REST_Request( 'GET', $route );

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		$response = rest_do_request( $request );

		if ( $response->is_error() ) {
			return array();
		}

		// WooCommerce hands back objects in places; one trip through JSON makes it all plain arrays.
		$data = json_decode( (string) wp_json_encode( $response->get_data() ), true );

		return is_array( $data ) ? $data : array();
	}

	/**
	 * @param array<string, mixed> $totals Totals of one period.
	 * @return array<string, float>
	 */
	private function numbers( array $totals, array $defs ): array {
		$out = array();

		$totals['num_items_sold'] = $totals['num_items_sold'] ?? ( $totals['items_sold'] ?? 0 );

		foreach ( $defs as $def ) {
			$out[ $def[1] ] = (float) ( $totals[ $def[1] ] ?? 0 );
		}

		return $out;
	}

	/**
	 * The cards a report shows: id, WooCommerce's key, money?, lower is better?, decimals?
	 *
	 * @param string $source revenue, products, coupons, taxes or customers.
	 * @return array<int, array<int, mixed>>
	 */
	private function card_defs( string $source ): array {
		switch ( $source ) {
			case 'coupons':
				return array(
					array( 'amount', 'amount', true, false ),
					array( 'coupons', 'coupons_count', false, false ),
					array( 'orders', 'orders_count', false, false ),
				);
			case 'taxes':
				return array(
					array( 'taxtotal', 'total_tax', true, false ),
					array( 'ordertax', 'order_tax', true, false ),
					array( 'shiptax', 'shipping_tax', true, false ),
					array( 'orders', 'orders_count', false, false ),
				);
			case 'customers':
				return array(
					array( 'customers', 'customers_count', false, false ),
					array( 'avgorders', 'avg_orders_count', false, false, true ),
					array( 'avgspend', 'avg_total_spend', true, false ),
					array( 'avgvalue', 'avg_avg_order_value', true, false ),
				);
			default:
				return array(
					array( 'gross', 'gross_sales', true, false ),
					array( 'net', 'net_revenue', true, false ),
					array( 'orders', 'orders_count', false, false ),
					array( 'items', 'num_items_sold', false, false ),
					array( 'average', 'avg_order_value', true, false ),
					array( 'refunds', 'refunds', true, true ),
					array( 'discounts', 'coupons', true, true ),
					array( 'shipping', 'shipping', true, false ),
					array( 'tax', 'taxes', true, false ),
					array( 'customers', 'total_customers', false, false ),
					array( 'total', 'total_sales', true, false ),
				);
		}
	}

	/**
	 * Change against the period before as a short signed percent, or "" when both are zero.
	 *
	 * @return array{text: string, tone: string}
	 */
	private function change( float $now, float $before ): array {
		if ( abs( $now - $before ) < 0.005 ) {
			return array(
				'text' => 0.0 === $now ? '' : 'same',
				'tone' => 'flat',
			);
		}
		if ( 0.0 === $before ) {
			return array(
				'text' => 'new',
				'tone' => 'up',
			);
		}

		$percent = ( $now - $before ) / abs( $before ) * 100;

		return array(
			'text' => ( $percent > 0 ? '+' : '' ) . number_format_i18n( $percent, abs( $percent ) < 10 ? 1 : 0 ) . '%',
			'tone' => $percent > 0 ? 'up' : 'down',
		);
	}

	/**
	 * Three plain figures for the Overview when WooCommerce Analytics cannot answer: orders, sales (order totals before
	 * refunds) and the average order, for paid or being-processed orders in the range. At most FALLBACK_LIMIT orders are
	 * added up; with more, the figures are marked as partial.
	 *
	 * @return array{cards: array<int, array{id: string, value: string}>, partial: bool}
	 */
	private function fallback( string $from, string $to ): array {
		$zone  = wp_timezone();
		$start = ( new \DateTimeImmutable( $from . ' 00:00:00', $zone ) )->getTimestamp();
		$end   = ( new \DateTimeImmutable( $to . ' 23:59:59', $zone ) )->getTimestamp();
		$found = wc_get_orders(
			array(
				'type'         => 'shop_order',
				'status'       => array( 'wc-completed', 'wc-processing', 'wc-on-hold' ),
				'date_created' => $start . '...' . $end,
				'limit'        => self::FALLBACK_LIMIT + 1,
				'orderby'      => 'date',
				'order'        => 'DESC',
				'return'       => 'objects',
			)
		);
		$found = is_array( $found ) ? $found : array();

		$partial = count( $found ) > self::FALLBACK_LIMIT;
		$found   = array_slice( $found, 0, self::FALLBACK_LIMIT );
		$count   = count( $found );
		$sales   = 0.0;

		foreach ( $found as $order ) {
			$sales += (float) $order->get_total();
		}

		return array(
			'cards'   => array(
				array(
					'id'    => 'gross',
					'value' => Format::money( $sales ),
				),
				array(
					'id'    => 'orders',
					'value' => (string) $count,
				),
				array(
					'id'    => 'average',
					'value' => Format::money( $count ? $sales / $count : 0.0 ),
				),
			),
			'partial' => $partial,
		);
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function report( \WP_REST_Request $request ) {
		$status = $this->status();
		$base   = array_merge( $status, array( 'report' => (string) $request['report'] ) );

		$name  = (string) $request['report'];
		$from  = (string) $request['from'];
		$to    = (string) $request['to'];
		$check = Report::range( $from, $to );

		if ( ! $status['available'] || ! $status['ready'] ) {
			// Only the Overview gets a few plain figures of its own; everything else waits for WooCommerce Analytics.
			if ( 'overview' === $name && ! is_wp_error( $check ) ) {
				$base['fallback'] = $this->fallback( $from, $to );
			}

			return rest_ensure_response( $base );
		}

		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$range = array(
			'after'  => $from . 'T00:00:00',
			'before' => $to . 'T23:59:59',
		);

		switch ( $name ) {
			case 'overview':
				$data = $this->overview( (string) $request['from'], (string) $request['to'], '', (string) $request['compare'] );
				unset( $data['stats'] );

				return rest_ensure_response( array_merge( $base, $data ) );
			case 'revenue':
				return rest_ensure_response( array_merge( $base, $this->revenue( (string) $request['from'], (string) $request['to'], (string) $request['interval'], (string) $request['compare'] ) ) );
			case 'products':
				$data = $this->overview( $from, $to, (string) $request['interval'], (string) $request['compare'], 'products' );
				unset( $data['stats'] );

				return rest_ensure_response( array_merge( $base, $data, array( 'rows' => $this->products( $range ) ) ) );
			case 'categories':
				// WooCommerce has no stats route for categories: the cards and the chart are the whole shop's product figures.
				$data = $this->overview( $from, $to, (string) $request['interval'], (string) $request['compare'], 'products' );
				unset( $data['stats'] );

				return rest_ensure_response( array_merge( $base, $data, array( 'rows' => $this->categories( $range ) ) ) );
			case 'coupons':
				$data = $this->overview( $from, $to, (string) $request['interval'], (string) $request['compare'], 'coupons' );
				unset( $data['stats'] );

				return rest_ensure_response( array_merge( $base, $data, array( 'rows' => $this->coupons( $range ) ) ) );
			case 'taxes':
				$data = $this->overview( $from, $to, (string) $request['interval'], (string) $request['compare'], 'taxes' );
				unset( $data['stats'] );

				return rest_ensure_response( array_merge( $base, $data, array( 'rows' => $this->taxes( $range ) ) ) );
			default:
				// WooCommerce's customer figures have no time line: the chart is the shop's customers (buyers) and orders per day,
				// week or month, the cards add the lifetime figures.
				$data  = $this->overview( $from, $to, (string) $request['interval'], (string) $request['compare'], 'customers' );
				$chart = $this->overview( $from, $to, (string) $request['interval'], (string) $request['compare'], 'revenue' );

				foreach ( $chart['cards'] as $card ) {
					if ( 'orders' === $card['id'] ) {
						$data['cards'][] = $card;
					}
				}

				foreach ( array( 'series', 'previous', 'interval', 'choices', 'currency' ) as $key ) {
					$data[ $key ] = $chart[ $key ];
				}

				unset( $data['stats'] );

				return rest_ensure_response( array_merge( $base, $data, array( 'rows' => $this->customers( $range ) ) ) );
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	private function overview( string $from, string $to, string $wanted, string $compare = 'period', string $source = 'revenue' ): array {
		$start  = new \DateTimeImmutable( $from, wp_timezone() );
		$end    = new \DateTimeImmutable( $to, wp_timezone() );
		$days   = (int) $end->diff( $start )->days + 1;
		$p_to   = 'year' === $compare ? $end->modify( '-1 year' ) : $start->modify( '-1 day' );
		$p_from = 'year' === $compare ? $start->modify( '-1 year' ) : $p_to->modify( '-' . ( $days - 1 ) . ' days' );

		// Days for a month or less, weeks for up to four months, months beyond that: never more than a screenful of bars.
		$interval = in_array( $wanted, array( 'day', 'week', 'month', 'quarter' ), true ) ? $wanted : ( $days <= 31 ? 'day' : ( $days <= 120 ? 'week' : 'month' ) );
		$now      = $this->ask(
			'/wc-analytics/reports/' . $source . '/stats',
			array(
				'after'    => $from . 'T00:00:00',
				'before'   => $to . 'T23:59:59',
				'interval' => $interval,
				'orderby'  => 'date',
				'order'    => 'asc',
				'per_page' => 100,
			)
		);
		$before   = $this->ask(
			'/wc-analytics/reports/' . $source . '/stats',
			array(
				'after'    => $p_from->format( 'Y-m-d' ) . 'T00:00:00',
				'before'   => $p_to->format( 'Y-m-d' ) . 'T23:59:59',
				'interval' => $interval,
				'orderby'  => 'date',
				'order'    => 'asc',
				'per_page' => 100,
			)
		);

		$defs = $this->card_defs( $source );
		$a    = $this->numbers( (array) ( $now['totals'] ?? array() ), $defs );
		$b    = $this->numbers( (array) ( $before['totals'] ?? array() ), $defs );

		$cards = array();

		foreach ( $defs as $def ) {
			list( $id, $key, $money, $lower_is_better ) = $def;
			$change                                     = $this->change( $a[ $key ], $b[ $key ] );

			if ( $lower_is_better && 'up' === $change['tone'] ) {
				$change['tone'] = 'down';
			} elseif ( $lower_is_better && 'down' === $change['tone'] ) {
				$change['tone'] = 'up';
			}

			$cards[] = array(
				'id'     => $id,
				'value'  => $money ? Format::money( $a[ $key ] ) : ( empty( $def[4] ) ? (string) (int) round( $a[ $key ] ) : (string) round( $a[ $key ], 1 ) ),
				'change' => $change,
			);
		}

		return array(
			'cards'        => $cards,
			'currency'     => (string) preg_replace( '/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) ),
			'series'       => $this->series( $now, $defs ),
			'previous'     => $this->series( $before, $defs ),
			'interval'     => $interval,
			'range'        => array( $from, $to ),
			'before_range' => array( $p_from->format( 'Y-m-d' ), $p_to->format( 'Y-m-d' ) ),
			'compare'      => 'year' === $compare ? 'year' : 'period',
			'choices'      => array_values(
				array_filter(
					array( 'day', 'week', 'month', 'quarter' ),
					static function ( $name ) use ( $days ) {
						$least = array(
							'week'    => 7,
							'month'   => 28,
							'quarter' => 85,
						);

						return 'day' === $name ? $days <= 100 : $days >= $least[ $name ];
					}
				)
			),
			'stats'        => $now,
		);
	}

	/**
	 * WooCommerce's Revenue report: one row per day, week or month, with a totals row, and the chart data of the overview.
	 *
	 * @return array<string, mixed>
	 */
	private function revenue( string $from, string $to, string $wanted, string $compare = 'period' ): array {
		$data  = $this->overview( $from, $to, $wanted, $compare );
		$stats = (array) $data['stats'];
		unset( $data['stats'] );

		$line = static function ( array $sub ): array {
			$raw = array();
			foreach ( array(
				'orders'   => 'orders_count',
				'gross'    => 'gross_sales',
				'refunds'  => 'refunds',
				'coupons'  => 'coupons',
				'net'      => 'net_revenue',
				'taxes'    => 'taxes',
				'shipping' => 'shipping',
				'total'    => 'total_sales',
			) as $name => $key ) {
				$raw[ $name ] = round( (float) ( $sub[ $key ] ?? 0 ), 2 );
			}

			return array(
				'raw'      => $raw,
				'orders'   => (int) ( $sub['orders_count'] ?? 0 ),
				'gross'    => Format::money( (float) ( $sub['gross_sales'] ?? 0 ) ),
				'refunds'  => Format::money( (float) ( $sub['refunds'] ?? 0 ) ),
				'coupons'  => Format::money( (float) ( $sub['coupons'] ?? 0 ) ),
				'net'      => Format::money( (float) ( $sub['net_revenue'] ?? 0 ) ),
				'taxes'    => Format::money( (float) ( $sub['taxes'] ?? 0 ) ),
				'shipping' => Format::money( (float) ( $sub['shipping'] ?? 0 ) ),
				'total'    => Format::money( (float) ( $sub['total_sales'] ?? 0 ) ),
			);
		};

		$rows = array();
		foreach ( (array) ( $stats['intervals'] ?? array() ) as $bucket ) {
			$rows[] = array_merge(
				array( 'date' => $this->bucket_name( (string) ( $bucket['date_start'] ?? '' ), (string) $data['interval'] ) ),
				$line( (array) ( $bucket['subtotals'] ?? array() ) )
			);
		}

		return array_merge(
			$data,
			array(
				'rows'   => array_reverse( $rows ),
				'totals' => $line( (array) ( $stats['totals'] ?? array() ) ),
			)
		);
	}

	/**
	 * The label of a table row: a day, a month or "2026 Q1".
	 *
	 * @param string $start    The bucket's start date.
	 * @param string $interval day, week, month or quarter.
	 */
	private function bucket_name( string $start, string $interval ): string {
		if ( 'quarter' === $interval ) {
			return substr( $start, 0, 4 ) . ' Q' . (string) ( (int) ceil( (int) substr( $start, 5, 2 ) / 3 ) );
		}

		return substr( $start, 0, 'month' === $interval ? 7 : 10 );
	}

	/**
	 * The buckets of a revenue-stats reply, with the figures the chart can show.
	 *
	 * @param array<mixed> $stats Reply of /wc-analytics/reports/revenue/stats with intervals.
	 * @return array<int, array<string, mixed>>
	 */
	private function series( array $stats, array $defs ): array {
		$out = array();

		foreach ( (array) ( $stats['intervals'] ?? array() ) as $bucket ) {
			$sub                   = (array) ( $bucket['subtotals'] ?? array() );
			$sub['num_items_sold'] = $sub['num_items_sold'] ?? ( $sub['items_sold'] ?? 0 );
			$point                 = array( 'date' => substr( (string) ( $bucket['date_start'] ?? '' ), 0, 10 ) );

			foreach ( $defs as $def ) {
				$point[ $def[0] ] = round( (float) ( $sub[ $def[1] ] ?? 0 ), 2 );
			}

			$out[] = $point;
		}

		return $out;
	}

	/**
	 * @param array<string, string> $range after/before.
	 * @return array<int, array<string, mixed>>
	 */
	private function products( array $range ): array {
		$rows = array();

		foreach ( $this->ask(
			'/wc-analytics/reports/products',
			array_merge(
				$range,
				array(
					'orderby'       => 'net_revenue',
					'order'         => 'desc',
					'per_page'      => 100,
					'extended_info' => true,
				)
			)
		) as $row ) {
			$info   = (array) ( $row['extended_info'] ?? array() );
			$status = (string) ( $info['stock_status'] ?? '' );
			$rows[] = array(
				'id'           => (int) ( $row['product_id'] ?? 0 ),
				'name'         => html_entity_decode( (string) ( $info['name'] ?? '#' . ( $row['product_id'] ?? '' ) ), ENT_QUOTES, 'UTF-8' ),
				'sku'          => (string) ( $info['sku'] ?? '' ),
				'stock_status' => in_array( $status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ? $status : '',
				'items'        => (int) ( $row['items_sold'] ?? 0 ),
				'orders'       => (int) ( $row['orders_count'] ?? 0 ),
				'net'          => Format::money( (float) ( $row['net_revenue'] ?? 0 ) ),
				'raw'          => array(
					'items'  => (int) ( $row['items_sold'] ?? 0 ),
					'orders' => (int) ( $row['orders_count'] ?? 0 ),
					'net'    => round( (float) ( $row['net_revenue'] ?? 0 ), 2 ),
					'stock'  => $status,
				),
			);
		}

		return $rows;
	}

	/**
	 * @param array<string, string> $range after/before.
	 * @return array<int, array<string, mixed>>
	 */
	private function categories( array $range ): array {
		$rows = array();

		foreach ( $this->ask(
			'/wc-analytics/reports/categories',
			array_merge(
				$range,
				array(
					'orderby'       => 'net_revenue',
					'order'         => 'desc',
					'per_page'      => 100,
					'extended_info' => true,
				)
			)
		) as $row ) {
			$term   = get_term( (int) ( $row['category_id'] ?? 0 ), 'product_cat' );
			$rows[] = array(
				'id'     => (int) ( $row['category_id'] ?? 0 ),
				'name'   => $term instanceof \WP_Term ? html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) : '#' . ( $row['category_id'] ?? '' ),
				'items'  => (int) ( $row['items_sold'] ?? 0 ),
				'orders' => (int) ( $row['orders_count'] ?? 0 ),
				'net'    => Format::money( (float) ( $row['net_revenue'] ?? 0 ) ),
				'raw'    => array(
					'items'  => (int) ( $row['items_sold'] ?? 0 ),
					'orders' => (int) ( $row['orders_count'] ?? 0 ),
					'net'    => round( (float) ( $row['net_revenue'] ?? 0 ), 2 ),
				),
			);
		}

		return $rows;
	}

	/**
	 * @param array<string, string> $range after/before.
	 * @return array<int, array<string, mixed>>
	 */
	private function coupons( array $range ): array {
		$rows = array();

		foreach ( $this->ask(
			'/wc-analytics/reports/coupons',
			array_merge(
				$range,
				array(
					'orderby'       => 'amount',
					'order'         => 'desc',
					'per_page'      => 100,
					'extended_info' => true,
				)
			)
		) as $row ) {
			$rows[] = array(
				'id'     => (int) ( $row['coupon_id'] ?? 0 ),
				'name'   => html_entity_decode( (string) ( $row['extended_info']['code'] ?? '#' . ( $row['coupon_id'] ?? '' ) ), ENT_QUOTES, 'UTF-8' ),
				'orders' => (int) ( $row['orders_count'] ?? 0 ),
				'amount' => Format::money( (float) ( $row['amount'] ?? 0 ) ),
				'raw'    => array(
					'orders' => (int) ( $row['orders_count'] ?? 0 ),
					'amount' => round( (float) ( $row['amount'] ?? 0 ), 2 ),
				),
			);
		}

		return $rows;
	}

	/**
	 * @param array<string, string> $range after/before.
	 * @return array<int, array<string, mixed>>
	 */
	private function taxes( array $range ): array {
		$rows = array();

		foreach ( $this->ask(
			'/wc-analytics/reports/taxes',
			array_merge(
				$range,
				array(
					'orderby'  => 'total_tax',
					'order'    => 'desc',
					'per_page' => 100,
				)
			)
		) as $row ) {
			$rows[] = array(
				'id'        => (int) ( $row['tax_rate_id'] ?? 0 ),
				'name'      => html_entity_decode( (string) ( $row['tax_code'] ?? '#' . ( $row['tax_rate_id'] ?? '' ) ), ENT_QUOTES, 'UTF-8' ),
				'orders'    => (int) ( $row['orders_count'] ?? 0 ),
				'order_tax' => Format::money( (float) ( $row['order_tax'] ?? 0 ) ),
				'ship_tax'  => Format::money( (float) ( $row['shipping_tax'] ?? 0 ) ),
				'total'     => Format::money( (float) ( $row['total_tax'] ?? 0 ) ),
				'raw'       => array(
					'orders'    => (int) ( $row['orders_count'] ?? 0 ),
					'order_tax' => round( (float) ( $row['order_tax'] ?? 0 ), 2 ),
					'ship_tax'  => round( (float) ( $row['shipping_tax'] ?? 0 ), 2 ),
					'total'     => round( (float) ( $row['total_tax'] ?? 0 ), 2 ),
				),
			);
		}

		return $rows;
	}

	/**
	 * @param array<string, string> $range after/before (of the last order).
	 * @return array<int, array<string, mixed>>
	 */
	private function customers( array $range ): array {
		$rows = array();

		foreach ( $this->ask(
			'/wc-analytics/reports/customers',
			array_merge(
				$range,
				array(
					'orderby'  => 'total_spend',
					'order'    => 'desc',
					'per_page' => 100,
				)
			)
		) as $row ) {
			$rows[] = array(
				'id'       => (int) ( $row['id'] ?? 0 ),
				'name'     => (string) ( $row['name'] ?? '' ),
				'location' => trim( implode( ', ', array_filter( array( (string) ( $row['city'] ?? '' ), (string) ( $row['country'] ?? '' ) ) ) ) ),
				'orders'   => (int) ( $row['orders_count'] ?? 0 ),
				'spent'    => Format::money( (float) ( $row['total_spend'] ?? 0 ) ),
				'average'  => Format::money( (float) ( $row['avg_order_value'] ?? 0 ) ),
				'raw'      => array(
					'orders'  => (int) ( $row['orders_count'] ?? 0 ),
					'spent'   => round( (float) ( $row['total_spend'] ?? 0 ), 2 ),
					'average' => round( (float) ( $row['avg_order_value'] ?? 0 ), 2 ),
				),
			);
		}

		return $rows;
	}
}
