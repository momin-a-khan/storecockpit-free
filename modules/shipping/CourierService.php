<?php
/**
 * Book, track and cancel through a courier adapter, with the safety rules that do not belong in adapters:
 * one booking per order, no double submit, an order note for every step.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Shipping;

use StoreCockpit\Couriers\CourierRegistry;

defined( 'ABSPATH' ) || exit;

final class CourierService {

	/**
	 * @param array<string, string> $input Values for the courier's fields().
	 * @return true|\WP_Error
	 */
	public static function book( \WC_Order $order, string $courier_id, array $input ) {
		$courier = CourierRegistry::get( $courier_id );

		if ( null === $courier ) {
			return self::error( 'stcp_courier_unknown', __( 'This courier is not available.', 'storecockpit' ), 404 );
		}
		if ( ! $courier->is_ready() ) {
			return self::error( 'stcp_courier_not_ready', __( 'This courier is not set up yet. Add its keys first.', 'storecockpit' ), 409 );
		}
		if ( null !== Booking::get( $order ) ) {
			return self::error( 'stcp_courier_already', __( 'This order is already sent to a courier.', 'storecockpit' ), 409 );
		}

		$lock = self::lock_name( $order );
		if ( ! self::lock( $lock ) ) {
			return self::busy();
		}

		try {
			// Another request may have booked while we waited for the lock: look again with a fresh copy.
			$fresh = wc_get_order( $order->get_id() );
			if ( $fresh instanceof \WC_Order && null !== Booking::get( $fresh ) ) {
				return self::error( 'stcp_courier_already', __( 'This order is already sent to a courier.', 'storecockpit' ), 409 );
			}

			$result = $courier->book( $order, $input );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$record = array(
				'courier'        => $courier->id(),
				'courier_label'  => (string) ( $result['courier_label'] ?? $courier->label() ),
				'consignment_id' => (string) ( $result['consignment_id'] ?? '' ),
				'tracking_code'  => (string) ( $result['tracking_code'] ?? '' ),
				'tracking_url'   => esc_url_raw( (string) ( $result['tracking_url'] ?? '' ), array( 'http', 'https' ) ),
				'status'         => (string) ( $result['status'] ?? 'booked' ),
				'status_label'   => (string) ( $result['status_label'] ?? '' ),
				'booked_at'      => gmdate( 'c' ),
				'booked_by'      => get_current_user_id(),
			);

			// Saved while the lock is still held, so a second request cannot see "not booked yet" and book again.
			Booking::save( $order, $record );
		} finally {
			delete_option( $lock );
		}

		$order->add_order_note(
			sprintf(
				/* translators: 1: courier name, 2: tracking number */
				__( 'Sent to %1$s. Tracking: %2$s', 'storecockpit' ),
				$record['courier_label'],
				'' !== $record['tracking_code'] ? $record['tracking_code'] : '—'
			)
		);

		return true;
	}

	/**
	 * @return true|\WP_Error
	 */
	public static function track( \WC_Order $order ) {
		$lock = self::lock_name( $order );
		if ( ! self::lock( $lock ) ) {
			return self::busy();
		}

		try {
			return self::track_locked( self::fresh( $order ) );
		} finally {
			delete_option( $lock );
		}
	}

	/**
	 * @return true|\WP_Error
	 */
	private static function track_locked( \WC_Order $order ) {
		$booking = Booking::get( $order );
		$courier = $booking ? CourierRegistry::get( (string) $booking['courier'] ) : null;

		if ( null === $booking || null === $courier || ! $courier->supports_tracking() ) {
			return self::error( 'stcp_courier_unsupported', __( 'This courier cannot be tracked from here.', 'storecockpit' ), 400 );
		}

		$result = $courier->track( $booking );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$booking['status']       = (string) ( $result['status'] ?? $booking['status'] );
		$booking['status_label'] = (string) ( $result['status_label'] ?? $booking['status_label'] );
		Booking::save( $order, $booking );

		return true;
	}

	/**
	 * Cancel at the courier (when it supports that) and clear the booking.
	 *
	 * @return true|\WP_Error
	 */
	public static function cancel( \WC_Order $order ) {
		$lock = self::lock_name( $order );
		if ( ! self::lock( $lock ) ) {
			return self::busy();
		}

		try {
			return self::cancel_locked( self::fresh( $order ) );
		} finally {
			delete_option( $lock );
		}
	}

	/**
	 * @return true|\WP_Error
	 */
	private static function cancel_locked( \WC_Order $order ) {
		$booking = Booking::get( $order );

		if ( null === $booking ) {
			return self::error( 'stcp_courier_none', __( 'This order is not sent to a courier.', 'storecockpit' ), 404 );
		}

		$courier = CourierRegistry::get( (string) $booking['courier'] );
		if ( $courier && $courier->supports_cancel() ) {
			$result = $courier->cancel( $booking );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		Booking::clear( $order );
		$order->add_order_note(
			sprintf(
				/* translators: %s: courier name */
				__( 'Courier booking removed (%s).', 'storecockpit' ),
				(string) $booking['courier_label']
			)
		);

		return true;
	}

	/**
	 * Short lock so a double tap cannot book twice. add_option fails when the row exists (the option name is unique in
	 * the database, so only one request can create it). A lock older than a minute is stale; taking it over is one
	 * UPDATE that only changes the row while it still holds the old time, so when two requests find the same stale
	 * lock, only one of them changes it and gets the lock.
	 */
	private static function lock( string $name ): bool {
		global $wpdb;

		if ( add_option( $name, time(), '', false ) ) {
			return true;
		}

		$held = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock must be read from the database itself, not from a cache.

		if ( null === $held || time() - (int) $held <= MINUTE_IN_SECONDS ) {
			return false;
		}

		$taken = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) time(), $name, (string) $held ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic take-over of a stale lock.

		if ( 1 !== $taken ) {
			return false;
		}

		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );

		return true;
	}

	/**
	 * One lock per order for booking, tracking and removing, so none of them runs on top of another.
	 */
	private static function lock_name( \WC_Order $order ): string {
		return 'stcp_lock_courier_' . $order->get_id();
	}

	private static function busy(): \WP_Error {
		return self::error( 'stcp_courier_busy', __( 'This order is being sent right now. Please wait a moment.', 'storecockpit' ), 409 );
	}

	/**
	 * The order as it is now: another request may have changed the booking while we waited for the lock.
	 */
	private static function fresh( \WC_Order $order ): \WC_Order {
		$fresh = wc_get_order( $order->get_id() );

		return $fresh instanceof \WC_Order ? $fresh : $order;
	}

	private static function error( string $code, string $message, int $status ): \WP_Error {
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
