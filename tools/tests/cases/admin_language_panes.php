<?php
/**
 * Admin language panes: tab strips are gone, every field label is shown once
 * and its language variants are stacked underneath with compact code badges.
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

return [
	'no language tab strip remains in the admin templates' => static function (): void {
		$pattern = '~<a\b[^>]*data-toggle="tab"[^>]*>(?:(?!</a>).)*?<span class="lang-code">~s';

		foreach (admin_language_templates_for_panes() as $path => $source) {
			if (strpos($path, '/catalog/product_form.twig') !== false) {
				// Product media keeps tabs: one gallery per language plus All languages.
				Assert::contains('class="nav nav-tabs dc-image-tabs"', $source);
				Assert::notContains('id="tab-image-{{ language.language_id }}" data-lang-code', $source, 'image galleries are not grouped by the inline script');
				continue;
			}

			if (strpos($path, '/design/banner_form.twig') !== false) {
				// Banner slides keep tabs: every language has its own slide set, and the
				// stacked-variant layout cannot express that. The panes must stay out of
				// reach of dockercart_language_inline.js (no dc-lang-pane class/metadata).
				Assert::contains('class="nav nav-tabs dc-banner-lang-tabs"', $source);
				Assert::contains('data-toggle="tab"', $source);
				Assert::contains('function updateTabCount', $source, 'the tab chip follows add/remove/drag of slides');
				Assert::contains('updateTabCount(language_id);', $source, 'renumberSlides refreshes the tab chip');
				Assert::notContains('dc-lang-pane', $source, 'slide panes are plain tabs, the inline script must not badge them');
				Assert::notContains('data-lang-code', $source);
				continue;
			}

			Assert::same(0, preg_match($pattern, $source), basename($path) . ' still switches languages with tabs');
		}
	},

	'all former panes carry language metadata' => static function (): void {
		$panes = 0;
		$files = 0;

		foreach (admin_language_templates_for_panes() as $source) {
			$n = substr_count($source, 'class="dc-lang-pane tab-pane');

			if ($n === 0) {
				continue;
			}

			$files++;
			$panes += $n;
			Assert::same($n, substr_count($source, 'data-lang-code="{{ language.name|upper|slice(0,3) }}"'), 'every pane knows its code');
			Assert::same($n, substr_count($source, 'data-lang-name="{{ language.name|e(\'html_attr\') }}"'), 'every pane knows the full name');
			Assert::notContains('id="tab-store" data-lang-code', $source, 'ordinary settings tabs must not become language panes');
		}

		Assert::same(20, $files, 'all 20 forms with language panes were converted (banner slides and product media keep their own tabs)');
		Assert::same(33, $panes, '33 former panes stay visible (product media galleries and banner slides kept tabs)');
	},

	'the shared script is loaded by the admin header' => static function (): void {
		$header = repo_file('upload/admin/view/template/common/header.twig');

		Assert::contains('view/javascript/dockercart_language_inline.js?v={{ dockercart_version }}', $header);
	},

	'the script badges every field in a pane and handles dynamic rows' => static function (): void {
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
	},

	'the classic description copy collapses with its language group' => static function (): void {
		$js = repo_file('upload/admin/view/javascript/dockercart_description_editor.js');

		Assert::contains("body.closest('.dc-lang-tiny-group')", $js, 'the toggle targets the grouped classic block');
		Assert::contains('group.hidden = !open;', $js, 'the label and language tabs collapse with the classic fields');

		$css = repo_file('upload/admin/view/stylesheet/dockercart_dcx_ui.css');

		Assert::contains('.dc-lang-tiny-group[hidden] { display: none !important; }', $css, 'the grouped classic block can be collapsed');
	},

	'CSS keeps every former pane visible' => static function (): void {
		$css = repo_file('upload/admin/view/stylesheet/dockercart_dcx_ui.css');

		Assert::contains('.dc-lang-pane.tab-pane { display: block !important; }', $css);
		Assert::contains('.dc-lang-pane + .dc-lang-pane {', $css, 'languages are visually separated');
		Assert::contains('.dc-lang-field-group { margin-bottom: 14px; }', $css);
		Assert::contains('label:not(:has(input, textarea, select)) { display: none; }', $css, 'checkbox labels stay visible');
		Assert::contains('.dc-lang-variant + .dc-lang-variant { margin-top: 6px; }', $css, 'stacked inputs need a gap');
		Assert::contains('.dc-lang-field-group .dc-lang-input + .dc-lang-input { margin-top: 6px; }', $css, 'editor fields use the same gap');
		Assert::contains('.dc-lang-inline { position: relative; display: flex; align-items: flex-start; gap: 6px; width: 100%; }', $css, 'rich-text variants fill their block');
		Assert::contains('.dc-lang-input textarea.form-control { padding-top: 9px; padding-bottom: 9px; }', $css, 'multiline translations keep the input geometry (a 34px input centres its 14px line, so its text starts 2px lower than a top-aligned textarea)');
		Assert::contains('.dc-lang-tiny-tabs { margin: 0 0 8px; }', $css, 'TinyMCE tabs keep their spacing');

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
