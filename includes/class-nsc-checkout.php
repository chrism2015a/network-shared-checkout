<?php
/**
 * Main-site checkout: rebuilds the shared cart inside WooCommerce, renders
 * the standard checkout, and stamps orders with the originating shop site.
 *
 * @package NetworkSharedCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Checkout handling on the main site.
 */
class NSC_Checkout {

	/**
	 * Plugin instance.
	 *
	 * @var NSC_Plugin
	 */
	private $plugin;

	/**
	 * Singleton.
	 *
	 * @param NSC_Plugin|null $plugin Plugin instance.
	 * @return NSC_Checkout
	 */
	public static function instance( $plugin = null ) {
		static $instance = null;
		if ( null === $instance ) {
			$instance = new self( $plugin );
		}
		return $instance;
	}

	private function __construct( $plugin ) {
		$this->plugin = $plugin;

		// Rebuild WC cart from the shared cart before anything renders.
		add_action( 'template_redirect', array( $this, 'sync_shared_cart_to_wc' ), 1 );
		add_action( 'woocommerce_before_checkout_process', array( $this, 'guard_empty_cart' ) );

		// Record which shop site the order came from.
		add_action( 'woocommerce_checkout_create_order', array( $this, 'tag_order_with_source_site' ), 10, 2 );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'show_source_site_in_admin' ), 10, 1 );
	}

	/**
	 * If the shopper arrives on the main-site checkout with an NSC cookie and
	 * an empty local WC cart, hydrate it from the shared cart store.
	 */
	public function sync_shared_cart_to_wc() {
		if ( ! ( is_checkout() || is_cart() ) ) {
			return;
		}
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}

		$cart = new NSC_Cart();
		if ( $cart->is_empty() ) {
			return;
		}

		// Only hydrate when the local WooCommerce cart is empty, so a shopper
		// who added items directly on the main site isn't overridden.
		if ( ! WC()->cart->is_empty() ) {
			return;
		}

		$wc_cart = $cart->to_wc_cart( true );
		if ( is_wp_error( $wc_cart ) ) {
			$cart->clear();
			wc_add_notice( $wc_cart->get_error_message(), 'error' );
			wp_safe_redirect( wc_get_page_permalink( 'shop' ) ? wc_get_page_permalink( 'shop' ) : home_url() );
			exit;
		}
	}

	/**
	 * Refuse checkout when the merged cart is empty.
	 */
	public function guard_empty_cart() {
		if ( WC()->cart && WC()->cart->is_empty() ) {
			wc_add_notice( __( 'Your cart is empty. Browse one of our sites to add products.', 'network-shared-checkout' ), 'error' );
		}
	}

	/**
	 * Store the originating shop site on the order.
	 *
	 * @param WC_Order $order   Order object.
	 * @param array    $data    Checkout fields.
	 */
	public function tag_order_with_source_site( $order, $data ) {
		$token = isset( $_COOKIE[ $this->plugin->setting( 'cart_cookie_name', 'nsc_cart' ) ] )
			? sanitize_text_field( wp_unslash( $_COOKIE[ $this->plugin->setting( 'cart_cookie_name', 'nsc_cart' ) ] ) )
			: '';

		if ( ! $token ) {
			return;
		}

		global $wpdb;
		$table = NSC_Cart_Store::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT blog_id FROM {$table} WHERE cart_key = %s", $token ) ); // phpcs:ignore

		if ( $row && (int) $row->blog_id && (int) $row->blog_id !== $this->plugin->main_blog_id ) {
			$source_site = get_blog_details( (int) $row->blog_id );
			if ( $source_site ) {
				update_post_meta( $order->get_id(), '_nsc_source_blog_id', (int) $row->blog_id );
				update_post_meta( $order->get_id(), '_nsc_source_site_name', $source_site->blogname );
				update_post_meta( $order->get_id(), '_nsc_source_site_url', $source_site->siteurl );
				update_post_meta( $order->get_id(), '_nsc_cart_token', $token );
			}
		}
	}

	/**
	 * Show the originating shop site on the admin order screen.
	 *
	 * @param WC_Order $order Order object.
	 */
	public function show_source_site_in_admin( $order ) {
		$site_name = get_post_meta( $order->get_id(), '_nsc_source_site_name', true );
		$site_url  = get_post_meta( $order->get_id(), '_nsc_source_site_url', true );

		if ( ! $site_name ) {
			return;
		}

		echo '<div class="order_data_column nsc-source-site">';
		echo '<h4>' . esc_html__( 'Originated from', 'network-shared-checkout' ) . '</h4>';
		echo '<p><a href="' . esc_url( $site_url ) . '" target="_blank">' . esc_html( $site_name ) . '</a></p>';
		echo '</div>';
	}
}