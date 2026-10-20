<?php
/**
 * Capability helper.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Support;

defined( 'ABSPATH' ) || exit;

final class Capabilities {

	/**
	 * The capability needed to use the panel.
	 */
	public static function manage(): string {
		return (string) apply_filters( 'stcp_capability', 'manage_woocommerce' );
	}

	public static function can_manage(): bool {
		return current_user_can( self::manage() );
	}
}
