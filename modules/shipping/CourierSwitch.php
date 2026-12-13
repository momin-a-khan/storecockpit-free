<?php
/**
 * The on/off switch of each built-in courier (Steadfast, Pathao, RedX) on the Delivery screen. Off hides the courier's
 * settings and its "Send to ..." button; the saved keys stay, so switching back on needs no new login. A site that
 * connected a courier before the switch existed counts as on until the owner switches it off.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Shipping;

use StoreCockpit\Settings;

defined( 'ABSPATH' ) || exit;

final class CourierSwitch {

	/**
	 * @param string $scope    Settings scope of the courier: steadfast, pathao or redx.
	 * @param bool   $has_keys Whether the courier has saved keys (the answer while nothing was chosen yet).
	 */
	public static function enabled( string $scope, bool $has_keys ): bool {
		$saved = (string) Settings::get( 'enabled', '', $scope );

		return '' === $saved ? $has_keys : 'yes' === $saved;
	}

	public static function set( string $scope, bool $on ): void {
		Settings::update( $scope, array( 'enabled' => $on ? 'yes' : 'no' ) );
	}

	/**
	 * The saved choice, to carry over when the other settings of a courier are reset.
	 *
	 * @return array<string, string>
	 */
	public static function keep( string $scope ): array {
		return array( 'enabled' => (string) Settings::get( 'enabled', '', $scope ) );
	}
}
