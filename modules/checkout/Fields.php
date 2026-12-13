<?php
/**
 * Classic checkout: hide and reorder fields, friendlier labels for Bangladesh.
 * Does nothing while the field list on the Checkout screen is left as it came.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Checkout;

use StoreCockpit\Settings;

defined( 'ABSPATH' ) || exit;

final class Fields {

	public function hooks(): void {
		add_filter( 'woocommerce_checkout_fields', array( $this, 'customize' ), 20 );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_min_length' ), 15, 2 );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_masks' ), 16, 2 );
		add_action( 'woocommerce_checkout_update_customer', array( $this, 'keep_profile_values' ), 20, 1 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_rules_script' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_mask_script' ) );
	}

	/**
	 * @param array<string, array<string, array<string, mixed>>> $fields Checkout fields by group.
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public function customize( $fields ): array {
		$fields   = (array) $fields;
		$settings = Settings::all( 'checkout' );

		$this->phone_hints( $fields, $settings );

		// The list on the Checkout screen is the switch: a field switched off or moved there changes the form. A list
		// left as it came (nothing hidden, default order) changes nothing. The old main switch `customize_fields` is
		// no longer read: owners turned fields off and saved while it was off, and nothing happened.
		$hidden = array_values( array_diff( (array) $settings['field_hidden'], Module::LOCKED ) );
		$order  = array_values( (array) $settings['field_order'] );

		// Required or optional: the owner's choice, except for the fields an order cannot do without.
		$required = array_values( array_diff( array_map( 'strval', (array) $settings['field_required'] ), $hidden ) );
		$optional = array_values( array_diff( array_map( 'strval', (array) $settings['field_optional'] ), Module::LOCKED, $required ) );

		$labels       = self::parse_labels( (string) $settings['field_labels_multiline'] );
		$placeholders = self::parse_labels( (string) $settings['field_placeholders_multiline'] );
		$descriptions = self::parse_labels( (string) $settings['field_descriptions_multiline'] );
		$defaults     = self::parse_labels( (string) $settings['field_defaults_multiline'] );
		$maxlengths   = array_filter( array_map( 'absint', self::parse_labels( (string) $settings['field_maxlengths_multiline'] ) ) );
		$minlengths   = array_filter( array_map( 'absint', self::parse_labels( (string) $settings['field_minlengths_multiline'] ) ) );
		$masks        = self::masks();
		$checks       = array_intersect( self::parse_labels( (string) $settings['field_validations_multiline'] ), Module::VALIDATIONS );
		$rules        = Rules::parse( (string) $settings['field_rules_json'] );

		if ( ! $hidden && ! $required && ! $optional && ! $labels && ! $placeholders && ! $descriptions && ! $defaults && ! $maxlengths && ! $minlengths && ! $masks && ! $checks && ! $rules && Module::FIELDS === $order ) {
			return $fields;
		}

		foreach ( array( 'billing', 'order' ) as $group ) {
			foreach ( $required as $key ) {
				if ( isset( $fields[ $group ][ $key ] ) ) {
					$fields[ $group ][ $key ]['required'] = true;
				}
			}
			foreach ( $optional as $key ) {
				if ( isset( $fields[ $group ][ $key ] ) ) {
					$fields[ $group ][ $key ]['required'] = false;
				}
			}
		}

		foreach ( $hidden as $key ) {
			unset( $fields['billing'][ $key ], $fields['order'][ $key ] );
		}

		$this->apply_rules( $fields, $rules );

		// Reorder through WooCommerce's own `priority`.
		foreach ( $order as $position => $key ) {
			foreach ( array( 'billing', 'order' ) as $group ) {
				if ( isset( $fields[ $group ][ $key ] ) ) {
					$fields[ $group ][ $key ]['priority'] = ( $position + 1 ) * 10;
				}
			}
		}

		// One name box is normal in Bangladesh: when the last name is hidden, call the first name "Full name".
		if ( ! isset( $fields['billing']['billing_last_name'] ) && isset( $fields['billing']['billing_first_name'] ) ) {
			$fields['billing']['billing_first_name']['label'] = __( 'Full name', 'storecockpit' );

			// It was half of a pair; alone it takes the whole row.
			$fields['billing']['billing_first_name']['class'] = array_values( array_unique( array_merge( array_diff( (array) ( $fields['billing']['billing_first_name']['class'] ?? array() ), array( 'form-row-first', 'form-row-last' ) ), array( 'form-row-wide' ) ) ) );
		}

		if ( 'BD' === WC()->countries->get_base_country() && isset( $fields['billing']['billing_city'] ) ) {
			$fields['billing']['billing_city']['label'] = __( 'Thana / Upazila', 'storecockpit' );
		}

		// The owner's own names win over everything above.
		foreach ( array( 'billing', 'order' ) as $group ) {
			foreach ( $labels as $key => $label ) {
				if ( isset( $fields[ $group ][ $key ] ) ) {
					$fields[ $group ][ $key ]['label'] = $label;
				}
			}
			foreach ( $placeholders as $key => $hint ) {
				if ( isset( $fields[ $group ][ $key ] ) ) {
					$fields[ $group ][ $key ]['placeholder'] = $hint;
				}
			}
			foreach ( $descriptions as $key => $text ) {
				if ( isset( $fields[ $group ][ $key ] ) ) {
					$fields[ $group ][ $key ]['description'] = $text;
				}
			}

			// A start value and a length limit make sense for boxes you type in, not for the country and district lists.
			foreach ( array_diff_key( $defaults, array_flip( array( 'billing_country', 'billing_state' ) ) ) as $key => $text ) {
				if ( isset( $fields[ $group ][ $key ] ) ) {
					$fields[ $group ][ $key ]['default'] = $text;
				}
			}
			foreach ( array_diff_key( $minlengths, array_flip( array( 'billing_country', 'billing_state' ) ) ) as $key => $limit ) {
				if ( isset( $fields[ $group ][ $key ] ) ) {
					$fields[ $group ][ $key ]['custom_attributes']['minlength'] = min( 500, $limit );
				}
			}
			foreach ( $masks as $key => $mask ) {
				if ( isset( $fields[ $group ][ $key ] ) ) {
					$fields[ $group ][ $key ]['custom_attributes']['data-stcp-mask'] = $mask;
				}
			}
			foreach ( $checks as $key => $check ) {
				if ( isset( $fields[ $group ][ $key ] ) ) {
					$fields[ $group ][ $key ]['validate'] = array_values( array_unique( array_merge( (array) ( $fields[ $group ][ $key ]['validate'] ?? array() ), array( $check ) ) ) );
				}
			}
			foreach ( array_diff_key( $maxlengths, array_flip( array( 'billing_country', 'billing_state' ) ) ) as $key => $limit ) {
				if ( isset( $fields[ $group ][ $key ] ) ) {
					$fields[ $group ][ $key ]['custom_attributes']['maxlength'] = min( 500, $limit );
				}
			}
		}

		return $fields;
	}

	/**
	 * The small script that shows or hides boxes while the customer types. Only on the checkout, and only when a rule
	 * looks at another box.
	 */
	public function enqueue_rules_script(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}

		$blocks = array();

		foreach ( Rules::parse( (string) Settings::get( 'field_rules_json', '', 'checkout' ) ) as $key => $rule ) {
			if ( isset( $rule['fields'] ) ) {
				$blocks[ $key ] = $rule['fields'];
			}
		}

		if ( ! $blocks ) {
			return;
		}

		$path = STCP_PATH . 'assets/js/checkout-rules.js';

		wp_register_script( 'stcp-checkout-rules', STCP_URL . 'assets/js/checkout-rules.js', array(), \StoreCockpit\Admin\Assets::version( $path ), true );
		wp_add_inline_script( 'stcp-checkout-rules', 'window.stcpCheckoutRules = ' . wp_json_encode( $blocks ) . ';', 'before' );
		wp_enqueue_script( 'stcp-checkout-rules' );
	}

	/**
	 * Display rules: a box the rules hide is taken out. Cart rules are decided here every time; rules about other boxes
	 * only when the order is placed (before that the box stays on the page and the script shows or hides it).
	 *
	 * @param array<string, array<string, array<string, mixed>>> $fields Checkout fields by group.
	 * @param array<string, array<string, mixed>>                $rules  From Rules::parse().
	 */
	private function apply_rules( array &$fields, array $rules ): void {
		if ( ! $rules ) {
			return;
		}

		$env    = null;
		$posted = Rules::posted_values();

		foreach ( $rules as $key => $blocks ) {
			$show = true;

			if ( isset( $blocks['cart'] ) ) {
				$env  = $env ?? Rules::env();
				$show = Rules::shows( $blocks['cart'], static fn( array $rule ): bool => Rules::cart_rule_met( $rule, $env ) );
			}

			if ( $show && isset( $blocks['fields'] ) && null !== $posted ) {
				$show = Rules::shows( $blocks['fields'], static fn( array $rule ): bool => Rules::field_rule_met( $rule, $posted ) );
			}

			if ( ! $show ) {
				unset( $fields['billing'][ $key ], $fields['order'][ $key ] );
			}
		}
	}

	/**
	 * The patterns the owner set, [ field => pattern ]: only for boxes you type in, and only a pattern that has at
	 * least one place for a character.
	 *
	 * @return array<string, string>
	 */
	public static function masks( ?string $text = null ): array {
		$text = $text ?? (string) Settings::get( 'field_masks_multiline', '', 'checkout' );
		$out  = array();

		foreach ( self::parse_labels( $text ) as $key => $mask ) {
			if ( in_array( $key, array( 'billing_country', 'billing_state' ), true ) || strlen( $mask ) > 60 || ! preg_match( '/[9A*]/', $mask ) ) {
				continue;
			}

			$out[ $key ] = $mask;
		}

		return $out;
	}

	/**
	 * Does a text fit a pattern completely? 9 = digit, A = letter, * = letter or digit, the rest is written as it is.
	 */
	public static function mask_matches( string $value, string $mask ): bool {
		$regex = '';

		$chars = preg_split( '//u', $mask, -1, PREG_SPLIT_NO_EMPTY );

		foreach ( false === $chars ? array() : $chars as $char ) {
			if ( '9' === $char ) {
				$regex .= '[0-9]';
			} elseif ( 'A' === $char ) {
				$regex .= '\p{L}';
			} elseif ( '*' === $char ) {
				$regex .= '[\p{L}0-9]';
			} else {
				$regex .= preg_quote( $char, '/' );
			}
		}

		return 1 === preg_match( '/^' . $regex . '$/u', $value );
	}

	/**
	 * Boxes the owner does not want written to the customer's profile: before WooCommerce saves the customer, the
	 * value goes back to what the profile already had. The order itself keeps what was typed.
	 *
	 * @param mixed $customer The customer WooCommerce is about to save.
	 */
	public function keep_profile_values( $customer ): void {
		$off = array_intersect( array_map( 'strval', (array) Settings::get( 'field_profile_off', array(), 'checkout' ) ), Module::FIELDS );

		if ( ! $off || ! $customer instanceof \WC_Customer || $customer->get_id() < 1 ) {
			return;
		}

		foreach ( $off as $key ) {
			$setter = 'set_' . $key;

			if ( 0 !== strpos( $key, 'billing_' ) || ! is_callable( array( $customer, $setter ) ) ) {
				continue;
			}

			$customer->$setter( (string) get_user_meta( $customer->get_id(), $key, true ) );
		}
	}

	/**
	 * The script that shapes a box while the customer types. Only loaded when a pattern is set.
	 */
	public function enqueue_mask_script(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || ! self::masks() ) {
			return;
		}

		$path = STCP_PATH . 'assets/js/checkout-mask.js';

		wp_enqueue_script( 'stcp-checkout-mask', STCP_URL . 'assets/js/checkout-mask.js', array(), \StoreCockpit\Admin\Assets::version( $path ), true );
	}

	/**
	 * A box with a pattern: the script shapes it, and this checks it again on the server, because a browser can be
	 * bypassed. An empty box is not refused here (that is what "required" is for).
	 *
	 * @param array<string, mixed> $data   Posted checkout data.
	 * @param \WP_Error            $errors Where the problems go.
	 */
	public function validate_masks( $data, $errors ): void {
		$masks = self::masks();

		if ( ! $masks || ! is_array( $data ) || ! $errors instanceof \WP_Error ) {
			return;
		}

		foreach ( $masks as $key => $mask ) {
			$value = isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? trim( (string) $data[ $key ] ) : '';

			if ( '' !== $value && ! self::mask_matches( $value, $mask ) ) {
				$errors->add(
					'stcp_mask_' . $key,
					sprintf(
						/* translators: 1: field name, 2: the pattern, for example 01999-999999 */
						__( '%1$s must look like %2$s.', 'storecockpit' ),
						'<strong>' . esc_html( $this->label_of( $key ) ) . '</strong>',
						esc_html( $mask )
					)
				);
			}
		}
	}

	/**
	 * A box that needs a number of characters: the browser holds the customer to it, and this checks it again on the
	 * server, because a browser can be bypassed.
	 *
	 * @param array<string, mixed> $data   Posted checkout data.
	 * @param \WP_Error            $errors Where the problems go.
	 */
	public function validate_min_length( $data, $errors ): void {
		$minimums = array_filter( array_map( 'absint', self::parse_labels( (string) Settings::get( 'field_minlengths_multiline', '', 'checkout' ) ) ) );

		if ( ! $minimums || ! is_array( $data ) || ! $errors instanceof \WP_Error ) {
			return;
		}

		foreach ( $minimums as $key => $minimum ) {
			$value = isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? trim( (string) $data[ $key ] ) : '';

			if ( '' !== $value && mb_strlen( $value ) < $minimum ) {
				$errors->add(
					'stcp_min_' . $key,
					sprintf(
						/* translators: 1: field name, 2: number of characters */
						__( '%1$s needs at least %2$d characters.', 'storecockpit' ),
						'<strong>' . esc_html( $this->label_of( $key ) ) . '</strong>',
						$minimum
					)
				);
			}
		}
	}

	private function label_of( string $key ): string {
		$fields = function_exists( 'WC' ) && WC()->checkout() ? WC()->checkout()->get_checkout_fields() : array();

		foreach ( (array) $fields as $group ) {
			if ( isset( $group[ $key ]['label'] ) && '' !== (string) $group[ $key ]['label'] ) {
				return (string) $group[ $key ]['label'];
			}
		}

		return $key;
	}

	/**
	 * "field=Text" lines (labels, or placeholders) to [ field => Text ]. Lines without a known field or without a text
	 * are skipped.
	 *
	 * @return array<string, string>
	 */
	public static function parse_labels( string $text ): array {
		$labels = array();

		$lines = preg_split( '/\R/', $text );

		foreach ( false === $lines ? array() : $lines as $line ) {
			$parts = explode( '=', $line, 2 );
			$key   = trim( $parts[0] );
			$label = isset( $parts[1] ) ? trim( sanitize_text_field( $parts[1] ) ) : '';

			if ( '' !== $label && in_array( $key, Module::FIELDS, true ) ) {
				$labels[ $key ] = $label;
			}
		}

		return $labels;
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
		$fields['billing']['billing_phone']['autocomplete'] = 'tel';

		// The example only fits a Bangladeshi store; elsewhere the field keeps WooCommerce's own look.
		if ( 'BD' === WC()->countries->get_base_country() ) {
			$fields['billing']['billing_phone']['placeholder'] = '01XXXXXXXXX';
		}
	}
}
