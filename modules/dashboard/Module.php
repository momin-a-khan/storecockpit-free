<?php
/**
 * Dashboard + Orders: today's numbers, what needs attention, and the order list/detail.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Dashboard;

use StoreCockpit\Module as BaseModule;

defined( 'ABSPATH' ) || exit;

final class Module extends BaseModule {

	public function id(): string {
		return 'dashboard';
	}

	public function title(): string {
		return __( 'Orders', 'storecockpit' );
	}

	public function description(): string {
		return __( "Today's sales, orders that need you, and order handling from your phone.", 'storecockpit' );
	}

	public function icon(): string {
		return 'package';
	}

	public function home_component(): string {
		return 'dashboard/home';
	}

	public function nav(): array {
		return array(
			array(
				'label'     => __( 'Orders', 'storecockpit' ),
				'route'     => '/orders',
				'icon'      => 'package',
				'component' => 'dashboard/orders',
			),
		);
	}

	public function strings(): array {
		return array(
			/* translators: %s: first name */
			'dashMorning'          => __( 'Good morning, %s', 'storecockpit' ),
			/* translators: %s: first name */
			'dashAfternoon'        => __( 'Good afternoon, %s', 'storecockpit' ),
			/* translators: %s: first name */
			'dashEvening'          => __( 'Good evening, %s', 'storecockpit' ),
			'dashHello'            => __( 'Welcome back', 'storecockpit' ),
			/* translators: %s: time of day */
			'dashUpdated'          => __( 'Updated %s', 'storecockpit' ),
			'dashViewOrders'       => __( 'View orders', 'storecockpit' ),
			'dashSales'            => __( "Today's sales", 'storecockpit' ),
			'dashOrders'           => __( 'Orders today', 'storecockpit' ),
			'dashAverage'          => __( 'Average order', 'storecockpit' ),
			'dashPending'          => __( 'Pending orders', 'storecockpit' ),
			'dashToHandle'         => __( 'waiting to be handled', 'storecockpit' ),
			'dashVsYesterday'      => __( 'vs yesterday', 'storecockpit' ),
			'dashSame'             => __( 'Same as yesterday', 'storecockpit' ),
			'dashUpFromZero'       => __( 'Up from 0 yesterday', 'storecockpit' ),
			'dashSalesWeek'        => __( 'Sales, last 7 days', 'storecockpit' ),
			'dashSalesWeekSub'     => __( 'Orders that are processing, on hold or completed.', 'storecockpit' ),
			/* translators: %s: amount of money */
			'dashWeekTotal'        => __( '%s this week', 'storecockpit' ),
			'dashChartEmpty'       => __( 'No sales in the last 7 days yet.', 'storecockpit' ),
			'dashShowTable'        => __( 'Show as table', 'storecockpit' ),
			'dashDay'              => __( 'Day', 'storecockpit' ),
			/* translators: %s: number of orders */
			'dashNOrders'          => __( '%s orders', 'storecockpit' ),
			'dashToHandleTitle'    => __( 'Orders to handle', 'storecockpit' ),
			/* translators: 1: order number, 2: how long, e.g. "waiting 3 days" */
			'dashOldest'           => __( 'Oldest: #%1$s, %2$s', 'storecockpit' ),
			'dashAllHandled'       => __( 'All orders are handled.', 'storecockpit' ),
			'dashBestTitle'        => __( 'Best sellers', 'storecockpit' ),
			'dashBestSub'          => __( 'Last 7 days, by units sold', 'storecockpit' ),
			/* translators: %s: number of units sold */
			'dashSold'             => __( '%s sold', 'storecockpit' ),
			'dashStockTitle'       => __( 'Stock alerts', 'storecockpit' ),
			'dashStockGood'        => __( 'Stock looks good.', 'storecockpit' ),
			/* translators: %s: quantity left */
			'dashLeft'             => __( '%s left', 'storecockpit' ),
			'dashOutOfStock'       => __( 'Out of stock', 'storecockpit' ),
			'dashViewAll'          => __( 'View all', 'storecockpit' ),
			'dashRecent'           => __( 'Recent orders', 'storecockpit' ),
			'dashNoOrders'         => __( 'No orders yet.', 'storecockpit' ),
			'dashColOrder'         => __( 'Order', 'storecockpit' ),
			'dashColCustomer'      => __( 'Customer', 'storecockpit' ),
			'dashColDate'          => __( 'Date', 'storecockpit' ),
			'dashColStatus'        => __( 'Status', 'storecockpit' ),
			'dashColTotal'         => __( 'Total', 'storecockpit' ),
			'dashOrdersCol'        => __( 'Orders', 'storecockpit' ),
			'ordersSearch'         => __( 'Search by name, phone or order number', 'storecockpit' ),
			'ordersEmpty'          => __( 'No orders found.', 'storecockpit' ),
			'statusAll'            => __( 'All', 'storecockpit' ),
			'statusOpen'           => __( 'Open', 'storecockpit' ),
			'loadMore'             => __( 'Load more', 'storecockpit' ),
			/* translators: %s: order number */
			'orderTitle'           => __( 'Order #%s', 'storecockpit' ),
			'orderCall'            => __( 'Call', 'storecockpit' ),
			'orderItems'           => __( 'Items', 'storecockpit' ),
			'orderBilling'         => __( 'Address', 'storecockpit' ),
			'orderShipTo'          => __( 'Ship to', 'storecockpit' ),
			'orderCustomerNote'    => __( 'Customer note', 'storecockpit' ),
			'orderPayment'         => __( 'Payment', 'storecockpit' ),
			'orderCod'             => __( 'Cash to collect', 'storecockpit' ),
			'orderSubtotal'        => __( 'Subtotal', 'storecockpit' ),
			'orderShipping'        => __( 'Shipping', 'storecockpit' ),
			'orderDiscount'        => __( 'Discount', 'storecockpit' ),
			'orderTotal'           => __( 'Total', 'storecockpit' ),
			'orderNotes'           => __( 'Notes', 'storecockpit' ),
			'orderAddNote'         => __( 'Add a note', 'storecockpit' ),
			'orderNotePlaceholder' => __( 'Write a note…', 'storecockpit' ),
			'orderNoteForCustomer' => __( 'Send to the customer', 'storecockpit' ),
			'orderSaveNote'        => __( 'Save note', 'storecockpit' ),
			'orderChangeStatus'    => __( 'Change status', 'storecockpit' ),
			'orderPrint'           => __( 'Print', 'storecockpit' ),
			'printInvoice'         => __( 'Invoice', 'storecockpit' ),
			'printPacking'         => __( 'Packing slip', 'storecockpit' ),
			'close'                => __( 'Close', 'storecockpit' ),
			'qty'                  => __( 'Qty', 'storecockpit' ),
		);
	}

	public function boot(): void {
		add_action(
			'rest_api_init',
			static function () {
				( new Rest() )->register_routes();
				( new OrdersRest() )->register_routes();
			}
		);

		// The summary is cached briefly; drop it as soon as anything it shows changes.
		foreach ( array( 'woocommerce_new_order', 'woocommerce_update_order', 'woocommerce_order_status_changed', 'woocommerce_trash_order', 'woocommerce_delete_order', 'woocommerce_product_set_stock', 'woocommerce_variation_set_stock', 'woocommerce_update_product', 'woocommerce_new_product' ) as $hook ) {
			add_action( $hook, array( Summary::class, 'flush' ) );
		}

		// It also holds money already written out (symbol, separators), so a change of currency or price format drops it too.
		foreach ( array( 'woocommerce_currency', 'woocommerce_currency_pos', 'woocommerce_price_thousand_sep', 'woocommerce_price_decimal_sep', 'woocommerce_price_num_decimals' ) as $option ) {
			add_action( 'update_option_' . $option, array( Summary::class, 'flush' ) );
		}
	}
}
