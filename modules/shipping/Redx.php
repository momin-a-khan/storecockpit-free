<?php
/**
 * Talking to RedX's open API and keeping its token. RedX gives a merchant one API access token; it is sent in the
 * `API-ACCESS-TOKEN` header as "Bearer <token>".
 *
 * The token lives in the option `stcp_settings_redx` (a scope that belongs to no module). The panel only learns
 * whether a token is saved and its last four characters.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Shipping;

use StoreCockpit\Couriers\Region;
use StoreCockpit\Settings;

defined( 'ABSPATH' ) || exit;

final class Redx {

	const SCOPE = 'redx';
	const BASE  = 'https://openapi.redx.com.bd/v1.0.0-beta/';

	/**
	 * @return array<string, string>
	 */
	public static function defaults(): array {
		return array(
			'token'   => '',
			'enabled' => '',
		);
	}

	public static function token(): string {
		return trim( (string) Settings::get( 'token', '', self::SCOPE ) );
	}

	/**
	 * Is RedX switched on (see CourierSwitch)?
	 */
	public static function enabled(): bool {
		return CourierSwitch::enabled( self::SCOPE, self::has_keys() );
	}

	public static function has_keys(): bool {
		return '' !== self::token();
	}

	/**
	 * Is RedX offered on this site? Same rule as Steadfast: Bangladesh stores, or a site that already has a token.
	 */
	public static function available(): bool {
		return self::has_keys() || Region::bangladesh();
	}

	/**
	 * Test the token with a harmless request and save it. RedX refusing the token stops the save; an answer we do not
	 * recognise saves it with a note, because the real test is the first parcel.
	 *
	 * @return array{tested: bool}|\WP_Error
	 */
	public static function connect( string $token ) {
		$token = trim( $token );

		if ( '' === $token ) {
			return new \WP_Error( 'stcp_rx_token', __( 'Enter the RedX API access token.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		$reply = self::send( 'GET', 'areas', null, $token );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}

		$tested = 200 === $reply['code'];
		Settings::update( self::SCOPE, array( 'token' => $token ) );

		return array( 'tested' => $tested );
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
		return array(
			'available' => self::available(),
			'enabled'   => self::enabled(),
			'connected' => self::has_keys(),
			'key_hint'  => self::has_keys() ? substr( self::token(), -4 ) : '',
		);
	}

	/**
	 * One request with the saved token. Returns the decoded reply, or a WP_Error that says what happened.
	 *
	 * @param array<string, mixed>|null $body Data for POST.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function request( string $method, string $path, ?array $body = null ) {
		$reply = self::send( $method, $path, $body, self::token() );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}

		if ( $reply['code'] < 200 || $reply['code'] > 299 ) {
			return new \WP_Error( 'stcp_rx_http', self::message( $reply['data'] ), array( 'status' => 502 ) );
		}
		if ( ! is_array( $reply['data'] ) ) {
			return self::reply_error();
		}

		return $reply['data'];
	}

	/**
	 * @param array<string, mixed>|null $body Data for POST.
	 * @return array{code: int, data: mixed}|\WP_Error Status and decoded body; a refused token is already an error.
	 */
	private static function send( string $method, string $path, ?array $body, string $token ) {
		if ( '' === $token ) {
			return new \WP_Error( 'stcp_rx_keys', __( 'RedX is not connected yet.', 'storecockpit' ), array( 'status' => 409 ) );
		}

		$args = array(
			'method'      => $method,
			'timeout'     => 20,
			'redirection' => 2,
			'headers'     => array(
				'Content-Type'     => 'application/json',
				'Accept'           => 'application/json',
				'API-ACCESS-TOKEN' => 'Bearer ' . $token,
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( self::BASE . ltrim( $path, '/' ), $args );

		if ( is_wp_error( $response ) ) {
			return new \WP_Error(
				'stcp_rx_network',
				sprintf(
					/* translators: %s: the technical reason, e.g. "cURL error 28: Operation timed out" */
					__( 'Could not reach RedX: %s', 'storecockpit' ),
					$response->get_error_message()
				),
				array( 'status' => 502 )
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( in_array( $code, array( 401, 403 ), true ) ) {
			return new \WP_Error( 'stcp_rx_refused', __( 'RedX did not accept the token. Check it in your RedX merchant account.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		return array(
			'code' => $code,
			'data' => json_decode( (string) wp_remote_retrieve_body( $response ), true ),
		);
	}

	/**
	 * RedX's own complaint, when it sent one.
	 *
	 * @param mixed $data Decoded body.
	 */
	private static function message( $data ): string {
		if ( is_array( $data ) ) {
			foreach ( array( 'message', 'error', 'errors' ) as $key ) {
				if ( isset( $data[ $key ] ) && is_string( $data[ $key ] ) && '' !== $data[ $key ] ) {
					return sprintf( /* translators: %s: RedX's own message */ __( 'RedX did not take the parcel: %s', 'storecockpit' ), $data[ $key ] );
				}
			}
		}

		return __( 'RedX did not take the parcel and gave no reason.', 'storecockpit' );
	}

	public static function reply_error(): \WP_Error {
		return new \WP_Error( 'stcp_rx_reply', __( 'RedX sent a reply this plugin does not understand. Please try again in a moment.', 'storecockpit' ), array( 'status' => 502 ) );
	}
}
