<?php
/**
 * Warehouse form: inline translation rows show only the language code inside
 * the input, with the full language name in a Bootstrap tooltip. The old
 * "EN English" pair wasted a whole label row on every name field.
 *
 * The single-language mode still hides .lang-code globally, so the input's
 * extra left padding must be removed there as well.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

const WAREHOUSE_FORM_TEMPLATE = 'upload/admin/view/template/warehouse/warehouse_form.twig';
const WAREHOUSE_LANG_CSS = 'upload/admin/view/stylesheet/dockercart_dcx_ui.css';

return [
	'both static translation rows use the compact code-in-input markup' => static function (): void {
		$source = repo_file(WAREHOUSE_FORM_TEMPLATE);

		Assert::same(2, substr_count($source, "<div class=\"dc-attr-row__value dc-lang-input\">\n"), 'warehouse name and holiday names only');
		Assert::same(2, substr_count($source, '<span class="lang-code" data-toggle="tooltip" title="{{ language.name|e(\'html_attr\') }}">'), 'the code keeps the full name in a tooltip');
		Assert::same(0, preg_match('~<span class="lang-name">[^<]*</span>\s*<(input|textarea)\b~', $source), 'no wide language label next to the input');
	},

	'JS-generated holiday rows match the static markup and bind tooltips' => static function (): void {
		$source = repo_file(WAREHOUSE_FORM_TEMPLATE);

		Assert::contains("names += '<div class=\"dc-attr-row__value dc-lang-input\">'", $source);
		Assert::contains("'<span class=\"lang-code\" data-toggle=\"tooltip\" title=\"' + lname + '\">' + code + '</span>'", $source);
		Assert::contains(".replace(/\"/g, '&quot;')", $source, 'a quote in a language name must not break the title attribute');
		Assert::contains("function initHolidayTooltips()", $source);
		Assert::same(2, substr_count($source, 'initHolidayTooltips();'), 'add-holiday and copy-shared both bind tooltips');
	},

	'CSS reserves room for the code and resets it in single-language mode' => static function (): void {
		$source = repo_file(WAREHOUSE_LANG_CSS);

		Assert::contains('.dc-lang-input { position: relative; display: block; }', $source);
		Assert::contains('.dc-lang-input .form-control { padding: 7px 12px 7px 42px; }', $source);
		Assert::contains('body.single-language .dc-lang-input .form-control { padding-left: 12px; }', $source);
	},
];
