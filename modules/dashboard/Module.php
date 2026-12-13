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
			'pgShowing'            => __( 'Showing', 'storecockpit' ),
			'ordersSearch'         => __( 'Search by name, phone or order number', 'storecockpit' ),
			'otViewInvoice'        => __( 'View invoice', 'storecockpit' ),
			'ivInvoice'            => __( 'Invoice', 'storecockpit' ),
			'ivBilledTo'           => __( 'Billed to', 'storecockpit' ),
			'ivShipTo'             => __( 'Ship to', 'storecockpit' ),
			'ivTitle'              => __( 'Order details', 'storecockpit' ),
			'ivDate'               => __( 'Date', 'storecockpit' ),
			'ivPaid'               => __( 'Paid', 'storecockpit' ),
			'ivUnpaid'             => __( 'Unpaid', 'storecockpit' ),
			'ivShipping'           => __( 'Shipping', 'storecockpit' ),
			'ivMode'               => __( 'Payment mode', 'storecockpit' ),
			'ivProduct'            => __( 'Product', 'storecockpit' ),
			'ivQty'                => __( 'Quantity', 'storecockpit' ),
			'ivUnitPrice'          => __( 'Unit price', 'storecockpit' ),
			'ivDiscount'           => __( 'Discount', 'storecockpit' ),
			'ivTax'                => __( 'Tax', 'storecockpit' ),
			'ivSubtotal'           => __( 'Subtotal', 'storecockpit' ),
			'ivReference'          => __( 'Reference no', 'storecockpit' ),
			'ivTotal'              => __( 'Total', 'storecockpit' ),
			'ivRefunded'           => __( 'Refunded', 'storecockpit' ),
			'ivPaidTotal'          => __( 'Total paid', 'storecockpit' ),
			'ivDue'                => __( 'Total remaining', 'storecockpit' ),
			'ivCustomerNote'       => __( 'Customer note', 'storecockpit' ),
			'otInvoice'            => __( 'Invoice no', 'storecockpit' ),
			'otTime'               => __( 'Order time', 'storecockpit' ),
			'otCustomer'           => __( 'Customer name', 'storecockpit' ),
			'otMethod'             => __( 'Method', 'storecockpit' ),
			'otAmount'             => __( 'Amount', 'storecockpit' ),
			'otStatus'             => __( 'Status', 'storecockpit' ),
			'otDelivery'           => __( 'Delivery', 'storecockpit' ),
			'otAction'             => __( 'Action', 'storecockpit' ),
			'otInvoiceCol'         => __( 'Invoice', 'storecockpit' ),
			'otGuest'              => __( 'Guest', 'storecockpit' ),
			'otAssign'             => __( 'Assign', 'storecockpit' ),
			'otUnassign'           => __( 'Unassign', 'storecockpit' ),
			'otPrint'              => __( 'Print invoice', 'storecockpit' ),
			'otUnassignTitle'      => __( 'Remove the courier?', 'storecockpit' ),
			'otUnassignText'       => __( 'The parcel is cancelled at the courier when the courier allows it, and the booking is taken off this order.', 'storecockpit' ),
			/* translators: 1: number of orders changed, 2: number skipped */
			'ordersBulkDone'       => __( '%1$s orders changed, %2$s skipped.', 'storecockpit' ),
			'ordersBulkApply'      => __( 'Change status', 'storecockpit' ),
			'ordersEmpty'          => __( 'No orders found.', 'storecockpit' ),
			'statusAll'            => __( 'All', 'storecockpit' ),
			'statusOpen'           => __( 'Open', 'storecockpit' ),
			'loadMore'             => __( 'Load more', 'storecockpit' ),
			/* translators: %s: order number */
			'orderTitle'           => __( 'Order #%s', 'storecockpit' ),
			'orderCall'            => __( 'Call', 'storecockpit' ),
			'orderTrash'           => __( 'Move to trash', 'storecockpit' ),
			'orderTrashTitle'      => __( 'Move this order to the trash?', 'storecockpit' ),
			'orderTrashText'       => __( 'It leaves the order list. It is not deleted for good: you can restore it from WooCommerce, under Orders, in the Trash view.', 'storecockpit' ),
			'orderOpen'            => __( 'Open', 'storecockpit' ),
			'ordersSelectAll'      => __( 'Select all shown', 'storecockpit' ),
			'ordersTrashSel'       => __( 'Move to trash', 'storecockpit' ),
			'ordersTagMenu'        => __( 'Customer tag', 'storecockpit' ),
			'ordersMoreMenu'       => __( 'More', 'storecockpit' ),
			'ordersTrashTitle'     => __( 'Move the selected orders to the trash?', 'storecockpit' ),
			/* translators: %s: number of orders */
			'ordersTrashText'      => __( '%s orders go to the trash. You can bring them back from Trash.', 'storecockpit' ),
			/* translators: 1: number of orders moved, 2: number skipped */
			'ordersTrashed'        => __( '%1$s moved to the trash, %2$s skipped', 'storecockpit' ),
			/* translators: %s: how many orders are selected */
			'ordersSelected'       => __( '%s selected', 'storecockpit' ),
			'ordersRestoreTitle'   => __( 'Restore the selected orders?', 'storecockpit' ),
			/* translators: %s: number of orders */
			'ordersRestoreText'    => __( '%s orders come back from the trash, each in the status it had.', 'storecockpit' ),
			/* translators: 1: number restored, 2: number skipped */
			'ordersRestored'       => __( '%1$s restored, %2$s skipped', 'storecockpit' ),
			'ordersPurgeTitle'     => __( 'Delete the selected orders for good?', 'storecockpit' ),
			/* translators: %s: number of orders */
			'ordersPurgeText'      => __( '%s orders are deleted for good, with their notes. This cannot be undone.', 'storecockpit' ),
			'ordersPurgeTextOne'   => __( 'One order is deleted for good, with its notes. This cannot be undone.', 'storecockpit' ),
			/* translators: 1: number deleted, 2: number skipped */
			'ordersPurged'         => __( '%1$s deleted, %2$s skipped', 'storecockpit' ),
			'ordersSkipped'        => __( 'Not changed', 'storecockpit' ),
			'orderPurge'           => __( 'Delete for good', 'storecockpit' ),
			/* translators: %s: order number */
			'orderPurgeTitle'      => __( 'Delete order #%s for good?', 'storecockpit' ),
			'orderPurgeText'       => __( 'The order is deleted with its notes and cannot be restored. This cannot be undone.', 'storecockpit' ),
			'orderPurged'          => __( 'Order deleted', 'storecockpit' ),
			'orderRestore'         => __( 'Restore', 'storecockpit' ),
			'orderRestored'        => __( 'Order restored', 'storecockpit' ),
			'orderInTrash'         => __( 'This order is in the trash. Restore it to work on it again.', 'storecockpit' ),
			'statusTrash'          => __( 'Trash', 'storecockpit' ),
			'orderTrashed'         => __( 'Order moved to the trash', 'storecockpit' ),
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
		foreach ( array( 'woocommerce_new_order', 'woocommerce_update_order', 'woocommerce_order_status_changed', 'woocommerce_trash_order', 'woocommerce_untrash_order', 'woocommerce_delete_order', 'woocommerce_product_set_stock', 'woocommerce_variation_set_stock', 'woocommerce_update_product', 'woocommerce_new_product' ) as $hook ) {
			add_action( $hook, array( Summary::class, 'flush' ) );
		}

		// It also holds money already written out (symbol, separators), so a change of currency or price format drops it too.
		foreach ( array( 'woocommerce_currency', 'woocommerce_currency_pos', 'woocommerce_price_thousand_sep', 'woocommerce_price_decimal_sep', 'woocommerce_price_num_decimals' ) as $option ) {
			add_action( 'update_option_' . $option, array( Summary::class, 'flush' ) );
		}
	}
}
