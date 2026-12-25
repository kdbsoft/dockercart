<?php
/**
 * Admin Languages form: the Locale field is auto-filled from the selected code.
 *
 * Deleting a language and adding it back used to require looking up its glibc
 * locale string and typing it into the form. `Dockercart\Localisation\LanguageLocale`
 * now supplies the suggestion for the shipped codes (matching the seeded
 * `oc_language` rows, which the storefront also uses for Accept-Language
 * detection) and a conventional value for unknown packs.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Localisation\LanguageLocale;

return array(
	'language locale: shipped codes keep their seeded locale values' => static function (): void {
		Assert::same('en-US,en_US.UTF-8,en_US,en-gb,english', LanguageLocale::suggest('en-gb'));
		Assert::same('uk_UA.UTF-8,uk_UA,ukrainian', LanguageLocale::suggest('uk-ua'));
		Assert::same('ru_UA.UTF-8,ru_UA,russian', LanguageLocale::suggest('ru-ua'));
		Assert::same('ru_UA.UTF-8,ru_UA,russian', LanguageLocale::suggest(' RU-UA '), 'lookup is trimmed and case-insensitive');
	},

	'language locale: unknown packs get a conventional suggestion from the code' => static function (): void {
		Assert::same('de_DE.UTF-8,de_DE,de-DE,de-de,de', LanguageLocale::suggest('de-de'));
		Assert::same('pt_BR.UTF-8,pt_BR,pt-BR,pt-br,pt', LanguageLocale::suggest('PT_br'));
		Assert::same('fr.UTF-8,fr', LanguageLocale::suggest('fr'));
		Assert::same('es_419.UTF-8,es_419,es-419,es', LanguageLocale::suggest('es-419'), 'a numeric region does not repeat its token');
	},

	'language locale: unparseable or empty codes get no suggestion' => static function (): void {
		foreach (array('', '   ', 'english', 'e', 'en-gb-extra', '12') as $code) {
			Assert::same('', LanguageLocale::suggest($code), 'must not suggest for ' . json_encode($code));
		}
	},

	'language locale: suggestions() maps every installed code' => static function (): void {
		Assert::same(
			array(
				'en-gb' => 'en-US,en_US.UTF-8,en_US,en-gb,english',
				'ru-ua' => 'ru_UA.UTF-8,ru_UA,russian',
			),
			LanguageLocale::suggestions(array('en-gb', 'ru-ua'))
		);
	},

	'language locale: the form pre-fills from the code and updates on change' => static function (): void {
		$controller = repo_file('upload/admin/controller/localisation/language.php');

		Assert::contains('LanguageLocale::suggestions($data[\'languages\'])', $controller, 'the form must receive the code => locale map');
		Assert::contains('LanguageLocale::suggest($code)', $controller, 'the add form must start with a suggestion');
		Assert::contains("protected function fillLocale()", $controller, 'a blank POSTed locale must be filled server-side too');

		$twig = repo_file('upload/admin/view/template/localisation/language_form.twig');

		Assert::contains('data-locale="{{ locale_suggestions[language] }}"', $twig, 'each code option carries its suggestion');
		Assert::contains("\$('#input-code').on('change'", $twig, 'changing the code must refresh the locale field');
		Assert::contains("\$('#input-locale').val(", $twig);
	},

	'language locale: the Russian label is Локаль, not Местоположение' => static function (): void {
		$language = static function (string $path): array {
			// phpcs:ignore
			$_ = array();
			require $path;

			return $_;
		};

		$ru = $language(REPO_ROOT . '/upload/admin/language/ru-ua/localisation/language.php');

		Assert::same('Локаль', $ru['entry_locale']);
	},
);
