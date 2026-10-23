<?php
/**
 * Activation logic.
 *
 * @package ObjectNest\Cache
 */

namespace ObjectNest\Cache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates defaults and performs a safe first connection attempt.
 */
class Activator {
	/**
	 * Activate the plugin.
	*
	 * @return void
	 */
	public static function activate() {
		Config::ensure_defaults();

		$dropin = Dropin::inspect();

		if ( ! $dropin['exists'] ) {
			Dropin::connect();
		}
	}
}
