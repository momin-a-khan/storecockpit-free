<?php
/**
 * Registers modules and keeps track of which are enabled.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit;

defined( 'ABSPATH' ) || exit;

final class ModuleManager {

	const OPTION       = 'stcp_enabled_modules';
	const KNOWN_OPTION = 'stcp_known_modules';

	/**
	 * @var array<string, Module>|null
	 */
	private $modules = null;

	/**
	 * Built-in module classes. Add-ons can add more through the `stcp_modules` filter.
	 *
	 * @return string[]
	 */
	private static function builtin(): array {
		return array(
			// The order here is the order of the menu: Dashboard (always first), then the daily work (Orders, which is the
			// Dashboard module's list, Customers), the catalog (Products, Stock, Stock history, Bulk edit, Import and
			// export), selling (Coupons, Delivery, Checkout), Analytics, protection and messages (Blocklist, Alerts), and
			// the settings (Receipts, User management); Modules comes last.
			\StoreCockpit\Modules\Dashboard\Module::class,
			\StoreCockpit\Modules\Customers\Module::class,
			\StoreCockpit\Modules\OrderFilters\Module::class,
			\StoreCockpit\Modules\Products\Module::class,
			\StoreCockpit\Modules\ProductsPro\Module::class,
			\StoreCockpit\Modules\Stock\Module::class,
			\StoreCockpit\Modules\StockHistory\Module::class,
			\StoreCockpit\Modules\BulkEdit\Module::class,
			\StoreCockpit\Modules\ImportExport\Module::class,
			\StoreCockpit\Modules\Coupons\Module::class,
			\StoreCockpit\Modules\Shipping\Module::class,
			\StoreCockpit\Modules\CourierScore\Module::class,
			\StoreCockpit\Modules\Checkout\Module::class,
			\StoreCockpit\Modules\Analytics\Module::class,
			\StoreCockpit\Modules\AnalyticsPro\Module::class,
			\StoreCockpit\Modules\FakeOrder\Module::class,
			\StoreCockpit\Modules\Push\Module::class,
			\StoreCockpit\Modules\Receipts\Module::class,
			\StoreCockpit\Modules\ReceiptsPro\Module::class,
			\StoreCockpit\Modules\Team\Module::class,
		);
	}

	/**
	 * All registered modules, keyed by id.
	 *
	 * @return array<string, Module>
	 */
	public function all(): array {
		if ( null !== $this->modules ) {
			return $this->modules;
		}

		$this->modules = array();

		foreach ( (array) apply_filters( 'stcp_modules', self::builtin() ) as $item ) {
			$module = is_string( $item ) && class_exists( $item ) ? new $item() : $item;

			if ( $module instanceof Module ) {
				$this->modules[ $module->id() ] = $module;
			}
		}

		return $this->modules;
	}

	public function get( string $id ): ?Module {
		$all = $this->all();

		return $all[ $id ] ?? null;
	}

	/**
	 * Ids switched on by default, used on first activation.
	 *
	 * @return string[]
	 */
	public static function default_enabled_ids(): array {
		$manager = new self();
		$ids     = array();

		foreach ( $manager->all() as $id => $module ) {
			if ( $module->default_enabled() ) {
				$ids[] = $id;
			}
		}

		return $ids;
	}

	/**
	 * Ids of enabled modules (only ones that are actually registered).
	 *
	 * @return string[]
	 */
	public function enabled_ids(): array {
		$saved = get_option( self::OPTION );

		if ( ! is_array( $saved ) ) {
			$saved = self::default_enabled_ids();
		}

		// The Reports module became part of Analytics: whoever had Reports on keeps the figures.
		if ( in_array( 'reports', $saved, true ) && ! in_array( 'analytics', $saved, true ) ) {
			$saved[] = 'analytics';
		}

		return array_values( array_intersect( array_map( 'strval', $saved ), array_keys( $this->all() ) ) );
	}

	public function is_enabled( string $id ): bool {
		return in_array( $id, $this->enabled_ids(), true );
	}

	/**
	 * Switch a module on or off.
	 *
	 * @return true|\WP_Error
	 */
	public function set_enabled( string $id, bool $enabled ) {
		$module = $this->get( $id );

		if ( null === $module ) {
			return new \WP_Error( 'stcp_module_not_found', __( 'This module does not exist.', 'storecockpit' ), array( 'status' => 404 ) );
		}

		$ids = $this->enabled_ids();

		if ( $enabled && '' !== $module->unavailable_reason() ) {
			return new \WP_Error( 'stcp_module_unavailable', $module->unavailable_reason(), array( 'status' => 409 ) );
		}

		if ( $enabled ) {
			foreach ( $module->requires() as $required ) {
				if ( ! in_array( $required, $ids, true ) ) {
					return new \WP_Error(
						'stcp_module_requires',
						sprintf(
							/* translators: %s: module name */
							__( 'Switch on "%s" first.', 'storecockpit' ),
							$this->title_of( $required )
						),
						array( 'status' => 409 )
					);
				}
			}
			$ids[] = $id;
		} else {
			foreach ( $ids as $other_id ) {
				$other = $this->get( $other_id );
				if ( $other && in_array( $id, $other->requires(), true ) ) {
					return new \WP_Error(
						'stcp_module_required_by',
						sprintf(
							/* translators: %s: module name */
							__( 'Switch off "%s" first, because it needs this module.', 'storecockpit' ),
							$other->title()
						),
						array( 'status' => 409 )
					);
				}
			}
			$ids = array_diff( $ids, array( $id ) );
		}

		update_option( self::OPTION, array_values( array_unique( $ids ) ) );

		return true;
	}

	/**
	 * Boot every enabled module whose requirements are met. Disabled modules are never touched.
	 */
	public function boot(): void {
		$this->enable_new_modules();
		$enabled = $this->enabled_ids();

		foreach ( $enabled as $id ) {
			$module = $this->get( $id );

			if ( null === $module || array_diff( $module->requires(), $enabled ) || '' !== $module->unavailable_reason() ) {
				continue;
			}

			$defaults = $module->settings_defaults();
			if ( $defaults ) {
				add_filter(
					'stcp_settings_defaults_' . $id,
					static function () use ( $defaults ) {
						return $defaults;
					}
				);
			}

			$module->boot();
		}
	}

	/**
	 * Modules seen for the first time (a plugin update, or Pro adding one) are switched on once if they
	 * are on by default; after that the owner's choice is respected.
	 */
	private function enable_new_modules(): void {
		$known = get_option( self::KNOWN_OPTION );
		$known = is_array( $known ) ? $known : array();
		$new   = array_diff( array_keys( $this->all() ), $known );

		if ( ! $new ) {
			return;
		}

		$saved = get_option( self::OPTION );
		$ids   = is_array( $saved ) ? $saved : array();

		foreach ( $new as $id ) {
			if ( $this->all()[ $id ]->default_enabled() ) {
				$ids[] = $id;
			}
		}

		update_option( self::OPTION, array_values( array_unique( $ids ) ) );
		update_option( self::KNOWN_OPTION, array_keys( $this->all() ) );
	}

	/**
	 * Translated strings of all enabled modules.
	 *
	 * @return array<string, string>
	 */
	public function strings(): array {
		$strings = array();

		foreach ( $this->enabled_ids() as $id ) {
			$module = $this->get( $id );
			if ( $module ) {
				$strings = array_merge( $strings, $module->strings() );
			}
		}

		return $strings;
	}

	/**
	 * Module list for the panel (REST and initial page data).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function describe(): array {
		$enabled = $this->enabled_ids();
		$list    = array();

		foreach ( $this->all() as $id => $module ) {
			$is_on  = in_array( $id, $enabled, true ) && '' === $module->unavailable_reason();
			$list[] = array(
				'id'            => $id,
				'title'         => $module->title(),
				'description'   => $module->description(),
				'icon'          => $module->icon(),
				'pro'           => $module->is_pro(),
				'blocked'       => $module->unavailable_reason(),
				'enabled'       => $is_on,
				'requires'      => $module->requires(),
				'nav'           => $is_on ? self::permitted( $this->nav_of( $module ) ) : array(),
				'data'          => $is_on ? $module->client_data() : array(),
				'homeComponent' => $is_on ? $module->home_component() : '',
				'homeScript'    => $is_on && $module->home_component() ? $module->script_url() : '',
				'extensions'    => $is_on ? $module->extensions() : array(),
				'script'        => $is_on && $module->extensions() ? $module->script_url() : '',
			);
		}

		$list = $this->attach_children( $list );

		// The Lite build shows the paid modules locked: a name and a line, no code behind them.
		foreach ( Edition::locked() as $locked ) {
			$list[] = array_merge(
				$locked,
				array(
					'pro'           => true,
					'locked'        => true,
					'blocked'       => '',
					'enabled'       => false,
					'requires'      => array(),
					'nav'           => array(),
					'data'          => array(),
					'homeComponent' => '',
					'homeScript'    => '',
					'extensions'    => array(),
					'script'        => '',
				)
			);
		}

		return $list;
	}

	/**
	 * Menu entries that name a `parent` (a module adding a sub-menu item to another module's section) are moved under
	 * that entry, after the item named in `after` or at the end.
	 *
	 * @param array<int, array<string, mixed>> $rows Module rows from describe().
	 * @return array<int, array<string, mixed>>
	 */
	private function attach_children( array $rows ): array {
		$pending = array();

		foreach ( $rows as $row_index => $row ) {
			foreach ( $row['nav'] as $item_index => $item ) {
				if ( isset( $item['parent'] ) ) {
					$pending[] = $item;
					unset( $rows[ $row_index ]['nav'][ $item_index ] );
				}
			}
			$rows[ $row_index ]['nav'] = array_values( $rows[ $row_index ]['nav'] );
		}

		foreach ( $pending as $child ) {
			$entry = array(
				'label' => $child['label'],
				'route' => $child['route'],
				'icon'  => $child['icon'],
			);

			foreach ( $rows as $row_index => $row ) {
				foreach ( $row['nav'] as $item_index => $item ) {
					if ( $item['route'] !== $child['parent'] ) {
						continue;
					}

					$kids     = isset( $item['children'] ) ? $item['children'] : array();
					$position = count( $kids );

					foreach ( $kids as $kid_index => $kid ) {
						if ( isset( $child['after'] ) && $kid['route'] === $child['after'] ) {
							$position = $kid_index + 1;
						}
					}

					array_splice( $kids, $position, 0, array( $entry ) );
					$rows[ $row_index ]['nav'][ $item_index ]['children'] = $kids;
				}
			}
		}

		return $rows;
	}

	/**
	 * The menu entries the current person may open (User management permissions; see Support\Permissions). An entry
	 * stays when one of its sub-menu entries is open to them.
	 *
	 * @param array<int, array<string, mixed>> $items Menu entries.
	 * @return array<int, array<string, mixed>>
	 */
	private static function permitted( array $items ): array {
		$out = array();

		foreach ( $items as $item ) {
			if ( isset( $item['children'] ) ) {
				$item['children'] = array_values(
					array_filter(
						$item['children'],
						static fn( $child ) => Support\Permissions::nav_allowed( (string) $child['route'] )
					)
				);
				if ( $item['children'] ) {
					$out[] = $item;
					continue;
				}
				unset( $item['children'] );
			}
			if ( Support\Permissions::nav_allowed( (string) $item['route'] ) ) {
				$out[] = $item;
			}
		}

		return $out;
	}

	private function title_of( string $id ): string {
		$module = $this->get( $id );

		return $module ? $module->title() : $id;
	}

	/**
	 * @return array<int, array<string, string>>
	 */
	private function nav_of( Module $module ): array {
		$items = array();

		foreach ( $module->nav() as $entry ) {
			$route = '/' . trim( (string) ( $entry['route'] ?? '' ), '/' );
			if ( '/' === $route ) {
				continue;
			}

			$item = array(
				'label' => (string) ( $entry['label'] ?? $module->title() ),
				'route' => $route,
				'icon'  => (string) ( $entry['icon'] ?? $module->icon() ),
			);

			// A sub-menu item for another module's section (see attach_children()).
			if ( ! empty( $entry['parent'] ) ) {
				$item['parent'] = '/' . trim( (string) $entry['parent'], '/' );
				if ( ! empty( $entry['after'] ) ) {
					$item['after'] = '/' . trim( (string) $entry['after'], '/' );
				}
				$items[] = $item;
				continue;
			}

			// A React screen: its registered name and the script that registers it.
			if ( ! empty( $entry['component'] ) ) {
				$item['component'] = (string) $entry['component'];
				$item['script']    = $module->script_url();
			}

			// Sub-menu entries (shown under this one in the sidebar): label and route, plus an optional icon.
			$children = array();
			foreach ( (array) ( $entry['children'] ?? array() ) as $child ) {
				$child_route = '/' . trim( (string) ( $child['route'] ?? '' ), '/' );
				if ( '/' !== $child_route ) {
					$children[] = array(
						'label' => (string) ( $child['label'] ?? '' ),
						'route' => $child_route,
						'icon'  => (string) ( $child['icon'] ?? $item['icon'] ),
					);
				}
			}
			if ( $children ) {
				$item['children'] = $children;
			}

			$items[] = $item;
		}

		return $items;
	}
}
