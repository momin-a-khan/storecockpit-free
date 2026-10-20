<?php
/**
 * Manual courier: the owner books the parcel in the courier's own app or portal, then saves the courier name and
 * tracking number on the order. No API, no keys, no cost. Real API couriers come from the Pro add-on.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Shipping;

use StoreCockpit\Couriers\CourierInterface;

defined( 'ABSPATH' ) || exit;

final class ManualCourier implements CourierInterface {

	public function id(): string {
		return 'manual';
	}

	public function label(): string {
		return __( 'Other courier (enter tracking number)', 'storecockpit' );
	}

	public function is_ready(): bool {
		return true;
	}

	public function fields(): array {
		return array(
			array(
				'key'      => 'courier_name',
				'label'    => __( 'Courier name', 'storecockpit' ),
				'required' => true,
				'type'     => 'text',
			),
			array(
				'key'      => 'tracking_code',
				'label'    => __( 'Tracking or consignment number', 'storecockpit' ),
				'required' => true,
				'type'     => 'text',
			),
			array(
				'key'      => 'tracking_url',
				'label'    => __( 'Tracking link (optional)', 'storecockpit' ),
				'required' => false,
				'type'     => 'url',
			),
		);
	}

	public function book( \WC_Order $order, array $input ) {
		$name = mb_substr( sanitize_text_field( (string) ( $input['courier_name'] ?? '' ) ), 0, 60 );
		$code = mb_substr( sanitize_text_field( (string) ( $input['tracking_code'] ?? '' ) ), 0, 80 );
		$url  = esc_url_raw( (string) ( $input['tracking_url'] ?? '' ), array( 'http', 'https' ) );

		if ( '' === $name || '' === $code ) {
			return new \WP_Error( 'stcp_courier_input', __( 'Enter the courier name and the tracking number.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		return array(
			'courier_label'  => $name,
			'consignment_id' => $code,
			'tracking_code'  => $code,
			'tracking_url'   => $url,
			'status'         => 'booked',
			'status_label'   => __( 'Sent', 'storecockpit' ),
		);
	}

	public function supports_tracking(): bool {
		return false;
	}

	public function track( array $booking ) {
		return new \WP_Error( 'stcp_courier_unsupported', __( 'This courier cannot be tracked from here.', 'storecockpit' ), array( 'status' => 400 ) );
	}

	public function supports_cancel(): bool {
		return false;
	}

	public function cancel( array $booking ) {
		return true;
	}
}
