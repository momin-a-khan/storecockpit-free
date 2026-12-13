<?php
/**
 * Boots the plugin.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit;

use StoreCockpit\Admin\Assets;
use StoreCockpit\Admin\Menu;
use StoreCockpit\Rest\MeController;
use StoreCockpit\Rest\ModulesController;
use StoreCockpit\Rest\WelcomeController;
use StoreCockpit\Rest\SettingsController;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/**
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * @var ModuleManager
	 */
	private $modules;

	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Entry point (plugins_loaded). Stops quietly, with a notice, when WooCommerce is missing or too old.
	 */
	public static function bootstrap(): void {
		if ( ! defined( 'WC_VERSION' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'notice_missing_woocommerce' ) );
			return;
		}

		if ( version_compare( WC_VERSION, STCP_MIN_WC, '<' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'notice_old_woocommerce' ) );
			return;
		}

		self::instance()->init();
	}

	public function modules(): ModuleManager {
		return $this->modules;
	}

	private function init(): void {
		$this->modules = new ModuleManager();

		// The Pro edition ships its own translation files and loads them; the free edition gets its translations from
		// WordPress.org, which WordPress loads by itself.
		if ( Edition::is_pro() ) {
			( new ProTranslations() )->hooks();
		}

		// Module titles are translated, so modules boot on `init`, not earlier.
		add_action( 'init', array( $this, 'boot' ), 5 );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );

		if ( is_admin() ) {
			( new Menu() )->hooks();
			( new Assets( $this->modules ) )->hooks();
		}

		// Not admin-only: the manifest is fetched by the browser without a login.
		( new Pwa() )->hooks();
		( new Privacy() )->hooks();
		( new Preferences() )->hooks();
		Support\Permissions::hooks();
		Support\Cost::register();
	}

	public function boot(): void {
		Installer::maybe_upgrade();
		$this->modules->boot();
	}

	public function register_rest_routes(): void {
		( new ModulesController( $this->modules ) )->register_routes();
		( new SettingsController( $this->modules ) )->register_routes();
		( new MeController() )->register_routes();
		( new WelcomeController() )->register_routes();

		/**
		 * Lets add-ons (Pro) register extra routes.
		 */
		do_action( 'stcp_rest_routes' );
	}

	public static function notice_missing_woocommerce(): void {
		self::print_notice( __( 'StoreCockpit needs WooCommerce. Please install and activate WooCommerce.', 'storecockpit' ) );
	}

	public static function notice_old_woocommerce(): void {
		self::print_notice(
			sprintf(
				/* translators: %s: minimum WooCommerce version */
				__( 'StoreCockpit needs WooCommerce %s or newer. Please update WooCommerce.', 'storecockpit' ),
				STCP_MIN_WC
			)
		);
	}

	private static function print_notice( string $message ): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html( $message ) );
	}
}
