/**
 * Language panes without tabs.
 *
 * The admin forms used to hide every language behind a Bootstrap tab strip.
 * The tabs are gone from the templates now — a field label is shown once and
 * its language variants are stacked underneath, each carrying the same
 * compact badge — the language code in the input, the full name in a
 * Bootstrap tooltip. Two exceptions keep their own tab strips because stacked
 * variants cannot express them: the product media gallery (one gallery per
 * language) and the banner slide editor (every language has its own slide
 * set); both use plain panes the script must not touch.
 *
 * Panes carry data-lang-code / data-lang-name from the Twig language loop,
 * so newly added rows (options, attributes, theme features, criteria) get
 * the same treatment without a per-template JS hook. A stacked variant whose
 * block has no control to badge (a link/button/hint block) gets the badge on
 * the block itself, so identical copies never stack language-less; blocks
 * that are not translated at all (one builder CTA, a row-global sort_order)
 * must be rendered once outside the per-language loop instead.
 */
(function() {
	'use strict';

	var CONTROLS = [
		'input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]):not([type="submit"]):not([type="button"])',
		'textarea',
		'select',
		'[data-toggle="tinymce"]'
	].join(',');

	function escapeHtml(value) {
		return String(value == null ? '' : value).replace(/[&<>"']/g, function(char) {
			return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'}[char];
		});
	}

	function badge(code, name) {
		return '<span class="lang-code" data-toggle="tooltip" title="' + escapeHtml(name) + '">' + escapeHtml(code) + '</span>';
	}

	function badgeElement(code, name) {
		var el = document.createElement('span');
		el.className = 'lang-code';
		el.setAttribute('data-toggle', 'tooltip');
		el.setAttribute('title', name);
		el.textContent = code;
		if (window.jQuery) {
			window.jQuery(el).tooltip({container: 'body', html: true});
		}
		return el;
	}

	function alreadyInlined(el) {
		return !!(el.closest && el.closest('.dc-lang-input, .dc-lang-inline'));
	}

	function inline(el, code, name, block) {
		if (alreadyInlined(el)) return;

		// Input groups (image pickers, dates) keep their structure: badge the
		// group, let the existing CSS pad its visible input.
		var target = el.matches('[data-toggle="tinymce"]') ? el
			: (el.closest('.input-group') || el);
		if (alreadyInlined(target)) return;

		var wrapper = document.createElement('div');
		wrapper.className = block ? 'dc-lang-inline' : 'dc-lang-input';
		wrapper.innerHTML = badge(code, name);

		target.parentNode.insertBefore(wrapper, target);
		wrapper.appendChild(target);

		if (window.jQuery) {
			window.jQuery(wrapper.firstChild).tooltip({container: 'body', html: true});
		}
	}

	function enhancePane(pane) {
		var code = pane.getAttribute('data-lang-code') || '';
		var name = pane.getAttribute('data-lang-name') || '';
		if (!code) return;

		var controls = pane.querySelectorAll(CONTROLS);
		Array.prototype.forEach.call(controls, function(el) {
			// The advanced description editor is a single shared block with its
			// own language state; it is moved between panes by its own script.
			if (el.closest('.dc-ad-editor')) return;
			if (el.type === 'hidden') return;
			if (!el.matches(CONTROLS)) return;

			inline(el, code, name, el.matches('[data-toggle="tinymce"]'));
		});
	}

	/* Fields are grouped by their name (with the language id masked), so
	   every label appears once with all of its translations below it. */
	function collectBlocks(node, blocks) {
		Array.prototype.forEach.call(node.children, function(child) {
			if (child.classList.contains('dcx-fields')) {
				collectBlocks(child, blocks);
				return;
			}

			var inner = child.querySelector('.dcx-fields');
			if (inner && child !== inner) {
				// A section wrapper contributes one header, then its fields.
				var header = child.querySelector('.dcx-section-header');
				if (header) blocks.push(header);
				collectBlocks(inner, blocks);
				return;
			}

			blocks.push(child);
		});
	}

	function fieldBlocks(pane) {
		var blocks = [];
		collectBlocks(pane, blocks);
		return blocks;
	}

	function plainLabel(el) {
		return el.matches('label, .dcx-label, h4') && !el.querySelector('input, textarea, select');
	}

	function fieldKey(block, index) {
		if (block.hasAttribute('data-description-slot')) return 'description-slot';
		if (block.matches('.dcx-section-header')) {
			return 'section-header-' + block.textContent.replace(/\s+/g, ' ').trim();
		}

		var control = block.querySelector('input:not([type="hidden"]), textarea, select, [name]');
		if (control && control.getAttribute('name')) {
			return control.getAttribute('name').replace(/\[\d+\]/g, '[*]');
		}

		var label = block.querySelector('label, .dcx-label, h4');

		return 'field-' + index + '-' + (label ? label.textContent.replace(/\s+/g, ' ').trim() : '');
	}

	var tinySeq = 0;

	function isTiny(block) {
		return !!block.querySelector('[data-toggle="tinymce"], textarea[data-description-richtext], .mce-tinymce');
	}

	function tinyTabs(group) {
		var wrap = document.createElement('div');
		wrap.className = 'dc-lang-field-group dc-lang-tiny-group';

		if (group.label) {
			if (group.label.parentNode) group.label.parentNode.removeChild(group.label);
			wrap.appendChild(group.label);
		}

		var tabs = document.createElement('ul');
		tabs.className = 'nav nav-tabs dc-lang-tiny-tabs';
		var panes = document.createElement('div');
		panes.className = 'tab-content';
		var seq = ++tinySeq;

		group.blocks.forEach(function(block, index) {
			var badge = block.querySelector('.lang-code');
			var code = badge ? badge.textContent.trim() : '';
			var name = badge ? (badge.getAttribute('data-original-title') || badge.getAttribute('title') || '') : '';

			if (badge) badge.parentNode.removeChild(badge);

			[].filter.call(block.children, plainLabel).forEach(function(label) { block.removeChild(label); });

			// Classic bodies keep their ids: the shared Show/Hide button points at them.
			var paneId = block.id || ('dc-lang-tiny-' + seq + '-' + index);
			var item = document.createElement('li');
			item.className = index === 0 ? 'active' : '';
			item.innerHTML = '<a href="#' + paneId + '" data-toggle="tab">'
				+ '<span class="lang-code">' + escapeHtml(code) + '</span> '
				+ '<span class="lang-name">' + escapeHtml(name) + '</span></a>';
			tabs.appendChild(item);

			block.id = paneId;
			block.classList.add('tab-pane', 'dc-lang-tiny-pane');
			if (index === 0) block.classList.add('active');
			panes.appendChild(block);
		});

		wrap.appendChild(tabs);
		wrap.appendChild(panes);

		if (window.jQuery) window.jQuery(tabs).find('a:first').tab('show');

		return wrap;
	}

	function groupPanes(content) {
		if (content.getAttribute('data-dc-lang-grouped')) return;

		var panes = [].filter.call(content.children, function(child) {
			return child.classList.contains('dc-lang-pane');
		});
		if (panes.length < 2) return;

		var order = [];
		var groups = {};
		var paneMeta = new Map();

		panes.forEach(function(pane) {
			var meta = {
				code: pane.getAttribute('data-lang-code') || '',
				name: pane.getAttribute('data-lang-name') || ''
			};
			fieldBlocks(pane).forEach(function(block, index) {
				paneMeta.set(block, meta);
				var key = fieldKey(block, index);

				if (!groups[key]) {
					groups[key] = {label: null, blocks: []};
					order.push(key);
				}

				if (!groups[key].label && key.indexOf('section-header-') !== 0) {
					var label = block.querySelector('label, .dcx-label, h4');
					if (label && plainLabel(label)) groups[key].label = label;
				}
				groups[key].blocks.push(block);
			});
		});

		var section = null;

		order.forEach(function(key) {
			var group = groups[key];

			// A section header opens a real .dcx-section (with its top border),
			// exactly like the Vouchers block. Following fields belong to it.
			if (key.indexOf('section-header-') === 0) {
				section = document.createElement('div');
				section.className = 'dcx-section';
				if (group.blocks.length) section.appendChild(group.blocks[0]);
				content.insertBefore(section, panes[0]);
				return;
			}

			if (group.blocks.some(isTiny)) {
				var tiny = tinyTabs(group);
				if (section) section.appendChild(tiny);
				else content.insertBefore(tiny, panes[0]);
				return;
			}

			var wrap = document.createElement('div');
			wrap.className = 'dc-lang-field-group';

			if (group.label) {
				if (group.label.parentNode) group.label.parentNode.removeChild(group.label);
				wrap.appendChild(group.label);
			}

			// The Show/Hide classic-copy button was rendered once per language.
			// Keep one button and let it toggle every classic body.
			var toggles = group.blocks.filter(function(block) {
				return block.querySelector('[data-description-classic-toggle]');
			});
			if (toggles.length > 1) {
				var ids = toggles.map(function(block) {
					return block.querySelector('[data-description-classic-toggle]').getAttribute('aria-controls');
				}).filter(Boolean).join(' ');
				toggles[0].querySelector('[data-description-classic-toggle]').setAttribute('aria-controls', ids);
				group.blocks = [toggles[0]];
			}

			group.blocks.forEach(function(block) {
				block.classList.add('dc-lang-variant');

				// The group label above covers every variant: drop the copies.
				[].filter.call(block.children, plainLabel).forEach(function(label) { block.removeChild(label); });

				// A variant without a badged control (a link, button or hint block
				// has nothing enhancePane can badge) would otherwise stack as an
				// identical, language-less copy of its siblings — the information
				// builder CTA did exactly that. Badge the block itself. Shared
				// blocks with their own language state (the advanced-description
				// editor) and empty slot placeholders are exempt.
				var meta = paneMeta.get(block);
				if (group.blocks.length > 1 && meta && meta.code && block.firstElementChild
					&& !block.hasAttribute('data-description-slot')
					&& !block.querySelector('.dc-ad-editor')
					&& !block.querySelector('.lang-code')) {
					block.insertBefore(badgeElement(meta.code, meta.name), block.firstChild);
				}

				wrap.appendChild(block);
			});

			if (section) section.appendChild(wrap);
			else content.insertBefore(wrap, panes[0]);
		});

		panes.forEach(function(pane) { content.removeChild(pane); });
		content.setAttribute('data-dc-lang-grouped', '1');
	}

	function groupAll(root) {
		var contents = (root || document).querySelectorAll
			? (root || document).querySelectorAll('.tab-content')
			: [];
		Array.prototype.forEach.call(contents, groupPanes);
	}

	var timer;
	function enhance(root) {
		var panes = (root || document).querySelectorAll
			? (root || document).querySelectorAll('.dc-lang-pane')
			: [];
		Array.prototype.forEach.call(panes, enhancePane);
		groupAll(root);
	}

	function schedule() {
		clearTimeout(timer);
		timer = setTimeout(function() { enhance(document); }, 30);
	}

	document.addEventListener('DOMContentLoaded', function() {
		enhance(document);

		if (typeof MutationObserver === 'undefined') return;
		var observer = new MutationObserver(schedule);
		observer.observe(document.body, {childList: true, subtree: true});
	});
})();
