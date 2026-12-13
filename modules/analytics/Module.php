<?php
/**
 * Analytics: the numbers WooCommerce's own Analytics keeps (revenue with a comparison to the period before, products,
 * categories, coupons, taxes and customers), shown in the panel.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Analytics;

use StoreCockpit\Module as BaseModule;

defined( 'ABSPATH' ) || exit;

final class Module extends BaseModule {

	public function id(): string {
		return 'analytics';
	}

	public function title(): string {
		return __( 'Analytics', 'storecockpit' );
	}

	public function description(): string {
		return __( 'Revenue compared with the last period, and sales by product, category and coupon, taxes and customers.', 'storecockpit' );
	}

	public function icon(): string {
		return 'trending';
	}

	public function nav(): array {
		return array(
			array(
				'label'     => __( 'Analytics', 'storecockpit' ),
				'route'     => '/analytics',
				'icon'      => 'trending',
				'component' => 'analytics/overview',
				'children'  => array(
					array(
						'label' => __( 'Overview', 'storecockpit' ),
						'route' => '/analytics',
						'icon'  => 'trending',
					),
					array(
						'label' => __( 'Revenue', 'storecockpit' ),
						'route' => '/analytics/revenue',
						'icon'  => 'cash',
					),
					array(
						'label' => __( 'Products', 'storecockpit' ),
						'route' => '/analytics/products',
						'icon'  => 'tag',
					),
					array(
						'label' => __( 'Categories', 'storecockpit' ),
						'route' => '/analytics/categories',
						'icon'  => 'folder',
					),
					array(
						'label' => __( 'Coupons', 'storecockpit' ),
						'route' => '/analytics/coupons',
						'icon'  => 'award',
					),
					array(
						'label' => __( 'Taxes', 'storecockpit' ),
						'route' => '/analytics/taxes',
						'icon'  => 'cash',
					),
					array(
						'label' => __( 'Customers', 'storecockpit' ),
						'route' => '/analytics/customers',
						'icon'  => 'cart',
					),
				),
			),
		);
	}

	public function strings(): array {
		return array(
			'anToday'         => __( 'Today', 'storecockpit' ),
			'an7'             => __( '7 days', 'storecockpit' ),
			'an30'            => __( '30 days', 'storecockpit' ),
			'anMonth'         => __( 'This month', 'storecockpit' ),
			'anCustom'        => __( 'Choose dates', 'storecockpit' ),
			'anFrom'          => __( 'From', 'storecockpit' ),
			'anTo'            => __( 'To', 'storecockpit' ),
			'anShow'          => __( 'Show', 'storecockpit' ),
			'anOverview'      => __( 'Overview', 'storecockpit' ),
			'anProducts'      => __( 'Products', 'storecockpit' ),
			'anCategories'    => __( 'Categories', 'storecockpit' ),
			'anCoupons'       => __( 'Coupons', 'storecockpit' ),
			'anTaxes'         => __( 'Taxes', 'storecockpit' ),
			'anCustomers'     => __( 'Customers', 'storecockpit' ),
			'anGross'         => __( 'Gross sales', 'storecockpit' ),
			'anNet'           => __( 'Net sales', 'storecockpit' ),
			'anOrders'        => __( 'Orders', 'storecockpit' ),
			'anItems'         => __( 'Items sold', 'storecockpit' ),
			'anAverage'       => __( 'Average order', 'storecockpit' ),
			'anRefunds'       => __( 'Refunds', 'storecockpit' ),
			'anDiscounts'     => __( 'Discounts', 'storecockpit' ),
			'anShipping'      => __( 'Shipping', 'storecockpit' ),
			'anTax'           => __( 'Tax', 'storecockpit' ),
			'anCustomerCount' => __( 'Customers', 'storecockpit' ),
			'anByDay'         => __( 'Net sales over time', 'storecockpit' ),
			'anRevenue'       => __( 'Revenue', 'storecockpit' ),
			'anByDayOpt'      => __( 'By day', 'storecockpit' ),
			'anByWeek'        => __( 'By week', 'storecockpit' ),
			'anByMonth'       => __( 'By month', 'storecockpit' ),
			'anCompare'       => __( 'Compare to', 'storecockpit' ),
			'anPrevYear'      => __( 'Previous year', 'storecockpit' ),
			/* translators: %s: percent change against the same period a year earlier, e.g. +12% */
			'anVsYear'        => __( '%s vs the same period last year', 'storecockpit' ),
			/* translators: 1: current page number, 2: number of pages */
			'anPageOf'        => __( 'Page %1$s of %2$s', 'storecockpit' ),
			'anPrevPage'      => __( 'Previous page', 'storecockpit' ),
			'anNextPage'      => __( 'Next page', 'storecockpit' ),
			'anGoToPage'      => __( 'Go to page', 'storecockpit' ),
			'anRowsPerPage'   => __( 'Rows per page', 'storecockpit' ),
			'anUnitDays'      => __( 'Days', 'storecockpit' ),
			'anUnitWeeks'     => __( 'Weeks', 'storecockpit' ),
			'anUnitMonths'    => __( 'Months', 'storecockpit' ),
			'anUnitQuarters'  => __( 'Quarters', 'storecockpit' ),
			'anCoupon'        => __( 'Coupon', 'storecockpit' ),
			'anCouponAmount'  => __( 'Discounted amount', 'storecockpit' ),
			'anTaxCode'       => __( 'Tax code', 'storecockpit' ),
			'anTaxTotal'      => __( 'Total tax', 'storecockpit' ),
			'anCustomer'      => __( 'Customer', 'storecockpit' ),
			'anLocation'      => __( 'Location', 'storecockpit' ),
			'anTotalSpend'    => __( 'Total spend', 'storecockpit' ),
			'anAvgOrders'     => __( 'Average orders', 'storecockpit' ),
			'anAvgSpend'      => __( 'Average lifetime spend', 'storecockpit' ),
			'anAvgValue'      => __( 'Average order value', 'storecockpit' ),
			'anPayments'      => __( 'Payment methods', 'storecockpit' ),
			'anExportOrders'  => __( 'Download orders (CSV)', 'storecockpit' ),
			'anCategory'      => __( 'Category', 'storecockpit' ),
			'anProduct'       => __( 'Product', 'storecockpit' ),
			'anSku'           => __( 'SKU', 'storecockpit' ),
			'anStock'         => __( 'Stock', 'storecockpit' ),
			'anInStock'       => __( 'In stock', 'storecockpit' ),
			'anOutOfStock'    => __( 'Out of stock', 'storecockpit' ),
			'anOnBackorder'   => __( 'On backorder', 'storecockpit' ),
			'anDownload'      => __( 'Download', 'storecockpit' ),
			'anColumns'       => __( 'Columns', 'storecockpit' ),
			'anByQuarter'     => __( 'By quarter', 'storecockpit' ),
			'anChartType'     => __( 'Chart type', 'storecockpit' ),
			'anLine'          => __( 'Line chart', 'storecockpit' ),
			'anBars'          => __( 'Bar chart', 'storecockpit' ),
			'anInterval'      => __( 'Group by', 'storecockpit' ),
			'anTotalSales'    => __( 'Total sales', 'storecockpit' ),
			'anTotals'        => __( 'Totals', 'storecockpit' ),
			'anThisPeriod'    => __( 'This period', 'storecockpit' ),
			'anPrevPeriod'    => __( 'Previous period', 'storecockpit' ),
			'anShowTable'     => __( 'Show as table', 'storecockpit' ),
			'anDate'          => __( 'Date', 'storecockpit' ),
			'anNoChange'      => __( 'No change', 'storecockpit' ),
			'anNew'           => __( 'New', 'storecockpit' ),
			/* translators: %s: percent change against the period before, e.g. +12% */
			'anVsBefore'      => __( '%s vs the period before', 'storecockpit' ),
			/* translators: %s: number of orders */
			'anOrdersCount'   => __( '%s orders', 'storecockpit' ),
			/* translators: %s: number of units sold */
			'anUnits'         => __( '%s sold', 'storecockpit' ),
			/* translators: %s: number of times a coupon was used */
			'anUsed'          => __( 'Used %s times', 'storecockpit' ),
			'anShippingTax'   => __( 'Shipping tax', 'storecockpit' ),
			'anOrderTax'      => __( 'Order tax', 'storecockpit' ),
			'anEmpty'         => __( 'Nothing to show for this period.', 'storecockpit' ),
			'anNotReady'      => __( 'WooCommerce is still preparing its analytics data. Import your past orders in WooCommerce under Analytics, Settings, then come back.', 'storecockpit' ),
			'anUnavailable'   => __( 'WooCommerce Analytics is turned off or not available on this site.', 'storecockpit' ),
			'anOpenWc'        => __( 'Open WooCommerce Analytics', 'storecockpit' ),
			'anFallbackNote'  => __( 'Plain figures from your orders (paid, being processed or on hold), before refunds. WooCommerce Analytics gives the full report.', 'storecockpit' ),
			'anFallbackPart'  => __( 'Only the newest 2,000 orders in this range were added up, so these figures are partial.', 'storecockpit' ),
			'anNote'          => __( 'The numbers are WooCommerce\'s own. Which order statuses count is set in WooCommerce under Analytics, Settings.', 'storecockpit' ),
		);
	}

	public function boot(): void {
		add_action( 'admin_post_' . Export::ACTION, array( Export::class, 'handle' ) );

		add_action(
			'rest_api_init',
			static function () {
				( new Rest() )->register_routes();
			}
		);
	}
}
