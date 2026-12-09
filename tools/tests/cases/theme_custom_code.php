<?php
/**
 * Theme custom CSS/JS is a superuser capability.
 *
 * The attack chain this pins down:
 *
 *   1. `content_manager` (and every other role holding
 *      `extension/module/dockercart_theme`) could store arbitrary JavaScript in
 *      `dockercart_theme_custom_js`;
 *   2. the storefront printed it verbatim (`<script>{{ custom_js|raw }}</script>`);
 *   3. the storefront and the admin panel share `OCSESSID` and `DIR_SESSION`,
 *      so a script on a shop page could read an administrator's session cookie
 *      and replay it against `/admin`.
 *
 * Only the built-in Administrator group (`Cart\User::isSuperuser()`) may set
 * the fields now. Saving the theme form as any other role must copy the stored
 * values back — `editSetting()` replaces every row of the code, so omitting the
 * keys would silently wipe a superuser's code instead of ignoring the input.
 *
 * Static checks: the behaviour lives in an admin controller that cannot run in
 * the dependency-free suite.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

require_once DIR_SYSTEM . 'library/dockercart/roles.php';

return [
	'theme custom code: only a superuser may save CSS/JS' => static function (): void {
		$source = repo_file('upload/admin/controller/extension/module/dockercart_theme.php');

		Assert::true(
			strpos($source, '$this->user->isSuperuser()') !== false,
			'the theme controller must gate custom CSS/JS on Cart\User::isSuperuser()'
		);

		// Find _saveSettings() and inspect the custom-code branch alone.
		$start = strpos($source, 'private function _saveSettings(');

		Assert::true($start !== false, '_saveSettings() must exist');

		$body = substr($source, $start, strpos($source, 'private function getThemeFeaturesFromConfig(') - $start);

		Assert::true(
			strpos($body, 'if ($this->user->isSuperuser())') !== false,
			'the custom-code keys must be written only for a superuser'
		);

		Assert::true(
			strpos($body, "'dockercart_theme_custom_js'] = (string)\$this->config->get('dockercart_theme_custom_js')") !== false,
			'a non-superuser save must copy the stored custom JS back (editSetting replaces all rows)'
		);

		Assert::true(
			substr_count($body, "\$p['dockercart_theme_custom_js']") === 1,
			'the POSTed custom JS must be read in exactly one place — the superuser branch'
		);
	},

	'theme custom code: the form is read-only for other roles' => static function (): void {
		$template = repo_file('upload/admin/view/template/extension/module/dockercart_theme.twig');

		Assert::true(strpos($template, 'can_custom_code') !== false);

		// The editable textareas (with a name=, so they submit) must sit inside
		// the `if can_custom_code` branch; the read-only copies carry no name.
		$editable = substr_count($template, 'name="dockercart_theme_custom_css"')
			+ substr_count($template, 'name="dockercart_theme_custom_js"');

		Assert::same(2, $editable, 'each custom-code textarea must be rendered exactly once');
		Assert::same(2, substr_count($template, 'readonly disabled'), 'the non-superuser copy must be read-only');

		$controller = repo_file('upload/admin/controller/extension/module/dockercart_theme.php');

		Assert::true(
			strpos($controller, "\$data['can_custom_code'] = \$this->user->isSuperuser();") !== false,
			'the template flag must come from Cart\User::isSuperuser()'
		);
	},

	'theme custom code: the notice is translated everywhere' => static function (): void {
		$locales = array('en-gb', 'ru-ua', 'uk-ua');

		foreach ($locales as $locale) {
			$language = read_language_file(
				REPO_ROOT . '/upload/admin/language/' . $locale . '/extension/module/dockercart_theme.php'
			);

			Assert::true(
				isset($language['help_custom_code_superuser']) && $language['help_custom_code_superuser'] !== '',
				$locale . ' is missing help_custom_code_superuser'
			);
		}
	},

	'theme custom code: no role template grants the capability to write code' => static function (): void {
		// Every standard role may keep opening the theme form (it also holds the
		// logo, menu and footer settings), but none of them may save code: the
		// gate is the superuser check in the controller, not the route list.
		$source = repo_file('upload/admin/controller/extension/module/dockercart_theme.php');

		Assert::true(
			substr_count($source, 'isSuperuser()') >= 2,
			'both the form flag and the save path must consult isSuperuser()'
		);
	},
];
