<?php
/**
 * GET /dashboard/summary.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Dashboard;

use StoreCockpit\Rest\Controller;

defined( 'ABSPATH' ) || exit;

final class Rest extends Controller {

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/dashboard/summary',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'summary' ),
				'permission_callback' => array( $this, 'check_view_orders' ),
			)
		);
	}

	public function summary(): \WP_REST_Response {
		return rest_ensure_response( Summary::get() );
	}
}
