<?php
/**
 * WooCommerce shipping method: delivery charge by region. Charges are edited in the StoreCockpit panel.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Shipping;

defined( 'ABSPATH' ) || exit;

final class DistrictMethod extends \WC_Shipping_Method {

	const ID = 'stcp_district';

	/**
	 * @param int $instance_id Shipping zone instance.
	 */
	public function __construct( $instance_id = 0 ) {
		parent::__construct( $instance_id );

		$this->id                 = self::ID;
		$this->instance_id        = absint( $instance_id );
		$this->method_title       = __( 'StoreCockpit delivery charge', 'storecockpit' );
		$this->method_description = __( 'Delivery charge by region. Set the charges in the StoreCockpit panel under Delivery.', 'storecockpit' );
		$this->supports           = array( 'shipping-zones', 'instance-settings' );
		$this->tax_status         = 'none';

		$this->instance_form_fields = array();
		$this->init_instance_settings();

		$this->title = Rates::get()['title'];
	}

	/**
	 * @param array<string, mixed> $package Shipping package.
	 */
	public function calculate_shipping( $package = array() ): void {
		$destination = isset( $package['destination'] ) ? (array) $package['destination'] : array();

		if ( Rates::country() !== ( $destination['country'] ?? '' ) ) {
			return;
		}

		$quote = Rates::quote( (string) ( $destination['state'] ?? '' ), (float) ( $package['contents_cost'] ?? 0 ) );

		if ( null === $quote ) {
			return;
		}

		$this->add_rate(
			array(
				'id'      => $this->get_rate_id(),
				'label'   => $quote['label'],
				'cost'    => $quote['cost'],
				'package' => $package,
			)
		);
	}
}
