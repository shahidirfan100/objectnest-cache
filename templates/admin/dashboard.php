<?php
/**
 * ObjectNest Cache dashboard.
 *
 * @package ObjectNest\Cache
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$objectnest_state       = $objectnest_status['state'];
$objectnest_dropin      = $objectnest_status['dropin'];
$objectnest_can_flush   = \ObjectNest\Cache\Dropin::can_flush( $objectnest_dropin );
$objectnest_settings    = $objectnest_status['settings'];
$objectnest_stats       = $objectnest_status['stats'];
$objectnest_health      = $objectnest_status['health'];
$objectnest_notice_type = in_array( $objectnest_type, array( 'success', 'warning', 'error', 'info' ), true ) ? $objectnest_type : 'info';
$objectnest_action_url  = admin_url( 'admin-post.php' );
?>
<div class="wrap objectnest-admin">
	<div class="objectnest-shell">
		<header class="objectnest-header">
			<img src="<?php echo esc_url( OBJECTNEST_PLUGIN_URL . 'assets/icon.svg' ); ?>" alt="" width="40" height="40" />
			<h1><?php esc_html_e( 'ObjectNest Cache', 'objectnest-cache' ); ?></h1>
			<div class="objectnest-state objectnest-state--<?php echo esc_attr( $objectnest_state['tone'] ); ?>">
				<span class="objectnest-state-dot" aria-hidden="true"></span>
				<?php echo esc_html( $objectnest_state['label'] ); ?>
			</div>
		</header>

		<?php if ( $objectnest_notice ) : ?>
			<div class="objectnest-notice objectnest-notice--<?php echo esc_attr( $objectnest_notice_type ); ?>" role="status">
				<strong><?php echo esc_html( ucfirst( $objectnest_notice_type ) ); ?>:</strong>
				<?php echo esc_html( $objectnest_notice ); ?>
			</div>
		<?php endif; ?>

		<section class="objectnest-action-bar" aria-labelledby="objectnest-actions-heading">
			<div>
				<h2 id="objectnest-actions-heading"><?php esc_html_e( 'Cache controls', 'objectnest-cache' ); ?></h2>
				<?php if ( $objectnest_dropin['ours'] && ! $objectnest_can_flush ) : ?>
					<p><?php esc_html_e( 'Reconnect using your saved settings to enable safe clearing. Older Memcached drop-ins can still flush the whole server from other plugins or WP-CLI.', 'objectnest-cache' ); ?></p>
				<?php elseif ( $objectnest_can_flush && 'memcached' === $objectnest_dropin['backend'] ) : ?>
					<p><?php esc_html_e( 'Clearing affects this installation and all its network sites. Statistics cover the entire Memcached server.', 'objectnest-cache' ); ?></p>
				<?php elseif ( $objectnest_can_flush ) : ?>
					<p><?php esc_html_e( 'Clear only the ObjectNest disk cache for this installation.', 'objectnest-cache' ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'These controls affect the WordPress object cache only.', 'objectnest-cache' ); ?></p>
				<?php endif; ?>
			</div>
			<div class="objectnest-actions">
				<?php if ( ! $objectnest_dropin['foreign'] ) : ?>
					<form method="post" action="<?php echo esc_url( $objectnest_action_url ); ?>">
						<input type="hidden" name="action" value="objectnest_test" />
						<?php wp_nonce_field( 'objectnest_test' ); ?>
						<button type="submit" class="button objectnest-button objectnest-button--secondary"><?php esc_html_e( 'Test connection', 'objectnest-cache' ); ?></button>
					</form>
				<?php endif; ?>

				<?php if ( $objectnest_dropin['ours'] ) : ?>
					<?php if ( ! $objectnest_can_flush || 'disk' === $objectnest_dropin['backend'] || 'offline' === $objectnest_state['key'] ) : ?>
						<form method="post" action="<?php echo esc_url( $objectnest_action_url ); ?>">
							<input type="hidden" name="action" value="objectnest_connect" />
							<?php wp_nonce_field( 'objectnest_connect' ); ?>
							<button type="submit" class="button button-primary objectnest-button objectnest-button--primary"><?php echo $objectnest_can_flush ? esc_html__( 'Retry Memcached', 'objectnest-cache' ) : esc_html__( 'Reconnect', 'objectnest-cache' ); ?></button>
						</form>
					<?php endif; ?>
					<?php if ( $objectnest_can_flush ) : ?>
						<form method="post" action="<?php echo esc_url( $objectnest_action_url ); ?>">
							<input type="hidden" name="action" value="objectnest_flush" />
							<?php wp_nonce_field( 'objectnest_flush' ); ?>
							<button type="submit" class="button objectnest-button objectnest-button--secondary" data-objectnest-confirm="<?php esc_attr_e( 'Clear the object cache for this entire WordPress installation?', 'objectnest-cache' ); ?>"><?php esc_html_e( 'Clear object cache', 'objectnest-cache' ); ?></button>
						</form>
					<?php endif; ?>
					<form method="post" action="<?php echo esc_url( $objectnest_action_url ); ?>">
						<input type="hidden" name="action" value="objectnest_disconnect" />
						<?php wp_nonce_field( 'objectnest_disconnect' ); ?>
						<button type="submit" class="button objectnest-button objectnest-button--danger" data-objectnest-confirm="<?php esc_attr_e( 'Disconnect ObjectNest and remove its object-cache.php drop-in? Your saved settings will remain.', 'objectnest-cache' ); ?>"><?php esc_html_e( 'Disconnect', 'objectnest-cache' ); ?></button>
					</form>
				<?php else : ?>
					<?php if ( ! $objectnest_dropin['foreign'] ) : ?>
						<form method="post" action="<?php echo esc_url( $objectnest_action_url ); ?>">
							<input type="hidden" name="action" value="objectnest_connect" />
							<?php wp_nonce_field( 'objectnest_connect' ); ?>
							<button type="submit" class="button button-primary objectnest-button objectnest-button--primary"><?php esc_html_e( 'Connect ObjectNest', 'objectnest-cache' ); ?></button>
						</form>
					<?php endif; ?>
				<?php endif; ?>
			</div>
		</section>

		<?php if ( $objectnest_stats['available'] ) : ?>
			<section class="objectnest-metric-grid" aria-label="<?php esc_attr_e( 'Cache summary', 'objectnest-cache' ); ?>">
				<div class="objectnest-metric">
					<span class="objectnest-metric-label"><?php esc_html_e( 'Hit ratio', 'objectnest-cache' ); ?></span>
					<strong><?php echo esc_html( $objectnest_stats['hit_ratio'] ); ?></strong>
					<span><?php esc_html_e( 'Share of successful reads', 'objectnest-cache' ); ?></span>
				</div>
				<div class="objectnest-metric">
					<span class="objectnest-metric-label"><?php esc_html_e( 'Memory in use', 'objectnest-cache' ); ?></span>
					<strong><?php echo esc_html( $objectnest_stats['memory_used'] ); ?></strong>
					<span><?php /* translators: %1$s: Memcached server memory limit. */ printf( esc_html__( 'Server limit: %1$s', 'objectnest-cache' ), esc_html( $objectnest_stats['memory_limit'] ) ); ?></span>
				</div>
				<div class="objectnest-metric">
					<span class="objectnest-metric-label"><?php esc_html_e( 'Current items', 'objectnest-cache' ); ?></span>
					<strong><?php echo esc_html( $objectnest_stats['items'] ); ?></strong>
					<span><?php /* translators: %1$s: Total items stored by the server. */ printf( esc_html__( '%1$s stored since startup', 'objectnest-cache' ), esc_html( $objectnest_stats['total_items'] ) ); ?></span>
				</div>
				<div class="objectnest-metric">
					<span class="objectnest-metric-label"><?php esc_html_e( 'Evictions', 'objectnest-cache' ); ?></span>
					<strong><?php echo esc_html( $objectnest_stats['evictions'] ); ?></strong>
					<span><?php esc_html_e( 'Items removed to make room', 'objectnest-cache' ); ?></span>
				</div>
			</section>
		<?php endif; ?>

		<div class="objectnest-content-grid">
			<section class="objectnest-panel" aria-labelledby="objectnest-health-heading">
				<div class="objectnest-panel-heading">
					<div>
						<h2 id="objectnest-health-heading"><?php esc_html_e( 'Connection health', 'objectnest-cache' ); ?></h2>
					</div>
					<?php if ( $objectnest_status['connection']['endpoint'] ) : ?>
						<code><?php echo esc_html( $objectnest_status['connection']['endpoint'] ); ?></code>
					<?php endif; ?>
				</div>
				<ul class="objectnest-health-list">
					<?php foreach ( $objectnest_health as $objectnest_item ) : ?>
						<li class="objectnest-health-item objectnest-health-item--<?php echo esc_attr( $objectnest_item['state'] ); ?>">
							<span class="dashicons <?php echo esc_attr( 'pass' === $objectnest_item['state'] ? 'dashicons-yes-alt' : ( 'warn' === $objectnest_item['state'] ? 'dashicons-warning' : 'dashicons-dismiss' ) ); ?>" aria-hidden="true"></span>
							<span class="screen-reader-text"><?php echo 'pass' === $objectnest_item['state'] ? esc_html__( 'Passed', 'objectnest-cache' ) : ( 'warn' === $objectnest_item['state'] ? esc_html__( 'Warning', 'objectnest-cache' ) : esc_html__( 'Failed', 'objectnest-cache' ) ); ?></span>
							<div>
								<strong><?php echo esc_html( $objectnest_item['label'] ); ?></strong>
								<p><?php echo esc_html( $objectnest_item['detail'] ); ?></p>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
				<div class="objectnest-guidance">
					<?php if ( 'connected' === $objectnest_state['key'] ) : ?>
						<p><?php esc_html_e( 'If evictions keep rising, check the server memory limit and which applications share it.', 'objectnest-cache' ); ?></p>
					<?php elseif ( 'offline' === $objectnest_state['key'] ) : ?>
						<p><?php esc_html_e( 'The Memcached drop-in is installed. Disk fallback is inactive. Check the server and saved endpoint, then retry. If the connection fails and disk fallback is enabled, retrying switches this installation to disk.', 'objectnest-cache' ); ?></p>
					<?php elseif ( 'fallback' === $objectnest_state['key'] ) : ?>
						<p><?php esc_html_e( 'Check the PHP memcached extension and saved endpoint. Select Retry Memcached when the server is available.', 'objectnest-cache' ); ?></p>
					<?php elseif ( 'conflict' === $objectnest_state['key'] ) : ?>
						<p><?php esc_html_e( 'Review the current object-cache.php with your host before switching providers.', 'objectnest-cache' ); ?></p>
					<?php elseif ( 'missing_extension' === $objectnest_state['key'] ) : ?>
						<p><?php esc_html_e( 'Ask your host to enable the PECL memcached extension for the PHP version used by WordPress. The legacy memcache extension is different.', 'objectnest-cache' ); ?></p>
					<?php else : ?>
						<p><?php esc_html_e( 'Save a custom endpoint if your host does not use the common local ports, then test the connection. ObjectNest will keep your settings if the test fails.', 'objectnest-cache' ); ?></p>
					<?php endif; ?>
				</div>
			</section>
			<section class="objectnest-panel" aria-labelledby="objectnest-settings-heading">
				<div class="objectnest-panel-heading">
					<div>
						<h2 id="objectnest-settings-heading"><?php esc_html_e( 'Connection settings', 'objectnest-cache' ); ?></h2>
					</div>
				</div>
				<form method="post" action="options.php" class="objectnest-settings-form">
					<?php settings_fields( 'objectnest_settings_group' ); ?>
					<div class="objectnest-form-grid">
						<div class="objectnest-field objectnest-field--wide">
							<label for="objectnest-mode"><?php esc_html_e( 'Server selection', 'objectnest-cache' ); ?></label>
							<select id="objectnest-mode" aria-describedby="objectnest-mode-help" name="objectnest_settings[mode]">
								<option value="auto" <?php selected( $objectnest_settings['mode'], 'auto' ); ?>><?php esc_html_e( 'Automatic discovery', 'objectnest-cache' ); ?></option>
								<option value="custom" <?php selected( $objectnest_settings['mode'], 'custom' ); ?>><?php esc_html_e( 'Use a custom endpoint', 'objectnest-cache' ); ?></option>
							</select>
							<p class="description" id="objectnest-mode-help"><?php esc_html_e( 'Use the host and port from your provider for a custom endpoint.', 'objectnest-cache' ); ?></p>
						</div>
						<div class="objectnest-field objectnest-custom-field">
							<label for="objectnest-host"><?php esc_html_e( 'Host', 'objectnest-cache' ); ?></label>
							<input type="text" id="objectnest-host" name="objectnest_settings[host]" value="<?php echo esc_attr( $objectnest_settings['host'] ); ?>" autocomplete="off" />
						</div>
						<div class="objectnest-field objectnest-custom-field">
							<label for="objectnest-port"><?php esc_html_e( 'Port', 'objectnest-cache' ); ?></label>
							<input type="number" id="objectnest-port" name="objectnest_settings[port]" value="<?php echo esc_attr( $objectnest_settings['port'] ); ?>" min="1" max="65535" inputmode="numeric" />
						</div>
						<div class="objectnest-field objectnest-field--wide">
							<label for="objectnest-fallback"><?php esc_html_e( 'If Memcached fails during connection', 'objectnest-cache' ); ?></label>
							<select id="objectnest-fallback" aria-describedby="objectnest-fallback-help" name="objectnest_settings[fallback]">
								<option value="disk" <?php selected( $objectnest_settings['fallback'], 'disk' ); ?>><?php esc_html_e( 'Use the disk fallback', 'objectnest-cache' ); ?></option>
								<option value="none" <?php selected( $objectnest_settings['fallback'], 'none' ); ?>><?php esc_html_e( 'Do not install a fallback', 'objectnest-cache' ); ?></option>
							</select>
							<p class="description" id="objectnest-fallback-help"><?php esc_html_e( 'Fallback applies when you connect or retry.', 'objectnest-cache' ); ?></p>
						</div>
					</div>
					<div class="objectnest-form-footer">
						<p class="description"><?php esc_html_e( 'Save changes before connecting.', 'objectnest-cache' ); ?></p>
						<?php submit_button( __( 'Save settings', 'objectnest-cache' ), 'primary objectnest-button objectnest-button--primary', 'submit', false ); ?>
					</div>
				</form>
				<p class="objectnest-note"><?php esc_html_e( 'Keep Memcached on a private network. Block public access to port 11211.', 'objectnest-cache' ); ?></p>
			</section>
		</div>

		<section class="objectnest-panel" aria-labelledby="objectnest-stats-heading">
			<div class="objectnest-panel-heading">
				<div>
					<h2 id="objectnest-stats-heading"><?php esc_html_e( 'Memcached statistics', 'objectnest-cache' ); ?></h2>
				</div>
				<?php if ( $objectnest_stats['available'] ) : ?>
					<code><?php echo esc_html( $objectnest_stats['version'] ); ?></code>
				<?php endif; ?>
			</div>
			<?php if ( $objectnest_stats['available'] ) : ?>
				<dl class="objectnest-stats">
					<div><dt><?php esc_html_e( 'Server uptime', 'objectnest-cache' ); ?></dt><dd><?php echo esc_html( $objectnest_stats['uptime'] ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Current connections', 'objectnest-cache' ); ?></dt><dd><?php echo esc_html( $objectnest_stats['connections'] ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Cache hits', 'objectnest-cache' ); ?></dt><dd><?php echo esc_html( $objectnest_stats['hits'] ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Cache misses', 'objectnest-cache' ); ?></dt><dd><?php echo esc_html( $objectnest_stats['misses'] ); ?></dd></div>
					<div><dt><?php esc_html_e( 'GET commands', 'objectnest-cache' ); ?></dt><dd><?php echo esc_html( $objectnest_stats['cmd_get'] ); ?></dd></div>
					<div><dt><?php esc_html_e( 'SET commands', 'objectnest-cache' ); ?></dt><dd><?php echo esc_html( $objectnest_stats['cmd_set'] ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Network read', 'objectnest-cache' ); ?></dt><dd><?php echo esc_html( $objectnest_stats['bytes_read'] ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Network written', 'objectnest-cache' ); ?></dt><dd><?php echo esc_html( $objectnest_stats['bytes_written'] ); ?></dd></div>
				</dl>
			<?php else : ?>
				<p class="objectnest-empty-state"><?php esc_html_e( 'No live server data. Hit ratio, memory use and evictions appear when Memcached responds.', 'objectnest-cache' ); ?></p>
			<?php endif; ?>
		</section>
	</div>
</div>
