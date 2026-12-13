<?php
/**
 * The first-run welcome: the store's currency, and whether the welcome has been done (or skipped).
 *
 * GET /welcome, POST /welcome/store, POST /welcome/done. Only administrators: the currency belongs to WooCommerce's settings.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Rest;

defined( 'ABSPATH' ) || exit;

final class WelcomeController extends Controller {

	const DONE_OPTION = 'stcp_welcome_done';

	/**
	 * Whether the panel should open on the welcome: nobody has finished or skipped it yet, and this person may set the store up.
	 */
	public static function pending(): bool {
		return current_user_can( 'manage_options' ) && ! get_option( self::DONE_OPTION );
	}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/welcome',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'show' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/welcome/store',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save_store' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/welcome/done',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'finish' ),
				'permission_callback' => array( $this, 'check_admin' ),
				'args'                => array(
					'done' => array(
						'type'              => 'boolean',
						'required'          => true,
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);
	}

	/**
	 * @return true|\WP_Error
	 */
	public function check_admin() {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		return $this->error( 'stcp_forbidden', __( 'You are not allowed to do this.', 'storecockpit' ), rest_authorization_required_code() );
	}

	public function show(): \WP_REST_Response {
		return rest_ensure_response( $this->payload() );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_store( \WP_REST_Request $request ) {
		$body     = (array) $request->get_json_params();
		$currency = strtoupper( sanitize_text_field( (string) ( $body['currency'] ?? '' ) ) );

		if ( ! isset( get_woocommerce_currencies()[ $currency ] ) ) {
			return $this->error( 'stcp_invalid_currency', __( 'Choose a currency from the list.', 'storecockpit' ), 400 );
		}

		update_option( 'woocommerce_currency', $currency );

		return rest_ensure_response( $this->payload() );
	}

	public function finish( \WP_REST_Request $request ): \WP_REST_Response {
		if ( $request['done'] ) {
			update_option( self::DONE_OPTION, 1, false );
		} else {
			delete_option( self::DONE_OPTION );
		}

		return rest_ensure_response( $this->payload() );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function payload(): array {
		$list = array();

		foreach ( get_woocommerce_currencies() as $code => $name ) {
			$list[] = array(
				'value' => $code,
				'label' => $code . ' - ' . html_entity_decode( (string) $name, ENT_QUOTES, 'UTF-8' ) . ' (' . trim( html_entity_decode( get_woocommerce_currency_symbol( $code ), ENT_QUOTES, 'UTF-8' ), " \t\n\r\0\x0B\xC2\xA0" ) . ')',
			);
		}

		$country = (string) WC()->countries->get_base_country();
		$all     = WC()->countries->get_countries();

		return array(
			'done'       => (bool) get_option( self::DONE_OPTION ),
			'currency'   => (string) get_woocommerce_currency(),
			'currencies' => $list,
			'country'    => isset( $all[ $country ] ) ? html_entity_decode( (string) $all[ $country ], ENT_QUOTES, 'UTF-8' ) : $country,
		);
	}
}
