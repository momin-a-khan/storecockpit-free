<?php
/**
 * Plugin Name:       StoreCockpit – All-in-One Store Manager for WooCommerce
 * Description:       Run your WooCommerce store from one mobile-friendly panel: orders, products, stock, receipts, fake-order protection, delivery charges and analytics.
 * Version:           1.0.0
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

// Lite and Pro are the same plugin in two builds. Both can be installed and both can be switched on: when Pro is on,
// Lite steps aside (it loads nothing and its row on the Plugins screen says so), so there is never a second copy of the
// code. The Pro build is the one that has the folder modules/products-pro.
$stcp_is_pro = is_dir( plugin_dir_path( __FILE__ ) . 'modules/products-pro' );

// "Settings" on the plugin's row of the Plugins screen: opens the panel on its Modules screen.
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		if ( current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own capability.
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=storecockpit#/modules' ) ) . '">' . esc_html__( 'Settings', 'storecockpit' ) . '</a>' );
		}

		return $links;
	}
);

if ( ! $stcp_is_pro ) {
	foreach ( (array) get_option( 'active_plugins', array() ) as $stcp_active ) {
		if ( plugin_basename( __FILE__ ) !== $stcp_active && 'storecockpit.php' === basename( $stcp_active ) && is_dir( WP_PLUGIN_DIR . '/' . dirname( $stcp_active ) . '/modules/products-pro' ) ) {
			add_filter(
				'plugin_row_meta',
				static function ( $meta, $file ) {
					if ( plugin_basename( __FILE__ ) === $file ) {
						$meta[] = esc_html__( 'Paused: StoreCockpit Pro is active and does the work.', 'storecockpit' );
					}

					return $meta;
				},
				10,
				2
			);

			return;
		}
	}
}

// Two copies of the same edition (for example the same plugin in two folders): the first one wins, the second says so.
if ( defined( 'STCP_VERSION' ) ) {
	if ( is_dir( STCP_PATH . 'modules/products-pro' ) === $stcp_is_pro ) {
		add_action(
			'admin_notices',
			static function () {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'StoreCockpit is installed twice and both copies are switched on. Please deactivate one of them.', 'storecockpit' ) . '</p></div>';
			}
		);
	}
	return;
}

define( 'STCP_VERSION', '1.0.0' );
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
