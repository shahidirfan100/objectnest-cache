<?php
/**
 *
 * Disk backend for object cache
 *
 */
if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// The object-cache drop-in is loaded before WordPress translations and admin
// helpers are available. Keep the fallback self-contained during bootstrap.
if (!class_exists('ObjectNest_Cache_Disk_Filesystem', false)) {
    class ObjectNest_Cache_Disk_Filesystem
    {
        public function exists($path)
        {
            return file_exists($path);
        }

        public function mkdir($path, $chmod = 0755)
        {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- The drop-in loads before WordPress can initialize WP_Filesystem.
            return is_dir($path) || @mkdir($path, $chmod, true);
        }

        public function put_contents($path, $contents)
        {
            return false !== @file_put_contents($path, $contents, LOCK_EX);
        }

        public function is_dir($path)
        {
            return is_dir($path);
        }

        public function delete($path)
        {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- The drop-in loads before WordPress can initialize WP_Filesystem.
            return !file_exists($path) || @unlink($path);
        }

        public function rmdir($path, $recursive = false)
        {
            if (is_link($path) || !is_dir($path)) {
                return false;
            }

            if ($recursive) {
                $entries = @scandir($path);

                if (false === $entries) {
                    return false;
                }

                foreach ($entries as $entry) {
                    if ('.' === $entry || '..' === $entry) {
                        continue;
                    }

                    $child = $path . DIRECTORY_SEPARATOR . $entry;

                    if (is_link($child)) {
                        // Remove a link itself; never recurse into its target.
                        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- The drop-in loads before WP_Filesystem is available.
                        @unlink($child);
                    } elseif (is_dir($child)) {
                        $this->rmdir($child, true);
                    } else {
                        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- The drop-in loads before WordPress can initialize WP_Filesystem.
                        @unlink($child);
                    }
                }
            }

            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- The drop-in loads before WordPress can initialize WP_Filesystem.
            return @rmdir($path);
        }

        public function get_contents($path)
        {
            return @file_get_contents($path);
        }

        public function is_readable($path)
        {
            return is_readable($path);
        }
    }
}

// WordPress requires the wp_cache_* global API names in an object-cache drop-in.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound

class ObjectNest_Cache_Disk
{
    const ENTRY_PREFIX = "OBJECTNEST-CACHE-V1\n";
    const RES_SUCCESS = 0;
    const RES_FAILURE = 1;
    const RES_DATA_EXISTS = 12;
    const RES_NOTSTORED = 14;
    const RES_NOTFOUND = 16;
    private $result_code;
    private $local_path = '';
    private $last_expiration = 0;

    public function __construct($persistent_id = null)
    {
        global $wp_filesystem;

        if (!is_object($wp_filesystem)) {
            $wp_filesystem = new ObjectNest_Cache_Disk_Filesystem();
        }

        //Create
        $this->local_path = WP_CONTENT_DIR . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'objectnest-cache' . DIRECTORY_SEPARATOR;
        if (is_link($this->local_path)) {
            $this->result_code = self::RES_FAILURE;
            return;
        }

        if (!$wp_filesystem->exists($this->local_path)) {
            $return = $wp_filesystem->mkdir($this->local_path, 0755);
            if (!$return) {
                $this->result_code = self::RES_FAILURE;
                return;
            }
        }

        // Block direct web access and directory listing of the cache tree.
        $this->protect_dir($this->local_path);

        $this->result_code = self::RES_SUCCESS;
    }

    /**
     * Drops an index.php and a deny-all .htaccess in a cache directory so the
     * serialized cache files cannot be listed or served over the web.
     *
     * @param string $dir Directory to protect (with trailing separator).
     */
    private function protect_dir($dir)
    {
        global $wp_filesystem;

        if (!$wp_filesystem->exists($dir . 'index.php')) {
            $wp_filesystem->put_contents($dir . 'index.php', '<?php // Silence is golden.');
        }

        if (!$wp_filesystem->exists($dir . '.htaccess')) {
            $htaccess = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n";
            $wp_filesystem->put_contents($dir . '.htaccess', $htaccess);
        }
    }

    /**
     * Returns the secret used to sign cache files on disk.
     *
     * @return string
     */
    private function hmac_key()
    {
        if (defined('AUTH_SALT') && AUTH_SALT) {
            return AUTH_SALT;
        }
        if (defined('SECURE_AUTH_SALT') && SECURE_AUTH_SALT) {
            return SECURE_AUTH_SALT;
        }
        return 'oc4everyone-disk-cache';
    }

    public function quit()
    {
        return false;
    }


    private function deleteDirectory($dirPath)
    {
        global $wp_filesystem;
        if (!is_link($dirPath) && $wp_filesystem->is_dir($dirPath)) {
            return $wp_filesystem->rmdir($dirPath, true);
        }
        return false;
    }

    /**
     * Ensure a cache path stays below this backend's directory and has no symlink components.
     *
     * @param string $path Cache file path.
     * @return bool
     */
    private function is_safe_path($path)
    {
        $root = rtrim($this->local_path, '/\\') . DIRECTORY_SEPARATOR;
        $path = str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $path);

        if (0 !== strncasecmp($path, $root, strlen($root)) || is_link(rtrim($this->local_path, '/\\'))) {
            return false;
        }

        $relative = substr($path, strlen($root));
        $parts    = explode(DIRECTORY_SEPARATOR, $relative);
        $current  = rtrim($this->local_path, '/\\');

        foreach ($parts as $index => $part) {
            if ('' === $part) {
                continue;
            }

            $current .= DIRECTORY_SEPARATOR . $part;
            if (is_link($current)) {
                return false;
            }

            if ($index < count($parts) - 1 && file_exists($current) && !is_dir($current)) {
                return false;
            }
        }

        return true;
    }

    public function flush($delay = 0)
    {
        global $wp_filesystem;

        if ($this->deleteDirectory($this->local_path) && $wp_filesystem->mkdir($this->local_path, 0755)) {
            $this->protect_dir($this->local_path);
            $this->result_code = self::RES_SUCCESS;
            return true;
        }

        $this->result_code = self::RES_FAILURE;
        return false;
    }

    public function getResultCode()
    {
        return $this->result_code;
    }


    public function replace($key, $value, $expiration = 0)
    {
        global $wp_filesystem;
        $path = $this->_get_path($key);

        if (!$this->is_safe_path($path) || !$wp_filesystem->exists($path)) {
            $this->result_code = self::RES_NOTFOUND;
            return false;
        }

        $this->get($key);
        if (self::RES_SUCCESS !== $this->getResultCode()) {
            return false;
        }

        return $this->set($key, $value, $expiration);
    }

    public function delete($key, $time = 0)
    {
        global $wp_filesystem;
        //Find file and put
        $path = $this->_get_path($key);
        if (!$this->is_safe_path($path)) {
            $this->result_code = self::RES_FAILURE;
            return false;
        }

        if ($wp_filesystem->exists($path)) {
            if (!$wp_filesystem->delete($path)) {
                $this->result_code = self::RES_FAILURE;
                return false;
            }

            $dir = dirname($path);
            if ($wp_filesystem->is_dir($dir)) {
                $wp_filesystem->rmdir($dir);
            }

            $this->result_code = self::RES_SUCCESS;
            return true;
        }
        $this->result_code = self::RES_NOTFOUND;
        return false;
    }

    public function add($key, $value, $expiration = 0)
    {
        global $wp_filesystem;
        $path = $this->_get_path($key);

        if (!$this->is_safe_path($path)) {
            $this->result_code = self::RES_FAILURE;
            return false;
        }

        if ($wp_filesystem->exists($path)) {
            $this->get($key);
            if (self::RES_SUCCESS === $this->getResultCode()) {
                $this->result_code = self::RES_DATA_EXISTS;
                return false;
            }
        }

        return $this->set($key, $value, $expiration);
    }

    public function set($key, $value, $expiration = 0)
    {
        global $wp_filesystem;
        //Find file and put
        $path = $this->_get_path($key);

        if (!$this->is_safe_path($path)) {
            $this->result_code = self::RES_FAILURE;
            return false;
        }

        //Folder for file
        $dir = dirname($path);
        if (!$wp_filesystem->is_dir($dir)) {
            $return = $wp_filesystem->mkdir($dir, 0755);
            if (!$return) {
                $this->result_code = self::RES_FAILURE;
                return false;
            }
        }

        if (is_object($value)) {
            $value = clone $value;
        }

        // Store expiration metadata only for expiring values. The prefix keeps
        // older serialized cache files readable without misidentifying values.
        if ($expiration > 0) {
            $serialized = self::ENTRY_PREFIX . @serialize(
                array(
                    'expires_at' => (int) $expiration,
                    'value'      => $value,
                )
            );
        } else {
            $serialized = @serialize($value);
        }

        // Sign the payload so a tampered cache file is rejected before unserialize().
        $blob       = hash_hmac('sha256', $serialized, $this->hmac_key()) . $serialized;

        $return = $wp_filesystem->put_contents($path, $blob);
        if (!$return) {
            $this->result_code = self::RES_FAILURE;
            return false;
        }

        $this->result_code = self::RES_SUCCESS;
        return true;
    }

    public function get($key)
    {
        global $wp_filesystem;
        $path = $this->_get_path($key);

        if (!$this->is_safe_path($path)) {
            $this->result_code = self::RES_FAILURE;
            return false;
        }

        if (!$wp_filesystem->exists($path) || !$wp_filesystem->is_readable($path)) {
            $this->last_expiration = 0;
            $this->result_code = self::RES_NOTFOUND;
            return false;
        }

        $objData = $wp_filesystem->get_contents($path);
        if ($objData === false || strlen($objData) < 64) {
            $this->result_code = self::RES_FAILURE;
            return false;
        }

        // Verify the HMAC signature before unserializing. A tampered or unsigned
        // file fails the constant-time comparison and is treated as a cache miss,
        // so attacker-controlled bytes never reach unserialize().
        $stored_hmac = substr($objData, 0, 64);
        $serialized  = substr($objData, 64);
        if (!hash_equals(hash_hmac('sha256', $serialized, $this->hmac_key()), $stored_hmac)) {
            $this->result_code = self::RES_FAILURE;
            return false;
        }

        $this->last_expiration = 0;

        if (0 === strpos($serialized, self::ENTRY_PREFIX)) {
            $entry = @unserialize(substr($serialized, strlen(self::ENTRY_PREFIX)));

            if (!is_array($entry) || !array_key_exists('expires_at', $entry) || !array_key_exists('value', $entry)) {
                $this->result_code = self::RES_FAILURE;
                return false;
            }

            $this->last_expiration = absint($entry['expires_at']);
            if ($this->last_expiration > 0 && $this->last_expiration <= time()) {
                $wp_filesystem->delete($path);
                $this->last_expiration = 0;
                $this->result_code = self::RES_NOTFOUND;
                return false;
            }

            $data = $entry['value'];
        } else {
            $data = @unserialize($serialized);
        }

        $this->result_code = self::RES_SUCCESS;
        return $data;
    }

    /**
     * Increment an existing numeric cache value while preserving its expiration.
     *
     * @param string $key    Cache key.
     * @param int    $offset Amount to add.
     * @return int|false
     */
    public function increment($key, $offset = 1)
    {
        $value = $this->get($key);
        if (self::RES_SUCCESS !== $this->getResultCode() || !is_numeric($value)) {
            $this->result_code = self::RES_NOTFOUND;
            return false;
        }

        $updated = (int) $value + (int) $offset;
        $expiry  = $this->last_expiration;
        if (!$this->set($key, $updated, $expiry)) {
            return false;
        }

        return $updated;
    }

    /**
     * Decrement an existing numeric cache value while preserving its expiration.
     *
     * @param string $key    Cache key.
     * @param int    $offset Amount to subtract.
     * @return int|false
     */
    public function decrement($key, $offset = 1)
    {
        $value = $this->get($key);
        if (self::RES_SUCCESS !== $this->getResultCode() || !is_numeric($value)) {
            $this->result_code = self::RES_NOTFOUND;
            return false;
        }

        $updated = max(0, (int) $value - (int) $offset);
        $expiry  = $this->last_expiration;
        if (!$this->set($key, $updated, $expiry)) {
            return false;
        }

        return $updated;
    }

    private function _get_path($key)
    {
        $hash = md5($key); //Returns the hash as a 32-character hexadecimal number.

        $array_hash = str_split($hash, 8); //8 name based

        $path = $this->local_path . implode(DIRECTORY_SEPARATOR, $array_hash);

        // Cache payload stored with a non-PHP extension so it is never executed even if served directly.
        $path .= DIRECTORY_SEPARATOR . '.object.cache';
        return $path;
    }
}


if (class_exists('ObjectNest_Cache_Disk')) {
    /**
     * Adds a value to cache.
     *
     * If the specified key already exists, the value is not stored and the function
     * returns false.
     *
     * @link http://www.php.net/manual/en/memcached.add.php
     *
     * @param string    $key        The key under which to store the value.
     * @param mixed     $value      The value to store.
     * @param string    $group      The group value appended to the $key.
     * @param int       $expiration The expiration time, defaults to 0.
     * @return bool                 Returns TRUE on success or FALSE on failure.
     */
    function wp_cache_add($key, $value, $group = '', $expiration = 0)
    {
        global $wp_object_cache;
        return $wp_object_cache->add($key, $value, $group, $expiration);
    }


    /**
     * Closes the cache.
     *
     * This function has ceased to do anything since WordPress 2.5. The
     * functionality was removed along with the rest of the persistent cache. This
     * does not mean that plugins can't implement this function when they need to
     * make sure that the cache is cleaned up after WordPress no longer needs it.
     *
     * @since 2.0.0
     *
     * @return  bool    Always returns True
     */
    function wp_cache_close()
    {
        return true;
    }

    /**
     * Decrement a numeric item's value.
     *
     * @link http://www.php.net/manual/en/memcached.decrement.php
     *
     * @param string    $key    The key under which to store the value.
     * @param int       $offset The amount by which to decrement the item's value.
     * @param string    $group  The group value appended to the $key.
     * @return int|bool         Returns item's new value on success or FALSE on failure.
     */
    function wp_cache_decrement($key, $offset = 1, $group = '')
    {
        global $wp_object_cache;
        return $wp_object_cache->decrement($key, $offset, $group);
    }

    /**
     * Decrement a numeric item's value.
     *
     * Same as wp_cache_decrement. Original WordPress caching backends use wp_cache_decr. I
     * want both spellings to work.
     *
     * @link http://www.php.net/manual/en/memcached.decrement.php
     *
     * @param string    $key    The key under which to store the value.
     * @param int       $offset The amount by which to decrement the item's value.
     * @param string    $group  The group value appended to the $key.
     * @return int|bool         Returns item's new value on success or FALSE on failure.
     */
    function wp_cache_decr($key, $offset = 1, $group = '')
    {
        return wp_cache_decrement($key, $offset, $group);
    }

    /**
     * Remove the item from the cache.
     *
     * Remove an item from memcached with identified by $key after $time seconds. The
     * $time parameter allows an object to be queued for deletion without immediately
     * deleting. Between the time that it is queued and the time it's deleted, add,
     * replace, and get will fail, but set will succeed.
     *
     * @link http://www.php.net/manual/en/memcached.delete.php
     *
     * @param string    $key    The key under which to store the value.
     * @param string    $group  The group value appended to the $key.
     * @param int       $time   The amount of time the server will wait to delete the item in seconds.
     * @return bool             Returns TRUE on success or FALSE on failure.
     */
    function wp_cache_delete($key, $group = '', $time = 0)
    {
        global $wp_object_cache;
        return $wp_object_cache->delete($key, $group, $time);
    }

    /**
     * Invalidate all items in the cache.
     *
     * @link http://www.php.net/manual/en/memcached.flush.php
     *
     * @param int       $delay  Number of seconds to wait before invalidating the items.
     * @return bool             Returns TRUE on success or FALSE on failure.
     */
    function wp_cache_flush($delay = 0)
    {
        global $wp_object_cache;
        return $wp_object_cache->flush();
    }

    /**
     * Retrieve object from cache.
     *
     * Gets an object from cache based on $key and $group. In order to fully support the $cache_cb and $cas_token
     * parameters, the runtime cache is ignored by this function if either of those values are set. If either of
     * those values are set, the request is made directly to the memcached server for proper handling of the
     * callback and/or token.
     *
     * Note that the $deprecated and $found args are only here for compatibility with the native wp_cache_get function.
     *
     * @link http://www.php.net/manual/en/memcached.get.php
     *
     * @param string        $key        The key under which to store the value.
     * @param string        $group      The group value appended to the $key.
     * @param bool          $force      Whether or not to force a cache invalidation.
     * @param null|bool     $found      Variable passed by reference to determine if the value was found or not.
     * @return bool|mixed               Cached object value.
     */
    function wp_cache_get($key, $group = '', $force = false, &$found = null)
    {
        global $wp_object_cache;

        return $wp_object_cache->get($key, $group, $force, $found);
    }


    /**
     * Get server pool statistics.
     *
     * @link http://www.php.net/manual/en/memcached.getstats.php
     *
     * @return array    Array of server statistics, one entry per server.
     */
    function wp_cache_get_stats()
    {
        global $wp_object_cache;
        return $wp_object_cache->getStats();
    }

    /**
     * Increment a numeric item's value.
     *
     * @link http://www.php.net/manual/en/memcached.increment.php
     *
     * @param string    $key    The key under which to store the value.
     * @param int       $offset The amount by which to increment the item's value.
     * @param string    $group  The group value appended to the $key.
     * @return int|bool         Returns item's new value on success or FALSE on failure.
     */
    function wp_cache_increment($key, $offset = 1, $group = '')
    {
        global $wp_object_cache;
        return $wp_object_cache->increment($key, $offset, $group);
    }

    /**
     * Increment a numeric item's value.
     *
     * This is the same as wp_cache_increment, but kept for back compatibility. The original
     * WordPress caching backends use wp_cache_incr. I want both to work.
     *
     * @link http://www.php.net/manual/en/memcached.increment.php
     *
     * @param string    $key    The key under which to store the value.
     * @param int       $offset The amount by which to increment the item's value.
     * @param string    $group  The group value appended to the $key.
     * @return int|bool         Returns item's new value on success or FALSE on failure.
     */
    function wp_cache_incr($key, $offset = 1, $group = '')
    {
        return wp_cache_increment($key, $offset, $group);
    }

    /**
     * Replaces a value in cache.
     *
     * This method is similar to "add"; however, is does not successfully set a value if
     * the object's key is not already set in cache.
     *
     * @link http://www.php.net/manual/en/memcached.replace.php
     *
     * @param string    $key        The key under which to store the value.
     * @param mixed     $value      The value to store.
     * @param string    $group      The group value appended to the $key.
     * @param int       $expiration The expiration time, defaults to 0.
     * @return bool                 Returns TRUE on success or FALSE on failure.
     */
    function wp_cache_replace($key, $value, $group = '', $expiration = 0)
    {
        global $wp_object_cache;
        return $wp_object_cache->replace($key, $value, $group, $expiration);
    }


    /**
     * Sets a value in cache.
     *
     * The value is set whether or not this key already exists in memcached.
     *
     * @link http://www.php.net/manual/en/memcached.set.php
     *
     * @param string    $key        The key under which to store the value.
     * @param mixed     $value      The value to store.
     * @param string    $group      The group value appended to the $key.
     * @param int       $expiration The expiration time, defaults to 0.
     * @return bool                 Returns TRUE on success or FALSE on failure.
     */
    function wp_cache_set($key, $value, $group = '', $expiration = 0)
    {
        global $wp_object_cache;
        return $wp_object_cache->set($key, $value, $group, $expiration);
    }


    /**
     * Switch blog prefix, which changes the cache that is accessed.
     *
     * @param  int     $blog_id    Blog to switch to.
     * @return void
     */
    function wp_cache_switch_to_blog($blog_id)
    {
        global $wp_object_cache;
        return $wp_object_cache->switch_to_blog($blog_id);
    }


    /**
     * Sets up Object Cache Global and assigns it.
     *
     * @global  WP_Object_Cache     $wp_object_cache    WordPress Object Cache
     * @return  void
     */
    function wp_cache_init()
    {
        global $wp_object_cache;
        //Create a persistent instance
        $wp_object_cache = new WP_Object_Cache(OBJECTNEST_PREDEFINED_SERVER);
    }

    if (!function_exists('wp_cache_add_multiple')) {
        function wp_cache_add_multiple(array $data, $group = '', $expire = 0)
        {
            global $wp_object_cache;
            return $wp_object_cache->add_multiple($data, $group, (int) $expire);
        }
    }

    if (!function_exists('wp_cache_delete_multiple')) {
        function wp_cache_delete_multiple(array $keys, $group = '')
        {
            global $wp_object_cache;
            return $wp_object_cache->delete_multiple($keys, $group);
        }
    }

    if (!function_exists('wp_cache_flush_runtime')) {
        function wp_cache_flush_runtime()
        {
            global $wp_object_cache;
            return $wp_object_cache->flush_runtime();
        }
    }

    if (!function_exists('wp_cache_flush_group')) {
        function wp_cache_flush_group($group)
        {
            global $wp_object_cache;
            return $wp_object_cache->flush_group($group);
        }
    }

    if (!function_exists('wp_cache_get_multiple')) {
        function wp_cache_get_multiple(array $keys, $group = '')
        {
            global $wp_object_cache;
            return $wp_object_cache->get_multiple($keys, $group);
        }
    }

    if (!function_exists('wp_cache_set_multiple')) {
        function wp_cache_set_multiple(array $data, $group = '', $expire = 0)
        {
            global $wp_object_cache;
            return $wp_object_cache->set_multiple($data, $group, (int) $expire);
        }
    }

    if (!function_exists('wp_cache_supports')) {
        function wp_cache_supports($feature)
        {
            return in_array($feature, array('add_multiple', 'set_multiple', 'get_multiple', 'delete_multiple', 'flush_runtime'), true);
        }
    }

    /**
     * Adds a group or set of groups to the list of non-persistent groups.
     *
     * @param   string|array    $groups     A group or an array of groups to add.
     * @return  void
     */
    function wp_cache_add_global_groups($groups)
    {
        global $wp_object_cache;
        $wp_object_cache->add_global_groups($groups);
    }

    /**
     * Adds a group or set of groups to the list of non-Memcached groups.
     *
     * @param   string|array    $groups     A group or an array of groups to add.
     * @return  void
     */
    function wp_cache_add_non_persistent_groups($groups)
    {
        global $wp_object_cache;
        $wp_object_cache->add_non_persistent_groups($groups);
    }

    class WP_Object_Cache
    {

        //Easy stats
        public $stats     = array();
        public $now = 0; //init
        public $thirty_days = 0;
        public $get_hits = 0;
        public $get_misses = 0;
        public $cmd_get = 0;
        public $cmd_set = 0;


        /**
         * The amount of times the cache data was already stored in the cache.
         *
         * @since 2.5.0
         * @var int
         */
        public $cache_hits = 0;

        /**
         * Amount of times the cache did not have the request in cache.
         *
         * @since 2.0.0
         * @var int
         */
        public $cache_misses = 0;


        /**
         * Holds the ObjectNest_Cache_Disk object.
         *
         * @var ObjectNest_Cache_Disk
         */
        public $diskcached;

        /**
         * Holds the non-Memcached objects.
         *
         * @var array
         */
        public $cache = array();

        /**
         * List of global groups.
         *
         * @var array
         */
        public $global_groups = array('users', 'userlogins', 'usermeta', 'site-options', 'site-lookup', 'blog-lookup', 'blog-details', 'rss');

        /**
         * List of groups not saved to Memcached.
         *
         * @var array
         */
        public $no_mc_groups = array('comment', 'counts', 'plugins');

        /**
         * Prefix used for global groups.
         *
         * @var string
         */
        public $global_prefix = '';

        /**
         * Prefix used for non-global groups.
         *
         * @var string
         */
        public $blog_prefix = '';

        /**
         * Instantiate the Memcached class.
         *
         * Instantiates the Memcached class .
         *
         * @link    http://www.php.net/manual/en/memcached.construct.php
         *
         * @param   null    $persistent_id      To create an instance that persists between requests, use persistent_id to specify a unique ID for the instance.
         */
        public function __construct($persistent_id = null)
        {
            global $blog_id, $table_prefix;

            $this->stats = array(
                'cmd_get' => 0,
                'cmd_set' => 0,
                'get_hits' => 0,
                'get_misses' => 0,
            );

            $this->diskcached = new ObjectNest_Cache_Disk();

            //Started? - first filemtime file

            // Assign global and blog prefixes for use with keys
            if (function_exists('is_multisite')) {
                $this->global_prefix = (is_multisite() || defined('CUSTOM_USER_TABLE') && defined('CUSTOM_USER_META_TABLE')) ? '' : $table_prefix;
                $this->blog_prefix = (is_multisite() ? $blog_id : $table_prefix) . ':';
            }

            // Setup cacheable values for handling expiration times
            $this->thirty_days = 60 * 60 * 24 * 30;
            $this->now         = time();

            $this->get_hits   = &$this->stats['get_hits'];
            $this->get_misses = &$this->stats['get_misses'];

            $this->cmd_get = &$this->stats['cmd_get'];
            $this->cmd_set = &$this->stats['cmd_set'];
        }

        /**
         * Add several cache values and return one result per key.
         *
         * @param array  $data       Values keyed by cache key.
         * @param string $group      Cache group.
         * @param int    $expiration Expiration in seconds.
         * @return bool[]
         */
        public function add_multiple($data, $group = '', $expiration = 0)
        {
            $results = array();
            foreach ($data as $key => $value) {
                $results[$key] = $this->add($key, $value, $group, $expiration);
            }
            return $results;
        }

        /**
         * Delete several cache values and return one result per key.
         *
         * @param array  $keys  Cache keys.
         * @param string $group Cache group.
         * @return bool[]
         */
        public function delete_multiple($keys, $group = '')
        {
            $results = array();
            foreach ($keys as $key) {
                $results[$key] = $this->delete($key, $group);
            }
            return $results;
        }

        /**
         * Remove values from this request's runtime cache only.
         *
         * @return true
         */
        public function flush_runtime()
        {
            $this->cache = array();
            return true;
        }

        /**
         * Group flushing is not implemented because keys are not indexed by group.
         *
         * @param string $group Cache group.
         * @return false
         */
        public function flush_group($group)
        {
            return false;
        }

        /**
         * Retrieve several cache values.
         *
         * @param array  $keys  Cache keys.
         * @param string $group Cache group.
         * @return array
         */
        public function get_multiple($keys, $group = '')
        {
            $results = array();
            foreach (array_values($keys) as $key) {
                $found            = false;
                $value            = $this->get($key, $group, false, $found);
                $results[$key] = $found ? $value : false;
            }
            return $results;
        }

        /**
         * Set several cache values and return one result per key.
         *
         * @param array  $data       Values keyed by cache key.
         * @param string $group      Cache group.
         * @param int    $expiration Expiration in seconds.
         * @return bool[]
         */
        public function set_multiple($data, $group = '', $expiration = 0)
        {
            $results = array();
            foreach ($data as $key => $value) {
                $results[$key] = $this->set($key, $value, $group, $expiration);
            }
            return $results;
        }

        /**
         * Adds a value to cache.
         *
         * If the specified key already exists, the value is not stored and the function
         * returns false.
         *
         * @link    http://www.php.net/manual/en/memcached.add.php
         *
         * @param   string      $key            The key under which to store the value.
         * @param   mixed       $value          The value to store.
         * @param   string      $group          The group value appended to the $key.
         * @param   int         $expiration     The expiration time, defaults to 0.
         * @return  bool                        Returns TRUE on success or FALSE on failure.
         */
        public function add($key, $value, $group = 'default', $expiration = 0)
        {
            /*
    		 * Ensuring that wp_suspend_cache_addition is defined before calling, because sometimes an advanced-cache.php
    		 * file will load object-cache.php before wp-includes/functions.php is loaded. In those cases, if wp_cache_add
    		 * is called in advanced-cache.php before any more of WordPress is loaded, we get a fatal error because
    		 * wp_suspend_cache_addition will not be defined until wp-includes/functions.php is loaded.
    		 */
            if (function_exists('wp_suspend_cache_addition') && wp_suspend_cache_addition()) {
                return false;
            }

            $derived_key = $this->buildKey($key, $group);
            $expiration  = $this->sanitize_expiration($expiration);

            // If group is a non-Memcached group, save to runtime cache, not Memcached
            if (in_array($group, $this->no_mc_groups, true)) {

                // Add does not set the value if the key exists; mimic that here
                if (array_key_exists($derived_key, $this->cache)) {
                    return false;
                }

                $this->add_to_internal_cache($derived_key, $value);

                return true;
            }

            // Save to Memcached
            $result = $this->diskcached->add($derived_key, $value, $expiration);

            // Store in runtime cache if add was successful
            if (ObjectNest_Cache_Disk::RES_SUCCESS === $this->getResultCode()) {
                $this->add_to_internal_cache($derived_key, $value);
            }

            return $result;
        }

        /**
         * Decrement a numeric item's value.
         *
         * @link http://www.php.net/manual/en/memcached.decrement.php
         *
         * @param string    $key    The key under which to store the value.
         * @param int       $offset The amount by which to decrement the item's value.
         * @param string    $group  The group value appended to the $key.
         * @return int|bool         Returns item's new value on success or FALSE on failure.
         */
        public function decrement($key, $offset = 1, $group = 'default')
        {
            $derived_key = $this->buildKey($key, $group);

            // Decrement values in no_mc_groups
            if (in_array($group, $this->no_mc_groups)) {

                // Only decrement if the key already exists and value is 0 or greater (mimics memcached behavior)
                if (isset($this->cache[$derived_key]) && $this->cache[$derived_key] >= 0) {

                    // If numeric, subtract; otherwise, consider it 0 and do nothing
                    if (is_numeric($this->cache[$derived_key])) {
                        $this->cache[$derived_key] -= (int) $offset;
                    } else {
                        $this->cache[$derived_key] = 0;
                    }

                    // Returned value cannot be less than 0
                    if ($this->cache[$derived_key] < 0) {
                        $this->cache[$derived_key] = 0;
                    }

                    return $this->cache[$derived_key];
                } else {
                    return false;
                }
            }

            $result = $this->diskcached->decrement($derived_key, $offset);

            if (ObjectNest_Cache_Disk::RES_SUCCESS === $this->getResultCode()) {
                $this->add_to_internal_cache($derived_key, $result);
            }

            return $result;
        }

        /**
         * Decrement a numeric item's value.
         *
         * Alias for $this->decrement. Other caching backends use this abbreviated form of the function. It *may* cause
         * breakage somewhere, so it is nice to have. This function will also allow the core unit tests to pass.
         *
         * @param string    $key    The key under which to store the value.
         * @param int       $offset The amount by which to decrement the item's value.
         * @param string    $group  The group value appended to the $key.
         * @return int|bool         Returns item's new value on success or FALSE on failure.
         */
        public function decr($key, $offset = 1, $group = 'default')
        {
            return $this->decrement($key, $offset, $group);
        }

        /**
         * Remove the item from the cache.
         *
         * Remove an item from memcached with identified by $key after $time seconds. The
         * $time parameter allows an object to be queued for deletion without immediately
         * deleting. Between the time that it is queued and the time it's deleted, add,
         * replace, and get will fail, but set will succeed.
         *
         * @link http://www.php.net/manual/en/memcached.delete.php
         *
         * @param   string      $key        The key under which to store the value.
         * @param   string      $group      The group value appended to the $key.
         * @param   int         $time       The amount of time the server will wait to delete the item in seconds.
         * @return  bool                    Returns TRUE on success or FALSE on failure.
         */
        public function delete($key, $group = 'default', $time = 0)
        {
            $derived_key = $this->buildKey($key, $group);

            // Remove from no_mc_groups array
            if (in_array($group, $this->no_mc_groups)) {
                if (array_key_exists($derived_key, $this->cache)) {
                    unset($this->cache[$derived_key]);
                }

                return true;
            }

            $result = $this->diskcached->delete($derived_key, $time);

            if (array_key_exists($derived_key, $this->cache)) {
                unset($this->cache[$derived_key]);
            }

            return $result;
        }


        /**
         * Invalidate all items in the cache.
         *
         * @link http://www.php.net/manual/en/memcached.flush.php
         *
         * @param   int     $delay      Number of seconds to wait before invalidating the items.
         * @return  bool                Returns TRUE on success or FALSE on failure.
         */
        public function flush()
        {
            $result = $this->diskcached->flush();

            // Only reset the runtime cache if memcached was properly flushed
            if ($result && ObjectNest_Cache_Disk::RES_SUCCESS === $this->getResultCode()) {
                $this->cache = array();
            }

            return $result;
        }

        /**
         * Retrieve object from cache.
         *
         * Gets an object from cache based on $key and $group. In order to fully support the $cache_cb and $cas_token
         * parameters, the runtime cache is ignored by this function if either of those values are set. If either of
         * those values are set, the request is made directly to the memcached server for proper handling of the
         * callback and/or token. Note that the $cas_token variable cannot be directly passed to the function. The
         * variable need to be first defined with a non null value.
         *
         * If using the $cache_cb argument, the new value will always have an expiration of time of 0 (forever). This
         * is a limitation of the Memcached PECL extension.
         *
         * @link http://www.php.net/manual/en/memcached.get.php
         *
         * @param   string          $key        The key under which to store the value.
         * @param   string          $group      The group value appended to the $key.
         * @param   bool            $force      Whether or not to force a cache invalidation.
         * @param   null|bool       $found      Variable passed by reference to determine if the value was found or not.
         * @return  bool|mixed                  Cached object value.
         */
        public function get($key, $group = 'default', $force = false, &$found = null)
        {
            ++$this->stats['cmd_get'];

            $derived_key = $this->buildKey($key, $group);

            // Assume object is not found
            $found = false;

            if (array_key_exists($derived_key, $this->cache) && !$force) {
                $found = true;
                $this->cache_hits += 1;
                ++$this->stats['get_hits'];
                return is_object($this->cache[$derived_key]) ? clone $this->cache[$derived_key] : $this->cache[$derived_key];
            } elseif (in_array($group, $this->no_mc_groups)) {
                $this->cache_misses += 1;
                ++$this->stats['get_misses'];
                return false;
            } else {
                $value = $this->diskcached->get($derived_key);
            }

            if (ObjectNest_Cache_Disk::RES_SUCCESS === $this->getResultCode()) {
                $this->add_to_internal_cache($derived_key, $value);
                $found = true;
            }

            if ($found) {
                $this->cache_hits += 1;
                ++$this->stats['get_hits'];
            } else {
                $this->cache_misses += 1;
                ++$this->stats['get_misses'];
            }

            return is_object($value) ? clone $value : $value;
        }




        /**
         * Get server pool statistics.
         *
         * @link    http://www.php.net/manual/en/memcached.getstats.php
         *
         * @return  array       Array of server statistics, one entry per server.
         */
        public function getStats()
        {
            return array('runtime' => array(
                'pid' => 0,
                'uptime' => time() - $this->now,
                'threads' => 1,
                'time' => time(),
                'total_items' => count($this->cache),
                'curr_connections' => 1,
                'total_connections' => 1,
                'cmd_get' => $this->cmd_get,
                'cmd_set' => $this->cmd_set,
                'get_hits' => $this->get_hits,
                'get_misses' => $this->get_misses,
                'version' => '1.0'
            ));
        }


        /**
         * Increment a numeric item's value.
         *
         * @link http://www.php.net/manual/en/memcached.increment.php
         *
         * @param   string      $key        The key under which to store the value.
         * @param   int         $offset     The amount by which to increment the item's value.
         * @param   string      $group      The group value appended to the $key.
         * @return  int|bool                Returns item's new value on success or FALSE on failure.
         */
        public function increment($key, $offset = 1, $group = 'default')
        {
            $derived_key = $this->buildKey($key, $group);

            // Increment values in no_mc_groups
            if (in_array($group, $this->no_mc_groups)) {

                // Only increment if the key already exists and the number is currently 0 or greater (mimics memcached behavior)
                if (isset($this->cache[$derived_key]) &&  $this->cache[$derived_key] >= 0) {

                    // If numeric, add; otherwise, consider it 0 and do nothing
                    if (is_numeric($this->cache[$derived_key])) {
                        $this->cache[$derived_key] += (int) $offset;
                    } else {
                        $this->cache[$derived_key] = 0;
                    }

                    // Returned value cannot be less than 0
                    if ($this->cache[$derived_key] < 0) {
                        $this->cache[$derived_key] = 0;
                    }

                    return $this->cache[$derived_key];
                } else {
                    return false;
                }
            }

            $result = $this->diskcached->increment($derived_key, $offset);

            if (ObjectNest_Cache_Disk::RES_SUCCESS === $this->getResultCode()) {
                $this->add_to_internal_cache($derived_key, $result);
            }

            return $result;
        }

        private function getResultCode()
        {
            return $this->diskcached->getResultCode();
        }

        /**
         * Synonymous with $this->incr.
         *
         * Certain plugins expect an "incr" method on the $wp_object_cache object (e.g., Batcache). Since the original
         * version of this library matched names to the memcached methods, the "incr" method was missing. Adding this
         * method restores compatibility with plugins expecting an "incr" method.
         *
         * @param   string      $key        The key under which to store the value.
         * @param   int         $offset     The amount by which to increment the item's value.
         * @param   string      $group      The group value appended to the $key.
         * @return  int|bool                Returns item's new value on success or FALSE on failure.
         */
        public function incr($key, $offset = 1, $group = 'default')
        {
            return $this->increment($key, $offset, $group);
        }

        /**
         * Replaces a value in cache.
         *
         * This method is similar to "add"; however, is does not successfully set a value if
         * the object's key is not already set in cache.
         *
         * @link    http://www.php.net/manual/en/memcached.replace.php
         *
         * @param   string      $server_key     The key identifying the server to store the value on.
         * @param   string      $key            The key under which to store the value.
         * @param   mixed       $value          The value to store.
         * @param   string      $group          The group value appended to the $key.
         * @param   int         $expiration     The expiration time, defaults to 0.
         * @return  bool                        Returns TRUE on success or FALSE on failure.
         */
        public function replace($key, $value, $group = 'default', $expiration = 0)
        {
            $derived_key = $this->buildKey($key, $group);
            $expiration  = $this->sanitize_expiration($expiration);

            // If group is a non-Memcached group, save to runtime cache, not Memcached
            if (in_array($group, $this->no_mc_groups, true)) {

                // Replace won't save unless the key already exists; mimic this behavior here
                if (!array_key_exists($derived_key, $this->cache)) {
                    return false;
                }

                $this->cache[$derived_key] = $value;
                return true;
            }

            // Save to Memcached
            $result = $this->diskcached->replace($derived_key, $value, $expiration);

            // Store in runtime cache if add was successful
            if (ObjectNest_Cache_Disk::RES_SUCCESS === $this->getResultCode()) {
                $this->add_to_internal_cache($derived_key, $value);
            }

            return $result;
        }

        /**
         * Sets a value in cache.
         *
         * The value is set whether or not this key already exists in memcached.
         *
         * @link http://www.php.net/manual/en/memcached.set.php
         *
         * @param   string      $key        The key under which to store the value.
         * @param   mixed       $value      The value to store.
         * @param   string      $group      The group value appended to the $key.
         * @param   int         $expiration The expiration time, defaults to 0.
         * @return  bool                    Returns TRUE on success or FALSE on failure.
         */
        public function set($key, $value, $group = 'default', $expiration = 0)
        {
            ++$this->stats['cmd_set'];

            $derived_key = $this->buildKey($key, $group);
            $expiration  = $this->sanitize_expiration($expiration);

            // If group is a non-Memcached group, save to runtime cache, not Memcached
            if (in_array($group, $this->no_mc_groups, true)) {
                $this->add_to_internal_cache($derived_key, $value);
                return true;
            }

            // Save to Memcached
            $result = $this->diskcached->set($derived_key, $value, $expiration);

            // Store in runtime cache if add was successful
            if (ObjectNest_Cache_Disk::RES_SUCCESS === $this->getResultCode()) {
                $this->add_to_internal_cache($derived_key, $value);
            }

            return $result;
        }

        /**
         * Builds a key for the cached object using the blog_id, key, and group values.
         *
         * @author  Ryan Boren   This function is inspired by the original WP Memcached Object cache.
         * @link    http://wordpress.org/extend/plugins/memcached/
         *
         * @param   string      $key        The key under which to store the value.
         * @param   string      $group      The group value appended to the $key.
         * @return  string
         */
        public function buildKey($key, $group = 'default')
        {
            if (empty($group)) {
                $group = 'default';
            }

            if (false !== array_search($group, $this->global_groups)) {
                $prefix = $this->global_prefix;
            } else {
                $prefix = $this->blog_prefix;
            }

            return preg_replace('/\s+/', '', WP_CACHE_KEY_SALT . "$prefix$group:$key");
        }


        /**
         * Ensure that a proper expiration time is set.
         *
         * Memcached treats any value over 30 days as a timestamp. If a developer sets the expiration for greater than 30
         * days or less than the current timestamp, the timestamp is in the past and the value isn't cached. This function
         * detects values in that range and corrects them.
         *
         * @param  string|int    $expiration    The dirty expiration time.
         * @return string|int                   The sanitized expiration time.
         */
        public function sanitize_expiration($expiration)
        {
            if ($expiration === 0) { //forever
                return $expiration;
            }

            //Expiration seconds from now
            $expiration = $expiration + $this->now;

            return $expiration;
        }

        /**
         * Concatenates two values and casts to type of the first value.
         *
         * This is used in append and prepend operations to match how these functions are handled
         * by memcached. In both cases, whichever value is the original value in the combined value
         * will dictate the type of the combined value.
         *
         * @param   mixed       $original   Original value that dictates the combined type.
         * @param   mixed       $pended     Value to combine with original value.
         * @param   string      $direction  Either 'pre' or 'app'.
         * @return  mixed                   Combined value casted to the type of the first value.
         */
        public function combine_values($original, $pended, $direction)
        {
            $type = gettype($original);

            // Combine the values based on direction of the "pend"
            if ('pre' == $direction) {
                $combined = $pended . $original;
            } else {
                $combined = $original . $pended;
            }

            // Cast type of combined value
            settype($combined, $type);

            return $combined;
        }

        /**
         * Simple wrapper for saving object to the internal cache.
         *
         * @param   string      $derived_key    Key to save value under.
         * @param   mixed       $value          Object value.
         */
        public function add_to_internal_cache($derived_key, $value)
        {
            if (is_object($value)) {
                $value = clone $value;
            }

            $this->cache[$derived_key] = $value;
        }

        /**
         * Determines if a no_mc_group exists in a group of groups.
         *
         * @param   mixed   $groups     The groups to search.
         * @return  bool                True if a no_mc_group is present; false if a no_mc_group is not present.
         */
        public function contains_no_mc_group($groups)
        {
            if (is_scalar($groups)) {
                return in_array($groups, $this->no_mc_groups);
            }

            if (!is_array($groups)) {
                return false;
            }

            foreach ($groups as $group) {
                if (in_array($group, $this->no_mc_groups)) {
                    return true;
                }
            }

            return false;
        }

        /**
         * Add global groups.
         *
         * @author  Ryan Boren   This function comes straight from the original WP Memcached Object cache
         * @link    http://wordpress.org/extend/plugins/memcached/
         *
         * @param   array       $groups     Array of groups.
         * @return  void
         */
        public function add_global_groups($groups)
        {
            if (!is_array($groups)) {
                $groups = (array) $groups;
            }

            $this->global_groups = array_merge($this->global_groups, $groups);
            $this->global_groups = array_unique($this->global_groups);
        }

        /**
         * Add non-persistent groups.
         *
         * @author  Ryan Boren   This function comes straight from the original WP Memcached Object cache
         * @link    http://wordpress.org/extend/plugins/memcached/
         *
         * @param   array       $groups     Array of groups.
         * @return  void
         */
        public function add_non_persistent_groups($groups)
        {
            if (!is_array($groups)) {
                $groups = (array) $groups;
            }

            $this->no_mc_groups = array_merge($this->no_mc_groups, $groups);
            $this->no_mc_groups = array_unique($this->no_mc_groups);
        }

        /**
         * Get a value specifically from the internal, run-time cache, not memcached.
         *
         * @param   int|string  $key        Key value.
         * @param   int|string  $group      Group that the value belongs to.
         * @return  bool|mixed              Value on success; false on failure.
         */
        public function get_from_runtime_cache($key, $group)
        {
            $derived_key = $this->buildKey($key, $group);

            if (array_key_exists($derived_key, $this->cache)) {
                return $this->cache[$derived_key];
            }

            return false;
        }

        /**
         * Switch blog prefix, which changes the cache that is accessed.
         *
         * @param  int     $blog_id    Blog to switch to.
         * @return void
         */
        public function switch_to_blog($blog_id)
        {
            global $table_prefix;
            $blog_id           = (int) $blog_id;
            $this->blog_prefix = (is_multisite() ? $blog_id : $table_prefix) . ':';
        }
    }
} //if (class_exists('ObjectNest_Cache_Disk'))

// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
