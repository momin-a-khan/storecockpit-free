<?php
/**
 * Panel scripts and styles. Loaded only on the StoreCockpit page.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Admin;

use StoreCockpit\ModuleManager;
use StoreCockpit\Pwa;

defined( 'ABSPATH' ) || exit;

final class Assets {

	const HANDLE = 'stcp-app';

	/**
	 * @var ModuleManager
	 */
	private $modules;

	public function __construct( ModuleManager $modules ) {
		$this->modules = $modules;
	}

	public function hooks(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );

		// The panel is a page of its own (Menu::render_standalone at priority 20), so queue its files first.
		add_action(
			'load-' . Menu::SCREEN_ID,
			function () {
				$this->enqueue( Menu::SCREEN_ID );
			},
			10
		);
	}

	/**
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue( $hook_suffix ): void {
		if ( Menu::SCREEN_ID !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style( self::HANDLE, STCP_URL . 'assets/css/app.css', array(), self::version( STCP_PATH . 'assets/css/app.css' ) );

		/**
		 * Lets add-ons (Pro) add styles to the panel: handle => URL, or handle => array( URL, version ).
		 *
		 * @param array<string, string|array{0: string, 1: string}> $styles Extra styles.
		 */
		foreach ( (array) apply_filters( 'stcp_panel_styles', array() ) as $handle => $style ) {
			$url     = is_array( $style ) ? (string) $style[0] : (string) $style;
			$version = is_array( $style ) && isset( $style[1] ) ? (string) $style[1] : STCP_VERSION;

			wp_enqueue_style( 'stcp-ext-' . sanitize_key( (string) $handle ), esc_url_raw( $url ), array( self::HANDLE ), $version );
		}

		if ( $this->modules->is_enabled( 'receipts' ) ) {
			wp_enqueue_media(); // The logo picker uses the media library.
		}

		// The panel is built with React (assets/bundle, from src/ by `npm run build`) on the React WordPress ships.
		$asset = file_exists( STCP_PATH . 'assets/bundle/app.asset.php' )
			? (array) require STCP_PATH . 'assets/bundle/app.asset.php'
			: array(
				'dependencies' => array( 'wp-element', 'react-jsx-runtime' ),
				'version'      => STCP_VERSION,
			);

		wp_register_script( self::HANDLE, STCP_URL . 'assets/bundle/app.js', (array) $asset['dependencies'], (string) $asset['version'], true );
		wp_add_inline_script(
			self::HANDLE,
			'window.STCP = ' . wp_json_encode( $this->config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
			'before'
		);
		wp_enqueue_script( self::HANDLE );
	}

	/**
	 * URL of the website's own logo: the custom logo chosen in the theme, otherwise the site icon, otherwise ''.
	 */
	private static function site_logo(): string {
		$id  = (int) get_theme_mod( 'custom_logo' );
		$url = $id ? (string) wp_get_attachment_image_url( $id, 'medium' ) : '';

		if ( '' === $url ) {
			$url = (string) get_site_icon_url( 96 );
		}

		return esc_url_raw( $url, array( 'http', 'https' ) );
	}

	/**
	 * First name of the person looking at the panel (for the dashboard greeting), else their display name.
	 */
	private static function first_name(): string {
		$user = wp_get_current_user();

		return $user->exists() ? ( '' !== (string) $user->first_name ? (string) $user->first_name : (string) $user->display_name ) : '';
	}

	/**
	 * Version string for a file: the plugin version plus the file's last change, so a changed file is never served
	 * from the browser's cache.
	 */
	public static function version( string $path ): string {
		$time = file_exists( $path ) ? (int) filemtime( $path ) : 0;

		return $time ? STCP_VERSION . '.' . $time : STCP_VERSION;
	}

	/**
	 * Data handed to the panel as window.STCP.
	 *
	 * @return array<string, mixed>
	 */
	private function config(): array {
		return array(
			'version'  => STCP_VERSION,
			'edition'  => \StoreCockpit\Edition::is_pro() ? 'pro' : 'lite',
			'upgrade'  => \StoreCockpit\Edition::upgrade_url(),
			'assets'   => esc_url_raw( STCP_URL . 'assets/' ),
			'restUrl'  => esc_url_raw( rest_url( 'storecockpit/v1/' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'adminUrl' => apply_filters( 'stcp_admin_locked', false, get_current_user_id() ) ? '' : esc_url_raw( admin_url() ),
			'user'     => array( 'name' => self::first_name() ),
			'me'       => \StoreCockpit\Rest\MeController::payload(),
			'site'     => array(
				'name' => (string) get_bloginfo( 'name' ),
				'logo' => self::site_logo(),
			),
			'welcome'  => \StoreCockpit\Rest\WelcomeController::pending(),
			'isAdmin'  => current_user_can( 'manage_options' ),
			'modules'  => $this->modules->describe(),
			'general'  => \StoreCockpit\Settings::all(),
			'pwa'      => array(
				'sw'    => esc_url_raw( Pwa::sw_url() ),
				'scope' => Pwa::scope(),
			),
			'i18n'     => self::i18n( $this->modules ),
		);
	}

	/**
	 * Every string the panel shows (core and modules), in the current request's language.
	 *
	 * @return array<string, string>
	 */
	public static function i18n( ModuleManager $modules ): array {
		return array_merge( self::strings(), $modules->strings() );
	}

	/**
	 * Every user-facing string the panel shows, translated here.
	 *
	 * @return array<string, string>
	 */
	private static function strings(): array {
		return array(
			'navHome'               => __( 'Dashboard', 'storecockpit' ),
			'navModules'            => __( 'Modules', 'storecockpit' ),
			'navMore'               => __( 'More', 'storecockpit' ),
			'backToAdmin'           => __( 'Back to admin', 'storecockpit' ),
			'userEditProfile'       => __( 'Edit profile', 'storecockpit' ),
			'userLogOut'            => __( 'Log out', 'storecockpit' ),
			'offline'               => __( 'No internet connection', 'storecockpit' ),
			'retry'                 => __( 'Try again', 'storecockpit' ),
			'loadFailed'            => __( 'Could not load this screen. Check your connection and try again.', 'storecockpit' ),
			'networkError'          => __( 'Could not reach the store. Check your connection and try again.', 'storecockpit' ),
			'errorGeneric'          => __( 'Something went wrong. Please try again.', 'storecockpit' ),
			'notFound'              => __( 'This page does not exist.', 'storecockpit' ),
			'homeTitle'             => __( 'Your cockpit is ready', 'storecockpit' ),
			'homeText'              => __( 'Switch on the modules you need. Everything else stays off and adds no load to your store.', 'storecockpit' ),
			'openModules'           => __( 'Open modules', 'storecockpit' ),
			'version'               => __( 'Version', 'storecockpit' ),
			'modulesIntro'          => __( 'Switch features on or off. A switched-off module does nothing at all.', 'storecockpit' ),
			'pro'                   => __( 'Pro', 'storecockpit' ),
			'availableInPro'        => __( 'Available in Pro', 'storecockpit' ),
			'upgradeToPro'          => __( 'Upgrade to Pro', 'storecockpit' ),
			'proOnly'               => __( 'This is part of StoreCockpit Pro.', 'storecockpit' ),
			'on'                    => __( 'On', 'storecockpit' ),
			'off'                   => __( 'Off', 'storecockpit' ),
			'saved'                 => __( 'Saved', 'storecockpit' ),
			'generalTitle'          => __( 'General', 'storecockpit' ),
			'deleteOnUninstall'     => __( 'Delete StoreCockpit data when the plugin is deleted', 'storecockpit' ),
			'deleteOnUninstallHelp' => __( 'Off by default. Your orders and products are never touched.', 'storecockpit' ),
			'back'                  => __( 'Back', 'storecockpit' ),
			'wlTitle'               => __( 'Welcome to StoreCockpit', 'storecockpit' ),
			/* translators: 1: number of this step, 2: number of steps */
			'wlStep'                => __( 'Step %1$s of %2$s', 'storecockpit' ),
			'wlStoreTitle'          => __( 'Your store', 'storecockpit' ),
			'wlCurrency'            => __( 'Currency', 'storecockpit' ),
			/* translators: %s: the store's country */
			'wlCountry'             => __( 'Store country: %s. You can change it in the WooCommerce settings.', 'storecockpit' ),
			'wlToolsTitle'          => __( 'Choose your tools', 'storecockpit' ),
			'wlToolsHelp'           => __( 'Turn on what you need. You can change this at any time under Modules.', 'storecockpit' ),
			'wlDeliveryTitle'       => __( 'Delivery charge', 'storecockpit' ),
			'wlDeliveryHelp'        => __( 'What a customer pays for delivery. Areas with their own charge can be added later under Delivery.', 'storecockpit' ),
			'wlDeliveryOff'         => __( 'Delivery is switched off. Go back and turn it on to set a charge, or skip this step.', 'storecockpit' ),
			'wlDefaultCharge'       => __( 'Delivery charge', 'storecockpit' ),
			'wlFreeOver'            => __( 'Free delivery over (0 means never)', 'storecockpit' ),
			'wlSaveCharge'          => __( 'Save the charge', 'storecockpit' ),
			'wlDoneTitle'           => __( 'You are ready', 'storecockpit' ),
			'wlDoneText'            => __( 'Your store is set up. Orders, products and the rest are in the menu. You can run this setup again from the Modules screen.', 'storecockpit' ),
			'wlStart'               => __( 'Open the dashboard', 'storecockpit' ),
			'wlSkip'                => __( 'Skip the setup', 'storecockpit' ),
			'wlNext'                => __( 'Next', 'storecockpit' ),
			'wlRunAgain'            => __( 'Run the setup again', 'storecockpit' ),
			'a2hsTitle'             => __( 'Use StoreCockpit like an app', 'storecockpit' ),
			'a2hsAndroid'           => __( 'Android (Chrome): open the ⋮ menu, then "Install app" or "Add to Home screen".', 'storecockpit' ),
			'a2hsIos'               => __( 'iPhone (Safari): tap Share, then "Add to Home Screen".', 'storecockpit' ),
			'a2hsNeedsHttps'        => __( 'This needs your site to use HTTPS.', 'storecockpit' ),
			'dismiss'               => __( 'Dismiss', 'storecockpit' ),
			'sheetClose'            => __( 'Close', 'storecockpit' ),
			'formSubmit'            => __( 'Save', 'storecockpit' ),
			'formCancel'            => __( 'Cancel', 'storecockpit' ),
			'noResults'             => __( 'Nothing to show.', 'storecockpit' ),
			'loadMore'              => __( 'Load more', 'storecockpit' ),
			'editSave'              => __( 'Save', 'storecockpit' ),
			'editCancel'            => __( 'Cancel', 'storecockpit' ),
			'menuCollapse'          => __( 'Collapse menu', 'storecockpit' ),
			'menuExpand'            => __( 'Expand menu', 'storecockpit' ),
			'skipToMain'            => __( 'Skip to the content', 'storecockpit' ),
			'pgShowing'             => __( 'Showing', 'storecockpit' ),
			/* translators: 1: first number on screen, 2: last number on screen, 3: how many there are in all */
			'pgRange'               => __( '%1$s to %2$s of %3$s entries', 'storecockpit' ),
			'prefsTitle'            => __( 'Preferences', 'storecockpit' ),
			'langTitle'             => __( 'Language', 'storecockpit' ),
			'langSite'              => __( 'Same as the site', 'storecockpit' ),
			'langManage'            => __( 'Add or remove languages', 'storecockpit' ),
			'langInMenu'            => __( 'In the language menu', 'storecockpit' ),
			'langAddTitle'          => __( 'Add a language', 'storecockpit' ),
			'langSearch'            => __( 'Search languages', 'storecockpit' ),
			'langAdd'               => __( 'Add', 'storecockpit' ),
			'langAdding'            => __( 'Adding…', 'storecockpit' ),
			/* translators: %s: language name */
			'langAdded'             => __( '%s added to the language menu', 'storecockpit' ),
			'langRemove'            => __( 'Remove from menu', 'storecockpit' ),
			'langFull'              => __( 'Fully translated', 'storecockpit' ),
			'langPartial'           => __( 'Panel text in English for now', 'storecockpit' ),
			'langPartialLong'       => __( 'Dates and WordPress text are translated; StoreCockpit text stays in English until a translation is added.', 'storecockpit' ),
			'langHelp'              => __( 'To translate StoreCockpit itself into a language, add a storecockpit-{locale}.mo file to wp-content/languages/plugins (for example with the Loco Translate plugin). It then shows as fully translated.', 'storecockpit' ),
			'themeTitle'            => __( 'Appearance', 'storecockpit' ),
			'themeSystem'           => __( 'Match device', 'storecockpit' ),
			'themeLight'            => __( 'Light', 'storecockpit' ),
			'themeDark'             => __( 'Dark', 'storecockpit' ),
			'notifTitle'            => __( 'Notifications', 'storecockpit' ),
			/* translators: %s: number of unread notifications */
			'notifUnread'           => __( '%s new', 'storecockpit' ),
			'notifNoneNew'          => __( 'No new notifications', 'storecockpit' ),
			'notifNew'              => __( 'New', 'storecockpit' ),
			'notifMarked'           => __( 'All notifications marked as read', 'storecockpit' ),
			'notifMarkAll'          => __( 'Mark all as read', 'storecockpit' ),
			'notifEmpty'            => __( 'You are all caught up.', 'storecockpit' ),
		);
	}
}
