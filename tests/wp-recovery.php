<?php
/** Exercise connection failure and recovery on a disposable installation only. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'true' !== getenv( 'GITHUB_ACTIONS' ) || ABSPATH !== getenv( 'WP_PATH' ) . '/' ) {
	exit( 1 );
}

$phase = getenv( 'OBJECTNEST_PHASE' );
$start = microtime( true );
$view  = \ObjectNest\Cache\Status::get();
WP_CLI::log( sprintf( '%s dashboard status generation %.2f ms', $phase, 1000 * ( microtime( true ) - $start ) ) );
if ( $view['state']['key'] !== $phase ) {
	WP_CLI::error( 'Unexpected state ' . $view['state']['key'] );
}

if ( 'offline' === $phase ) {
	update_option( 'objectnest_settings', array( 'mode' => 'custom', 'host' => '127.0.0.1', 'port' => 1, 'fallback' => 'disk' ) );
	$result = \ObjectNest\Cache\Dropin::connect();
	if ( 'fallback' !== $result['code'] ) {
		WP_CLI::error( 'Failed connection did not install disk fallback.' );
	}
} elseif ( 'fallback' === $phase ) {
	$start = microtime( true );
	for ( $i = 0; $i < 100; $i++ ) {
		if ( ! wp_cache_set( 'item-' . $i, str_repeat( 'x', 1024 ), 'recovery', 60 ) ) {
			WP_CLI::error( 'Disk write failed.' );
		}
	}
	WP_CLI::log( sprintf( '100 disk writes of 1 KiB %.2f ms', 1000 * ( microtime( true ) - $start ) ) );
	update_option( 'objectnest_settings', \ObjectNest\Cache\Config::defaults() );
	$start  = microtime( true );
	$result = \ObjectNest\Cache\Dropin::connect();
	WP_CLI::log( sprintf( 'Memcached reconnect %.2f ms', 1000 * ( microtime( true ) - $start ) ) );
	if ( 'connected' !== $result['code'] ) {
		WP_CLI::error( 'Recovery failed.' );
	}
}
