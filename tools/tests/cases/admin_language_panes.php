<?php
/**
 * Admin language fields: core multi-field forms use the shared `.dc-lang-tabs`
 * component; simple per-field translations keep compact inline badges, and the
 * legacy stacked `dc-lang-pane` script remains supported as a fallback.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

function admin_language_templates_for_panes(): array {
	$files = [];
	$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(UPLOAD_DIR . '/admin/view/template/'));

	foreach ($iterator as $file) {
		if ($file->isFile() && $file->getExtension() === 'twig') {
			$files[$file->getPathname()] = (string)file_get_contents($file->getPathname());
		}
	}

	return $files;
}

/* Source slices of every component language pane (div balance). */
function admin_language_tab_pane_segments(string $source): array {
	$segments = [];
	$lines = explode("\n", $source);
	$count = count($lines);

	for ($i = 0; $i < $count; $i++) {
		if (strpos($lines[$i], 'dc-lang-tabs__pane') === false || strpos($lines[$i], '<div') === false) {
			continue;
		}

		$depth = 0;
		$segment = [];

		for ($j = $i; $j < $count; $j++) {
			$segment[] = $lines[$j];
			$depth += substr_count($lines[$j], '<div');
			$depth -= substr_count($lines[$j], '</div>');

			if ($j > $i && $depth <= 0) {
				break;
			}
		}

		$segments[] = implode("\n", $segment);
		$i = $j;
	}

	return $segments;
}

return [
	'core admin forms use the shared .dc-lang-tabs component' => static function (): void {
		$templates = admin_language_templates_for_panes();
		$custom_nav_tabs = [];
		$pane_markup = [];

		foreach ($templates as $path => $source) {
			Assert::same(0, substr_count($source, 'dc-lang-pane'), basename($path) . ' still uses the legacy stacked language panes');

			if (preg_match('~<ul\b[^>]*\bnav-tabs\b[^>]*>(?:(?!</ul>).)*?<span class="lang-code"~s', $source)) {
				$custom_nav_tabs[] = basename($path);
			}

			Assert::same(0, preg_match('~<a\b[^>]*data-toggle="tab"[^>]*>(?:(?!</a>).)*?<span class="lang-code">~s', $source), basename($path) . ' still uses a custom language tab strip');

			if (strpos($source, 'class="dc-lang-tabs"') === false) {
				continue;
			}

			$pane_markup[$path] = true;

			foreach (['role="tablist"', 'data-lang-tabs-group=', 'class="dc-lang-tabs__link', 'class="tab-content dc-lang-tabs__panes', 'class="tab-pane dc-lang-tabs__pane', 'role="tab"', 'role="tabpanel"', 'aria-controls=', 'aria-selected=', 'data-lang-tabs-target=', 'data-language='] as $needle) {
				Assert::contains($needle, $source, basename($path) . ' component markup misses ' . $needle);
			}

			Assert::contains('language.name|upper|slice(0,3)', $source, basename($path) . ' must use the admin language abbreviations (ENG/УКР/РУС)');
			Assert::notContains("language.code|split('-')|first|upper", $source, basename($path) . ' must not use two-letter language codes');
		}

		Assert::same([], $custom_nav_tabs, 'self-made nav-tabs with language badges are forbidden outside the component');

		$core_forms = [
			'catalog/category_form.twig',
			'catalog/information_form.twig',
			'catalog/manufacturer_form.twig',
			'catalog/product_form.twig',
			'catalog/review_setting_group.twig',
			'customer/customer_group_form.twig',
			'customer/custom_field_form.twig',
			'design/banner_form.twig',
			'extension/module/dockercart_blog_category_form.twig',
			'extension/module/dockercart_blog_post_form.twig',
			'extension/module/dockercart_checkout.twig',
			'extension/module/dockercart_newsletter.twig',
			'extension/module/dockercart_seo_description.twig',
			'extension/module/dockercart_shop_features.twig',
			'extension/module/dockercart_theme.twig',
			'extension/module/html.twig',
			'extension/payment/dockercart_universal_form.twig',
			'extension/shipping/dockercart_universal_form.twig',
			'marketing/holiday_sale_form.twig',
			'setting/setting.twig',
			'setting/store_form.twig',
			'warehouse/warehouse_form.twig',
		];

		foreach ($core_forms as $form) {
			Assert::contains('class="dc-lang-tabs"', $templates[UPLOAD_DIR . '/admin/view/template/' . $form], $form . ' must use the shared language tabs component');
		}

		Assert::true(count($pane_markup) >= count($core_forms), 'all converted forms render component markup');

		$banner = $templates[UPLOAD_DIR . '/admin/view/template/design/banner_form.twig'];
		Assert::contains('data-lang-tabs-group="banner"', $banner);
		Assert::contains('class="dc-lang-tabs__count"', $banner, 'the slide count uses the shared tab count pill');
		Assert::contains('function updateTabCount', $banner, 'the tab chip follows add/remove/drag of slides');
		Assert::contains('updateTabCount(language_id);', $banner, 'renumberSlides refreshes the tab chip');
		Assert::contains("find('.dc-lang-tabs__count')", $banner, 'the count lives in the component pill');
		Assert::notContains('dc-banner-lang-tabs', $banner, 'the banner tab strip now uses the core component');
		Assert::notContains('dc-banner-tab-count', $banner);
		Assert::notContains('data-toggle="tab"', $banner);

		$product = $templates[UPLOAD_DIR . '/admin/view/template/catalog/product_form.twig'];
		Assert::contains('data-lang-tabs-group="product-description"', $product);
		Assert::contains('data-lang-tabs-group="product-images"', $product);
		Assert::notContains('dc-image-tabs', $product, 'the media gallery uses the shared language tabs component');
	},

	'all component tab strips are guarded for single-language installs' => static function (): void {
		$strips = 0;

		foreach (admin_language_templates_for_panes() as $path => $source) {
			$offset = 0;

			while (($ul = strpos($source, 'class="dc-lang-tabs"', $offset)) !== false) {
				$strips++;
				$guard = strrpos(substr($source, 0, $ul), '{% if languages|length > 1 %}');
				Assert::true($guard !== false && strpos(substr($source, $guard, $ul - $guard), '{% endif %}') === false, basename($path) . ' must guard each tab strip with languages|length > 1');
				$offset = $ul + 1;
			}
		}

		Assert::true($strips >= 25, 'all static and JS-built language tab strips are guarded');
	},

	'component panes stay out of reach of the inline language script and keep fields enabled' => static function (): void {
		$panes = 0;

		foreach (admin_language_templates_for_panes() as $path => $source) {
			foreach (admin_language_tab_pane_segments($source) as $segment) {
				$panes++;
				Assert::notContains('dc-lang-pane', $segment, basename($path) . ' component pane must not carry dc-lang-pane');
				Assert::notContains('data-lang-code', $segment, basename($path) . ' component pane must not carry data-lang-code');
				Assert::notContains('data-lang-name', $segment, basename($path) . ' component pane must not carry data-lang-name');
				Assert::contains('role="tabpanel"', $segment, basename($path) . ' component pane must be a tabpanel');
				Assert::contains('data-language=', $segment, basename($path) . ' component pane must carry its language id');
				Assert::notContains('disabled', $segment, basename($path) . ' inactive component fields stay enabled for POST');
			}
		}

		Assert::true($panes >= 30, 'converted forms and dynamic rows render component panes');
	},

	'the language tabs component only uses tokens and hides in single-language mode' => static function (): void {
		$css = repo_file('upload/admin/view/stylesheet/dockercart_language_tabs.css');

		Assert::contains('.dc-lang-tabs {', $css);
		Assert::contains('.dc-lang-tabs .lang-code {', $css);
		Assert::contains('.dc-lang-tabs__count {', $css);
		Assert::contains('.dc-lang-tabs__panes > .dc-lang-tabs__pane', $css);
		Assert::contains('.dc-lang-tabs__panes > .dc-lang-tabs__pane.active', $css);
		Assert::contains('.dc-lang-tabs__panes {', $css);
		Assert::contains('padding: 16px;', $css, 'the language content has breathing room');
		Assert::contains('border: 1px solid var(--dc-border);', $css, 'the language content has a visible frame');
		Assert::contains('background: transparent;', $css, 'the frame does not add another background');
		Assert::contains('margin: 0 0 12px;', $css, 'the segmented tray keeps its distance from the content frame');
		Assert::contains('margin-top: -17px;', $css, 'the panel/field flex gap is partly cancelled above the frame');
		Assert::contains('margin-top: -5px;', $css, 'the compact field gap is partly cancelled above the frame');
		Assert::contains('color: var(--dc-primary-active);', $css, 'the active pill uses the quiet Dockercart primary style');
		Assert::contains('background: var(--dc-surface);', $css, 'the active pill is the white surface on the tray');
		Assert::contains('box-shadow: var(--dc-shadow-xs);', $css, 'the active pill floats on the tray with a token shadow');
		Assert::contains('background: var(--dc-primary);', $css, 'the active language code is a solid primary chip');
		Assert::contains('height: 32px;', $css, 'pills keep one height with and without a language code chip');
		Assert::notContains('.dc-lang-frame > .dc-lang-tabs', $css, 'no frame-straddling tab strip');
		Assert::notContains('border-bottom-color:', $css, 'no folder-tab merging into the frame');
		Assert::contains('body.single-language .dc-lang-tabs { display: none; }', $css, 'the strip hides in single-language mode');
		Assert::contains('var(--dc-primary)', $css);
		Assert::contains('var(--dc-gray-100)', $css);
		Assert::contains('var(--dc-text-muted)', $css);
		Assert::contains('var(--dc-transition-fast)', $css);
		Assert::notContains('.nav-tabs', $css, 'the component must not fight the global nav-tabs styles');
		Assert::notContains('!important', $css);
		Assert::same(0, preg_match('/(?<![\w-])--(?!dc-)[a-z0-9-]+/i', $css), 'custom properties must be --dc-* tokens');
		Assert::same(0, preg_match('/(?:#[0-9a-f]{3,8}\b|rgba?\s*\(|hsla?\s*\()/i', $css), 'no hard-coded colours');
	},

	'the shared language scripts are loaded by the admin header in order' => static function (): void {
		$header = repo_file('upload/admin/view/template/common/header.twig');

		Assert::contains('view/javascript/dockercart_language_inline.js?v={{ dockercart_version }}', $header);
		Assert::contains('view/stylesheet/dockercart_language_tabs.css?v={{ dockercart_version }}', $header);
		Assert::contains('view/javascript/dockercart_language_tabs.js?v={{ dockercart_version }}', $header);

		$dcx = strpos($header, 'view/stylesheet/dockercart_dcx_ui.css?v={{ dockercart_version }}');
		$tabs_css = strpos($header, 'view/stylesheet/dockercart_language_tabs.css?v={{ dockercart_version }}');
		Assert::true($dcx !== false && $tabs_css !== false && $tabs_css > $dcx, 'language-tabs CSS loads after dockercart_dcx_ui.css');

		$inline = strpos($header, 'view/javascript/dockercart_language_inline.js?v={{ dockercart_version }}');
		$tabs_js = strpos($header, 'view/javascript/dockercart_language_tabs.js?v={{ dockercart_version }}');
		Assert::true($inline !== false && $tabs_js !== false && $tabs_js > $inline, 'language-tabs JS loads after dockercart_language_inline.js');
	},

	'the language tabs script honours the keyboard, storage and public API contract' => static function (): void {
		$js = repo_file('upload/admin/view/javascript/dockercart_language_tabs.js');

		Assert::notContains('jQuery', $js, 'the component must not depend on jQuery');
		Assert::notContains('dc-lang-pane', $js, 'the component does not touch stacked inline panes');
		Assert::notContains('data-lang-code', $js);
		Assert::notContains('disabled', $js, 'inactive language fields stay in the form');
		Assert::contains("document.addEventListener('click'", $js);
		Assert::contains("document.addEventListener('keydown'", $js);
		Assert::contains('event.preventDefault();', $js);
		Assert::contains("'.dc-lang-tabs__link'", $js);
		Assert::contains("'.dc-lang-tabs'", $js);
		Assert::contains('data-language', $js);
		Assert::contains('data-lang-tabs-group', $js);
		Assert::contains('data-lang-tabs-target', $js);
		Assert::contains('aria-controls', $js);
		Assert::contains('aria-selected', $js);
		Assert::contains("'active'", $js);
		Assert::contains("'dc_admin_lang_tabs:'", $js);
		Assert::contains('sessionStorage', $js);
		Assert::contains("'ArrowLeft'", $js);
		Assert::contains("'ArrowRight'", $js);
		Assert::contains("'Home'", $js);
		Assert::contains("'End'", $js);
		Assert::contains("'Enter'", $js);
		Assert::contains("' '", $js);
		Assert::contains('window.DockercartLanguageTabs', $js);
		Assert::contains('init: init', $js);
		Assert::contains('activate: activate', $js);
		Assert::contains("'dc:lang-tab-change'", $js);
		Assert::contains('detail', $js);
		Assert::contains('group: group', $js);
		Assert::contains('languageId: languageId', $js);
	},

	'the advanced description editor follows the active language pane' => static function (): void {
		$js = repo_file('upload/admin/view/javascript/dockercart_description_editor.js');

		Assert::contains("document.querySelector('#language .dc-lang-tabs__link.active')", $js, 'active component tab is found first');
		Assert::contains("root.closest('.dc-lang-tabs__pane, .tab-pane')", $js, 'legacy Bootstrap panes still work as fallback');
		Assert::contains("document.addEventListener('dc:lang-tab-change', onLanguageTabChange)", $js, 'component tab switches update the editor');
		Assert::contains('event.detail', $js);
		Assert::contains('function switchLanguage', $js);
		Assert::contains('function resizeVisibleRichText', $js);
		Assert::contains('var value = fieldValue(field, section, row, rowIndex);', $js, 'localized fields render the active language once');
		Assert::contains('var path = fieldPath(field, sectionIndex, row, rowIndex);', $js);
		Assert::contains('var lang = languageId == null ? activeLanguage : languageId;', $js);
		Assert::contains('refreshLanguage(previousLanguage);', $js, 'switching an outer language tab refreshes the editor values');
		Assert::notContains('dc-ad-richtext-', $js, 'rich text follows the outer language tabs instead of nesting another tab set');
		Assert::notContains('class="tab-pane dc-lang-tabs__pane', $js);
		Assert::notContains('nav nav-tabs dc-lang-tiny-tabs', $js);
		Assert::contains('window.DockercartLanguageTabs.init(sectionsRoot)', $js, 'newly rendered sections initialise any component tabs');

		$tiny = repo_file('upload/admin/view/javascript/tinymce/dc.js');
		Assert::contains("document.addEventListener('dc:lang-tab-change'", $tiny);
		Assert::contains('tinymce.triggerSave();', $tiny);
		Assert::contains('.dc-lang-tabs__pane.active textarea[data-toggle="tinymce"]', $tiny);
		Assert::contains("typeof editor.resize === 'function'", $tiny, 'TinyMCE 8 has no Editor#resize; the guard must stay');
		Assert::contains('editor.dispatch(\'ResizeEditor\')', $tiny);
	},

	'the script badges every field in a legacy pane and handles dynamic rows' => static function (): void {
		$js = repo_file('upload/admin/view/javascript/dockercart_language_inline.js');

		Assert::contains("querySelectorAll('.dc-lang-pane')", $js);
		Assert::contains("getAttribute('data-lang-code')", $js);
		Assert::contains("wrapper.className = block ? 'dc-lang-inline' : 'dc-lang-input';", $js);
		Assert::contains("tooltip({container: 'body', html: true})", $js);
		Assert::contains('new MutationObserver(schedule)', $js, 'rows added by JS get badges too');
		Assert::contains("wrap.className = 'dc-lang-field-group';", $js, 'variants of one field are grouped');
		Assert::contains('data-dc-lang-grouped', $js, 'grouping runs once per tab-content');
		Assert::contains("block.removeChild(label)", $js, 'variant labels are removed, not repeated');
		Assert::contains('function collectBlocks', $js, 'section fields are visited in DOM order');
		Assert::contains('function plainLabel', $js, 'labels wrapping checkboxes are kept with their input');
		Assert::contains("section.className = 'dcx-section';", $js, 'section headings live in a real .dcx-section');
		Assert::contains('if (section) section.appendChild(wrap);', $js, 'fields stay inside their section');
		Assert::contains("'section-header-' +", $js, 'structural section headings are grouped once');
		Assert::contains('function isTiny', $js, 'TinyMCE groups are detected');
		Assert::contains('function tinyTabs', $js, 'TinyMCE groups switch to language tabs');
		Assert::contains("tabs.className = 'dc-lang-tabs dc-lang-tiny-tabs';", $js, 'TinyMCE tabs reuse the shared segmented language-tabs component');
		Assert::notContains('nav nav-tabs dc-lang-tiny-tabs', $js, 'TinyMCE tabs no longer use the legacy Bootstrap tab strip');
	},

	'the classic description copy collapses with its language group' => static function (): void {
		$js = repo_file('upload/admin/view/javascript/dockercart_description_editor.js');

		Assert::contains("body.closest('.dc-lang-tiny-group')", $js, 'the toggle targets the legacy grouped classic block');
		Assert::contains('group.hidden = !open;', $js, 'the label and language tabs collapse with the classic fields');

		$css = repo_file('upload/admin/view/stylesheet/dockercart_dcx_ui.css');

		Assert::contains('.dc-lang-tiny-group[hidden] { display: none !important; }', $css, 'the grouped classic block can be collapsed');
	},

	'dynamic rows emit component tabs with unique groups and initialize them' => static function (): void {
		$review = repo_file('upload/admin/view/template/catalog/review_setting_group.twig');
		Assert::contains('data-lang-tabs-group="criteria-{{ cidx }}"', $review);
		Assert::contains('data-lang-tabs-group="criteria-\' + criteria_row + \'"', $review);
		Assert::contains("window.DockercartLanguageTabs.init(document.getElementById('criteria-row' + criteria_row));", $review);

		$features = repo_file('upload/admin/view/template/extension/module/dockercart_shop_features.twig');
		Assert::contains('data-lang-tabs-group="shop-features-section"', $features);
		Assert::contains('data-lang-tabs-group="shop-feature-{{ feature_row }}"', $features);
		Assert::contains('data-lang-tabs-group="shop-feature-\' + feature_row + \'"', $features);
		Assert::contains("window.DockercartLanguageTabs.init(document.getElementById('feature-row-' + feature_row));", $features);

		$theme = repo_file('upload/admin/view/template/extension/module/dockercart_theme.twig');
		Assert::contains('data-lang-tabs-group="theme-header-link-{{ idx }}"', $theme);
		Assert::contains('data-lang-tabs-group="theme-footer-link-{{ idx }}"', $theme);
		Assert::contains('data-lang-tabs-group="theme-header-link-\' + rowIndex + \'"', $theme);
		Assert::contains('data-lang-tabs-group="theme-footer-link-\' + rowIndex + \'"', $theme);
		Assert::contains("window.DockercartLanguageTabs.init(document.getElementById('header-link-row-' + idx));", $theme);
		Assert::contains("window.DockercartLanguageTabs.init(document.getElementById('footer-link-row-' + idx));", $theme);
	},

	'the information builder CTA is rendered once outside the language panes' => static function (): void {
		$source = repo_file('upload/admin/view/template/catalog/information_form.twig');

		Assert::same(1, substr_count($source, 'class="dc-builder-lang-cta"'), 'one CTA block, not one per language');
		Assert::notContains('language_id={{ language.language_id }}" class="btn btn-default dc-builder-lang-open"', $source, 'no per-pane builder button');

		$cta = strpos($source, 'class="dc-builder-lang-cta"');
		$tabs = $cta === false ? false : strpos($source, '<ul class="dc-lang-tabs"', $cta);
		Assert::true($cta !== false && $tabs !== false && $cta < $tabs, 'the CTA sits above the tab strip and its frame so every language tab sees it');
		$before = $cta === false ? '' : substr($source, max(0, $cta - 250), min(250, $cta));
		Assert::notContains('{% if loop.first %}', $before, 'the CTA must not be tied to the first loop iteration');

		Assert::contains('{% for cta_language in languages %}', $source, 'buttons are built per language inside the single CTA');
		Assert::contains('language_id={{ cta_language.language_id }}', $source, 'each button deep-links its language');
		Assert::contains('<span class="lang-code">{{ cta_language.name|upper|slice(0,3) }}</span>', $source, 'each button is labelled with its language code');
	},

	'the settings meta-title switch mirrors under the meta title in every pane' => static function (): void {
		foreach (['setting/setting.twig', 'setting/store_form.twig'] as $template) {
			$source = repo_file('upload/admin/view/template/' . $template);
			$switch = strpos($source, 'class="input-meta-title-from-name"');
			$panes = strpos($source, '<div class="tab-content dc-lang-tabs__panes">');
			$meta_title = strpos($source, 'name="config_meta_title_i18n[{{ language.language_id }}]"');

			Assert::true($switch !== false && $panes !== false && $meta_title !== false && $panes < $meta_title && $meta_title < $switch, $template . ' keeps a synced switch mirror under the meta title of every pane, so it stays visible on every language tab');
			Assert::contains('config_meta_title_from_name_i18n[{{ flag_language.language_id }}]', $source, $template . ' still posts the per-language flags');

			$store = strpos($source, 'data-lang-tabs-group="store-settings"');
			$invoice = strpos($source, 'id="language-invoice"', $store === false ? 0 : $store);
			Assert::true($store !== false && $invoice !== false, $template . ' shares the store-settings group across store and invoice sections');
			Assert::contains('id="language-invoice" role="tablist"', $source);
		}
	},

	'control-less legacy stacked variants are badged by the block' => static function (): void {
		$js = repo_file('upload/admin/view/javascript/dockercart_language_inline.js');

		Assert::contains('function badgeElement', $js);
		Assert::contains('paneMeta.set(block, meta)', $js, 'each block keeps its pane language');
		Assert::contains('block.insertBefore(badgeElement(meta.code, meta.name), block.firstChild)', $js, 'a variant without a badged control gets the badge on the block');
		Assert::contains("!block.hasAttribute('data-description-slot')", $js, 'the shared description editor keeps its own language state');

		$css = repo_file('upload/admin/view/stylesheet/dockercart_dcx_ui.css');

		Assert::contains('.dc-lang-variant > .lang-code', $css, 'the block badge is styled like the other language badges');
	},

	'CSS keeps legacy panes visible as a fallback' => static function (): void {
		$css = repo_file('upload/admin/view/stylesheet/dockercart_dcx_ui.css');

		Assert::contains('.dc-lang-pane.tab-pane { display: block !important; }', $css);
		Assert::contains('.dc-lang-pane + .dc-lang-pane {', $css, 'languages are visually separated');
		Assert::contains('.dc-lang-field-group { margin-bottom: 14px; }', $css);
		Assert::contains('label:not(:has(input, textarea, select)) { display: none; }', $css, 'checkbox labels stay visible');
		Assert::contains('.dc-lang-variant + .dc-lang-variant { margin-top: 6px; }', $css, 'stacked inputs need a gap');
		Assert::contains('.dc-lang-field-group .dc-lang-input + .dc-lang-input { margin-top: 6px; }', $css, 'editor fields use the same gap');
		Assert::contains('.dc-lang-inline { position: relative; display: flex; align-items: flex-start; gap: 6px; width: 100%; }', $css, 'rich-text variants fill their block');
		Assert::contains('.dc-lang-input textarea.form-control { padding-top: 9px; padding-bottom: 9px; }', $css, 'multiline translations keep the input geometry (a 34px input centres its 14px line, so its text starts 2px lower than a top-aligned textarea)');
		Assert::notContains('.dc-lang-tiny-tabs > li > a { padding: 4px 8px;', $css, 'TinyMCE tabs take the shared component sizing, not a compact override');

		$stale = [];
		foreach (admin_language_templates_for_panes() as $path => $source) {
			if (strpos($source, 'dc-lang-frame') !== false && strpos($path, '/catalog/product_form.twig') === false) {
				$stale[] = basename($path);
			}
		}
		Assert::same([], $stale, 'only the product media gallery keeps dc-lang-frame');
		Assert::notContains('dc-lang-fields', $css, 'no leftover frame style for removed wrappers');

		$wrappers = [];
		foreach (admin_language_templates_for_panes() as $path => $source) {
			if (strpos($source, 'dc-lang-fields') !== false) $wrappers[] = basename($path);
		}
		Assert::same([], $wrappers, 'obsolete language field wrappers are removed');
	},
];
