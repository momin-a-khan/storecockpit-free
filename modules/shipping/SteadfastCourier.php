<?php
/**
 * Steadfast Courier as a courier adapter: book a parcel from the order, check its status, and take status updates
 * pushed by Steadfast (see Rest::steadfast_webhook()). Steadfast's merchant API has no cancel call, so a booking
 * can only be removed here (the order screen says so) and has to be cancelled in the Steadfast account.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Shipping;

use StoreCockpit\Couriers\CourierInterface;
use StoreCockpit\Support\Phone;

defined( 'ABSPATH' ) || exit;

final class SteadfastCourier implements CourierInterface {

	const ATTEMPTS = '_stcp_sf_attempts';

	public function id(): string {
		return 'steadfast';
	}

	public function label(): string {
		return __( 'Steadfast Courier', 'storecockpit' );
	}

	public function is_ready(): bool {
		return Steadfast::has_keys() && Steadfast::enabled();
	}

	public function fields(): array {
		return array(
			array(
				'key'      => 'cod_amount',
				'label'    => __( 'Cash to collect (leave empty for the usual amount)', 'storecockpit' ),
				'required' => false,
				'type'     => 'text',
			),
			array(
				'key'      => 'note',
				'label'    => __( 'Note for the delivery person (optional)', 'storecockpit' ),
				'required' => false,
				'type'     => 'text',
			),
		);
	}

	public function book( \WC_Order $order, array $input ) {
		$phone = Phone::normalize( (string) $order->get_billing_phone(), 'BD' );
		if ( ! Phone::is_valid_bd( $phone ) ) {
			return new \WP_Error( 'stcp_sf_phone', __( 'Steadfast needs a mobile number like 01XXXXXXXXX. Fix the phone number on the order first.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		if ( '' === $name ) {
			$name = trim( (string) $order->get_billing_company() );
		}
		$address = self::address( $order );
		if ( '' === $name || '' === $address ) {
			return new \WP_Error( 'stcp_sf_address', __( 'The order needs the customer name and address before it can be sent.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		$cod = self::cod_amount( $order, (string) ( $input['cod_amount'] ?? '' ) );
		if ( is_wp_error( $cod ) ) {
			return $cod;
		}

		$note = trim( sanitize_text_field( (string) ( $input['note'] ?? '' ) ) );
		if ( '' === $note ) {
			$note = trim( sanitize_text_field( (string) $order->get_customer_note() ) );
		}

		$reply = Steadfast::request(
			'POST',
			'create_order',
			array(
				'invoice'           => self::invoice( $order ),
				'recipient_name'    => mb_substr( $name, 0, 100 ),
				'recipient_phone'   => $phone,
				'recipient_address' => mb_substr( $address, 0, 250 ),
				'cod_amount'        => $cod,
				'note'              => mb_substr( $note, 0, 250 ),
			)
		);

		if ( is_wp_error( $reply ) ) {
			return $reply;
		}

		// Steadfast answers "status 400" with a list of what it did not like, field by field.
		if ( isset( $reply['status'] ) && 400 === (int) $reply['status'] ) {
			return new \WP_Error( 'stcp_sf_refused', self::first_message( $reply ), array( 'status' => 400 ) );
		}

		$consignment = isset( $reply['consignment'] ) && is_array( $reply['consignment'] ) ? $reply['consignment'] : array();
		$cid         = isset( $consignment['consignment_id'] ) && is_scalar( $consignment['consignment_id'] ) ? (string) $consignment['consignment_id'] : '';

		if ( ( isset( $reply['status'] ) && 200 !== (int) $reply['status'] ) || '' === $cid ) {
			$message = isset( $reply['message'] ) && is_string( $reply['message'] ) && '' !== $reply['message']
				? sprintf( /* translators: %s: Steadfast's own message */ __( 'Steadfast did not take the parcel: %s', 'storecockpit' ), $reply['message'] )
				: __( 'Steadfast did not take the parcel and gave no reason.', 'storecockpit' );

			return new \WP_Error( 'stcp_sf_refused', $message, array( 'status' => 502 ) );
		}

		$order->update_meta_data( self::ATTEMPTS, (int) $order->get_meta( self::ATTEMPTS ) + 1 );

		$status = isset( $consignment['status'] ) && is_scalar( $consignment['status'] ) ? sanitize_key( (string) $consignment['status'] ) : 'in_review';
		$code   = isset( $consignment['tracking_code'] ) && is_scalar( $consignment['tracking_code'] ) ? sanitize_text_field( (string) $consignment['tracking_code'] ) : '';

		return array(
			'courier_label'  => $this->label(),
			'consignment_id' => $cid,
			'tracking_code'  => '' !== $code ? $code : $cid,
			'tracking_url'   => '',
			'status'         => $status,
			'status_label'   => self::status_label( $status ),
		);
	}

	public function supports_tracking(): bool {
		return true;
	}

	public function track( array $booking ) {
		$cid = rawurlencode( (string) ( $booking['consignment_id'] ?? '' ) );
		if ( '' === $cid ) {
			return new \WP_Error( 'stcp_sf_no_id', __( 'This booking has no Steadfast consignment number.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		$reply = Steadfast::request( 'GET', 'status_by_cid/' . $cid );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		if ( empty( $reply['delivery_status'] ) || ! is_scalar( $reply['delivery_status'] ) ) {
			return Steadfast::reply_error();
		}

		$status = sanitize_key( (string) $reply['delivery_status'] );

		return array(
			'status'       => $status,
			'status_label' => self::status_label( $status ),
		);
	}

	public function supports_cancel(): bool {
		return false;
	}

	public function cancel( array $booking ) {
		return true;
	}

	/**
	 * Take a status that Steadfast reported (by the web hook) and keep the order in step with it.
	 */
	public static function apply_status( \WC_Order $order, string $status ): void {
		$booking = Booking::get( $order );
		$status  = sanitize_key( $status );

		if ( null === $booking || '' === $status || $status === (string) $booking['status'] ) {
			return;
		}

		$booking['status']       = $status;
		$booking['status_label'] = self::status_label( $status );
		Booking::save( $order, $booking );

		$order->add_order_note(
			sprintf(
				/* translators: %s: the delivery status, e.g. "Delivered" */
				__( 'Steadfast: %s', 'storecockpit' ),
				$booking['status_label']
			)
		);
	}

	/**
	 * Steadfast's delivery statuses in plain words. A status this list does not know is shown as Steadfast spelled it.
	 */
	public static function status_label( string $status ): string {
		$labels = array(
			'in_review'                          => __( 'Waiting to be reviewed', 'storecockpit' ),
			'pending'                            => __( 'On its way', 'storecockpit' ),
			'hold'                               => __( 'On hold', 'storecockpit' ),
			'delivered'                          => __( 'Delivered', 'storecockpit' ),
			'partial_delivered'                  => __( 'Partly delivered', 'storecockpit' ),
			'cancelled'                          => __( 'Cancelled', 'storecockpit' ),
			'delivered_approval_pending'         => __( 'Delivered, waiting for approval', 'storecockpit' ),
			'partial_delivered_approval_pending' => __( 'Partly delivered, waiting for approval', 'storecockpit' ),
			'cancelled_approval_pending'         => __( 'Cancelled, waiting for approval', 'storecockpit' ),
			'unknown_approval_pending'           => __( 'Status unknown, waiting for approval', 'storecockpit' ),
			'unknown'                            => __( 'Status unknown', 'storecockpit' ),
		);

		return $labels[ $status ] ?? ucfirst( str_replace( '_', ' ', $status ) );
	}

	/**
	 * How much cash the delivery person collects. A typed amount wins; otherwise the order total (less refunds) for
	 * cash on delivery or an order that is not paid yet, and nothing for an order that is already paid.
	 *
	 * @return float|\WP_Error
	 */
	public static function cod_amount( \WC_Order $order, string $typed ) {
		$typed = trim( $typed );

		if ( '' !== $typed ) {
			if ( ! is_numeric( $typed ) || (float) $typed < 0 ) {
				return new \WP_Error( 'stcp_sf_cod', __( 'Enter the cash to collect as a number, like 1250 (or 0 for none).', 'storecockpit' ), array( 'status' => 400 ) );
			}

			return round( (float) $typed, 2 );
		}

		$due = max( 0.0, (float) $order->get_total() - (float) $order->get_total_refunded() );

		if ( 'cod' === $order->get_payment_method() || ! $order->is_paid() ) {
			return round( $due, 2 );
		}

		return 0.0;
	}

	/**
	 * Steadfast wants a unique invoice code for each parcel. The order number does; if the booking was removed and
	 * the order is sent again, a counter keeps the code unique.
	 */
	private static function invoice( \WC_Order $order ): string {
		$base     = (string) preg_replace( '/[^A-Za-z0-9_-]+/', '', (string) $order->get_order_number() );
		$base     = '' !== $base ? $base : (string) $order->get_id();
		$attempts = (int) $order->get_meta( self::ATTEMPTS );

		return $attempts > 0 ? $base . '-' . ( $attempts + 1 ) : $base;
	}

	public static function address( \WC_Order $order ): string {
		$country = $order->get_billing_country();
		$states  = WC()->countries->get_states( $country );
		$state   = $order->get_billing_state();
		$parts   = array(
			$order->get_billing_address_1(),
			$order->get_billing_address_2(),
			$order->get_billing_city(),
			is_array( $states ) && isset( $states[ $state ] ) ? $states[ $state ] : $state,
			$order->get_billing_postcode(),
		);

		return implode( ', ', array_filter( array_map( 'trim', array_map( 'strval', $parts ) ) ) );
	}

	/**
	 * The first complaint in a Steadfast "400" reply: {"errors": {"field": ["message", …]}} or a plain message.
	 *
	 * @param array<string, mixed> $reply Decoded reply.
	 */
	private static function first_message( array $reply ): string {
		if ( isset( $reply['errors'] ) && is_array( $reply['errors'] ) ) {
			foreach ( $reply['errors'] as $messages ) {
				foreach ( (array) $messages as $message ) {
					if ( is_string( $message ) && '' !== $message ) {
						return sprintf( /* translators: %s: Steadfast's own message */ __( 'Steadfast did not take the parcel: %s', 'storecockpit' ), $message );
					}
				}
			}
		}
		if ( isset( $reply['message'] ) && is_string( $reply['message'] ) && '' !== $reply['message'] ) {
			return sprintf( /* translators: %s: Steadfast's own message */ __( 'Steadfast did not take the parcel: %s', 'storecockpit' ), $reply['message'] );
		}

		return __( 'Steadfast did not take the parcel and gave no reason.', 'storecockpit' );
	}
}
