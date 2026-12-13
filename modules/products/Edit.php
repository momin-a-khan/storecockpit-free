<?php
/**
 * Edit a product from the panel: GET and POST /products/{id}/details. The everyday fields of any product (name,
 * SKU, descriptions, picture, categories, brands, visibility) plus price and stock where the product has its own;
 * a variable product's prices and stock live on its variations, which the list edits.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Products;

use StoreCockpit\Rest\Controller;
use StoreCockpit\Support\Cost;
use StoreCockpit\Support\Permissions;

defined( 'ABSPATH' ) || exit;

final class Edit extends Controller {

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/products/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'trash' ),
				'permission_callback' => array( $this, 'check_delete' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/products/(?P<id>\d+)/details',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => array( $this, 'check_edit' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update' ),
					'permission_callback' => array( $this, 'check_edit' ),
				),
			)
		);
	}

	/**
	 * Managing the store is not enough on its own: the person must also be allowed to delete this product.
	 *
	 * @return true|\WP_Error
	 */
	public function check_delete( \WP_REST_Request $request ) {
		$allowed = $this->check_permission();

		if ( true !== $allowed ) {
			return $allowed;
		}

		return current_user_can( 'delete_post', (int) $request['id'] )
			? true
			: $this->error( 'stcp_forbidden', __( 'You are not allowed to delete this product.', 'storecockpit' ), rest_authorization_required_code() );
	}

	/**
	 * Managing the store is not enough on its own: the person must also be allowed to edit this product.
	 *
	 * @return true|\WP_Error
	 */
	public function check_edit( \WP_REST_Request $request ) {
		$allowed = $this->check_permission();

		if ( true !== $allowed ) {
			return $allowed;
		}

		return current_user_can( 'edit_post', (int) $request['id'] )
			? true
			: $this->error( 'stcp_forbidden', __( 'You are not allowed to edit this product.', 'storecockpit' ), rest_authorization_required_code() );
	}

	/**
	 * Moves the product (and its variations) to the trash, where WooCommerce can restore it. Never deletes for good:
	 * when the site has the trash turned off, nothing happens and the person is told.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function trash( \WP_REST_Request $request ) {
		$product = $this->load( $request );

		if ( is_wp_error( $product ) ) {
			return $product;
		}

		if ( 'trash' === $product->get_status() ) {
			return $this->error( 'stcp_product_not_found', __( 'This product does not exist.', 'storecockpit' ), 404 );
		}

		if ( ! EMPTY_TRASH_DAYS ) {
			return $this->error( 'stcp_trash_off', __( 'The trash is turned off on this site, so products cannot be removed from here.', 'storecockpit' ), 409 );
		}

		$name = $product->get_name();

		if ( ! wp_trash_post( $product->get_id() ) ) {
			return $this->error( 'stcp_not_trashed', __( 'The product could not be moved to the trash.', 'storecockpit' ), 500 );
		}

		return rest_ensure_response(
			array(
				'id'      => $product->get_id(),
				'name'    => $name,
				'trashed' => true,
			)
		);
	}

	/**
	 * @return \WC_Product|\WP_Error
	 */
	private function load( \WP_REST_Request $request ) {
		$product = wc_get_product( (int) $request['id'] );

		if ( ! $product instanceof \WC_Product || $product->is_type( 'variation' ) ) {
			return $this->error( 'stcp_product_not_found', __( 'This product does not exist.', 'storecockpit' ), 404 );
		}

		return $product;
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function show( \WP_REST_Request $request ) {
		$product = $this->load( $request );

		return is_wp_error( $product ) ? $product : rest_ensure_response( $this->describe( $product ) );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function describe( \WC_Product $product ): array {
		$image    = $product->get_image_id();
		$status   = get_post_status_object( $product->get_status() );
		$brands   = taxonomy_exists( 'product_brand' ) ? wp_get_object_terms( $product->get_id(), 'product_brand', array( 'fields' => 'ids' ) ) : array();
		$editable = in_array( $product->get_type(), array( 'simple', 'external' ), true );
		// What the shop paid is only for people who may change prices.
		$cost_visible = Permissions::allows( 'products_edit_price' );

		return array(
			'id'                => $product->get_id(),
			'name'              => $product->get_name(),
			'type'              => $product->get_type(),
			'sku'               => (string) $product->get_sku(),
			'status'            => $product->get_status(),
			'status_label'      => $status ? $status->label : $product->get_status(),
			'price_editable'    => $editable,
			'stock_editable'    => $editable,
			'regular_price'     => (string) $product->get_regular_price(),
			'sale_price'        => (string) $product->get_sale_price(),
			'cost_visible'      => $cost_visible,
			'cost_price'        => $cost_visible && null !== Cost::get( $product ) ? (string) Cost::get( $product ) : '',
			'manage_stock'      => $product->managing_stock(),
			'stock_quantity'    => $product->managing_stock() ? (int) $product->get_stock_quantity() : '',
			'stock_status'      => $product->get_stock_status(),
			'category_ids'      => array_map( 'intval', $product->get_category_ids() ),
			'brand_ids'         => is_wp_error( $brands ) ? array() : array_map( 'intval', $brands ),
			'short_description' => $product->get_short_description(),
			'description'       => $product->get_description(),
			'image_id'          => (int) $image,
			'gallery'           => array_map(
				static function ( $id ) {
					return array(
						'id'  => (int) $id,
						'url' => (string) wp_get_attachment_image_url( (int) $id, 'thumbnail' ),
					);
				},
				$product->get_gallery_image_ids()
			),
			'image_url'         => $image ? (string) wp_get_attachment_image_url( $image, 'thumbnail' ) : '',
			'edit_url'          => esc_url_raw( (string) get_edit_post_link( $product->get_id(), 'raw' ) ),
			'view_url'          => esc_url_raw( (string) get_permalink( $product->get_id() ) ),
		);
	}

	/**
	 * Saves whichever fields are sent; the rest stay as they are.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update( \WP_REST_Request $request ) {
		$product = $this->load( $request );

		if ( is_wp_error( $product ) ) {
			return $product;
		}

		$body  = (array) $request->get_json_params();
		$brand = null;

		try {
			if ( array_key_exists( 'name', $body ) ) {
				$name = sanitize_text_field( (string) $body['name'] );
				if ( '' === $name || mb_strlen( $name ) > 200 ) {
					return $this->error( 'stcp_invalid_name', __( 'Enter the product name (up to 200 characters).', 'storecockpit' ), 400 );
				}
				$product->set_name( $name );
			}

			if ( array_key_exists( 'sku', $body ) ) {
				$sku   = wc_clean( (string) $body['sku'] );
				$other = '' === $sku ? 0 : wc_get_product_id_by_sku( $sku );
				if ( $other && $other !== $product->get_id() ) {
					return $this->error( 'stcp_duplicate_sku', __( 'Another product already uses this SKU.', 'storecockpit' ), 409 );
				}
				$product->set_sku( $sku );
			}

			if ( array_key_exists( 'status', $body ) ) {
				$status = sanitize_key( (string) $body['status'] );
				if ( ! in_array( $status, array( 'publish', 'draft', 'private' ), true ) && $status !== $product->get_status() ) {
					return $this->error( 'stcp_invalid_product_status', __( 'This status is not allowed here.', 'storecockpit' ), 400 );
				}
				if ( 'publish' === $status && 'publish' !== $product->get_status() && $product->get_id() && ! current_user_can( 'publish_post', $product->get_id() ) ) {
					return $this->error( 'stcp_forbidden', __( 'You are not allowed to do this.', 'storecockpit' ), rest_authorization_required_code() );
				}
				$product->set_status( $status );
			}

			if ( array_key_exists( 'short_description', $body ) ) {
				$product->set_short_description( wp_kses_post( (string) $body['short_description'] ) );
			}
			if ( array_key_exists( 'description', $body ) ) {
				$product->set_description( wp_kses_post( (string) $body['description'] ) );
			}

			if ( array_key_exists( 'image_id', $body ) ) {
				$image = (int) $body['image_id'];
				if ( $image && ! wp_attachment_is_image( $image ) ) {
					return $this->error( 'stcp_invalid_image', __( 'Choose an image from the media library.', 'storecockpit' ), 400 );
				}
				$product->set_image_id( $image );
			}

			if ( array_key_exists( 'gallery_ids', $body ) ) {
				$gallery = self::gallery_ids( $body['gallery_ids'] );
				if ( null === $gallery ) {
					return $this->error( 'stcp_invalid_image', __( 'Choose an image from the media library.', 'storecockpit' ), 400 );
				}
				$product->set_gallery_image_ids( $gallery );
			}

			if ( array_key_exists( 'category_ids', $body ) ) {
				$categories = $this->term_ids( $body['category_ids'], 'product_cat' );
				if ( is_wp_error( $categories ) ) {
					return $categories;
				}
				$product->set_category_ids( $categories );
			}

			if ( array_key_exists( 'brand_ids', $body ) && taxonomy_exists( 'product_brand' ) ) {
				$brand = $this->term_ids( $body['brand_ids'], 'product_brand' );
				if ( is_wp_error( $brand ) ) {
					return $brand;
				}
			}

			$error = $this->apply_selling( $product, $body );
			if ( $error ) {
				return $error;
			}

			$product->save();
		} catch ( \WC_Data_Exception $e ) {
			return $this->error( 'stcp_product_not_saved', $e->getMessage(), 400 );
		}

		if ( null !== $brand ) {
			wp_set_object_terms( $product->get_id(), $brand, 'product_brand' );
		}

		$fresh = wc_get_product( $product->get_id() );

		return rest_ensure_response( $this->describe( $fresh ? $fresh : $product ) );
	}

	/**
	 * Picture ids for the gallery: unique, real images, in the order given (at most 30). Null when one is not an image.
	 *
	 * @param mixed $value Raw list.
	 * @return int[]|null
	 */
	public static function gallery_ids( $value ): ?array {
		$ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', (array) $value ) ) ) ), 0, 30 );

		foreach ( $ids as $id ) {
			if ( ! wp_attachment_is_image( $id ) ) {
				return null;
			}
		}

		return $ids;
	}

	/**
	 * Price and stock, for products that have their own.
	 *
	 * @param array<string, mixed> $body Request body.
	 */
	private function apply_selling( \WC_Product $product, array $body ): ?\WP_Error {
		if ( ! in_array( $product->get_type(), array( 'simple', 'external' ), true ) ) {
			return null;
		}

		if ( array_key_exists( 'regular_price', $body ) || array_key_exists( 'sale_price', $body ) ) {
			$regular = array_key_exists( 'regular_price', $body ) ? Rest::clean_price( $body['regular_price'] ) : $product->get_regular_price();
			$sale    = array_key_exists( 'sale_price', $body ) ? Rest::clean_price( $body['sale_price'] ) : $product->get_sale_price();

			if ( null === $regular || null === $sale ) {
				return $this->error( 'stcp_invalid_price', __( 'Enter a price as a number, like 250 or 99.50.', 'storecockpit' ), 400 );
			}
			if ( '' !== $sale && ( '' === $regular || (float) $sale >= (float) $regular ) ) {
				return $this->error( 'stcp_invalid_sale_price', __( 'The sale price must be lower than the regular price.', 'storecockpit' ), 400 );
			}
			$product->set_regular_price( $regular );
			$product->set_sale_price( $sale );
		}

		if ( array_key_exists( 'cost_price', $body ) ) {
			$cost = Rest::clean_price( $body['cost_price'] );
			if ( null === $cost ) {
				return $this->error( 'stcp_invalid_cost', __( 'Enter the cost as a number, like 150 or 99.50.', 'storecockpit' ), 400 );
			}
			Cost::set( $product, '' === $cost ? null : (float) $cost );
		}

		if ( array_key_exists( 'manage_stock', $body ) ) {
			$manage = (bool) $body['manage_stock'];
			$product->set_manage_stock( $manage );

			if ( $manage ) {
				$qty = $body['stock_quantity'] ?? $product->get_stock_quantity();
				if ( ! is_numeric( $qty ) || (float) (int) $qty !== (float) $qty || (int) $qty < 0 ) {
					return $this->error( 'stcp_invalid_quantity', __( 'Stock must be a whole number.', 'storecockpit' ), 400 );
				}
				$product->set_stock_quantity( (int) $qty );
			} elseif ( array_key_exists( 'stock_status', $body ) ) {
				$stock_status = sanitize_key( (string) $body['stock_status'] );
				if ( ! in_array( $stock_status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
					return $this->error( 'stcp_invalid_stock_status', __( 'Unknown stock status.', 'storecockpit' ), 400 );
				}
				$product->set_stock_status( $stock_status );
			}
		}

		return null;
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
