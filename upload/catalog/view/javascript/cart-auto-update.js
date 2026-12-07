/**
 * Cart page — every change goes over AJAX, nothing reloads.
 *
 * Quantity (input, −/+), removing a product or a gift voucher, and applying or
 * clearing reward points all post to `checkout/cart/*` and the server answers with
 * the freshly rendered cart body (`json.html`), the header cart widget
 * (`json.cart_widget`) and the weight badge value. Swapping those in place is what
 * keeps the line prices, BXGY text, gift rows, totals and the empty state correct
 * without a reload — the markup is single-sourced in Twig
 * (`checkout/partials/cart_body.twig`), never rebuilt here.
 *
 * Contract with the template:
 *   [data-cart-root]            container that receives json.html
 *   [data-cart-error-generic]   localized fallback message for network failures
 *   [data-cart-id]              one product row
 *   [data-cart-quantity]        the quantity input (cart_id as value)
 *   [data-cart-adjust="-1|1"]   stepper buttons
 *   [data-cart-remove]          remove a product (cart_id as value)
 *   [data-voucher-remove]       remove a gift voucher (voucher key as value)
 *   [data-reward-panel]         reward-points block (#reward-input inside)
 *   [data-cart-weight]          weight badge in the hero
 */
(function () {
	'use strict';

	var ROUTES = {
		edit: 'checkout/cart/edit',
		remove: 'checkout/cart/remove',
		reward: 'checkout/cart/reward'
	};

	var queue = {};        // cart_id -> latest quantity the customer asked for
	var inFlight = {};     // cart_id -> true while its request runs

	/* ── Transport ───────────────────────────────────────────── */

	function cartUrl(route) {
		// The storefront prints an absolute <base href>, so a relative path resolves
		// correctly on SEO URLs too (same assumption common/cart.twig already makes).
		return 'index.php?route=' + route;
	}

	function cartRequest(route, payload) {
		var body = new URLSearchParams();

		Object.keys(payload).forEach(function (key) {
			body.append(key, payload[key]);
		});

		body.append('csrf_token', window.dcCsrfToken || '');

		return fetch(cartUrl(route), {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
				'X-Requested-With': 'XMLHttpRequest'
			},
			body: body.toString()
		}).then(function (response) {
			return response.json();
		});
	}

	/* ── Applying the server's answer ────────────────────────── */

	function cartRoot() {
		return document.querySelector('[data-cart-root]');
	}

	function refreshIcons() {
		if (window.lucide && typeof window.lucide.createIcons === 'function') {
			window.lucide.createIcons();
		}
	}

	function updateWeight(weight) {
		var badge = document.querySelector('[data-cart-weight]');

		if (!badge || typeof weight !== 'string') {
			return;
		}

		badge.textContent = weight;

		if (weight) {
			badge.classList.remove('hidden');
		} else {
			badge.classList.add('hidden');
		}
	}

	function errorText(json) {
		if (!json) {
			return '';
		}

		if (typeof json.error_message === 'string' && json.error_message !== '') {
			return json.error_message;
		}

		if (typeof json.error === 'string' && json.error !== '') {
			return json.error;
		}

		// `edit()` keeps its historical `{error: {<cart_id>: "…"}}` map.
		if (json.error && typeof json.error === 'object') {
			var keys = Object.keys(json.error);

			for (var i = 0; i < keys.length; i++) {
				if (typeof json.error[keys[i]] === 'string' && json.error[keys[i]] !== '') {
					return json.error[keys[i]];
				}
			}
		}

		return '';
	}

	function notify(message) {
		if (!message) {
			return;
		}

		if (typeof window.dcShowToast === 'function') {
			window.dcShowToast(message);
			return;
		}

		var root = cartRoot();
		var fallback = root ? root.getAttribute('data-cart-error-generic') : '';

		if (fallback) {
			window.alert(fallback);
		}
	}

	function showGenericError() {
		var root = cartRoot();

		notify(root ? root.getAttribute('data-cart-error-generic') : '');
	}

	function applyCartResponse(json, focusCartId) {
		if (!json) {
			showGenericError();
			return;
		}

		notify(errorText(json));

		if (typeof json.html === 'string') {
			var root = cartRoot();

			if (root) {
				root.innerHTML = json.html;
			}

			updateWeight(json.weight);
			syncSteppers();
			refreshIcons();
		}

		// Badge + drawer in the sticky header: same request, no second round trip.
		if (typeof json.cart_widget === 'string' && typeof window.dcApplyCartWidget === 'function') {
			window.dcApplyCartWidget(json.cart_widget, false);
		}

		restoreFocus(focusCartId);
	}

	function restoreFocus(cartId) {
		if (!cartId) {
			return;
		}

		var input = document.querySelector('[data-cart-quantity="' + cartId + '"]');

		if (!input) {
			return;
		}

		try {
			input.focus({ preventScroll: true });
		} catch (error) {
			input.focus();
		}
	}

	/* ── Row state ───────────────────────────────────────────── */

	function rowFor(cartId) {
		return document.querySelector('[data-cart-id="' + cartId + '"]');
	}

	function setRowLoading(cartId, loading) {
		var row = rowFor(cartId);

		if (!row) {
			return;
		}

		if (loading) {
			row.setAttribute('data-loading', '1');
			row.setAttribute('aria-busy', 'true');
			row.style.opacity = '0.6';
		} else {
			row.removeAttribute('data-loading');
			row.removeAttribute('aria-busy');
			row.style.opacity = '';
		}

		row.querySelectorAll('[data-cart-quantity]').forEach(function (input) {
			input.readOnly = !!loading;
		});

		row.querySelectorAll('[data-cart-adjust], [data-cart-remove]').forEach(function (button) {
			button.disabled = !!loading;
		});

		if (!loading) {
			syncSteppers();
		}
	}

	/**
	 * The «−» button is disabled on the minimum. Scope is always the document: the
	 * cart page has exactly one cart body, and a scope that *is* a row (or a detached
	 * node after a swap) would silently match nothing.
	 */
	function syncSteppers() {
		document.querySelectorAll('[data-cart-id]').forEach(function (row) {
			var input = row.querySelector('[data-cart-quantity]');
			var minus = row.querySelector('[data-cart-adjust="-1"]');

			if (!input || !minus) {
				return;
			}

			var minimum = parseQuantity(input.getAttribute('data-minimum'), 1);

			minus.disabled = parseQuantity(input.value, minimum) <= minimum;
		});
	}

	function setPanelBusy(panel, busy) {
		if (!panel) {
			return;
		}

		panel.style.opacity = busy ? '0.6' : '';

		panel.querySelectorAll('input, button').forEach(function (element) {
			element.disabled = !!busy;
		});
	}

	/* ── Quantity rules (QuantityPolicy's client twin) ───────── */

	function parseQuantity(value, fallback) {
		var parsed = parseFloat(String(value).replace(',', '.').trim());

		if (Number.isNaN(parsed)) {
			return typeof fallback === 'number' ? fallback : 0;
		}

		return Math.round(parsed * 100) / 100;
	}

	function formatQuantity(value) {
		var fixed = (Math.round(value * 100) / 100).toFixed(2);

		return fixed.replace(/\.00$/, '').replace(/(\.\d*[1-9])0$/, '$1');
	}

	function normalizeByStep(rawValue, minimum, step) {
		var safeStep = step > 0 ? step : 1;
		var safeMinimum = minimum > 0 ? minimum : 1;
		var quantity = parseQuantity(rawValue, safeMinimum);

		if (quantity < safeMinimum) {
			quantity = safeMinimum;
		}

		var units = Math.round((quantity * 100) / Math.round(safeStep * 100));
		var snapped = units * safeStep;

		if (snapped < safeMinimum) {
			snapped = safeMinimum;
		}

		return Math.round(snapped * 100) / 100;
	}

	function inputQuantity(input) {
		var minimum = parseQuantity(input.getAttribute('data-minimum'), 1);
		var step = parseQuantity(input.getAttribute('data-step'), 1);

		return {
			minimum: minimum,
			step: step,
			value: normalizeByStep(input.value, minimum, step)
		};
	}

	/* ── Actions ─────────────────────────────────────────────── */

	/**
	 * One request per cart line at a time: a fast «+ + +» keeps only the last
	 * quantity instead of racing three answers into the same DOM.
	 */
	function enqueueQuantity(cartId, quantity) {
		queue[cartId] = quantity;

		if (inFlight[cartId]) {
			return;
		}

		flushQuantity(cartId);
	}

	function flushQuantity(cartId) {
		if (queue[cartId] === undefined) {
			return;
		}

		var quantity = queue[cartId];
		var input = document.querySelector('[data-cart-quantity="' + cartId + '"]');
		// Keyboard-first: the customer keeps typing only if focus was still in the
		// field when the request went out — a click elsewhere must not be stolen.
		var keepFocus = input && document.activeElement === input;

		delete queue[cartId];
		inFlight[cartId] = true;

		setRowLoading(cartId, true);

		cartRequest(ROUTES.edit, { key: cartId, quantity: formatQuantity(quantity) })
			.then(function (json) {
				applyCartResponse(json, keepFocus ? cartId : null);
			})
			.catch(function () {
				showGenericError();
			})
			.then(function () {
				inFlight[cartId] = false;

				if (queue[cartId] !== undefined) {
					flushQuantity(cartId);
				} else {
					setRowLoading(cartId, false);
				}
			});
	}

	function submitInput(input) {
		var state = inputQuantity(input);
		var cartId = input.getAttribute('data-cart-quantity');

		input.value = formatQuantity(state.value);

		if (state.value <= 0) {
			removeItem(cartId);
			return;
		}

		enqueueQuantity(cartId, state.value);
	}

	function adjustQuantity(input, direction) {
		var state = inputQuantity(input);
		var step = state.step > 0 ? state.step : 1;
		var next = normalizeByStep(state.value + (direction < 0 ? -step : step), state.minimum, state.step);

		if (next === state.value) {
			return;
		}

		input.value = formatQuantity(next);

		enqueueQuantity(input.getAttribute('data-cart-quantity'), next);
	}

	function removeItem(cartId) {
		if (inFlight[cartId]) {
			return;
		}

		inFlight[cartId] = true;

		setRowLoading(cartId, true);

		cartRequest(ROUTES.remove, { key: cartId })
			.then(function (json) {
				applyCartResponse(json, null);
			})
			.catch(function () {
				showGenericError();
			})
			.then(function () {
				inFlight[cartId] = false;
				setRowLoading(cartId, false);
			});
	}

	function removeVoucher(voucherKey) {
		cartRequest(ROUTES.remove, { key: voucherKey })
			.then(function (json) {
				applyCartResponse(json, null);
			})
			.catch(function () {
				showGenericError();
			});
	}

	function applyReward(points) {
		var input = document.getElementById('reward-input');
		var requested = points;

		if (requested === undefined) {
			requested = input ? parseInt(input.value, 10) : 0;

			if (Number.isNaN(requested) || requested < 0) {
				requested = 0;
			}
		}

		var panel = input ? input.closest('[data-reward-panel]') : null;

		setPanelBusy(panel, true);

		cartRequest(ROUTES.reward, { reward: String(requested) })
			.then(function (json) {
				applyCartResponse(json, null);
			})
			.catch(function () {
				setPanelBusy(panel, false);
				showGenericError();
			});
	}

	/* ── Event delegation (survives every fragment swap) ─────── */

	document.addEventListener('change', function (event) {
		var input = event.target.closest ? event.target.closest('[data-cart-quantity]') : null;

		if (input) {
			submitInput(input);
		}
	});

	document.addEventListener('click', function (event) {
		var target = event.target;

		if (!target || !target.closest) {
			return;
		}

		var adjust = target.closest('[data-cart-adjust]');

		if (adjust) {
			event.preventDefault();

			var row = adjust.closest('[data-cart-id]');
			var input = row ? row.querySelector('[data-cart-quantity]') : null;

			if (input) {
				adjustQuantity(input, parseInt(adjust.getAttribute('data-cart-adjust'), 10) < 0 ? -1 : 1);
			}

			return;
		}

		var remove = target.closest('[data-cart-remove]');

		if (remove) {
			event.preventDefault();
			removeItem(remove.getAttribute('data-cart-remove'));
			return;
		}

		var voucher = target.closest('[data-voucher-remove]');

		if (voucher) {
			event.preventDefault();
			removeVoucher(voucher.getAttribute('data-voucher-remove'));
			return;
		}

		if (target.closest('#apply-reward')) {
			event.preventDefault();
			applyReward();
			return;
		}

		if (target.closest('#remove-reward')) {
			event.preventDefault();
			applyReward(0);
		}
	});

	document.addEventListener('DOMContentLoaded', function () {
		syncSteppers();
	});

	// Exposed for templates and for the console; the cart no longer needs markup-level
	// handlers, so nothing calls these from an `onclick` attribute.
	window.cartPage = {
		update: function (cartId, quantity) {
			enqueueQuantity(cartId, normalizeByStep(quantity, 1, 1));
		},
		remove: removeItem,
		applyReward: applyReward,
		syncSteppers: syncSteppers
	};
})();
