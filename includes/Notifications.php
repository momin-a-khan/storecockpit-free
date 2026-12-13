<?php
/**
 * In-panel notifications: new orders since the person last looked, and products that ran low or out.
 *
 * Only unread ones are listed: reading one (opening it, or "Mark all as read") removes it. A stock alert comes back
 * when the product's state changes (for example it drops further), because the alert's id contains that state.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit;

use StoreCockpit\Support\Capabilities;
use StoreCockpit\Support\Format;
use StoreCockpit\Support\Presenter;
use StoreCockpit\Support\Stock;

defined( 'ABSPATH' ) || exit;

final class Notifications {

	const META_SEEN      = 'stcp_notif_seen';
	const META_READ      = 'stcp_notif_read';
	const META_STOCK_SIG = 'stcp_notif_stock_sig'; // No longer used; only removed on uninstall.
	const MAX_READ_IDS   = 200;

	/**
	 * The person's unread notifications, newest orders first, then stock alerts.
	 *
	 * @return array{items: array<int, array<string, mixed>>, unread: int}
	 */
	public static function feed( int $user_id ): array {
		$seen = (int) get_user_meta( $user_id, self::META_SEEN, true );
		if ( ! $seen ) {
			$seen = time() - DAY_IN_SECONDS; // First visit: the last day's orders count as new.
		}

		$read       = self::read_ids( $user_id );
		$read_order = array();
		foreach ( $read as $id ) {
			if ( 0 === strpos( $id, 'order-' ) ) {
				$read_order[] = (int) substr( $id, 6 );
			}
		}

		$placed = array_values( array_diff( array_keys( Presenter::order_statuses() ), array( 'cancelled', 'failed', 'refunded' ) ) );
		// Order details only go to people who may see orders; stock alerts go to every store manager.
		$orders = (object) array(
			'orders' => array(),
			'total'  => 0,
		);
		if ( Capabilities::can_view_orders() ) {
			$orders = wc_get_orders(
				array(
					'status'       => $placed,
					'date_created' => '>' . $seen,
					'exclude'      => $read_order, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- At most MAX_READ_IDS ids, and only orders newer than the last look.
					'limit'        => 10,
					'orderby'      => 'date',
					'order'        => 'DESC',
					'paginate'     => true,
				)
			);
		}

		$items = array();
		foreach ( $orders->orders as $order ) {
			if ( ! $order instanceof \WC_Order ) {
				continue;
			}
			$summary = Presenter::order_summary( $order );
			$items[] = array(
				'id'     => 'order-' . $order->get_id(),
				'type'   => 'order',
				/* translators: %s: order number */
				'title'  => sprintf( __( 'New order #%s', 'storecockpit' ), $summary['number'] ),
				'text'   => $summary['customer'] . ' · ' . $summary['total'],
				'time'   => self::ago( $order->get_date_created() ),
				'href'   => '#/orders/' . $order->get_id(),
				'unread' => true,
			);
		}

		// New orders beyond the ten listed still count towards the number on the bell.
		$beyond = max( 0, (int) $orders->total - count( $orders->orders ) );

		$stock_href = self::stock_href();
		foreach ( self::stock_items() as $product ) {
			$id = 'stock-' . $product['key'];
			if ( in_array( $id, $read, true ) ) {
				continue;
			}

			$items[] = array(
				'id'     => $id,
				'type'   => 'stock',
				'title'  => $product['out']
					/* translators: %s: product name */
					? sprintf( __( 'Out of stock: %s', 'storecockpit' ), $product['name'] )
					/* translators: %s: product name */
					: sprintf( __( 'Running low: %s', 'storecockpit' ), $product['name'] ),
				'text'   => $product['out']
					? __( 'Customers cannot buy it until you add stock.', 'storecockpit' )
					/* translators: %s: quantity left */
					: sprintf( __( '%s left in stock', 'storecockpit' ), number_format_i18n( $product['qty'] ) ),
				'time'   => '',
				'href'   => $stock_href,
				'unread' => true,
			);
		}

		/**
		 * Lets modules and add-ons add notifications. Each: id (unique, stable), type, title, text, time, href.
		 * Only unread ones are listed, so add-ons list what is new for this person and leave out the rest.
		 *
		 * @param array<int, array<string, mixed>> $items   Notifications.
		 * @param int                              $user_id The person.
		 */
		$items = array_values(
			array_filter(
				(array) apply_filters( 'stcp_notifications', $items, $user_id ),
				static function ( $item ) use ( $read ) {
					return ! in_array( (string) ( $item['id'] ?? '' ), $read, true );
				}
			)
		);

		return array(
			'items'  => $items,
			'unread' => count( $items ) + $beyond,
		);
	}

	/**
	 * Mark everything as read: orders up to now, and the stock alerts listed right now.
	 */
	public static function mark_seen( int $user_id ): void {
		update_user_meta( $user_id, self::META_SEEN, time() );

		$ids = array();
		foreach ( self::stock_items() as $product ) {
			$ids[] = 'stock-' . $product['key'];
		}
		update_user_meta( $user_id, self::META_READ, $ids );
	}

	/**
	 * Mark one notification as read (the person opened it).
	 *
	 * @param string $id Notification id, e.g. "order-12" or "stock-5593:low1".
	 */
	public static function mark_read( int $user_id, string $id ): void {
		$ids   = self::read_ids( $user_id );
		$ids[] = $id;

		update_user_meta( $user_id, self::META_READ, self::prune( array_values( array_unique( $ids ) ) ) );
	}

	/**
	 * @return string[]
	 */
	private static function read_ids( int $user_id ): array {
		$ids = get_user_meta( $user_id, self::META_READ, true );

		return is_array( $ids ) ? array_map( 'strval', $ids ) : array();
	}

	/**
	 * Keep the list short: the newest order ids, and only stock alerts that still exist (when the cause is gone and
	 * comes back later, it is new again).
	 *
	 * @param string[] $ids Read ids.
	 * @return string[]
	 */
	private static function prune( array $ids ): array {
		$stock_now = array();
		foreach ( self::stock_items() as $product ) {
			$stock_now[] = 'stock-' . $product['key'];
		}

		$ids = array_filter(
			$ids,
			static function ( $id ) use ( $stock_now ) {
				return 0 !== strpos( $id, 'stock-' ) || in_array( $id, $stock_now, true );
			}
		);

		return array_slice( array_values( $ids ), -self::MAX_READ_IDS );
	}

	/**
	 * Out-of-stock and low-stock products (a few of each), with a key that changes when their state changes.
	 *
	 * @return array<int, array{key: string, name: string, qty: int, out: bool}>
	 */
	private static function stock_items(): array {
		$list = array();
		$args = array(
			'status' => 'publish',
			'type'   => Stock::types_with_variations(),
			'limit'  => 5,
		);

		foreach ( array(
			true  => Stock::out_args(),
			false => Stock::low_args(),
		) as $out => $query ) {
			foreach ( wc_get_products( array_merge( $query, $args ) ) as $product ) {
				if ( ! $product instanceof \WC_Product ) {
					continue;
				}
				$qty    = (int) $product->get_stock_quantity();
				$list[] = array(
					'key'  => $product->get_id() . ':' . ( $out ? 'out' : 'low' . $qty ),
					'name' => Format::plain( $product->get_name() ),
					'qty'  => $qty,
					'out'  => (bool) $out,
				);
			}
		}

		return $list;
	}

	private static function stock_href(): string {
		$modules = Plugin::instance()->modules();

		if ( $modules->is_enabled( 'stock' ) ) {
			return '#/stock';
		}

		return $modules->is_enabled( 'products' ) ? '#/products?stock=low' : '';
	}

	/**
	 * "5 minutes ago".
	 *
	 * @param \WC_DateTime|null $date When.
	 */
	private static function ago( $date ): string {
		if ( ! $date instanceof \WC_DateTime ) {
			return '';
		}

		/* translators: %s: time, e.g. "5 minutes" */
		return sprintf( __( '%s ago', 'storecockpit' ), human_time_diff( $date->getTimestamp() ) );
	}
}
