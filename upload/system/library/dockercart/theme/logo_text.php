<?php

declare(strict_types=1);

namespace Dockercart\Theme;

/**
 * Text shown beside the storefront logo ("Google Marketing Platform" style).
 *
 * The operator enters one text per language in the theme settings
 * (`dockercart_theme_logo_text`, extension/module/dockercart_theme). The value
 * is stored as a JSON map `{"<language_id>":"..."}` — the same multilingual
 * shape the theme's custom header/footer links use — and resolved per
 * storefront language. An empty translation falls back to the first non-empty
 * one, so a store that only filled the default language still shows the text
 * on its other languages.
 *
 * The controllers of `common/header`, `common/footer` and
 * `checkout/dockercart_checkout` publish the resolved string as `logo_text`;
 * the bundled free `dockercart` theme renders it to the right of the logo.
 * Paid themes can consume the same variable.
 *
 * Guarded by `tools/tests/cases/logo_text.php`.
 */
final class LogoText {
	/**
	 * `oc_setting` key written by the theme settings form.
	 */
	public const SETTING_KEY = 'dockercart_theme_logo_text';

	/**
	 * Accepted input as a `language_id => text` map.
	 *
	 * Accepts the JSON string stored in `oc_setting`, the POST array, or a
	 * legacy plain string (treated as a language-neutral text). Empty values
	 * and keys that are not language ids are dropped; whitespace, including
	 * pasted line breaks, is collapsed into single spaces.
	 *
	 * @return array<int, string>
	 */
	public static function decode(mixed $value): array {
		if (is_string($value)) {
			$raw = trim($value);

			if ($raw === '') {
				return array();
			}

			$decoded = json_decode($raw, true);

			if (!is_array($decoded)) {
				$text = self::clean($raw);

				return $text === '' ? array() : array(0 => $text);
			}

			$value = $decoded;
		}

		if (!is_array($value)) {
			return array();
		}

		$map = array();

		foreach ($value as $language_id => $text) {
			$key = (string)$language_id;

			if (!ctype_digit($key)) {
				continue;
			}

			if (!is_scalar($text)) {
				continue;
			}

			$clean = self::clean((string)$text);

			if ($clean === '') {
				continue;
			}

			$map[(int)$key] = $clean;
		}

		return $map;
	}

	/**
	 * Text for one storefront language, falling back to the first non-empty
	 * translation when the active language has none.
	 */
	public static function resolve(mixed $value, int $language_id): string {
		$map = self::decode($value);

		if (isset($map[$language_id])) {
			return $map[$language_id];
		}

		if ($map === array()) {
			return '';
		}

		return (string)reset($map);
	}

	/**
	 * Restrict a posted/decoded map to the configured languages and drop empty
	 * rows. The admin form uses the resulting map for its inputs.
	 *
	 * @param array<int, array<string, mixed>> $languages
	 * @return array<int, string>
	 */
	public static function normalise(mixed $value, array $languages): array {
		$map = self::decode($value);
		$ids = self::languageIds($languages);

		if ($ids !== array()) {
			$map = array_intersect_key($map, array_flip($ids));
		}

		return $map;
	}

	/**
	 * JSON string for `oc_setting`; an empty map is stored as an empty string
	 * so an unset feature writes no JSON at all.
	 *
	 * @param array<int, array<string, mixed>> $languages
	 */
	public static function encode(mixed $value, array $languages): string {
		$map = self::normalise($value, $languages);

		if ($map === array()) {
			return '';
		}

		return (string)json_encode($map, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}

	/**
	 * @param array<int, array<string, mixed>> $languages
	 * @return array<int, int>
	 */
	private static function languageIds(array $languages): array {
		$ids = array();

		foreach ($languages as $language) {
			if (!isset($language['language_id'])) {
				continue;
			}

			$id = (int)$language['language_id'];

			if ($id > 0) {
				$ids[] = $id;
			}
		}

		return $ids;
	}

	private static function clean(string $text): string {
		$collapsed = preg_replace('/\s+/u', ' ', $text);

		return trim($collapsed ?? $text);
	}
}
