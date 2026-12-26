<?php
/**
 * DockerCart theme page scheme — exporter.
 *
 * Turns the store's current composition (layouts, routes, module instances,
 * banners) into a portable `scheme.json` document. Deliberately pure: the
 * admin adapter (`ModelDesignThemeScheme::exportDocument()`) reads the database
 * and feeds plain arrays here, so the mapping rules can be tested without a
 * database.
 *
 * Portable means:
 *   - no ids: layouts use their `scheme_key` (or a slug of their name),
 *     instances use `oc_module.scheme_key` (or `<module code>-<name slug>`);
 *   - localized values are keyed by language *code*, never `language_id`;
 *   - banners are always `$banner:<key>`, never a numeric `banner_id` — a
 *     numeric id would silently point at a different banner on another store,
 *     while a key is bound by name (or manually by the operator);
 *   - the document validates through `Scheme::validate()` before it is written.
 *
 * @package    DockerCart
 * @subpackage Theme
 */

declare(strict_types=1);

namespace Dockercart\Theme;

final class Exporter {
	/**
	 * Builds a scheme document from plain store data.
	 *
	 * Input:
	 *   - theme      string  theme directory (`boston`)
	 *   - languages  array<string, int>  code => language_id
	 *   - layouts    list of:
	 *       layout_id int, scheme_key string, names array<int, string>,
	 *       routes string[], modules list of:
	 *         code string, module_id int|null, position string, sort int,
	 *         names array<int, string>, setting array<string, mixed>,
	 *         scheme_key string, found bool (false when the oc_module row is gone)
	 *   - banners    array<int, array{name?: string, descriptions?: array<int, mixed>}>
	 *   - applied    array<string, int>  banner key => banner id (previous snapshot)
	 *   - installed  string[]  module codes that can render (optional)
	 *   - existing   array<string, mixed>|null  the theme's current scheme file
	 *   - name       array<string, string>  fallback theme name for a new file
	 *
	 * @param array<string, mixed> $input
	 *
	 * @return array{ok: bool, errors: array<int, string>, warnings: array<int, string>, document: array<string, mixed>}
	 */
	public static function build(array $input): array {
		$theme = (string)($input['theme'] ?? '');
		$languages = self::languages($input['languages'] ?? array());
		$layout_input = isset($input['layouts']) && is_array($input['layouts']) ? $input['layouts'] : array();
		$banner_input = isset($input['banners']) && is_array($input['banners']) ? $input['banners'] : array();
		$existing = isset($input['existing']) && is_array($input['existing']) ? $input['existing'] : array();
		$installed = self::stringList($input['installed'] ?? array());
		$applied = self::appliedBanners($input['applied'] ?? array());

		$errors = array();
		$warnings = array();
		$layouts = array();
		$used_layout_keys = array();
		$used_instance_keys = array();
		$seen_routes = array();

		$banner_state = array(
			'languages' => $languages,
			'banners' => $banner_input,
			'by_id' => array(),
			'id_to_key' => array(),
			'used_keys' => array(),
			'declared' => array(),
			'existing' => $existing,
			'warnings' => array(),
		);

		foreach ($applied as $key => $id) {
			if ($id > 0 && !isset($banner_state['id_to_key'][$id])) {
				$banner_state['id_to_key'][$id] = self::key($key) !== '' ? self::key($key) : self::slug($key, 'banner-' . $id);
			}
		}

		foreach ($layout_input as $layout_index => $layout) {
			if (!is_array($layout)) {
				continue;
			}

			$layout_names = self::languageMap($layout['names'] ?? array(), $languages);

			$routes = array();

			if (isset($layout['routes']) && is_array($layout['routes'])) {
				foreach ($layout['routes'] as $route) {
					if (!is_string($route)) {
						continue;
					}

					$route = trim($route);

					if (!in_array($route, $routes, true)) {
						$routes[] = $route;
					}
				}
			}

			if ($routes === array()) {
				$warnings[] = 'layout ' . (string)($layout['scheme_key'] ?? $layout_index) . ' has no routes for this store; skipped';
				continue;
			}

			$key_source = self::key($layout['scheme_key'] ?? '');

			if ($key_source === '') {
				$key_source = self::slug(self::firstLabel($layout_names), 'layout-' . (int)($layout['layout_id'] ?? ($layout_index + 1)));
			}

			$layout_key = self::uniqueKey($key_source, $used_layout_keys);

			if ($layout_key !== $key_source) {
				$warnings[] = 'layout key "' . $key_source . '" is used twice; exported as "' . $layout_key . '"';
			}

			if ($layout_names === array()) {
				$layout_names = self::generatedName($layout_key, $languages);
				$warnings[] = 'layout "' . $layout_key . '" has no name; generated from its key';
			}

			$layout_routes = array();

			foreach ($routes as $route) {
				if (isset($seen_routes[$route])) {
					$errors[] = 'route "' . ($route === '' ? '""' : $route) . '" is covered by more than one layout';
					continue;
				}

				$seen_routes[$route] = $layout_key;
				$layout_routes[] = $route;
			}

			if ($layout_routes === array()) {
				continue;
			}

			$modules = array();
			$module_rows = isset($layout['modules']) && is_array($layout['modules']) ? $layout['modules'] : array();

			foreach ($module_rows as $module_index => $module) {
				if (!is_array($module)) {
					continue;
				}

				$code = trim((string)($module['code'] ?? ''));
				$module_id = (int)($module['module_id'] ?? 0);
				$module_key = $code !== '' ? $code : 'module-' . $module_id;

				if ($module_id > 0) {
					if (array_key_exists('found', $module) && !$module['found']) {
						$warnings[] = 'module instance ' . $module_id . ' has no oc_module row; skipped';
						continue;
					}

					if (!array_key_exists('setting', $module) || !is_array($module['setting'])) {
						$warnings[] = 'module instance ' . $module_id . ' has no oc_module row; skipped';
						continue;
					}
				}

				if ($code === '') {
					$warnings[] = 'module entry in layout "' . $layout_key . '" has no code; skipped';
					continue;
				}

				if ($installed !== array() && !in_array($code, $installed, true)) {
					$warnings[] = 'module "' . $code . '" is not installed; skipped';
					continue;
				}

				$position = trim((string)($module['position'] ?? ''));
				$sort = isset($module['sort']) && is_numeric($module['sort']) ? (int)$module['sort'] : (int)$module_index;
				$sort = max(0, min(999, $sort));

				if ($module_id <= 0) {
					$modules[] = array(
						'position' => $position,
						'sort' => $sort,
						'code' => $code,
					);

					continue;
				}

				$setting = $module['setting'];
				$instance_names = self::instanceNames($module, $setting, $languages);
				$instance_key_source = self::key($module['scheme_key'] ?? '');

				if ($instance_key_source === '') {
					$label = self::slug(self::firstLabel($instance_names), '');

					if ($label !== '') {
						$instance_key_source = self::slug($code . '-' . $label, $code . '-' . $module_id);
					} else {
						$instance_key_source = self::slug($code . '-' . $module_id, 'module-' . $module_id);
					}
				}

				$instance_key = self::uniqueKey($instance_key_source, $used_instance_keys);

				if ($instance_key !== $instance_key_source) {
					$warnings[] = 'instance key "' . $instance_key_source . '" is used twice; exported as "' . $instance_key . '"';
				}

				if ($instance_names === array()) {
					$instance_names = self::generatedName($instance_key, $languages);
					$warnings[] = 'instance "' . $instance_key . '" has no name; generated from its key';
				}

				$mapped_setting = self::mapSetting($setting, $languages, $banner_state);

				$modules[] = array(
					'position' => $position,
					'sort' => $sort,
					'code' => $code,
					'instance' => array(
						'key' => $instance_key,
						'name' => $instance_names,
						'setting' => $mapped_setting,
					),
				);
			}

			$layouts[] = array(
				'key' => $layout_key,
				'name' => $layout_names,
				'routes' => $layout_routes,
				'modules' => $modules,
			);
		}

		if ($layouts === array()) {
			$errors[] = 'no layouts with routes to export';
		}

		$warnings = array_merge($warnings, $banner_state['warnings']);
		$warnings = array_values(array_unique($warnings));
		$errors = array_values(array_unique($errors));

		$document = array(
			'version' => Scheme::DOCUMENT_VERSION,
			'theme' => $theme,
			'base' => '',
			'name' => array(),
		);

		$existing_base = $existing['base'] ?? '';

		if (is_string($existing_base)) {
			$document['base'] = $existing_base;
		}

		$existing_name = isset($existing['name']) && is_array($existing['name']) ? $existing['name'] : array();
		$input_name = isset($input['name']) && is_array($input['name']) ? $input['name'] : array();

		if ($existing_name !== array()) {
			$document['name'] = $existing_name;
		} elseif ($input_name !== array()) {
			$document['name'] = $input_name;
		} else {
			$document['name'] = self::generatedName($theme !== '' ? $theme : 'theme', $languages);
		}

		if (isset($existing['zones']) && is_array($existing['zones']) && $existing['zones'] !== array()) {
			$document['zones'] = $existing['zones'];
		}

		$document['banners'] = $banner_state['declared'];
		$document['layout'] = $layouts;

		return array(
			'ok' => $errors === array(),
			'errors' => $errors,
			'warnings' => $warnings,
			'document' => $document,
		);
	}

	/**
	 * Pretty 2-space JSON with a trailing newline (what a theme file holds).
	 *
	 * @param array<string, mixed> $document
	 */
	public static function encode(array $document): string {
		$json = json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		if ($json === false) {
			return "{}\n";
		}

		// JSON_PRETTY_PRINT indents with 4 spaces; split every indent in half.
		$json = preg_replace_callback('/^( +)/m', static function (array $match): string {
			return str_repeat(' ', intdiv(strlen($match[1]), 2));
		}, $json);

		return (string)$json . "\n";
	}

	/**
	 * Slug usable as a layout/instance/banner key.
	 */
	public static function slug(string $text, string $fallback = 'item'): string {
		$text = mb_strtolower(trim($text));

		$text = strtr($text, array(
			'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'ґ' => 'g', 'д' => 'd',
			'е' => 'e', 'ё' => 'yo', 'є' => 'ye', 'ж' => 'zh', 'з' => 'z', 'и' => 'i',
			'і' => 'i', 'ї' => 'yi', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
			'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't',
			'у' => 'u', 'ф' => 'f', 'х' => 'kh', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh',
			'щ' => 'shch', 'ь' => '', 'ъ' => '', 'ы' => 'y', 'э' => 'e', 'ю' => 'yu',
			'я' => 'ya',
		));

		$text = preg_replace('/[^a-z0-9]+/', '-', $text);

		$text = trim((string)$text, '-');

		if (strlen($text) > 60) {
			$text = rtrim(substr($text, 0, 60), '-');
		}

		return $text !== '' ? $text : $fallback;
	}

	/**
	 * @param mixed $value
	 *
	 * @return array<string, int>
	 */
	private static function languages($value): array {
		$languages = array();

		if (!is_array($value)) {
			return $languages;
		}

		foreach ($value as $code => $id) {
			if (is_string($code) && $code !== '') {
				$languages[$code] = (int)$id;
			}
		}

		return $languages;
	}

	/**
	 * @param mixed $value
	 *
	 * @return array<int, string>
	 */
	private static function stringList($value): array {
		if (!is_array($value)) {
			return array();
		}

		$list = array();

		foreach ($value as $entry) {
			if (is_string($entry) && $entry !== '') {
				$list[] = $entry;
			}
		}

		return array_values(array_unique($list));
	}

	/**
	 * Normalizes previous banner bindings (`key => id` or snapshot entries).
	 *
	 * @param mixed $value
	 *
	 * @return array<string, int>
	 */
	private static function appliedBanners($value): array {
		if (!is_array($value)) {
			return array();
		}

		$bindings = array();

		foreach ($value as $key => $entry) {
			$id = is_array($entry) ? (int)($entry['id'] ?? 0) : (int)$entry;

			if ($id > 0 && is_string($key)) {
				$bindings[$key] = $id;
			}
		}

		return $bindings;
	}

	/**
	 * Localized map keyed by language id or code → keyed by code in store order.
	 *
	 * @param mixed                $names
	 * @param array<string, int>   $languages
	 *
	 * @return array<string, string>
	 */
	private static function languageMap($names, array $languages): array {
		if (!is_array($names)) {
			return array();
		}

		$result = array();

		foreach ($languages as $code => $id) {
			$value = null;

			if (array_key_exists($id, $names)) {
				$value = $names[$id];
			} elseif (array_key_exists((string)$id, $names)) {
				$value = $names[(string)$id];
			} elseif (array_key_exists($code, $names)) {
				$value = $names[$code];
			}

			if (is_scalar($value) && trim((string)$value) !== '') {
				$result[$code] = trim((string)$value);
			}
		}

		return $result;
	}

	/**
	 * @param array<string, string> $names
	 */
	private static function firstLabel(array $names): string {
		$first = reset($names);

		return $first === false ? '' : (string)$first;
	}

	/**
	 * @param array<string, int> $languages
	 *
	 * @return array<string, string>
	 */
	private static function generatedName(string $key, array $languages): array {
		$label = ucfirst(trim((string)preg_replace('/[-_]+/', ' ', $key)));
		$code = '';

		foreach ($languages as $language_code => $id) {
			$code = (string)$language_code;
			break;
		}

		if ($code === '') {
			$code = 'en-gb';
		}

		return array($code => $label !== '' ? $label : $key);
	}

	/**
	 * Instance names from the explicit input, setting translations or row name.
	 *
	 * @param array<string, mixed>  $module
	 * @param array<string, mixed>  $setting
	 * @param array<string, int>    $languages
	 *
	 * @return array<string, string>
	 */
	private static function instanceNames(array $module, array $setting, array $languages): array {
		$sources = array();

		if (isset($module['names'])) {
			$sources[] = $module['names'];
		}

		if (isset($module['name'])) {
			$sources[] = $module['name'];
		}

		if (isset($setting['name_translation'])) {
			$sources[] = $setting['name_translation'];
		}

		if (isset($setting['name'])) {
			$sources[] = $setting['name'];
		}

		foreach ($sources as $source) {
			if (is_array($source)) {
				$names = self::languageMap($source, $languages);
			} elseif (is_scalar($source) && trim((string)$source) !== '') {
				$code = '';

				foreach ($languages as $language_code => $id) {
					$code = (string)$language_code;
					break;
				}

				if ($code === '') {
					$code = 'en-gb';
				}

				$names = array($code => trim((string)$source));
			} else {
				$names = array();
			}

			if ($names !== array()) {
				return $names;
			}
		}

		return array();
	}

	/**
	 * Maps module settings: strips name fields, language ids → codes, banner ids
	 * → `$banner:<key>` and declares every banner it references.
	 *
	 * @param array<string, mixed>  $setting
	 * @param array<string, int>    $languages
	 * @param array<string, mixed>  $banner_state
	 *
	 * @return array<string, mixed>
	 */
	private static function mapSetting(array $setting, array $languages, array &$banner_state): array {
		$mapped = array();

		foreach ($setting as $key => $value) {
			$key = (string)$key;

			if ($key === 'name' || $key === 'name_translation') {
				continue;
			}

			$value = self::reverseLanguageMap($value, $languages);

			if ($key === 'banner_id' && self::isBannerId($value)) {
				$mapped[$key] = '$banner:' . self::bannerKey((int)$value, $banner_state);
			} else {
				$mapped[$key] = self::mapBannerReferences($value, $banner_state);
			}
		}

		return $mapped;
	}

	/**
	 * Reverses `mapLanguageKeys()` of the importer for a setting value.
	 *
	 * @param mixed              $value
	 * @param array<string, int> $languages
	 *
	 * @return mixed
	 */
	private static function reverseLanguageMap($value, array $languages) {
		if (!is_array($value) || $value === array()) {
			return $value;
		}

		$by_id = array();

		foreach ($languages as $code => $id) {
			$by_id[$id] = $code;
		}

		$mapped = array();

		foreach ($value as $key => $entry) {
			if (is_string($key) && isset($languages[$key])) {
				$mapped[$key] = $entry;
				continue;
			}

			if (isset($by_id[(int)$key]) && (string)(int)$key === (string)$key) {
				$mapped[$by_id[(int)$key]] = $entry;
				continue;
			}

			return $value;
		}

		// Keep the store's language order when the map covers all of them.
		$ordered = array();

		foreach ($languages as $code => $id) {
			if (array_key_exists($code, $mapped)) {
				$ordered[$code] = $mapped[$code];
			}
		}

		return $ordered;
	}

	/**
	 * Replaces every numeric `banner_id` in a setting tree with `$banner:<key>`.
	 *
	 * @param mixed             $value
	 * @param array<string, mixed> $banner_state
	 *
	 * @return mixed
	 */
	private static function mapBannerReferences($value, array &$banner_state) {
		if (!is_array($value)) {
			return $value;
		}

		$mapped = array();

		foreach ($value as $key => $entry) {
			if ($key === 'banner_id' && self::isBannerId($entry)) {
				$banner_id = (int)$entry;
				$key_name = self::bannerKey($banner_id, $banner_state);
				$mapped[$key] = '$banner:' . $key_name;
				continue;
			}

			$mapped[$key] = self::mapBannerReferences($entry, $banner_state);
		}

		return $mapped;
	}

	/**
	 * @param mixed $value
	 */
	private static function isBannerId($value): bool {
		if (is_int($value)) {
			return $value > 0;
		}

		if (!is_string($value)) {
			return false;
		}

		$value = trim($value);

		return $value !== '' && ctype_digit($value) && (int)$value > 0;
	}

	/**
	 * Resolves (and declares) the banner key for a numeric banner id.
	 *
	 * @param array<string, mixed> $banner_state
	 */
	private static function bannerKey(int $banner_id, array &$banner_state): string {
		if (isset($banner_state['by_id'][$banner_id])) {
			return (string)$banner_state['by_id'][$banner_id];
		}

		$languages = $banner_state['languages'];
		$names = self::bannerNames($banner_id, $banner_state['banners'], $languages);

		if ($names === array()) {
			$banner_state['warnings'][] = 'banner ' . $banner_id . ' has no descriptions; exported as a generic key';
		}

		$snapshot_key = isset($banner_state['id_to_key'][$banner_id]) ? (string)$banner_state['id_to_key'][$banner_id] : '';
		$key_source = $snapshot_key !== '' ? $snapshot_key : self::slug(self::firstLabel($names), 'banner-' . $banner_id);
		$key = self::uniqueKey($key_source, $banner_state['used_keys']);

		if ($key !== $key_source) {
			$banner_state['warnings'][] = 'banner key "' . $key_source . '" is used twice; exported as "' . $key . '"';
		}

		if ($names === array()) {
			$names = self::generatedName($key, $languages);
		}

		$existing_banners = isset($banner_state['existing']['banners']) && is_array($banner_state['existing']['banners'])
			? $banner_state['existing']['banners']
			: array();
		$existing_required = !empty($existing_banners[$key]['required']);
		$existing_width = isset($existing_banners[$key]['width']) && is_numeric($existing_banners[$key]['width']) ? (int)$existing_banners[$key]['width'] : 0;
		$existing_height = isset($existing_banners[$key]['height']) && is_numeric($existing_banners[$key]['height']) ? (int)$existing_banners[$key]['height'] : 0;
		$existing_portrait_width = isset($existing_banners[$key]['portrait_width']) && is_numeric($existing_banners[$key]['portrait_width']) ? (int)$existing_banners[$key]['portrait_width'] : 0;
		$existing_portrait_height = isset($existing_banners[$key]['portrait_height']) && is_numeric($existing_banners[$key]['portrait_height']) ? (int)$existing_banners[$key]['portrait_height'] : 0;

		$declaration = array(
			'name' => $names,
			'required' => (bool)$existing_required,
		);

		if ($existing_width > 0 && $existing_height > 0) {
			$declaration['width'] = $existing_width;
			$declaration['height'] = $existing_height;

			if ($existing_portrait_width > 0 && $existing_portrait_height > 0) {
				$declaration['portrait_width'] = $existing_portrait_width;
				$declaration['portrait_height'] = $existing_portrait_height;
			}
		}

		$banner_state['declared'][$key] = $declaration;
		$banner_state['by_id'][$banner_id] = $key;

		return $key;
	}

	/**
	 * Localized banner names by language code.
	 *
	 * @param array<int, mixed>  $banners
	 * @param array<string, int> $languages
	 *
	 * @return array<string, string>
	 */
	private static function bannerNames(int $banner_id, array $banners, array $languages): array {
		if (!isset($banners[$banner_id]) || !is_array($banners[$banner_id])) {
			return array();
		}

		$banner = $banners[$banner_id];
		$names = array();

		if (isset($banner['descriptions']) && is_array($banner['descriptions'])) {
			foreach ($banner['descriptions'] as $language => $description) {
				if (is_array($description)) {
					$description = $description['name'] ?? '';
				}

				if (!is_scalar($description) || trim((string)$description) === '') {
					continue;
				}

				if (is_string($language) && isset($languages[$language])) {
					$names[$language] = trim((string)$description);
				} else {
					$names[(int)$language] = trim((string)$description);
				}
			}
		}

		$localized = self::languageMap($names, $languages);

		if ($localized === array() && isset($banner['name']) && is_scalar($banner['name']) && trim((string)$banner['name']) !== '') {
			$code = '';

			foreach ($languages as $language_code => $id) {
				$code = (string)$language_code;
				break;
			}

			$localized[$code !== '' ? $code : 'en-gb'] = trim((string)$banner['name']);
		}

		return $localized;
	}

	/**
	 * @param mixed $value
	 */
	private static function key($value): string {
		if (!is_string($value)) {
			return '';
		}

		$value = trim($value);

		if ($value === '' || strlen($value) > 64 || preg_match('/^[a-z0-9_-]+$/', $value) !== 1) {
			return '';
		}

		return $value;
	}

	/**
	 * @param array<string, bool> $used
	 */
	private static function uniqueKey(string $base, array &$used): string {
		$base = self::slug($base, 'item');

		if (strlen($base) > 64) {
			$base = rtrim(substr($base, 0, 64), '-');
		}

		$key = $base;
		$suffix = 2;

		while (isset($used[$key])) {
			$marker = '-' . $suffix;
			$key = substr($base, 0, 64 - strlen($marker)) . $marker;
			$suffix++;
		}

		$used[$key] = true;

		return $key;
	}
}
