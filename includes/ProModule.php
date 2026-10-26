<?php
/**
 * Base for the modules that are paid features. They exist only in the Pro build; the free build does not contain these folders.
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
