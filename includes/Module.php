<?php
/**
 * Base class for every module.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit;

defined( 'ABSPATH' ) || exit;

abstract class Module {

	/**
	 * Unique id; also the module's folder name under modules/.
	 */
	abstract public function id(): string;

	/**
	 * Translatable name.
	 */
	abstract public function title(): string;

	/**
	 * One-line translatable description for the Modules screen.
	 */
	abstract public function description(): string;

	/**
	 * Called only when the module is enabled: add hooks and REST routes here.
	 */
	abstract public function boot(): void;

	/**
	 * Icon name from the panel's bundled icon set.
	 */
	public function icon(): string {
		return 'box';
	}

	public function default_enabled(): bool {
		return true;
	}

	/**
	 * Why this module cannot run right now (e.g. another plugin already does its job), or '' when it can.
	 * While a reason is given the module cannot be switched on, and is not booted.
	 */
	public function unavailable_reason(): string {
		return '';
	}

	/**
	 * Names of the pieces this module adds to screens of other modules (a button, a form section), for example
	 * 'products-pro/import'. The panel loads this module's script when one of them is wanted.
	 *
	 * @return string[]
	 */
	public function extensions(): array {
		return array();
	}

	/**
	 * Marks modules that come from the Pro add-on.
	 */
	public function is_pro(): bool {
		return false;
	}

	/**
	 * Ids of modules that must be enabled for this one to work.
	 *
	 * @return string[]
	 */
	public function requires(): array {
		return array();
	}

	/**
	 * Panel menu entries. Each: label, route (e.g. '/orders'), icon, view (file in assets/).
	 *
	 * @return array<int, array<string, string>>
	 */
	public function nav(): array {
		return array();
	}

	/**
	 * Name of the React screen shown on the panel's home (registered by the module's script), or ''.
	 */
	public function home_component(): string {
		return '';
	}

	/**
	 * URL of the module's React bundle (assets/bundle/modules/{id}.js, built from modules/{id}/src), or '' when it
	 * has none. The panel loads it the first time one of the module's React screens opens.
	 */
	public function script_url(): string {
		$file  = STCP_PATH . 'assets/bundle/modules/' . $this->id() . '.js';
		$asset = STCP_PATH . 'assets/bundle/modules/' . $this->id() . '.asset.php';

		if ( ! file_exists( $file ) ) {
			return '';
		}

		$version = file_exists( $asset ) ? (string) ( ( (array) require $asset )['version'] ?? STCP_VERSION ) : STCP_VERSION;

		return STCP_URL . 'assets/bundle/modules/' . $this->id() . '.js?ver=' . $version;
	}

	/**
	 * Translated strings this module's screens need, merged into window.STCP.i18n (key => text).
	 *
	 * @return array<string, string>
	 */
	public function strings(): array {
		return array();
	}

	/**
	 * Plain data the module's screens need (e.g. which fields are locked). Sent with the module list.
	 *
	 * @return array<string, mixed>
	 */
	public function client_data(): array {
		return array();
	}

	/**
	 * Default values for this module's settings (also the whitelist of allowed keys).
	 *
	 * @return array<string, mixed>
	 */
	public function settings_defaults(): array {
		return array();
	}
}
