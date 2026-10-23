<?php
/**
 * Memcached connection probes.
 *
 * @package ObjectNest\Cache
 */

namespace ObjectNest\Cache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Small, bounded Memcached client wrapper used by the dashboard and lifecycle.
 */
class Connection {
	/**
	 * Probe one endpoint and collect its live statistics.
	*
	 * @param string $host Hostname or IP address.
	 * @param int    $port Port number.
	 * @return array
	 */
	public static function probe( $host, $port ) {
		$host = sanitize_text_field( $host );
		$port = absint( $port );

		if ( ! class_exists( 'Memcached' ) ) {
			return self::failure( 'missing_extension', __( 'The PHP Memcached extension is not available.', 'objectnest-cache' ) );
		}

		if ( '' === $host || $port < 1 || $port > 65535 ) {
			return self::failure( 'invalid_endpoint', __( 'The Memcached host or port is invalid.', 'objectnest-cache' ) );
		}

		try {
			$client = new \Memcached();
			self::set_timeouts( $client );

			if ( ! $client->addServer( $host, $port ) ) {
				return self::failure( 'add_server_failed', __( 'The PHP client could not add this Memcached endpoint.', 'objectnest-cache' ) );
			}

			$versions = $client->getVersion();
			$code     = $client->getResultCode();

			if ( false === $versions || ! is_array( $versions ) || empty( $versions ) ) {
				return self::failure( 'unreachable', self::result_message( $code ) );
			}

			$stats = $client->getStats();

			if ( false === $stats || ! is_array( $stats ) || empty( $stats ) ) {
				return self::failure( 'stats_failed', __( 'The server answered, but its statistics could not be read.', 'objectnest-cache' ) );
			}

			$endpoint = $host . ':' . $port;
			$server   = isset( $stats[ $endpoint ] ) && is_array( $stats[ $endpoint ] ) ? $stats[ $endpoint ] : reset( $stats );
			$version  = isset( $versions[ $endpoint ] ) ? $versions[ $endpoint ] : reset( $versions );

			return array(
				'success'   => true,
				'code'      => 'connected',
				'message'   => __( 'Memcached is reachable and returning statistics.', 'objectnest-cache' ),
				'host'      => $host,
				'port'      => $port,
				'endpoint'  => $endpoint,
				'version'   => is_scalar( $version ) ? (string) $version : '',
				'stats'     => is_array( $server ) ? $server : array(),
				'all_stats' => $stats,
			);
		} catch ( \Throwable $exception ) {
			return self::failure( 'probe_exception', __( 'The Memcached probe failed before a connection was established.', 'objectnest-cache' ) );
		}
	}

	/**
	 * Probe configured candidates until one succeeds.
	*
	 * @return array
	 */
	public static function discover() {
		$last = self::failure( 'unreachable', __( 'No configured Memcached endpoint responded.', 'objectnest-cache' ) );

		foreach ( Config::candidates() as $candidate ) {
			$result = self::probe( $candidate['host'], $candidate['port'] );

			if ( ! empty( $result['success'] ) ) {
				return $result;
			}

			$last = $result;
		}

		return $last;
	}

	/**
	 * Set short timeouts so an unavailable endpoint does not stall wp-admin.
	*
	 * @param object $client Memcached client.
	 * @return void
	 */
	private static function set_timeouts( $client ) {
		$options = array(
			'Memcached::OPT_CONNECT_TIMEOUT' => 800,
			'Memcached::OPT_SEND_TIMEOUT'    => 800000,
			'Memcached::OPT_RECV_TIMEOUT'    => 800000,
		);

		foreach ( $options as $constant => $value ) {
			if ( defined( $constant ) ) {
				$constant_value = constant( $constant );

				try {
					$client->setOption( $constant_value, $value );
				} catch ( \Throwable $exception ) {
					// Some libmemcached builds do not expose every timeout option.
				}
			}
		}
	}

	/**
	 * Convert a Memcached result code to a safe operator-facing message.
	*
	 * @param int $code Result code.
	 * @return string
	 */
	public static function result_message( $code ) {
		$messages = array(
			( defined( 'Memcached::RES_HOST_LOOKUP_FAILURE' ) ? \Memcached::RES_HOST_LOOKUP_FAILURE : -1 ) => __( 'The host name could not be resolved.', 'objectnest-cache' ),
			( defined( 'Memcached::RES_CONNECTION_FAILURE' ) ? \Memcached::RES_CONNECTION_FAILURE : -2 ) => __( 'The server refused or dropped the connection.', 'objectnest-cache' ),
			( defined( 'Memcached::RES_TIMEOUT' ) ? \Memcached::RES_TIMEOUT : -3 ) => __( 'The server did not respond before the short connection timeout.', 'objectnest-cache' ),
		);

		if ( isset( $messages[ $code ] ) ) {
			return $messages[ $code ];
		}

		/* translators: %d: Memcached client result code. */
		return sprintf( __( 'Memcached did not respond (client result code %d).', 'objectnest-cache' ), absint( $code ) );
	}

	/**
	 * Make a failure response.
	*
	 * @param string $code Error code.
	 * @param string $message Safe message.
	 * @return array
	 */
	private static function failure( $code, $message ) {
		return array(
			'success' => false,
			'code'    => sanitize_key( $code ),
			'message' => $message,
			'stats'   => array(),
		);
	}
}
