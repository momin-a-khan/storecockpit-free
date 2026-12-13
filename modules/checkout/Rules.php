<?php
/**
 * Display rules of a checkout field: show or hide it when the cart, the customer or another field says so.
 *
 * Two kinds of block per field. A "cart" block looks at the customer's role and the cart (decided on the server, on
 * every page load and again when the order is placed). A "fields" block looks at what the customer typed in other
 * fields: a small script shows or hides the box as they type, and the server decides again when the order is placed,
 * so a hidden box is never asked for.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Checkout;

defined( 'ABSPATH' ) || exit;

final class Rules {

	// cart: product IDs (contains / not / only); subtotal, total, weight: eq / gt / lt; role: is / not.
	// product and category are the older spellings and are still read.
	const CART_TYPES = array( 'role', 'cart', 'product', 'category', 'subtotal', 'total', 'weight' );
	const CART_OPS   = array( 'is', 'not', 'gt', 'lt', 'eq', 'contains', 'only' );
	const FIELD_OPS  = array( 'is', 'not', 'empty', 'filled', 'contains' );

	/**
	 * The rules the owner saved (a JSON text), cleaned: only known fields, types and operators survive.
	 *
	 * @return array<string, array<string, array<string, mixed>>> field key => [ 'cart' => block, 'fields' => block ].
	 */
	public static function parse( string $json ): array {
		$data = '' === $json ? null : json_decode( $json, true );

		if ( ! is_array( $data ) ) {
			return array();
		}

		$out = array();

		foreach ( $data as $key => $rule ) {
			if ( ! is_string( $key ) || ! in_array( $key, Module::FIELDS, true ) || ! is_array( $rule ) ) {
				continue;
			}

			foreach ( array( 'cart', 'fields' ) as $kind ) {
				$block = self::clean_block( $rule[ $kind ] ?? null, $kind );

				if ( $block ) {
					$out[ $key ][ $kind ] = $block;
				}
			}
		}

		return $out;
	}

	/**
	 * A block is a list of groups. A group is a list of rules that must all be met (the AND button adds a rule to a
	 * group); the block is met when any group is met (the OR button starts a new group). The older shape, a flat list
	 * of rules with "all" or "any", is still read.
	 *
	 * @param mixed $block Raw block.
	 * @return array<string, mixed>
	 */
	private static function clean_block( $block, string $kind ): array {
		if ( ! is_array( $block ) ) {
			return array();
		}

		$groups = array();

		if ( isset( $block['groups'] ) && is_array( $block['groups'] ) ) {
			foreach ( array_slice( $block['groups'], 0, 5 ) as $group ) {
				$rules = is_array( $group ) ? self::clean_rules( $group, $kind ) : array();

				if ( $rules ) {
					$groups[] = $rules;
				}
			}
		} elseif ( isset( $block['rules'] ) && is_array( $block['rules'] ) ) {
			$rules = self::clean_rules( $block['rules'], $kind );

			if ( $rules ) {
				$groups = 'any' === ( $block['match'] ?? '' ) ? array_map( static fn( $rule ) => array( $rule ), $rules ) : array( $rules );
			}
		}

		if ( ! $groups ) {
			return array();
		}

		return array(
			'action' => 'hide' === ( $block['action'] ?? '' ) ? 'hide' : 'show',
			'groups' => $groups,
		);
	}

	/**
	 * @param array<int, mixed> $raw_rules Raw rules.
	 * @return array<int, array<string, string>>
	 */
	private static function clean_rules( array $raw_rules, string $kind ): array {
		$rules = array();

		foreach ( array_slice( $raw_rules, 0, 10 ) as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}

			$op    = isset( $raw['op'] ) && is_string( $raw['op'] ) ? sanitize_key( $raw['op'] ) : '';
			$value = isset( $raw['value'] ) && is_scalar( $raw['value'] ) ? sanitize_text_field( (string) $raw['value'] ) : '';

			if ( 'cart' === $kind ) {
				$type = isset( $raw['type'] ) && is_string( $raw['type'] ) ? sanitize_key( $raw['type'] ) : '';

				if ( in_array( $type, self::CART_TYPES, true ) && in_array( $op, self::CART_OPS, true ) ) {
					$rules[] = array(
						'type'  => $type,
						'op'    => $op,
						'value' => $value,
					);
				}
			} else {
				$field = isset( $raw['field'] ) && is_string( $raw['field'] ) ? sanitize_key( $raw['field'] ) : '';

				if ( in_array( $field, Module::FIELDS, true ) && in_array( $op, self::FIELD_OPS, true ) ) {
					$rules[] = array(
						'field' => $field,
						'op'    => $op,
						'value' => $value,
					);
				}
			}
		}

		return $rules;
	}

	/**
	 * Does the box show, given the block and a test for one rule? Any group whose rules are all met makes the block met.
	 *
	 * @param array<string, mixed> $block Cleaned block.
	 * @param callable             $met   Takes one rule, returns whether it is met.
	 */
	public static function shows( array $block, callable $met ): bool {
		$ok = false;

		foreach ( (array) $block['groups'] as $group ) {
			if ( ! in_array( false, array_map( $met, (array) $group ), true ) ) {
				$ok = true;
				break;
			}
		}

		return 'hide' === $block['action'] ? ! $ok : $ok;
	}

	/**
	 * @param array<string, string> $rule A cart rule.
	 * @param array<string, mixed>  $env  See env().
	 */
	public static function cart_rule_met( array $rule, array $env ): bool {
		$value = (string) $rule['value'];
		$op    = (string) $rule['op'];

		switch ( $rule['type'] ) {
			case 'role':
				$has = 'guest' === $value ? ! $env['logged_in'] : in_array( $value, (array) $env['roles'], true );

				return 'not' === $op ? ! $has : $has;
			case 'category':
				$has = in_array( (int) $value, array_map( 'intval', (array) $env['categories'] ), true );

				return 'not' === $op ? ! $has : $has;
			case 'cart':
			case 'product':
				return self::cart_has( $op, $value, $env );
			case 'subtotal':
			case 'total':
			case 'weight':
				if ( '' === $value || ! is_numeric( $value ) ) {
					return false;
				}

				$have = (float) ( $env[ $rule['type'] ] ?? 0 );
				$want = (float) $value;

				if ( 'gt' === $op ) {
					return $have > $want;
				}

				return 'lt' === $op ? $have < $want : ( 'eq' === $op && abs( $have - $want ) < 0.005 );
		}

		return false;
	}

	/**
	 * Cart contains / not contains / only contains, for a list of product IDs (a variation's own ID counts too).
	 *
	 * @param array<string, mixed> $env See env().
	 */
	private static function cart_has( string $op, string $value, array $env ): bool {
		$parts  = preg_split( '/[\s,]+/', $value );
		$wanted = array_filter( array_map( 'absint', false === $parts ? array() : $parts ) );

		if ( ! $wanted ) {
			return false;
		}

		$lines = isset( $env['lines'] ) ? (array) $env['lines'] : array_map( static fn( $id ): array => array( (int) $id, 0 ), (array) $env['products'] );
		$any   = false;
		$only  = (bool) $lines;

		foreach ( $lines as $line ) {
			$in = in_array( (int) $line[0], $wanted, true ) || in_array( (int) ( $line[1] ?? 0 ), $wanted, true );

			$any  = $any || $in;
			$only = $only && $in;
		}

		if ( 'only' === $op ) {
			return $only;
		}

		return 'not' === $op ? ! $any : $any;
	}

	/**
	 * @param array<string, string> $rule   A field rule.
	 * @param array<string, string> $values What the customer typed, by field key.
	 */
	public static function field_rule_met( array $rule, array $values ): bool {
		$typed = trim( (string) ( $values[ $rule['field'] ] ?? '' ) );
		$value = (string) $rule['value'];

		switch ( $rule['op'] ) {
			case 'is':
				return 0 === strcasecmp( $typed, $value );
			case 'not':
				return 0 !== strcasecmp( $typed, $value );
			case 'empty':
				return '' === $typed;
			case 'filled':
				return '' !== $typed;
			case 'contains':
				return '' !== $value && false !== stripos( $typed, $value );
		}

		return false;
	}

	/**
	 * Who is shopping and what is in the cart.
	 *
	 * @return array<string, mixed> logged_in, roles, products, lines (product and variation IDs), categories, subtotal, total, weight.
	 */
	public static function env(): array {
		$user = wp_get_current_user();
		$env  = array(
			'logged_in'  => $user->exists(),
			'roles'      => $user->exists() ? array_map( 'strval', (array) $user->roles ) : array(),
			'products'   => array(),
			'categories' => array(),
			'subtotal'   => 0.0,
			'total'      => 0.0,
			'weight'     => 0.0,
			'lines'      => array(),
		);

		if ( function_exists( 'WC' ) && WC()->cart ) {
			foreach ( WC()->cart->get_cart() as $item ) {
				$id                = (int) ( $item['product_id'] ?? 0 );
				$env['products'][] = $id;
				$env['lines'][]    = array( $id, (int) ( $item['variation_id'] ?? 0 ) );

				foreach ( (array) wc_get_product_term_ids( $id, 'product_cat' ) as $term ) {
					$env['categories'][] = (int) $term;
				}
			}

			$env['subtotal'] = (float) WC()->cart->get_subtotal();
			$env['total']    = (float) WC()->cart->get_cart_contents_total();
			$env['weight']   = (float) WC()->cart->get_cart_contents_weight();
		}

		/**
		 * Lets add-ons and tests change what the cart rules look at.
		 *
		 * @param array $env The environment.
		 */
		return (array) apply_filters( 'stcp_checkout_rules_env', $env );
	}

	/**
	 * What the customer typed, while the order is being placed (null at any other time, when the boxes only have to
	 * be on the page so the script can show or hide them).
	 *
	 * @return array<string, string>|null
	 */
	public static function posted_values(): ?array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- WooCommerce checks its own nonce before it reads the fields; this only reads what it is about to validate.
		$ajax = isset( $_GET['wc-ajax'] ) ? sanitize_key( wp_unslash( $_GET['wc-ajax'] ) ) : '';

		if ( 'checkout' !== $ajax && ! isset( $_POST['woocommerce-process-checkout-nonce'] ) ) {
			return null;
		}

		$values = array();

		foreach ( Module::FIELDS as $key ) {
			$values[ $key ] = isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) : '';
		}
		// phpcs:enable

		return $values;
	}
}
