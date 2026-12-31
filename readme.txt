=== Network Shared Checkout ===
Contributors: chrism2015a
Tags: woocommerce, multisite, network, checkout, cart
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn your WordPress multisite into one storefront: every site keeps its own WooCommerce catalog, but the cart is shared network-wide and checkout always happens on the main site.

== Description ==

Network Shared Checkout lets you run many WooCommerce sites from a single WordPress multisite installation while checking out everyone through one central WooCommerce store — your main site.

= How it works =

* Each site in the network keeps its own products, pages and branding (its own catalog).
* When a shopper adds a product on any site, the item is stored in a **shared cart** that lives server-side on the main site.
* A domain-wide cookie carries only an anonymous cart token, so the same cart follows the shopper across every site in the network (and across devices that share it).
* Checkout, payment gateways, taxes, emails and orders are all handled by the **main site's WooCommerce installation** — the standard, familiar WooCommerce checkout.
* Orders are stamped with the site they originated from, so you always know which storefront drove the sale.

= Features =

* Shared, network-wide cart stored in a custom table on the main site.
* Works with simple and variable products (variations are matched at checkout).
* Main-site checkout page created automatically on activation.
* Optional: block the per-site cart/checkout pages so shoppers can never get stranded on a local cart.
* Optional: auto-redirect to the main checkout.
* Shortcodes for checkout buttons and a live mini cart: `[nsc_checkout_button]`, `[nsc_mini_cart]`.
* JS-free fallback for classic add-to-cart form posts.
* Orders tagged with source site meta (`_nsc_source_blog_id`, `_nsc_source_site_name`) shown on the admin order screen.
* Network settings page: cookie name, cart lifetime, redirect behaviour, button label.
* Hourly cleanup of expired carts.

= Requirements =

* WordPress multisite (network activated).
* WooCommerce installed and activated **on the main site**.
* Product IDs must exist on the main site for checkout to work. If you manage catalogs per site, sync/import the products to the main site (e.g. via a publishing workflow, WP All Import, or a product-sync plugin). The plugin validates product availability at checkout and shows a friendly error if something is missing.

== Installation ==

1. Upload the `network-shared-checkout` folder to `/wp-content/plugins/` (or upload the zip via Plugins → Add New).
2. Network activate the plugin in **Plugins → Network Admin**.
3. Make sure WooCommerce is active on the main site.
4. Configure **Network Admin → Settings → Shared Checkout**.
5. Add `[nsc_checkout_button]` or `[nsc_mini_cart]` to any site's pages as desired.

== Frequently Asked Questions ==

= Do the satellite sites need WooCommerce? =

No. Only the main site needs WooCommerce. Satellite sites just need this plugin (network-activated) to intercept add-to-cart actions and route them to the shared cart. If WooCommerce is also active on a satellite site, the plugin still routes everything through the shared cart.

= Where are orders stored? =

Orders are normal WooCommerce orders on the main site. Each order gets meta recording the originating site.

= What about products that only exist on a satellite site? =

The shared cart stores product IDs. For checkout to succeed the product must exist (and be published) on the main site. Keep your catalogs in sync by importing satellite products into the main site's WooCommerce.

= Can shoppers check out on a satellite site? =

By default the plugin blocks the satellite cart/checkout pages and redirects to the main checkout. You can change this on the settings page.

== Changelog ==

= 1.0.0 =
* Initial release.
* Shared network-wide cart with server-side storage and domain-wide token cookie.
* Main-site WooCommerce checkout with automatic cart hydration.
* Source-site attribution on orders.
* Network settings page, shortcodes, mini cart, and expired-cart cleanup.