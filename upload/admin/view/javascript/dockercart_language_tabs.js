/**
 * Opt-in admin language tabs.
 *
 * Ordinary admin forms keep their stacked inline language panes. Complex forms
 * that genuinely need one language visible at a time opt into this component:
 *
 *   <ul class="dc-lang-tabs" role="tablist" data-lang-tabs-group="product"> … </ul>
 *   <div class="tab-content dc-lang-tabs__panes">
 *     <div class="tab-pane dc-lang-tabs__pane" role="tabpanel" data-language="1"> … </div>
 *   </div>
 *
 * The component only toggles `.active` and `aria-selected`; it never disables
 * inputs, so every language value stays in the form and reaches POST. All tab
 * strips sharing a `data-lang-tabs-group` switch together, and the operator's
 * choice is remembered for the browser session under
 * `dc_admin_lang_tabs:<group>`.
 *
 * Public API:
 *   window.DockercartLanguageTabs.init(root)
 *   window.DockercartLanguageTabs.activate(group, languageId)
 *
 * Activation dispatches `dc:lang-tab-change` on `document` with
 * `{ group, languageId }` in `event.detail`.
 */
(function () {
	'use strict';

	var STORAGE_PREFIX = 'dc_admin_lang_tabs:';
	var DEFAULT_GROUP = 'default';
	var EVENT_NAME = 'dc:lang-tab-change';
	var eventsBound = false;

	function toArray(list) {
		return Array.prototype.slice.call(list || []);
	}

	function normalizeGroup(group) {
		if (group === null || typeof group === 'undefined') {
			return DEFAULT_GROUP;
		}

		group = String(group).replace(/^\s+|\s+$/g, '');

		return group === '' ? DEFAULT_GROUP : group;
	}

	function groupOf(list) {
		return normalizeGroup(list.getAttribute('data-lang-tabs-group'));
	}

	function tabLists(scope) {
		var root = scope || document;
		var lists = [];

		if (root.nodeType === 1 && root.matches && root.matches('.dc-lang-tabs')) {
			lists.push(root);
		}

		if (root.querySelectorAll) {
			toArray(root.querySelectorAll('.dc-lang-tabs')).forEach(function (list) {
				if (lists.indexOf(list) === -1) {
					lists.push(list);
				}
			});
		}

		return lists;
	}

	function linksOf(list) {
		var links = [];

		toArray(list.querySelectorAll('.dc-lang-tabs__link')).forEach(function (link) {
			if (link.closest && link.closest('.dc-lang-tabs') === list) {
				links.push(link);
			}
		});

		return links;
	}

	function linkByLanguage(list, languageId) {
		var links = linksOf(list);

		for (var i = 0; i < links.length; i++) {
			if (links[i].getAttribute('data-language') === languageId) {
				return links[i];
			}
		}

		return null;
	}

	function itemOf(link) {
		if (link.closest) {
			return link.closest('.dc-lang-tabs__item') || link.closest('li');
		}

		return link.parentElement || link.parentNode;
	}

	function paneIdOf(link) {
		var target = link.getAttribute('data-lang-tabs-target');

		if (target) {
			target = target.replace(/^\s+|\s+$/g, '');

			if (target.charAt(0) === '#') {
				return target.slice(1);
			}

			if (/^[A-Za-z0-9_-]+$/.test(target)) {
				return target;
			}
		}

		var controls = link.getAttribute('aria-controls');

		if (controls) {
			return controls.replace(/^\s+|\s+$/g, '');
		}

		var href = link.getAttribute('href') || '';

		return href.charAt(0) === '#' ? href.slice(1) : '';
	}

	function paneOf(link) {
		var id = paneIdOf(link);

		if (!id) {
			return null;
		}

		return (link.ownerDocument || document).getElementById(id);
	}

	function activateLink(list, link) {
		var links = linksOf(list);
		var targetPane = paneOf(link);
		var changed = false;

		links.forEach(function (candidate) {
			var isActive = candidate === link;
			var item = itemOf(candidate);
			var linkActive = candidate.classList.contains('active');
			var itemActive = item ? item.classList.contains('active') : false;

			if (isActive) {
				if (!linkActive || (item && !itemActive)) {
					changed = true;
				}
				if (item) {
					item.classList.add('active');
				}
				candidate.classList.add('active');
				candidate.setAttribute('aria-selected', 'true');
			} else {
				if (linkActive || (item && itemActive)) {
					changed = true;
				}
				if (item) {
					item.classList.remove('active');
				}
				candidate.classList.remove('active');
				candidate.setAttribute('aria-selected', 'false');
			}
		});

		links.forEach(function (candidate) {
			var pane = paneOf(candidate);

			if (!pane) {
				return;
			}

			if (candidate === link) {
				if (!pane.classList.contains('active')) {
					changed = true;
				}
				pane.classList.add('active');
			} else if (pane !== targetPane) {
				if (pane.classList.contains('active')) {
					changed = true;
				}
				pane.classList.remove('active');
			}
		});

		if (targetPane && !targetPane.classList.contains('active')) {
			targetPane.classList.add('active');
			changed = true;
		}

		return changed;
	}

	function listsForGroup(group, scope) {
		var found = [];
		var add = function (list) {
			if (found.indexOf(list) === -1 && groupOf(list) === group) {
				found.push(list);
			}
		};

		tabLists(document).forEach(add);

		if (scope && scope !== document) {
			tabLists(scope).forEach(add);
		}

		return found;
	}

	function applyLanguage(group, languageId, scope) {
		group = normalizeGroup(group);
		languageId = String(languageId);

		var changed = false;

		listsForGroup(group, scope).forEach(function (list) {
			var link = linkByLanguage(list, languageId);

			if (!link) {
				return;
			}

			if (activateLink(list, link)) {
				changed = true;
			}
		});

		return changed;
	}

	function readPreference(group) {
		try {
			return window.sessionStorage.getItem(STORAGE_PREFIX + group);
		} catch (error) {
			return null;
		}
	}

	function savePreference(group, languageId) {
		try {
			window.sessionStorage.setItem(STORAGE_PREFIX + group, String(languageId));
		} catch (error) {
			// sessionStorage may be blocked in hardened contexts; keep the page selection only
		}
	}

	function emitChange(group, languageId) {
		var detail = {group: group, languageId: languageId};
		var event = null;

		if (typeof window.CustomEvent === 'function') {
			event = new window.CustomEvent(EVENT_NAME, {detail: detail, bubbles: true});
		} else if (document.createEvent) {
			event = document.createEvent('CustomEvent');
			event.initCustomEvent(EVENT_NAME, true, false, detail);
		}

		if (event) {
			document.dispatchEvent(event);
		}
	}

	function activate(group, languageId) {
		group = normalizeGroup(group);

		if (languageId === null || typeof languageId === 'undefined' || languageId === '') {
			return false;
		}

		languageId = String(languageId);

		var changed = applyLanguage(group, languageId, null);

		if (changed) {
			savePreference(group, languageId);
			emitChange(group, languageId);
		}

		return changed;
	}

	function closestFromEvent(event, selector) {
		var target = event.target;

		if (!target) {
			return null;
		}

		if (target.nodeType !== 1) {
			target = target.parentElement;
		}

		if (!target || !target.closest) {
			return null;
		}

		return target.closest(selector);
	}

	function activateFromLink(link) {
		var list = link.closest ? link.closest('.dc-lang-tabs') : null;

		if (!list) {
			return false;
		}

		var languageId = link.getAttribute('data-language');

		if (languageId === null || languageId === '') {
			return activateLink(list, link);
		}

		return activate(groupOf(list), languageId);
	}

	function handleClick(event) {
		if (event.defaultPrevented || (typeof event.button === 'number' && event.button !== 0) || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
			return;
		}

		var link = closestFromEvent(event, '.dc-lang-tabs__link');

		if (!link || !link.closest('.dc-lang-tabs')) {
			return;
		}

		event.preventDefault();
		activateFromLink(link);
	}

	function handleKeydown(event) {
		var link = closestFromEvent(event, '.dc-lang-tabs__link');

		if (!link) {
			return;
		}

		var list = link.closest ? link.closest('.dc-lang-tabs') : null;

		if (!list) {
			return;
		}

		var links = linksOf(list);
		var index = links.indexOf(link);

		if (index === -1) {
			return;
		}

		var key = event.key;
		var target = null;

		if (key === 'ArrowLeft' || key === 'Left') {
			target = links[(index - 1 + links.length) % links.length];
		} else if (key === 'ArrowRight' || key === 'Right') {
			target = links[(index + 1) % links.length];
		} else if (key === 'Home') {
			target = links[0];
		} else if (key === 'End') {
			target = links[links.length - 1];
		} else if (key === 'Enter' || key === ' ' || key === 'Space' || key === 'Spacebar') {
			event.preventDefault();
			activateFromLink(link);
			return;
		}

		if (target) {
			event.preventDefault();
			target.focus();
		}
	}

	function bindEvents() {
		if (eventsBound) {
			return;
		}

		eventsBound = true;
		document.addEventListener('click', handleClick);
		document.addEventListener('keydown', handleKeydown);
	}

	function init(root) {
		bindEvents();

		var scope = root || document;
		var lists = tabLists(scope);
		var groups = [];

		lists.forEach(function (list) {
			var group = groupOf(list);

			if (groups.indexOf(group) === -1) {
				groups.push(group);
			}
		});

		groups.forEach(function (group) {
			var stored = readPreference(group);

			if (stored !== null && stored !== '') {
				applyLanguage(group, stored, scope);
			}
		});

		return lists;
	}

	window.DockercartLanguageTabs = {
		init: init,
		activate: activate
	};

	bindEvents();

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () {
			init(document);
		});
	} else {
		init(document);
	}
})();
