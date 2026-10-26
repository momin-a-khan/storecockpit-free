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

use StoreCockpit\Settings;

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
		);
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
		Settings::update( self::SCOPE, self::defaults() );
	}

	/**
	 * What the panel may know: no secrets.
	 *
	 * @return array<string, mixed>
	 */
	public static function state(): array {
		$keys = self::keys();

		return array(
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
			'redirection' => 0, // Never follow a redirect: the keys are in the request headers.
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
