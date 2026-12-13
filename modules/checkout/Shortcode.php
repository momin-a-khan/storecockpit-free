<?php
/**
 * The shortcode [storecockpit_checkout]: puts WooCommerce's classic checkout on any page, so that StoreCockpit's own
 * field list and phone check always apply (the Checkout block ignores them). Works like [woocommerce_checkout], and
 * wraps it in the design the owner picked (side, single or summary). The shortcode can also name one:
 * [storecockpit_checkout design="single"].
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Checkout;

use StoreCockpit\Settings;

defined( 'ABSPATH' ) || exit;

final class Shortcode {

	const TAG = 'storecockpit_checkout';

	/**
	 * The three looks; the first is the default.
	 */
	const DESIGNS = array( 'side', 'single', 'summary' );

	public function hooks(): void {
		add_shortcode( self::TAG, array( $this, 'render' ) );
		add_filter( 'woocommerce_is_checkout', array( $this, 'is_checkout' ) );
	}

	/**
	 * A known design name, or the default.
	 *
	 * @param mixed $design Name to check.
	 */
	public static function design( $design ): string {
		$design = is_string( $design ) ? sanitize_key( $design ) : '';

		return in_array( $design, self::DESIGNS, true ) ? $design : self::DESIGNS[0];
	}

	/**
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function render( $atts = array() ): string {
		$atts   = shortcode_atts( array( 'design' => '' ), (array) $atts, self::TAG );
		$design = self::design( '' !== $atts['design'] ? $atts['design'] : Settings::get( 'checkout_design', '', 'checkout' ) );

		wp_enqueue_style( 'stcp-checkout', STCP_URL . 'assets/css/checkout.css', array(), STCP_VERSION );

		return '<div class="stcp-co stcp-co--' . esc_attr( $design ) . '">' . do_shortcode( '[woocommerce_checkout]' ) . '</div>';
	}

	/**
	 * WooCommerce loads its checkout scripts and styles only on "the checkout", which it finds through the page set in
	 * its settings or its own shortcode. A page with ours counts too.
	 *
	 * @param bool $is_checkout Whether WooCommerce thinks this is the checkout.
	 */
	public function is_checkout( $is_checkout ): bool {
		if ( $is_checkout ) {
			return true;
		}

		$post = get_post();

		return $post instanceof \WP_Post && is_singular() && has_shortcode( $post->post_content, self::TAG );
	}
}
