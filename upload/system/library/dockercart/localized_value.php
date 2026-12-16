<?php
/**
 * Resolves localized module setting values.
 *
 * Module settings may be stored either keyed by numeric language ids
 * (`[2 => '...', 3 => '...']`, what the scheme importer and admin forms write)
 * or by language codes (`['uk-ua' => '...', 'ru-ua' => '...']`, the shape a
 * theme's `scheme.json` uses before an apply). Legacy newsletter rows may also
 * keep a `module_settings[language][field]` map.
 *
 * Resolution never falls back to an arbitrary first array entry: the current
 * language wins, then the store's default language, and only then the caller's
 * default string. An unknown language (e.g. `en-gb` in a scheme on a store that
 * only has `uk-ua`/`ru-ua`) must never leak into the wrong locale.
 *
 * Guarded by `tools/tests/cases/localized_value.php`.
 *
 * @package    DockerCart
 * @subpackage Library
 */

declare(strict_types=1);

namespace Dockercart;

final class LocalizedValue {
	/**
	 * String for a specific language only (admin per-language prefill).
	 *
	 * A scalar value is language-independent and returned as is. A localized
	 * array is checked by language id first, then by language code; missing or
	 * empty entries return '' so the caller can apply its own default.
	 */
	public static function valueFor(mixed $value, int $language_id, string $language_code): string {
		if (is_array($value)) {
			return self::scalarAt($value, $language_id, $language_code);
		}

		if (is_scalar($value)) {
			return (string)$value;
		}

		return '';
	}

	/**
	 * Storefront value: current language, then default language, then `$default`.
	 *
	 * Never returns the first array entry when neither language matches — an
	 * uninstalled `en-gb` must not fill a Ukrainian or Russian page.
	 */
	public static function resolve(mixed $value, int $language_id, string $language_code, int $default_language_id, string $default_language_code, string $default = ''): string {
		if (is_array($value)) {
			$text = self::scalarAt($value, $language_id, $language_code);

			if ($text !== '') {
				return $text;
			}

			if ($default_language_id > 0 || $default_language_code !== '') {
				$text = self::scalarAt($value, $default_language_id, $default_language_code);

				if ($text !== '') {
					return $text;
				}
			}

			return $default;
		}

		if (is_scalar($value)) {
			$text = (string)$value;

			return $text !== '' ? $text : $default;
		}

		return $default;
	}

	/**
	 * Value of `$field` in a `module_settings[language][field]` legacy record.
	 */
	public static function recordValue(mixed $record, string $field, int $language_id, string $language_code): string {
		if (!is_array($record)) {
			return '';
		}

		foreach (self::languageKeys($language_id, $language_code) as $key) {
			if (!array_key_exists($key, $record)) {
				continue;
			}

			$entry = $record[$key];

			if (!is_array($entry) || !array_key_exists($field, $entry)) {
				continue;
			}

			$text = self::valueFor($entry[$field], $language_id, $language_code);

			if ($text !== '') {
				return $text;
			}
		}

		return '';
	}

	/**
	 * Storefront value of `$field` in a legacy `module_settings` record, with
	 * the same current -> default -> fallback order as {@see resolve()}.
	 */
	public static function resolveRecord(mixed $record, string $field, int $language_id, string $language_code, int $default_language_id, string $default_language_code, string $default = ''): string {
		$text = self::recordValue($record, $field, $language_id, $language_code);

		if ($text !== '') {
			return $text;
		}

		if ($default_language_id > 0 || $default_language_code !== '') {
			$text = self::recordValue($record, $field, $default_language_id, $default_language_code);

			if ($text !== '') {
				return $text;
			}
		}

		return $default;
	}

	/**
	 * Builds the current/default language context from a request.
	 *
	 * `$languages` is the `code => row` map returned by the localisation/language
	 * model (or a plain `code => id` map). The current code comes from the
	 * session first, then the id lookup, then the configured default.
	 *
	 * @param mixed $languages
	 *
	 * @return array{language_id: int, language_code: string, default_language_id: int, default_language_code: string}
	 */
	public static function context(mixed $languages, int $language_id, string $language_code, string $default_language_code): array {
		$by_code = array();
		$by_id = array();

		if (is_array($languages)) {
			foreach ($languages as $key => $row) {
				$id = 0;
				$code = '';

				if (is_array($row)) {
					$id = (int)($row['language_id'] ?? 0);
					$code = isset($row['code']) && is_scalar($row['code']) ? trim((string)$row['code']) : '';

					if ($code === '' && is_string($key)) {
						$code = trim($key);
					}
				} elseif (is_scalar($row)) {
					$id = (int)$row;

					if (is_string($key)) {
						$code = trim($key);
					}
				}

				if ($id <= 0 || $code === '') {
					continue;
				}

				$by_code[$code] = $id;
				$by_id[$id] = $code;
			}
		}

		$current_code = trim($language_code);
		$default_code = trim($default_language_code);

		if ($current_code === '' && $language_id > 0) {
			$current_code = $by_id[$language_id] ?? '';
		}

		if ($current_code === '') {
			$current_code = $default_code;
		}

		if ($language_id <= 0 && $current_code !== '') {
			$language_id = $by_code[$current_code] ?? 0;
		}

		if ($default_code === '' && $language_id > 0) {
			$default_code = $by_id[$language_id] ?? $current_code;
		}

		$default_id = $default_code !== '' ? ($by_code[$default_code] ?? 0) : 0;

		if ($default_id <= 0) {
			$default_id = $language_id;
		}

		if ($default_code === '' && $default_id > 0) {
			$default_code = $by_id[$default_id] ?? $current_code;
		}

		if ($current_code === '' && $language_id > 0) {
			$current_code = $by_id[$language_id] ?? '';
		}

		return array(
			'language_id' => $language_id,
			'language_code' => $current_code,
			'default_language_id' => $default_id,
			'default_language_code' => $default_code,
		);
	}

	/**
	 * @param array<int|string, mixed> $values
	 */
	private static function scalarAt(array $values, int $language_id, string $language_code): string {
		foreach (self::languageKeys($language_id, $language_code) as $key) {
			if (!array_key_exists($key, $values)) {
				continue;
			}

			$entry = $values[$key];

			if (is_scalar($entry)) {
				$text = (string)$entry;

				if ($text !== '') {
					return $text;
				}
			}
		}

		return '';
	}

	/**
	 * @return array<int, int|string>
	 */
	private static function languageKeys(int $language_id, string $language_code): array {
		$keys = array();

		if ($language_id > 0) {
			$keys[] = $language_id;
			$keys[] = (string)$language_id;
		}

		if ($language_code !== '') {
			$keys[] = $language_code;
		}

		return $keys;
	}
}
