<?php
/**
 * Core plugin bootstrap.
 *
 * @package NetworkSharedCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Singleton plugin controller.
 */
final class NSC_Plugin {

	/**
	 * Single instance.
	 *
	 * @var NSC_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Main site (network) blog ID.
	 *
	 * @var int
	 */
	public $main_blog_id = 0;

	/**
	 * Current site ID the code is running on.
	 *
	 * @var int
	 */
	public $current_blog_id = 0;

	/**
	 * Whether the current site is a network catalog ("shop") site.
	 *
	 * @var bool
	 */
	public $is_shop_site = false;

	/**
	 * Cached settings array.
	 *
	 * @var array
	 */
	public $settings = array();

	/**
	 * Whether WooCommerce is active on the main site.
	 *
	 * @var bool
	 */
	public $wc_on_main = false;

	/**
	 * Get singleton instance.
	 *
	 * @return NSC_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->main_blog_id    = (int) get_option( 'primary_blog_id', get_main_site_id() );
		$this->current_blog_id = get_current_blog_id();
		$this->wc_on_main      = class_exists( 'WooCommerce' );

		$this->settings = get_option(
			'nsc_settings',
			array(
				'cart_cookie_name'  => 'nsc_cart',
				'cart_ttl'          => DAY_IN_SECONDS,
				'auto_redirect'     => false,
				'button_label'      => __( 'Checkout', 'network-shared-checkout' ),
				'block_direct_cart' => true,
			)
		);

		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'init', array( $this, 'maybe_boot' ) );

		add_action( 'admin_notices', array( $this, 'requirements_notice' ) );
	}

	/**
	 * Load translations.
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'network-shared-checkout', false, dirname( plugin_basename( NSC_PLUGIN_FILE ) ) . '/languages' );
	}

	/**
	 * Whether the plugin can operate: WooCommerce present where needed.
	 *
	 * @return bool
	 */
	public function is_ready() {
		// The main site must run WooCommerce for the shared checkout.
		if ( ! $this->wc_on_main ) {
			return false;
		}
		return true;
	}

	/**
	 * Boot the components that apply to the current site.
	 */
	public function maybe_boot() {
		$is_main_site = ( $this->current_blog_id === $this->main_blog_id );
		$this->is_shop_site = apply_filters( 'nsc_is_shop_site', ! $is_main_site, $this );

		if ( ! $this->is_ready() ) {
			return;
		}

		// API + cart plumbing always run so REST routes exist everywhere.
		NSC_API::instance( $this );
		NSC_Shop::instance( $this );

		if ( $is_main_site ) {
			NSC_Checkout::instance( $this );
			NSC_Admin::instance( $this );
		}
	}

	/**
	 * Show admin notice when requirements are missing.
	 */
	public function requirements_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		if ( $this->wc_on_main ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p><strong>%s</strong> %s</p></div>',
			esc_html__( 'Network Shared Checkout:', 'network-shared-checkout' ),
			esc_html__( 'WooCommerce must be installed and activated on the main site for the shared cart and checkout to work.', 'network-shared-checkout' )
		);
	}

	/**
	 * Settings helper.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public function setting( $key, $default = null ) {
		return isset( $this->settings[ $key ] ) ? $this->settings[ $key ] : $default;
	}
}

/**
 * Activation / deactivation handlers.
 */
class NSC_Install {

	/**
	 * Plugin activation (network activate).
	 */
	public static function activate() {
		$main_site_id = (int) get_option( 'primary_blog_id', get_main_site_id() );

		if ( ! class_exists( 'WooCommerce' ) ) {
			set_transient( 'nsc_admin_notice_wc_missing', 1, 60 );
			return;
		}

		self::create_cart_table();
		self::ensure_checkout_page( $main_site_id );

		if ( false === get_option( 'nsc_settings', false ) ) {
			add_option(
				'nsc_settings',
				array(
					'cart_cookie_name'  => 'nsc_cart',
					'cart_ttl'          => DAY_IN_SECONDS,
					'auto_redirect'     => false,
					'button_label'      => __( 'Checkout', 'network-shared-checkout' ),
					'block_direct_cart' => true,
				)
			);
		}
	}

	/**
	 * Plugin deactivation.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'nsc_cleanup_expired_carts' );
	}

	/**
	 * Create the shared-cart storage table on the main site.
	 */
	public static function create_cart_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table = $wpdb->prefix . 'nsc_carts';
		$collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			cart_key VARCHAR(64) NOT NULL,
			blog_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			cart_hash VARCHAR(64) NOT NULL DEFAULT '',
			items LONGTEXT NULL,
			updated_at DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00',
			expires_at DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00',
			PRIMARY KEY  (cart_key),
			KEY expires_at (expires_at),
			KEY blog_id (blog_id)
		) {$collate};";

		dbDelta( $sql );

		if ( ! wp_next_scheduled( 'nsc_cleanup_expired_carts' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'nsc_cleanup_expired_carts' );
		}
	}

	/**
	 * Create the checkout page on the main site if missing.
	 *
	 * @param int $main_site_id Main site ID.
	 */
	public static function ensure_checkout_page( $main_site_id ) {
		$existing = get_option( 'nsc_checkout_page_id', 0 );
		if ( $existing && 'page' === get_post_type( $existing ) && 'publish' === get_post_status( $existing ) ) {
			return;
		}

		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'Checkout', 'network-shared-checkout' ),
				'post_name'    => 'network-checkout',
				'post_content' => '',
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
			)
		);

		if ( $page_id && ! is_wp_error( $page_id ) ) {
			update_option( 'nsc_checkout_page_id', (int) $page_id );
		}
	}
}

/**
 * Periodic cleanup of expired shared carts.
 */
add_action( 'nsc_cleanup_expired_carts', 'nsc_run_cart_cleanup' );

/**
 * Delete expired rows from the shared cart table.
 */
function nsc_run_cart_cleanup() {
	global $wpdb;
	$table = $wpdb->prefix . 'nsc_carts';
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE expires_at < %s", current_time( 'mysql', true ) ) );
}