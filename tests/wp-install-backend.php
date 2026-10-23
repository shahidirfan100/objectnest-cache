<?php
/**
 * Install one ObjectNest backend for the WordPress integration workflow.
 *
 * @package ObjectNest\Cache\Tests
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

$backend = getenv( 'OBJECTNEST_TEST_BACKEND' );

if ( 'memcached' === $backend ) {
	$result = \ObjectNest\Cache\Dropin::connect();
} elseif ( 'disk' === $backend ) {
	$result = \ObjectNest\Cache\Dropin::install_disk();
} else {
	WP_CLI::error( 'Set OBJECTNEST_TEST_BACKEND to memcached or disk.' );
}

if ( empty( $result['success'] ) ) {
	WP_CLI::error( isset( $result['message'] ) ? $result['message'] : 'The backend could not be installed.' );
}

$inspection = \ObjectNest\Cache\Dropin::inspect();

if ( ! $inspection['ours'] || $backend !== $inspection['backend'] ) {
	WP_CLI::error( 'The installed ObjectNest drop-in does not match the requested backend.' );
}

WP_CLI::success( sprintf( 'Installed the %s backend.', $backend ) );
