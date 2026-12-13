<?php
/**
 * GET /modules and POST /modules/{id}.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Rest;

use StoreCockpit\ModuleManager;

defined( 'ABSPATH' ) || exit;

final class ModulesController extends Controller {

	/**
	 * @var ModuleManager
	 */
	private $modules;

	public function __construct( ModuleManager $modules ) {
		$this->modules = $modules;
	}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/modules',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_modules' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/modules/(?P<id>[a-z0-9-]+)',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'toggle_module' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'id'      => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
					),
					'enabled' => array(
						'type'              => 'boolean',
						'required'          => true,
						'validate_callback' => 'rest_validate_request_arg', // Only a real on/off value is accepted, so a typo cannot count as on.
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);
	}

	public function list_modules(): \WP_REST_Response {
		return rest_ensure_response( array( 'modules' => $this->modules->describe() ) );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function toggle_module( \WP_REST_Request $request ) {
		$result = $this->modules->set_enabled( (string) $request['id'], (bool) $request['enabled'] );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->list_modules();
	}
}
