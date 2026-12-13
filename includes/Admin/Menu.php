<?php
/**
 * wp-admin menu entry and the empty shell the panel renders into.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Admin;

use StoreCockpit\Preferences;
use StoreCockpit\Pwa;
use StoreCockpit\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

final class Menu {

	const SLUG      = 'storecockpit';
	const SCREEN_ID = 'toplevel_page_storecockpit';

	/**
	 * Address of a screen of the panel (they all live in the hash part), e.g. '/orders/12'.
	 */
	public static function panel_url( string $route = '' ): string {
		return admin_url( 'admin.php?page=' . self::SLUG ) . ( '' !== $route ? '#' . $route : '' );
	}

	public function hooks(): void {
		add_action( 'admin_menu', array( $this, 'register' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );

		// Runs before WordPress draws its admin header, so the panel can be a page of its own (see render_standalone()).
		add_action( 'load-' . self::SCREEN_ID, array( $this, 'render_standalone' ), 20 );
	}

	public function register(): void {
		add_menu_page(
			'StoreCockpit',
			'StoreCockpit',
			Capabilities::manage(),
			self::SLUG,
			array( $this, 'render' ),
			$this->menu_icon(),
			56
		);
	}

	public function render(): void {
		if ( ! Capabilities::can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'storecockpit' ), '', array( 'response' => 403 ) );
		}
		?>
		<div id="stcp-app" class="stcp-app">
			<noscript><?php esc_html_e( 'StoreCockpit needs JavaScript to run.', 'storecockpit' ); ?></noscript>
		</div>
		<?php
	}

	/**
	 * Picks light or dark before the first paint, so a dark panel never flashes white while it loads.
	 */
	private static function print_theme_script(): void {
		$prefs = Preferences::get( get_current_user_id() );

		wp_print_inline_script_tag(
			sprintf(
				'(function(t){var d=t==="dark"||(t==="system"&&window.matchMedia&&matchMedia("(prefers-color-scheme: dark)").matches);document.documentElement.setAttribute("data-scheme",d?"dark":"light");})(%s);',
				wp_json_encode( $prefs['theme'] )
			)
		);
	}

	/**
	 * Sends the panel as a page of its own, without the WordPress admin bar, menu, notices or other plugins'
	 * admin files, then stops. A "Back to admin" button in the panel returns to WordPress.
	 * Only the panel's own files (and the media library, for the receipt logo) are printed.
	 */
	public function render_standalone(): void {
		if ( ! Capabilities::can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'storecockpit' ), '', array( 'response' => 403 ) );
		}

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<meta name="robots" content="noindex, nofollow">
	<title>StoreCockpit</title>
		<?php
		( new Pwa() )->head_tags();
		self::print_theme_script();
		wp_print_styles();
		print_head_scripts();
		?>
</head>
<body class="stcp-page stcp-standalone">
	<div id="stcp-app" class="stcp-app">
		<noscript><?php esc_html_e( 'StoreCockpit needs JavaScript to run.', 'storecockpit' ); ?></noscript>
	</div>
		<?php
		if ( did_action( 'wp_enqueue_media' ) ) {
			wp_print_media_templates();
		}
		print_footer_scripts();
		?>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Marks our page so the panel's full-screen styles never leak onto other admin pages.
	 *
	 * @param string $classes Space-separated body classes.
	 */
	public function body_class( $classes ): string {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( $screen && self::SCREEN_ID === $screen->id ) {
			$classes .= ' stcp-page ';
		}

		return (string) $classes;
	}

	private function menu_icon(): string {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" d="M10 3a8 8 0 0 0-8 8c0 1.6.5 3.1 1.3 4.4.2.3.5.4.8.4h11.8c.3 0 .6-.1.8-.4A8 8 0 0 0 10 3zm0 2a6 6 0 0 1 5.6 3.8l-1.8.7A4 4 0 0 0 10 7c-.4 0-.8.1-1.1.2L8.2 5.4C8.8 5.1 9.4 5 10 5zm.9 6.1 3.2-2.5-1.9 4.4a1.5 1.5 0 1 1-1.3-1.9z"/></svg>';

		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Static SVG for the menu icon.
	}
}
