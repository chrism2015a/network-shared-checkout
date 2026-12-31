<?php
/**
 * REST API endpoints for the shared cart.
 *
 * Every site in the network exposes these routes; they all read/write the same
 * server-side cart row on the main site (the token cookie is domain-wide).
 *
 * @package NetworkSharedCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST controller.
 */
class NSC_API {

	/**
	 * Namespace.
	 *
	 * @var string
	 */
	const NS = 'nsc/v1';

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
	 * @return NSC_API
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
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'init', array( $this, 'maybe_handle_add_to_cart' ), 5 );
	}

	/**
	 * Register REST routes.
	 */
	public function register_routes() {
		register_rest_route(
			self::NS,
			'/cart',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_cart' ),
					'permission_callback' => '__return_true',
				),
			)
		);

		register_rest_route(
			self::NS,
			'/cart/add',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'add_to_cart' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'product_id' => array(
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
						'qty'        => array(
							'required'          => false,
							'default'           => 1,
							'sanitize_callback' => 'absint',
						),
						'variation'  => array(
							'required'          => false,
							'default'           => array(),
							'sanitize_callback' => 'sanitize_text_field',
						),
						'redirect'   => array(
							'required'          => false,
							'default'           => false,
						),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/cart/update',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_cart' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'item_id' => array(
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
						'qty'     => array(
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/cart/remove',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'remove_from_cart' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'item_id' => array(
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/cart/clear',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'clear_cart' ),
					'permission_callback' => '__return_true',
				),
			)
		);

		register_rest_route(
			self::NS,
			'/checkout/url',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'checkout_url' ),
					'permission_callback' => '__return_true',
				),
			)
		);
	}

	/**
	 * Get current shared cart payload.
	 *
	 * @return WP_REST_Response
	 */
	public function get_cart() {
		$cart  = new NSC_Cart();
		$items = array();

		foreach ( $cart->get_items() as $i => $line ) {
			$product = wc_get_product( $line['product_id'] );
			$items[] = array(
				'item_id'    => $i,
				'product_id' => (int) $line['product_id'],
				'name'       => $product ? $product->get_name() : $line['name'],
				'qty'        => (int) $line['qty'],
				'price'      => $product ? (float) $product->get_price() : (float) $line['price'],
				'url'        => $product ? get_permalink( $product->get_id() ) : '',
				'available'  => (bool) ( $product && 'publish' === $product->get_status() ),
			);
		}

		$response = array(
			'token'  => $cart->get_token(),
			'count'  => count( $items ),
			'items'  => $items,
			'subtotal' => '',
			'checkout_url' => $this->build_checkout_url(),
			'main_site_url' => home_url( '/', 'primary' ),
		);

		return new WP_REST_Response( $response, 200 );
	}

	/**
	 * Add item to shared cart.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function add_to_cart( WP_REST_Request $request ) {
		$product_id = absint( $request['product_id'] );
		$qty        = max( 1, absint( $request['qty'] ) );
		$variation  = (array) $request['variation'];

		$product = wc_get_product( $product_id );
		if ( ! $product || 'publish' !== $product->get_status() ) {
			return new WP_Error( 'nsc_invalid_product', __( 'That product is not available.', 'network-shared-checkout' ), array( 'status' => 404 ) );
		}

		$cart = new NSC_Cart();
		$cart->add_item(
			array(
				'product_id' => $product_id,
				'qty'        => $qty,
				'variation'  => $variation,
				'name'       => $product->get_name(),
				'price'      => (float) $product->get_price(),
			)
		);

		$redirect = filter_var( $request['redirect'], FILTER_VALIDATE_BOOLEAN );
		if ( $redirect ) {
			wp_redirect( $this->build_checkout_url() ); // phpcs:ignore
			exit;
		}

		return new WP_REST_Response( array( 'ok' => true, 'count' => count( $cart->get_items() ) ), 200 );
	}

	/**
	 * Update item quantity.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function update_cart( WP_REST_Request $request ) {
		$cart = new NSC_Cart();
		$cart->set_quantity( absint( $request['item_id'] ), absint( $request['qty'] ) );
		return new WP_REST_Response( array( 'ok' => true, 'count' => count( $cart->get_items() ) ), 200 );
	}

	/**
	 * Remove an item.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function remove_from_cart( WP_REST_Request $request ) {
		$cart = new NSC_Cart();
		$cart->remove_item( absint( $request['item_id'] ) );
		return new WP_REST_Response( array( 'ok' => true, 'count' => count( $cart->get_items() ) ), 200 );
	}

	/**
	 * Clear the cart.
	 *
	 * @return WP_REST_Response
	 */
	public function clear_cart() {
		$cart = new NSC_Cart();
		$cart->clear();
		return new WP_REST_Response( array( 'ok' => true, 'count' => 0 ), 200 );
	}

	/**
	 * Get the main-site checkout URL.
	 *
	 * @return WP_REST_Response
	 */
	public function checkout_url() {
		return new WP_REST_Response( array( 'url' => $this->build_checkout_url() ), 200 );
	}

	/**
	 * Build the main site checkout URL.
	 *
	 * @return string
	 */
	private function build_checkout_url() {
		$page_id = (int) get_option( 'nsc_checkout_page_id', 0 );
		$url     = $page_id ? get_permalink( $page_id ) : home_url( '/checkout/', 'primary' );
		return (string) $url;
	}

	/**
	 * Handle classic add-to-cart form posts (non-JS fallback).
	 *
	 * On shop sites, intercepts `?add-to-cart=` requests and forwards them to
	 * the shared cart, then redirects back with a notice.
	 */
	public function maybe_handle_add_to_cart() {
		if ( empty( $_GET['add_to_cart'] ) ) { // phpcs:ignore
			return;
		}

		$product_id = absint( $_GET['add_to_cart'] ); // phpcs:ignore
		$qty        = isset( $_GET['product_qty'] ) ? absint( $_GET['product_qty'] ) : 1; // phpcs:ignore

		if ( ! $product_id ) {
			return;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return;
		}

		$cart = new NSC_Cart();
		$cart->add_item(
			array(
				'product_id' => $product_id,
				'qty'        => max( 1, $qty ),
				'variation'  => array(),
				'name'       => $product->get_name(),
				'price'      => (float) $product->get_price(),
			)
		);

		$redirect = wp_get_referer() ? wp_get_referer() : home_url( '/', 'primary' );
		wp_safe_redirect( add_query_arg( 'nsc_added', '1', $redirect ) );
		exit;
	}
}