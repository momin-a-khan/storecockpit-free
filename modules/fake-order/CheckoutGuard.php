<?php
/**
 * Applies the checks at checkout, for both the classic checkout and the Checkout block (Store API).
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\FakeOrder;

use StoreCockpit\Support\Phone;

defined( 'ABSPATH' ) || exit;

final class CheckoutGuard {

	public function hooks(): void {
		// Classic checkout.
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_classic' ), 20, 2 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'remember_classic' ), 10, 1 );

		// Checkout block.
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'validate_block' ), 10, 1 );
	}

	/**
	 * @param array<string, mixed> $data   Posted checkout data.
	 * @param \WP_Error            $errors Validation errors (messages show on the checkout page).
	 */
	public function validate_classic( $data, $errors ): void {
		$verdict = Checker::check(
			(string) ( $data['billing_phone'] ?? '' ),
			Checker::client_ip(),
			(string) ( $data['billing_email'] ?? '' ),
			(string) ( $data['billing_country'] ?? '' ),
			Checker::device_id( true )
		);

		if ( $verdict ) {
			$errors->add( $verdict->get_error_code(), $verdict->get_error_message() );
		}
	}

	/**
	 * Keep the normalised phone, IP and device id on the order, so the order limit can count by them later.
	 *
	 * @param \WC_Order $order New order.
	 */
	public function remember_classic( $order ): void {
		$this->remember( $order );
	}

	/**
	 * @param \WC_Order $order Order from the Store API.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When the order is not allowed.
	 */
	public function validate_block( $order ): void {
		$verdict = Checker::check( (string) $order->get_billing_phone(), Checker::client_ip(), (string) $order->get_billing_email(), (string) $order->get_billing_country(), Checker::device_id( true ) );

		if ( $verdict ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for a JSON error; escaping would show &amp; and &#039; to the customer.
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( $verdict->get_error_code(), $verdict->get_error_message(), 403 );
		}

		$this->remember( $order );
	}

	private function remember( \WC_Order $order ): void {
		$phone  = Phone::normalize( (string) $order->get_billing_phone(), (string) $order->get_billing_country() );
		$ip     = Checker::client_ip();
		$device = Checker::device_id();

		if ( '' !== $phone ) {
			$order->update_meta_data( Checker::META_PHONE, $phone );
		}
		if ( '' !== $ip ) {
			$order->update_meta_data( Checker::META_IP, $ip );
		}
		if ( '' !== $device ) {
			$order->update_meta_data( Checker::META_DEV, $device );
		}
	}
}
