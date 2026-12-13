<?php
/**
 * "Add to home screen" support: web manifest, service worker (app shell only) and head tags.
 *
 * The service worker is served from admin-post.php so its default scope is /wp-admin/, which covers the panel.
 * The manifest is public (browsers fetch it without cookies) and holds nothing private.
 * Order and product data is never cached offline.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit;

use StoreCockpit\Admin\Menu;
use StoreCockpit\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

final class Pwa {

	const MANIFEST_ACTION = 'stcp_manifest';
	const SW_ACTION       = 'stcp_sw';

	public function hooks(): void {
		add_action( 'admin_post_nopriv_' . self::MANIFEST_ACTION, array( $this, 'serve_manifest' ) );
		add_action( 'admin_post_' . self::MANIFEST_ACTION, array( $this, 'serve_manifest' ) );
		add_action( 'admin_post_' . self::SW_ACTION, array( $this, 'serve_service_worker' ) );
		add_action( 'admin_head', array( $this, 'head_tags' ) );
	}

	public static function manifest_url(): string {
		return admin_url( 'admin-post.php?action=' . self::MANIFEST_ACTION );
	}

	public static function sw_url(): string {
		return admin_url( 'admin-post.php?action=' . self::SW_ACTION );
	}

	/**
	 * Path the service worker controls (/wp-admin/).
	 */
	public static function scope(): string {
		return (string) wp_parse_url( admin_url( '/' ), PHP_URL_PATH );
	}

	public function head_tags(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || Menu::SCREEN_ID !== $screen->id ) {
			return;
		}

		printf( '<link rel="manifest" href="%s">' . "\n", esc_url( self::manifest_url() ) );
		printf( '<link rel="apple-touch-icon" href="%s">' . "\n", esc_url( STCP_URL . 'assets/img/apple-touch-icon.png' ) );
		echo '<meta name="theme-color" content="#1F5EFF">' . "\n";
		echo '<meta name="mobile-web-app-capable" content="yes">' . "\n";
		echo '<meta name="apple-mobile-web-app-capable" content="yes">' . "\n";
		echo '<meta name="apple-mobile-web-app-title" content="StoreCockpit">' . "\n";
	}

	public function serve_manifest(): void {
		$manifest = array(
			'name'             => 'StoreCockpit',
			'short_name'       => 'StoreCockpit',
			'start_url'        => admin_url( 'admin.php?page=' . Menu::SLUG ),
			'scope'            => admin_url( '/' ),
			'display'          => 'standalone',
			'background_color' => '#F4F6FA',
			'theme_color'      => '#1F5EFF',
			'icons'            => array(
				array(
					'src'   => STCP_URL . 'assets/img/icon-192.png',
					'sizes' => '192x192',
					'type'  => 'image/png',
				),
				array(
					'src'   => STCP_URL . 'assets/img/icon-512.png',
					'sizes' => '512x512',
					'type'  => 'image/png',
				),
				array(
					'src'     => STCP_URL . 'assets/img/icon-maskable-512.png',
					'sizes'   => '512x512',
					'type'    => 'image/png',
					'purpose' => 'maskable',
				),
			),
		);

		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		header( 'Cache-Control: public, max-age=3600' );
		echo wp_json_encode( $manifest ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON.
		exit;
	}

	public function serve_service_worker(): void {
		if ( ! Capabilities::can_manage() ) {
			status_header( 403 );
			exit;
		}

		/**
		 * Settings the service worker reads from `self.STCP` (the shell sets `version` and `assets`).
		 *
		 * @param array $config Settings so far.
		 */
		$config = (array) apply_filters(
			'stcp_service_worker_config',
			array(
				'version' => STCP_VERSION,
				'assets'  => STCP_URL . 'assets/',
			)
		);

		/**
		 * Extra script files for the service worker (the Pro phone notifications add their handlers here).
		 *
		 * @param string[] $urls Addresses of script files on this site.
		 */
		$extra   = array_filter( array_map( 'esc_url_raw', (array) apply_filters( 'stcp_service_worker_scripts', array() ) ) );
		$scripts = array_values( array_merge( array( add_query_arg( 'ver', STCP_VERSION, STCP_URL . 'assets/pwa/sw.js' ) ), $extra ) );

		nocache_headers();
		header( 'Content-Type: application/javascript; charset=utf-8' );
		header( 'Service-Worker-Allowed: ' . self::scope() );
		// The worker itself is a static file; this response only hands it its settings and loads it.
		echo 'self.STCP = ' . wp_json_encode( $config ) . ";\n";
		echo 'importScripts.apply( self, ' . wp_json_encode( $scripts ) . " );\n";
		exit;
	}
}
