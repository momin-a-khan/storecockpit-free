<?php
/**
 * RedX as a courier adapter: book a parcel from the order and look up its tracking. RedX works out the delivery area
 * from the written address. RedX's open API has no cancel call here, so a booking can only be removed from the order.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Shipping;

use StoreCockpit\Couriers\CourierInterface;
use StoreCockpit\Support\Phone;

defined( 'ABSPATH' ) || exit;

final class RedxCourier implements CourierInterface {

	public function id(): string {
		return 'redx';
	}

	public function label(): string {
		return __( 'RedX', 'storecockpit' );
	}

	public function is_ready(): bool {
		return Redx::has_keys() && Redx::enabled();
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
				'key'      => 'weight',
				'label'    => __( 'Parcel weight in grams (empty for 500)', 'storecockpit' ),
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
			return new \WP_Error( 'stcp_rx_phone', __( 'RedX needs a mobile number like 01XXXXXXXXX. Fix the phone number on the order first.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		if ( '' === $name ) {
			$name = trim( (string) $order->get_billing_company() );
		}
		$address = SteadfastCourier::address( $order );
		if ( '' === $name || '' === $address ) {
			return new \WP_Error( 'stcp_rx_address', __( 'The order needs the customer name and address before it can be sent.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		$cod = SteadfastCourier::cod_amount( $order, (string) ( $input['cod_amount'] ?? '' ) );
		if ( is_wp_error( $cod ) ) {
			return $cod;
		}

		$weight = trim( (string) ( $input['weight'] ?? '' ) );
		if ( '' !== $weight && ( ! ctype_digit( $weight ) || (int) $weight < 1 ) ) {
			return new \WP_Error( 'stcp_rx_weight', __( 'Enter the weight in grams as a whole number, like 800.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		$note = trim( sanitize_text_field( (string) ( $input['note'] ?? '' ) ) );
		if ( '' === $note ) {
			$note = trim( sanitize_text_field( (string) $order->get_customer_note() ) );
		}

		$reply = Redx::request(
			'POST',
			'wordpress/parcel',
			array(
				'customer_name'          => mb_substr( $name, 0, 100 ),
				'customer_phone'         => $phone,
				'customer_address'       => mb_substr( $address, 0, 250 ),
				'merchant_invoice_id'    => (string) $order->get_order_number(),
				'cash_collection_amount' => $cod,
				'parcel_weight'          => '' === $weight ? 500 : (int) $weight,
				'instruction'            => mb_substr( $note, 0, 250 ),
				'value'                  => (float) $order->get_total(),
			)
		);

		if ( is_wp_error( $reply ) ) {
			return $reply;
		}

		$tracking = isset( $reply['tracking_id'] ) && is_scalar( $reply['tracking_id'] ) ? sanitize_text_field( (string) $reply['tracking_id'] ) : '';
		if ( '' === $tracking ) {
			return Redx::reply_error();
		}

		return array(
			'courier_label'  => $this->label(),
			'consignment_id' => $tracking,
			'tracking_code'  => $tracking,
			'tracking_url'   => '',
			'status'         => 'booked',
			'status_label'   => __( 'Booked', 'storecockpit' ),
		);
	}

	public function supports_tracking(): bool {
		return true;
	}

	/**
	 * RedX answers with a list of tracking events ({"tracking": [{"message_en": "...", "time": "..."}]}); the newest
	 * one is the status. RedX's own words are shown as they are.
	 */
	public function track( array $booking ) {
		$id = rawurlencode( (string) ( $booking['consignment_id'] ?? '' ) );
		if ( '' === $id ) {
			return new \WP_Error( 'stcp_rx_no_id', __( 'This booking has no RedX tracking number.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		$reply = Redx::request( 'GET', 'parcel/track/' . $id );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}

		$events = isset( $reply['tracking'] ) && is_array( $reply['tracking'] ) ? $reply['tracking'] : array();
		$latest = null;
		$when   = 0;
		foreach ( $events as $event ) {
			if ( ! is_array( $event ) || empty( $event['message_en'] ) || ! is_scalar( $event['message_en'] ) ) {
				continue;
			}
			$time = isset( $event['time'] ) && is_scalar( $event['time'] ) ? (int) strtotime( (string) $event['time'] ) : 0;
			if ( null === $latest || $time >= $when ) {
				$latest = $event;
				$when   = $time;
			}
		}

		if ( null === $latest ) {
			return Redx::reply_error();
		}

		$text = sanitize_text_field( (string) $latest['message_en'] );

		return array(
			'status'       => sanitize_key( $text ),
			'status_label' => $text,
		);
	}

	public function supports_cancel(): bool {
		return false;
	}

	public function cancel( array $booking ) {
		return true;
	}
}
