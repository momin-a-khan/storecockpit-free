<?php
/**
 * Plugin Name:       StoreCockpit – Store Manager for WooCommerce
 * Description:       Run your WooCommerce store from one mobile-friendly panel: orders, products, stock, receipts, fake-order protection, delivery charges and analytics.
 * Version:           0.4.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.2
 * Author:            StoreCockpit
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       storecockpit
 * Domain Path:       /languages
 *
 * @package StoreCockpit
 */

defined( 'ABSPATH' ) || exit;

// Lite and Pro are the same plugin in two builds. Both can be installed side by side; only one can be active.
// Activating one switches the other off (this runs even when the other one is already loaded, which is why it is
// registered before the check below).
register_activation_hook(
	__FILE__,
	static function () {
		$self   = plugin_basename( __FILE__ );
		$others = array();

		foreach ( (array) get_option( 'active_plugins', array() ) as $active ) {
			if ( $active !== $self && 'storecockpit.php' === basename( $active ) ) {
				$others[] = $active;
			}
		}

		if ( $others ) {
			deactivate_plugins( $others );
		}
	}
);

// If the other edition is somehow active and loaded first (for example both were switched on from the command
// line), it wins, and this one says so instead of loading a second copy of the same code.
if ( defined( 'STCP_VERSION' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'StoreCockpit Lite and StoreCockpit Pro cannot be active together. Please deactivate one of them.', 'storecockpit' ) . '</p></div>';
		}
	);
	return;
}

define( 'STCP_VERSION', '0.4.0' );
define( 'STCP_MIN_WC', '8.2' );
define( 'STCP_FILE', __FILE__ );
define( 'STCP_PATH', plugin_dir_path( __FILE__ ) );
define( 'STCP_URL', plugin_dir_url( __FILE__ ) );

require_once STCP_PATH . 'includes/Autoloader.php';
\StoreCockpit\Autoloader::register();

register_activation_hook( __FILE__, array( \StoreCockpit\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \StoreCockpit\Installer::class, 'deactivate' ) );

// Must be hooked at load time: WooCommerce reads compatibility declarations during its own init.
add_action( 'before_woocommerce_init', array( \StoreCockpit\Support\Compat::class, 'declare_hpos' ) );

add_action( 'plugins_loaded', array( \StoreCockpit\Plugin::class, 'bootstrap' ) );
