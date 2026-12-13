<?php
/**
 * Languages offered in the panel's language menu: English, the bundled translations, and any language a site
 * admin adds. Adding a language also installs WordPress's own language pack for it when possible (dates,
 * "5 minutes ago", right-to-left layout). StoreCockpit's own text needs a storecockpit-{locale}.mo file.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit;

defined( 'ABSPATH' ) || exit;

final class Languages {

	const OPTION = 'stcp_languages';

	/** Native names of the languages bundled with the plugin. */
	const BUNDLED_NAMES = array(
		'en_US' => 'English',
		'bn_BD' => 'বাংলা',
		'de_DE' => 'Deutsch',
		'es_ES' => 'Español',
		'fr_FR' => 'Français',
		'hi_IN' => 'हिन्दी',
		'id_ID' => 'Bahasa Indonesia',
		'pt_BR' => 'Português do Brasil',
		'tr_TR' => 'Türkçe',
		'zh_CN' => '简体中文',
	);

	/** Used when WordPress.org cannot be reached to fetch the full list. */
	const FALLBACK = array(
		'ar'    => array( 'العربية', 'Arabic' ),
		'bn_BD' => array( 'বাংলা', 'Bengali (Bangladesh)' ),
		'de_DE' => array( 'Deutsch', 'German' ),
		'es_ES' => array( 'Español', 'Spanish (Spain)' ),
		'fa_IR' => array( 'فارسی', 'Persian' ),
		'fr_FR' => array( 'Français', 'French (France)' ),
		'hi_IN' => array( 'हिन्दी', 'Hindi' ),
		'id_ID' => array( 'Bahasa Indonesia', 'Indonesian' ),
		'it_IT' => array( 'Italiano', 'Italian' ),
		'ja'    => array( '日本語', 'Japanese' ),
		'ms_MY' => array( 'Bahasa Melayu', 'Malay' ),
		'ne_NP' => array( 'नेपाली', 'Nepali' ),
		'pt_BR' => array( 'Português do Brasil', 'Portuguese (Brazil)' ),
		'ru_RU' => array( 'Русский', 'Russian' ),
		'ta_IN' => array( 'தமிழ்', 'Tamil' ),
		'th'    => array( 'ไทย', 'Thai' ),
		'tr_TR' => array( 'Türkçe', 'Turkish' ),
		'ur'    => array( 'اردو', 'Urdu' ),
		'vi'    => array( 'Tiếng Việt', 'Vietnamese' ),
		'zh_CN' => array( '简体中文', 'Chinese (China)' ),
	);

	/** Always in the menu. Other bundled translations appear once an admin adds that language. */
	const DEFAULTS = array( 'en_US', 'bn_BD' );

	/**
	 * Every language in the menu, as code => native name: English, Bengali, languages with a translation file
	 * someone put in wp-content/languages/plugins, then the languages an admin added.
	 *
	 * @return array<string, string>
	 */
	public static function offered(): array {
		$list = array();

		foreach ( self::DEFAULTS as $code ) {
			$list[ $code ] = self::BUNDLED_NAMES[ $code ];
		}

		foreach ( (array) glob( WP_LANG_DIR . '/plugins/storecockpit-*.mo' ) as $file ) {
			$code          = (string) preg_replace( '/^storecockpit-|\.mo$/', '', basename( (string) $file ) );
			$list[ $code ] = $list[ $code ] ?? ( self::BUNDLED_NAMES[ $code ] ?? ( self::added()[ $code ] ?? $code ) );
		}

		foreach ( self::added() as $code => $name ) {
			$list[ $code ] = $list[ $code ] ?? $name;
		}

		return $list;
	}

	/**
	 * Languages an admin added: code => native name.
	 *
	 * @return array<string, string>
	 */
	public static function added(): array {
		$saved = get_option( self::OPTION, array() );

		return is_array( $saved ) ? array_map( 'strval', $saved ) : array();
	}

	/**
	 * The StoreCockpit translation file for a locale: its own file, else one for the same language
	 * (es_EC uses es_ES, pt_PT uses pt_BR, de_CH uses de_DE…). '' when there is none.
	 */
	public static function mo_file( string $locale ): string {
		foreach ( array( WP_LANG_DIR . '/plugins/', STCP_PATH . 'languages/' ) as $dir ) {
			if ( file_exists( $dir . 'storecockpit-' . $locale . '.mo' ) ) {
				return $dir . 'storecockpit-' . $locale . '.mo';
			}
		}

		$language = strtok( $locale, '_' );
		$files    = (array) glob( STCP_PATH . 'languages/storecockpit-' . $language . '_*.mo' );
		$same     = STCP_PATH . 'languages/storecockpit-' . $language . '_' . strtoupper( $language ) . '.mo';

		if ( in_array( $same, $files, true ) ) {
			return $same;
		}

		return $files ? (string) $files[0] : '';
	}

	/**
	 * Point WordPress at the same-language file when a locale has no StoreCockpit translation of its own.
	 *
	 * @param string $mofile Path WordPress wants to load.
	 * @param string $domain Text domain.
	 */
	public static function fallback_mofile( $mofile, $domain ): string {
		$mofile = (string) $mofile;

		if ( 'storecockpit' !== $domain || file_exists( $mofile ) || ! preg_match( '/storecockpit-([a-z]{2,3}(?:_[A-Za-z0-9]+)*)\.mo$/', $mofile, $match ) ) {
			return $mofile;
		}

		$found = self::mo_file( $match[1] );

		return '' !== $found ? $found : $mofile;
	}

	/**
	 * Languages that can be added: code => array( native name, English name ). Comes from WordPress.org (cached by
	 * WordPress for 12 hours); without a connection, the languages already installed plus a short built-in list.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function catalog(): array {
		require_once ABSPATH . 'wp-admin/includes/translation-install.php';

		$list = array();
		foreach ( (array) wp_get_available_translations() as $code => $entry ) {
			$list[ (string) $code ] = array( (string) $entry['native_name'], (string) $entry['english_name'] );
		}

		if ( ! $list ) {
			$list = self::FALLBACK;
			foreach ( get_available_languages() as $code ) {
				$list[ $code ] = $list[ $code ] ?? array( $code, $code );
			}
		}

		unset( $list['en_US'] );
		uasort(
			$list,
			static function ( $a, $b ) {
				return strcasecmp( $a[1], $b[1] );
			}
		);

		return $list;
	}

	/**
	 * Add a language to the menu and, when the person may install languages, install WordPress's pack for it.
	 *
	 * @return array{installed: bool}|\WP_Error
	 */
	public static function add( string $code ) {
		$catalog = self::catalog();
		if ( ! isset( $catalog[ $code ] ) ) {
			return new \WP_Error( 'stcp_unknown_language', __( 'This language is not available.', 'storecockpit' ), array( 'status' => 400 ) );
		}

		$added          = self::added();
		$added[ $code ] = $catalog[ $code ][0];
		update_option( self::OPTION, $added, false );

		$installed = in_array( $code, get_available_languages(), true );
		if ( ! $installed && current_user_can( 'install_languages' ) ) {
			// WordPress loads this file only on its own admin screens, not in a REST request; the installer below needs it.
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
			if ( wp_can_install_language_pack() ) {
				$installed = false !== wp_download_language_pack( $code );
			}
		}

		return array( 'installed' => $installed );
	}

	/**
	 * Take a language off the menu. Installed files stay; anyone who chose it goes back to the site language.
	 */
	public static function remove( string $code ): void {
		$added = self::added();
		unset( $added[ $code ] );
		update_option( self::OPTION, $added, false );
	}

	/**
	 * The menu's languages with what each one covers, for the "Languages" screen.
	 *
	 * @return array<int, array{code: string, name: string, translated: bool, removable: bool}>
	 */
	public static function describe(): array {
		$added = self::added();
		$list  = array();

		foreach ( self::offered() as $code => $name ) {
			$list[] = array(
				'code'       => $code,
				'name'       => $name,
				'translated' => 'en_US' === $code || '' !== self::mo_file( $code ),
				'removable'  => isset( $added[ $code ] ) && ! in_array( $code, self::DEFAULTS, true ) && ! file_exists( WP_LANG_DIR . '/plugins/storecockpit-' . $code . '.mo' ),
			);
		}

		return $list;
	}
}
