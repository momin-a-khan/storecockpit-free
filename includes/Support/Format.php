<?php
/**
 * Turns WooCommerce's HTML output into plain text for the panel (which only ever uses textContent).
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Support;

defined( 'ABSPATH' ) || exit;

final class Format {

	/**
	 * Money as plain text, e.g. "৳1,200.00", through wc_price().
	 *
	 * @param float|string $amount   Amount.
	 * @param string       $currency Currency code; empty for the store currency.
	 */
	public static function money( $amount, string $currency = '' ): string {
		return self::plain( wc_price( (float) $amount, $currency ? array( 'currency' => $currency ) : array() ) );
	}

	/**
	 * HTML to plain text; <br> becomes a line break.
	 */
	public static function plain( string $html ): string {
		$text = str_ireplace( array( '<br/>', '<br />', '<br>' ), "\n", $html );

		return trim( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) );
	}

	public static function datetime( $date ): string {
		if ( ! $date instanceof \WC_DateTime ) {
			return '';
		}

		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $date->getTimestamp() );
	}
}
