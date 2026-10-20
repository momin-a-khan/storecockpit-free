<?php
/**
 * Delivery charge settings, one-tap zone setup, and courier booking on orders.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Shipping;

use StoreCockpit\Rest\Controller;
use StoreCockpit\Support\Format;
use StoreCockpit\Support\Presenter;

defined( 'ABSPATH' ) || exit;

final class Rest extends Controller {

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/shipping/rates',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_rates' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_rates' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/shipping/regions',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_regions' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/shipping/zones',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_zones' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'add_zone' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/shipping/zones/order',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'order_zones' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/shipping/zones/(?P<id>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'change_zone' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'remove_zone' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/shipping/places',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'find_places' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/shipping/setup',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'setup_zone' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/shipping/steadfast',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'steadfast_state' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'steadfast_connect' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'steadfast_disconnect' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/shipping/steadfast/balance',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'steadfast_balance' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		// Steadfast calls this one itself, so it cannot use a login: it is guarded by a secret token instead.
		register_rest_route(
			self::NAMESPACE,
			'/webhooks/steadfast',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'steadfast_webhook' ),
				'permission_callback' => '__return_true', // The token is checked inside, see steadfast_webhook().
			)
		);

		foreach ( array( 'book', 'track', 'cancel' ) as $action ) {
			register_rest_route(
				self::NAMESPACE,
				'/orders/(?P<id>\d+)/courier/' . $action,
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'courier_' . $action ),
					'permission_callback' => array( $this, 'check_permission' ),
				)
			);
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	private function payload(): array {
		$rates     = Rates::get();
		$countries = array();
		foreach ( Rates::countries() as $code => $name ) {
			$countries[] = array(
				'code' => $code,
				'name' => html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ),
			);
		}

		return array(
			'configured' => Rates::is_configured(),
			'rates'      => $rates,
			'currency'   => (string) preg_replace( '/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) ),
			'country'    => array(
				'code' => $rates['country'],
				'name' => Rates::country_name( $rates['country'] ),
			),
			'countries'  => $countries,
			'districts'  => self::region_list( $rates['country'] ),
			'zones'      => ShippingZones::status(),
			'zone_list'  => ShippingZones::all(),
			'wc_url'     => admin_url( 'admin.php?page=wc-settings&tab=shipping' ),
		);
	}

	/**
	 * @return array<int, array{code: string, name: string}>
	 */
	private static function region_list( string $country ): array {
		$list = array();
		foreach ( Rates::regions( $country ) as $code => $name ) {
			$list[] = array(
				'code' => $code,
				'name' => html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ),
			);
		}

		return $list;
	}

	/**
	 * The regions of one country, for when the person picks another country before saving.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_regions( \WP_REST_Request $request ) {
		$country = sanitize_text_field( (string) $request['country'] );

		if ( ! isset( Rates::countries()[ $country ] ) ) {
			return $this->error( 'stcp_invalid_rates', __( 'Choose a country you ship to.', 'storecockpit' ), 400 );
		}

		return rest_ensure_response( array( 'regions' => self::region_list( $country ) ) );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function change_zone( \WP_REST_Request $request ) {
		$changed = ShippingZones::update( (int) $request['id'], (array) $request->get_json_params() );

		return is_wp_error( $changed ) ? $changed : $this->zone_reply( $changed );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function order_zones( \WP_REST_Request $request ) {
		$body = (array) $request->get_json_params();
		$done = ShippingZones::reorder( (array) ( $body['ids'] ?? array() ) );

		return is_wp_error( $done ) ? $done : $this->zone_reply( array() );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function remove_zone( \WP_REST_Request $request ) {
		$done = ShippingZones::delete( (int) $request['id'] );

		return is_wp_error( $done ) ? $done : $this->zone_reply( array() );
	}

	/**
	 * @param array<string, mixed> $extra What the change itself reports.
	 */
	private function zone_reply( array $extra ): \WP_REST_Response {
		return rest_ensure_response(
			array_merge(
				$extra,
				array(
					'zones' => ShippingZones::all(),
					'rates' => $this->payload(),
				)
			)
		);
	}

	public function find_places( \WP_REST_Request $request ): \WP_REST_Response {
		return rest_ensure_response( array( 'places' => ShippingZones::places( (string) $request['q'] ) ) );
	}

	public function list_zones(): \WP_REST_Response {
		return rest_ensure_response( array( 'zones' => ShippingZones::all() ) );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function add_zone( \WP_REST_Request $request ) {
		$body    = (array) $request->get_json_params();
		$created = ShippingZones::create(
			(string) ( $body['name'] ?? '' ),
			(array) ( $body['places'] ?? array() ),
			(array) ( $body['postcodes'] ?? array() ),
			! empty( $body['delivery'] )
		);

		if ( is_wp_error( $created ) ) {
			return $created;
		}

		return $this->zone_reply( $created );
	}

	public function get_rates(): \WP_REST_Response {
		return rest_ensure_response( $this->payload() );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_rates( \WP_REST_Request $request ) {
		$saved = Rates::save( (array) $request->get_json_params() );

		return is_wp_error( $saved ) ? $saved : rest_ensure_response( $this->payload() );
	}

	public function setup_zone(): \WP_REST_Response {
		$done = ShippingZones::setup();

		return rest_ensure_response( array_merge( $this->payload(), array( 'setup' => $done ) ) );
	}

	/**
	 * @return \WC_Order|\WP_Error
	 */
	private function order( \WP_REST_Request $request ) {
		$order = wc_get_order( (int) $request['id'] );

		return $order instanceof \WC_Order ? $order : $this->error( 'stcp_order_not_found', __( 'This order does not exist.', 'storecockpit' ), 404 );
	}

	/**
	 * @param true|\WP_Error $result Outcome of a courier action.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function respond( $result, \WC_Order $order ) {
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( Presenter::order_detail_for_panel( $order ) );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function courier_book( \WP_REST_Request $request ) {
		$order = $this->order( $request );
		if ( is_wp_error( $order ) ) {
			return $order;
		}

		$body  = (array) $request->get_json_params();
		$input = isset( $body['input'] ) && is_array( $body['input'] ) ? array_map( 'strval', array_filter( $body['input'], 'is_scalar' ) ) : array();

		return $this->respond( CourierService::book( $order, sanitize_key( (string) ( $body['courier'] ?? '' ) ), $input ), $order );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function courier_track( \WP_REST_Request $request ) {
		$order = $this->order( $request );

		return is_wp_error( $order ) ? $order : $this->respond( CourierService::track( $order ), $order );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function courier_cancel( \WP_REST_Request $request ) {
		$order = $this->order( $request );

		return is_wp_error( $order ) ? $order : $this->respond( CourierService::cancel( $order ), $order );
	}

	/**
	 * @return \WP_REST_Response
	 */
	public function steadfast_state() {
		return rest_ensure_response( Steadfast::state() );
	}

	/**
	 * Save the keys, but only after Steadfast has accepted them.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function steadfast_connect( \WP_REST_Request $request ) {
		$body    = (array) $request->get_json_params();
		$balance = Steadfast::connect( (string) ( $body['api_key'] ?? '' ), (string) ( $body['secret_key'] ?? '' ) );

		if ( is_wp_error( $balance ) ) {
			return $balance;
		}

		return rest_ensure_response( array_merge( Steadfast::state(), array( 'balance' => Format::money( $balance ) ) ) );
	}

	/**
	 * @return \WP_REST_Response
	 */
	public function steadfast_disconnect() {
		Steadfast::disconnect();

		return rest_ensure_response( Steadfast::state() );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function steadfast_balance() {
		if ( ! Steadfast::has_keys() ) {
			return $this->error( 'stcp_sf_not_connected', __( 'Steadfast is not connected yet.', 'storecockpit' ), 409 );
		}

		$balance = Steadfast::balance();

		return is_wp_error( $balance ) ? $balance : rest_ensure_response( array( 'balance' => Format::money( $balance ) ) );
	}

	/**
	 * A status message from Steadfast. The token comes as "Authorization: Bearer …" (or ?token=… for hosts that strip
	 * that header) and is compared in constant time; without a saved token nothing is accepted.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function steadfast_webhook( \WP_REST_Request $request ) {
		$saved = (string) \StoreCockpit\Settings::get( 'webhook_token', '', Steadfast::SCOPE );
		$given = '';

		if ( preg_match( '/^Bearer\s+(.+)$/i', (string) $request->get_header( 'authorization' ), $match ) ) {
			$given = trim( $match[1] );
		} elseif ( is_scalar( $request->get_param( 'token' ) ) ) {
			$given = (string) $request->get_param( 'token' );
		}

		if ( '' === $saved || '' === $given || ! hash_equals( $saved, $given ) ) {
			return $this->error( 'stcp_sf_webhook_denied', __( 'Not allowed.', 'storecockpit' ), 401 );
		}

		$params = (array) $request->get_json_params();
		$params = $params ? $params : (array) $request->get_body_params();
		$cid    = isset( $params['consignment_id'] ) && is_scalar( $params['consignment_id'] ) ? sanitize_text_field( (string) $params['consignment_id'] ) : '';
		$status = isset( $params['status'] ) && is_scalar( $params['status'] ) ? sanitize_key( (string) $params['status'] ) : '';
		$order  = Booking::find( 'steadfast', $cid );

		if ( null !== $order && '' !== $status ) {
			SteadfastCourier::apply_status( $order, $status );
		}

		return rest_ensure_response(
			array(
				'status'  => 'success',
				'message' => 'Webhook received successfully.',
			)
		);
	}
}
