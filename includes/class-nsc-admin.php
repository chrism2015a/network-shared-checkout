<?php
/**
 * Network admin settings page (main site).
 *
 * @package NetworkSharedCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class NSC_Admin {

	/**
	 * Plugin instance.
	 *
	 * @var NSC_Plugin
	 */
	private $plugin;

	/**
	 * Option name.
	 */
	const OPTION = 'nsc_settings';

	/**
	 * Singleton.
	 *
	 * @param NSC_Plugin|null $plugin Plugin instance.
	 * @return NSC_Admin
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

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_notices', array( $this, 'maybe_show_activation_notice' ) );
	}

	/**
	 * Add the settings page under Network Admin.
	 */
	public function register_menu() {
		if ( ! is_multisite() || ! current_user_can( 'manage_network_options' ) ) {
			return;
		}

		add_submenu_page(
			'settings.php',
			__( 'Network Shared Checkout', 'network-shared-checkout' ),
			__( 'Shared Checkout', 'network-shared-checkout' ),
			'manage_network_options',
			'nsc-settings',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register the setting for the Settings API.
	 */
	public function register_settings() {
		register_setting(
			'nsc_settings_group',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Sanitize submitted settings.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public function sanitize( $input ) {
		$clean = array();

		$clean['cart_cookie_name']  = isset( $input['cart_cookie_name'] )
			? sanitize_key( $input['cart_cookie_name'] )
			: 'nsc_cart';

		$clean['cart_ttl'] = isset( $input['cart_ttl'] ) ? absint( $input['cart_ttl'] ) : DAY_IN_SECONDS;
		if ( $clean['cart_ttl'] < 300 ) {
			$clean['cart_ttl'] = 300;
		}

		$clean['auto_redirect']     = ! empty( $input['auto_redirect'] );
		$clean['block_direct_cart'] = ! empty( $input['block_direct_cart'] );
		$clean['button_label']      = isset( $input['button_label'] )
			? sanitize_text_field( $input['button_label'] )
			: __( 'Checkout', 'network-shared-checkout' );

		return $clean;
	}

	/**
	 * Render the settings page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_network_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'network-shared-checkout' ) );
		}

		$settings = get_option( self::OPTION, array() );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Network Shared Checkout', 'network-shared-checkout' ); ?></h1>
			<p>
				<?php esc_html_e( 'Each site in the network keeps its own WooCommerce catalog. Shoppers add products on any site, and the cart is stored once, network-wide. Checkout always happens on the main site.', 'network-shared-checkout' ); ?>
			</p>

			<form method="post" action="options.php">
				<?php
				settings_fields( 'nsc_settings_group' );
				?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="nsc_cookie_name"><?php esc_html_e( 'Cart cookie name', 'network-shared-checkout' ); ?></label></th>
						<td>
							<input type="text" id="nsc_cookie_name" name="<?php echo esc_attr( self::OPTION ); ?>[cart_cookie_name]" value="<?php echo esc_attr( $settings['cart_cookie_name'] ?? 'nsc_cart' ); ?>" class="regular-text" />
							<p class="description"><?php esc_html_e( 'The cookie that carries the shared cart token across all sites. Change only if it collides with another cookie.', 'network-shared-checkout' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="nsc_ttl"><?php esc_html_e( 'Cart lifetime (seconds)', 'network-shared-checkout' ); ?></label></th>
						<td>
							<input type="number" id="nsc_ttl" name="<?php echo esc_attr( self::OPTION ); ?>[cart_ttl]" value="<?php echo esc_attr( $settings['cart_ttl'] ?? DAY_IN_SECONDS ); ?>" min="300" step="300" class="small-text" />
							<p class="description"><?php esc_html_e( 'How long an abandoned shared cart is kept before cleanup. Default: 86400 (24 hours).', 'network-shared-checkout' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Checkout behaviour', 'network-shared-checkout' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[auto_redirect]" value="1" <?php checked( ! empty( $settings['auto_redirect'] ) ); ?> />
								<?php esc_html_e( 'Auto-redirect: when a shopper opens the main site, send them to the main-site checkout if their shared cart is not empty.', 'network-shared-checkout' ); ?>
							</label>
							<br />
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[block_direct_cart]" value="1" <?php checked( ! empty( $settings['block_direct_cart'] ) ); ?> />
								<?php esc_html_e( 'Block local cart/checkout pages on shop sites and redirect to the main checkout instead.', 'network-shared-checkout' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="nsc_button_label"><?php esc_html_e( 'Checkout button label', 'network-shared-checkout' ); ?></label></th>
						<td>
							<input type="text" id="nsc_button_label" name="<?php echo esc_attr( self::OPTION ); ?>[button_label]" value="<?php echo esc_attr( $settings['button_label'] ?? __( 'Checkout', 'network-shared-checkout' ) ); ?>" class="regular-text" />
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Save settings', 'network-shared-checkout' ) ); ?>
			</form>

			<hr />

			<h2><?php esc_html_e( 'Shortcodes', 'network-shared-checkout' ); ?></h2>
			<ul>
				<li><code>[nsc_checkout_button label="Checkout"]</code> — <?php esc_html_e( 'a button linking to the main-site checkout with a live item count.', 'network-shared-checkout' ); ?></li>
				<li><code>[nsc_mini_cart]</code> — <?php esc_html_e( 'a mini cart widget fed by the shared cart.', 'network-shared-checkout' ); ?></li>
			</ul>

			<h2><?php esc_html_e( 'Checkout page', 'network-shared-checkout' ); ?></h2>
			<p>
				<?php
				$page_id = (int) get_option( 'nsc_checkout_page_id', 0 );
				if ( $page_id ) {
					printf(
						/* translators: %s: checkout page URL. */
						esc_html__( 'Current checkout page: %s', 'network-shared-checkout' ),
						'<a href="' . esc_url( get_permalink( $page_id ) ) . '" target="_blank">' . esc_html( get_the_title( $page_id ) ) . '</a>'
					);
				} else {
					esc_html_e( 'No checkout page found. Deactivate and reactivate the plugin to create one.', 'network-shared-checkout' );
				}
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Show a notice after network activation.
	 */
	public function maybe_show_activation_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		if ( ! get_transient( 'nsc_admin_notice_wc_missing' ) ) {
			return;
		}
		delete_transient( 'nsc_admin_notice_wc_missing' );
		printf(
			'<div class="notice notice-error"><p><strong>%s</strong> %s</p></div>',
			esc_html__( 'Network Shared Checkout:', 'network-shared-checkout' ),
			esc_html__( 'WooCommerce is not active on the main site. Activate WooCommerce there, then reactivate this plugin.', 'network-shared-checkout' )
		);
	}
}