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

if ( ! in_array( $backend, array( 'memcached', 'disk' ), true ) ) {
	WP_CLI::error( 'Set OBJECTNEST_TEST_BACKEND to memcached or disk.' );
}

$install = static function() use ( $backend ) {
	return 'memcached' === $backend
		? \ObjectNest\Cache\Dropin::connect()
		: \ObjectNest\Cache\Dropin::install_disk();
};

$result = $install();

if ( empty( $result['success'] ) ) {
	WP_CLI::error( isset( $result['message'] ) ? $result['message'] : 'The backend could not be installed.' );
}

$inspection = \ObjectNest\Cache\Dropin::inspect();

if ( ! $inspection['ours'] || $backend !== $inspection['backend'] ) {
	WP_CLI::error( 'The installed ObjectNest drop-in does not match the requested backend.' );
}

$removed_active_dropin = false;
$watch_deletion        = static function( $path ) use ( $inspection, &$removed_active_dropin ) {
	if ( $inspection['path'] === $path ) {
		$removed_active_dropin = true;
	}

	return $path;
};

add_filter( 'wp_delete_file', $watch_deletion );
$result = $install();
remove_filter( 'wp_delete_file', $watch_deletion );

if ( empty( $result['success'] ) || $removed_active_dropin ) {
	WP_CLI::error( 'Replacing the active drop-in must not delete it first.' );
}

WP_CLI::success( sprintf( 'Installed the %s backend.', $backend ) );
