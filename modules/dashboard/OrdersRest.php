<?php
/**
 * Orders: list, detail, change status, add note. CRUD API only (works with HPOS on or off).
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Dashboard;

use StoreCockpit\Rest\Controller;
use StoreCockpit\Support\Capabilities;
use StoreCockpit\Support\OrderTrash;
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
						'maximum' => 100,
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
			'/orders/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'trash_order' ),
				'permission_callback' => array( $this, 'check_delete_order' ),
				'args'                => array(
					// Delete for good: only for an order that is already in the trash.
					'force' => array(
						'type'              => 'boolean',
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);

		// Several orders in the trash at once: put them back, or delete them for good (only orders already in the trash).
		foreach ( array( 'restore', 'purge' ) as $what ) {
			register_rest_route(
				self::NAMESPACE,
				'/orders/' . $what,
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'bulk_' . $what ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'ids' => array(
							'type'              => 'array',
							'required'          => true,
							'items'             => array( 'type' => 'integer' ),
							'sanitize_callback' => array( __CLASS__, 'clean_ids' ),
						),
					),
				)
			);
		}

		register_rest_route(
			self::NAMESPACE,
			'/orders/(?P<id>\d+)/restore',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'restore_order' ),
				'permission_callback' => array( $this, 'check_delete_order' ),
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
		} elseif ( 'trash' === $status ) {
			$args['status'] = array( 'trash' );
		} else {
			return $this->error( 'stcp_invalid_status', __( 'Unknown order status.', 'storecockpit' ), 400 );
		}

		if ( '' !== (string) $request['search'] ) {
			// The "s" argument is only understood when orders are in the HPOS tables; WooCommerce's own search finds the ids in both.
			$found            = wc_order_search( (string) $request['search'] );
			$args['post__in'] = $found ? array_map( 'intval', $found ) : array( 0 );
		}

		/**
		 * Lets a module narrow the order list (the order filters module adds a date range).
		 *
		 * @param array<string, mixed> $args    wc_get_orders() arguments.
		 * @param \WP_REST_Request     $request The list request.
		 */
		$args = (array) apply_filters( 'stcp_orders_query_args', $args, $request );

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
				'trash'    => $this->trash_count(),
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
	 * How many orders are in the trash, for the "Trash" chip. Null when this person may not restore orders (the chip
	 * is not shown) or the site's trash is off.
	 *
	 * @return int|null
	 */
	private function trash_count() {
		if ( ! EMPTY_TRASH_DAYS || ! Capabilities::can_manage() || ! current_user_can( 'delete_shop_orders' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own capability.
			return null;
		}

		$found = wc_get_orders(
			array(
				'status'   => array( 'trash' ),
				'limit'    => 1,
				'paginate' => true,
				'return'   => 'ids',
			)
		);

		return (int) $found->total;
	}

	/**
	 * @return true|\WP_Error
	 */
	public function check_delete_order( \WP_REST_Request $request ) {
		return Capabilities::can_delete_order( (int) $request['id'] )
			? true
			: $this->error( 'stcp_forbidden', __( 'You are not allowed to delete this order.', 'storecockpit' ), rest_authorization_required_code() );
	}

	/**
	 * Moves the order to the trash, where WooCommerce can restore it. With `force` the order is deleted for good, but
	 * only when it is already in the trash (so it always takes two steps and the second one is a deliberate one).
	 * With the site's trash turned off, "trash" would mean gone, so the first step is refused then.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function trash_order( \WP_REST_Request $request ) {
		$order = $this->find_order( (int) $request['id'] );
		if ( is_wp_error( $order ) ) {
			return $order;
		}

		if ( $request['force'] ) {
			if ( 'trash' !== $order->get_status() ) {
				return $this->error( 'stcp_not_trashed', __( 'Move the order to the trash first. Only an order in the trash can be deleted for good.', 'storecockpit' ), 409 );
			}

			$id = $order->get_id();
			$order->delete( true );

			return rest_ensure_response(
				array(
					'id'      => $id,
					'deleted' => ! ( wc_get_order( $id ) instanceof \WC_Order ),
				)
			);
		}

		if ( ! EMPTY_TRASH_DAYS ) {
			return $this->error( 'stcp_trash_off', __( 'The trash is turned off on this site, so nothing can be removed from here.', 'storecockpit' ), 409 );
		}
		if ( 'trash' === $order->get_status() ) {
			return $this->error( 'stcp_already_trashed', __( 'Already in the trash.', 'storecockpit' ), 409 );
		}

		$order->delete( false );

		return rest_ensure_response(
			array(
				'id'      => $order->get_id(),
				'trashed' => true,
			)
		);
	}

	/**
	 * @param mixed $ids Raw ids.
	 * @return int[]
	 */
	public static function clean_ids( $ids ): array {
		return array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function bulk_restore( \WP_REST_Request $request ) {
		return $this->bulk_from_trash( $request, false );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function bulk_purge( \WP_REST_Request $request ) {
		return $this->bulk_from_trash( $request, true );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function bulk_from_trash( \WP_REST_Request $request, bool $purge ) {
		$ids = self::clean_ids( $request['ids'] );

		if ( ! $ids || count( $ids ) > OrderTrash::MAX_IDS ) {
			/* translators: %s: maximum number of items */
			return $this->error( 'stcp_invalid_selection', sprintf( __( 'Choose between 1 and %s items.', 'storecockpit' ), OrderTrash::MAX_IDS ), 400 );
		}

		return rest_ensure_response( OrderTrash::process( $ids, $purge ) );
	}

	/**
	 * Puts an order back from the trash, in the status it had before. The reply is the order as the screen shows it.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function restore_order( \WP_REST_Request $request ) {
		$order = $this->find_order( (int) $request['id'] );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		if ( 'trash' !== $order->get_status() ) {
			return $this->error( 'stcp_not_trashed', __( 'This order is not in the trash.', 'storecockpit' ), 409 );
		}
		if ( ! $order->get_data_store()->untrash_order( $order ) ) {
			return $this->error( 'stcp_restore_failed', __( 'The order could not be restored.', 'storecockpit' ), 500 );
		}

		$restored = wc_get_order( $order->get_id() );

		return $restored instanceof \WC_Order ? $this->detail( $restored ) : $this->error( 'stcp_restore_failed', __( 'The order could not be restored.', 'storecockpit' ), 500 );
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
