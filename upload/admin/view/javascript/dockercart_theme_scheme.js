(function () {
	'use strict';

	var params = new URLSearchParams(window.location.search);
	var key = 'dc.themeScheme.scroll:' + window.location.pathname + ':' + (params.get('route') || '') + ':' + (params.get('store_id') || '0');

	try {
		var raw = window.sessionStorage.getItem(key);

		if (raw !== null) {
			window.sessionStorage.removeItem(key);

			var saved = JSON.parse(raw);

			if (saved && typeof saved.y === 'number' && typeof saved.t === 'number' && (Date.now() - saved.t) < 120000) {
				var y = Math.max(0, saved.y);
				var restore = function () {
					window.scrollTo(0, y);
				};

				if (document.readyState === 'loading') {
					document.addEventListener('DOMContentLoaded', restore, { once: true });
				} else {
					restore();
				}

				window.addEventListener('load', restore, { once: true });
				window.requestAnimationFrame(restore);
			}
		}
	} catch (e) {
		/* sessionStorage/JSON unavailable — leave normal browser scroll behaviour */
	}

	document.addEventListener('submit', function (event) {
		var form = event.target;

		if (!form || !form.closest || !form.closest('.dc-theme-scheme, .theme-scheme-preview')) {
			return;
		}

		try {
			window.sessionStorage.setItem(key, JSON.stringify({
				y: window.scrollY || window.pageYOffset || 0,
				t: Date.now()
			}));
		} catch (e) {
			/* ignore storage failures */
		}
	}, true);
})();
