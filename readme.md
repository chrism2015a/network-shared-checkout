# Network Shared Checkout

Turn a WordPress multisite into **one storefront**: each site keeps its own WooCommerce catalog, but the cart is shared network-wide and every checkout happens on the main site's WooCommerce installation.

## Why?

Running separate WooCommerce sites per brand/product line on one multisite usually means separate carts, separate checkouts and duplicated order management. This plugin keeps the catalogs separate (each site manages its own products and pages) while:

- storing **one shared cart** server-side on the main site,
- carrying it across sites with a domain-wide anonymous token cookie,
- completing **all checkouts, payments and orders on the main site**,
- tagging each order with the satellite site it came from.

## Requirements

- WordPress 6.0+ in a multisite network
- PHP 7.4+
- WooCommerce 6.0+ **active on the main site**
- Product IDs available on the main site (sync your satellite catalogs to the main site — see FAQ below)

## Installation

1. Upload the `network-shared-checkout` folder to `wp-content/plugins/`, or upload the release zip via **Plugins → Add New**.
2. **Network activate** the plugin (Plugins → Network Admin → Plugins).
3. Ensure WooCommerce is active on the main site.
4. Go to **Network Admin → Settings → Shared Checkout** to configure options.

On activation the plugin:

- creates the `wp_nsc_carts` table (shared cart storage),
- creates a "Checkout" page on the main site,
- schedules an hourly cleanup of expired carts.

## Usage

### Shortcodes (any site)

| Shortcode | Purpose |
| --- | --- |
| `[nsc_checkout_button label="Checkout"]` | Button linking to the main-site checkout with a live item count badge. |
| `[nsc_mini_cart]` | Live mini cart fed by the shared cart, with remove buttons and a "View & checkout" link. |

### JavaScript API

```js
window.NSC.refresh();                    // re-sync the cart badge
window.NSC.addToCart(productId, 1);      // add to the shared cart
```

### REST endpoints

All routes live under `wp-json/nsc/v1/`:

| Route | Method | Purpose |
| --- | --- | --- |
| `/cart` | GET | Current shared cart (items, count, checkout URL). |
| `/cart/add` | POST | Add `{product_id, qty, variation}` to the shared cart. |
| `/cart/update` | POST | Set quantity `{item_id, qty}`. |
| `/cart/remove` | POST | Remove line `{item_id}`. |
| `/cart/clear` | POST | Empty the shared cart. |
| `/checkout/url` | GET | Main-site checkout URL. |

## Settings

**Network Admin → Settings → Shared Checkout**

- **Cart cookie name** — cookie carrying the shared cart token (default `nsc_cart`).
- **Cart lifetime** — seconds an abandoned cart is kept before cleanup (default 86400).
- **Auto-redirect** — send shoppers to the main checkout when their shared cart is non-empty.
- **Block local cart/checkout pages** — satellite `/cart/` and `/checkout/` visits redirect to the main checkout (recommended).
- **Checkout button label**.

## How checkout works

1. Shopper adds a product on any satellite site → item is written to the shared cart (server-side, keyed by an anonymous token cookie scoped to the network domain).
2. Shopper clicks checkout → lands on the main site's checkout page.
3. On load, the main site hydrates its WooCommerce cart from the shared cart (simple + variable products; unavailable products raise a friendly error and the line is dropped).
4. The shopper checks out with the main site's payment gateways, taxes and shipping like any normal WooCommerce order.
5. The order is stamped with `_nsc_source_blog_id`, `_nsc_source_site_name`, `_nsc_source_site_url` meta and shown on the admin order screen.

## FAQ

**Do satellite sites need WooCommerce?**
No. Only the main site needs it. Satellite sites need this plugin (network-activated) to route add-to-cart actions to the shared cart.

**Where do orders live?**
As normal WooCommerce orders on the main site, with source-site attribution meta.

**Products only exist on a satellite site?**
The shared cart stores product IDs, so products must exist and be published on the main site. Keep catalogs in sync by importing satellite products into the main WooCommerce (e.g. WP All Import, a product-sync plugin, or a shared product workflow).

**Subdomain vs subdirectory multisite?**
Both work. The cookie domain is derived from the network's site URL, so it covers all subdomains/subdirectories of the install.

## Versioning

This project follows `MAJOR.MINOR.PATCH`:

- `x.x.1` — bug fixes and minor changes
- `x.1.x` — new features
- `1.x.x` — breaking changes

The version is kept in sync in the plugin header (`network-shared-checkout.php`), the `NSC_VERSION` constant, and `readme.txt` (Stable tag + changelog). Each release is published to GitHub Releases with an installable zip.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).