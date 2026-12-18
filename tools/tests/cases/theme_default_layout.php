<?php
/**
 * Theme activation — the store default layout follows the active theme.
 *
 * `config_layout_id` is one row per store, not per theme: after switching
 * themes a value left from the previous theme is ignored by the storefront
 * resolver and shown as a foreign fallback in the settings selector. On
 * activation the controllers re-home it to the new theme's own default layout
 * while keeping any selection already inside the active theme.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Layout\Options;

return array(
	'theme default: the scheme default bound to the store empty route wins' => static function (): void {
		$layouts = array(
			array('layout_id' => 4, 'theme' => 'dallas', 'scheme_key' => ''),
			array('layout_id' => 59, 'theme' => 'boston', 'scheme_key' => 'homepage'),
			array('layout_id' => 62, 'theme' => 'boston', 'scheme_key' => 'default'),
			array('layout_id' => 63, 'theme' => 'boston', 'scheme_key' => 'manufacturer'),
		);
		$routes = array(
			array('layout_id' => 4, 'store_id' => 0, 'route' => ''),
			array('layout_id' => 59, 'store_id' => 0, 'route' => ''),
			array('layout_id' => 62, 'store_id' => 0, 'route' => ''),
			array('layout_id' => 63, 'store_id' => 0, 'route' => 'product/manufacturer'),
			array('layout_id' => 62, 'store_id' => 1, 'route' => 'product/product'),
		);

		Assert::same(62, Options::defaultLayoutId($layouts, $routes, 'boston', 0), 'the active theme scheme default wins');
		Assert::same(4, Options::defaultLayoutId($layouts, $routes, 'dallas', 0), 'another theme has its own empty-route legacy default');
		Assert::same(0, Options::defaultLayoutId($layouts, $routes, '', 0), 'no theme means no default');
	},

	'theme default: a re-homed legacy row (no scheme_key) bound to the empty route is used' => static function (): void {
		$layouts = array(
			array('layout_id' => 11, 'theme' => 'dallas', 'scheme_key' => ''),
			array('layout_id' => 10, 'theme' => 'dallas', 'scheme_key' => ''),
			array('layout_id' => 12, 'theme' => 'dallas', 'scheme_key' => 'search'),
		);
		$routes = array(
			array('layout_id' => 11, 'store_id' => 0, 'route' => ''),
			array('layout_id' => 10, 'store_id' => 0, 'route' => ''),
			array('layout_id' => 12, 'store_id' => 0, 'route' => 'product/search'),
			array('layout_id' => 12, 'store_id' => 1, 'route' => ''),
		);

		Assert::same(10, Options::defaultLayoutId($layouts, $routes, 'dallas', 0), 'lowest id among empty-route legacy rows');
	},

	'theme default: without an empty-route binding only a scheme default row counts' => static function (): void {
		$layouts = array(
			array('layout_id' => 59, 'theme' => 'boston', 'scheme_key' => 'homepage'),
			array('layout_id' => 62, 'theme' => 'boston', 'scheme_key' => 'default'),
		);

		Assert::same(62, Options::defaultLayoutId($layouts, array(), 'boston', 0), 'the scheme default row is returned without a binding');
		Assert::same(0, Options::defaultLayoutId(array(array('layout_id' => 59, 'theme' => 'boston', 'scheme_key' => 'homepage')), array(), 'boston', 0), 'a non-default layout is never promoted');
		Assert::same(0, Options::defaultLayoutId(array(), array(), 'boston', 0), 'an empty theme has no default');
	},

	'theme default: activation repoints a foreign config_layout_id after the scheme apply' => static function (): void {
		$setting = repo_file('upload/admin/controller/setting/setting.php');
		Assert::contains("\$activation = \$new_theme !== '' && \$new_theme !== \$old_theme;", $setting, 'setting/setting derives activation from the theme change');
		Assert::contains('alignDefaultLayout($new_theme, 0, isset($report[\'theme\']) ? (string)$report[\'theme\'] : \'\')', $setting, 'setting/setting aligns after the scheme apply');
		$apply = strpos($setting, 'applyForTheme(');
		$align = strpos($setting, 'alignDefaultLayout(');
		Assert::true($apply !== false && $align !== false && $align > $apply, 'alignment runs after applyForTheme');

		$store = repo_file('upload/admin/controller/setting/store.php');
		Assert::contains("\$report = \$this->model_design_theme_scheme->applyForTheme(\$code, \$store_id, \$activation, \$updated);", $store, 'setting/store applies with activation');
		Assert::contains('if ($activation) {', $store, 'setting/store gates alignment on activation');
		Assert::contains('alignDefaultLayout($code, $store_id, isset($report[\'theme\']) ? (string)$report[\'theme\'] : \'\')', $store, 'setting/store aligns the saved default');
	},

	'theme default: the model aligns only a foreign or missing default and keeps an in-theme selection' => static function (): void {
		$model = repo_file('upload/admin/model/design/theme_scheme.php');
		Assert::contains('public function alignDefaultLayout(string $code, int $store_id, string $directory = \'\'): void', $model, 'the model owns alignment');
		Assert::contains('if (is_array($row) && !empty($row[\'layout_id\']) && (string)$row[\'theme\'] === $directory) {', $model, 'a selection inside the active theme returns early');
		Assert::contains('getDefaultLayoutForTheme($directory, $store_id)', $model, 'it resolves the new theme default');
		Assert::contains("updateSetting('config', array('config_layout_id' => \$target), \$store_id)", $model, 'it writes only config_layout_id for that store');

		$layout = repo_file('upload/admin/model/design/layout.php');
		Assert::contains('public function getDefaultLayoutForTheme(string $theme, int $store_id = 0): ?array', $layout, 'the layout model exposes the default lookup');
		Assert::contains('\\Dockercart\\Layout\\Options::defaultLayoutId($layouts, $routes->rows, $theme, $store_id)', $layout, 'it delegates selection to the pure options helper');
	},

	'theme default: the guide documents activation alignment' => static function (): void {
		$guide = repo_file('docs/guide.md');
		Assert::contains('alignDefaultLayout()', $guide, 'docs mention the activation alignment');
		Assert::contains('an explicit selection inside the active theme is kept', $guide, 'docs preserve explicit in-theme selections');
	},
);
