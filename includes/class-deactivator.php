<?php
/**
 * Deactivation logic.
 *
 * @package ObjectNest\Cache
 */

namespace ObjectNest\Cache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles plugin deactivation without breaking WordPress bootstrap.
 */
class Deactivator {
	/**
	 * Deactivate the plugin.
	*
	 * @return void
	 */
	public static function deactivate() {
		/*
		 * WordPress loads object-cache.php before active plugins. Removing the
		 * drop-in during this request can leave a later bootstrap call without
		 * the file it requires. Keep the owned drop-in in place; administrators
		 * can disconnect it safely from ObjectNest Cache before deactivation.
		 */
	}
}
