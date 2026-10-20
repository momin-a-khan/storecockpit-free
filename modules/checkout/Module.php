<?php
/**
 * Checkout: a shorter form (choose, hide and reorder fields), and Bangladeshi phone validation.
 * Fields are customised on the classic checkout first; phone validation also runs on the Checkout block.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Checkout;

use StoreCockpit\Module as BaseModule;

defined( 'ABSPATH' ) || exit;

final class Module extends BaseModule {

	/**
	 * Billing fields in WooCommerce's default order, plus the order note.
	 */
	const FIELDS = array(
		'billing_first_name',
		'billing_last_name',
		'billing_company',
		'billing_country',
		'billing_address_1',
		'billing_address_2',
		'billing_city',
		'billing_state',
		'billing_postcode',
		'billing_phone',
		'billing_email',
		'order_comments',
	);

	/**
	 * Fields an order cannot do without; they cannot be hidden.
	 */
	const LOCKED = array( 'billing_first_name', 'billing_phone', 'billing_country' );

	/**
	 * Fields the "short form" preset hides.
	 */
	const SHORT_FORM_HIDDEN = array( 'billing_last_name', 'billing_company', 'billing_address_2', 'billing_postcode' );

	public function id(): string {
		return 'checkout';
	}

	public function title(): string {
		return __( 'Checkout', 'storecockpit' );
	}

	public function description(): string {
		return __( 'A shorter checkout form and Bangladeshi phone number checks.', 'storecockpit' );
	}

	public function icon(): string {
		return 'cart';
	}

	/**
	 * Off until the owner switches it on: it changes what customers see on the storefront.
	 */
	public function default_enabled(): bool {
		return false;
	}

	public function nav(): array {
		return array(
			array(
				'label'     => __( 'Checkout', 'storecockpit' ),
				'route'     => '/checkout',
				'icon'      => 'cart',
				'component' => 'checkout/fields',
			),
		);
	}

	public function settings_defaults(): array {
		return array(
			'bd_phone_validation' => true,
			'customize_fields'    => false,
			'field_order'         => self::FIELDS,
			'field_hidden'        => array(),
		);
	}

	public function client_data(): array {
		return array(
			'locked'        => self::LOCKED,
			'short'         => self::SHORT_FORM_HIDDEN,
			'default_order' => self::FIELDS, // Used by the Reset to default button.
		);
	}

	public function strings(): array {
		$strings = array(
			'coPhoneTitle'  => __( 'Phone number', 'storecockpit' ),
			'coPhoneOn'     => __( 'Check Bangladeshi mobile numbers', 'storecockpit' ),
			'coPhoneHelp'   => __( 'Only for customers whose country is Bangladesh. Numbers like +8801712345678 are saved as 01712345678.', 'storecockpit' ),
			'coFieldsTitle' => __( 'Form fields', 'storecockpit' ),
			'coFieldsOn'    => __( 'Use my own field list', 'storecockpit' ),
			'coFieldsHelp'  => __( 'Hide fields you do not need and move the rest up or down. Name, phone and country always stay.', 'storecockpit' ),
			'coShort'       => __( 'Use the short form', 'storecockpit' ),
			'coShortHelp'   => __( 'Hides last name, company, address line 2 and postcode.', 'storecockpit' ),
			'coReset'       => __( 'Reset to default', 'storecockpit' ),
			'coShown'       => __( 'Shown', 'storecockpit' ),
			'coHidden'      => __( 'Hidden', 'storecockpit' ),
			'coLocked'      => __( 'Always shown', 'storecockpit' ),
			'coUp'          => __( 'Move up', 'storecockpit' ),
			'coDown'        => __( 'Move down', 'storecockpit' ),
			'coSave'        => __( 'Save', 'storecockpit' ),
			'coClassicNote' => __( 'Field changes apply to the classic checkout. The Checkout block keeps its own fields.', 'storecockpit' ),
		);

		$labels = array(
			'billing_first_name' => __( 'First name', 'storecockpit' ),
			'billing_last_name'  => __( 'Last name', 'storecockpit' ),
			'billing_company'    => __( 'Company', 'storecockpit' ),
			'billing_country'    => __( 'Country', 'storecockpit' ),
			'billing_address_1'  => __( 'Address', 'storecockpit' ),
			'billing_address_2'  => __( 'Address line 2', 'storecockpit' ),
			'billing_city'       => __( 'Town / city (thana or upazila)', 'storecockpit' ),
			'billing_state'      => __( 'District', 'storecockpit' ),
			'billing_postcode'   => __( 'Postcode', 'storecockpit' ),
			'billing_phone'      => __( 'Phone', 'storecockpit' ),
			'billing_email'      => __( 'Email', 'storecockpit' ),
			'order_comments'     => __( 'Order notes', 'storecockpit' ),
		);

		foreach ( $labels as $key => $label ) {
			$strings[ 'fld_' . $key ] = $label;
		}

		return $strings;
	}

	public function boot(): void {
		( new Fields() )->hooks();
		( new PhoneRules() )->hooks();
	}
}
