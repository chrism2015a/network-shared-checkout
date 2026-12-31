<?php
/**
 * Shop-site integration: shortcodes, asset loading, cart badges,
 * and optional auto-redirect to the main-site checkout.
 *
 * @package NetworkSharedCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Everything that runs on the non-main ("shop") sites.
 */
class NSC_Shop {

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
	 * @return NSC_Shop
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

		add_shortcode( 'nsc_checkout_button', array( $this, 'checkout_button_shortcode' ) );
		add_shortcode( 'nsc_mini_cart', array( $this, 'mini_cart_shortcode' ) );

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_footer', array( $this, 'output_badge_script' ) );

		add_action( 'template_redirect', array( $this, 'maybe_redirect_to_checkout' ) );
		add_action( 'template_redirect', array( $this, 'maybe_block_local_cart_pages' ) );

		add_filter( 'woocommerce_add_to_cart_redirect', array( $this, 'redirect_to_main_checkout' ), 10, 1 );
		add_filter( 'woocommerce_cart_redirect_after_add', array( $this, 'return_to_shop_after_add' ) );
	}

	/**
	 * Register + enqueue front-end assets on shop sites.
	 */
	public function enqueue_assets() {
		wp_register_script(
			'nsc-storefront',
			NSC_PLUGIN_URL . 'assets/nsc-storefront.js',
			array(),
			NSC_VERSION,
			true
		);

		wp_localize_script(
			'nsc-storefront',
			'nscSettings',
			array(
				'restUrl'      => esc_url_raw( rest_url( NSC_API::NS ) ),
				'checkoutUrl'  => $this->main_checkout_url(),
				'mainSiteUrl'  => home_url( '/', 'primary' ),
				'buttonLabel'  => $this->plugin->setting( 'button_label', __( 'Checkout', 'network-shared-checkout' ) ),
				'autoRedirect' => (bool) $this->plugin->setting( 'auto_redirect', false ),
				'isShop'       => (bool) $this->plugin->is_shop_site,
			)
		);

		wp_register_style( 'nsc-storefront', NSC_PLUGIN_URL . 'assets/nsc-storefront.css', array(), NSC_VERSION );
		wp_enqueue_style( 'nsc-storefront' );
	}

	/**
	 * Print a tiny inline bootstrap that keeps the cart badge in sync.
	 */
	public function output_badge_script() {
		if ( ! $this->plugin->is_shop_site ) {
			return;
		}
		?>
		<script>
		window.NSCBadge = {
			render: function (count) {
				document.querySelectorAll('.nsc-cart-count').forEach(function (el) {
					el.textContent = count;
					el.style.display = count > 0 ? '' : 'none';
				});
			},
			refresh: function () {
				fetch(nscSettings.restUrl + '/cart', { credentials: 'same-origin' })
					.then(function (r) { return r.json(); })
					.then(function (data) { window.NSCBadge.render(data.count || 0); })
					.catch(function () {});
			}
		};
		document.addEventListener('DOMContentLoaded', function () { window.NSCBadge.refresh(); });
		</script>
		<?php
	}

	/**
	 * Shortcode: [nsc_checkout_button label="Checkout" class=""]
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function checkout_button_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'label' => $this->plugin->setting( 'button_label', __( 'Checkout', 'network-shared-checkout' ) ),
				'class' => 'nsc-checkout-button',
			),
			$atts,
			'nsc_checkout_button'
		);

		wp_enqueue_script( 'nsc-storefront' );
		wp_enqueue_style( 'nsc-storefront' );

		return sprintf(
			'<a href="%s" class="%s" data-nsc-checkout>%s <span class="nsc-cart-count" style="display:none">0</span></a>',
			esc_url( $this->main_checkout_url() ),
			esc_attr( $atts['class'] ),
			esc_html( $atts['label'] )
		);
	}

	/**
	 * Shortcode: [nsc_mini_cart]
	 *
	 * Renders a live mini cart populated from the shared cart via JS.
	 *
	 * @return string
	 */
	public function mini_cart_shortcode() {
		wp_enqueue_script( 'nsc-storefront' );
		wp_enqueue_style( 'nsc-storefront' );

		ob_start();
		?>
		<div class="nsc-mini-cart" data-nsc-mini-cart>
			<div class="nsc-mini-cart__loading"><?php esc_html_e( 'Loading cart…', 'network-shared-checkout' ); ?></div>
			<ul class="nsc-mini-cart__items"></ul>
			<div class="nsc-mini-cart__actions">
				<a class="nsc-mini-cart__view" href="<?php echo esc_url( $this->main_checkout_url() ); ?>">
					<?php esc_html_e( 'View & checkout', 'network-shared-checkout' ); ?>
				</a>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Redirect straight to main checkout after add-to-cart (optional).
	 *
	 * @param string $url Default redirect URL.
	 * @return string
	 */
	public function redirect_to_main_checkout( $url ) {
		if ( ! $this->plugin->is_shop_site ) {
			return $url;
		}
		return $this->main_checkout_url();
	}

	/**
	 * After adding via classic WooCommerce forms on shop sites, keep the
	 * shopper browsing instead of forcing checkout.
	 *
	 * @param bool $return_to_cart Default.
	 * @return bool
	 */
	public function return_to_shop_after_add( $return_to_cart ) {
		return $this->plugin->is_shop_site ? true : $return_to_cart;
	}

	/**
	 * Optionally auto-redirect shop-site /cart/ visits to main checkout.
	 */
	public function maybe_redirect_to_checkout() {
		if ( ! $this->plugin->is_shop_site ) {
			return;
		}
		if ( ! $this->plugin->setting( 'auto_redirect', false ) ) {
			return;
		}
		if ( is_cart() ) {
			wp_safe_redirect( $this->main_checkout_url() );
			exit;
		}
	}

	/**
	 * Block access to the local /cart/ and /checkout/ pages on shop sites so
	 * shoppers never build a cart that will never be checked out.
	 */
	public function maybe_block_local_cart_pages() {
		if ( ! $this->plugin->is_shop_site ) {
			return;
		}
		if ( ! $this->plugin->setting( 'block_direct_cart', true ) ) {
			return;
		}

		if ( is_cart() || is_checkout() ) {
			wp_safe_redirect( $this->main_checkout_url() );
			exit;
		}
	}

	/**
	 * Main-site checkout URL.
	 *
	 * @return string
	 */
	public function main_checkout_url() {
		$page_id = (int) get_option( 'nsc_checkout_page_id', 0 );
		return (string) ( $page_id ? get_permalink( $page_id ) : home_url( '/checkout/', 'primary' ) );
	}
}