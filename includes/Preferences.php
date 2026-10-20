<?php
/**
 * Per-user panel preferences: language and light/dark theme.
 *
 * The language applies only to StoreCockpit (its page and its REST requests), never to the rest of wp-admin.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit;

defined( 'ABSPATH' ) || exit;

final class Preferences {

	const META_LOCALE = 'stcp_locale';
	const META_THEME  = 'stcp_theme';
	const THEMES      = array( 'system', 'light', 'dark' );

	public function hooks(): void {
		add_filter( 'determine_locale', array( $this, 'panel_locale' ), 20 );
		add_filter( 'load_textdomain_mofile', array( Languages::class, 'fallback_mofile' ), 10, 2 );
	}

	/**
	 * Languages the panel can show: code => name in that language. See Languages.
	 *
	 * @return array<string, string>
	 */
	public static function locales(): array {
		return Languages::offered();
	}

	/**
	 * @return array{locale: string, theme: string}
	 */
	public static function get( int $user_id ): array {
		$locale = (string) get_user_meta( $user_id, self::META_LOCALE, true );
		$theme  = (string) get_user_meta( $user_id, self::META_THEME, true );

		return array(
			'locale' => isset( self::locales()[ $locale ] ) ? $locale : '',
			'theme'  => in_array( $theme, self::THEMES, true ) ? $theme : 'system',
		);
	}

	/**
	 * Save the given preferences. An empty locale means "same as the site".
	 *
	 * @param array<string, mixed> $values New values.
	 * @return array{locale: string, theme: string}|\WP_Error
	 */
	public static function update( int $user_id, array $values ) {
		if ( array_key_exists( 'locale', $values ) ) {
			$locale = sanitize_text_field( (string) $values['locale'] );
			if ( '' !== $locale && ! isset( self::locales()[ $locale ] ) ) {
				return new \WP_Error( 'stcp_invalid_locale', __( 'This language is not available.', 'storecockpit' ), array( 'status' => 400 ) );
			}
			update_user_meta( $user_id, self::META_LOCALE, $locale );
		}

		if ( array_key_exists( 'theme', $values ) ) {
			$theme = sanitize_key( (string) $values['theme'] );
			if ( ! in_array( $theme, self::THEMES, true ) ) {
				return new \WP_Error( 'stcp_invalid_theme', __( 'Unknown theme.', 'storecockpit' ), array( 'status' => 400 ) );
			}
			update_user_meta( $user_id, self::META_THEME, $theme );
		}

		return self::get( $user_id );
	}

	/**
	 * Use the person's chosen panel language, but only on StoreCockpit's page and REST requests.
	 *
	 * @param string $locale Locale WordPress picked.
	 */
	public function panel_locale( $locale ): string {
		static $busy = false;

		if ( $busy || ! did_action( 'plugins_loaded' ) || ! self::is_panel_request() ) {
			return (string) $locale;
		}

		$busy    = true;
		$user_id = get_current_user_id();
		$busy    = false;

		if ( ! $user_id ) {
			return (string) $locale;
		}

		$chosen = self::get( $user_id )['locale'];

		return '' !== $chosen ? $chosen : (string) $locale;
	}

	/**
	 * Is this request for the StoreCockpit page or its REST API?
	 */
	public static function is_panel_request(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reading which page is requested, nothing is changed.
		if ( is_admin() && isset( $_GET['page'] ) && 'storecockpit' === sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return true;
		}

		$route = isset( $_GET['rest_route'] ) ? sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( 0 === strpos( $route, '/storecockpit/' ) ) {
			return true;
		}

		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		return false !== strpos( $uri, '/' . rest_get_url_prefix() . '/storecockpit/' );
	}
}
