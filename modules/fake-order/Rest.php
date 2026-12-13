<?php
/**
 * Blocklist routes: list, add, delete, and block/unblock from an order.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\FakeOrder;

use StoreCockpit\Rest\Controller;
use StoreCockpit\Support\Permissions;
use StoreCockpit\Support\Presenter;

defined( 'ABSPATH' ) || exit;

final class Rest extends Controller {

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/blocklist',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_entries' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'type'     => array(
							'type'    => 'string',
							'default' => 'all',
							'enum'    => array( 'all', 'phone', 'ip', 'email' ),
						),
						'search'   => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'page'     => array(
							'type'    => 'integer',
							'default' => 1,
							'minimum' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'default' => 20,
							'minimum' => 1,
							'maximum' => 50,
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'add_entry' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'type'   => array(
							'type'     => 'string',
							'required' => true,
							'enum'     => Blocklist::TYPES,
						),
						'value'  => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						),
						'reason' => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/blocklist/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete_entry' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/blocklist/order/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'block_from_order' ),
				'permission_callback' => array( $this, 'check_block_from_order' ),
				'args'                => array(
					'type'    => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array( 'phone', 'ip' ),
					),
					'blocked' => array(
						'type'              => 'boolean',
						'required'          => true,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);
	}

	/**
	 * Blocking changes the store-wide blocklist, so seeing the order is not enough: the person must be allowed to edit
	 * the order and to add to (or remove from) the blocklist.
	 *
	 * @return true|\WP_Error
	 */
	public function check_block_from_order( \WP_REST_Request $request ) {
		$allowed = $this->check_edit_order( $request );

		if ( true !== $allowed ) {
			return $allowed;
		}

		return Permissions::allows( $request['blocked'] ? 'blocklist_add' : 'blocklist_delete' )
			? true
			: $this->error( 'stcp_forbidden', __( 'You are not allowed to do this.', 'storecockpit' ), rest_authorization_required_code() );
	}

	public function list_entries( \WP_REST_Request $request ): \WP_REST_Response {
		$result = Blocklist::query( (string) $request['type'], (string) $request['search'], (int) $request['page'], (int) $request['per_page'] );
		$pages  = (int) ceil( $result['total'] / (int) $request['per_page'] );

		$response = rest_ensure_response(
			array(
				'items' => $result['items'],
				'total' => $result['total'],
				'pages' => $pages,
			)
		);
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) $pages );

		return $response;
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function add_entry( \WP_REST_Request $request ) {
		$id = Blocklist::add( (string) $request['type'], (string) $request['value'], (string) $request['reason'] );

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		return rest_ensure_response( array( 'id' => $id ) );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_entry( \WP_REST_Request $request ) {
		if ( ! Blocklist::remove( (int) $request['id'] ) ) {
			return $this->error( 'stcp_entry_not_found', __( 'This entry does not exist.', 'storecockpit' ), 404 );
		}

		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/**
	 * One-tap block (or unblock) of an order's phone number or IP. Returns the updated order detail.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function block_from_order( \WP_REST_Request $request ) {
		$order = wc_get_order( (int) $request['id'] );

		if ( ! $order instanceof \WC_Order ) {
			return $this->error( 'stcp_order_not_found', __( 'This order does not exist.', 'storecockpit' ), 404 );
		}

		$type  = (string) $request['type'];
		$value = Module::order_value( $order, $type );

		if ( '' === $value ) {
			return $this->error( 'stcp_no_value', __( 'This order has no value to block.', 'storecockpit' ), 400 );
		}

		if ( $request['blocked'] ) {
			if ( ! Blocklist::contains( $type, $value ) ) {
				$added = Blocklist::add(
					$type,
					$value,
					/* translators: %s: order number */
					sprintf( __( 'Blocked from order #%s', 'storecockpit' ), $order->get_order_number() )
				);
				if ( is_wp_error( $added ) ) {
					return $added;
				}
			}
		} else {
			Blocklist::remove_value( $type, $value );
		}

		return rest_ensure_response( Presenter::order_detail_for_panel( $order ) );
	}
}
