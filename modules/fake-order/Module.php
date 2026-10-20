<?php
/**
 * Fake order: manual blocklist (phone, IP, email) and an order limit per phone/IP, enforced at checkout.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\FakeOrder;

use StoreCockpit\Module as BaseModule;
use StoreCockpit\Support\Phone;

defined( 'ABSPATH' ) || exit;

final class Module extends BaseModule {

	public function id(): string {
		return 'fake-order';
	}

	public function title(): string {
		return __( 'Fake order protection', 'storecockpit' );
	}

	public function description(): string {
		return __( 'Block phone numbers and IP addresses, and limit repeat orders.', 'storecockpit' );
	}

	public function icon(): string {
		return 'shield';
	}

	public function nav(): array {
		return array(
			array(
				'label'     => __( 'Blocklist', 'storecockpit' ),
				'route'     => '/blocklist',
				'icon'      => 'shield',
				'component' => 'fake-order/blocklist',
			),
		);
	}

	public function settings_defaults(): array {
		return array(
			'limit_enabled'       => false,
			'limit_max_orders'    => 3,
			'limit_window_hours'  => 24,
			'trust_proxy_headers' => false,
			'blocked_message'     => '',
			'limit_message'       => '',
		);
	}

	public function strings(): array {
		return array(
			'blAddTitle'       => __( 'Add to blocklist', 'storecockpit' ),
			'blType'           => __( 'Type', 'storecockpit' ),
			'blTypePhone'      => __( 'Phone', 'storecockpit' ),
			'blTypeIp'         => __( 'IP address', 'storecockpit' ),
			'blTypeEmail'      => __( 'Email', 'storecockpit' ),
			'blTypeAll'        => __( 'All', 'storecockpit' ),
			'blValue'          => __( 'Phone, IP address or email', 'storecockpit' ),
			'blReason'         => __( 'Reason (optional)', 'storecockpit' ),
			'blAdd'            => __( 'Block', 'storecockpit' ),
			'blAdded'          => __( 'Blocked', 'storecockpit' ),
			'blSearch'         => __( 'Search the blocklist', 'storecockpit' ),
			'blEmpty'          => __( 'Nothing is blocked yet.', 'storecockpit' ),
			'blRemove'         => __( 'Remove', 'storecockpit' ),
			'blRemoveTitle'    => __( 'Remove from blocklist?', 'storecockpit' ),
			'blRemoveText'     => __( 'This customer will be able to order again.', 'storecockpit' ),
			'blRemoved'        => __( 'Removed', 'storecockpit' ),
			'blCancel'         => __( 'Cancel', 'storecockpit' ),
			'blLimitTitle'     => __( 'Order limit', 'storecockpit' ),
			'blLimitOn'        => __( 'Limit orders per phone number and IP address', 'storecockpit' ),
			'blLimitMax'       => __( 'Most orders allowed', 'storecockpit' ),
			'blLimitHours'     => __( 'within this many hours', 'storecockpit' ),
			'blMsgBlocked'     => __( 'Message for blocked customers (optional)', 'storecockpit' ),
			'blMsgLimit'       => __( 'Message when the limit is reached (optional)', 'storecockpit' ),
			'blSaveSettings'   => __( 'Save', 'storecockpit' ),
			'blTrustProxy'     => __( 'My site is behind a proxy or CDN (such as Cloudflare)', 'storecockpit' ),
			'blTrustProxyHelp' => __( 'Only switch this on if you are sure. Then the visitor address is read from the proxy headers, which anyone can fake if your site is not really behind a proxy.', 'storecockpit' ),
			'blLimitHelp'      => __( 'Cancelled, failed and refunded orders do not count.', 'storecockpit' ),
			'blCustomerSees'   => __( 'Leave empty to use a polite default message.', 'storecockpit' ),
		);
	}

	public function boot(): void {
		( new CheckoutGuard() )->hooks();

		add_filter( 'stcp_order_detail', array( $this, 'add_order_actions' ), 10, 2 );

		add_action(
			'rest_api_init',
			static function () {
				( new Rest() )->register_routes();
			}
		);
	}

	/**
	 * The value of an order that can be blocked: normalised phone, or the customer's IP.
	 */
	public static function order_value( \WC_Order $order, string $type ): string {
		if ( 'phone' === $type ) {
			return Phone::normalize( (string) $order->get_billing_phone() );
		}
		if ( 'ip' === $type ) {
			// The address we recorded from the connection at checkout, not WooCommerce's own copy (which can come from a forged header).
			return Blocklist::normalize( 'ip', (string) $order->get_meta( Checker::META_IP ) );
		}

		return '';
	}

	/**
	 * Adds one-tap Block / Unblock buttons and a warning to the order screen.
	 *
	 * @param array<string, mixed> $detail Order detail.
	 * @param \WC_Order            $order  Order.
	 * @return array<string, mixed>
	 */
	public function add_order_actions( $detail, $order ): array {
		$actions = isset( $detail['actions'] ) ? (array) $detail['actions'] : array();
		$notices = isset( $detail['notices'] ) ? (array) $detail['notices'] : array();

		$labels = array(
			'phone' => array( __( 'Block this phone', 'storecockpit' ), __( 'Unblock this phone', 'storecockpit' ), __( 'This phone number is on your blocklist.', 'storecockpit' ) ),
			'ip'    => array( __( 'Block this IP', 'storecockpit' ), __( 'Unblock this IP', 'storecockpit' ), __( 'This IP address is on your blocklist.', 'storecockpit' ) ),
		);

		foreach ( $labels as $type => $text ) {
			$value = self::order_value( $order, $type );
			if ( '' === $value ) {
				continue;
			}

			$blocked   = Blocklist::contains( $type, $value );
			$actions[] = array(
				'id'    => 'block_' . $type,
				'label' => $blocked ? $text[1] : $text[0],
				'tone'  => $blocked ? 'neutral' : 'danger',
				'path'  => '/blocklist/order/' . $order->get_id(),
				'body'  => array(
					'type'    => $type,
					'blocked' => ! $blocked,
				),
			);

			if ( $blocked ) {
				$notices[] = array(
					'text' => $text[2],
					'tone' => 'danger',
				);
			}
		}

		$detail['actions'] = $actions;
		$detail['notices'] = $notices;

		return $detail;
	}
}
