<?php
/**
 * Talking to Pathao Courier's merchant API and keeping its login. Pathao hands out a short-lived access token and a
 * refresh token for the client ID, client secret, e-mail and password; the password is used once and never saved,
 * the access token is renewed from the refresh token when it runs out.
 *
 * Settings live in the option `stcp_settings_pathao` (a scope that belongs to no module, so the panel's generic
 * settings route cannot read it). The panel only learns whether Pathao is connected and the last four characters of
 * the client ID.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Shipping;

use StoreCockpit\Couriers\Region;
use StoreCockpit\Settings;

defined( 'ABSPATH' ) || exit;

final class Pathao {

	const SCOPE   = 'pathao';
	const LIVE    = 'https://api-hermes.pathao.com/';
	const SANDBOX = 'https://courier-api-sandbox.pathao.com/';
	const STORES  = 'stcp_pa_stores';

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'client_id'     => '',
			'client_secret' => '',
			'access_token'  => '',
			'refresh_token' => '',
			'expires_at'    => 0,
			'store_id'      => '',
			'sandbox'       => '',
			'enabled'       => '',
		);
	}

	/**
	 * Is Pathao switched on (see CourierSwitch)?
	 */
	public static function enabled(): bool {
		return CourierSwitch::enabled( self::SCOPE, self::has_keys() );
	}

	public static function has_keys(): bool {
		$all = Settings::all( self::SCOPE );

		return '' !== (string) $all['client_id'] && '' !== (string) $all['client_secret'] && '' !== (string) $all['refresh_token'];
	}

	/**
	 * Is Pathao offered on this site? Same rule as Steadfast: Bangladesh stores, or a site that is already connected.
	 */
	public static function available(): bool {
		return self::has_keys() || Region::bangladesh();
	}

	public static function store_id(): string {
		return (string) Settings::get( 'store_id', '', self::SCOPE );
	}

	private static function base(): string {
		return 'yes' === (string) Settings::get( 'sandbox', '', self::SCOPE ) ? self::SANDBOX : self::LIVE;
	}

	/**
	 * Log in with the four values Pathao gives, keep the tokens (not the password), and pick the store when the
	 * account has only one.
	 *
	 * @return true|\WP_Error
	 */
	public static function connect( string $client_id, string $client_secret, string $username, string $password, bool $sandbox ) {
		$client_id     = trim( $client_id );
		$client_secret = trim( $client_secret );
		$username      = trim( $username );

		if ( '' === $client_id || '' === $client_secret || '' === $username || '' === $password ) {
			return new \WP_Error( 'stcp_pa_fields', __( 'Fill in the client ID, client secret, e-mail and password.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		$tokens = self::issue(
			array(
				'client_id'     => $client_id,
				'client_secret' => $client_secret,
				'username'      => $username,
				'password'      => $password,
				'grant_type'    => 'password',
			),
			$sandbox ? self::SANDBOX : self::LIVE
		);

		if ( is_wp_error( $tokens ) ) {
			return $tokens;
		}

		Settings::update(
			self::SCOPE,
			array_merge(
				self::defaults(),
				CourierSwitch::keep( self::SCOPE ),
				$tokens,
				array(
					'client_id'     => $client_id,
					'client_secret' => $client_secret,
					'sandbox'       => $sandbox ? 'yes' : '',
				)
			)
		);
		delete_transient( self::STORES );

		$stores = self::stores();
		if ( ! is_wp_error( $stores ) && 1 === count( $stores ) ) {
			Settings::update( self::SCOPE, array( 'store_id' => (string) $stores[0]['id'] ) );
		}

		return true;
	}

	public static function disconnect(): void {
		Settings::update( self::SCOPE, array_merge( self::defaults(), CourierSwitch::keep( self::SCOPE ) ) );
		delete_transient( self::STORES );
	}

	/**
	 * @return true|\WP_Error
	 */
	public static function choose_store( string $store_id ) {
		$stores = self::stores();

		if ( is_wp_error( $stores ) ) {
			return $stores;
		}
		foreach ( $stores as $store ) {
			if ( (string) $store['id'] === $store_id ) {
				Settings::update( self::SCOPE, array( 'store_id' => $store_id ) );

				return true;
			}
		}

		return new \WP_Error( 'stcp_pa_store', __( 'Pathao does not know that store.', 'storecockpit' ), array( 'status' => 400 ) );
	}

	/**
	 * What the panel may know: no secrets.
	 *
	 * @return array<string, mixed>
	 */
	public static function state(): array {
		$all       = Settings::all( self::SCOPE );
		$connected = self::has_keys();
		$stores    = $connected ? self::stores() : array();

		return array(
			'available' => self::available(),
			'enabled'   => self::enabled(),
			'connected' => $connected,
			'key_hint'  => $connected ? substr( (string) $all['client_id'], -4 ) : '',
			'sandbox'   => 'yes' === (string) $all['sandbox'],
			'store_id'  => (string) $all['store_id'],
			'stores'    => is_wp_error( $stores ) ? array() : $stores,
		);
	}

	/**
	 * The merchant's stores at Pathao (cached for five minutes).
	 *
	 * @return array<int, array{id: string, name: string}>|\WP_Error
	 */
	public static function stores() {
		$cached = get_transient( self::STORES );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$reply = self::request( 'GET', 'aladdin/api/v1/stores' );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}

		$rows   = isset( $reply['data']['data'] ) && is_array( $reply['data']['data'] ) ? $reply['data']['data'] : array();
		$stores = array();
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && isset( $row['store_id'] ) && is_scalar( $row['store_id'] ) ) {
				$stores[] = array(
					'id'   => (string) $row['store_id'],
					'name' => isset( $row['store_name'] ) && is_scalar( $row['store_name'] ) ? (string) $row['store_name'] : (string) $row['store_id'],
				);
			}
		}

		set_transient( self::STORES, $stores, 5 * MINUTE_IN_SECONDS );

		return $stores;
	}

	/**
	 * One request with the saved login. A refused token is renewed once and the request repeated.
	 *
	 * @param array<string, mixed>|null $body Data for POST.
	 * @return array<string, mixed>|\WP_Error The decoded reply.
	 */
	public static function request( string $method, string $path, ?array $body = null, bool $retry = true ) {
		$token = self::access_token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$args = array(
			'method'      => $method,
			'timeout'     => 20,
			'redirection' => 2,
			'headers'     => array(
				'Authorization' => 'Bearer ' . $token,
				'Accept'        => 'application/json',
				'Content-Type'  => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( self::base() . ltrim( $path, '/' ), $args );
		if ( is_wp_error( $response ) ) {
			return self::network_error( $response );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( 401 === $code && $retry ) {
			Settings::update( self::SCOPE, array( 'expires_at' => 0 ) );

			return self::request( $method, $path, $body, false );
		}

		return self::answer( $code, $data );
	}

	/**
	 * @return string|\WP_Error A token that has not run out.
	 */
	private static function access_token() {
		$all = Settings::all( self::SCOPE );

		if ( '' === (string) $all['refresh_token'] ) {
			return new \WP_Error( 'stcp_pa_keys', __( 'Pathao is not connected yet.', 'storecockpit' ), array( 'status' => 409 ) );
		}
		if ( '' !== (string) $all['access_token'] && (int) $all['expires_at'] > time() + 60 ) {
			return (string) $all['access_token'];
		}

		$tokens = self::issue(
			array(
				'client_id'     => (string) $all['client_id'],
				'client_secret' => (string) $all['client_secret'],
				'refresh_token' => (string) $all['refresh_token'],
				'grant_type'    => 'refresh_token',
			),
			self::base()
		);

		if ( is_wp_error( $tokens ) ) {
			return new \WP_Error( 'stcp_pa_session', __( 'Pathao asked to log in again. Disconnect Pathao and connect it once more.', 'storecockpit' ), array( 'status' => 409 ) );
		}

		Settings::update( self::SCOPE, $tokens );

		return (string) $tokens['access_token'];
	}

	/**
	 * Ask Pathao for tokens.
	 *
	 * @param array<string, string> $body Login or refresh values.
	 * @return array{access_token: string, refresh_token: string, expires_at: int}|\WP_Error
	 */
	private static function issue( array $body, string $base ) {
		$response = wp_remote_post(
			$base . 'aladdin/api/v1/issue-token',
			array(
				'timeout' => 20,
				'headers' => array(
					'Accept'       => 'application/json',
					'Content-Type' => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return self::network_error( $response );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( 400 === $code || 401 === $code ) {
			return new \WP_Error( 'stcp_pa_refused', __( 'Pathao did not accept these details. Check the client ID, client secret, e-mail and password (and the test mode box).', 'storecockpit' ), array( 'status' => 400 ) );
		}

		$data = self::answer( $code, $data );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['access_token'] ) || empty( $data['refresh_token'] ) || ! is_scalar( $data['access_token'] ) || ! is_scalar( $data['refresh_token'] ) ) {
			return self::reply_error();
		}

		$lifetime = isset( $data['expires_in'] ) && is_numeric( $data['expires_in'] ) ? (int) $data['expires_in'] : DAY_IN_SECONDS;

		return array(
			'access_token'  => (string) $data['access_token'],
			'refresh_token' => (string) $data['refresh_token'],
			'expires_at'    => time() + max( 300, $lifetime ),
		);
	}

	/**
	 * Turn a reply into data or an error that says what happened in plain words.
	 *
	 * @param mixed $data Decoded body.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function answer( int $code, $data ) {
		if ( 401 === $code || 403 === $code ) {
			return new \WP_Error( 'stcp_pa_refused', __( 'Pathao did not accept the saved login. Disconnect Pathao and connect it once more.', 'storecockpit' ), array( 'status' => 409 ) );
		}
		if ( 422 === $code || 400 === $code ) {
			return new \WP_Error( 'stcp_pa_invalid', self::message( $data ), array( 'status' => 400 ) );
		}
		if ( $code < 200 || $code > 299 ) {
			return new \WP_Error( 'stcp_pa_http', __( 'Pathao is not answering properly right now. Please try again in a moment.', 'storecockpit' ), array( 'status' => 502 ) );
		}
		if ( ! is_array( $data ) ) {
			return self::reply_error();
		}

		return $data;
	}

	/**
	 * The first complaint in a Pathao "422" reply: {"message": "...", "errors": {"field": ["message", …]}}.
	 *
	 * @param mixed $data Decoded body.
	 */
	private static function message( $data ): string {
		if ( is_array( $data ) ) {
			if ( isset( $data['errors'] ) && is_array( $data['errors'] ) ) {
				foreach ( $data['errors'] as $messages ) {
					foreach ( (array) $messages as $message ) {
						if ( is_string( $message ) && '' !== $message ) {
							return sprintf( /* translators: %s: Pathao's own message */ __( 'Pathao did not take the parcel: %s', 'storecockpit' ), $message );
						}
					}
				}
			}
			if ( isset( $data['message'] ) && is_string( $data['message'] ) && '' !== $data['message'] ) {
				return sprintf( /* translators: %s: Pathao's own message */ __( 'Pathao did not take the parcel: %s', 'storecockpit' ), $data['message'] );
			}
		}

		return __( 'Pathao did not take the parcel and gave no reason.', 'storecockpit' );
	}

	private static function network_error( \WP_Error $error ): \WP_Error {
		return new \WP_Error(
			'stcp_pa_network',
			sprintf(
				/* translators: %s: the technical reason, e.g. "cURL error 28: Operation timed out" */
				__( 'Could not reach Pathao: %s', 'storecockpit' ),
				$error->get_error_message()
			),
			array( 'status' => 502 )
		);
	}

	public static function reply_error(): \WP_Error {
		return new \WP_Error( 'stcp_pa_reply', __( 'Pathao sent a reply this plugin does not understand. Please try again in a moment.', 'storecockpit' ), array( 'status' => 502 ) );
	}
}
