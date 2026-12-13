<?php
/**
 * Activation and version migrations.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit;

defined( 'ABSPATH' ) || exit;

final class Installer {

	const VERSION_OPTION    = 'stcp_version';
	const DB_VERSION_OPTION = 'stcp_db_version';
	const DB_VERSION        = 2;

	public static function activate(): void {
		if ( false === get_option( ModuleManager::OPTION ) ) {
			add_option( ModuleManager::OPTION, ModuleManager::default_enabled_ids() );
		}

		if ( false === get_option( ModuleManager::KNOWN_OPTION ) ) {
			add_option( ModuleManager::KNOWN_OPTION, array_keys( ( new ModuleManager() )->all() ) );
		}

		self::create_tables();
		update_option( self::VERSION_OPTION, STCP_VERSION );
	}

	/**
	 * Stop scheduled jobs. Data stays until the plugin is deleted.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'stcp_prune_stock_log' );
	}

	/**
	 * Run migrations when the installed version is older than the code.
	 */
	public static function maybe_upgrade(): void {
		if ( (int) get_option( self::DB_VERSION_OPTION, 0 ) < self::DB_VERSION ) {
			self::create_tables();
		}

		// Courier keys saved by an older version as plain text are encrypted once.
		if ( ! get_option( 'stcp_secrets_encrypted' ) ) {
			Settings::encrypt_saved();
			update_option( 'stcp_secrets_encrypted', 1, false );
		}

		$installed = get_option( self::VERSION_OPTION, '0' );

		if ( version_compare( (string) $installed, STCP_VERSION, '>=' ) ) {
			return;
		}

		// A store that already used the plugin does not need the first-run welcome.
		if ( '0' !== (string) $installed && false === get_option( 'stcp_welcome_done' ) ) {
			add_option( 'stcp_welcome_done', 1, '', false );
		}

		// Version-specific migrations go here, e.g. creating tables.

		update_option( self::VERSION_OPTION, STCP_VERSION );
	}

	/**
	 * Custom tables (dbDelta is safe to run again). Add new tables here and raise DB_VERSION.
	 */
	public static function create_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}stcp_blocklist (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				type varchar(10) NOT NULL,
				value varchar(191) NOT NULL,
				reason varchar(255) NOT NULL DEFAULT '',
				created_by bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY type_value (type,value),
				KEY created_at (created_at)
			) $charset;"
		);

		// Stock history: every stock change, kept for a while (see Modules\StockHistory\Log).
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}stcp_stock_log (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				product_id bigint(20) unsigned NOT NULL,
				old_qty int(11) DEFAULT NULL,
				new_qty int(11) NOT NULL,
				source varchar(20) NOT NULL DEFAULT 'other',
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY product_time (product_id,created_at),
				KEY created_at (created_at)
			) $charset;"
		);

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}
}
