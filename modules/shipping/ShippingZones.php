<?php
/**
 * Where the delivery-charge method is switched on in WooCommerce shipping zones, and a one-tap setup.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Shipping;

defined( 'ABSPATH' ) || exit;

final class ShippingZones {

	/**
	 * Zones that use the method.
	 *
	 * @return array<int, array{id: int, name: string, enabled: bool}>
	 */
	public static function status(): array {
		$found = array();
		$zones = array_merge( \WC_Shipping_Zones::get_zones(), array( array( 'id' => 0 ) ) );

		foreach ( $zones as $zone_data ) {
			$zone = new \WC_Shipping_Zone( (int) $zone_data['id'] );

			foreach ( $zone->get_shipping_methods() as $method ) {
				if ( DistrictMethod::ID === $method->id ) {
					$found[] = array(
						'id'      => $zone->get_id(),
						'name'    => $zone->get_zone_name(),
						'enabled' => 'yes' === $method->enabled,
					);
				}
			}
		}

		return $found;
	}

	const MAX_LOCATIONS = 100;

	/**
	 * Every shipping zone in the order WooCommerce checks them, with where it applies and which methods it offers,
	 * ending with the "everywhere else" zone.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		$list  = array();
		$zones = array_values( \WC_Shipping_Zones::get_zones() );

		foreach ( $zones as $zone_data ) {
			$list[] = self::describe( new \WC_Shipping_Zone( (int) $zone_data['id'] ) );
		}
		$list[] = self::describe( new \WC_Shipping_Zone( 0 ) );

		return $list;
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function describe( \WC_Shipping_Zone $zone ): array {
		$methods = array();
		$ours    = false;

		foreach ( $zone->get_shipping_methods() as $method ) {
			$on = 'yes' === $method->enabled;
			if ( DistrictMethod::ID === $method->id ) {
				$ours = $on;
			}
			$methods[] = array(
				'title'   => html_entity_decode( (string) $method->get_title(), ENT_QUOTES, 'UTF-8' ),
				'enabled' => $on,
			);
		}

		// A zone with every continent covers the whole world.
		$continents = array_keys( (array) WC()->countries->get_continents() );
		$chosen     = array();
		foreach ( $zone->get_zone_locations() as $location ) {
			if ( 'continent' === $location->type ) {
				$chosen[] = $location->code;
			}
		}
		$world = $continents && ! array_diff( $continents, $chosen );

		$where = '';
		if ( $zone->get_id() ) {
			$where = $world ? __( 'Everywhere', 'storecockpit' ) : html_entity_decode( wp_strip_all_tags( (string) $zone->get_formatted_location( 6 ) ), ENT_QUOTES, 'UTF-8' );
		}

		return array(
			'id'        => $zone->get_id(),
			'name'      => html_entity_decode( (string) $zone->get_zone_name(), ENT_QUOTES, 'UTF-8' ),
			'where'     => $where,
			'places'    => self::picked( $zone, $world ),
			'postcodes' => self::postcodes_of( $zone ),
			'methods'   => $methods,
			'delivery'  => $ours,
		);
	}

	/**
	 * What a zone covers, in the form the "Zone regions" box works with.
	 *
	 * @return array<int, array{value: string, label: string, kind: string}>
	 */
	private static function picked( \WC_Shipping_Zone $zone, bool $world ): array {
		if ( $world ) {
			return array(
				array(
					'value' => 'everywhere',
					'label' => __( 'Everywhere', 'storecockpit' ),
					'kind'  => 'everywhere',
				),
			);
		}

		$list       = array();
		$countries  = WC()->countries->get_countries();
		$continents = (array) WC()->countries->get_continents();

		foreach ( $zone->get_zone_locations() as $location ) {
			$code = (string) $location->code;

			if ( 'continent' === $location->type ) {
				$list[] = array(
					'value' => 'continent:' . $code,
					'label' => html_entity_decode( (string) ( $continents[ $code ]['name'] ?? $code ), ENT_QUOTES, 'UTF-8' ),
					'kind'  => 'continent',
				);
			} elseif ( 'country' === $location->type ) {
				$list[] = array(
					'value' => 'country:' . $code,
					'label' => html_entity_decode( (string) ( $countries[ $code ] ?? $code ), ENT_QUOTES, 'UTF-8' ),
					'kind'  => 'country',
				);
			} elseif ( 'state' === $location->type ) {
				$parts   = explode( ':', $code, 2 );
				$regions = Rates::regions( $parts[0] );
				$list[]  = array(
					'value' => 'state:' . $code,
					'label' => html_entity_decode( (string) ( $countries[ $parts[0] ] ?? $parts[0] ), ENT_QUOTES, 'UTF-8' ) . ' — ' . html_entity_decode( (string) ( $regions[ $parts[1] ?? '' ] ?? ( $parts[1] ?? '' ) ), ENT_QUOTES, 'UTF-8' ),
					'kind'  => 'state',
				);
			}
		}

		return $list;
	}

	/**
	 * @return string[]
	 */
	private static function postcodes_of( \WC_Shipping_Zone $zone ): array {
		$list = array();

		foreach ( $zone->get_zone_locations() as $location ) {
			if ( 'postcode' === $location->type ) {
				$list[] = (string) $location->code;
			}
		}

		return $list;
	}

	/**
	 * Places a zone can cover, like WooCommerce's "Zone regions" box: continents, countries and the regions inside
	 * countries. With no text it lists the continents and countries; regions need at least two letters.
	 *
	 * @param string $text What the person typed.
	 * @return array<int, array{value: string, label: string, kind: string}>
	 */
	public static function places( string $text ): array {
		$needle = self::lower( trim( $text ) );
		$found  = array();
		$match  = static function ( string $label ) use ( $needle ): bool {
			return '' === $needle || false !== self::position( self::lower( $label ), $needle );
		};

		$everywhere = __( 'Everywhere', 'storecockpit' );
		if ( $match( $everywhere ) ) {
			$found[] = array(
				'value' => 'everywhere',
				'label' => $everywhere,
				'kind'  => 'everywhere',
			);
		}

		foreach ( (array) WC()->countries->get_continents() as $code => $continent ) {
			$label = html_entity_decode( (string) ( $continent['name'] ?? $code ), ENT_QUOTES, 'UTF-8' );
			if ( $match( $label ) ) {
				$found[] = array(
					'value' => 'continent:' . $code,
					'label' => $label,
					'kind'  => 'continent',
				);
			}
		}

		$countries = Rates::countries();

		foreach ( $countries as $code => $name ) {
			$label = html_entity_decode( (string) $name, ENT_QUOTES, 'UTF-8' );
			if ( $match( $label ) ) {
				$found[] = array(
					'value' => 'country:' . $code,
					'label' => $label,
					'kind'  => 'country',
				);
			}
		}

		if ( mb_strlen( $needle ) >= 2 ) {
			foreach ( $countries as $code => $name ) {
				$country = html_entity_decode( (string) $name, ENT_QUOTES, 'UTF-8' );

				foreach ( Rates::regions( $code ) as $state => $state_name ) {
					$plain = html_entity_decode( (string) $state_name, ENT_QUOTES, 'UTF-8' );
					$label = $country . ' — ' . $plain;
					// By the region's own name; with a space typed ("germany ber") by the full label too, so a
					// country's name does not drag in all of its regions.
					if ( $match( $plain ) || ( false !== self::position( $needle, ' ' ) && $match( $country . ' ' . $plain ) ) ) {
						$found[] = array(
							'value' => 'state:' . $code . ':' . $state,
							'label' => $label,
							'kind'  => 'state',
						);
					}
				}
			}
		}

		return array_slice( $found, 0, 40 );
	}

	/**
	 * Checks the places and postcodes a person chose and turns them into WooCommerce locations.
	 *
	 * @param string[] $places    "everywhere", "continent:EU", "country:DE" or "state:US:CA".
	 * @param string[] $postcodes One postcode, wildcard or range each.
	 * @return array{locations: array<int, array{0: string, 1: string}>, covers_own: bool}|\WP_Error
	 */
	private static function locations( array $places, array $postcodes ) {
		$places    = array_values( array_unique( array_map( 'sanitize_text_field', array_map( 'strval', $places ) ) ) );
		$postcodes = array_values( array_unique( array_filter( array_map( 'wc_clean', array_map( 'strval', $postcodes ) ) ) ) );

		if ( ! $places || count( $places ) + count( $postcodes ) > self::MAX_LOCATIONS ) {
			return new \WP_Error( 'stcp_zone_places', __( 'Choose at least one country or region (up to 100).', 'storecockpit' ), array( 'status' => 400 ) );
		}

		$allowed    = Rates::countries();
		$continents = (array) WC()->countries->get_continents();
		$locations  = array();
		$own        = Rates::country();
		$covers_own = false;

		// "Everywhere" is every continent, which is how WooCommerce zones cover the whole world.
		if ( in_array( 'everywhere', $places, true ) ) {
			$places = array_map(
				static function ( $code ) {
					return 'continent:' . $code;
				},
				array_keys( $continents )
			);
		}

		foreach ( $places as $place ) {
			$parts = explode( ':', $place, 3 );
			$type  = $parts[0];
			$code  = $parts[1] ?? '';

			if ( 'continent' === $type && isset( $continents[ $code ] ) ) {
				$locations[] = array( $code, 'continent' );
				$covers_own  = $covers_own || in_array( $own, (array) ( $continents[ $code ]['countries'] ?? array() ), true );
			} elseif ( 'country' === $type && isset( $allowed[ $code ] ) ) {
				$locations[] = array( $code, 'country' );
				$covers_own  = $covers_own || $code === $own;
			} elseif ( 'state' === $type && isset( $parts[2] ) && isset( $allowed[ $code ] ) && isset( Rates::regions( $code )[ $parts[2] ] ) ) {
				$locations[] = array( $code . ':' . $parts[2], 'state' );
				$covers_own  = $covers_own || $code === $own;
			} else {
				return new \WP_Error( 'stcp_zone_places', __( 'One of the regions is not valid.', 'storecockpit' ), array( 'status' => 400 ) );
			}
		}

		foreach ( $postcodes as $postcode ) {
			if ( mb_strlen( $postcode ) > 40 ) {
				return new \WP_Error( 'stcp_zone_postcode', __( 'A postcode is too long.', 'storecockpit' ), array( 'status' => 400 ) );
			}
			$locations[] = array( $postcode, 'postcode' );
		}

		return array(
			'locations'  => $locations,
			'covers_own' => $covers_own,
		);
	}

	/**
	 * @return \WP_Error|string Clean zone name, or an error when it is empty.
	 */
	private static function clean_name( string $name ) {
		$name = mb_substr( sanitize_text_field( $name ), 0, 80 );

		return '' === $name ? new \WP_Error( 'stcp_zone_name', __( 'Give the zone a name.', 'storecockpit' ), array( 'status' => 400 ) ) : $name;
	}

	/**
	 * Switch the delivery-charge method on or off in a zone.
	 */
	private static function set_delivery( \WC_Shipping_Zone $zone, bool $on ): void {
		$instance = 0;
		foreach ( $zone->get_shipping_methods() as $method ) {
			if ( DistrictMethod::ID === $method->id ) {
				$instance = (int) $method->get_instance_id();
			}
		}

		if ( $on && ! $instance ) {
			$zone->add_shipping_method( DistrictMethod::ID );
		} elseif ( ! $on && $instance ) {
			$zone->delete_shipping_method( $instance );
		}
	}

	/**
	 * Add a zone: its name, the places it covers (continents, countries, regions — values from {@see self::places()})
	 * and optional postcodes, and whether the delivery charge is switched on in it. Goes after the existing zones,
	 * because WooCommerce uses the first zone that matches.
	 *
	 * @param string   $name      Zone name.
	 * @param string[] $places    Places.
	 * @param string[] $postcodes Postcodes.
	 * @param bool     $delivery  Add the delivery-charge method.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function create( string $name, array $places, array $postcodes, bool $delivery ) {
		$name = self::clean_name( $name );
		if ( is_wp_error( $name ) ) {
			return $name;
		}

		$parsed = self::locations( $places, $postcodes );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}

		$order = 0;
		foreach ( \WC_Shipping_Zones::get_zones() as $zone_data ) {
			$order = max( $order, (int) $zone_data['zone_order'] + 1 );
		}

		$zone = new \WC_Shipping_Zone();
		$zone->set_zone_name( $name );
		$zone->set_zone_order( $order );

		foreach ( $parsed['locations'] as $location ) {
			$zone->add_location( $location[0], $location[1] );
		}
		$zone->save();

		if ( $delivery ) {
			$zone->add_shipping_method( DistrictMethod::ID );
		}

		return array(
			'zone'             => self::describe( $zone ),
			'delivery_applies' => $parsed['covers_own'],
		);
	}

	/**
	 * A zone by id, or null when there is none (WooCommerce throws for an unknown id).
	 */
	private static function load( int $id ): ?\WC_Shipping_Zone {
		try {
			$zone = new \WC_Shipping_Zone( $id );
		} catch ( \Exception $e ) {
			return null;
		}

		return $id && ! $zone->get_id() ? null : $zone;
	}

	/**
	 * Change a zone. The "everywhere else" zone (id 0) has no name or places of its own: only its delivery charge can
	 * be switched.
	 *
	 * @param int                  $id   Zone id.
	 * @param array<string, mixed> $body Name, places, postcodes, delivery.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function update( int $id, array $body ) {
		$zone = self::load( $id );

		if ( ! $zone ) {
			return new \WP_Error( 'stcp_zone_not_found', __( 'This zone does not exist.', 'storecockpit' ), array( 'status' => 404 ) );
		}

		$covers = true;

		if ( $id ) {
			$name = self::clean_name( (string) ( $body['name'] ?? '' ) );
			if ( is_wp_error( $name ) ) {
				return $name;
			}

			$parsed = self::locations( (array) ( $body['places'] ?? array() ), (array) ( $body['postcodes'] ?? array() ) );
			if ( is_wp_error( $parsed ) ) {
				return $parsed;
			}

			$zone->set_zone_name( $name );
			$zone->clear_locations();
			foreach ( $parsed['locations'] as $location ) {
				$zone->add_location( $location[0], $location[1] );
			}
			$zone->save();
			$covers = $parsed['covers_own'];
		}

		self::set_delivery( $zone, ! empty( $body['delivery'] ) );

		return array(
			'zone'             => self::describe( new \WC_Shipping_Zone( $id ) ),
			'delivery_applies' => $covers,
		);
	}

	/**
	 * Put the zones in a new order (WooCommerce uses the first zone that matches an address). `$ids` must be exactly
	 * the existing zones, without the "everywhere else" zone, which is always last.
	 *
	 * @param int[] $ids Zone ids, first to last.
	 * @return true|\WP_Error
	 */
	public static function reorder( array $ids ) {
		$ids      = array_values( array_map( 'intval', $ids ) );
		$existing = array();

		foreach ( \WC_Shipping_Zones::get_zones() as $zone_data ) {
			$existing[ (int) $zone_data['id'] ] = (int) $zone_data['zone_order'];
		}

		$known = array_keys( $existing );
		sort( $known );
		$given = $ids;
		sort( $given );

		if ( $known !== $given ) {
			return new \WP_Error( 'stcp_zone_list_changed', __( 'The list of zones has changed. Reload the page and try again.', 'storecockpit' ), array( 'status' => 409 ) );
		}

		foreach ( $ids as $position => $id ) {
			if ( $existing[ $id ] !== $position ) {
				$zone = self::load( $id );
				if ( $zone ) {
					$zone->set_zone_order( $position );
					$zone->save();
				}
			}
		}

		return true;
	}

	/**
	 * Delete a zone with its methods. The "everywhere else" zone cannot be deleted.
	 *
	 * @return true|\WP_Error
	 */
	public static function delete( int $id ) {
		if ( ! $id ) {
			return new \WP_Error( 'stcp_zone_protected', __( 'The zone for everywhere else cannot be deleted.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		$zone = self::load( $id );
		if ( ! $zone ) {
			return new \WP_Error( 'stcp_zone_not_found', __( 'This zone does not exist.', 'storecockpit' ), array( 'status' => 404 ) );
		}

		$zone->delete();

		return true;
	}

	/**
	 * Add the method to the zone that WooCommerce would pick for an address in the chosen country (first by order), creating a
	 * zone named after the country only if no zone covers it. A zone with no regions covers everywhere, so it counts.
	 * Other methods and zones are left alone.
	 *
	 * @return array<string, mixed> What was done, for the owner to read.
	 */
	public static function setup(): array {
		$country   = Rates::country();
		$target    = null;
		$continent = (string) WC()->countries->get_continent_code_for_country( $country );

		foreach ( \WC_Shipping_Zones::get_zones() as $zone_data ) {
			$zone      = new \WC_Shipping_Zone( (int) $zone_data['id'] );
			$locations = $zone->get_zone_locations();

			if ( ! $locations ) {
				$target = $zone;
				break;
			}

			foreach ( $locations as $location ) {
				if ( ( 'country' === $location->type && $country === $location->code ) || ( 'continent' === $location->type && $continent === $location->code ) ) {
					$target = $zone;
					break 2;
				}
			}
		}

		$created = false;
		if ( null === $target ) {
			$target = new \WC_Shipping_Zone();
			$target->set_zone_name( Rates::country_name( $country ) );
			$target->add_location( $country, 'country' );
			$target->save();
			$created = true;
		}

		$already = false;
		foreach ( $target->get_shipping_methods() as $method ) {
			if ( DistrictMethod::ID === $method->id ) {
				$already = true;
			}
		}
		if ( ! $already ) {
			$target->add_shipping_method( DistrictMethod::ID );
		}

		$others = array();
		foreach ( $target->get_shipping_methods( true ) as $method ) {
			if ( DistrictMethod::ID !== $method->id ) {
				$others[] = $method->get_method_title();
			}
		}

		return array(
			'zone'          => $target->get_zone_name(),
			'created'       => $created,
			'already'       => $already,
			'other_methods' => $others,
		);
	}

	/**
	 * Lower case that also works on a host without the mbstring extension.
	 */
	private static function lower( string $text ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
	}

	/**
	 * Position of a text inside another (false when it is not there); works without the mbstring extension.
	 *
	 * @return int|false
	 */
	private static function position( string $haystack, string $needle ) {
		return function_exists( 'mb_strpos' ) ? mb_strpos( $haystack, $needle ) : strpos( $haystack, $needle );
	}
}
