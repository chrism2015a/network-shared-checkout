<?php
/**
 * Plugin Name:       Network Shared Checkout
 * Plugin URI:        https://github.com/chrism2015a/network-shared-checkout
 * Description:       Turns a WordPress multisite into a single WooCommerce storefront: each site keeps its own catalog, but the shared cart lives on the main site and every checkout is completed there.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            chrism2015a
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       network-shared-checkout
 * Network:           true
 *
 * @package NetworkSharedCheckout
 */

defined( 'ABSPATH' ) || exit;

define( 'NSC_VERSION', '1.0.0' );
define( 'NSC_MIN_WC_VERSION', '6.0' );
define( 'NSC_PLUGIN_FILE', __FILE__ );
define( 'NSC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'NSC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once NSC_PLUGIN_DIR . 'includes/class-nsc.php';
require_once NSC_PLUGIN_DIR . 'includes/class-nsc-cart.php';
require_once NSC_PLUGIN_DIR . 'includes/class-nsc-api.php';
require_once NSC_PLUGIN_DIR . 'includes/class-nsc-shop.php';
require_once NSC_PLUGIN_DIR . 'includes/class-nsc-checkout.php';
require_once NSC_PLUGIN_DIR . 'includes/class-nsc-admin.php';

add_action( 'plugins_loaded', array( 'NSC_Plugin', 'instance' ) );

register_activation_hook( __FILE__, array( 'NSC_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'NSC_Install', 'deactivate' ) );