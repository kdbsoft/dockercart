<?php

declare(strict_types=1);

namespace Dockercart\Localisation;

/**
 * Suggested `oc_language.locale` values for the admin Languages form.
 *
 * The Locale field is required when a language is added (for example after
 * deleting one and adding it back), and its value is the comma-separated list
 * the storefront compares against the browser's `Accept-Language` header
 * (`catalog/controller/startup/startup.php`). Typing it by hand means looking
 * up glibc locale names every time, so the form pre-fills it from the selected
 * language code and lets the operator edit the suggestion.
 *
 * The shipped codes keep the exact values seeded in `oc_language`; unknown
 * packs get a conventional `xx_YY.UTF-8,xx_YY,xx-YY,xx-yy,xx` suggestion
 * derived from their code.
 *
 * Guarded by `tools/tests/cases/language_locale.php`.
 */
final class LanguageLocale {
	/**
	 * Defaults for the language packs shipped with the platform.
	 */
	private const SHIPPED = array(
		'en-gb' => 'en-US,en_US.UTF-8,en_US,en-gb,english',
		'ru-ua' => 'ru_UA.UTF-8,ru_UA,russian',
		'uk-ua' => 'uk_UA.UTF-8,uk_UA,ukrainian',
	);

	/**
	 * Locale suggestion for a language code (`en-gb`, `ru-ua`, ...).
	 *
	 * Returns '' when the code cannot be parsed, so callers can keep their
	 * "Locale required" validation error instead of saving garbage.
	 */
	public static function suggest(string $code): string {
		$code = strtolower(trim($code));

		if ($code === '') {
			return '';
		}

		if (isset(self::SHIPPED[$code])) {
			return self::SHIPPED[$code];
		}

		if (!preg_match('/^([a-z]{2,3})(?:[-_]([a-z]{2}|[0-9]{3}))?$/', $code, $match)) {
			return '';
		}

		$language = $match[1];
		$region = $match[2] ?? '';

		if ($region === '') {
			return $language . '.UTF-8,' . $language;
		}

		$upper = strtoupper($region);

		$tokens = array(
			$language . '_' . $upper . '.UTF-8',
			$language . '_' . $upper,
			$language . '-' . $upper,
			$language . '-' . strtolower($region),
			$language,
		);

		return implode(',', array_unique($tokens));
	}

	/**
	 * Suggestions keyed by every available language code.
	 *
	 * @param array<int, string> $codes
	 * @return array<string, string>
	 */
	public static function suggestions(array $codes): array {
		$suggestions = array();

		foreach ($codes as $code) {
			$suggestions[$code] = self::suggest($code);
		}

		return $suggestions;
	}
}
