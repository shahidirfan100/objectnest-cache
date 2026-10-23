<?php
/**
 * Confirm an expiring cache value is gone in a separate WordPress request.
 *
 * @package ObjectNest\Cache\Tests
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

$run_id = getenv( 'GITHUB_RUN_ID' ) ? getenv( 'GITHUB_RUN_ID' ) : '';
$prefix = 'objectnest-ci-' . ( $run_id ? $run_id : 'local' );
$found  = null;
$value  = wp_cache_get( $prefix . '-ttl', 'objectnest-ci', false, $found );

if ( false !== $value || $found ) {
	WP_CLI::error( 'An expired value remained available in a later WordPress request.' );
}

WP_CLI::success( 'Cache TTL expired across WordPress requests.' );
