<?php
/**
 * Text next to the logo (Dockercart\Theme\LogoText).
 *
 * The theme settings keep one text per language under
 * `dockercart_theme_logo_text` (JSON map keyed by language_id, same shape as
 * the custom header/footer links). The storefront header, footer and checkout
 * publish the resolved value as `logo_text`; the bundled free `dockercart`
 * theme renders it to the right of the logo.
 *
 * The suite pins
 *  - decoding/resolving the multilingual map (fallback to first non-empty),
 *  - the admin form/controller wiring and the three language files,
 *  - the storefront controllers and the right-hand placement in the templates.
 *
 * Static + pure checks only: no DB, no HTTP, no framework.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Theme\LogoText;

const LOGO_TEXT_ADMIN_CONTROLLER = 'upload/admin/controller/extension/module/dockercart_theme.php';
const LOGO_TEXT_ADMIN_TWIG = 'upload/admin/view/template/extension/module/dockercart_theme.twig';
const LOGO_TEXT_HEADER_CONTROLLER = 'upload/catalog/controller/common/header.php';
const LOGO_TEXT_FOOTER_CONTROLLER = 'upload/catalog/controller/common/footer.php';
const LOGO_TEXT_CHECKOUT_CONTROLLER = 'upload/catalog/controller/checkout/dockercart_checkout.php';
const LOGO_TEXT_HEADER_TWIG = 'upload/catalog/view/theme/dockercart/template/common/header.twig';
const LOGO_TEXT_FOOTER_TWIG = 'upload/catalog/view/theme/dockercart/template/common/footer.twig';
const LOGO_TEXT_CHECKOUT_TWIG = 'upload/catalog/view/theme/dockercart/template/checkout/dockercart_checkout.twig';

/**
 * Load an admin language file and return its `$_` map.
 *
 * @return array<string, string>
 */
function logo_text_language(string $locale): array {
	$file = REPO_ROOT . '/upload/admin/language/' . $locale . '/extension/module/dockercart_theme.php';

	if (!is_file($file)) {
		throw new TestFailure('missing language file: ' . $locale);
	}

	return read_language_file($file);
}

return array(
	'logo text: the setting key is the dockercart_theme row the form posts' => static function (): void {
		Assert::same('dockercart_theme_logo_text', LogoText::SETTING_KEY);
	},

	'logo text: stored map resolves per language and falls back to the first non-empty' => static function (): void {
		$stored = json_encode(
			array(1 => 'Marketing Platform', 2 => 'Маркетинговая платформа'),
			JSON_UNESCAPED_UNICODE
		);

		Assert::same('Marketing Platform', LogoText::resolve($stored, 1));
		Assert::same('Маркетинговая платформа', LogoText::resolve($stored, 2));
		Assert::same('Marketing Platform', LogoText::resolve($stored, 99), 'an empty translation falls back to the first filled one');
		Assert::same('', LogoText::resolve('', 1));
		Assert::same('', LogoText::resolve(null, 1));
	},

	'logo text: POST arrays, plain strings and whitespace are normalised' => static function (): void {
		$decoded = LogoText::decode(array(
			'1' => '  Marketing   Platform ',
			'2' => "Second\nline",
			'3' => '   ',
			'bad' => 'ignored',
			'4' => array('not scalar'),
		));

		Assert::same(array(1 => 'Marketing Platform', 2 => 'Second line'), $decoded);
		Assert::same('Legacy text', LogoText::resolve('Legacy text', 7), 'a plain string stays usable as a language-neutral fallback');
		Assert::same(array(), LogoText::decode(''));
	},

	'logo text: encode keeps the configured languages and stores unicode as-is' => static function (): void {
		$languages = array(
			array('language_id' => 1),
			array('language_id' => 2),
		);

		$encoded = LogoText::encode(array(1 => 'Маркетинг', 2 => '', 9 => 'stale'), $languages);

		Assert::same('{"1":"Маркетинг"}', $encoded);
		Assert::contains('Маркетинг', $encoded, 'unicode must not be escaped');
		Assert::same('', LogoText::encode(array(), $languages), 'an empty map stores no JSON');
		Assert::same(array(1 => 'A'), LogoText::normalise(array(1 => ' A ', 9 => 'stale'), $languages));
	},

	'logo text: admin controller normalises on render, encodes on save and seeds install' => static function (): void {
		$source = repo_file(LOGO_TEXT_ADMIN_CONTROLLER);

		Assert::contains('use Dockercart\\Theme\\LogoText;', $source);
		Assert::contains('LogoText::normalise($logo_text_raw, $data[\'languages\'])', $source);
		Assert::contains('\'dockercart_theme_logo_text\'           => LogoText::encode(', $source);
		Assert::contains('\'dockercart_theme_logo_text\' => \'\'', $source, 'install() must reset the setting');
	},

	'logo text: admin form keeps one input per language with the shared language tabs' => static function (): void {
		$twig = repo_file(LOGO_TEXT_ADMIN_TWIG);

		Assert::contains('name="dockercart_theme_logo_text[{{ language.language_id }}]"', $twig, 'the field must post the setting key per language');
		Assert::contains('data-lang-tabs-group="theme-logo-text"', $twig);
		Assert::contains('{{ entry_logo_text }}', $twig);
		Assert::contains('{{ help_logo_text }}', $twig);
	},

	'logo text: every locale ships the same new strings' => static function (): void {
		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$language = logo_text_language($locale);

			foreach (array('entry_logo_text', 'help_logo_text', 'text_logo_text_placeholder') as $key) {
				Assert::true(
					isset($language[$key]) && trim((string)$language[$key]) !== '',
					$locale . ' is missing ' . $key
				);
			}
		}
	},

	'logo text: storefront controllers publish logo_text for the active language' => static function (): void {
		$header = repo_file(LOGO_TEXT_HEADER_CONTROLLER);
		$footer = repo_file(LOGO_TEXT_FOOTER_CONTROLLER);
		$checkout = repo_file(LOGO_TEXT_CHECKOUT_CONTROLLER);

		Assert::contains('use Dockercart\\Theme\\LogoText;', $header);
		Assert::contains('LogoText::resolve(', $header);
		Assert::contains("\$data['logo_text']", $header);
		Assert::contains("config_language_id", $header);

		Assert::contains('LogoText::resolve(', $footer);
		Assert::contains("\$data['logo_text']", $footer);

		Assert::contains('LogoText::resolve(', $checkout);
		Assert::contains('$data["logo_text"]', $checkout);
	},

	'logo text: DockerCart templates render the text to the right of the logo' => static function (): void {
		foreach (array(LOGO_TEXT_HEADER_TWIG, LOGO_TEXT_FOOTER_TWIG, LOGO_TEXT_CHECKOUT_TWIG) as $file) {
			$twig = repo_file($file);

			Assert::contains('{{ logo_text }}', $twig, $file . ' must render logo_text');
			Assert::contains('dc-logo-text', $twig, $file . ' must mark the logo text');
		}

		$header = repo_file(LOGO_TEXT_HEADER_TWIG);
		$main_link = strpos($header, 'class="flex items-center gap-2 sm:gap-3 min-w-0"');

		Assert::true($main_link !== false, 'the header logo lockup anchor must exist');
		$logo_image = strpos($header, 'src="{{ logo }}"', (int)$main_link);
		$logo_text = strpos($header, '{{ logo_text }}', (int)$main_link);

		Assert::true(
			$logo_image !== false && $logo_text !== false && $logo_image < $logo_text,
			'the logo text must follow the logo inside the header lockup (to the right)'
		);
	},
);
