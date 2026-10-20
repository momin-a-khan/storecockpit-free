<?php
/**
 * Compatibility declarations.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Support;

defined( 'ABSPATH' ) || exit;

final class Compat {

	/**
	 * Declare High-Performance Order Storage support.
	 */
	public static function declare_hpos(): void {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', STCP_FILE, true );
		}
	}
}
