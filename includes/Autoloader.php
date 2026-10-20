<?php
/**
 * Small PSR-4 style autoloader (no Composer needed).
 *
 * StoreCockpit\Foo\Bar              -> includes/Foo/Bar.php
 * StoreCockpit\Modules\FakeOrder\X  -> modules/fake-order/X.php
 *
 * @package StoreCockpit
 */

namespace StoreCockpit;

defined( 'ABSPATH' ) || exit;

final class Autoloader {

	public static function register(): void {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	public static function load( string $class_name ): void {
		$prefix = 'StoreCockpit\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$parts = explode( '\\', substr( $class_name, strlen( $prefix ) ) );

		if ( 'Modules' === $parts[0] && count( $parts ) > 2 ) {
			array_shift( $parts );
			$folder = strtolower( preg_replace( '/(?<!^)[A-Z]/', '-$0', array_shift( $parts ) ) );
			$path   = STCP_PATH . 'modules/' . $folder . '/' . implode( '/', $parts ) . '.php';
		} else {
			$path = STCP_PATH . 'includes/' . implode( '/', $parts ) . '.php';
		}

		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
}
