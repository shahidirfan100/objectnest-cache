<?php
/**
 * Regression checks for the shipped object-cache drop-ins.
 * Run with: php tests/cache-contract.php memcached|disk
 */

if (PHP_SAPI !== 'cli') {
	exit( 'CLI only.' );
}

$backend = isset( $argv[1] ) ? $argv[1] : '';
if ( ! in_array( $backend, array( 'memcached', 'disk' ), true ) ) {
	fwrite( STDERR, "Choose the memcached or disk backend.\n" );
	exit( 2 );
}

$test_root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'objectnest-cache-test-' . getmypid() . '-' . uniqid();
mkdir( $test_root, 0755, true );

define( 'ABSPATH', $test_root . DIRECTORY_SEPARATOR );
define( 'WP_CONTENT_DIR', $test_root . DIRECTORY_SEPARATOR . 'wp-content' );
define( 'WP_CACHE_KEY_SALT', 'objectnest-contract-test-' . getmypid() );
define( 'AUTH_SALT', 'objectnest-cache-contract-auth-salt' );
define( 'OBJECTNEST_PREDEFINED_SERVER', '127.0.0.1:11211' );
mkdir( WP_CONTENT_DIR, 0755, true );

$GLOBALS['blog_id']     = 1;
$GLOBALS['table_prefix'] = 'wp_';

function remove_accents( $value ) {
	return (string) $value;
}

function absint( $value ) {
	return abs( (int) $value );
}

function is_multisite() {
	return true;
}

function wp_suspend_cache_addition() {
	return false;
}

function assert_same( $expected, $actual, $label ) {
	if ( $expected !== $actual ) {
		throw new RuntimeException( $label . ': expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
	}
}

function assert_true( $actual, $label ) {
	assert_same( true, (bool) $actual, $label );
}

function assert_false( $actual, $label ) {
	assert_same( false, (bool) $actual, $label );
}

if ( 'memcached' === $backend ) {
	class Memcached {
		const RES_SUCCESS = 0;
		const RES_FAILURE = 1;
		const RES_NOTSTORED = 14;
		const RES_NOTFOUND = 16;
		const GET_PRESERVE_ORDER = 1;
		const OPT_CONNECT_TIMEOUT = 14;
		const OPT_SEND_TIMEOUT = 5;
		const OPT_RECV_TIMEOUT = 6;

		public static $storage = array();
		public static $reject_write = false;
		public static $server_lists = array();
		public static $options = array();
		private $persistent_id;
		private $result_code = self::RES_SUCCESS;

		public function __construct( $persistent_id = null ) {
			$this->persistent_id = (string) $persistent_id;
			if ( ! isset( self::$storage[ $this->persistent_id ] ) ) {
				self::$storage[ $this->persistent_id ] = array();
			}
		}

		public function setOption( $option, $value ) {
			self::$options[ $option ] = $value;
			return true;
		}

		public function getServerList() {
			return isset( self::$server_lists[ $this->persistent_id ] ) ? self::$server_lists[ $this->persistent_id ] : array();
		}

		public function addServer( $host, $port, $weight = 1 ) {
			self::$server_lists[ $this->persistent_id ] = array( array( 'host' => $host, 'port' => (int) $port, 'weight' => (int) $weight ) );
			return true;
		}

		private function expiry_time( $expiration ) {
			if ( $expiration <= 0 ) {
				return 0;
			}
			return $expiration > 2592000 ? (int) $expiration : time() + (int) $expiration;
		}

		public function get( $key ) {
			$items = &self::$storage[ $this->persistent_id ];
			if ( ! isset( $items[ $key ] ) ) {
				$this->result_code = self::RES_NOTFOUND;
				return false;
			}
			if ( $items[ $key ]['expires'] > 0 && $items[ $key ]['expires'] <= time() ) {
				unset( $items[ $key ] );
				$this->result_code = self::RES_NOTFOUND;
				return false;
			}
			$this->result_code = self::RES_SUCCESS;
			return $items[ $key ]['value'];
		}

		public function set( $key, $value, $expiration = 0 ) {
			if ( self::$reject_write ) { return false; }
			self::$storage[ $this->persistent_id ][ $key ] = array( 'value' => $value, 'expires' => $this->expiry_time( $expiration ) );
			$this->result_code = self::RES_SUCCESS;
			return true;
		}

		public function add( $key, $value, $expiration = 0 ) {
			$this->get( $key );
			if ( self::RES_SUCCESS === $this->result_code ) {
				$this->result_code = self::RES_NOTSTORED;
				return false;
			}
			return $this->set( $key, $value, $expiration );
		}

		public function getMulti( $keys, $cas_tokens = null, $flags = null ) {
			$values = array();
			foreach ( $keys as $key ) {
				$value = $this->get( $key );
				if ( self::RES_SUCCESS === $this->result_code ) {
					$values[ $key ] = $value;
				}
			}
			$this->result_code = self::RES_SUCCESS;
			return $values;
		}

		public function setMulti( $items, $expiration = 0 ) {
			foreach ( $items as $key => $value ) {
				$this->set( $key, $value, $expiration );
			}
			$this->result_code = self::RES_SUCCESS;
			return true;
		}

		public function delete( $key, $time = 0 ) {
			if ( ! array_key_exists( $key, self::$storage[ $this->persistent_id ] ) ) {
				$this->result_code = self::RES_NOTFOUND;
				return false;
			}
			unset( self::$storage[ $this->persistent_id ][ $key ] );
			$this->result_code = self::RES_SUCCESS;
			return true;
		}

		public function increment( $key, $offset = 1 ) {
			$value = $this->get( $key );
			if ( self::RES_SUCCESS !== $this->result_code || ! is_numeric( $value ) ) {
				return false;
			}
			$value = (int) $value + (int) $offset;
			$this->set( $key, $value );
			return $value;
		}

		public function decrement( $key, $offset = 1 ) {
			$value = $this->get( $key );
			if ( self::RES_SUCCESS !== $this->result_code || ! is_numeric( $value ) ) {
				return false;
			}
			$value = max( 0, (int) $value - (int) $offset );
			$this->set( $key, $value );
			return $value;
		}

		public function flush( $delay = 0 ) {
			self::$storage[ $this->persistent_id ] = array();
			$this->result_code = self::RES_SUCCESS;
			return true;
		}

		public function getResultCode() {
			return $this->result_code;
		}
	}

	require dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'object-cache-memcached-template.php';
} else {
	require dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'object-cache-disk-template.php';
}

wp_cache_init();
global $wp_object_cache;

assert_true( wp_cache_supports( 'get_multiple' ), 'multiple API capability' );
assert_false( wp_cache_supports( 'flush_group' ), 'group flush remains unsupported' );
assert_false( wp_cache_flush_group( 'posts' ), 'unsupported group flush is safe' );

assert_true( wp_cache_set( 'base', 'original', 'contract' ), 'set base value' );
assert_false( wp_cache_add( 'base', 'replacement', 'contract' ), 'add does not overwrite existing value' );
assert_same( 'original', wp_cache_get( 'base', 'contract' ), 'add retains existing value' );

$set_results = wp_cache_set_multiple( array( 'one' => 'first', 'two' => 'second' ), 'batch' );
assert_same( array( 'one' => true, 'two' => true ), $set_results, 'set multiple results' );
assert_same( array( 'one' => 'first', 'missing' => false, 'two' => 'second' ), wp_cache_get_multiple( array( 'one', 'missing', 'two' ), 'batch' ), 'get multiple values and misses' );

$add_results = wp_cache_add_multiple( array( 'base' => 'ignored', 'three' => 'third' ), 'contract' );
assert_same( array( 'base' => false, 'three' => true ), $add_results, 'add multiple results' );
assert_same( 'original', wp_cache_get( 'base', 'contract' ), 'add multiple retains prior value' );

$delete_results = wp_cache_delete_multiple( array( 'one', 'missing' ), 'batch' );
assert_same( array( 'one' => true, 'missing' => false ), $delete_results, 'delete multiple results' );

wp_cache_add_non_persistent_groups( array( 'runtime-only' ) );
wp_cache_set( 'false-value', false, 'runtime-only' );
$found = null;
assert_same( false, wp_cache_get( 'false-value', 'runtime-only', false, $found ), 'false cache value' );
assert_true( $found, 'false cache value is reported as found' );
assert_false( wp_cache_add( 'false-value', 'new', 'runtime-only' ), 'add sees a false runtime value' );
assert_true( wp_cache_delete( 'false-value', 'runtime-only' ), 'delete removes a false runtime value' );
$found = null;
wp_cache_get( 'false-value', 'runtime-only', false, $found );
assert_false( $found, 'deleted runtime value is absent' );

wp_cache_set( 'counter', 4, 'contract' );
assert_same( 6, wp_cache_incr( 'counter', 2, 'contract' ), 'increment existing value' );
assert_same( 5, wp_cache_decr( 'counter', 1, 'contract' ), 'decrement existing value' );
assert_false( wp_cache_incr( 'missing-counter', 1, 'contract' ), 'increment missing value' );

wp_cache_set( 'blog-value', 'site-one', 'posts' );
wp_cache_switch_to_blog( 2 );
$found = null;
assert_same( false, wp_cache_get( 'blog-value', 'posts', false, $found ), 'blog-specific key does not cross sites' );
assert_false( $found, 'blog-specific miss state' );
wp_cache_switch_to_blog( 1 );
assert_same( 'site-one', wp_cache_get( 'blog-value', 'posts' ), 'switching back restores blog key' );

wp_cache_add_global_groups( array( 'global-contract' ) );
wp_cache_set( 'global-value', 'shared', 'global-contract' );
wp_cache_switch_to_blog( 2 );
assert_same( 'shared', wp_cache_get( 'global-value', 'global-contract' ), 'global group is shared between sites' );
wp_cache_switch_to_blog( 1 );

if ( 'memcached' === $backend ) {
	assert_true( isset( Memcached::$options[ Memcached::OPT_CONNECT_TIMEOUT ] ), 'runtime connect timeout is configured' );
	assert_true( isset( Memcached::$options[ Memcached::OPT_SEND_TIMEOUT ] ), 'runtime send timeout is configured' );
	assert_true( isset( Memcached::$options[ Memcached::OPT_RECV_TIMEOUT ] ), 'runtime receive timeout is configured' );
	assert_same( 1, Memcached::$server_lists[ OBJECTNEST_PREDEFINED_SERVER ][0]['weight'], 'single endpoint uses a valid weight' );

	wp_cache_set( 'runtime-flush', 'persistent', 'contract' );
	assert_true( wp_cache_flush_runtime(), 'runtime flush succeeds' );
	assert_same( 'persistent', wp_cache_get( 'runtime-flush', 'contract' ), 'runtime flush keeps persistent data' );

	wp_cache_set( 'expires', 'short-lived', 'contract', 1 );
	sleep( 2 );
	wp_cache_flush_runtime();
$found = null;
	assert_same( false, wp_cache_get( 'expires', 'contract', false, $found ), 'Memcached expiration is honored' );
	assert_false( $found, 'expired Memcached value is a miss' );
} else {
	wp_cache_set( 'expires', 'short-lived', 'contract', 1 );
	$disk_path = WP_CONTENT_DIR . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'objectnest-cache' . DIRECTORY_SEPARATOR;
	assert_true( is_file( $disk_path . 'index.php' ), 'disk cache directory has an index guard' );
	assert_true( is_file( $disk_path . '.htaccess' ), 'disk cache directory has an access guard' );

	wp_cache_set( 'replace-me', 'before', 'contract' );
	assert_true( wp_cache_replace( 'replace-me', 'after', 'contract' ), 'replace existing disk value' );
	assert_same( 'after', wp_cache_get( 'replace-me', 'contract' ), 'replace stores new disk value' );
	assert_false( wp_cache_replace( 'never-set', 'after', 'contract' ), 'replace missing disk value' );

	wp_cache_set( 'expiring-counter', 8, 'contract', 5 );
	assert_same( 9, wp_cache_incr( 'expiring-counter', 1, 'contract' ), 'disk increment works and preserves a value' );
	sleep( 6 );
	$wp_object_cache = new WP_Object_Cache( OBJECTNEST_PREDEFINED_SERVER );
$found = null;
	assert_same( false, wp_cache_get( 'expires', 'contract', false, $found ), 'disk TTL expires across requests' );
	assert_false( $found, 'expired disk value is a miss' );
$found = null;
	assert_same( false, wp_cache_get( 'expiring-counter', 'contract', false, $found ), 'disk counter retains its expiration' );
	assert_false( $found, 'expired disk counter is a miss' );

	$shared_path = WP_CONTENT_DIR . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'object';
	mkdir( $shared_path, 0755, true );
	file_put_contents( $shared_path . DIRECTORY_SEPARATOR . 'other-plugin.txt', 'keep' );
	assert_true( wp_cache_flush(), 'disk flush succeeds' );
	assert_true( file_exists( $shared_path . DIRECTORY_SEPARATOR . 'other-plugin.txt' ), 'disk flush leaves unrelated cache data intact' );
	assert_true( is_file( $disk_path . 'index.php' ), 'disk flush restores its index guard' );
	assert_true( is_file( $disk_path . '.htaccess' ), 'disk flush restores its access guard' );
	wp_cache_set( 'after-flush', 'safe', 'contract' );
	assert_true( is_file( $disk_path . 'index.php' ), 'writes after flush remain protected' );
}

if ( 'memcached' === $backend ) {
	$peer = new Memcached( OBJECTNEST_PREDEFINED_SERVER );
	$peer->set( 'unrelated', 'retained' );
	wp_cache_set( 'before', 'value', 'contract' );
	assert_false( wp_cache_flush( 10 ), 'delayed flush is refused' );
	Memcached::$reject_write = true;
	assert_false( wp_cache_flush(), 'failed marker update is reported' );
	Memcached::$reject_write = false;
	assert_same( 'value', wp_cache_get( 'before', 'contract' ), 'failed flush preserves local values' );
	assert_true( wp_cache_flush(), 'installation flush' );
	wp_cache_init();
	assert_false( wp_cache_get( 'before', 'contract' ), 'fresh request sees invalidation' );
	assert_same( 'retained', $peer->get( 'unrelated' ), 'pool neighbor survived' );
	wp_cache_set( 'after', 'fresh', 'contract' );
	wp_cache_init();
	assert_same( 'fresh', wp_cache_get( 'after', 'contract' ), 'generation persists' );
	foreach ( array_keys( Memcached::$storage[ OBJECTNEST_PREDEFINED_SERVER ] ) as $key ) {
		if ( 0 === strpos( $key, 'objectnest:g:' ) ) {
			$peer->delete( $key );
		}
	}
	wp_cache_init();
	assert_false( wp_cache_get( 'after', 'contract' ), 'marker eviction starts a fresh generation' );
	assert_false( wp_cache_get( 'before', 'contract' ), 'marker eviction cannot resurrect data' );
}

assert_true( wp_cache_flush(), 'backend flush succeeds' );
$found = null;
assert_same( false, wp_cache_get( 'base', 'contract', false, $found ), 'backend flush removes cache data' );
assert_false( $found, 'flushed value is absent' );

echo strtoupper( $backend ) . " cache contract: PASS\n";
