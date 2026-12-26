<?php
/**
 * DockerCart theme page scheme — document format and validator.
 *
 * A paid theme ships `catalog/view/theme/<directory>/scheme.json`: the page
 * composition its demo shows (which layouts exist, which routes they cover and
 * which modules sit in which zone). The store applies it from
 * Design → Theme Schemes; `Dockercart\Theme\Importer` writes it to the database.
 *
 * This class is deliberately pure: no database, no registry, no filesystem
 * beyond the file it is asked to read. The importer and `module-packager.php`
 * both validate through the same code, so a package that builds always applies,
 * and the rules exist exactly once.
 *
 * Validation returns errors (the document must not be applied or built) and
 * warnings (usable, but the store may render less than the demo — a module that
 * is not installed, a zone the theme's template does not draw). Language codes,
 * installed module codes, theme directories and the theme's own templates are
 * injected by the caller, because only it knows the store (or the repository
 * being packaged).
 *
 * @package    DockerCart
 * @subpackage Theme
 */

declare(strict_types=1);

namespace Dockercart\Theme;

use Dockercart\Layout\RouteConfig;

final class Scheme {
	/** File a theme keeps at its root. */
	public const FILE = 'scheme.json';

	/** Document schema version this class understands. */
	public const DOCUMENT_VERSION = 1;

	/**
	 * Layout zones a scheme may use. `oc_layout_module.position` is varchar(14)
	 * and the storefront renders exactly these four, so inventing a fifth zone
	 * needs a core change (docs/guide.md, "Theme page schemes").
	 */
	public const POSITIONS = RouteConfig::POSITIONS;

	/** Visibility values of `zones.<route>.responsive`. */
	public const RESPONSIVE = RouteConfig::RESPONSIVE;

	/** Longest key accepted for a layout/instance id (column width, readability). */
	private const KEY_MAX = 64;

	/**
	 * Reads and validates a scheme file.
	 *
	 * `$context` (all optional):
	 *   - theme     string   expected theme directory (`boston`)
	 *   - themes    string[] known theme directories (validates `base`)
	 *   - languages string[] language codes the store/repository knows
	 *   - modules   string[] module codes that can be rendered (skip warnings)
	 *   - templates string[] routes the theme ships its own template for
	 *
	 * @param array<string, mixed> $context
	 *
	 * @return array{ok: bool, errors: array<int, string>, warnings: array<int, string>, document: array<string, mixed>}
	 */
	public static function read(string $file, array $context = array()): array {
		if (!is_file($file) || !is_readable($file)) {
			return self::result(array(), array('scheme file not found: ' . $file), array());
		}

		$raw = file_get_contents($file);

		if ($raw === false) {
			return self::result(array(), array('scheme file is not readable: ' . $file), array());
		}

		$data = json_decode($raw, true);

		if (!is_array($data)) {
			return self::result(array(), array('invalid JSON in ' . $file . ': ' . json_last_error_msg()), array());
		}

		return self::validate($data, $context);
	}

	/**
	 * Validates a decoded document and returns it normalized.
	 *
	 * Normalization fills the defaults the importer relies on (missing `base` is
	 * `''`, module `sort` defaults to the array index, an instance without a
	 * `setting` gets an empty one), so callers never branch on absent keys.
	 *
	 * @param array<string, mixed> $data
	 * @param array<string, mixed> $context
	 *
	 * @return array{ok: bool, errors: array<int, string>, warnings: array<int, string>, document: array<string, mixed>}
	 */
	public static function validate(array $data, array $context = array()): array {
		$report = new Report();

		$languages = self::stringList($context['languages'] ?? null);
		$modules = self::stringList($context['modules'] ?? null);
		$themes = self::stringList($context['themes'] ?? null);
		$templates = self::stringList($context['templates'] ?? null);

		$document = array(
			'version' => 0,
			'theme' => '',
			'base' => '',
			'name' => array(),
			'zones' => array(),
			'banners' => array(),
			'layout' => array(),
		);

		// ── version / theme / base ──────────────────────────────────────────
		$version = isset($data['version']) && is_numeric($data['version']) ? (int)$data['version'] : 0;

		if ($version !== self::DOCUMENT_VERSION) {
			$report->error(sprintf('unsupported document version "%s" (expected %d)', self::scalarLabel($data['version'] ?? null), self::DOCUMENT_VERSION));
		} else {
			$document['version'] = $version;
		}

		$theme = isset($data['theme']) ? self::keyString($data['theme']) : '';

		if ($theme === '') {
			$report->error('theme must be the theme directory name');
		} else {
			$document['theme'] = $theme;
		}

		if (isset($context['theme']) && is_string($context['theme']) && $context['theme'] !== '' && $theme !== $context['theme']) {
			$report->error(sprintf('theme "%s" does not match the package directory "%s"', $theme, $context['theme']));
		}

		if (isset($data['base']) && $data['base'] !== '') {
			$base = self::keyString($data['base']);

			if ($base === '') {
				$report->error('base must be a theme directory name or an empty string');
			} elseif ($base === $theme) {
				$report->error('base must not be the theme itself');
			} elseif ($themes !== array() && !in_array($base, $themes, true)) {
				$report->error(sprintf('base "%s" is not an installed theme directory', $base));
			} else {
				$document['base'] = $base;
			}
		}

		// ── name ────────────────────────────────────────────────────────────
		$document['name'] = self::languageMap($data['name'] ?? null, 'name', $report, $languages, false);

		// ── banners ─────────────────────────────────────────────────────────
		if (isset($data['banners'])) {
			if (!is_array($data['banners'])) {
				$report->error('banners must be an object');
			} else {
				foreach ($data['banners'] as $key => $banner) {
					$key = self::keyString($key);

					if ($key === '') {
						$report->error('banners keys must be [a-z0-9_-]');
						continue;
					}

					if (!is_array($banner)) {
						$report->error('banners.' . $key . ' must be an object');
						continue;
					}

					$name = self::languageMap($banner['name'] ?? null, 'banners.' . $key . '.name', $report, $languages, true);

					if ($name === array()) {
						continue;
					}

					$size = self::bannerSize($banner, 'banners.' . $key, $report);

					$document['banners'][$key] = array(
						'name' => $name,
						'required' => !empty($banner['required']),
						'width' => $size['width'],
						'height' => $size['height'],
						'portrait_width' => $size['portrait_width'],
						'portrait_height' => $size['portrait_height'],
					);
				}
			}
		}

		// ── zones ───────────────────────────────────────────────────────────
		if (isset($data['zones'])) {
			if (!is_array($data['zones'])) {
				$report->error('zones must be an object keyed by route');
			} else {
				foreach ($data['zones'] as $route => $zone) {
					$route = self::routeString($route);

					if ($route === null) {
						$report->error('zones keys must be route patterns');
						continue;
					}

					if (!is_array($zone)) {
						$report->error('zones.' . self::routeLabel($route) . ' must be an object with positions');
						continue;
					}

					$positions = self::positionList($zone['positions'] ?? null, 'zones.' . self::routeLabel($route) . '.positions', $report);

					if ($positions === array()) {
						continue;
					}

					$responsive = array();

					if (isset($zone['responsive'])) {
						if (!is_array($zone['responsive'])) {
							$report->error('zones.' . self::routeLabel($route) . '.responsive must be an object');
						} else {
							foreach ($zone['responsive'] as $position => $value) {
								if (!in_array($position, $positions, true)) {
									$report->error('zones.' . self::routeLabel($route) . '.responsive.' . $position . ' must name a declared position');
								} elseif (!is_string($value) || !in_array($value, self::RESPONSIVE, true)) {
									$report->error('zones.' . self::routeLabel($route) . '.responsive.' . $position . ' must be lg_only or always');
								} else {
									$responsive[$position] = $value;
								}
							}
						}
					}

					self::validateZoneWidth($route, $positions, $templates, $report);

					$document['zones'][$route] = array(
						'positions' => $positions,
						'responsive' => $responsive,
					);
				}
			}
		}

		// ── layouts ─────────────────────────────────────────────────────────
		if (!isset($data['layout']) || !is_array($data['layout']) || $data['layout'] === array()) {
			$report->error('layout must be a non-empty list');
		} else {
			$layout_keys = array();
			$instance_keys = array();
			$routes = array();

			foreach (array_values($data['layout']) as $index => $layout) {
				$path = 'layout[' . $index . ']';

				if (!is_array($layout)) {
					$report->error($path . ' must be an object');
					continue;
				}

				$key = isset($layout['key']) ? self::keyString($layout['key']) : '';

				if ($key === '') {
					$report->error($path . '.key must be [a-z0-9_-]');
				} elseif (isset($layout_keys[$key])) {
					$report->error($path . '.key "' . $key . '" is used twice');
				} else {
					$layout_keys[$key] = true;
				}

				$name = self::languageMap($layout['name'] ?? null, $path . '.name', $report, $languages, true);

				$layout_routes = array();

				if (!isset($layout['routes']) || !is_array($layout['routes']) || $layout['routes'] === array()) {
					$report->error($path . '.routes must be a non-empty list');
				} else {
					foreach ($layout['routes'] as $route) {
						$route = is_string($route) ? self::routeString($route) : null;

						if ($route === null) {
							$report->error($path . '.routes entries must be route patterns');
						} elseif (isset($routes[$route])) {
							$report->error($path . '.routes: "' . $route . '" is already covered by layout "' . $routes[$route] . '"');
						} else {
							$routes[$route] = $key;
							$layout_routes[] = $route;
						}
					}
				}

				$layout_modules = array();

				if (isset($layout['modules'])) {
					if (!is_array($layout['modules'])) {
						$report->error($path . '.modules must be a list');
					} else {
						foreach (array_values($layout['modules']) as $module_index => $module) {
							$module_path = $path . '.modules[' . $module_index . ']';

							$normalized = self::validateModule($module, $module_path, $module_index, $layout_routes, $document, $instance_keys, $modules, $languages, $report);

							if ($normalized !== null) {
								$layout_modules[] = $normalized;
							}
						}
					}
				}

				if ($key !== '' && $name !== array()) {
					$document['layout'][] = array(
						'key' => $key,
						'name' => $name,
						'routes' => $layout_routes,
						'modules' => $layout_modules,
					);
				}
			}
		}

		// Banner keys a module references must be declared, and declared banners
		// nobody uses are dead weight (a warning, not an error: a theme may ship
		// one for a later page).
		$references = self::bannerReferences($data);
		$declared = array_keys($document['banners']);

		foreach ($references as $key) {
			if (!in_array($key, $declared, true)) {
				$report->error('$banner:' . $key . ' is not declared under banners');
			}
		}

		foreach ($declared as $key) {
			if (!in_array($key, $references, true)) {
				$report->warning('banners.' . $key . ' is declared but no module references it');
			}
		}

		return self::result($document, $report->errors, $report->warnings);
	}

	/**
	 * Optional banner size pairs (`width`/`height` for the primary orientation and
	 * `portrait_width`/`portrait_height` for an explicit portrait variant,
	 * positive integers).
	 *
	 * Each pair must be present together; absent pairs normalize to 0 × 0.
	 * A portrait pair without the primary pair is refused — consumers treat an
	 * absent portrait pair as unset (no implicit portrait size).
	 *
	 * @param array<string, mixed> $banner
	 *
	 * @return array{width: int, height: int, portrait_width: int, portrait_height: int}
	 */
	private static function bannerSize(array $banner, string $path, Report $report): array {
		$has_width = array_key_exists('width', $banner);
		$has_height = array_key_exists('height', $banner);
		$has_portrait_width = array_key_exists('portrait_width', $banner);
		$has_portrait_height = array_key_exists('portrait_height', $banner);

		if (!$has_width && !$has_height && !$has_portrait_width && !$has_portrait_height) {
			return array('width' => 0, 'height' => 0, 'portrait_width' => 0, 'portrait_height' => 0);
		}

		$size = array('width' => 0, 'height' => 0, 'portrait_width' => 0, 'portrait_height' => 0);

		if ($has_width || $has_height) {
			if (!$has_width || !$has_height) {
				$report->error($path . ' must declare both width and height');
			} else {
				$landscape = self::bannerSizePair($banner, 'width', 'height', $path, $report);

				if ($landscape !== null) {
					$size['width'] = $landscape['width'];
					$size['height'] = $landscape['height'];
				}
			}
		}

		if ($has_portrait_width || $has_portrait_height) {
			if (!$has_portrait_width || !$has_portrait_height) {
				$report->error($path . ' must declare both portrait_width and portrait_height');
			} elseif (!$has_width || !$has_height) {
				$report->error($path . ' must declare width and height together with portrait_width and portrait_height');
			} else {
				$portrait = self::bannerSizePair($banner, 'portrait_width', 'portrait_height', $path, $report);

				if ($portrait !== null) {
					$size['portrait_width'] = $portrait['width'];
					$size['portrait_height'] = $portrait['height'];
				}
			}
		}

		return $size;
	}

	/**
	 * Positive integer width/height pair (both keys already known present).
	 *
	 * @param array<string, mixed> $banner
	 *
	 * @return array{width: int, height: int}|null
	 */
	private static function bannerSizePair(array $banner, string $width_field, string $height_field, string $path, Report $report): ?array {
		$values = array('width' => 0, 'height' => 0);
		$valid = true;

		foreach (array('width' => $width_field, 'height' => $height_field) as $slot => $field) {
			$value = $banner[$field];

			if (!is_int($value) || $value <= 0 || $value > \Dockercart\Theme\BannerSizes::MAX_PIXELS) {
				$report->error($path . '.' . $field . ' must be a positive integer up to ' . \Dockercart\Theme\BannerSizes::MAX_PIXELS);
				$valid = false;

				continue;
			}

			$values[$slot] = $value;
		}

		return $valid ? $values : null;
	}

	/**
	 * Validates one module entry and returns it normalized (null on error).
	 *
	 * @param mixed                       $module
	 * @param array<int, string>          $layout_routes
	 * @param array<string, mixed>        $document      zones/banners already parsed
	 * @param array<string, bool>         $instance_keys document-wide uniqueness
	 * @param array<int, string>          $modules
	 * @param array<int, string>          $languages
	 *
	 * @return array<string, mixed>|null
	 */
	private static function validateModule($module, string $path, int $index, array $layout_routes, array $document, array &$instance_keys, array $modules, array $languages, Report $report): ?array {
		if (!is_array($module)) {
			$report->error($path . ' must be an object');

			return null;
		}

		$position = isset($module['position']) ? (string)$module['position'] : '';

		if (!in_array($position, self::POSITIONS, true)) {
			$report->error($path . '.position must be one of ' . implode(', ', self::POSITIONS));
		} elseif (!self::positionDrawn($layout_routes, $document['zones'], $position)) {
			$report->warning($path . '.position "' . $position . '" is not drawn on ' . implode(', ', $layout_routes));
		}

		$code = isset($module['code']) ? self::codeString($module['code']) : '';

		if ($code === '') {
			$report->error($path . '.code must be a module code');

			return null;
		}

		if ($modules !== array() && !in_array($code, $modules, true)) {
			$report->warning($path . '.code "' . $code . '" is not installed here; the module is skipped on apply');
		}

		$sort = $index;

		if (isset($module['sort'])) {
			if (!is_numeric($module['sort'])) {
				$report->error($path . '.sort must be a number');
			} else {
				$sort = (int)$module['sort'];
			}
		}

		$entry = array(
			'position' => $position,
			'sort' => max(0, min(999, $sort)),
			'code' => $code,
			'instance' => null,
		);

		if (isset($module['instance'])) {
			$instance = $module['instance'];

			if (!is_array($instance)) {
				$report->error($path . '.instance must be an object');

				return $entry;
			}

			$key = isset($instance['key']) ? self::keyString($instance['key']) : '';

			if ($key === '') {
				$report->error($path . '.instance.key must be [a-z0-9_-]');
			} elseif (isset($instance_keys[$key])) {
				$report->error($path . '.instance.key "' . $key . '" is used twice');
			} else {
				$instance_keys[$key] = true;
			}

			$instance_name = self::languageMap($instance['name'] ?? null, $path . '.instance.name', $report, $languages, true);

			$setting = array();

			if (isset($instance['setting'])) {
				if (!is_array($instance['setting'])) {
					$report->error($path . '.instance.setting must be an object');
				} else {
					$setting = self::normalizeSetting($instance['setting'], $path . '.instance.setting', $report);
				}
			}

			if ($key !== '' && $instance_name !== array()) {
				$entry['instance'] = array(
					'key' => $key,
					'name' => $instance_name,
					'setting' => $setting,
				);
			}
		}

		return $entry;
	}

	/**
	 * Normalizes module settings and validates `$banner:` references.
	 *
	 * @param array<string, mixed> $setting
	 *
	 * @return array<string, mixed>
	 */
	private static function normalizeSetting(array $setting, string $path, Report $report): array {
		$normalized = array();

		foreach ($setting as $name => $value) {
			$name = (string)$name;

			if (is_string($value) && str_starts_with($value, '$')) {
				if (!str_starts_with($value, '$banner:')) {
					$report->error($path . '.' . $name . ' uses an unknown reference "' . $value . '"');

					continue;
				}

				$normalized[$name] = $value;

				continue;
			}

			$normalized[$name] = $value;
		}

		return $normalized;
	}

	/**
	 * Whether any of the layout's routes declares (and therefore draws) a zone.
	 *
	 * Unknown routes have no `zones` entry: the theme then renders whatever the
	 * vertical default is, so the position is accepted without a warning.
	 *
	 * @param array<int, string>                  $layout_routes
	 * @param array<string, array<string, mixed>> $zones
	 */
	private static function positionDrawn(array $layout_routes, array $zones, string $position): bool {
		$declared = false;

		foreach ($layout_routes as $route) {
			if (!isset($zones[$route])) {
				return true;
			}

			$declared = true;

			if (in_array($position, $zones[$route]['positions'], true)) {
				return true;
			}
		}

		return !$declared;
	}

	/**
	 * A theme may only add zones a route does not render in the platform default
	 * when it ships that route's template (see RouteConfig).
	 *
	 * @param array<int, string> $positions
	 * @param array<int, string> $templates
	 */
	private static function validateZoneWidth(string $route, array $positions, array $templates, Report $report): void {
		$base = RouteConfig::forRoute($route);
		$added = array_diff($positions, $base['positions']);

		if ($added === array()) {
			return;
		}

		$message = 'zones.' . self::routeLabel($route) . ' adds ' . implode(', ', $added) . ' which the platform default does not render there';

		if ($templates === array()) {
			$report->warning($message . '; the theme must ship template/' . $route . '.twig');

			return;
		}

		if (!in_array($route, $templates, true)) {
			$report->error($message . '; ship template/' . $route . '.twig or drop the zone');
		}
	}

	/**
	 * Every `$banner:<key>` reference in the document, in document order.
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return array<int, string>
	 */
	private static function bannerReferences(array $data): array {
		$references = array();

		array_walk_recursive($data, static function ($value) use (&$references): void {
			if (is_string($value) && str_starts_with($value, '$banner:')) {
				$references[] = substr($value, strlen('$banner:'));
			}
		});

		return array_values(array_unique($references));
	}

	/**
	 * Language-code => text map (`name`, localized settings).
	 *
	 * @param mixed              $value
	 * @param array<int, string> $languages
	 *
	 * @return array<string, string>
	 */
	private static function languageMap($value, string $path, Report $report, array $languages, bool $required): array {
		if ($value === null) {
			if ($required) {
				$report->error($path . ' is required');
			}

			return array();
		}

		if ($value === array()) {
			$report->error($required ? $path . ' has no usable language entry' : $path . ' must be an object keyed by language code');

			return array();
		}

		if (!is_array($value)) {
			$report->error($path . ' must be an object keyed by language code');

			return array();
		}

		$map = array();

		foreach ($value as $code => $text) {
			$code = is_string($code) ? trim($code) : '';

			if (!preg_match('/^[a-z]{2}(-[a-z]{2,4})?$/i', $code)) {
				$report->error($path . ' has an invalid language code "' . $code . '"');
			} elseif (!is_string($text) || trim($text) === '') {
				$report->error($path . '.' . $code . ' must be a non-empty string');
			} else {
				$map[$code] = trim($text);
			}

			if ($languages !== array() && $code !== '' && !in_array($code, $languages, true)) {
				$report->warning($path . '.' . $code . ' is not a language this store knows');
			}
		}

		if ($required && $map === array()) {
			$report->error($path . ' has no usable language entry');
		}

		return $map;
	}

	/**
	 * @param mixed $value
	 *
	 * @return array<int, string>
	 */
	private static function positionList($value, string $path, Report $report): array {
		if (!is_array($value) || $value === array()) {
			$report->error($path . ' must be a non-empty list of positions');

			return array();
		}

		$positions = array();

		foreach ($value as $position) {
			if (!is_string($position) || !in_array($position, self::POSITIONS, true)) {
				$report->error($path . ' entries must be one of ' . implode(', ', self::POSITIONS));
			} elseif (in_array($position, $positions, true)) {
				$report->error($path . ' lists "' . $position . '" twice');
			} else {
				$positions[] = $position;
			}
		}

		return $positions;
	}

	/**
	 * Route pattern (`common/home`, `account/%`); null when invalid.
	 *
	 * The empty string is a valid pattern: `oc_layout_route` uses it for the
	 * store's Default layout.
	 *
	 * @param mixed $route
	 */
	private static function routeString($route): ?string {
		if (!is_string($route)) {
			return null;
		}

		$route = trim($route);

		if ($route === '') {
			return '';
		}

		return preg_match('#^[a-z0-9_/%-]+$#', $route) === 1 ? $route : null;
	}

	/**
	 * @param mixed $value
	 */
	private static function keyString($value): string {
		if (!is_string($value)) {
			return '';
		}

		$value = trim($value);

		if ($value === '' || strlen($value) > self::KEY_MAX || preg_match('/^[a-z0-9_-]+$/', $value) !== 1) {
			return '';
		}

		return $value;
	}

	/**
	 * Module code: letters, digits, `_`.
	 *
	 * @param mixed $value
	 */
	private static function codeString($value): string {
		if (!is_string($value)) {
			return '';
		}

		$value = trim($value);

		return preg_match('/^[a-z0-9_]+$/', $value) === 1 ? $value : '';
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
	 * Human-readable label for a route key (the empty pattern included).
	 */
	private static function routeLabel(string $route): string {
		return $route === '' ? '""' : $route;
	}

	/**
	 * Debug label of a raw JSON value for error messages.
	 *
	 * @param mixed $value
	 */
	private static function scalarLabel($value): string {
		if (is_scalar($value)) {
			return (string)$value;
		}

		return gettype($value);
	}

	/**
	 * @param array<string, mixed> $document
	 * @param array<int, string>   $errors
	 * @param array<int, string>   $warnings
	 *
	 * @return array{ok: bool, errors: array<int, string>, warnings: array<int, string>, document: array<string, mixed>}
	 */
	private static function result(array $document, array $errors, array $warnings): array {
		return array(
			'ok' => $errors === array(),
			'errors' => array_values($errors),
			'warnings' => array_values($warnings),
			'document' => $document,
		);
	}
}
