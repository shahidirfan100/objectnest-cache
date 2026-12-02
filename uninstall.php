<?php
/**
 * ObjectNest Cache uninstall cleanup.
 *
 * @package ObjectNest\Cache
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'objectnest_settings' );

if ( defined( 'ABSPATH' ) && defined( 'WP_CONTENT_DIR' ) ) {
	require_once __DIR__ . '/includes/class-dropin.php';
	$objectnest_dropin = \ObjectNest\Cache\Dropin::inspect();

	if ( $objectnest_dropin['ours'] ) {
		wp_delete_file( $objectnest_dropin['path'] );
	}
}
