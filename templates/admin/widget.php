<?php
/**
 * ObjectNest Cache WordPress Dashboard widget.
 *
 * @package ObjectNest\Cache
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$objectnest_widget_state    = $objectnest_status['state'];
$objectnest_widget_stats    = $objectnest_status['stats'];
$objectnest_widget_endpoint = $objectnest_status['connection']['endpoint'];
$objectnest_widget_url      = admin_url( 'admin.php?page=' . \ObjectNest\Cache\Admin::SLUG );
?>
<div class="objectnest-widget objectnest-widget--<?php echo esc_attr( $objectnest_widget_state['tone'] ); ?>">
	<div class="objectnest-widget-heading">
		<div>
			<span class="objectnest-widget-label"><?php esc_html_e( 'Cache status', 'objectnest-cache' ); ?></span>
			<strong><?php echo esc_html( $objectnest_widget_state['label'] ); ?></strong>
		</div>
		<?php if ( $objectnest_widget_endpoint ) : ?>
			<code><?php echo esc_html( $objectnest_widget_endpoint ); ?></code>
		<?php endif; ?>
	</div>

	<?php if ( $objectnest_widget_stats['available'] ) : ?>
		<div class="objectnest-widget-metrics">
			<div class="objectnest-widget-metric">
				<span><?php esc_html_e( 'Hit ratio', 'objectnest-cache' ); ?></span>
				<strong><?php echo esc_html( $objectnest_widget_stats['hit_ratio'] ); ?></strong>
			</div>
			<div class="objectnest-widget-metric">
				<span><?php esc_html_e( 'Memory used', 'objectnest-cache' ); ?></span>
				<strong><?php echo esc_html( $objectnest_widget_stats['memory_used'] ); ?></strong>
			</div>
			<div class="objectnest-widget-metric">
				<span><?php esc_html_e( 'Items', 'objectnest-cache' ); ?></span>
				<strong><?php echo esc_html( $objectnest_widget_stats['items'] ); ?></strong>
			</div>
			<div class="objectnest-widget-metric">
				<span><?php esc_html_e( 'Evictions', 'objectnest-cache' ); ?></span>
				<strong><?php echo esc_html( $objectnest_widget_stats['evictions'] ); ?></strong>
			</div>
		</div>
		<p class="objectnest-widget-note">
			<?php
			/* translators: %s: Memcached uptime. */
			printf( esc_html__( 'Live server data · Uptime %s', 'objectnest-cache' ), esc_html( $objectnest_widget_stats['uptime'] ) );
			?>
		</p>
	<?php else : ?>
		<p class="objectnest-widget-empty"><?php esc_html_e( 'Connect to a responding Memcached server to see live hit ratio, memory, items, and evictions here.', 'objectnest-cache' ); ?></p>
	<?php endif; ?>

	<p class="objectnest-widget-footer">
		<a class="button button-primary" href="<?php echo esc_url( $objectnest_widget_url ); ?>"><?php esc_html_e( 'Open ObjectNest Cache', 'objectnest-cache' ); ?></a>
	</p>
</div>
