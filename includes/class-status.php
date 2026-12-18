<?php
/**
 * Dashboard status and statistics formatting.
 *
 * @package ObjectNest\Cache
 */

namespace ObjectNest\Cache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Produces a single safe view model for the admin screen.
 */
class Status {
	/**
	 * Build live status data.
	*
	 * @return array
	 */
	public static function get() {
		$settings    = Config::get();
		$dropin      = Dropin::inspect();
		$probe       = array( 'success' => false, 'code' => 'not_checked', 'message' => '' );
		$active_host = '';
		$active_port = 0;

		if ( $dropin['ours'] && 'memcached' === $dropin['backend'] ) {
			$active_host = $dropin['host'];
			$active_port = $dropin['port'];
			$probe       = Connection::probe( $active_host, $active_port );
		} elseif ( ! $dropin['exists'] && class_exists( 'Memcached' ) ) {
			$probe = Connection::discover();
		}

		$stats = ! empty( $probe['success'] ) && isset( $probe['stats'] ) && is_array( $probe['stats'] ) ? $probe['stats'] : array();
		$state = self::state( $dropin, $probe );

		return array(
			'settings'   => $settings,
			'dropin'     => $dropin,
			'probe'      => $probe,
			'stats'      => self::stats( $stats, $probe ),
			'state'      => $state,
			'health'     => self::health( $dropin, $probe, $stats ),
			'connection' => array(
				'host'     => $active_host ? $active_host : ( 'custom' === $settings['mode'] ? $settings['host'] : '' ),
				'port'     => $active_port ? $active_port : ( 'custom' === $settings['mode'] ? $settings['port'] : 0 ),
				'endpoint' => $active_host && $active_port ? $active_host . ':' . $active_port : '',
			),
		);
	}

	/**
	 * Return headline state.
	*
	 * @param array $dropin Drop-in data.
	 * @param array $probe Probe data.
	 * @return array
	 */
	private static function state( $dropin, $probe ) {
		if ( $dropin['foreign'] ) {
			return array( 'key' => 'conflict', 'label' => __( 'Another cache backend is active', 'objectnest-cache' ), 'tone' => 'danger' );
		}

		if ( $dropin['ours'] && 'disk' === $dropin['backend'] ) {
			return array( 'key' => 'fallback', 'label' => __( 'Disk fallback is active', 'objectnest-cache' ), 'tone' => 'warning' );
		}

		if ( $dropin['ours'] && 'memcached' === $dropin['backend'] && ! empty( $probe['success'] ) ) {
			return array( 'key' => 'connected', 'label' => __( 'Memcached is connected', 'objectnest-cache' ), 'tone' => 'success' );
		}

		if ( 'missing_extension' === $probe['code'] ) {
			return array( 'key' => 'missing_extension', 'label' => __( 'PHP extension needed', 'objectnest-cache' ), 'tone' => 'danger' );
		}

		if ( $dropin['ours'] && 'memcached' === $dropin['backend'] ) {
			return array( 'key' => 'offline', 'label' => __( 'Memcached check failed', 'objectnest-cache' ), 'tone' => 'danger' );
		}

		if ( ! empty( $probe['success'] ) ) {
			return array( 'key' => 'ready', 'label' => __( 'Memcached is ready to connect', 'objectnest-cache' ), 'tone' => 'info' );
		}

		return array( 'key' => 'disconnected', 'label' => __( 'Not connected', 'objectnest-cache' ), 'tone' => 'neutral' );
	}

	/**
	 * Build health checklist.
	*
	 * @param array $dropin Drop-in data.
	 * @param array $probe Probe data.
	 * @param array $stats Statistics.
	 * @return array
	 */
	private static function health( $dropin, $probe, $stats ) {
		$health = array(
			array(
				'key'     => 'extension',
				'label'   => __( 'PHP Memcached extension', 'objectnest-cache' ),
				'state'   => class_exists( 'Memcached' ) ? 'pass' : 'fail',
				'detail'  => class_exists( 'Memcached' ) ? __( 'Available to WordPress.', 'objectnest-cache' ) : __( 'Install the PECL memcached extension, not the legacy memcache extension.', 'objectnest-cache' ),
			),
			array(
				'key'    => 'dropin',
				'label'  => __( 'WordPress object-cache.php', 'objectnest-cache' ),
				'state'  => $dropin['foreign'] ? 'fail' : ( $dropin['ours'] ? 'pass' : 'warn' ),
				'detail' => $dropin['foreign'] ? __( 'Another backend owns the drop-in. ObjectNest will not overwrite it.', 'objectnest-cache' ) : ( $dropin['ours'] ? __( 'ObjectNest owns the active drop-in.', 'objectnest-cache' ) : __( 'No ObjectNest drop-in is active yet.', 'objectnest-cache' ) ),
			),
			array(
				'key'    => 'server',
				'label'  => __( 'Memcached server', 'objectnest-cache' ),
				'state'  => ! empty( $probe['success'] ) ? 'pass' : ( 'missing_extension' === $probe['code'] ? 'fail' : 'warn' ),
				/* translators: %1$s: Memcached endpoint. */
				'detail' => ! empty( $probe['success'] ) ? sprintf( __( 'Responding at %1$s.', 'objectnest-cache' ), isset( $probe['endpoint'] ) ? $probe['endpoint'] : '' ) : ( isset( $probe['message'] ) && $probe['message'] ? $probe['message'] : __( 'Run a connection test to check the configured endpoint.', 'objectnest-cache' ) ),
			),
		);

		if ( ! empty( $stats ) ) {
			$limit = self::integer( $stats, 'limit_maxbytes' );
			$used  = self::integer( $stats, 'bytes' );
			$ratio = $limit > 0 ? ( $used / $limit ) * 100 : 0;

			$health[] = array(
				'key'    => 'memory',
				'label'  => __( 'Memory pressure', 'objectnest-cache' ),
				'state'  => $ratio >= 90 ? 'warn' : 'pass',
				/* translators: %1$s: Used memory. %2$s: Server memory limit. */
				'detail' => sprintf( __( '%1$s of %2$s used.', 'objectnest-cache' ), self::bytes( $used ), self::bytes( $limit ) ),
			);
			$health[] = array(
				'key'    => 'evictions',
				'label'  => __( 'Evictions', 'objectnest-cache' ),
				'state'  => self::integer( $stats, 'evictions' ) > 0 ? 'warn' : 'pass',
				/* translators: %1$s: Number of evicted items. */
				'detail' => self::integer( $stats, 'evictions' ) > 0 ? sprintf( __( '%1$s items have been evicted.', 'objectnest-cache' ), number_format_i18n( self::integer( $stats, 'evictions' ) ) ) : __( 'No evictions reported by the server.', 'objectnest-cache' ),
			);
		}

		return $health;
	}

	/**
	 * Normalize statistics for the template.
	*
	 * @param array $raw   Raw server stats.
	 * @param array $probe Probe data.
	 * @return array
	 */
	private static function stats( $raw, $probe ) {
		$hits   = self::integer( $raw, 'get_hits' );
		$misses = self::integer( $raw, 'get_misses' );
		$total  = $hits + $misses;
		$ratio  = $total > 0 ? round( ( $hits / $total ) * 100, 2 ) : 0;

		return array(
			'available'       => ! empty( $probe['success'] ),
			'version'         => isset( $probe['version'] ) ? $probe['version'] : __( 'Unavailable', 'objectnest-cache' ),
			'uptime'          => self::duration( self::integer( $raw, 'uptime' ) ),
			'hit_ratio'       => $ratio . '%',
			'hits'            => number_format_i18n( $hits ),
			'misses'          => number_format_i18n( $misses ),
			'items'           => number_format_i18n( self::integer( $raw, 'curr_items' ) ),
			'total_items'     => number_format_i18n( self::integer( $raw, 'total_items' ) ),
			'memory_used'     => self::bytes( self::integer( $raw, 'bytes' ) ),
			'memory_limit'    => self::bytes( self::integer( $raw, 'limit_maxbytes' ) ),
			'connections'     => number_format_i18n( self::integer( $raw, 'curr_connections' ) ),
			'evictions'       => number_format_i18n( self::integer( $raw, 'evictions' ) ),
			'bytes_read'      => self::bytes( self::integer( $raw, 'bytes_read' ) ),
			'bytes_written'   => self::bytes( self::integer( $raw, 'bytes_written' ) ),
			'cmd_get'         => number_format_i18n( self::integer( $raw, 'cmd_get' ) ),
			'cmd_set'         => number_format_i18n( self::integer( $raw, 'cmd_set' ) ),
		);
	}

	/**
	 * Return an integer statistic.
	*
	 * @param array  $stats Stats.
	 * @param string $key   Key.
	 * @return int
	 */
	private static function integer( $stats, $key ) {
		return isset( $stats[ $key ] ) && is_numeric( $stats[ $key ] ) ? max( 0, (int) $stats[ $key ] ) : 0;
	}

	/**
	 * Format bytes for operators.
	*
	 * @param int $bytes Bytes.
	 * @return string
	 */
	private static function bytes( $bytes ) {
		$bytes = max( 0, (int) $bytes );
		$units = array( 'B', 'KB', 'MB', 'GB', 'TB' );
		$index = 0;

		while ( $bytes >= 1024 && $index < count( $units ) - 1 ) {
			$bytes /= 1024;
			++$index;
		}

		return number_format_i18n( $bytes, $index > 0 ? 1 : 0 ) . ' ' . $units[ $index ];
	}

	/**
	 * Format seconds as a compact duration.
	*
	 * @param int $seconds Seconds.
	 * @return string
	 */
	private static function duration( $seconds ) {
		$seconds = max( 0, (int) $seconds );
		$days    = floor( $seconds / DAY_IN_SECONDS );
		$hours   = floor( ( $seconds % DAY_IN_SECONDS ) / HOUR_IN_SECONDS );
		$minutes = floor( ( $seconds % HOUR_IN_SECONDS ) / MINUTE_IN_SECONDS );

		if ( $days > 0 ) {
			/* translators: %d: Number of days. */
			return sprintf( _n( '%d day', '%d days', $days, 'objectnest-cache' ), $days );
		}

		if ( $hours > 0 ) {
			/* translators: %d: Number of hours. */
			return sprintf( _n( '%d hour', '%d hours', $hours, 'objectnest-cache' ), $hours );
		}

		/* translators: %d: Number of minutes. */
		return sprintf( _n( '%d minute', '%d minutes', $minutes, 'objectnest-cache' ), $minutes );
	}
}
