<?php
/**
 * Exercise the installed cache drop-in inside a real WordPress bootstrap.
 *
 * @package ObjectNest\Cache\Tests
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

$expected_backend = getenv( 'OBJECTNEST_TEST_BACKEND' );
$prefix           = 'objectnest-ci-' . ( getenv( 'GITHUB_RUN_ID' ) ? getenv( 'GITHUB_RUN_ID' ) : 'local' );
$group            = 'objectnest-ci';

function objectnest_ci_assert( $condition, $message ) {
	if ( ! $condition ) {
		WP_CLI::error( $message );
	}
}

objectnest_ci_assert( defined( 'OBJECTNEST_CACHE_BACKEND' ), 'The drop-in backend constant is missing.' );
objectnest_ci_assert( $expected_backend === OBJECTNEST_CACHE_BACKEND, 'WordPress loaded a different backend than expected.' );
objectnest_ci_assert( wp_using_ext_object_cache(), 'WordPress did not load the external object cache.' );
objectnest_ci_assert( wp_cache_supports( 'get_multiple' ), 'The get_multiple capability is missing.' );
objectnest_ci_assert( wp_cache_supports( 'set_multiple' ), 'The set_multiple capability is missing.' );
objectnest_ci_assert( wp_cache_supports( 'add_multiple' ), 'The add_multiple capability is missing.' );
objectnest_ci_assert( wp_cache_supports( 'delete_multiple' ), 'The delete_multiple capability is missing.' );
objectnest_ci_assert( wp_cache_supports( 'flush_runtime' ), 'The flush_runtime capability is missing.' );
objectnest_ci_assert( ! wp_cache_supports( 'flush_group' ), 'Unsupported group flushing must not be advertised.' );
objectnest_ci_assert( false === wp_cache_flush_group( $group ), 'Unsupported group flushing must fail safely.' );

// Use two installations with the same server and salt but distinct table prefixes.
if ( 'memcached' === $expected_backend ) {
	global $table_prefix;
	$original_prefix = $table_prefix;
	$table_prefix    = 'peer_';
	$peer            = new WP_Object_Cache( OBJECTNEST_PREDEFINED_SERVER );
	$table_prefix    = $original_prefix;
	objectnest_ci_assert( $peer->set( 'shared-key', 'peer', $group ), 'Peer write failed.' );
	objectnest_ci_assert( wp_cache_set( 'shared-key', 'primary', $group ), 'Primary write failed.' );
	$result = \ObjectNest\Cache\Dropin::flush_cache();
	objectnest_ci_assert( $result['success'], 'Admin flush failed.' );
	$fresh = new WP_Object_Cache( OBJECTNEST_PREDEFINED_SERVER );
	objectnest_ci_assert( false === $fresh->get( 'shared-key', $group ), 'Primary entry survived.' );
	objectnest_ci_assert( wp_cache_flush(), 'Core flush failed.' );
	$table_prefix = 'peer_';
	$reader       = new WP_Object_Cache( OBJECTNEST_PREDEFINED_SERVER );
	$table_prefix = $original_prefix;
	objectnest_ci_assert( 'peer' === $reader->get( 'shared-key', $group ), 'Shared-pool neighbor was cleared.' );
	$reader->delete( 'shared-key', $group );
	WP_CLI::success( 'Shared Memcached pool isolation verified.' );
}

$batch = array(
	$prefix . '-one'   => 'first',
	$prefix . '-false' => false,
);

$set_results = wp_cache_set_multiple( $batch, $group, 0 );
objectnest_ci_assert( is_array( $set_results ) && 2 === count( $set_results ), 'Batch set did not return one result per key.' );
objectnest_ci_assert( ! empty( $set_results[ $prefix . '-one' ] ) && ! empty( $set_results[ $prefix . '-false' ] ), 'Batch set failed to write all values.' );

$found = null;
objectnest_ci_assert( 'first' === wp_cache_get( $prefix . '-one', $group, false, $found ) && $found, 'A persistent value could not be read.' );
$found = null;
objectnest_ci_assert( false === wp_cache_get( $prefix . '-false', $group, false, $found ) && $found, 'A cached false value was reported as a miss.' );

$existing_add = wp_cache_add( $prefix . '-one', 'replacement', $group );
objectnest_ci_assert( false === $existing_add, 'Add overwrote an existing value.' );
objectnest_ci_assert( 'first' === wp_cache_get( $prefix . '-one', $group ), 'A failed add changed the stored value.' );

$new_add_results = wp_cache_add_multiple( array( $prefix . '-two' => 'second' ), $group );
objectnest_ci_assert( is_array( $new_add_results ) && ! empty( $new_add_results[ $prefix . '-two' ] ), 'Batch add failed for a new key.' );

$multiple = wp_cache_get_multiple( array( $prefix . '-one', $prefix . '-missing' ), $group );
objectnest_ci_assert( isset( $multiple[ $prefix . '-one' ] ) && 'first' === $multiple[ $prefix . '-one' ], 'Batch get did not return the stored value.' );
objectnest_ci_assert( array_key_exists( $prefix . '-missing', $multiple ) && false === $multiple[ $prefix . '-missing' ], 'Batch get did not report a miss.' );

objectnest_ci_assert( wp_cache_set( $prefix . '-counter', 0, $group ), 'Could not write the counter value.' );
objectnest_ci_assert( 4 === wp_cache_incr( $prefix . '-counter', 4, $group ), 'Increment returned an unexpected value.' );
objectnest_ci_assert( 2 === wp_cache_decr( $prefix . '-counter', 2, $group ), 'Decrement returned an unexpected value.' );

wp_cache_set( $prefix . '-runtime-flush', 'retained', $group );
wp_cache_flush_runtime();
objectnest_ci_assert( 'retained' === wp_cache_get( $prefix . '-runtime-flush', $group ), 'Runtime flush removed a persistent value.' );

$delete_results = wp_cache_delete_multiple( array( $prefix . '-one', $prefix . '-false', $prefix . '-two', $prefix . '-counter', $prefix . '-runtime-flush' ), $group );
objectnest_ci_assert( is_array( $delete_results ) && 5 === count( $delete_results ), 'Batch delete did not return one result per key.' );

objectnest_ci_assert( wp_cache_set( $prefix . '-ttl', 'expires', $group, 5 ), 'Could not write the TTL regression value.' );
WP_CLI::success( sprintf( 'WordPress cache contract passed for %s.', $expected_backend ) );
