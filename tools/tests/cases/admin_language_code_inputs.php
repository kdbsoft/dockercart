<?php
/**
 * Admin forms: every inline "EN English" label in front of a field is now a
 * code inside the input with the full language name in a tooltip. The SEO URL
 * list is not a field (inline-editable keyword), so it keeps its old label.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

const ADMIN_LANG_TEMPLATES = UPLOAD_DIR . '/admin/view/template/';
const ADMIN_LANG_MARKER = '<span class="lang-code" data-toggle="tooltip" title="{{ language.name|e(\'html_attr\') }}">';

/** @return array<string, string> */
function admin_lang_templates(): array {
	$files = [];
	$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ADMIN_LANG_TEMPLATES));

	foreach ($iterator as $file) {
		if ($file->isFile() && $file->getExtension() === 'twig') {
			$files[$file->getPathname()] = (string)file_get_contents($file->getPathname());
		}
	}

	return $files;
}

return [
	'no inline language label remains before a field' => static function (): void {
		$old = '~<span class="lang-code">[^<]*</span>[ \t]*<span class="lang-name">[^<]*</span>\s*<(input|textarea)\b~';
		$files = admin_lang_templates();

		foreach ($files as $path => $source) {
			Assert::same(0, preg_match($old, $source), basename($path) . ' still renders the wide label before an input');
		}
	},

	'the SEO list keeps its label because it has no input' => static function (): void {
		$source = repo_file('upload/admin/view/template/design/seo_url_list.twig');

		Assert::contains('<span class="lang-code">{{ language.name|upper|slice(0,3) }}</span> <span class="lang-name">{{ language.name }}</span>', $source);
		Assert::notContains('dc-lang-input', $source);
	},

	'all inline translations use the compact markup with an escaped tooltip' => static function (): void {
		$rows = 0;
		$files = 0;

		foreach (admin_lang_templates() as $source) {
			$n = substr_count($source, ADMIN_LANG_MARKER);

			if ($n > 0) {
				$files++;
				$rows += $n;
			}
		}

		Assert::same(34, $rows, '30 mass-replaced rows plus the 2 static rows on the warehouse form and the 2 rows on the holiday sale form');
		Assert::same(24, $files, 'one template per migrated form');
	},

	'dynamic rows bind tooltips after insertion' => static function (): void {
		$options = repo_file('upload/admin/view/template/catalog/option_form.twig');
		$product = repo_file('upload/admin/view/template/catalog/product_form.twig');

		Assert::contains("$('#option-values-cards .dc-lang-input .lang-code').tooltip({container: 'body', html: true});", $options);
		Assert::contains("$('#attributes-container .dc-lang-input .lang-code').tooltip({container: 'body', html: true});", $product);
	},

	'CSS handles textareas and the single-language mode' => static function (): void {
		$source = repo_file('upload/admin/view/stylesheet/dockercart_dcx_ui.css');

		Assert::contains('.dc-lang-input:has(textarea) .lang-code { top: 12px; transform: none; }', $source);
		Assert::contains('.dc-lang-input .form-control.form-control { padding-left: 42px; }', $source, 'the doubled class keeps the badge clearance against page-local padding shorthands (banner form)');
		Assert::contains('.dc-opt-card__lang-row.dc-lang-input input.form-control { padding-left: 34px; }', $source, 'option cards have a stronger compact-field rule');
		Assert::contains('body.single-language .dc-lang-input .form-control { padding-left: 12px; }', $source);
		Assert::contains('body.single-language .dc-opt-card__lang-row.dc-lang-input input.form-control { padding-left: 6px; }', $source);
	},
];
