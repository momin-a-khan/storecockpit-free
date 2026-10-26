<?php
/**
 * Stock: GET /stock/low and POST /stock/{id}/adjust.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Stock;

use StoreCockpit\Rest\Controller;
use StoreCockpit\Support\Presenter;
use StoreCockpit\Support\Stock;

defined( 'ABSPATH' ) || exit;

final class Rest extends Controller {

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/stock/low',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_stock' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'type'     => array(
						'type'    => 'string',
						'default' => 'low',
						'enum'    => array( 'low', 'out' ),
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
			'/stock/(?P<id>\d+)/adjust',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'adjust' ),
				'permission_callback' => array( $this, 'check_edit_product' ),
				'args'                => array(
					'delta' => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => -1000,
						'maximum'  => 1000,
					),
				),
			)
		);
	}

	public function list_stock( \WP_REST_Request $request ): \WP_REST_Response {
		$args = array_merge(
			'out' === $request['type'] ? Stock::out_args() : Stock::low_args(),
			array(
				'status'   => 'publish',
				'type'     => Stock::types_with_variations(),
				'limit'    => (int) $request['per_page'],
				'page'     => (int) $request['page'],
				'orderby'  => 'title',
				'order'    => 'ASC',
				'paginate' => true,
			)
		);

		$result   = wc_get_products( $args );
		$products = array();

		foreach ( $result->products as $product ) {
			if ( $product instanceof \WC_Product ) {
				$products[] = Presenter::product( $product );
			}
		}

		$response = rest_ensure_response(
			array(
				'products'  => $products,
				'total'     => (int) $result->total,
				'pages'     => (int) $result->max_num_pages,
				'threshold' => Stock::threshold(),
			)
		);
		$response->header( 'X-WP-Total', (string) (int) $result->total );
		$response->header( 'X-WP-TotalPages', (string) (int) $result->max_num_pages );

		return $response;
	}

	/**
	 * Add or remove units. Uses WooCommerce's atomic increase/decrease, so two people tapping at once do not overwrite each other.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function adjust( \WP_REST_Request $request ) {
		$product = wc_get_product( (int) $request['id'] );

		if ( ! $product instanceof \WC_Product ) {
			return $this->error( 'stcp_product_not_found', __( 'This product does not exist.', 'storecockpit' ), 404 );
		}
		if ( ! $product->managing_stock() ) {
			return $this->error( 'stcp_stock_not_managed', __( 'This product does not track quantity.', 'storecockpit' ), 409 );
		}

		$delta = (int) $request['delta'];
		if ( 0 === $delta ) {
			return $this->error( 'stcp_invalid_quantity', __( 'Choose how many units to add or remove.', 'storecockpit' ), 400 );
		}

		if ( $delta < 0 && ! $product->backorders_allowed() && abs( $delta ) > (int) $product->get_stock_quantity() ) {
			return $this->error( 'stcp_invalid_quantity', __( 'There is not that much in stock to remove.', 'storecockpit' ), 400 );
		}

		wc_update_product_stock( $product, abs( $delta ), $delta > 0 ? 'increase' : 'decrease' );

		$fresh = wc_get_product( $product->get_id() );

		return rest_ensure_response( Presenter::product( $fresh ? $fresh : $product ) );
	}
}
