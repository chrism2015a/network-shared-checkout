<?php
/**
 * Shared cart storage & session resolution.
 *
 * The cart lives server-side on the main site in a custom table. The visitor
 * only carries a signed cookie token; multiple devices sharing that cookie see
 * the same cart, which is the whole point of the network-wide checkout.
 *
 * @package NetworkSharedCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cart storage abstraction.
 */
class NSC_Cart_Store {

	const COOKIE_DAYS = 30;

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'nsc_carts';
	}

	/**
	 * Get or create the cart token for the current request.
	 *
	 * Reads the signed cookie. If absent or invalid, generates a new token.
	 *
	 * @return string Cart token (64-char hex).
	 */
	public static function resolve_token() {
		$plugin = NSC_Plugin::instance();
		$name   = $plugin->setting( 'cart_cookie_name', 'nsc_cart' );

		$token = isset( $_COOKIE[ $name ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) ) : '';

		if ( ! self::is_valid_token( $token ) ) {
			$token = self::generate_token();
		}

		return $token;
	}

	/**
	 * Set the cart cookie on the response.
	 *
	 * @param string $token Cart token.
	 */
	public static function set_cookie( $token ) {
		$plugin = NSC_Plugin::instance();
		$name   = $plugin->setting( 'cart_cookie_name', 'nsc_cart' );

		// Domain is set to the registered site address so the cookie is shared
		// across every subdomain / subdirectory in the multisite.
		$domain = preg_replace( '|^https?://|', '', get_option( 'siteurl' ) );
		$domain = preg_replace( '|^www\.|', '', (string) $domain );

		setcookie(
			$name,
			$token,
			array(
				'expires'  => time() + ( self::COOKIE_DAYS * DAY_IN_SECONDS ),
				'path'     => '/',
				'domain'   => $domain,
				'secure'   => is_ssl(),
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Validate token format.
	 *
	 * @param string $token Token.
	 * @return bool
	 */
	public static function is_valid_token( $token ) {
		return is_string( $token ) && '' !== $token && 64 === strlen( $token ) && ctype_xdigit( $token );
	}

	/**
	 * Generate a cryptographically strong token.
	 *
	 * @return string
	 */
	public static function generate_token() {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * Load a cart row.
	 *
	 * @param string $token Cart token.
	 * @return object|null Row object or null.
	 */
	public static function get( $token ) {
		global $wpdb;
		$table = self::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE cart_key = %s", $token ) ); // phpcs:ignore
		return $row;
	}

	/**
	 * Persist cart items.
	 *
	 * @param string $token Cart token.
	 * @param array  $items Cart payload.
	 */
	public static function put( $token, array $items ) {
		global $wpdb;
		$table     = self::table();
		$plugin    = NSC_Plugin::instance();
		$blog_id   = $plugin->current_blog_id;
		$ttl       = (int) $plugin->setting( 'cart_ttl', DAY_IN_SECONDS );
		$now       = current_time( 'mysql', true );
		$expires   = gmdate( 'Y-m-d H:i:s', time() + max( 300, $ttl ) );
		$json      = wp_json_encode( $items );
		$hash      = md5( $json );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (cart_key, blog_id, cart_hash, items, updated_at, expires_at)
				 VALUES (%s, %d, %s, %s, %s, %s)
				 ON DUPLICATE KEY UPDATE
				   blog_id = VALUES(blog_id),
				   cart_hash = VALUES(cart_hash),
				   items = VALUES(items),
				   updated_at = VALUES(updated_at),
				   expires_at = VALUES(expires_at)",
				$token,
				$blog_id,
				$hash,
				$json,
				$now,
				$expires
			)
		);
		// phpcs:enable
	}

	/**
	 * Delete a cart row.
	 *
	 * @param string $token Cart token.
	 */
	public static function delete( $token ) {
		global $wpdb;
		$table = self::table();
		$wpdb->delete( $table, array( 'cart_key' => $token ), array( '%s' ) ); // phpcs:ignore
	}
}

/**
 * Builds and validates the shared cart object from WooCommerce data.
 */
class NSC_Cart {

	/**
	 * The cart token for this request.
	 *
	 * @var string
	 */
	private $token;

	/**
	 * Raw items array: list of arrays with product_id, qty, variation, etc.
	 *
	 * @var array
	 */
	private $items = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->token = NSC_Cart_Store::resolve_token();
		$row         = NSC_Cart_Store::get( $this->token );
		if ( $row ) {
			$decoded = json_decode( (string) $row->items, true );
			if ( is_array( $decoded ) ) {
				$this->items = $decoded;
			}
		}
	}

	/**
	 * Get current token.
	 *
	 * @return string
	 */
	public function get_token() {
		return $this->token;
	}

	/**
	 * Get raw item list.
	 *
	 * @return array
	 */
	public function get_items() {
		return $this->items;
	}

	/**
	 * Whether the cart has anything in it.
	 *
	 * @return bool
	 */
	public function is_empty() {
		return empty( $this->items );
	}

	/**
	 * Add or update a product line.
	 *
	 * @param array $item {
	 *     @type int    $product_id Required.
	 *     @type int    $qty        Quantity, default 1.
	 *     @type array  $variation  Variation ID map (optional).
	 *     @type string $name       Display name snapshot.
	 *     @type float  $price      Unit price snapshot.
	 * }
	 * @return bool True on success.
	 */
	public function add_item( array $item ) {
		$product_id = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
		if ( ! $product_id ) {
			return false;
		}

		$qty = isset( $item['qty'] ) ? absint( $item['qty'] ) : 1;
		if ( $qty < 1 ) {
			$qty = 1;
		}

		// Find existing line with same product + variation signature.
		$sig = $this->item_signature( $item );
		foreach ( $this->items as $i => $existing ) {
			if ( $this->item_signature( $existing ) === $sig ) {
				$this->items[ $i ]['qty'] = max( 1, (int) $this->items[ $i ]['qty'] ) + $qty;
				$this->save();
				return true;
			}
		}

		$this->items[] = array(
			'product_id' => $product_id,
			'qty'        => $qty,
			'variation'  => isset( $item['variation'] ) ? (array) $item['variation'] : array(),
			'name'       => isset( $item['name'] ) ? sanitize_text_field( $item['name'] ) : '',
			'price'      => isset( $item['price'] ) ? (float) $item['price'] : 0,
		);

		$this->save();
		return true;
	}

	/**
	 * Remove a line by index.
	 *
	 * @param int $index Zero-based item index.
	 */
	public function remove_item( $index ) {
		$index = absint( $index );
		if ( isset( $this->items[ $index ] ) ) {
			unset( $this->items[ $index ] );
			$this->items = array_values( $this->items );
			$this->save();
		}
	}

	/**
	 * Update quantity of a line.
	 *
	 * @param int $index Zero-based item index.
	 * @param int $qty   New quantity.
	 */
	public function set_quantity( $index, $qty ) {
		$index = absint( $index );
		$qty   = absint( $qty );
		if ( isset( $this->items[ $index ] ) ) {
			if ( $qty < 1 ) {
				$this->remove_item( $index );
				return;
			}
			$this->items[ $index ]['qty'] = $qty;
			$this->save();
		}
	}

	/**
	 * Clear all items.
	 */
	public function clear() {
		$this->items = array();
		$this->save();
	}

	/**
	 * Persist current items to storage and refresh cookie.
	 */
	public function save() {
		NSC_Cart_Store::put( $this->token, $this->items );
		NSC_Cart_Store::set_cookie( $this->token );
	}

	/**
	 * Signature used to merge duplicate lines.
	 *
	 * @param array $item Item data.
	 * @return string
	 */
	private function item_signature( array $item ) {
		$product_id = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
		$variation  = isset( $item['variation'] ) && is_array( $item['variation'] ) ? $item['variation'] : array();
		ksort( $variation );
		return md5( wp_json_encode( array( $product_id, $variation ) ) );
	}

	/**
	 * Build a WooCommerce WC_Cart from stored items.
	 *
	 * Must be called on the MAIN site where WooCommerce is active and the
	 * product IDs resolve to products there (the catalog is synced by your
	 * publishing workflow). Returns WP_Error if a product is unavailable.
	 *
	 * @param bool $empty_cart Whether to clear the WC cart first.
	 * @return WC_Cart|WP_Error
	 */
	public function to_wc_cart( $empty_cart = true ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return new WP_Error( 'nsc_no_wc', __( 'WooCommerce is not available on the main site.', 'network-shared-checkout' ) );
		}

		if ( $empty_cart ) {
			WC()->cart->empty_cart();
		}

		foreach ( $this->items as $line ) {
			$product_id = isset( $line['product_id'] ) ? absint( $line['product_id'] ) : 0;
			$qty        = isset( $line['qty'] ) ? absint( $line['qty'] ) : 1;
			$variation  = isset( $line['variation'] ) && is_array( $line['variation'] ) ? $line['variation'] : array();

			if ( ! $product_id ) {
				continue;
			}

			$product = wc_get_product( $product_id );
			if ( ! $product || 'publish' !== $product->get_status() ) {
				return new WP_Error(
					'nsc_product_unavailable',
					/* translators: %d: product ID. */
					sprintf( __( 'Product #%d is no longer available.', 'network-shared-checkout' ), $product_id )
				);
			}

			$added = null;
			if ( $product->is_type( 'variation' ) ) {
				$added = WC()->cart->add_to_cart( $product->get_parent_id(), $qty, $product_id, $this->normalize_variation_attributes( $product, $variation ) );
			} elseif ( $product->is_type( 'variable' ) && ! empty( $variation ) ) {
				$child = $this->find_matching_variation( $product, $variation );
				if ( ! $child ) {
					return new WP_Error(
						'nsc_variation_unavailable',
						sprintf(
							/* translators: %s: product name. */
							__( 'The selected variation of "%s" is no longer available.', 'network-shared-checkout' ),
							$product->get_name()
						)
					);
				}
				$added = WC()->cart->add_to_cart( $product->get_parent_id(), $qty, $child->get_id(), $this->normalize_variation_attributes( $child, $variation ) );
			} else {
				$added = WC()->cart->add_to_cart( $product_id, $qty );
			}

			if ( ! $added ) {
				return new WP_Error( 'nsc_could_not_add', sprintf( __( 'Could not add "%s" to the checkout cart.', 'network-shared-checkout' ), $product->get_name() ) );
			}
		}

		WC()->cart->calculate_totals();
		return WC()->cart;
	}

	/**
	 * Normalize variation attribute keys for WC()->cart->add_to_cart().
	 *
	 * @param WC_Product $variation Product object (variation or parent).
	 * @param array      $variation Attribute map from stored item.
	 * @return array
	 */
	private function normalize_variation_attributes( $variation, array $stored ) {
		if ( ! $variation ) {
			return $stored;
		}

		$available = $variation->get_variation_attributes(); // keyed by "attribute_pa_color" etc.
		$out       = array();
		foreach ( $stored as $key => $value ) {
			$attr = sanitize_title( $key );
			if ( isset( $available[ $attr ] ) ) {
				$out[ $attr ] = $value;
				continue;
			}
			// Try pa_ prefix form too.
			$prefixed = 'attribute_' . $attr;
			if ( isset( $available[ $prefixed ] ) ) {
				$out[ $attr ] = $value;
			}
		}
		return $out;
	}

	/**
	 * Find a child variation matching stored attributes.
	 *
	 * @param WC_Product $variation Parent variable product.
	 * @param array      $stored    Attribute map.
	 * @return WC_Product_Variation|null
	 */
	private function find_matching_variation( $product, array $stored ) {
		$children = $product->get_children();
		foreach ( $children as $child_id ) {
			$child = wc_get_product( $child_id );
			if ( ! $child || 'publish' !== $child->get_status() ) {
				continue;
			}
			$attrs = $child->get_variation_attributes();
			$match = true;
			foreach ( $stored as $key => $value ) {
				$attr_key = 'attribute_' . sanitize_title( $key );
				if ( ! isset( $attrs[ $attr_key ] ) || (string) $attrs[ $attr_key ] !== (string) $value ) {
					$match = false;
					break;
				}
			}
			if ( $match ) {
				return $child;
			}
		}
		return null;
	}
}