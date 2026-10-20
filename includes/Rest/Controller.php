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

	protected function error( string $code, string $message, int $status = 400 ): \WP_Error {
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
