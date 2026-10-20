<?php
/**
 * Decides whether an order attempt is allowed: blocklist first, then the order limit.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\FakeOrder;

use StoreCockpit\Settings;
use StoreCockpit\Support\Phone;

defined( 'ABSPATH' ) || exit;

final class Checker {

	const META_PHONE = '_stcp_phone';
	const META_IP    = '_stcp_ip';

	/**
	 * @return \WP_Error|null Null when the order may go ahead.
	 */
	public static function check( string $phone, string $ip, string $email ): ?\WP_Error {
		$settings = Settings::all( 'fake-order' );
		$phone    = Phone::normalize( $phone );
		$error    = null;

		if ( ( '' !== $phone && Blocklist::contains( 'phone', $phone ) ) || ( '' !== $ip && Blocklist::contains( 'ip', $ip ) ) || ( '' !== $email && Blocklist::contains( 'email', $email ) ) ) {
			$error = new \WP_Error(
				'stcp_blocked',
				'' !== $settings['blocked_message'] ? $settings['blocked_message'] : __( 'Sorry, we cannot accept this order. Please contact the store.', 'storecockpit' )
			);
		} elseif ( $settings['limit_enabled'] && self::over_limit( $phone, $ip, min( 100, (int) $settings['limit_max_orders'] ), min( 8760, (int) $settings['limit_window_hours'] ) ) ) {
			$error = new \WP_Error(
				'stcp_limit',
				'' !== $settings['limit_message'] ? $settings['limit_message'] : __( 'You have placed several orders already. Please wait a while before ordering again, or contact the store.', 'storecockpit' )
			);
		}

		/**
		 * Lets add-ons (Pro) add more checks, e.g. a courier success rate.
		 *
		 * @param \WP_Error|null       $error Current verdict.
		 * @param array<string, string> $data  phone (normalised), ip, email.
		 */
		$error = apply_filters(
			'stcp_fake_order_check',
			$error,
			array(
				'phone' => $phone,
				'ip'    => $ip,
				'email' => $email,
			)
		);

		return $error instanceof \WP_Error ? $error : null;
	}

	/**
	 * Has this phone or IP already placed max orders (not cancelled/failed/refunded) in the window?
	 */
	private static function over_limit( string $phone, string $ip, int $max, int $hours ): bool {
		if ( $max < 1 || $hours < 1 ) {
			return false;
		}

		$since = time() - $hours * HOUR_IN_SECONDS;

		foreach ( array(
			self::META_PHONE => $phone,
			self::META_IP    => $ip,
		) as $key => $value ) {
			if ( '' !== $value && self::count_orders( $key, $value, $since ) >= $max ) {
				return true;
			}
		}

		return false;
	}

	private static function count_orders( string $meta_key, string $value, int $since ): int {
		$statuses = array( 'pending', 'processing', 'on-hold', 'completed' );

		$result = wc_get_orders(
			array(
				'status'       => $statuses,
				'date_created' => '>' . $since,
				'limit'        => 1,
				'paginate'     => true,
				'return'       => 'ids',
				'meta_query'   => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Short time window, one row needed.
					array(
						'key'   => $meta_key,
						'value' => $value,
					),
				),
			)
		);

		return (int) $result->total;
	}

	/**
	 * The visitor's IP address, or '' when it cannot be trusted.
	 *
	 * By default only the connection's own address is used. Headers such as X-Forwarded-For can be set by anyone, so
	 * reading them would let a customer dodge a block or frame someone else's address. Behind a trusted proxy or CDN
	 * (where the connection address is the proxy's), the owner switches on "trust proxy headers". Private and reserved
	 * addresses are never used: behind a proxy they would be the same for every customer.
	 */
	public static function client_ip(): string {
		if ( Settings::get( 'trust_proxy_headers', false, 'fake-order' ) ) {
			$ip = (string) \WC_Geolocation::get_ip_address();
		} else {
			$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		}

		$ip = false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ? $ip : '';

		/**
		 * Lets a site decide how the visitor's IP is found (for example from a CDN's own header).
		 *
		 * @param string $ip A public IP address, or ''.
		 */
		return (string) apply_filters( 'stcp_client_ip', $ip );
	}
}
