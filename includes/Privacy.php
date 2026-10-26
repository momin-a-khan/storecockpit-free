<?php
/**
 * Privacy: suggested policy text, and erasing the order meta StoreCockpit adds when WooCommerce erases an order's personal data.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit;

defined( 'ABSPATH' ) || exit;

final class Privacy {

	public function hooks(): void {
		add_action( 'admin_init', array( $this, 'add_policy_text' ) );
		add_filter( 'woocommerce_privacy_remove_order_personal_data_meta', array( $this, 'erasable_meta' ) );
	}

	public function add_policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		wp_add_privacy_policy_content(
			'StoreCockpit',
			wp_kses_post(
				'<p class="privacy-policy-tutorial">' . __( 'StoreCockpit does not track visitors and loads nothing from other sites. It contacts an outside service only when you connect a courier, as described below. This text is a suggestion; check it against how you use the plugin.', 'storecockpit' ) . '</p>' .
				'<h2>' . __( 'Orders and fraud protection', 'storecockpit' ) . '</h2>' .
				'<p>' . __( 'When a customer places an order, we save their phone number in a standard form and the IP address of their connection with the order. We use them only to spot repeat or fraudulent orders and to apply our blocklist. We may keep a phone number, IP address or email address on a blocklist if it was used for a fake order.', 'storecockpit' ) . '</p>' .
				'<h2>' . __( 'Couriers', 'storecockpit' ) . '</h2>' .
				'<p>' . __( 'If we send an order to a courier such as Steadfast Courier from the order screen, we send that courier the customer\'s name, phone number and delivery address, the order number and the amount to collect, so the courier can deliver the parcel. If we check a customer\'s earlier parcels with a courier, we send the phone number.', 'storecockpit' ) . '</p>'
			)
		);
	}

	/**
	 * Tell WooCommerce's eraser which of our order meta holds personal data.
	 *
	 * @param array<string, string> $meta Meta key => data type.
	 * @return array<string, string>
	 */
	public function erasable_meta( $meta ): array {
		$meta                = (array) $meta;
		$meta['_stcp_phone'] = 'phone';
		$meta['_stcp_ip']    = 'ip';

		return $meta;
	}
}
