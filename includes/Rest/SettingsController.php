<?php
/**
 * GET/POST /settings/{scope}. Scope is 'general' or the id of an enabled module.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Rest;

use StoreCockpit\ModuleManager;
use StoreCockpit\Settings;

defined( 'ABSPATH' ) || exit;

final class SettingsController extends Controller {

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
			'/settings/(?P<scope>[a-z0-9_-]+)',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => $this->scope_args(),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => $this->scope_args() + array(
						'values' => array(
							'type'     => 'object',
							'required' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private function scope_args(): array {
		return array(
			'scope' => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_key',
			),
		);
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_settings( \WP_REST_Request $request ) {
		$scope = (string) $request['scope'];

		if ( ! $this->scope_exists( $scope ) ) {
			return $this->not_found();
		}

		return rest_ensure_response(
			array(
				'scope'    => $scope,
				'settings' => Settings::all( $scope ),
			)
		);
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_settings( \WP_REST_Request $request ) {
		$scope = (string) $request['scope'];

		if ( ! $this->scope_exists( $scope ) ) {
			return $this->not_found();
		}

		return rest_ensure_response(
			array(
				'scope'    => $scope,
				'settings' => Settings::update( $scope, (array) $request['values'] ),
			)
		);
	}

	private function scope_exists( string $scope ): bool {
		return Settings::GENERAL === $scope || $this->modules->is_enabled( $scope );
	}

	private function not_found(): \WP_Error {
		return $this->error( 'stcp_settings_not_found', __( 'These settings do not exist.', 'storecockpit' ), 404 );
	}
}
