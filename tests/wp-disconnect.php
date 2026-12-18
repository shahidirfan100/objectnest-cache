<?php
/**
 * Remove the test drop-in after integration checks.
 *
 * @package ObjectNest\Cache\Tests
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

$result = \ObjectNest\Cache\Dropin::disconnect();

if ( empty( $result['success'] ) || file_exists( WP_CONTENT_DIR . DIRECTORY_SEPARATOR . 'object-cache.php' ) ) {
	WP_CLI::error( 'The ObjectNest test drop-in was not removed.' );
}

WP_CLI::success( 'Removed the test drop-in.' );

// A signature in a comment does not prove ownership.
if ( 'true' === getenv( 'GITHUB_ACTIONS' ) ) {
	$path = WP_CONTENT_DIR . '/object-cache.php';
	$body = "<?php\n// Another provider replaced the ObjectNest Cache drop-in.\n";
	file_put_contents( $path, $body );
	$hash = hash_file( 'sha256', $path );
	foreach ( array( 'connect', 'install_disk', 'flush_cache', 'disconnect' ) as $method ) {
		$result = \ObjectNest\Cache\Dropin::$method();
		if ( $result['success'] || $hash !== hash_file( 'sha256', $path ) ) {
			WP_CLI::error( "Foreign drop-in failed protection during $method." );
		}
	}
	define( 'WP_UNINSTALL_PLUGIN', 'objectnest-cache/objectnest-cache.php' );
	require OBJECTNEST_PLUGIN_DIR . 'uninstall.php';
	if ( $hash !== hash_file( 'sha256', $path ) ) {
		WP_CLI::error( 'Foreign drop-in changed during uninstall.' );
	}
	WP_CLI::success( "Preserved foreign drop-in SHA-256 $hash through uninstall." );
	unlink( $path );
}
