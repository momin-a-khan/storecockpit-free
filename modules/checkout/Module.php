<?php
/**
 * Checkout: a shorter form (choose, hide and reorder fields), and phone number validation.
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
	 * What kind of box each field is, for the Type column. Not listed means text.
	 */
	const TYPES = array(
		'billing_country' => 'country',
		'billing_state'   => 'state',
		'billing_phone'   => 'tel',
		'billing_email'   => 'email',
		'order_comments'  => 'textarea',
	);

	/**
	 * Checks the owner can ask of a field; they are WooCommerce's own.
	 */
	const VALIDATIONS = array( 'email', 'phone', 'postcode' );

	/**
	 * Fields WooCommerce requires by default. The owner can turn the rest on, and these off (except the locked ones).
	 */
	const REQUIRED = array(
		'billing_first_name',
		'billing_last_name',
		'billing_country',
		'billing_address_1',
		'billing_city',
		'billing_state',
		'billing_postcode',
		'billing_phone',
		'billing_email',
	);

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
		return __( 'A shorter checkout form and phone number checks.', 'storecockpit' );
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
			'bd_phone_validation'          => true,
			'customize_fields'             => false,
			'field_order'                  => self::FIELDS,
			'field_hidden'                 => array(),
			'field_required'               => array(), // Fields the owner made required.
			'field_profile_off'            => array(), // Fields whose value an order does not write to the customer's profile.
			'field_optional'               => array(), // Fields the owner made optional.
			'field_labels_multiline'       => '', // One "field=Label" per line: the owner's own names for fields.
			'field_placeholders_multiline' => '', // The same, for the grey hint inside a box.
			'field_descriptions_multiline' => '', // The same, for a line of help under a box.
			'field_defaults_multiline'     => '', // The same, for what a box starts with.
			'field_maxlengths_multiline'   => '', // The same, for the most characters a box takes.
			'field_minlengths_multiline'   => '', // The same, for the fewest characters a box needs.
			'field_masks_multiline'        => '', // The same, for the pattern a box is shaped by while typing (9 digit, A letter, * either).
			'field_validations_multiline'  => '', // The same, for a check: email, phone or postcode.
			'field_rules_json'             => '', // Display rules per field, as JSON (see Rules).
			'checkout_design'              => 'side',
		);
	}

	public function client_data(): array {
		return array(
			'locked'        => self::LOCKED,
			'short'         => self::SHORT_FORM_HIDDEN,
			'default_order' => self::FIELDS, // Used by the Reset to default button.
			'types'         => self::TYPES,
			'validations'   => self::VALIDATIONS,
			'roles'         => self::roles(),
			'required'      => self::REQUIRED, // Required in WooCommerce's own form, so the switch starts right.
		);
	}

	/**
	 * Roles for the rules: slug => name, with guests first.
	 *
	 * @return array<string, string>
	 */
	private static function roles(): array {
		$roles = array( 'guest' => __( 'Guest (not logged in)', 'storecockpit' ) );

		foreach ( wp_roles()->get_names() as $slug => $name ) {
			$roles[ (string) $slug ] = translate_user_role( $name );
		}

		return $roles;
	}

	public function strings(): array {
		$strings = array(
			'coPhoneTitle'              => __( 'Phone number', 'storecockpit' ),
			'coPhoneOn'                 => __( 'Check phone numbers', 'storecockpit' ),
			'coPhoneHelp'               => __( 'A Bangladeshi number must be a real mobile number, like 01712345678 (+8801712345678 is saved that way). For other countries the number needs 6 to 15 digits.', 'storecockpit' ),
			'coFieldsTitle'             => __( 'Form fields', 'storecockpit' ),
			'coFieldsHelp'              => __( 'Hide fields you do not need, make fields required or optional, rename them, give them a hint, and move the rest up or down. Name, phone and country always stay, and stay required.', 'storecockpit' ),
			'coShort'                   => __( 'Use the short form', 'storecockpit' ),
			'coShortHelp'               => __( 'Hides last name, company, address line 2 and postcode.', 'storecockpit' ),
			'coReset'                   => __( 'Reset to default', 'storecockpit' ),
			'coLabel'                   => __( 'Label', 'storecockpit' ),
			'coTabBasic'                => __( 'Basic info', 'storecockpit' ),
			'coTabRules'                => __( 'Display rules', 'storecockpit' ),
			'coRulesCart'               => __( 'Based on cart, user roles and product', 'storecockpit' ),
			'coRulesFields'             => __( 'Based on checkout fields', 'storecockpit' ),
			'coShowOpt'                 => __( 'Show', 'storecockpit' ),
			'coHideOpt'                 => __( 'Hide', 'storecockpit' ),
			'coRuleLead'                => __( 'field if the conditions below are met.', 'storecockpit' ),
			'coAnd'                     => __( 'AND', 'storecockpit' ),
			'coOr'                      => __( 'OR', 'storecockpit' ),
			'coSelectOption'            => __( 'Select an option…', 'storecockpit' ),
			'coSelectOperator'          => __( 'Select an operator…', 'storecockpit' ),
			'coRemove'                  => __( 'Remove', 'storecockpit' ),
			'coCond_cart_contains'      => __( 'Cart contains', 'storecockpit' ),
			'coCond_cart_not_contains'  => __( 'Cart not contains', 'storecockpit' ),
			'coCond_cart_only_contains' => __( 'Cart only contains', 'storecockpit' ),
			'coCond_cart_subtotal_eq'   => __( 'Cart subtotal equals to', 'storecockpit' ),
			'coCond_cart_subtotal_gt'   => __( 'Cart subtotal greater than', 'storecockpit' ),
			'coCond_cart_subtotal_lt'   => __( 'Cart subtotal less than', 'storecockpit' ),
			'coCond_cart_total_eq'      => __( 'Cart total equals to', 'storecockpit' ),
			'coCond_cart_total_gt'      => __( 'Cart total greater than', 'storecockpit' ),
			'coCond_cart_total_lt'      => __( 'Cart total less than', 'storecockpit' ),
			'coCond_shipping_weight_eq' => __( 'Shipping weight equals to', 'storecockpit' ),
			'coCond_shipping_weight_gt' => __( 'Shipping weight greater than', 'storecockpit' ),
			'coCond_shipping_weight_lt' => __( 'Shipping weight less than', 'storecockpit' ),
			'coCond_user_role_eq'       => __( 'User role equals to', 'storecockpit' ),
			'coCond_user_role_ne'       => __( 'User role not equals to', 'storecockpit' ),
			'coProductIds'              => __( 'Product IDs, separated by commas', 'storecockpit' ),
			'coOpIs'                    => __( 'is', 'storecockpit' ),
			'coOpNot'                   => __( 'is not', 'storecockpit' ),
			'coOpEmpty'                 => __( 'is empty', 'storecockpit' ),
			'coOpFilled'                => __( 'is not empty', 'storecockpit' ),
			'coOpContains'              => __( 'contains', 'storecockpit' ),
			'coRulesHelp'               => __( 'Rules about other fields work as the customer types.', 'storecockpit' ),
			'coValue'                   => __( 'Value', 'storecockpit' ),
			'coBasic'                   => __( 'Basic details', 'storecockpit' ),
			'coEdit'                    => __( 'Edit', 'storecockpit' ),
			'coEditTitle'               => __( 'Edit field', 'storecockpit' ),
			'coDescription'             => __( 'Description', 'storecockpit' ),
			'coDefault'                 => __( 'Default value', 'storecockpit' ),
			'coMaxLength'               => __( 'Max. length', 'storecockpit' ),
			'coMinLength'               => __( 'Min. length', 'storecockpit' ),
			'coProfile'                 => __( 'Save to the customer\'s profile', 'storecockpit' ),
			'coProfileHelp'             => __( 'The order always keeps what was typed. When this is off, an order does not change the address or phone saved on a logged-in customer\'s profile (and a new account does not get it).', 'storecockpit' ),
			'coMask'                    => __( 'Input mask', 'storecockpit' ),
			'coMaskHelp'                => __( '9 = a digit, A = a letter, * = a letter or a digit. Anything else is written as it is, for example 01999-999999. Leave empty for no pattern.', 'storecockpit' ),
			'coValidations'             => __( 'Check', 'storecockpit' ),
			'coValNone'                 => __( 'None', 'storecockpit' ),
			'coValEmail'                => __( 'Email address', 'storecockpit' ),
			'coValPhone'                => __( 'Phone number', 'storecockpit' ),
			'coValPostcode'             => __( 'Postcode', 'storecockpit' ),
			'coEnabled'                 => __( 'Enabled', 'storecockpit' ),
			'coYes'                     => __( 'Yes', 'storecockpit' ),
			'coNo'                      => __( 'No', 'storecockpit' ),
			'coDone'                    => __( 'Done', 'storecockpit' ),
			'coEditHelp'                => __( 'Changes apply when you press Save on the Checkout screen.', 'storecockpit' ),
			'coName'                    => __( 'Name', 'storecockpit' ),
			'coType'                    => __( 'Type', 'storecockpit' ),
			'coPlaceholder'             => __( 'Placeholder', 'storecockpit' ),
			'coMove'                    => __( 'Move', 'storecockpit' ),
			'coAlways'                  => __( 'Always', 'storecockpit' ),
			'coRequired'                => __( 'Required', 'storecockpit' ),
			'coShow'                    => __( 'Show', 'storecockpit' ),
			'coShown'                   => __( 'Shown', 'storecockpit' ),
			'coHidden'                  => __( 'Hidden', 'storecockpit' ),
			'coLocked'                  => __( 'Always shown', 'storecockpit' ),
			'coUp'                      => __( 'Move up', 'storecockpit' ),
			'coDown'                    => __( 'Move down', 'storecockpit' ),
			'coSave'                    => __( 'Save', 'storecockpit' ),
			'coScTitle'                 => __( 'Use our checkout', 'storecockpit' ),
			'coScHelp'                  => __( 'Put this shortcode on your checkout page (instead of the Checkout block). The page then shows WooCommerce\'s classic checkout with the field list and phone check from this screen.', 'storecockpit' ),
			'coScCopy'                  => __( 'Copy', 'storecockpit' ),
			'coScCopied'                => __( 'Shortcode copied', 'storecockpit' ),
			'coScFail'                  => __( 'Could not copy. Select the text and copy it yourself.', 'storecockpit' ),
			'coDesignTitle'             => __( 'Checkout design', 'storecockpit' ),
			'coDesignHelp'              => __( 'The look of the page that has the shortcode. Pick one and press Save.', 'storecockpit' ),
			'coDesignSide'              => __( 'Side By Side', 'storecockpit' ),
			'coDesignSingle'            => __( 'One Column', 'storecockpit' ),
			'coDesignSummary'           => __( 'Summary First', 'storecockpit' ),
			'coClassicNote'             => __( 'Field changes apply to the classic checkout. The Checkout block keeps its own fields.', 'storecockpit' ),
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
		( new Shortcode() )->hooks();
	}
}
