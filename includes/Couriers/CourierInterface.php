<?php
/**
 * The contract every courier adapter fulfils. Free ships a Manual courier; API couriers (Steadfast, Pathao, RedX…)
 * live in the Pro add-on and register themselves with the `stcp_couriers` filter.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Couriers;

defined( 'ABSPATH' ) || exit;

interface CourierInterface {

	/**
	 * Unique id, e.g. 'steadfast'.
	 */
	public function id(): string;

	/**
	 * Name shown on buttons and in the order.
	 */
	public function label(): string;

	/**
	 * True when it can be used now (e.g. API keys are saved).
	 */
	public function is_ready(): bool;

	/**
	 * Extra input the panel should ask for before booking. Each: key, label, required (bool), type ('text' or 'url').
	 * Return an empty array when booking needs nothing but the order.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function fields(): array;

	/**
	 * Hand the order to the courier. Must be safe against being called twice for the same order by the caller only;
	 * the service already refuses a second booking.
	 *
	 * @param \WC_Order            $order Order to ship.
	 * @param array<string, string> $input Values for fields().
	 * @return array<string, string>|\WP_Error consignment_id, tracking_code, tracking_url, status (machine), status_label (human).
	 */
	public function book( \WC_Order $order, array $input );

	public function supports_tracking(): bool;

	/**
	 * Fresh status of a booking.
	 *
	 * @param array<string, mixed> $booking The saved booking record.
	 * @return array<string, string>|\WP_Error status, status_label.
	 */
	public function track( array $booking );

	public function supports_cancel(): bool;

	/**
	 * Cancel the parcel at the courier.
	 *
	 * @param array<string, mixed> $booking The saved booking record.
	 * @return true|\WP_Error
	 */
	public function cancel( array $booking );
}
