<?php
/**
 * Pathao Courier as a courier adapter: book a parcel from the order and check its status. Pathao works out the city,
 * zone and area from the written address, so the booking needs only the order. Pathao's merchant API has no cancel
 * call, so a booking can only be removed here and has to be cancelled in the Pathao merchant panel.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Shipping;

use StoreCockpit\Couriers\CourierInterface;
use StoreCockpit\Support\Phone;

defined( 'ABSPATH' ) || exit;

final class PathaoCourier implements CourierInterface {

	public function id(): string {
		return 'pathao';
	}

	public function label(): string {
		return __( 'Pathao Courier', 'storecockpit' );
	}

	public function is_ready(): bool {
		return Pathao::enabled() && Pathao::has_keys() && '' !== Pathao::store_id();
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
				'label'    => __( 'Parcel weight in kg (0.5 to 10, empty for 0.5)', 'storecockpit' ),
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
			return new \WP_Error( 'stcp_pa_phone', __( 'Pathao needs a mobile number like 01XXXXXXXXX. Fix the phone number on the order first.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		if ( '' === $name ) {
			$name = trim( (string) $order->get_billing_company() );
		}
		$address = SteadfastCourier::address( $order );
		if ( '' === $name || '' === $address ) {
			return new \WP_Error( 'stcp_pa_address', __( 'The order needs the customer name and address before it can be sent.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		$cod = SteadfastCourier::cod_amount( $order, (string) ( $input['cod_amount'] ?? '' ) );
		if ( is_wp_error( $cod ) ) {
			return $cod;
		}

		$weight = trim( (string) ( $input['weight'] ?? '' ) );
		if ( '' !== $weight && ( ! is_numeric( $weight ) || (float) $weight < 0.5 || (float) $weight > 10 ) ) {
			return new \WP_Error( 'stcp_pa_weight', __( 'Enter the weight in kilograms between 0.5 and 10, like 1.5.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		$note = trim( sanitize_text_field( (string) ( $input['note'] ?? '' ) ) );
		if ( '' === $note ) {
			$note = trim( sanitize_text_field( (string) $order->get_customer_note() ) );
		}

		$names    = array();
		$quantity = 0;
		foreach ( $order->get_items() as $item ) {
			$names[]   = $item->get_name();
			$quantity += max( 1, (int) $item->get_quantity() );
		}

		$reply = Pathao::request(
			'POST',
			'aladdin/api/v1/orders',
			array(
				'store_id'            => (int) Pathao::store_id(),
				'merchant_order_id'   => (string) $order->get_order_number(),
				'recipient_name'      => mb_substr( $name, 0, 100 ),
				'recipient_phone'     => $phone,
				'recipient_address'   => mb_substr( $address, 0, 220 ),
				'delivery_type'       => 48,
				'item_type'           => 2,
				'item_quantity'       => max( 1, $quantity ),
				'item_weight'         => '' === $weight ? 0.5 : round( (float) $weight, 1 ),
				'item_description'    => mb_substr( implode( ', ', $names ), 0, 200 ),
				'special_instruction' => mb_substr( $note, 0, 250 ),
				'amount_to_collect'   => (int) round( $cod ),
			)
		);

		if ( is_wp_error( $reply ) ) {
			return $reply;
		}

		$data = isset( $reply['data'] ) && is_array( $reply['data'] ) ? $reply['data'] : array();
		$cid  = isset( $data['consignment_id'] ) && is_scalar( $data['consignment_id'] ) ? (string) $data['consignment_id'] : '';
		if ( '' === $cid ) {
			return Pathao::reply_error();
		}

		$status = isset( $data['order_status'] ) && is_scalar( $data['order_status'] ) ? sanitize_key( (string) $data['order_status'] ) : 'pending';

		return array(
			'courier_label'  => $this->label(),
			'consignment_id' => $cid,
			'tracking_code'  => $cid,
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
			return new \WP_Error( 'stcp_pa_no_id', __( 'This booking has no Pathao consignment number.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		$reply = Pathao::request( 'GET', 'aladdin/api/v1/orders/' . $cid . '/info' );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}

		$data = isset( $reply['data'] ) && is_array( $reply['data'] ) ? $reply['data'] : array();
		if ( empty( $data['order_status'] ) || ! is_scalar( $data['order_status'] ) ) {
			return Pathao::reply_error();
		}

		$status = sanitize_key( (string) $data['order_status'] );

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
	 * Pathao's statuses in plain words. A status this list does not know is shown as Pathao spelled it.
	 */
	public static function status_label( string $status ): string {
		$key    = strtolower( str_replace( '-', '_', $status ) );
		$labels = array(
			'pending'                   => __( 'Waiting to be reviewed', 'storecockpit' ),
			'pickup_requested'          => __( 'Pickup requested', 'storecockpit' ),
			'assigned_for_pickup'       => __( 'Pickup requested', 'storecockpit' ),
			'picked'                    => __( 'Picked up', 'storecockpit' ),
			'pickup'                    => __( 'Picked up', 'storecockpit' ),
			'at_the_sorting_hub'        => __( 'In transit', 'storecockpit' ),
			'in_transit'                => __( 'In transit', 'storecockpit' ),
			'received_at_last_mile_hub' => __( 'In transit', 'storecockpit' ),
			'assigned_for_delivery'     => __( 'Out for delivery', 'storecockpit' ),
			'out_for_delivery'          => __( 'Out for delivery', 'storecockpit' ),
			'delivered'                 => __( 'Delivered', 'storecockpit' ),
			'partial_delivery'          => __( 'Partly delivered', 'storecockpit' ),
			'return'                    => __( 'Returned', 'storecockpit' ),
			'returned'                  => __( 'Returned', 'storecockpit' ),
			'cancelled'                 => __( 'Cancelled', 'storecockpit' ),
			'on_hold'                   => __( 'On hold', 'storecockpit' ),
			'hold'                      => __( 'On hold', 'storecockpit' ),
		);

		return $labels[ $key ] ?? ucfirst( str_replace( '_', ' ', $key ) );
	}
}
