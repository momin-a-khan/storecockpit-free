<?php
/**
 * Base for the modules that are paid features. Everything ships in this one plugin; there is no free edition.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit;

defined( 'ABSPATH' ) || exit;

abstract class ProModule extends Module {

	public function is_pro(): bool {
		return true;
	}
}
