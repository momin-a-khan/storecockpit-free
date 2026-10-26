<?php
/**
 * Products: GET /products, POST /products/{id}. CRUD API only.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Products;

use StoreCockpit\Rest\Controller;
use StoreCockpit\Support\Presenter;
use StoreCockpit\Support\Stock;

defined( 'ABSPATH' ) || exit;

final class Rest extends Controller {

	const SEARCH_LIMIT = 100;

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/products',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_products' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'search'   => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'stock'    => array(
						'type'    => 'string',
						'default' => 'all',
						'enum'    => array( 'all', 'instock', 'low', 'out' ),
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
			'/products/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'update_product' ),
				'permission_callback' => array( $this, 'check_edit_product' ),
			)
		);
	}

	/**
	 * @return \WP_REST_Response
	 */
	public function list_products( \WP_REST_Request $request ) {
		$args = array(
			'status'   => array( 'publish', 'draft', 'private' ),
			'limit'    => (int) $request['per_page'],
			'page'     => (int) $request['page'],
			'orderby'  => 'date',
			'order'    => 'DESC',
			'paginate' => true,
		);

		switch ( (string) $request['stock'] ) {
			case 'instock':
				$args['stock_status'] = 'instock';
				break;
			case 'low':
				$args = array_merge( $args, Stock::low_args() );
				break;
			case 'out':
				$args = array_merge( $args, Stock::out_args() );
				break;
		}

		if ( '' !== (string) $request['search'] ) {
			// Name or SKU. The match list is capped, then paginated like any other list.
			$ids = \WC_Data_Store::load( 'product' )->search_products( (string) $request['search'], '', false, true, self::SEARCH_LIMIT );

			if ( ! $ids ) {
				return $this->page( array(), 0, 0 );
			}
			$args['include'] = array_map( 'absint', $ids );
		}

		$result   = wc_get_products( $args );
		$products = array();

		foreach ( $result->products as $product ) {
			if ( $product instanceof \WC_Product ) {
				$products[] = Presenter::product( $product, true );
			}
		}

		return $this->page( $products, (int) $result->total, (int) $result->max_num_pages );
	}

	/**
	 * @param array<int, array<string, mixed>> $products Items.
	 */
	private function page( array $products, int $total, int $pages ): \WP_REST_Response {
		$response = rest_ensure_response(
			array(
				'products' => $products,
				'total'    => $total,
				'pages'    => $pages,
			)
		);
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) $pages );

		return $response;
	}

	/**
	 * Quick edit. Accepts any of: regular_price, sale_price, stock_quantity, stock_status, status.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_product( \WP_REST_Request $request ) {
		$product = wc_get_product( (int) $request['id'] );

		if ( ! $product instanceof \WC_Product ) {
			return $this->error( 'stcp_product_not_found', __( 'This product does not exist.', 'storecockpit' ), 404 );
		}

		$body    = (array) $request->get_json_params();
		$new_qty = null;

		if ( array_key_exists( 'regular_price', $body ) || array_key_exists( 'sale_price', $body ) ) {
			$error = $this->apply_prices( $product, $body );
			if ( $error ) {
				return $error;
			}
		}

		if ( array_key_exists( 'status', $body ) ) {
			$allowed = $product->is_type( 'variation' ) ? array( 'publish', 'private' ) : array( 'publish', 'draft', 'private' );
			$status  = sanitize_key( (string) $body['status'] );

			if ( ! in_array( $status, $allowed, true ) ) {
				return $this->error( 'stcp_invalid_product_status', __( 'This status is not allowed here.', 'storecockpit' ), 400 );
			}
			if ( 'publish' === $status && 'publish' !== $product->get_status() && ! current_user_can( 'publish_products' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own capability.
				return $this->error( 'stcp_forbidden', __( 'You are not allowed to publish products.', 'storecockpit' ), rest_authorization_required_code() );
			}
			$product->set_status( $status );
		}

		if ( array_key_exists( 'stock_status', $body ) ) {
			$stock_status = sanitize_key( (string) $body['stock_status'] );

			if ( $product->managing_stock() ) {
				return $this->error( 'stcp_stock_managed', __( 'This product tracks quantity, so its stock status follows the quantity.', 'storecockpit' ), 409 );
			}
			if ( ! in_array( $stock_status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
				return $this->error( 'stcp_invalid_stock_status', __( 'Unknown stock status.', 'storecockpit' ), 400 );
			}
			$product->set_stock_status( $stock_status );
		}

		if ( array_key_exists( 'stock_quantity', $body ) ) {
			if ( ! $product->managing_stock() ) {
				return $this->error( 'stcp_stock_not_managed', __( 'This product does not track quantity.', 'storecockpit' ), 409 );
			}
			if ( ! is_numeric( $body['stock_quantity'] ) || (float) (int) $body['stock_quantity'] !== (float) $body['stock_quantity'] ) {
				return $this->error( 'stcp_invalid_quantity', __( 'Stock must be a whole number.', 'storecockpit' ), 400 );
			}
			$new_qty = (int) $body['stock_quantity'];
		}

		$product->save();

		if ( null !== $new_qty ) {
			wc_update_product_stock( $product, $new_qty, 'set' );
		}

		$fresh = wc_get_product( $product->get_id() );

		return rest_ensure_response( Presenter::product( $fresh ? $fresh : $product, true ) );
	}

	/**
	 * @param array<string, mixed> $body Request body.
	 */
	private function apply_prices( \WC_Product $product, array $body ): ?\WP_Error {
		if ( ! in_array( $product->get_type(), array( 'simple', 'variation', 'external' ), true ) ) {
			return $this->error( 'stcp_price_not_editable', __( 'Change prices on the variations of this product.', 'storecockpit' ), 400 );
		}

		$regular = array_key_exists( 'regular_price', $body ) ? self::clean_price( $body['regular_price'] ) : $product->get_regular_price();
		$sale    = array_key_exists( 'sale_price', $body ) ? self::clean_price( $body['sale_price'] ) : $product->get_sale_price();

		if ( null === $regular || '' === $regular || null === $sale ) {
			return $this->error( 'stcp_invalid_price', __( 'Enter a price as a number, like 250 or 99.50.', 'storecockpit' ), 400 );
		}
		if ( '' !== $sale && (float) $sale >= (float) $regular ) {
			return $this->error( 'stcp_invalid_sale_price', __( 'The sale price must be lower than the regular price.', 'storecockpit' ), 400 );
		}

		$product->set_regular_price( $regular );
		$product->set_sale_price( $sale );

		return null;
	}

	/**
	 * @param mixed $value Raw price.
	 * @return string|null Cleaned price; '' means empty; null means invalid.
	 */
	public static function clean_price( $value ): ?string {
		if ( is_string( $value ) ) {
			$value = trim( $value );
		}
		if ( '' === $value || null === $value ) {
			return '';
		}
		if ( ! is_numeric( $value ) || ! is_finite( (float) $value ) || (float) $value < 0 || (float) $value > 1000000000 ) {
			return null;
		}

		return wc_format_decimal( $value );
	}
}
