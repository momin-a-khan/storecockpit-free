<?php
/**
 * GET /dashboard/summary.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Dashboard;

use StoreCockpit\Rest\Controller;
use StoreCockpit\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

final class Rest extends Controller {

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/dashboard/summary',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'summary' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);
	}

	public function summary(): \WP_REST_Response {
		$data = Summary::get();

		// Names, phones and totals of single orders only for people who may see orders (the counts stay for everyone
		// who manages the store).
		if ( ! Capabilities::can_view_orders() ) {
			$data['recent']      = array();
			$data['oldest_open'] = null;
		}

		return rest_ensure_response( $data );
	}
}
