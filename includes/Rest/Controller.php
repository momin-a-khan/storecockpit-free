<?php
/**
 * Base REST controller: namespace, permission check and error format.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Rest;

use StoreCockpit\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

abstract class Controller {

	const NAMESPACE = 'storecockpit/v1';

	abstract public function register_routes(): void;

	/**
	 * Default permission check for every route: the panel capability (manage_woocommerce).
	 * Cookie requests are nonce-checked by WordPress itself (X-WP-Nonce).
	 *
	 * @return true|\WP_Error
	 */
	public function check_permission() {
		if ( Capabilities::can_manage() ) {
			return true;
		}

		return $this->error(
			'stcp_forbidden',
			__( 'You are not allowed to do this.', 'storecockpit' ),
			rest_authorization_required_code()
		);
	}

	/**
	 * For a route about one product: managing the store is not enough, the person must be allowed to edit that product.
	 *
	 * @return true|\WP_Error
	 */
	public function check_edit_product( \WP_REST_Request $request ) {
		return Capabilities::can_edit_product( (int) $request['id'] )
			? true
			: $this->error( 'stcp_forbidden', __( 'You are not allowed to edit this product.', 'storecockpit' ), rest_authorization_required_code() );
	}

	/**
	 * For a route that changes one order.
	 *
	 * @return true|\WP_Error
	 */
	public function check_edit_order( \WP_REST_Request $request ) {
		return Capabilities::can_edit_order( (int) $request['id'] )
			? true
			: $this->error( 'stcp_forbidden', __( 'You are not allowed to edit this order.', 'storecockpit' ), rest_authorization_required_code() );
	}

	/**
	 * For a route that shows one order.
	 *
	 * @return true|\WP_Error
	 */
	public function check_view_order( \WP_REST_Request $request ) {
		return Capabilities::can_view_order( (int) $request['id'] )
			? true
			: $this->error( 'stcp_forbidden', __( 'You are not allowed to see this order.', 'storecockpit' ), rest_authorization_required_code() );
	}

	/**
	 * For a route that lists orders.
	 *
	 * @return true|\WP_Error
	 */
	public function check_view_orders() {
		return Capabilities::can_view_orders()
			? true
			: $this->error( 'stcp_forbidden', __( 'You are not allowed to see orders.', 'storecockpit' ), rest_authorization_required_code() );
	}

	protected function error( string $code, string $message, int $status = 400 ): \WP_Error {
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
