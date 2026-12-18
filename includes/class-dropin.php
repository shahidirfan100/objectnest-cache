<?php
/**
 * Safe object-cache.php lifecycle management.
 *
 * @package ObjectNest\Cache
 */

namespace ObjectNest\Cache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Installs, inspects, and removes only ObjectNest-owned drop-ins.
 */
class Dropin {
	const FILENAME  = 'object-cache.php';
	const SIGNATURE  = 'ObjectNest Cache drop-in';

	/**
	 * Inspect the current drop-in without changing it.
	*
	 * @return array
	 */
	public static function inspect() {
		$path   = self::path();
		$exists = file_exists( $path ) || is_link( $path );
		$data   = array(
			'path'     => $path,
			'exists'   => $exists,
			'ours'     => false,
			'foreign'  => $exists,
			'backend'  => '',
			'endpoint' => '',
			'host'     => '',
			'port'     => 0,
		);

		if ( ! $exists || is_link( $path ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			return $data;
		}

		$content       = file_get_contents( $path );
		$data['ours']  = false !== $content && ( 0 === strpos( $content, self::header( 'disk' ) ) || 0 === strpos( $content, self::header( 'memcached' ) ) );
		$data['foreign'] = ! $data['ours'];

		if ( false === $content ) {
			return $data;
		}

		if ( preg_match( "/define\\(\\s*['\"]OBJECTNEST_CACHE_BACKEND['\"]\\s*,\\s*['\"]([^'\"]+)['\"]\\s*\\)/", $content, $matches ) ) {
			$data['backend'] = sanitize_key( $matches[1] );
		}

		if ( preg_match( "/define\\(\\s*['\"]OBJECTNEST_PREDEFINED_SERVER['\"]\\s*,\\s*['\"]([^'\"]*)['\"]\\s*\\)/", $content, $matches ) ) {
			$data['endpoint'] = sanitize_text_field( $matches[1] );
			$parts           = explode( ':', $data['endpoint'] );

			if ( count( $parts ) >= 2 ) {
				$data['port'] = absint( array_pop( $parts ) );
				$data['host'] = implode( ':', $parts );
			}
		}

		return $data;
	}

	/**
	 * Upgrade the unmodified 1.0.4 template without discovering a different server.
	 * The old client remains loaded until the next request.
	 *
	 * @return array|null Null when no replacement is appropriate.
	 */
	public static function upgrade_legacy() {
		$info = self::inspect();
		if ( ! $info['ours'] || 'memcached' !== $info['backend'] || self::can_flush( $info ) ) {
			return null;
		}

		$old = file_get_contents( $info['path'] );
		if ( false === $old || false !== strpos( $old, "define( 'OBJECTNEST_CONNECTION_ID'," ) ) {
			return null;
		}

		$header = self::header( 'memcached' );
		$footer = self::memcached_footer( $info['endpoint'] );
		$body   = substr( $old, strlen( $header ), -strlen( $footer ) );
		if ( ! $info['host'] || ! $info['port'] || $info['port'] > 65535 ||
			$info['endpoint'] !== $info['host'] . ':' . $info['port'] ||
			substr( $old, -strlen( $footer ) ) !== $footer ||
			'521c2ac560d258469326d0c930e71e41d73956e9a39e2cda7eba0f088b03a201' !== hash( 'sha256', str_replace( "\r\n", "\n", (string) $body ) ) ) {
			return self::failure( 'custom_dropin', __( 'The installed drop-in differs from the original. Review your customizations before reconnecting.', 'objectnest-cache' ) );
		}

		$content = self::memcached_content( $info['host'], $info['port'] );
		if ( '' === $content ) {
			return self::failure( 'template_missing', __( 'The replacement template is incomplete. Reinstall ObjectNest and retry.', 'objectnest-cache' ) );
		}

		return self::install( $content, $old );
	}

	/**
	 * Connect to the configured/discovered server or install disk fallback.
	*
	 * @return array
	 */
	public static function connect() {
		$inspection = self::inspect();

		if ( $inspection['foreign'] ) {
			/* translators: %s: Drop-in filename. */
			return self::failure( 'foreign_dropin', sprintf( __( 'Another object-cache.php drop-in is already active at %s. It was not changed.', 'objectnest-cache' ), self::FILENAME ) );
		}

		$connection = Connection::discover();

		if ( ! empty( $connection['success'] ) ) {
			$content = self::memcached_content( $connection['host'], $connection['port'] );

			if ( '' === $content ) {
				return self::failure( 'template_missing', __( 'The bundled Memcached template could not be read. Reinstall ObjectNest Cache before connecting.', 'objectnest-cache' ) );
			}

			$write = self::install( $content );

			if ( empty( $write['success'] ) ) {
				return $write;
			}

			return array_merge(
				$connection,
				array(
					'code'    => 'connected',
					'message' => __( 'ObjectNest is connected to Memcached.', 'objectnest-cache' ),
				)
			);
		}

		$settings = Config::get();

		if ( 'disk' === $settings['fallback'] ) {
			$fallback = self::install_disk();

			if ( ! empty( $fallback['success'] ) ) {
				$fallback['probe']  = $connection;
				$fallback['code']   = 'fallback';
				$fallback['message'] = __( 'Memcached was not reachable, so the disk fallback is active.', 'objectnest-cache' );
			}

			return $fallback;
		}

		return $connection;
	}

	/**
	 * Remove the ObjectNest-owned drop-in.
	*
	 * @return array
	 */
	public static function disconnect() {
		$inspection = self::inspect();

		if ( ! $inspection['exists'] ) {
			return array(
				'success' => true,
				'code'    => 'disconnected',
				'message' => __( 'ObjectNest is already disconnected.', 'objectnest-cache' ),
			);
		}

		if ( ! $inspection['ours'] ) {
			return self::failure( 'foreign_dropin', __( 'The active object-cache.php file belongs to another backend and was not removed.', 'objectnest-cache' ) );
		}

		wp_opcache_invalidate( $inspection['path'], true );
		wp_delete_file( $inspection['path'] );

		if ( file_exists( $inspection['path'] ) ) {
			return self::failure( 'remove_failed', __( 'The ObjectNest drop-in could not be removed. Check wp-content permissions.', 'objectnest-cache' ) );
		}

		return array(
			'success' => true,
			'code'    => 'disconnected',
			'message' => __( 'ObjectNest has been disconnected. Your saved settings were preserved.', 'objectnest-cache' ),
		);
	}

	/**
	 * Verify the loaded backend too. Older Memcached drop-ins flush the entire pool.
	 *
	 * @param array $inspection Current drop-in inspection.
	 * @return bool
	 */
	public static function can_flush( $inspection ) {
		global $wp_object_cache;

		if ( ! $inspection['ours'] || ! defined( 'OBJECTNEST_CACHE_BACKEND' ) || OBJECTNEST_CACHE_BACKEND !== $inspection['backend'] || ! ( $wp_object_cache instanceof \WP_Object_Cache ) ) {
			return false;
		}

		return 'disk' === $inspection['backend']
			? class_exists( 'ObjectNest_Cache_Disk', false ) && method_exists( $wp_object_cache, 'flush' )
			: 'memcached' === $inspection['backend'] && method_exists( $wp_object_cache, 'flush_installation' );
	}

	/**
	 * Flush the active backend with an explicit admin action.
	*
	 * @return array
	 */
	public static function flush_cache() {
		$inspection = self::inspect();

		if ( ! $inspection['ours'] ) {
			return self::failure( 'not_connected', __( 'ObjectNest is not the active object-cache backend.', 'objectnest-cache' ) );
		}

		global $wp_object_cache;

		if ( ! self::can_flush( $inspection ) ) {
			return self::failure( 'flush_unavailable', __( 'Reconnect ObjectNest before clearing this installation’s cache.', 'objectnest-cache' ) );
		}

		try {
			$result = 'memcached' === $inspection['backend'] ? $wp_object_cache->flush_installation() : $wp_object_cache->flush();
		} catch ( \Throwable $exception ) {
			return self::failure( 'flush_failed', __( 'The cache could not be flushed.', 'objectnest-cache' ) );
		}

		if ( ! $result ) {
			return self::failure( 'flush_failed', __( 'The cache could not be cleared. Check the active backend and retry.', 'objectnest-cache' ) );
		}

		return array(
			'success' => true,
			'code'    => 'flushed',
			'message' => __( 'Cleared the object cache for this WordPress installation.', 'objectnest-cache' ),
		);
	}

	/**
	 * Install disk fallback.
	*
	 * @return array
	 */
	public static function install_disk() {
		$template = self::template( 'object-cache-disk-template.php' );

		if ( '' === $template ) {
			return self::failure( 'template_missing', __( 'The bundled disk-cache template could not be read. Reinstall ObjectNest Cache before connecting.', 'objectnest-cache' ) );
		}

		$content  = self::header( 'disk' ) . $template;
		$salt     = md5( ( defined( 'DB_NAME' ) ? DB_NAME : '' ) . ( defined( 'DB_USER' ) ? DB_USER : '' ) . WP_CONTENT_DIR );
		$content .= "\nif ( ! defined( 'OBJECTNEST_PREDEFINED_SERVER' ) ) { define( 'OBJECTNEST_PREDEFINED_SERVER', '' ); }\n";
		$content .= "if ( ! defined( 'WP_CACHE_KEY_SALT' ) ) { define( 'WP_CACHE_KEY_SALT', " . self::string_literal( $salt ) . " ); }\n";

		return self::install( $content );
	}

	/**
	 * Return the drop-in path.
	*
	 * @return string
	 */
	private static function path() {
		return trailingslashit( WP_CONTENT_DIR ) . self::FILENAME;
	}

	/**
	 * Generate a Memcached drop-in.
	*
	 * @param string $host Host.
	 * @param int    $port Port.
	 * @return string
	 */
	private static function memcached_content( $host, $port ) {
		$template = self::template( 'object-cache-memcached-template.php' );

		if ( 'bc52d130e3772f86fa2c95b5d8c4c87ab9fc1fb95a3690bd1f9564807c9d051c' !== hash( 'sha256', str_replace( "\r\n", "\n", $template ) ) ) {
			return '';
		}

		$endpoint = $host . ':' . absint( $port );
		// A previous connection can still contain stale options after an upgrade or fallback.
		$content  = self::header( 'memcached' );
		$content .= $template;
		$content .= self::memcached_footer( $endpoint );
		$content .= "define( 'OBJECTNEST_CONNECTION_ID', " . self::string_literal( bin2hex( random_bytes( 16 ) ) ) . " );\n";

		return $content;
	}

	/**
	 * Build the endpoint and salt declarations shared by both template versions.
	 *
	 * @param string $endpoint Memcached endpoint.
	 * @return string
	 */
	private static function memcached_footer( $endpoint ) {
		$salt     = md5( ( defined( 'DB_NAME' ) ? DB_NAME : '' ) . ( defined( 'DB_USER' ) ? DB_USER : '' ) . WP_CONTENT_DIR );
		$content  = "\nif ( ! defined( 'OBJECTNEST_PREDEFINED_SERVER' ) ) { define( 'OBJECTNEST_PREDEFINED_SERVER', " . self::string_literal( $endpoint ) . " ); }\n";
		$content .= "if ( ! defined( 'WP_CACHE_KEY_SALT' ) ) { define( 'WP_CACHE_KEY_SALT', " . self::string_literal( $salt ) . " ); }\n";

		return $content;
	}

	/**
	 * Return generated drop-in header.
	*
	 * @param string $backend Backend identifier.
	 * @return string
	 */
	private static function header( $backend ) {
		return "<?php\n/**\n * " . self::SIGNATURE . ". Generated by ObjectNest Cache.\n */\nif ( ! defined( 'ABSPATH' ) ) { exit; }\ndefine( 'OBJECTNEST_DROPIN_SIGNATURE', '" . self::SIGNATURE . "' );\ndefine( 'OBJECTNEST_CACHE_BACKEND', " . self::string_literal( sanitize_key( $backend ) ) . " );\n?>\n";
	}

	/**
	 * Encode a trusted generated string as a PHP single-quoted literal.
	 *
	 * @param string $value Value to encode.
	 * @return string
	 */
	private static function string_literal( $value ) {
		return "'" . str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), (string) $value ) . "'";
	}

	/**
	 * Read a bundled template without exposing a caller-controlled path.
	*
	 * @param string $filename Known template filename.
	 * @return string
	 */
	private static function template( $filename ) {
		$allowed = array( 'object-cache-disk-template.php', 'object-cache-memcached-template.php' );

		if ( ! in_array( $filename, $allowed, true ) ) {
			return '';
		}

		$path = trailingslashit( self::plugin_dir() ) . $filename;

		if ( ! is_readable( $path ) ) {
			return '';
		}

		$content = file_get_contents( $path );

		if ( false === $content ) {
			return '';
		}

		return $content;
	}

	/**
	 * Write a drop-in without overwriting a foreign one.
	*
	 * @param string      $content File contents.
	 * @param string|null $expected Original file for automatic replacement.
	 * @return array
	 */
	private static function install( $content, $expected = null ) {
		$path = self::path();
		$old  = self::inspect();

		if ( $old['foreign'] ) {
			return self::failure( 'foreign_dropin', __( 'Another object-cache.php drop-in is already active. ObjectNest did not overwrite it.', 'objectnest-cache' ) );
		}

		// The drop-in must be written to wp-content; this check runs before the cache is active.
		if ( ! is_dir( WP_CONTENT_DIR ) || ! is_writable( WP_CONTENT_DIR ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
			return self::failure( 'content_not_writable', __( 'wp-content is not writable, so the cache drop-in could not be installed.', 'objectnest-cache' ) );
		}

		$temp = tempnam( WP_CONTENT_DIR, 'objectnest-' );

		if ( false === $temp || realpath( dirname( $temp ) ) !== realpath( WP_CONTENT_DIR ) || strlen( $content ) !== file_put_contents( $temp, $content, LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,PluginCheck.CodeAnalysis.WriteFile.PluginDirectoryWrite
			if ( false !== $temp ) {
				wp_delete_file( $temp );
			}

			return self::failure( 'write_failed', __( 'The generated cache drop-in could not be written.', 'objectnest-cache' ) );
		}

		// Replace the working drop-in only after the new file is complete.
		clearstatcache( true, $path );

		$current = self::inspect();
		if ( $current['foreign'] || ( null !== $expected && ( ! $current['ours'] || file_get_contents( $path ) !== $expected ) ) ) {
			wp_delete_file( $temp );
			return self::failure( 'foreign_dropin', __( 'Another object-cache.php drop-in is already active. ObjectNest did not overwrite it.', 'objectnest-cache' ) );
		}

		if ( ! @rename( $temp, $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.rename_rename
			wp_delete_file( $temp );
			return self::failure( 'install_failed', __( 'The cache drop-in could not be moved into wp-content.', 'objectnest-cache' ) );
		}

		wp_opcache_invalidate( $path, true );

		return array(
			'success' => true,
			'code'    => 'installed',
			'message' => __( 'The ObjectNest cache drop-in is active.', 'objectnest-cache' ),
		);
	}

	/**
	 * Resolve the plugin directory for normal runtime and uninstall.php.
	*
	 * @return string
	 */
	private static function plugin_dir() {
		return defined( 'OBJECTNEST_PLUGIN_DIR' ) ? OBJECTNEST_PLUGIN_DIR : dirname( __DIR__ );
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
		);
	}
}
