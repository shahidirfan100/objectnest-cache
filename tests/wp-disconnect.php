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
