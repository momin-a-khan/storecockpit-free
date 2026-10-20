<?php
/**
 * Stock: low and out-of-stock lists with quick +/- changes, and the low-stock threshold.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Stock;

use StoreCockpit\Module as BaseModule;
use StoreCockpit\Support\Stock as StockRules;

defined( 'ABSPATH' ) || exit;

final class Module extends BaseModule {

	public function id(): string {
		return 'stock';
	}

	public function title(): string {
		return __( 'Stock', 'storecockpit' );
	}

	public function description(): string {
		return __( 'See what is running low and change quantities with one tap.', 'storecockpit' );
	}

	public function icon(): string {
		return 'layers';
	}

	public function nav(): array {
		return array(
			array(
				'label'     => __( 'Stock', 'storecockpit' ),
				'route'     => '/stock',
				'icon'      => 'layers',
				'component' => 'stock/list',
			),
		);
	}

	public function settings_defaults(): array {
		return array(
			'low_stock_threshold' => StockRules::default_threshold(),
		);
	}

	public function strings(): array {
		return array(
			'stockTabLow'     => __( 'Low stock', 'storecockpit' ),
			'stockTabOut'     => __( 'Out of stock', 'storecockpit' ),
			'stockEmptyLow'   => __( 'Nothing is running low. Nice.', 'storecockpit' ),
			'stockEmptyOut'   => __( 'Nothing is out of stock.', 'storecockpit' ),
			'stockThreshold'  => __( 'Warn me when stock is at or below', 'storecockpit' ),
			'stockUnits'      => __( 'units', 'storecockpit' ),
			'stockSave'       => __( 'Save', 'storecockpit' ),
			'stockNotTracked' => __( 'Quantity is not tracked for this product. Turn on stock management in WooCommerce to use + and −.', 'storecockpit' ),
			'stockMinus'      => __( 'Decrease stock', 'storecockpit' ),
			'stockPlus'       => __( 'Increase stock', 'storecockpit' ),
			'loadMore'        => __( 'Load more', 'storecockpit' ),
			'saved'           => __( 'Saved', 'storecockpit' ),
		);
	}

	public function boot(): void {
		// The dashboard's cached low-stock count depends on the threshold.
		foreach ( array( 'add_option_stcp_settings_stock', 'update_option_stcp_settings_stock' ) as $hook ) {
			add_action(
				$hook,
				static function () {
					delete_transient( 'stcp_dashboard_summary' );
				}
			);
		}

		add_action(
			'rest_api_init',
			static function () {
				( new Rest() )->register_routes();
			}
		);
	}
}
