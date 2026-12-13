<?php
/**
 * Talking to Steadfast Courier's merchant API (https://portal.packzy.com/api/v1/) and keeping its keys.
 *
 * The keys live in the option `stcp_settings_steadfast`. That settings scope belongs to no module, so the panel's
 * generic settings route can never read it; the panel only ever learns whether keys are saved and the last four
 * characters of the API key. The secret key is never sent to the browser.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Shipping;

use StoreCockpit\Couriers\Region;
use StoreCockpit\Settings;
use StoreCockpit\Support\Format;

defined( 'ABSPATH' ) || exit;

final class Steadfast {

	const SCOPE = 'steadfast';
	const BASE  = 'https://portal.packzy.com/api/v1/';

	/**
	 * Defaults of the settings scope (see Module::boot()).
	 *
	 * @return array<string, string>
	 */
	public static function defaults(): array {
		return array(
			'api_key'       => '',
			'secret_key'    => '',
			'webhook_token' => '',
			'enabled'       => '',
		);
	}

	/**
	 * Is Steadfast switched on (see CourierSwitch)?
	 */
	public static function enabled(): bool {
		return CourierSwitch::enabled( self::SCOPE, self::has_keys() );
	}

	/**
	 * @return array{api_key: string, secret_key: string}
	 */
	public static function keys(): array {
		$all = Settings::all( self::SCOPE );

		return array(
			'api_key'    => trim( (string) $all['api_key'] ),
			'secret_key' => trim( (string) $all['secret_key'] ),
		);
	}

	public static function has_keys(): bool {
		$keys = self::keys();

		return '' !== $keys['api_key'] && '' !== $keys['secret_key'];
	}

	/**
	 * Is Steadfast offered on this site? It works in Bangladesh only, so: for a store based there (or when the owner
	 * chose to show it), and always when keys are already saved, so nobody who set it up loses it.
	 */
	public static function available(): bool {
		return self::has_keys() || Region::bangladesh();
	}

	/**
	 * Check the keys with a balance request and, only if Steadfast accepts them, save them.
	 *
	 * @return float|\WP_Error The account balance.
	 */
	public static function connect( string $api_key, string $secret_key ) {
		$keys    = array(
			'api_key'    => trim( $api_key ),
			'secret_key' => trim( $secret_key ),
		);
		$balance = self::balance( $keys );

		if ( is_wp_error( $balance ) ) {
			return $balance;
		}

		$token = (string) Settings::get( 'webhook_token', '', self::SCOPE );
		if ( '' === $token ) {
			$token = wp_generate_password( 40, false, false );
		}

		Settings::update(
			self::SCOPE,
			array(
				'api_key'       => $keys['api_key'],
				'secret_key'    => $keys['secret_key'],
				'webhook_token' => $token,
			)
		);

		return $balance;
	}

	public static function disconnect(): void {
		Settings::update( self::SCOPE, array_merge( self::defaults(), CourierSwitch::keep( self::SCOPE ) ) );
	}

	/**
	 * What the panel may know: no secrets.
	 *
	 * @return array<string, mixed>
	 */
	public static function state(): array {
		$keys = self::keys();

		return array(
			'available'     => self::available(),
			'enabled'       => self::enabled(),
			'country'       => Region::store_country_name(),
			'connected'     => self::has_keys(),
			'key_hint'      => self::has_keys() ? substr( $keys['api_key'], -4 ) : '',
			'webhook_url'   => esc_url_raw( rest_url( 'storecockpit/v1/webhooks/steadfast' ) ),
			'webhook_token' => self::has_keys() ? (string) Settings::get( 'webhook_token', '', self::SCOPE ) : '',
		);
	}

	/**
	 * @param array{api_key: string, secret_key: string}|null $keys Keys to use; the saved ones when null.
	 * @return float|\WP_Error
	 */
	public static function balance( ?array $keys = null ) {
		$reply = self::request( 'GET', 'get_balance', null, $keys );

		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		if ( ! isset( $reply['current_balance'] ) || ! is_numeric( $reply['current_balance'] ) ) {
			return self::reply_error();
		}

		return (float) $reply['current_balance'];
	}

	/**
	 * The figures of Steadfast's Stats page for the parcels booked between two days (`GET /stats`): how many ended up
	 * delivered, with the rider, or cancelled, and the cash on delivery in each. Parcels still in review or on hold are
	 * not in Steadfast's total.
	 *
	 * @param string $from First day, Y-m-d ('' for Steadfast's default of 30 days ago).
	 * @param string $to   Last day, Y-m-d ('' for today).
	 * @return array<string, mixed>|\WP_Error See read_stats().
	 */
	public static function stats( string $from = '', string $to = '' ) {
		$query = array_filter(
			array(
				'from' => $from,
				'to'   => $to,
			)
		);
		$reply = self::request( 'GET', 'stats' . ( $query ? '?' . http_build_query( $query ) : '' ) );

		return is_wp_error( $reply ) ? $reply : self::read_stats( $reply );
	}

	/**
	 * Steadfast's five outcomes folded into the three of its dashboard card: Delivered (delivered and partly delivered,
	 * which is also how Steadfast counts its own success rate), Pending / In Review (still with the rider, or delivered
	 * and waiting for Steadfast's approval) and Cancelled.
	 *
	 * @param array<string, mixed> $reply Decoded `/stats` reply.
	 * @return array<string, mixed>|\WP_Error total, from, to, success_rate, cancel_rate, groups (key => count, cod).
	 */
	public static function read_stats( array $reply ) {
		if ( ! isset( $reply['total'] ) || ! is_array( $reply['total'] ) || ! isset( $reply['total']['count'] ) || ! is_numeric( $reply['total']['count'] ) ) {
			return self::reply_error();
		}

		$part  = static function ( string ...$names ) use ( $reply ): array {
			$count = 0;
			$cod   = 0.0;
			foreach ( $names as $name ) {
				if ( isset( $reply[ $name ] ) && is_array( $reply[ $name ] ) ) {
					$count += isset( $reply[ $name ]['count'] ) && is_numeric( $reply[ $name ]['count'] ) ? max( 0, (int) $reply[ $name ]['count'] ) : 0;
					$cod   += isset( $reply[ $name ]['cod_amount'] ) && is_numeric( $reply[ $name ]['cod_amount'] ) ? (float) $reply[ $name ]['cod_amount'] : 0.0;
				}
			}

			return array(
				'count' => $count,
				'cod'   => $cod,
			);
		};
		$rate  = static fn( string $name ): ?int => isset( $reply[ $name ] ) && is_numeric( $reply[ $name ] ) ? max( 0, min( 100, (int) round( (float) $reply[ $name ] ) ) ) : null;
		$total = max( 0, (int) $reply['total']['count'] );

		return array(
			'total'        => $total,
			'cod_total'    => isset( $reply['total']['cod_amount'] ) && is_numeric( $reply['total']['cod_amount'] ) ? (float) $reply['total']['cod_amount'] : 0.0,
			'from'         => isset( $reply['from'] ) && is_scalar( $reply['from'] ) ? sanitize_text_field( (string) $reply['from'] ) : '',
			'to'           => isset( $reply['to'] ) && is_scalar( $reply['to'] ) ? sanitize_text_field( (string) $reply['to'] ) : '',
			'success_rate' => $rate( 'success_rate' ),
			'cancel_rate'  => $rate( 'cancel_rate' ),
			'delivered'    => $part( 'delivered', 'partial' ),
			'pending'      => $part( 'pending', 'approval' ),
			'cancelled'    => $part( 'cancelled' ),
		);
	}

	/**
	 * What the panel draws for read_stats(): the card's total and bars (the three tones of the order screen's card) and
	 * a few plain rows.
	 *
	 * @param array<string, mixed> $stats What read_stats() returned.
	 * @return array<string, mixed>
	 */
	public static function card( array $stats ): array {
		$total = (int) $stats['total'];
		$share = static fn( int $n ): int => $total > 0 ? (int) round( 100 * $n / $total ) : 0;
		$rows  = array();

		if ( null !== $stats['success_rate'] ) {
			$rows[] = array(
				'label' => __( 'Success rate', 'storecockpit' ),
				'value' => $stats['success_rate'] . '%',
			);
		}
		if ( null !== $stats['cancel_rate'] ) {
			$rows[] = array(
				'label' => __( 'Cancel rate', 'storecockpit' ),
				'value' => $stats['cancel_rate'] . '%',
			);
		}
		$rows[] = array(
			'label' => __( 'Cash on delivery: delivered', 'storecockpit' ),
			'value' => Format::money( $stats['delivered']['cod'] ),
		);
		$rows[] = array(
			'label' => __( 'Cash on delivery: cancelled', 'storecockpit' ),
			'value' => Format::money( $stats['cancelled']['cod'] ),
		);

		return array(
			'title'       => __( 'Steadfast Analytics', 'storecockpit' ),
			'total'       => $total,
			'total_label' => __( 'Total booked orders', 'storecockpit' ),
			'from'        => $stats['from'],
			'to'          => $stats['to'],
			'items'       => array(
				array(
					'label'   => __( 'Delivered', 'storecockpit' ),
					'count'   => $stats['delivered']['count'],
					'percent' => $share( $stats['delivered']['count'] ),
					'tone'    => 'success',
				),
				array(
					'label'   => __( 'Pending / In Review', 'storecockpit' ),
					'count'   => $stats['pending']['count'],
					'percent' => $share( $stats['pending']['count'] ),
					'tone'    => 'warning',
				),
				array(
					'label'   => __( 'Cancelled', 'storecockpit' ),
					'count'   => $stats['cancelled']['count'],
					'percent' => $share( $stats['cancelled']['count'] ),
					'tone'    => 'danger',
				),
			),
			'rows'        => $rows,
		);
	}

	/**
	 * One request. Returns the decoded reply, or a WP_Error that already says what happened in plain words.
	 *
	 * @param string                                          $method GET or POST.
	 * @param string                                          $path   Path under the API base.
	 * @param array<string, mixed>|null                       $body   Data for POST.
	 * @param array{api_key: string, secret_key: string}|null $keys   Keys; the saved ones when null.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function request( string $method, string $path, ?array $body = null, ?array $keys = null ) {
		$keys = $keys ? $keys : self::keys();

		if ( '' === $keys['api_key'] || '' === $keys['secret_key'] ) {
			return new \WP_Error( 'stcp_sf_keys', __( 'Enter both the API key and the secret key.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		$args = array(
			'method'      => $method,
			'timeout'     => 20,
			'redirection' => 2,
			'headers'     => array(
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
				'Api-Key'      => $keys['api_key'],
				'Secret-Key'   => $keys['secret_key'],
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( self::BASE . ltrim( $path, '/' ), $args );

		if ( is_wp_error( $response ) ) {
			return new \WP_Error(
				'stcp_sf_network',
				sprintf(
					/* translators: %s: the technical reason, e.g. "cURL error 28: Operation timed out" */
					__( 'Could not reach Steadfast: %s', 'storecockpit' ),
					$response->get_error_message()
				),
				array( 'status' => 502 )
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( in_array( $code, array( 401, 403 ), true ) || ( is_array( $data ) && isset( $data['status'] ) && in_array( (int) $data['status'], array( 401, 403 ), true ) ) ) {
			return new \WP_Error( 'stcp_sf_keys_refused', __( 'Steadfast did not accept the keys. Check them in your Steadfast account.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		if ( ! is_array( $data ) ) {
			return self::reply_error();
		}

		return $data;
	}

	public static function reply_error(): \WP_Error {
		return new \WP_Error( 'stcp_sf_reply', __( 'Steadfast sent a reply this plugin does not understand. Please try again in a moment.', 'storecockpit' ), array( 'status' => 502 ) );
	}
}
