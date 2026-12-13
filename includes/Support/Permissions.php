<?php
/**
 * What each person may do inside the panel, on top of WordPress's own capabilities.
 *
 * Everyone who may manage the store (`manage_woocommerce`) can do everything unless an administrator has switched
 * something off for them (User management, Pro). What is switched off is stored on the user as a list of denied keys
 * (user meta `stcp_denied`), so a permission added later is open to everybody until someone closes it. Site
 * administrators are never restricted: nobody can lock the owner out.
 *
 * The permissions are grouped by the part of the panel they belong to (orders, products, stock...) and say what can be
 * done there: view, add, edit, delete and the few special things. One gate (`rest_pre_dispatch`) checks every
 * StoreCockpit route against the list, so a hidden menu item is not the only protection.
 *
 * Managing users and roles (groups `users` and `roles`) are the two groups that starts closed: those keys are OPTIN, so a person has
 * them only when an administrator ticked them (user meta `stcp_granted`). Whoever holds them still cannot give away
 * more than they hold, touch an administrator, or change their own access (see the team module's Rest class).
 *
 * Older lists were made of ten coarser keys (`analytics`, `stock`, `delete_orders`...). They are still read: each old
 * key stands for the new keys it used to cover (see legacy()).
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Support;

defined( 'ABSPATH' ) || exit;

final class Permissions {

	const META      = 'stcp_denied';
	const INACTIVE  = 'stcp_inactive'; // On a user: 1 while the account is switched off.
	const GRANTED   = 'stcp_granted';  // On a user: the opt-in keys they have been given.
	const VIEW_ONLY = 'stcp_view_only'; // On a user: 1 when the account may look but never change anything (a shared demo account).
	const OPTIN     = array( 'users_view', 'users_add', 'users_edit', 'users_delete', 'roles_view', 'roles_add', 'roles_edit', 'roles_delete' );

	/**
	 * The groups in the order they are shown, each with its keys. Labels live in the User management module
	 * (`tmG_<group>` and `tmP_<key>`).
	 *
	 * @return array<string, string[]>
	 */
	public static function groups(): array {
		return array(
			'dashboard'  => array( 'dashboard_view' ),
			'orders'     => array( 'orders_view', 'orders_edit', 'orders_delete' ),
			'products'   => array( 'products_view', 'products_add', 'products_edit', 'products_edit_price', 'products_delete', 'products_import', 'products_export' ),
			'terms'      => array( 'terms_view', 'terms_add', 'terms_edit', 'terms_delete' ),
			'attributes' => array( 'attributes_view', 'attributes_add', 'attributes_edit', 'attributes_delete' ),
			'stock'      => array( 'stock_view', 'stock_adjust', 'stock_history' ),
			'delivery'   => array( 'delivery_view', 'delivery_edit', 'delivery_score' ),
			'customers'  => array( 'customers_view', 'customers_tag' ),
			'transfer'   => array( 'transfer_export', 'transfer_import' ),
			'coupons'    => array( 'coupons_view', 'coupons_edit', 'coupons_delete' ),
			'checkout'   => array( 'checkout_view', 'checkout_edit' ),
			'bulk_edit'  => array( 'bulk_products', 'bulk_orders' ),
			'analytics'  => array( 'analytics_overview', 'analytics_revenue', 'analytics_products', 'analytics_categories', 'analytics_coupons', 'analytics_taxes', 'analytics_customers', 'analytics_insights' ),
			'alerts'     => array( 'alerts_view', 'alerts_test', 'alerts_edit' ),
			'blocklist'  => array( 'blocklist_view', 'blocklist_add', 'blocklist_delete', 'blocklist_settings' ),
			'receipts'   => array( 'receipts_print', 'receipts_edit' ),
			'general'    => array( 'modules_toggle', 'languages_manage', 'settings_edit' ),
			'users'      => array( 'users_view', 'users_add', 'users_edit', 'users_delete' ),
			'roles'      => array( 'roles_view', 'roles_add', 'roles_edit', 'roles_delete' ),
		);
	}

	/**
	 * Every permission: key => group.
	 *
	 * @return array<string, string>
	 */
	public static function keys(): array {
		$out = array();
		foreach ( self::groups() as $group => $keys ) {
			foreach ( $keys as $key ) {
				$out[ $key ] = $group;
			}
		}

		return $out;
	}

	/**
	 * The ten keys older lists were made of, and the keys each one stands for now.
	 *
	 * @return array<string, string[]>
	 */
	private static function legacy(): array {
		return array(
			'analytics'     => self::groups()['analytics'],
			'stock'         => array( 'stock_view', 'stock_history' ),
			'blocklist'     => self::groups()['blocklist'],
			'alerts'        => self::groups()['alerts'],
			'delivery'      => self::groups()['delivery'],
			'checkout'      => self::groups()['checkout'],
			'bulk_edit'     => self::groups()['bulk_edit'],
			'delete_orders' => array( 'orders_delete' ),
			'edit_prices'   => array( 'products_edit_price', 'stock_adjust' ),
			'settings'      => array( 'modules_toggle', 'languages_manage', 'settings_edit', 'checkout_edit', 'delivery_edit', 'alerts_edit', 'blocklist_settings', 'receipts_edit' ),
		);
	}

	/**
	 * A list of keys as the current catalogue understands it: old keys are spelled out, unknown ones dropped, and the
	 * order is the catalogue's.
	 *
	 * @param array<int|string, mixed> $keys Keys, old or new.
	 * @return string[]
	 */
	public static function normalize( array $keys ): array {
		$legacy = self::legacy();
		$have   = array();

		foreach ( array_map( 'strval', $keys ) as $key ) {
			foreach ( $legacy[ $key ] ?? array( $key ) as $new ) {
				$have[ $new ] = true;
			}
		}

		return array_values( array_intersect( array_keys( self::keys() ), array_keys( $have ) ) );
	}

	/**
	 * The permission that lets a module's settings be read (its screen), '' when none.
	 */
	public static function for_module( string $module_id ): string {
		$view = array(
			'dashboard'     => 'dashboard_view',
			'products'      => 'products_view',
			'products-pro'  => 'products_view',
			'analytics'     => 'analytics_overview',
			'analytics-pro' => 'analytics_overview',
			'order-filters' => 'orders_view',
			'stock'         => 'stock_view',
			'stock-history' => 'stock_history',
			'fake-order'    => 'blocklist_view',
			'push'          => 'alerts_view',
			'shipping'      => 'delivery_view',
			'courier-score' => 'delivery_view',
			'customers'     => 'customers_view',
			'import-export' => 'transfer_export',
			'coupons'       => 'coupons_view',
			'checkout'      => 'checkout_view',
			'receipts'      => 'receipts_print',
			'receipts-pro'  => 'receipts_print',
		);

		return $view[ $module_id ] ?? '';
	}

	/**
	 * The permission that lets a module's settings be changed.
	 */
	public static function edit_for_module( string $module_id ): string {
		$edit = array(
			'fake-order'   => 'blocklist_settings',
			'push'         => 'alerts_edit',
			'shipping'     => 'delivery_edit',
			'checkout'     => 'checkout_edit',
			'receipts'     => 'receipts_edit',
			'receipts-pro' => 'receipts_edit',
		);

		return $edit[ $module_id ] ?? 'settings_edit';
	}

	/**
	 * May the person open this screen of the panel? Used to leave a screen out of the menu. A screen no permission
	 * names is open to everybody.
	 */
	public static function nav_allowed( string $route ): bool {
		$map = array(
			'/orders'               => array( 'orders_view' ),
			'/products'             => array( 'products_view' ),
			'/products/new'         => array( 'products_add' ),
			'/products/categories'  => array( 'terms_view' ),
			'/products/brands'      => array( 'terms_view' ),
			'/products/import'      => array( 'products_import' ),
			'/products/attributes'  => array( 'attributes_view' ),
			'/stock'                => array( 'stock_view' ),
			'/stock-history'        => array( 'stock_history' ),
			'/delivery'             => array( 'delivery_view' ),
			'/customers'            => array( 'customers_view' ),
			'/import-export'        => array( 'transfer_export', 'transfer_import' ),
			'/coupons'              => array( 'coupons_view' ),
			'/checkout'             => array( 'checkout_view' ),
			'/bulk'                 => array( 'bulk_products', 'bulk_orders' ),
			'/analytics'            => array( 'analytics_overview' ),
			'/analytics/revenue'    => array( 'analytics_revenue' ),
			'/analytics/products'   => array( 'analytics_products' ),
			'/analytics/categories' => array( 'analytics_categories' ),
			'/analytics/coupons'    => array( 'analytics_coupons' ),
			'/analytics/taxes'      => array( 'analytics_taxes' ),
			'/analytics/customers'  => array( 'analytics_customers' ),
			'/analytics/insights'   => array( 'analytics_insights' ),
			'/alerts'               => array( 'alerts_view' ),
			'/blocklist'            => array( 'blocklist_view' ),
			'/receipts'             => array( 'receipts_print' ),
		);

		if ( ! isset( $map[ $route ] ) ) {
			return true;
		}
		foreach ( $map[ $route ] as $key ) {
			if ( self::allows( $key ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Is this permission allowed for the user (the current one by default)?
	 */
	public static function allows( string $key, int $user_id = 0 ): bool {
		$user_id = $user_id ? $user_id : get_current_user_id();

		if ( $user_id && ( user_can( $user_id, 'manage_options' ) || is_super_admin( $user_id ) ) ) {
			return true;
		}

		if ( self::is_view_only( $user_id ) ) {
			return in_array( $key, self::view_keys(), true );
		}

		return ! in_array( $key, self::denied( $user_id ), true );
	}

	/**
	 * Is the account view-only? It may look at every screen and change nothing, whatever permissions are added later:
	 * the list is what it MAY do (view_keys), not what is switched off. Administrators are never view-only.
	 */
	public static function is_view_only( int $user_id = 0 ): bool {
		$user_id = $user_id ? $user_id : get_current_user_id();

		if ( ! $user_id || user_can( $user_id, 'manage_options' ) || is_super_admin( $user_id ) ) {
			return false;
		}

		return (bool) get_user_meta( $user_id, self::VIEW_ONLY, true );
	}

	public static function set_view_only( int $user_id, bool $on ): void {
		if ( $on ) {
			update_user_meta( $user_id, self::VIEW_ONLY, 1 );

			return;
		}
		delete_user_meta( $user_id, self::VIEW_ONLY );
	}

	/**
	 * The only permissions a view-only account has: looking at screens (and printing what is on them). Anything that
	 * adds, edits, deletes, adjusts, imports, exports, tests an alert, asks a courier or manages people is not here.
	 *
	 * @return string[]
	 */
	public static function view_keys(): array {
		$keys = array();

		foreach ( array_keys( self::keys() ) as $key ) {
			if ( in_array( $key, self::OPTIN, true ) ) {
				continue;
			}
			if ( preg_match( '/_view$/', $key ) || 0 === strpos( $key, 'analytics_' ) || in_array( $key, array( 'stock_history', 'receipts_print' ), true ) ) {
				$keys[] = $key;
			}
		}

		return $keys;
	}

	/**
	 * Is any of these permissions allowed for the user (the current one by default)?
	 *
	 * @param string[] $keys Permissions.
	 */
	public static function allows_any( array $keys, int $user_id = 0 ): bool {
		foreach ( $keys as $key ) {
			if ( self::allows( $key, $user_id ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return string[] Denied keys (only known ones). The opt-in keys count as denied until they were granted.
	 */
	public static function denied( int $user_id ): array {
		$saved   = $user_id ? get_user_meta( $user_id, self::META, true ) : array();
		$granted = $user_id ? get_user_meta( $user_id, self::GRANTED, true ) : array();
		$denied  = is_array( $saved ) ? $saved : array();

		return self::normalize( array_merge( $denied, array_diff( self::OPTIN, is_array( $granted ) ? $granted : array() ) ) );
	}

	/**
	 * @param string[] $denied Keys to deny; anything unknown is dropped. An empty list gives full access again (the
	 *                         opt-in keys included: leave them out of the list to grant them).
	 */
	public static function save( int $user_id, array $denied ): void {
		$clean   = self::normalize( $denied );
		$granted = array_values( array_diff( self::OPTIN, $clean ) );
		$clean   = array_values( array_diff( $clean, self::OPTIN ) );

		if ( $clean ) {
			update_user_meta( $user_id, self::META, $clean );
		} else {
			delete_user_meta( $user_id, self::META );
		}
		if ( $granted ) {
			update_user_meta( $user_id, self::GRANTED, $granted );
		} else {
			delete_user_meta( $user_id, self::GRANTED );
		}
	}

	/**
	 * Hook the gate. Called once from the plugin's start.
	 */
	public static function hooks(): void {
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'gate' ), 10, 3 );
		add_filter( 'wp_authenticate_user', array( __CLASS__, 'block_inactive' ) );
		add_filter( 'rest_authentication_errors', array( __CLASS__, 'block_inactive_rest' ), 100 );
	}

	/**
	 * Whether the account may sign in (every account until it is switched off in User management).
	 */
	public static function is_active( int $user_id ): bool {
		return ! get_user_meta( $user_id, self::INACTIVE, true );
	}

	/**
	 * Switch an account off or on. Switching off also signs the person out everywhere.
	 */
	public static function set_active( int $user_id, bool $active ): void {
		if ( $active ) {
			delete_user_meta( $user_id, self::INACTIVE );

			return;
		}
		update_user_meta( $user_id, self::INACTIVE, 1 );
		\WP_Session_Tokens::get_instance( $user_id )->destroy_all();
	}

	/**
	 * Refuse the sign-in of an account that is switched off.
	 *
	 * @param \WP_User|\WP_Error $user User or error from the earlier checks.
	 * @return \WP_User|\WP_Error
	 */
	public static function block_inactive( $user ) {
		if ( $user instanceof \WP_User && ! self::is_active( $user->ID ) ) {
			return new \WP_Error( 'stcp_inactive', __( 'This account is switched off. Ask an administrator.', 'storecockpit' ) );
		}

		return $user;
	}

	/**
	 * Refuse the REST requests of an account that is switched off. An application password signs in without
	 * wp_authenticate_user, so the sign-in check alone would leave the account working.
	 *
	 * @param mixed $result Result of the earlier authentication checks.
	 * @return mixed
	 */
	public static function block_inactive_rest( $result ) {
		$user_id = get_current_user_id();

		if ( $user_id && ! self::is_active( $user_id ) ) {
			return new \WP_Error( 'stcp_inactive', __( 'This account is switched off. Ask an administrator.', 'storecockpit' ), array( 'status' => rest_authorization_required_code() ) );
		}

		return $result;
	}

	/**
	 * Refuse a StoreCockpit request the person may not make.
	 *
	 * @param mixed            $result  Pre-dispatch result (null to carry on).
	 * @param \WP_REST_Server  $server  Server.
	 * @param \WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function gate( $result, $server, $request ) {
		if ( null !== $result || ! $request instanceof \WP_REST_Request ) {
			return $result;
		}

		$route = (string) $request->get_route();
		if ( 0 !== strpos( $route, '/storecockpit/v1/' ) ) {
			return $result;
		}

		if ( ! is_user_logged_in() ) {
			return $result;
		}
		// A view-only account only reads: every request that is not a plain read is refused, whatever the route.
		if ( self::is_view_only() && ! in_array( $request->get_method(), array( 'GET', 'HEAD' ), true ) ) {
			return new \WP_Error(
				'stcp_forbidden',
				__( 'This account can only look. Ask the site administrator.', 'storecockpit' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}
		foreach ( self::required( $request->get_method(), substr( $route, strlen( '/storecockpit/v1' ) ), $request ) as $key ) {
			if ( ! self::allows( $key ) ) {
				return new \WP_Error(
					'stcp_forbidden',
					__( 'Your account is not allowed to do this. Ask the site administrator.', 'storecockpit' ),
					array( 'status' => rest_authorization_required_code() )
				);
			}
		}

		return $result;
	}

	/**
	 * The permissions a request needs (none: nothing beyond the route's own checks). Every one of them must be allowed.
	 *
	 * @param string           $method  HTTP method.
	 * @param string           $path    Route below the namespace, with a leading slash.
	 * @param \WP_REST_Request $request Request (for the body).
	 * @return string[]
	 */
	public static function required( string $method, string $path, \WP_REST_Request $request ): array {
		$write = 'GET' !== $method;
		$body  = $write ? (array) $request->get_json_params() : array();
		$price = array( 'regular_price', 'sale_price', 'stock_quantity', 'stock_status', 'cost_price' );

		// Orders: to the trash, back out of it and for good (one at a time and in bulk), status and notes, the list.
		if ( ( 'DELETE' === $method && preg_match( '#^/orders/\d+$#', $path ) ) || preg_match( '#^/orders/(\d+/)?(restore|purge)$#', $path ) ) {
			return array( 'orders_delete' );
		}
		if ( preg_match( '#^/bulk/orders/(trash|restore|purge)$#', $path ) ) {
			return array( 'bulk_orders', 'orders_delete' );
		}
		if ( '/bulk/orders/status' === $path ) {
			return array( 'bulk_orders', 'orders_edit' );
		}
		if ( $write && preg_match( '#^/orders/\d+/(status|notes)$#', $path ) ) {
			return array( 'orders_edit' );
		}
		if ( '/coupons/code' === $path ) {
			return array( 'coupons_edit' );
		}
		if ( 'DELETE' === $method && preg_match( '#^/coupons/\d+$#', $path ) ) {
			return array( 'coupons_delete' );
		}
		if ( preg_match( '#^/coupons(/|$)#', $path ) ) {
			return array( $write ? 'coupons_edit' : 'coupons_view' );
		}
		if ( '/transfer/state' === $path ) {
			return array();
		}
		if ( '/transfer/settings/import' === $path ) {
			return array( 'transfer_import', 'modules_toggle' );
		}
		// A file moves the same data a screen shows or changes, so it needs that screen's permission as well.
		if ( '/transfer/coupons/export' === $path ) {
			return array( 'transfer_export', 'coupons_view' );
		}
		if ( '/transfer/coupons/import' === $path ) {
			return array( 'transfer_import', 'coupons_edit' );
		}
		if ( '/transfer/customers/export' === $path ) {
			return array( 'transfer_export', 'customers_view' );
		}
		if ( '/transfer/tags/import' === $path ) {
			return array( 'transfer_import', 'customers_tag' );
		}
		if ( preg_match( '#^/transfer/[a-z]+/export$#', $path ) ) {
			return array( 'transfer_export' );
		}
		if ( preg_match( '#^/transfer/[a-z]+/import$#', $path ) ) {
			return array( 'transfer_import' );
		}
		if ( preg_match( '#^/orders/filters(/f[a-z0-9]+)?$#', $path ) ) {
			return array( 'orders_view' );
		}
		if ( preg_match( '#^/orders/\d+/customer-tag$#', $path ) || '/customers/tag' === $path ) {
			return array( 'customers_tag' );
		}
		if ( preg_match( '#^/customers$#', $path ) ) {
			return array( 'customers_view' );
		}
		if ( preg_match( '#^/orders/\d+/score$#', $path ) ) {
			return array( 'delivery_score' );
		}
		if ( ! $write && preg_match( '#^/orders(/\d+)?$#', $path ) ) {
			return array( 'orders_view' );
		}
		if ( 0 === strpos( $path, '/dashboard' ) ) {
			return array( 'dashboard_view' );
		}

		// Products: attributes, categories and brands first (they live under /products too).
		if ( preg_match( '#^/products/attributes(/\d+)?(/values(/\d+)?)?$#', $path ) ) {
			if ( ! $write ) {
				return array( 'attributes_view' );
			}
			if ( '/products/attributes' === $path ) {
				return array( 'attributes_add' );
			}

			return array( 'DELETE' === $method && preg_match( '#^/products/attributes/\d+$#', $path ) ? 'attributes_delete' : 'attributes_edit' );
		}
		if ( preg_match( '#^/products/terms/[a-z_-]+(/\d+)?$#', $path ) ) {
			if ( ! $write ) {
				return array( 'terms_view' );
			}
			if ( 'DELETE' === $method ) {
				return array( 'terms_delete' );
			}

			return array( preg_match( '#/\d+$#', $path ) ? 'terms_edit' : 'terms_add' );
		}
		if ( '/products/export' === $path ) {
			return array( 'products_export' );
		}
		if ( 0 === strpos( $path, '/products/import' ) ) {
			return array( 'products_import', 'products_edit_price' ); // The file sets prices, sale prices, cost and stock.
		}
		if ( 'DELETE' === $method && preg_match( '#^/products/\d+$#', $path ) ) {
			return array( 'products_delete' );
		}
		if ( $write && preg_match( '#^/products/\d+(/details)?$#', $path ) ) {
			$keys = array();
			if ( array_intersect( $price, array_keys( $body ) ) ) {
				$keys[] = 'products_edit_price';
			}
			if ( array_diff( array_keys( $body ), $price ) || ! $keys ) {
				$keys[] = 'products_edit';
			}

			return $keys;
		}
		if ( 'POST' === $method && '/products' === $path ) {
			// A cost price on a new product is a price change like any other.
			return '' !== trim( (string) ( $body['cost_price'] ?? '' ) ) ? array( 'products_add', 'products_edit_price' ) : array( 'products_add' );
		}
		if ( '/products/form' === $path ) {
			return array( 'products_add' );
		}
		if ( ! $write && preg_match( '#^/products(/\d+/details)?$#', $path ) ) {
			return array( 'products_view' );
		}

		// Bulk edit: the tool itself, and the price or stock part of it also needs the price permission.
		if ( '/bulk/products' === $path ) {
			$action = (string) ( $body['action'] ?? '' );
			$keys   = array( 'bulk_products' );
			if ( 0 === strpos( $action, 'price_' ) || 0 === strpos( $action, 'stock_' ) ) {
				$keys[] = 'products_edit_price';
			}

			return $keys;
		}
		if ( 0 === strpos( $path, '/bulk/print' ) ) {
			return array( 'receipts_print' );
		}

		// Stock.
		if ( $write && preg_match( '#^/stock/\d+/adjust$#', $path ) ) {
			return array( 'stock_adjust' );
		}
		if ( preg_match( '#^/stock-history(/|$)#', $path ) ) {
			return array( 'stock_history' );
		}
		if ( preg_match( '#^/stock(/|$)#', $path ) ) {
			return array( 'stock_view' );
		}

		// Delivery.
		if ( preg_match( '#^/shipping(/|$)#', $path ) ) {
			return array( $write ? 'delivery_edit' : 'delivery_view' );
		}

		// Analytics: one permission for each report.
		if ( '/analytics/payments' === $path ) {
			return array( 'analytics_overview' );
		}
		if ( preg_match( '#^/analytics/([a-z]+)$#', $path, $found ) ) {
			return array( 'analytics_' . $found[1] );
		}

		// Alerts.
		if ( preg_match( '#^/(email-alerts|push)/test$#', $path ) ) {
			return array( 'alerts_test' );
		}
		if ( preg_match( '#^/(email-alerts/state|push/(state|devices|subscribe|unsubscribe))#', $path ) ) {
			return array( 'alerts_view' );
		}

		// Blocklist.
		if ( preg_match( '#^/blocklist(/order)?(/\d+)?$#', $path ) ) {
			if ( 'DELETE' === $method ) {
				return array( 'blocklist_delete' );
			}

			return array( $write ? 'blocklist_add' : 'blocklist_view' );
		}

		// Switching modules on or off, languages, and the settings screens (each follows its module).
		if ( $write && preg_match( '#^/modules(/|$)#', $path ) ) {
			return array( 'modules_toggle' );
		}
		if ( $write && preg_match( '#^/languages(/|$)#', $path ) ) {
			return array( 'languages_manage' );
		}
		if ( preg_match( '#^/settings/([a-z0-9_-]+)$#', $path, $found ) ) {
			if ( $write ) {
				return array( self::edit_for_module( $found[1] ) );
			}
			$key = self::for_module( $found[1] );

			return '' !== $key ? array( $key ) : array();
		}

		return array();
	}
}
