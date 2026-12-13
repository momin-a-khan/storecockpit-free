<?php
/**
 * Receipts: A4 invoice and packing slip as a print view, plus the store details they show.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Receipts;

use StoreCockpit\Module as BaseModule;
use StoreCockpit\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

final class Module extends BaseModule {

	const ACTION = 'stcp_print_receipt';

	public function id(): string {
		return 'receipts';
	}

	public function title(): string {
		return __( 'Receipts', 'storecockpit' );
	}

	public function description(): string {
		return __( 'Print an invoice or packing slip for any order in one tap.', 'storecockpit' );
	}

	public function icon(): string {
		return 'printer';
	}

	public function nav(): array {
		return array(
			array(
				'label'     => __( 'Receipts', 'storecockpit' ),
				'route'     => '/receipts',
				'icon'      => 'printer',
				'component' => 'receipts/settings',
			),
		);
	}

	public function settings_defaults(): array {
		$parts = array_filter(
			array(
				get_option( 'woocommerce_store_address' ),
				get_option( 'woocommerce_store_address_2' ),
				get_option( 'woocommerce_store_city' ),
				get_option( 'woocommerce_store_postcode' ),
			)
		);

		return array(
			'store_name'              => (string) get_bloginfo( 'name' ),
			'store_address_multiline' => implode( "\n", $parts ),
			'phone'                   => '',
			'email'                   => (string) get_option( 'admin_email' ),
			'logo_id'                 => 0,
			'logo_url'                => '',
			'footer_note_multiline'   => '',
		);
	}

	public function strings(): array {
		return array(
			'rcpIntro'        => __( 'These details appear at the top of every invoice and packing slip.', 'storecockpit' ),
			'rcpStoreDetails' => __( 'Store details', 'storecockpit' ),
			'rcpName'         => __( 'Store name', 'storecockpit' ),
			'rcpAddress'      => __( 'Address', 'storecockpit' ),
			'rcpPhone'        => __( 'Phone', 'storecockpit' ),
			'rcpEmail'        => __( 'Email', 'storecockpit' ),
			'rcpFooter'       => __( 'Footer note', 'storecockpit' ),
			'rcpFooterHelp'   => __( 'For example: thank you, return policy, or a website address.', 'storecockpit' ),
			'rcpLogo'         => __( 'Logo', 'storecockpit' ),
			'rcpChooseLogo'   => __( 'Choose logo', 'storecockpit' ),
			'rcpChangeLogo'   => __( 'Change logo', 'storecockpit' ),
			'rcpRemoveLogo'   => __( 'Remove logo', 'storecockpit' ),
			'rcpSave'         => __( 'Save', 'storecockpit' ),
			'rcpNoMedia'      => __( 'The media library could not be opened. Reload the page and try again.', 'storecockpit' ),
		);
	}

	public function boot(): void {
		add_action( 'admin_post_' . self::ACTION, array( Receipt::class, 'handle_print_request' ) );
		add_filter( 'stcp_order_detail', array( $this, 'add_print_links' ), 10, 2 );
		add_filter( 'stcp_order_summary', array( $this, 'add_summary_print' ), 10, 2 );

		// Buttons in WooCommerce's own order list.
		add_filter( 'woocommerce_admin_order_actions', array( $this, 'order_list_actions' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'order_list_css' ) );
	}

	/**
	 * The invoice link of an order's row in the list.
	 *
	 * @param array<string, mixed> $summary Order row.
	 * @param \WC_Order            $order   Order.
	 * @return array<string, mixed>
	 */
	public function add_summary_print( $summary, $order ): array {
		$summary              = (array) $summary;
		$summary['print_url'] = self::print_url( $order->get_id(), 'invoice' );

		return $summary;
	}

	/**
	 * @param array<string, mixed> $detail Order detail.
	 * @param \WC_Order            $order  Order.
	 * @return array<string, mixed>
	 */
	public function add_print_links( $detail, $order ): array {
		$options = array();
		foreach ( Receipt::types() as $type => $entry ) {
			$options[] = array(
				'type'  => $type,
				'label' => $entry['label'],
				'url'   => self::print_url( $order->get_id(), $type ),
			);
		}

		$detail['print_options'] = $options;

		return $detail;
	}

	/**
	 * @param array<string, array<string, string>> $actions Row actions.
	 * @param \WC_Order                            $order   Order.
	 * @return array<string, array<string, string>>
	 */
	public function order_list_actions( $actions, $order ): array {
		if ( ! Capabilities::can_manage() ) {
			return (array) $actions;
		}

		$actions['stcp_invoice'] = array(
			'url'    => self::print_url( $order->get_id(), 'invoice' ),
			'name'   => __( 'Invoice', 'storecockpit' ),
			'action' => 'stcp_invoice',
		);
		$actions['stcp_packing'] = array(
			'url'    => self::print_url( $order->get_id(), 'packing' ),
			'name'   => __( 'Packing slip', 'storecockpit' ),
			'action' => 'stcp_packing',
		);

		return $actions;
	}

	/**
	 * Makes the two buttons readable text instead of icons. Only on WooCommerce's order list.
	 */
	public function order_list_css(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || ! in_array( $screen->id, array( 'woocommerce_page_wc-orders', 'edit-shop_order' ), true ) ) {
			return;
		}

		wp_enqueue_style( 'stcp-order-list', STCP_URL . 'assets/css/order-list.css', array(), STCP_VERSION );
	}

	/**
	 * Nonce-protected URL of the print view.
	 *
	 * @param string $type 'invoice' or 'packing'.
	 */
	public static function print_url( int $order_id, string $type ): string {
		return esc_url_raw(
			add_query_arg(
				array(
					'action'   => self::ACTION,
					'order_id' => $order_id,
					'type'     => $type,
					'_wpnonce' => wp_create_nonce( 'stcp_print_' . $order_id ),
				),
				admin_url( 'admin-post.php' )
			)
		);
	}
}
