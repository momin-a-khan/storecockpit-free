<?php
/**
 * The blocklist table: phone numbers, IP addresses and email addresses that may not order.
 *
 * Every query below is on our own table, fully prepared. Lookups are cached in the object cache and the cache
 * is invalidated by changing the group's "last changed" marker on every write.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\FakeOrder;

use StoreCockpit\Support\Phone;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; reads are cached where they run per checkout, writes invalidate the cache.

final class Blocklist {

	const TYPES = array( 'phone', 'ip', 'email' );
	const CACHE = 'stcp_blocklist';

	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'stcp_blocklist';
	}

	/**
	 * Canonical form of a value, or '' when it is not valid for the type.
	 */
	public static function normalize( string $type, string $value ): string {
		$value = trim( $value );

		switch ( $type ) {
			case 'phone':
				$phone = Phone::normalize( $value );
				return strlen( $phone ) >= 7 ? $phone : '';
			case 'ip':
				// Private and reserved addresses (127.0.0.1, 192.168.x.x, ::1) are refused: behind a proxy they would match every customer.
				return false !== filter_var( $value, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ? self::canonical_ip( $value ) : '';
			case 'email':
				return is_email( $value ) ? strtolower( sanitize_email( $value ) ) : '';
		}

		return '';
	}

	/**
	 * One spelling for one address: IPv6 in its shortest form, and an IPv4 address that arrives in IPv6 clothes
	 * (::ffff:1.2.3.4) as plain IPv4, so the same visitor always matches the same entry.
	 */
	public static function canonical_ip( string $ip ): string {
		$packed = @inet_pton( trim( $ip ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A bad address gives false, handled below.

		if ( false === $packed ) {
			return strtolower( trim( $ip ) );
		}
		if ( 16 === strlen( $packed ) && "\0\0\0\0\0\0\0\0\0\0\xff\xff" === substr( $packed, 0, 12 ) ) {
			$packed = substr( $packed, 12 );
		}

		return strtolower( (string) inet_ntop( $packed ) );
	}

	/**
	 * A phone number as a person writes one: digits with an optional + and spaces, dots, dashes or brackets, 7 to 15
	 * digits, and not an IP address. (Looking a number up at checkout stays forgiving; this is only for adding.)
	 */
	private static function looks_like_phone( string $value ): bool {
		$value = trim( $value );

		if ( 1 !== preg_match( '/^\+?[0-9\s().-]{7,30}$/', $value ) || false !== filter_var( $value, FILTER_VALIDATE_IP ) ) {
			return false;
		}

		$digits = strlen( (string) preg_replace( '/\D+/', '', $value ) );

		return $digits >= 7 && $digits <= 15;
	}

	public static function contains( string $type, string $value ): bool {
		global $wpdb;

		$value = self::normalize( $type, $value );
		if ( '' === $value ) {
			return false;
		}

		$key    = md5( $type . '|' . $value ) . '|' . wp_cache_get_last_changed( self::CACHE );
		$cached = wp_cache_get( $key, self::CACHE );
		if ( false !== $cached ) {
			return 1 === $cached;
		}

		$found = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}stcp_blocklist WHERE type = %s AND value = %s LIMIT 1", $type, $value ) );

		wp_cache_set( $key, null !== $found ? 1 : 0, self::CACHE, HOUR_IN_SECONDS );

		return null !== $found;
	}

	/**
	 * Add an entry.
	 *
	 * @return int|\WP_Error New id.
	 */
	public static function add( string $type, string $value, string $reason = '' ) {
		global $wpdb;

		if ( ! in_array( $type, self::TYPES, true ) ) {
			return new \WP_Error( 'stcp_invalid_type', __( 'Choose phone, IP address or email.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		// Typing an IP address or an email under "Phone" would otherwise be saved as a made-up number of its digits.
		if ( 'phone' === $type && ! self::looks_like_phone( $value ) ) {
			return new \WP_Error( 'stcp_not_a_phone', __( 'This does not look like a phone number. Choose IP address or Email for those.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		$clean = self::normalize( $type, $value );
		if ( '' === $clean ) {
			return new \WP_Error( 'stcp_invalid_value', __( 'This does not look like a valid value for the chosen type.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		if ( self::contains( $type, $clean ) ) {
			return new \WP_Error( 'stcp_already_blocked', __( 'This is already on the blocklist.', 'storecockpit' ), array( 'status' => 409 ) );
		}

		$inserted = $wpdb->insert(
			self::table(),
			array(
				'type'       => $type,
				'value'      => $clean,
				'reason'     => mb_substr( sanitize_text_field( $reason ), 0, 255 ),
				'created_by' => get_current_user_id(),
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%d', '%s' )
		);

		if ( ! $inserted ) {
			return new \WP_Error( 'stcp_db_error', __( 'Could not save. Please try again.', 'storecockpit' ), array( 'status' => 500 ) );
		}

		wp_cache_set_last_changed( self::CACHE );

		return (int) $wpdb->insert_id;
	}

	public static function remove( int $id ): bool {
		global $wpdb;

		$deleted = (bool) $wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) );
		wp_cache_set_last_changed( self::CACHE );

		return $deleted;
	}

	public static function remove_value( string $type, string $value ): bool {
		global $wpdb;

		$value = self::normalize( $type, $value );
		if ( '' === $value ) {
			return false;
		}

		$deleted = (bool) $wpdb->delete(
			self::table(),
			array(
				'type'  => $type,
				'value' => $value,
			),
			array( '%s', '%s' )
		);
		wp_cache_set_last_changed( self::CACHE );

		return $deleted;
	}

	/**
	 * One page of entries, newest first.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public static function query( string $type, string $search, int $page, int $per_page ): array {
		global $wpdb;

		// One query shape for every filter: an empty type means "any", a bare % means "any value".
		$type_filter = in_array( $type, self::TYPES, true ) ? $type : '';
		$like        = '%' . $wpdb->esc_like( $search ) . '%';

		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}stcp_blocklist WHERE ( %s = '' OR type = %s ) AND value LIKE %s",
				$type_filter,
				$type_filter,
				$like
			)
		);

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, type, value, reason, created_by, created_at FROM {$wpdb->prefix}stcp_blocklist WHERE ( %s = '' OR type = %s ) AND value LIKE %s ORDER BY id DESC LIMIT %d OFFSET %d",
				$type_filter,
				$type_filter,
				$like,
				$per_page,
				max( 0, ( $page - 1 ) * $per_page )
			),
			ARRAY_A
		);

		$items = array();
		foreach ( (array) $rows as $row ) {
			$user    = get_userdata( (int) $row['created_by'] );
			$items[] = array(
				'id'         => (int) $row['id'],
				'type'       => $row['type'],
				'value'      => $row['value'],
				'reason'     => $row['reason'],
				'created_by' => $user ? $user->display_name : '',
				'created_at' => wp_date( get_option( 'date_format' ), strtotime( $row['created_at'] . ' UTC' ) ),
			);
		}

		return array(
			'items' => $items,
			'total' => $total,
		);
	}
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
