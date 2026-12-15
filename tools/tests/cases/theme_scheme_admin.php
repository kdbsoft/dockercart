<?php
/**
 * Theme page scheme — admin surface.
 *
 * The scheme importer is unit-tested with an in-memory store; this case pins the
 * wiring around it: the routes exist for the permission model, the page speaks
 * all three admin locales, the templates only use keys those locales define, and
 * the layout builder draws the zones the theme's scheme declares.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Layout\RouteConfig;

return array(
	'theme scheme: the route is part of the permission model' => static function (): void {
		$roles = (string)file_get_contents(REPO_ROOT . '/upload/system/library/dockercart/roles.php');

		Assert::contains("'design/theme_scheme',", $roles, 'the content roles grant the scheme page');
	},

	'theme scheme: every template key exists in all three admin locales' => static function (): void {
		$templates = array(
			'upload/admin/view/template/design/theme_scheme_preview.twig',
		);

		$used = array();

		foreach ($templates as $template) {
			$source = (string)file_get_contents(REPO_ROOT . '/' . $template);

			if (preg_match_all('/\{\{\s*([a-z][a-z0-9_]*)\s*[\}\|]/', $source, $matches)) {
				foreach ($matches[1] as $key) {
					if (!preg_match('/^(text|column|entry|help|button|error)_/', $key)) {
						continue;
					}

					// Layout zone and flash variables, not translated labels.
					if (in_array($key, array('column_left', 'column_right', 'error_warning', 'success'), true)) {
						continue;
					}

					$used[$key] = true;
				}
			}
		}

		Assert::true($used !== array(), 'the templates reference language keys');

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$file = REPO_ROOT . '/upload/admin/language/' . $locale . '/design/theme_scheme.php';

			Assert::true(is_file($file), $locale . ' language file exists');

			$language = (string)file_get_contents($file);

			foreach (array_keys($used) as $key) {
				Assert::contains('$_[' . "'" . $key . "'" . ']', $language, $locale . ' defines ' . $key);
			}
		}
	},

	'theme scheme: the builder draws the zones the theme declares' => static function (): void {
		// A theme may narrow a route's zones…
		$narrowed = RouteConfig::forRoute('common/home', array(
			'common/home' => array('positions' => array('content_top', 'column_bottom', 'content_bottom')),
		));

		Assert::same(array('content_top', 'content_bottom'), $narrowed['positions'], 'unknown and dropped zones are removed');
		Assert::same(array(), $narrowed['responsive'], 'responsive only lists surviving positions');

		// …and an unknown route/zone map leaves the platform default alone.
		$base = RouteConfig::forRoute('product/category');

		Assert::same($base, RouteConfig::forRoute('product/category', array('common/home' => array('positions' => array('content_top')))), 'other routes are untouched');

		$responsive = RouteConfig::forRoute('product/category', array(
			'product/category' => array(
				'positions' => array('content_top', 'column_left'),
				'responsive' => array('column_left' => 'always', 'column_right' => 'always'),
			),
		));

		Assert::same(array('column_left' => 'always'), $responsive['responsive'], 'a declared position keeps its responsive override');
	},

	'theme scheme: the layout builder feeds the theme zones into the canvas' => static function (): void {
		$controller = (string)file_get_contents(REPO_ROOT . '/upload/admin/controller/design/layout.php');

		Assert::contains("RouteConfig::forRoute(\$first_route, \$layout_theme !== '' ? \$this->themeZones(\$layout_theme) : array())", $controller, 'the canvas uses the theme zones');
		Assert::contains('private function sanitizeTheme', $controller, 'only installed theme directories are accepted');
		Assert::contains("'theme' => \$theme", $controller, 'a layout created from a filtered list belongs to that theme');
	},

	'theme scheme: the overview page is retired and the panel has its own locale' => static function (): void {
		$panel = REPO_ROOT . '/upload/admin/view/template/design/theme_scheme_panel.twig';
		$preview = (string)file_get_contents(REPO_ROOT . '/upload/admin/view/template/design/theme_scheme_preview.twig');
		$layout_list = (string)file_get_contents(REPO_ROOT . '/upload/admin/view/template/design/layout_list.twig');

		Assert::false(is_file(REPO_ROOT . '/upload/admin/view/template/design/theme_scheme_list.twig'), 'read-only overview template is gone');
		Assert::notContains('theme_scheme', $layout_list, 'Layouts has no link to the retired overview');
		Assert::contains('help_fallback', $preview, 'preview page keeps the fallback hint');
		Assert::contains('button_manage', $preview, 'preview page links back to the theme settings');
		Assert::true(is_file($panel), 'panel template exists');

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			Assert::true(is_file(REPO_ROOT . '/upload/admin/language/' . $locale . '/design/theme_scheme_panel.php'), $locale . ' panel locale exists');
		}
	},

	'theme scheme: the admin page writes through the repository port' => static function (): void {
		$controller = (string)file_get_contents(REPO_ROOT . '/upload/admin/controller/design/theme_scheme.php');

		Assert::contains('new ModelDesignThemeScheme($this->registry)', $controller, 'the adapter is instantiated directly — the loader proxy is not a repository');
		Assert::contains('instanceof \\Dockercart\\Theme\\Repository', $controller, 'the adapter is verified before the importer sees it');
		Assert::contains('new \\Dockercart\\Theme\\Importer(', $controller, 'preview/apply/revert go through the importer');
		Assert::contains("hasPermission('modify', 'design/theme_scheme')", $controller, 'writes are permission-gated');
		Assert::contains('$this->bannerBindings()', $controller, 'manual banner bindings are passed to the importer');
	},

	'theme scheme: the admin page builds the importer context from the repository' => static function (): void {
		$controller = (string)file_get_contents(REPO_ROOT . '/upload/admin/controller/design/theme_scheme.php');
		$model = (string)file_get_contents(REPO_ROOT . '/upload/admin/model/design/theme_scheme.php');

		Assert::contains('$repository->options($theme)', $controller, 'the page asks the repository for the importer context');
		Assert::contains("'theme' => \$directory", $model, 'the theme directory is passed');
		Assert::contains("'themes' => \$this->themeDirectories()", $model, 'the known themes are passed');
		Assert::contains("'templates' => \$this->templates(\$directory)", $model, 'the theme templates are passed');
		Assert::contains("'default_language_id' => (int)\$this->config->get('config_language_id')", $model, 'the default language is passed');
	},
);
