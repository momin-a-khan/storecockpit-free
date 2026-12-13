<?php
/**
 * Add a simple product from the panel: POST /products, and the lists its form needs.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Products;

use StoreCockpit\Rest\Controller;
use StoreCockpit\Support\Cost;
use StoreCockpit\Support\Permissions;
use StoreCockpit\Support\Presenter;

defined( 'ABSPATH' ) || exit;

final class Create extends Controller {

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/products',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create' ),
				'permission_callback' => array( $this, 'check_create' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/products/form',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'form' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);
	}

	/**
	 * Managing the store is not enough on its own: the person must also be allowed to publish products.
	 *
	 * @return true|\WP_Error
	 */
	public function check_create() {
		$allowed = $this->check_permission();

		if ( true !== $allowed ) {
			return $allowed;
		}

		return current_user_can( 'publish_products' ) // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own capability.
			? true
			: $this->error( 'stcp_forbidden', __( 'You are not allowed to add products.', 'storecockpit' ), rest_authorization_required_code() );
	}

	/**
	 * What the "Add product" and import screens need: categories and brands to pick from, the sample file and the upload limit.
	 */
	public function form(): \WP_REST_Response {
		return rest_ensure_response(
			/**
			 * Lets the Pro module add what its screens need (attributes for variations, the import sample file).
			 *
			 * @param array<string, mixed> $data Form data so far.
			 */
			apply_filters(
				'stcp_product_form_data',
				array(
					'categories'     => Terms::tree( 'product_cat' ),
					'brands'         => Terms::tree( 'product_brand' ),
					'brands_enabled' => taxonomy_exists( 'product_brand' ),
					'cost_visible'   => Permissions::allows( 'products_edit_price' ),
					'manage_stock'   => 'yes' === get_option( 'woocommerce_manage_stock' ),
					'edit_url'       => esc_url_raw( admin_url( 'post-new.php?post_type=product' ) ),
				)
			)
		);
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create( \WP_REST_Request $request ) {
		$body = (array) $request->get_json_params();
		$name = sanitize_text_field( (string) ( $body['name'] ?? '' ) );

		if ( '' === $name || mb_strlen( $name ) > 200 ) {
			return $this->error( 'stcp_invalid_name', __( 'Enter the product name (up to 200 characters).', 'storecockpit' ), 400 );
		}

		$variable = 'variable' === ( $body['type'] ?? 'simple' );
		$parsed   = null;

		if ( $variable && ! class_exists( \StoreCockpit\Modules\ProductsPro\Variable::class ) ) {
			return $this->error( 'stcp_pro_only', __( 'Products with variations are part of StoreCockpit Pro.', 'storecockpit' ), 403 );
		}

		if ( $variable ) {
			$parsed = \StoreCockpit\Modules\ProductsPro\Variable::parse( $body );
			if ( is_wp_error( $parsed ) ) {
				return $parsed;
			}
		}

		$regular = $variable ? '' : Rest::clean_price( $body['regular_price'] ?? '' );
		$sale    = $variable ? '' : Rest::clean_price( $body['sale_price'] ?? '' );

		if ( null === $regular || null === $sale ) {
			return $this->error( 'stcp_invalid_price', __( 'Enter a price as a number, like 250 or 99.50.', 'storecockpit' ), 400 );
		}
		if ( '' !== $sale && ( '' === $regular || (float) $sale >= (float) $regular ) ) {
			return $this->error( 'stcp_invalid_sale_price', __( 'The sale price must be lower than the regular price.', 'storecockpit' ), 400 );
		}

		$cost = $variable ? '' : Rest::clean_price( $body['cost_price'] ?? '' );
		if ( null === $cost ) {
			return $this->error( 'stcp_invalid_cost', __( 'Enter the cost as a number, like 150 or 99.50.', 'storecockpit' ), 400 );
		}

		$status = sanitize_key( (string) ( $body['status'] ?? 'publish' ) );
		if ( ! in_array( $status, array( 'publish', 'draft', 'private' ), true ) ) {
			return $this->error( 'stcp_invalid_product_status', __( 'This status is not allowed here.', 'storecockpit' ), 400 );
		}

		if ( 'publish' === $status && ! current_user_can( 'publish_products' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own capability.
			return $this->error( 'stcp_forbidden', __( 'You are not allowed to do this.', 'storecockpit' ), rest_authorization_required_code() );
		}

		$sku = $variable ? '' : wc_clean( (string) ( $body['sku'] ?? '' ) );
		if ( '' !== $sku && wc_get_product_id_by_sku( $sku ) ) {
			return $this->error( 'stcp_duplicate_sku', __( 'Another product already uses this SKU.', 'storecockpit' ), 409 );
		}

		$manage = ! $variable && ! empty( $body['manage_stock'] );
		$qty    = $body['stock_quantity'] ?? 0;
		if ( $manage && ( ! is_numeric( $qty ) || (float) (int) $qty !== (float) $qty || (int) $qty < 0 ) ) {
			return $this->error( 'stcp_invalid_quantity', __( 'Stock must be a whole number.', 'storecockpit' ), 400 );
		}

		$stock_status = sanitize_key( (string) ( $body['stock_status'] ?? 'instock' ) );
		if ( ! in_array( $stock_status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
			return $this->error( 'stcp_invalid_stock_status', __( 'Unknown stock status.', 'storecockpit' ), 400 );
		}

		$categories = $this->term_ids( $body['category_ids'] ?? array(), 'product_cat' );
		$brands     = $this->term_ids( $body['brand_ids'] ?? array(), 'product_brand' );
		if ( is_wp_error( $categories ) ) {
			return $categories;
		}
		if ( is_wp_error( $brands ) ) {
			return $brands;
		}

		$image = (int) ( $body['image_id'] ?? 0 );
		if ( $image && ! wp_attachment_is_image( $image ) ) {
			return $this->error( 'stcp_invalid_image', __( 'Choose an image from the media library.', 'storecockpit' ), 400 );
		}

		$gallery = Edit::gallery_ids( $body['gallery_ids'] ?? array() );
		if ( null === $gallery ) {
			return $this->error( 'stcp_invalid_image', __( 'Choose an image from the media library.', 'storecockpit' ), 400 );
		}

		try {
			$product = $variable ? new \WC_Product_Variable() : new \WC_Product_Simple();
			$product->set_name( $name );
			$product->set_status( $status );
			if ( ! $variable ) {
				$product->set_regular_price( $regular );
				$product->set_sale_price( $sale );
				$product->set_sku( $sku );
				if ( '' !== $cost ) {
					Cost::set( $product, (float) $cost );
				}
			}
			$product->set_short_description( wp_kses_post( (string) ( $body['short_description'] ?? '' ) ) );
			$product->set_description( wp_kses_post( (string) ( $body['description'] ?? '' ) ) );
			if ( ! $variable ) {
				$product->set_manage_stock( $manage );
				if ( $manage ) {
					$product->set_stock_quantity( (int) $qty );
				} else {
					$product->set_stock_status( $stock_status );
				}
			}
			if ( $categories ) {
				$product->set_category_ids( $categories );
			}
			if ( $image ) {
				$product->set_image_id( $image );
			}
			$product->set_gallery_image_ids( $gallery );
			if ( $variable && is_array( $parsed ) ) {
				\StoreCockpit\Modules\ProductsPro\Variable::save( $product, $parsed );
			} else {
				$product->save();
			}
		} catch ( \WC_Data_Exception $e ) {
			if ( isset( $product ) && $product->get_id() ) {
				wp_delete_post( $product->get_id(), true ); // Nothing half-made stays behind (the variations go with it).
			}
			return $this->error( 'stcp_product_not_saved', $e->getMessage(), 400 );
		}

		if ( $brands ) {
			wp_set_object_terms( $product->get_id(), $brands, 'product_brand' );
		}

		$fresh = wc_get_product( $product->get_id() );

		return rest_ensure_response(
			array_merge(
				Presenter::product( $fresh ? $fresh : $product, true ),
				array( 'edit_url' => esc_url_raw( (string) get_edit_post_link( $product->get_id(), 'raw' ) ) )
			)
		);
	}

	/**
	 * Term ids from the request that exist in the taxonomy.
	 *
	 * @param mixed $value Raw list.
	 * @return int[]|\WP_Error
	 */
	private function term_ids( $value, string $taxonomy ) {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $value ) ) ) );

		foreach ( $ids as $id ) {
			if ( ! taxonomy_exists( $taxonomy ) || ! get_term( $id, $taxonomy ) instanceof \WP_Term ) {
				return $this->error( 'stcp_invalid_term', __( 'A category or brand you chose does not exist any more.', 'storecockpit' ), 400 );
			}
		}

		return $ids;
	}
}
