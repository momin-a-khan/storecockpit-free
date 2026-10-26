<?php
/**
 * Runs when the plugin is deleted. Removes data only if the owner switched that on in General settings.
 *
 * @package StoreCockpit
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Courier keys and temporary data always go; the rest only when the owner chose so (below).
delete_option( 'stcp_settings_steadfast' );
delete_transient( 'stcp_dashboard_summary' );
delete_transient( 'stcp_dashboard_summary_stale' );
delete_option( 'stcp_dashboard_summary_lock' );
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Uninstall: one prepared lookup of our own option names; caching is pointless here.
$stcp_temp = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( 'stcp_lock_' ) . '%',
		$wpdb->esc_like( '_transient_stcp_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_stcp_' ) . '%'
	)
);
// phpcs:enable WordPress.DB.DirectDatabaseQuery
foreach ( $stcp_temp as $stcp_name ) {
	delete_option( $stcp_name );
}

$stcp_settings = get_option( 'stcp_settings' );

if ( is_array( $stcp_settings ) && ! empty( $stcp_settings['delete_data_on_uninstall'] ) ) {
	delete_option( 'stcp_version' );
	delete_option( 'stcp_db_version' );
	delete_option( 'stcp_known_modules' );
	delete_option( 'stcp_enabled_modules' );
	delete_option( 'stcp_settings' );
	delete_option( 'stcp_languages' );
	wp_clear_scheduled_hook( 'stcp_prune_stock_log' );

	// Each person's panel language, theme and notification state.
	foreach ( array( 'stcp_locale', 'stcp_theme', 'stcp_notif_seen', 'stcp_notif_read', 'stcp_notif_stock_sig' ) as $stcp_meta_key ) {
		delete_metadata( 'user', 0, $stcp_meta_key, '', true );
	}

	// Per-module settings: stcp_settings_{module}. Prefixed LIKE on the options table, prepared.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Uninstall: one prepared lookup of our own option names; caching is pointless here.
	$stcp_options = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
			$wpdb->esc_like( 'stcp_settings_' ) . '%'
		)
	);

	// phpcs:enable WordPress.DB.DirectDatabaseQuery

	foreach ( $stcp_options as $stcp_option ) {
		delete_option( $stcp_option );
	}

	// (stcp_settings_shipping_rates is covered by the prefix above.)

	// Custom tables.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Uninstall: dropping our own table, name has no user input.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}stcp_blocklist" );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}stcp_stock_log" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table, name has no user input.
	// phpcs:enable WordPress.DB.DirectDatabaseQuery
}
