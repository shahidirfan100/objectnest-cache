<?php
/**
 * ObjectNest Cache uninstall cleanup.
 *
 * @package ObjectNest\Cache
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'objectnest_settings' );

if ( defined( 'ABSPATH' ) && defined( 'WP_CONTENT_DIR' ) ) {
	$objectnest_dropin = trailingslashit( WP_CONTENT_DIR ) . 'object-cache.php';

	if ( file_exists( $objectnest_dropin ) && is_readable( $objectnest_dropin ) ) {
		$objectnest_content = file_get_contents( $objectnest_dropin );

		if ( false !== $objectnest_content && false !== strpos( $objectnest_content, 'ObjectNest Cache drop-in' ) ) {
			wp_delete_file( $objectnest_dropin );
		}
	}
}
