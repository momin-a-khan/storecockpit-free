<?php
/**
 * Which edition is running: Lite (the free build) or Pro. The Pro build contains the folders of the paid modules, the
 * Lite build does not, so the answer is simply "is the Pro products module there". Nothing is unlocked by a switch;
 * a Lite site has no Pro code on it at all.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit;

defined( 'ABSPATH' ) || exit;

final class Edition {

	public static function is_pro(): bool {
		return is_dir( STCP_PATH . 'modules/products-pro' );
	}

	/**
	 * Where "Upgrade to Pro" leads. Empty until the sales page exists; then no link is shown.
	 */
	public static function upgrade_url(): string {
		return esc_url_raw( (string) apply_filters( 'stcp_upgrade_url', '' ) );
	}

	/**
	 * The paid modules, for the Modules screen of the Lite build: only a name, a line and an icon, shown locked.
	 * (The words are the same as in the Pro modules, so they are translated once.)
	 *
	 * Hidden in the first release (WordPress.org review does not like paid features advertised inside a free plugin).
	 * To show them again, return true from the `stcp_show_locked_modules` filter, or change the default below.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function locked(): array {
		if ( self::is_pro() || ! apply_filters( 'stcp_show_locked_modules', false ) ) {
			return array();
		}

		return array(
			array(
				'id'          => 'products-pro',
				'title'       => __( 'Product import, export and variations', 'storecockpit' ),
				'description' => __( 'Import products from a file, export them, and make products with variations such as size and colour.', 'storecockpit' ),
				'icon'        => 'upload',
			),
			array(
				'id'          => 'courier-score',
				'title'       => __( 'Customer delivery history', 'storecockpit' ),
				'description' => __( 'See how many of a customer\'s earlier parcels Steadfast delivered, on every order, and put risky orders on hold.', 'storecockpit' ),
				'icon'        => 'gauge',
			),
			array(
				'id'          => 'bulk-edit',
				'title'       => __( 'Bulk edit', 'storecockpit' ),
				'description' => __( 'Change the status of many orders, or the price, stock and visibility of many products, in one go.', 'storecockpit' ),
				'icon'        => 'check',
			),
			array(
				'id'          => 'stock-history',
				'title'       => __( 'Stock history', 'storecockpit' ),
				'description' => __( 'See every stock change: the old and new quantity, when, and who or what changed it.', 'storecockpit' ),
				'icon'        => 'layers',
			),
			array(
				'id'          => 'receipts-pro',
				'title'       => __( 'Thermal receipts and bulk print', 'storecockpit' ),
				'description' => __( 'Print an 80 mm thermal receipt, and print invoices or packing slips for many orders at once.', 'storecockpit' ),
				'icon'        => 'printer',
			),
		);
	}
}
