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
			'repeat_enabled'      => false,
			'repeat_max'          => 2,
			'repeat_days'         => 90,
			'repeat_message'      => '',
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
			'blListTitle'      => __( 'Blocked now', 'storecockpit' ),
			'blMessagesTitle'  => __( 'Messages and network', 'storecockpit' ),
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
			'blRepeatTitle'    => __( 'Repeat bad orders', 'storecockpit' ),
			'blRepeatOn'       => __( 'Stop a customer who keeps placing bad orders', 'storecockpit' ),
			'blRepeatMax'      => __( 'Bad orders before the next one is stopped', 'storecockpit' ),
			'blRepeatDays'     => __( 'counted over this many days', 'storecockpit' ),
			'blRepeatHelp'     => __( 'Cancelled, failed and fully refunded orders count. They are counted by phone number, IP address and device, so changing only one of them does not get past. The customer is let in again by itself when those orders are older than the days above. A cookie with a random code is saved in the customer\'s browser to know the device.', 'storecockpit' ),
			'blMsgRepeat'      => __( 'Message when stopped for repeat bad orders (optional)', 'storecockpit' ),
			'blCustomerSees'   => __( 'Leave empty to use a polite default message.', 'storecockpit' ),
		);
	}

	public function boot(): void {
		( new CheckoutGuard() )->hooks();

		add_action( 'admin_init', array( $this, 'privacy_text' ) );
		add_filter( 'stcp_order_detail', array( $this, 'add_order_actions' ), 10, 2 );

		add_action(
			'rest_api_init',
			static function () {
				( new Rest() )->register_routes();
			}
		);
	}

	/**
	 * Adds the device cookie to the suggested privacy policy text (WordPress, Settings, Privacy).
	 */
	public function privacy_text(): void {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				'StoreCockpit',
				wp_kses_post( '<p>' . __( 'When the repeat bad order rule is on, the checkout saves a cookie named stcp_device with a random code for one year. It is used only to recognise the same browser if it places cancelled, failed or refunded orders again. The code is kept with the order.', 'storecockpit' ) . '</p>' )
			);
		}
	}

	/**
	 * The value of an order that can be blocked: normalised phone, or the customer's IP.
	 */
	public static function order_value( \WC_Order $order, string $type ): string {
		if ( 'phone' === $type ) {
			return Phone::normalize( (string) $order->get_billing_phone(), (string) $order->get_billing_country() );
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

			if ( ! $blocked ) {
				$actions[ count( $actions ) - 1 ]['confirm'] = array(
					'title' => $text[0] . '?',
					'text'  => __( 'New orders from this are refused. You can unblock it later under Blocklist.', 'storecockpit' ),
					'label' => __( 'Block', 'storecockpit' ),
				);
			}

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
