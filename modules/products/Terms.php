<?php
/**
 * Product categories and brands: one list, add, rename and delete API for both (they are the same kind of thing:
 * a tree of named terms that products belong to).
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Products;

use StoreCockpit\Rest\Controller;

defined( 'ABSPATH' ) || exit;

final class Terms extends Controller {

	const KINDS = array(
		'categories' => 'product_cat',
		'brands'     => 'product_brand',
	);

	const LIMIT = 1000;

	public function register_routes(): void {
		$kind = '(?P<kind>categories|brands)';

		register_rest_route(
			self::NAMESPACE,
			'/products/terms/' . $kind,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_terms' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/products/terms/' . $kind . '/(?P<id>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);
	}

	/**
	 * Every term as a flat list in tree order (a parent, then its children), with how deep each one is.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function tree( string $taxonomy ): array {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'name',
				'number'     => self::LIMIT,
			)
		);

		if ( is_wp_error( $terms ) ) {
			return array();
		}

		$children = array();
		foreach ( $terms as $term ) {
			$children[ (int) $term->parent ][] = $term;
		}

		$default = (int) get_option( 'default_' . $taxonomy );
		$list    = array();
		$walk    = static function ( int $parent_id, int $depth ) use ( &$walk, &$list, $children, $default ): void {
			foreach ( $children[ $parent_id ] ?? array() as $term ) {
				$list[] = array(
					'id'          => (int) $term->term_id,
					'name'        => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
					'slug'        => $term->slug,
					'parent'      => (int) $term->parent,
					'depth'       => $depth,
					'count'       => (int) $term->count,
					'description' => html_entity_decode( wp_strip_all_tags( $term->description ), ENT_QUOTES, 'UTF-8' ),
					'deletable'   => (int) $term->term_id !== $default,
				);
				$walk( (int) $term->term_id, $depth + 1 );
			}
		};
		$walk( 0, 0 );

		// Terms whose parent is missing would be lost above; show them at the top level instead.
		if ( count( $list ) < count( $terms ) ) {
			$seen = array_column( $list, 'id' );
			foreach ( $terms as $term ) {
				if ( ! in_array( (int) $term->term_id, $seen, true ) ) {
					$list[] = array(
						'id'          => (int) $term->term_id,
						'name'        => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
						'slug'        => $term->slug,
						'parent'      => 0,
						'depth'       => 0,
						'count'       => (int) $term->count,
						'description' => '',
						'deletable'   => (int) $term->term_id !== $default,
					);
				}
			}
		}

		return $list;
	}

	/**
	 * The taxonomy for the requested kind, or an error when this store does not have it (brands need WooCommerce 9.6+).
	 *
	 * @return string|\WP_Error
	 */
	private function taxonomy( \WP_REST_Request $request ) {
		$taxonomy = self::KINDS[ (string) $request['kind'] ] ?? '';

		if ( '' === $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
			return $this->error( 'stcp_taxonomy_missing', __( 'This is not available on this store.', 'storecockpit' ), 404 );
		}

		return $taxonomy;
	}

	/**
	 * @param string $capability One of the taxonomy's capabilities: manage_terms, edit_terms, delete_terms.
	 * @return \WP_Error|null
	 */
	private function require_cap( string $taxonomy, string $capability ) {
		$object = get_taxonomy( $taxonomy );

		if ( ! $object || ! current_user_can( $object->cap->$capability ) ) {
			return $this->error( 'stcp_forbidden', __( 'You are not allowed to do this.', 'storecockpit' ), rest_authorization_required_code() );
		}

		return null;
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function list_terms( \WP_REST_Request $request ) {
		$taxonomy = $this->taxonomy( $request );

		return is_wp_error( $taxonomy ) ? $taxonomy : rest_ensure_response( array( 'terms' => self::tree( $taxonomy ) ) );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create( \WP_REST_Request $request ) {
		$taxonomy = $this->taxonomy( $request );
		if ( is_wp_error( $taxonomy ) ) {
			return $taxonomy;
		}
		$denied = $this->require_cap( $taxonomy, 'manage_terms' );
		if ( $denied ) {
			return $denied;
		}

		$fields = $this->fields( $request, $taxonomy, 0 );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		$result = wp_insert_term( $fields['name'], $taxonomy, $fields['args'] );
		if ( is_wp_error( $result ) ) {
			return $this->error( 'stcp_term_not_saved', $result->get_error_message(), 400 );
		}

		return rest_ensure_response( array( 'terms' => self::tree( $taxonomy ) ) );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update( \WP_REST_Request $request ) {
		$taxonomy = $this->taxonomy( $request );
		if ( is_wp_error( $taxonomy ) ) {
			return $taxonomy;
		}
		$denied = $this->require_cap( $taxonomy, 'edit_terms' );
		if ( $denied ) {
			return $denied;
		}

		$id = (int) $request['id'];
		if ( ! get_term( $id, $taxonomy ) instanceof \WP_Term ) {
			return $this->error( 'stcp_term_not_found', __( 'This does not exist any more.', 'storecockpit' ), 404 );
		}

		$fields = $this->fields( $request, $taxonomy, $id );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		$result = wp_update_term( $id, $taxonomy, array_merge( array( 'name' => $fields['name'] ), $fields['args'] ) );
		if ( is_wp_error( $result ) ) {
			return $this->error( 'stcp_term_not_saved', $result->get_error_message(), 400 );
		}

		return rest_ensure_response( array( 'terms' => self::tree( $taxonomy ) ) );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete( \WP_REST_Request $request ) {
		$taxonomy = $this->taxonomy( $request );
		if ( is_wp_error( $taxonomy ) ) {
			return $taxonomy;
		}
		$denied = $this->require_cap( $taxonomy, 'delete_terms' );
		if ( $denied ) {
			return $denied;
		}

		$id = (int) $request['id'];
		if ( ! get_term( $id, $taxonomy ) instanceof \WP_Term ) {
			return $this->error( 'stcp_term_not_found', __( 'This does not exist any more.', 'storecockpit' ), 404 );
		}
		if ( (int) get_option( 'default_' . $taxonomy ) === $id ) {
			return $this->error( 'stcp_term_is_default', __( 'This is the default one and cannot be deleted.', 'storecockpit' ), 409 );
		}

		$result = wp_delete_term( $id, $taxonomy );
		if ( is_wp_error( $result ) || ! $result ) {
			return $this->error( 'stcp_term_not_deleted', is_wp_error( $result ) ? $result->get_error_message() : __( 'Could not delete it.', 'storecockpit' ), 400 );
		}

		return rest_ensure_response( array( 'terms' => self::tree( $taxonomy ) ) );
	}

	/**
	 * Name, slug, parent and description from the request, checked.
	 *
	 * @param int $own_id The term being edited (0 when adding): it cannot become its own parent or sit under a child.
	 * @return array{name: string, args: array<string, mixed>}|\WP_Error
	 */
	private function fields( \WP_REST_Request $request, string $taxonomy, int $own_id ) {
		$body = (array) $request->get_json_params();
		$name = sanitize_text_field( (string) ( $body['name'] ?? '' ) );

		if ( '' === $name || mb_strlen( $name ) > 200 ) {
			return $this->error( 'stcp_invalid_name', __( 'Enter a name (up to 200 characters).', 'storecockpit' ), 400 );
		}

		$args = array(
			'description' => sanitize_textarea_field( (string) ( $body['description'] ?? '' ) ),
			'parent'      => 0,
		);

		if ( '' !== trim( (string) ( $body['slug'] ?? '' ) ) ) {
			$args['slug'] = sanitize_title( (string) $body['slug'] );
		}

		$parent = (int) ( $body['parent'] ?? 0 );
		if ( $parent ) {
			if ( ! get_term( $parent, $taxonomy ) instanceof \WP_Term ) {
				return $this->error( 'stcp_invalid_parent', __( 'The parent you chose does not exist.', 'storecockpit' ), 400 );
			}
			if ( $own_id && ( $parent === $own_id || term_is_ancestor_of( $own_id, $parent, $taxonomy ) ) ) {
				return $this->error( 'stcp_invalid_parent', __( 'Something cannot sit under itself.', 'storecockpit' ), 400 );
			}
			$args['parent'] = $parent;
		}

		return array(
			'name' => $name,
			'args' => $args,
		);
	}
}
