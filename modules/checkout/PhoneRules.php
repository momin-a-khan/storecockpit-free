<?php
/**
 * Phone numbers at checkout: validate (a Bangladeshi number strictly, any other country by the digits every country shares)
 * and save a Bangladeshi number in one form.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Checkout;

use StoreCockpit\Settings;
use StoreCockpit\Support\Phone;

defined( 'ABSPATH' ) || exit;

final class PhoneRules {

	public function hooks(): void {
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_classic' ), 10, 2 );
		add_filter( 'woocommerce_process_checkout_field_billing_phone', array( $this, 'normalize' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'validate_block' ), 5, 1 );
	}

	private function enabled(): bool {
		return (bool) Settings::get( 'bd_phone_validation', true, 'checkout' );
	}

	private function message( string $country ): string {
		return 'BD' === $country
			? __( 'Please enter a valid mobile number, like 01712345678.', 'storecockpit' )
			: __( 'Please enter a valid phone number.', 'storecockpit' );
	}

	/**
	 * @param array<string, mixed> $data   Posted checkout data.
	 * @param \WP_Error            $errors Validation errors.
	 */
	public function validate_classic( $data, $errors ): void {
		$phone = trim( (string) ( $data['billing_phone'] ?? '' ) );

		$country = $this->country( $data );

		// Empty is WooCommerce's own "required" check.
		if ( ! $this->enabled() || '' === $phone ) {
			return;
		}

		if ( ! Phone::is_valid( $phone, $country ) ) {
			$errors->add( 'stcp_phone_invalid', $this->message( $country ), array( 'id' => 'billing_phone' ) );
		}
	}

	/**
	 * @param \WC_Order $order Order from the Store API.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException For an invalid number.
	 */
	public function validate_block( $order ): void {
		$phone = trim( (string) $order->get_billing_phone() );

		$country = (string) $order->get_billing_country();

		if ( ! $this->enabled() || '' === $phone ) {
			return;
		}

		if ( ! Phone::is_valid( $phone, $country ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for a JSON error; escaping would show entities to the customer.
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'stcp_phone_invalid', $this->message( $country ), 400 );
		}
	}

	/**
	 * Save +8801712345678 as 01712345678, but only for Bangladeshi numbers.
	 *
	 * @param mixed $value Phone as typed.
	 * @return mixed
	 */
	public function normalize( $value ) {
		if ( ! $this->enabled() || ! is_string( $value ) || ! Phone::is_valid_bd( $value ) ) {
			return $value;
		}

		return Phone::normalize( $value, 'BD' );
	}

	/**
	 * Billing country as posted; when the field is hidden (single-country store), the store's base country.
	 *
	 * @param array<string, mixed> $data Posted checkout data.
	 */
	private function country( array $data ): string {
		$country = (string) ( $data['billing_country'] ?? '' );

		return '' !== $country ? $country : (string) WC()->countries->get_base_country();
	}
}
