<?php
/**
 * Classic checkout: hide and reorder fields, friendlier labels for Bangladesh.
 * Does nothing until the owner turns "Use my own field list" on.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Checkout;

use StoreCockpit\Settings;

defined( 'ABSPATH' ) || exit;

final class Fields {

	public function hooks(): void {
		add_filter( 'woocommerce_checkout_fields', array( $this, 'customize' ), 20 );
	}

	/**
	 * @param array<string, array<string, array<string, mixed>>> $fields Checkout fields by group.
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public function customize( $fields ): array {
		$fields   = (array) $fields;
		$settings = Settings::all( 'checkout' );

		$this->phone_hints( $fields, $settings );

		if ( ! $settings['customize_fields'] ) {
			return $fields;
		}

		$hidden = array_diff( (array) $settings['field_hidden'], Module::LOCKED );

		foreach ( $hidden as $key ) {
			unset( $fields['billing'][ $key ], $fields['order'][ $key ] );
		}

		// Reorder through WooCommerce's own `priority`.
		foreach ( array_values( (array) $settings['field_order'] ) as $position => $key ) {
			foreach ( array( 'billing', 'order' ) as $group ) {
				if ( isset( $fields[ $group ][ $key ] ) ) {
					$fields[ $group ][ $key ]['priority'] = ( $position + 1 ) * 10;
				}
			}
		}

		// One name box is normal in Bangladesh: when the last name is hidden, call the first name "Full name".
		if ( ! isset( $fields['billing']['billing_last_name'] ) && isset( $fields['billing']['billing_first_name'] ) ) {
			$fields['billing']['billing_first_name']['label'] = __( 'Full name', 'storecockpit' );
		}

		if ( 'BD' === WC()->countries->get_base_country() && isset( $fields['billing']['billing_city'] ) ) {
			$fields['billing']['billing_city']['label'] = __( 'Thana / Upazila', 'storecockpit' );
		}

		return $fields;
	}

	/**
	 * Mobile keyboard and example number on the phone field.
	 *
	 * @param array<string, array<string, array<string, mixed>>> $fields   Checkout fields.
	 * @param array<string, mixed>                               $settings Module settings.
	 */
	private function phone_hints( array &$fields, array $settings ): void {
		if ( ! $settings['bd_phone_validation'] || ! isset( $fields['billing']['billing_phone'] ) ) {
			return;
		}

		$fields['billing']['billing_phone']['type']         = 'tel';
		$fields['billing']['billing_phone']['placeholder']  = '01XXXXXXXXX';
		$fields['billing']['billing_phone']['autocomplete'] = 'tel';
	}
}
