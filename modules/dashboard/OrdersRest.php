<?php
/**
 * Orders: list, detail, change status, add note. CRUD API only (works with HPOS on or off).
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Dashboard;

use StoreCockpit\Rest\Controller;
use StoreCockpit\Support\Presenter;

defined( 'ABSPATH' ) || exit;

final class OrdersRest extends Controller {

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/orders',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_orders' ),
				'permission_callback' => array( $this, 'check_view_orders' ),
				'args'                => array(
					'status'   => array(
						'type'              => 'string',
						'default'           => 'all',
						'sanitize_callback' => 'sanitize_key',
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
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/orders/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_order' ),
				'permission_callback' => array( $this, 'check_view_order' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/orders/(?P<id>\d+)/status',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'change_status' ),
				'permission_callback' => array( $this, 'check_edit_order' ),
				'args'                => array(
					'status' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/orders/(?P<id>\d+)/notes',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'add_note' ),
				'permission_callback' => array( $this, 'check_edit_order' ),
				'args'                => array(
					'note'          => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'customer_note' => array(
						'type'              => 'boolean',
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function list_orders( \WP_REST_Request $request ) {
		$status   = (string) $request['status'];
		$per_page = (int) $request['per_page'];
		$valid    = array_keys( Presenter::order_statuses() );
		$args     = array(
			'limit'    => $per_page,
			'page'     => (int) $request['page'],
			'orderby'  => 'date',
			'order'    => 'DESC',
			'paginate' => true,
			'return'   => 'objects',
		);

		if ( 'open' === $status ) {
			$args['status'] = Summary::OPEN_STATUSES;
		} elseif ( in_array( $status, $valid, true ) ) {
			$args['status'] = array( $status );
		} elseif ( 'all' === $status ) {
			$args['status'] = $valid;
		} else {
			return $this->error( 'stcp_invalid_status', __( 'Unknown order status.', 'storecockpit' ), 400 );
		}

		if ( '' !== (string) $request['search'] ) {
			$args['s'] = (string) $request['search'];
		}

		$result = wc_get_orders( $args );
		$orders = array();

		foreach ( $result->orders as $order ) {
			if ( $order instanceof \WC_Order ) {
				$orders[] = Presenter::order_summary( $order );
			}
		}

		$response = rest_ensure_response(
			array(
				'orders'   => $orders,
				'total'    => (int) $result->total,
				'pages'    => (int) $result->max_num_pages,
				'statuses' => Presenter::order_statuses(),
			)
		);
		$response->header( 'X-WP-Total', (string) (int) $result->total );
		$response->header( 'X-WP-TotalPages', (string) (int) $result->max_num_pages );

		return $response;
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_order( \WP_REST_Request $request ) {
		$order = $this->find_order( (int) $request['id'] );

		return is_wp_error( $order ) ? $order : $this->detail( $order );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function change_status( \WP_REST_Request $request ) {
		$order = $this->find_order( (int) $request['id'] );
		if ( is_wp_error( $order ) ) {
			return $order;
		}

		$status = (string) $request['status'];
		$valid  = array_keys( Presenter::order_statuses() );

		if ( ! in_array( $status, $valid, true ) ) {
			return $this->error( 'stcp_invalid_status', __( 'Unknown order status.', 'storecockpit' ), 400 );
		}

		if ( $order->get_status() !== $status ) {
			$order->update_status( $status, __( 'Status changed from StoreCockpit.', 'storecockpit' ), true );
		}

		return $this->detail( $order );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function add_note( \WP_REST_Request $request ) {
		$order = $this->find_order( (int) $request['id'] );
		if ( is_wp_error( $order ) ) {
			return $order;
		}

		$note = trim( (string) $request['note'] );
		if ( '' === $note ) {
			return $this->error( 'stcp_empty_note', __( 'Please write a note first.', 'storecockpit' ), 400 );
		}

		$order->add_order_note( $note, (bool) $request['customer_note'], true );

		return $this->detail( $order );
	}

	/**
	 * @return \WC_Order|\WP_Error
	 */
	private function find_order( int $id ) {
		$order = wc_get_order( $id );

		if ( ! $order instanceof \WC_Order ) {
			return $this->error( 'stcp_order_not_found', __( 'This order does not exist.', 'storecockpit' ), 404 );
		}

		return $order;
	}

	private function detail( \WC_Order $order ): \WP_REST_Response {
		return rest_ensure_response( Presenter::order_detail_for_panel( $order ) );
	}
}
