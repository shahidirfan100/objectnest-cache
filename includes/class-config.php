<?php
/**
 * Settings and endpoint configuration.
 *
 * @package ObjectNest\Cache
 */

namespace ObjectNest\Cache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns the plugin's single, non-autoloaded settings option.
 */
class Config {
	const OPTION = 'objectnest_settings';

	/**
	 * Return defaults.
	*
	 * @return array
	 */
	public static function defaults() {
		return array(
			'mode'     => 'auto',
			'host'     => '127.0.0.1',
			'port'     => 11211,
			'fallback' => 'disk',
		);
	}

	/**
	 * Ensure the option exists without enabling autoload.
	*
	 * @return void
	 */
	public static function ensure_defaults() {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, self::defaults(), '', 'no' );
		}
	}

	/**
	 * Return sanitized settings merged with defaults.
	*
	 * @return array
	 */
	public static function get() {
		$value = get_option( self::OPTION, array() );

		if ( ! is_array( $value ) ) {
			$value = array();
		}

		return array_merge( self::defaults(), self::sanitize( $value ) );
	}

	/**
	 * Register the Settings API option.
	*
	 * @return void
	 */
	public static function register() {
		register_setting(
			'objectnest_settings_group',
			self::OPTION,
			array(
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
			)
		);
	}

	/**
	 * Sanitize form input.
	*
	 * @param mixed $input Raw option value.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$mode  = isset( $input['mode'] ) ? sanitize_key( $input['mode'] ) : 'auto';
		$host  = isset( $input['host'] ) ? sanitize_text_field( $input['host'] ) : '127.0.0.1';
		$port  = isset( $input['port'] ) ? absint( $input['port'] ) : 11211;
		$fall  = isset( $input['fallback'] ) ? sanitize_key( $input['fallback'] ) : 'disk';

		if ( ! in_array( $mode, array( 'auto', 'custom' ), true ) ) {
			$mode = 'auto';
		}

		$valid_ip       = false !== filter_var( $host, FILTER_VALIDATE_IP );
		$valid_hostname = (bool) preg_match( '/^(?=.{1,253}$)(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)(?:\.(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?))*\.?$/', $host );

		if ( ! $valid_ip && ! $valid_hostname ) {
			$host = '127.0.0.1';
		}

		if ( $port < 1 || $port > 65535 ) {
			$port = 11211;
		}

		if ( ! in_array( $fall, array( 'disk', 'none' ), true ) ) {
			$fall = 'disk';
		}

		return array(
			'mode'     => $mode,
			'host'     => $host,
			'port'     => $port,
			'fallback' => $fall,
		);
	}

	/**
	 * Return the endpoints used for automatic discovery.
	*
	 * @return array
	 */
	public static function auto_candidates() {
		$candidates = array(
			array( 'host' => '127.0.0.1', 'port' => 11211 ),
			array( 'host' => '127.0.0.1', 'port' => 11212 ),
			array( 'host' => '127.0.0.1', 'port' => 11213 ),
			array( 'host' => '127.0.0.1', 'port' => 20000 ),
			array( 'host' => '127.0.0.1', 'port' => 20001 ),
		);

		if ( function_exists( 'get_current_user' ) && '' !== get_current_user() ) {
			$path = '/home/' . get_current_user() . '/.SGCache/cache_status';

			$content = self::read_status_file( $path );

			if ( false !== $content && preg_match( '/memcache\|\|([0-9]{1,5})/', $content, $matches ) ) {
				$candidates = array( array( 'host' => '127.0.0.1', 'port' => absint( $matches[1] ) ) );
			}
		}

		return $candidates;
	}

	/**
	 * Read the optional host cache-status file with the WordPress Filesystem API.
	 *
	 * This host-specific file is only available on some direct-filesystem hosts.
	 * Avoid prompting for credentials or making a remote filesystem connection
	 * during automatic endpoint discovery.
	 *
	 * @param string $path Absolute host status-file path.
	 * @return string|false
	 */
	private static function read_status_file( $path ) {
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			$filesystem_api = ABSPATH . 'wp-admin/includes/file.php';

			if ( ! is_file( $filesystem_api ) ) {
				return false;
			}

			require_once $filesystem_api;
		}

		if ( ! function_exists( 'get_filesystem_method' ) || 'direct' !== get_filesystem_method() || ! WP_Filesystem() ) {
			return false;
		}

		global $wp_filesystem;

		if ( ! isset( $wp_filesystem ) || ! is_object( $wp_filesystem ) || ! is_callable( array( $wp_filesystem, 'is_readable' ) ) || ! is_callable( array( $wp_filesystem, 'get_contents' ) ) || ! $wp_filesystem->is_readable( $path ) ) {
			return false;
		}

		return $wp_filesystem->get_contents( $path );
	}

	/**
	 * Return configured endpoint candidates.
	*
	 * @return array
	 */
	public static function candidates() {
		$settings = self::get();

		if ( 'custom' === $settings['mode'] ) {
			return array(
				array(
					'host' => $settings['host'],
					'port' => $settings['port'],
				),
			);
		}

		return self::auto_candidates();
	}
}
