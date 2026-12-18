<?php
/**
 * WordPress admin dashboard and actions.
 *
 * @package ObjectNest\Cache
 */

namespace ObjectNest\Cache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the focused ObjectNest admin experience.
 */
class Admin {
	const SLUG = 'objectnest-cache';

	/**
	 * Register hooks.
	*
	 * @return void
	 */
	public function run() {

		add_action( 'load-index.php', array( $this, 'upgrade_cache' ) );
		add_action( 'load-toplevel_page_objectnest-cache', array( $this, 'upgrade_cache' ) );
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'register_dashboard_widget' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_objectnest_connect', array( $this, 'connect' ) );
		add_action( 'admin_post_objectnest_test', array( $this, 'test_connection' ) );
		add_action( 'admin_post_objectnest_disconnect', array( $this, 'disconnect' ) );
		add_action( 'admin_post_objectnest_flush', array( $this, 'flush_cache' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( OBJECTNEST_PLUGIN_FILE ), array( $this, 'plugin_links' ) );
	}

	/** Show the confirmation only once the new backend is actually running. */
	public function upgrade_notice() {
		if ( ! isset( $_GET['objectnest_updated'] ) || ! is_string( $_GET['objectnest_updated'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['objectnest_updated'] ) ), 'objectnest_updated' ) || ! current_user_can( 'manage_options' ) || ! defined( 'OBJECTNEST_CONNECTION_ID' ) || ! Dropin::can_flush( Dropin::inspect() ) ) {
			return;
		}
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'ObjectNest updated the Memcached drop-in. Your connection settings are unchanged.', 'objectnest-cache' ) . '</p></div>';
	}

	/** Update only on an administrator's dashboard visit, never during an action. */
	public function upgrade_cache() {
		if ( isset( $_GET['objectnest_updated'] ) ) {
			add_action( 'admin_notices', array( $this, 'upgrade_notice' ) );
			add_filter(
				'removable_query_args',
				static function ( $args ) {
					$args[] = 'objectnest_updated';
					return $args;
				}
			);
		}
		if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || ( is_multisite() && ! current_user_can( 'manage_network_options' ) ) ||
			! defined( 'OBJECTNEST_CACHE_BACKEND' ) || 'memcached' !== OBJECTNEST_CACHE_BACKEND ||
			defined( 'OBJECTNEST_CONNECTION_ID' ) || ! method_exists( Dropin::class, 'upgrade_legacy' ) ) {
			return;
		}

		$screen = get_current_screen();
		$url    = 'dashboard' === $screen->id ? admin_url( 'index.php' ) : admin_url( 'admin.php?page=' . self::SLUG );
		$result = Dropin::upgrade_legacy();
		if ( null === $result ) {
			return;
		}

		if ( $result['success'] ) {
			wp_safe_redirect( add_query_arg( 'objectnest_updated', wp_create_nonce( 'objectnest_updated' ), $url ) );
			exit;
		}

		add_action(
			'admin_notices',
			static function () use ( $result ) {
				echo '<div class="notice notice-warning"><p><strong>ObjectNest Cache</strong> ' . esc_html( $result['message'] ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Review settings and reconnect', 'objectnest-cache' ) . '</a></p></div>';
			}
		);
	}

	/**
	 * Add the top-level dashboard page.
	*
	 * @return void
	 */
	public function add_menu() {
		add_menu_page(
			__( 'ObjectNest Cache', 'objectnest-cache' ),
			__( 'ObjectNest Cache', 'objectnest-cache' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' ),
			'dashicons-database-view',
			58
		);
	}

	/**
	 * Register the settings option.
	*
	 * @return void
	 */
	public function register_settings() {
		Config::register();
	}

	/**
	 * Load assets only on the ObjectNest page.
	*
	 * @param string $hook_suffix Current admin hook.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'toplevel_page_' . self::SLUG, 'index.php' ), true ) ) {
			return;
		}

		wp_enqueue_style( 'objectnest-admin', OBJECTNEST_PLUGIN_URL . 'assets/css/admin.css', array(), OBJECTNEST_VERSION );

		if ( 'toplevel_page_' . self::SLUG === $hook_suffix ) {
			wp_enqueue_script( 'objectnest-admin', OBJECTNEST_PLUGIN_URL . 'assets/js/admin.js', array(), OBJECTNEST_VERSION, true );
		}
	}

	/**
	 * Render the dashboard.
	*
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view ObjectNest Cache.', 'objectnest-cache' ) );
		}

		$objectnest_status = Status::get();
		// Read-only redirect messages are sanitized and escaped below; state-changing actions use POST nonces.
		$objectnest_notice = isset( $_GET['objectnest_notice'] ) ? sanitize_text_field( wp_unslash( $_GET['objectnest_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$objectnest_type   = isset( $_GET['objectnest_notice_type'] ) ? sanitize_key( wp_unslash( $_GET['objectnest_notice_type'] ) ) : 'info'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		include OBJECTNEST_PLUGIN_DIR . 'templates/admin/dashboard.php';
	}

	/**
	 * Register the compact WordPress Dashboard widget.
	 *
	 * @return void
	 */
	public function register_dashboard_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_add_dashboard_widget(
			'objectnest_cache_dashboard_widget',
			__( 'ObjectNest Cache', 'objectnest-cache' ),
			array( $this, 'render_dashboard_widget' )
		);
	}

	/**
	 * Render the compact Dashboard widget from the same live status model as the main screen.
	 *
	 * @return void
	 */
	public function render_dashboard_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$objectnest_status = Status::get();
		include OBJECTNEST_PLUGIN_DIR . 'templates/admin/widget.php';
	}

	/**
	 * Add a direct Settings link on the Plugins screen.
	*
	 * @param array $links Existing links.
	 * @return array
	 */
	public function plugin_links( $links ) {
		$settings = '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Dashboard', 'objectnest-cache' ) . '</a>';
		array_unshift( $links, $settings );
		return $links;
	}

	/**
	 * Test a connection without changing the drop-in.
	*
	 * @return void
	 */
	public function test_connection() {
		$this->authorize( 'objectnest_test' );
		$result = Connection::discover();
		$this->redirect( $result['message'], ! empty( $result['success'] ) ? 'success' : 'error' );
	}

	/**
	 * Connect or install the configured fallback.
	*
	 * @return void
	 */
	public function connect() {
		$this->authorize( 'objectnest_connect' );
		$result = Dropin::connect();
		$this->redirect( $result['message'], ! empty( $result['success'] ) ? ( 'fallback' === $result['code'] ? 'warning' : 'success' ) : 'error' );
	}

	/**
	 * Disconnect the ObjectNest-owned drop-in.
	*
	 * @return void
	 */
	public function disconnect() {
		$this->authorize( 'objectnest_disconnect' );
		$result = Dropin::disconnect();
		$this->redirect( $result['message'], ! empty( $result['success'] ) ? 'success' : 'error' );
	}

	/**
	 * Flush the active cache backend.
	*
	 * @return void
	 */
	public function flush_cache() {
		$this->authorize( 'objectnest_flush' );
		$result = Dropin::flush_cache();
		$this->redirect( $result['message'], ! empty( $result['success'] ) ? 'success' : 'error' );
	}

	/**
	 * Verify capability and nonce for a state-changing action.
	*
	 * @param string $action Nonce action.
	 * @return void
	 */
	private function authorize( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'objectnest-cache' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( $action );
	}

	/**
	 * Redirect back to the dashboard with a safe notice.
	*
	 * @param string $message Notice.
	 * @param string $type    Notice tone.
	 * @return void
	 */
	private function redirect( $message, $type ) {
		$url = add_query_arg(
			array(
				'page'                  => self::SLUG,
				'objectnest_notice'     => wp_strip_all_tags( $message ),
				'objectnest_notice_type' => sanitize_key( $type ),
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $url );
		exit;
	}
}
