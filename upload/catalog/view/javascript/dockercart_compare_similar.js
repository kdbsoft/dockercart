/**
 * "Compare with similar products" block — client behaviour.
 *
 * Two jobs only:
 *  - reveal the differences that did not fit into the first N rows;
 *  - replace the session compare list with the table's columns (viewed product
 *    first) and open the comparison page, so both show the same set.
 *
 * No framework, no jQuery, no network work on load — the rows are already in
 * the DOM (the worker prebuilt and ordered them server-side).
 *
 * Everything is delegated from `document` on purpose. The options matrix
 * re-renders the whole block when a variant changes a compared specification
 * (`product/product/compareBlock`), and two quick option changes can land two
 * of those swaps on top of each other. Per-element listeners then either die
 * with the replaced node or — worse — end up bound twice to the new one, and a
 * click flips the state twice so the toggle looks dead. A single delegated
 * listener cannot be lost or duplicated, and every handler reads the current
 * DOM instead of a list captured at bind time.
 */
(function () {
	'use strict';

	function block() {
		return document.getElementById('dc-compare');
	}

	var EXPANDED_ATTR = 'data-compare-expanded';

	function isExpanded(element) {
		return !!element && element.getAttribute(EXPANDED_ATTR) === '1';
	}

	function visibleCount(element) {
		return parseInt(element.getAttribute('data-compare-visible'), 10) || 0;
	}

	function syncToggle(element, show) {
		if (!element) {
			return;
		}

		element.setAttribute('aria-expanded', show ? 'true' : 'false');

		var label = element.querySelector('[data-dc-compare-toggle-text]');

		if (label) {
			label.textContent = show
				? label.getAttribute('data-hide-text')
				: label.getAttribute('data-show-text');
		}

		// Lucide replaces the placeholder <i> with an <svg> and keeps data
		// attributes; the tag fallback covers a block rendered before the icon
		// library ran.
		var icon = element.querySelector('[data-dc-compare-toggle-icon]') || element.querySelector('svg');

		if (icon) {
			icon.style.transform = show ? 'rotate(180deg)' : '';
			icon.style.transition = 'transform .2s ease';
		}
	}

	/**
	 * Apply the collapsed/expanded state to the block that is in the DOM now.
	 *
	 * @param {string} state '1' expanded, anything else collapsed
	 */
	function render(state) {
		var root = block();

		if (!root) {
			return;
		}

		var show = state === '1';
		var visible = visibleCount(root);
		var rows = root.querySelectorAll('[data-dc-compare-row]');

		for (var i = 0; i < rows.length; i++) {
			if (i >= visible) {
				rows[i].classList.toggle('hidden', !show);
			}
		}

		root.setAttribute(EXPANDED_ATTR, show ? '1' : '0');

		syncToggle(document.getElementById('dc-compare-toggle'), show);
	}

	// Re-entrant by contract (the product page calls it after a swap), but it no
	// longer binds anything: it only re-applies the state the block already
	// carries, so calling it twice cannot double a click handler.
	window.dcInitCompareSimilar = function () {
		var root = block();

		if (root) {
			render(root.getAttribute(EXPANDED_ATTR));
		}
	};

	// ── Toggle + CTA, delegated ──────────────────────────────────
	document.addEventListener('click', function (event) {
		var toggle = event.target.closest && event.target.closest('#dc-compare-toggle');

		if (toggle) {
			var root = toggle.closest('#dc-compare') || block();
			var next = !isExpanded(root);

			render(next ? '1' : '0');

			document.dispatchEvent(new CustomEvent('dc:compare_toggle', { detail: { expanded: next } }));
		}

		var cta = event.target.closest && event.target.closest('[data-dc-compare-cta]');

		if (!cta) {
			return;
		}

		// The viewed product's CTA jumps to the buy box on this page. The href
		// already points at '<product url>#product' (a bare fragment would resolve
		// against <base href> and open the home page), so without JS it still
		// lands in the right place — with JS we scroll instead of reloading.
		var target = cta.getAttribute('data-dc-scroll-to');
		var element = target ? document.querySelector(target) : null;

		if (element) {
			event.preventDefault();
			element.scrollIntoView({
				behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
				block: 'start'
			});

			if (window.history && window.history.replaceState) {
				window.history.replaceState(null, '', cta.getAttribute('href'));
			}
		}

		document.dispatchEvent(new CustomEvent('dc:compare_cta', {
			detail: { target: cta.getAttribute('data-dc-compare-cta') }
		}));
	});

	// ── "Compare all" ────────────────────────────────────────────
	//
	// One request that *replaces* the session comparison list with the table's
	// columns (viewed product first). Adding them one by one used to hit the
	// 4-item "add" limit, which evicts the oldest entry — the viewed product
	// disappeared from the comparison page and the block looked broken.
	document.addEventListener('click', function (event) {
		var all = event.target.closest && event.target.closest('#dc-compare-all');

		if (!all || all.disabled) {
			return;
		}

		// Read at click time: a variant swap rewrites the first key.
		var ids = (all.getAttribute('data-compare-ids') || '').split(',').filter(Boolean);

		if (!ids.length) {
			return;
		}

		var csrf = window.dcCsrfToken || '';
		var replaceUrl = all.getAttribute('data-compare-all-url') || 'index.php?route=product/compare/replace';
		var pageUrl = all.getAttribute('data-compare-page-url') || 'index.php?route=product/compare';
		var original = all.innerHTML;

		all.disabled = true;

		var body = ids.map(function (productId) {
			return 'product_ids[]=' + encodeURIComponent(productId);
		}).join('&');

		fetch(replaceUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
				'X-Requested-With': 'XMLHttpRequest'
			},
			body: body + '&csrf_token=' + encodeURIComponent(csrf)
		}).then(function (response) {
			return response.json();
		}).then(function (json) {
			if (json && json.success) {
				window.location.href = pageUrl;

				return;
			}

			all.disabled = false;
			all.innerHTML = original;

			if (json && json.error) {
				// Same feedback channel as the rest of the storefront: a toast when
				// the theme provides one, never a blocking browser dialog.
				if (typeof window.dcShowToast === 'function') {
					window.dcShowToast(json.error);
				}
			}
		}).catch(function () {
			all.disabled = false;
			all.innerHTML = original;
		});
	});

	// ── Analytics hook ───────────────────────────────────────────
	var root = block();

	if (root) {
		document.dispatchEvent(new CustomEvent('dc:compare_view', {
			detail: {
				columns: root.querySelectorAll('thead [data-product-id]').length,
				rows: root.querySelectorAll('[data-dc-compare-row]').length,
				visible: visibleCount(root)
			}
		}));
	}

	window.dcInitCompareSimilar();
})();
