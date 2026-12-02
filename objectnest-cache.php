<?php
/**
 * Plugin Name: ObjectNest Cache
 * Description: Manage WordPress Memcached object caching with live health stats, safe drop-in controls, and an optional disk fallback.
 * Version: 1.0.3
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: Shahid Irfan
 * Author URI: https://github.com/shahidirfan100
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: objectnest-cache
 *
 * @package ObjectNest\Cache
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OBJECTNEST_VERSION', '1.0.3' );
define( 'OBJECTNEST_PLUGIN_FILE', __FILE__ );
define( 'OBJECTNEST_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'OBJECTNEST_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once OBJECTNEST_PLUGIN_DIR . 'includes/class-config.php';
require_once OBJECTNEST_PLUGIN_DIR . 'includes/class-connection.php';
require_once OBJECTNEST_PLUGIN_DIR . 'includes/class-dropin.php';
require_once OBJECTNEST_PLUGIN_DIR . 'includes/class-status.php';
require_once OBJECTNEST_PLUGIN_DIR . 'includes/class-admin.php';
require_once OBJECTNEST_PLUGIN_DIR . 'includes/class-activator.php';
require_once OBJECTNEST_PLUGIN_DIR . 'includes/class-deactivator.php';

register_activation_hook( __FILE__, array( 'ObjectNest\\Cache\\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ObjectNest\\Cache\\Deactivator', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function() {
		$plugin = new ObjectNest\Cache\Admin();
		$plugin->run();
	}
);
