/**
 * Network Shared Checkout — storefront helper.
 *
 * Wires up [nsc_checkout_button] and [nsc_mini_cart] on shop sites, and
 * intercepts standard WooCommerce "add to cart" clicks so the item lands in
 * the network-wide cart instead of a per-site cart.
 */
(function () {
	'use strict';

	if (typeof window.nscSettings === 'undefined') {
		return;
	}

	var settings = window.nscSettings;

	function api(path, options) {
		options = options || {};
		options.credentials = 'same-origin';
		if (options.body && typeof options.body !== 'string') {
			options.headers = Object.assign({ 'Content-Type': 'application/json' }, options.headers || {});
			options.body = JSON.stringify(options.body);
		}
		return fetch(settings.restUrl + path, options).then(function (r) {
			if (!r.ok) {
				throw new Error('NSC API error ' + r.status);
			}
			return r.json();
		});
	}

	function refreshCount() {
		api('/cart')
			.then(function (data) {
				var count = data.count || 0;
				document.querySelectorAll('.nsc-cart-count').forEach(function (el) {
					el.textContent = count;
					el.style.display = count > 0 ? '' : 'none';
				});
				renderMiniCart(data);
			})
			.catch(function () {});
	}

	function renderMiniCart(data) {
		var wrap = document.querySelector('[data-nsc-mini-cart]');
		if (!wrap) {
			return;
		}
		var list = wrap.querySelector('.nsc-mini-cart__items');
		var loading = wrap.querySelector('.nsc-mini-cart__loading');
		if (loading) {
			loading.style.display = 'none';
		}
		if (!list) {
			return;
		}

		list.innerHTML = '';
		if (!data.items || !data.items.length) {
			var empty = document.createElement('li');
			empty.className = 'nsc-mini-cart__empty';
			empty.textContent = 'Your cart is empty.';
			list.appendChild(empty);
			return;
		}

		data.items.forEach(function (item) {
			var li = document.createElement('li');
			li.className = 'nsc-mini-cart__item' + (item.available ? '' : ' nsc-mini-cart__item--unavailable');

			var name = document.createElement(item.url ? 'a' : 'span');
			name.textContent = item.name;
			if (item.url) {
				name.href = item.url;
			}

			var qty = document.createElement('span');
			qty.className = 'nsc-mini-cart__qty';
			qty.textContent = '× ' + item.qty;

			var remove = document.createElement('button');
			remove.type = 'button';
			remove.className = 'nsc-mini-cart__remove';
			remove.setAttribute('aria-label', 'Remove ' + item.name);
			remove.textContent = '×';
			remove.addEventListener('click', function () {
				api('/cart/remove', {
					method: 'POST',
					body: { item_id: item.item_id }
				}).then(refreshCount);
			});

			li.appendChild(name);
			li.appendChild(qty);
			li.appendChild(remove);
			list.appendChild(li);
		});
	}

	function interceptAddToCartForms() {
		document.addEventListener('click', function (e) {
			var btn = e.target.closest('.add_to_cart_button');
			if (!btn || btn.classList.contains('ajax_add_to_cart') || !btn.href) {
				return;
			}

			// Let WooCommerce's own AJAX handler run when available; otherwise
			// fall back to our REST endpoint so non-Woo themes still work.
			if (window.jQuery && jQuery.fn.woocommerce) {
				return;
			}

			e.preventDefault();
			var url = new URL(btn.href, window.location.origin);
			var productId = url.searchParams.get('add_to_cart');
			var qty = url.searchParams.get('product_qty') || 1;

			api('/cart/add', {
				method: 'POST',
				body: { product_id: parseInt(productId, 10), qty: parseInt(qty, 10) }
			})
				.then(function () {
					refreshCount();
					if (settings.autoRedirect) {
						window.location.href = settings.checkoutUrl;
					}
				})
				.catch(function () {
					window.location.href = btn.href;
				});
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		refreshCount();
		interceptAddToCartForms();
	});

	window.NSC = {
		refresh: refreshCount,
		addToCart: function (productId, qty) {
			return api('/cart/add', {
				method: 'POST',
				body: { product_id: productId, qty: qty || 1 }
			}).then(refreshCount);
		}
	};
})();