<?php
/**
 * Theme page scheme — admin surface.
 *
 * The scheme importer is unit-tested with an in-memory store; this case pins the
 * wiring around it: there is no standalone scheme page or route any more, the
 * panel lives in the theme settings page and speaks all three admin locales,
 * and the layout builder draws the zones the theme's scheme declares.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Layout\RouteConfig;

return array(
	'theme scheme: the standalone page and its permission are gone' => static function (): void {
		$roles = (string)file_get_contents(REPO_ROOT . '/upload/system/library/dockercart/roles.php');

		Assert::notContains("'design/theme_scheme'", $roles, 'no standalone scheme route in the role templates');
		Assert::false(is_file(REPO_ROOT . '/upload/admin/controller/design/theme_scheme.php'), 'standalone controller removed');
		Assert::false(is_file(REPO_ROOT . '/upload/admin/view/template/design/theme_scheme_preview.twig'), 'standalone preview template removed');
		Assert::false(is_file(REPO_ROOT . '/upload/admin/view/template/design/theme_scheme_list.twig'), 'old overview template stays gone');

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			Assert::false(is_file(REPO_ROOT . '/upload/admin/language/' . $locale . '/design/theme_scheme.php'), $locale . ' standalone locale removed');
			Assert::true(is_file(REPO_ROOT . '/upload/admin/language/' . $locale . '/design/theme_scheme_panel.php'), $locale . ' panel locale exists');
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

	'theme scheme: the panel is rendered by the theme settings page' => static function (): void {
		$panel = REPO_ROOT . '/upload/admin/view/template/design/theme_scheme_panel.twig';
		$layout_list = (string)file_get_contents(REPO_ROOT . '/upload/admin/view/template/design/layout_list.twig');

		Assert::notContains('theme_scheme', $layout_list, 'Layouts has no link to the retired page');
		Assert::true(is_file($panel), 'panel template exists');
	},

	'theme scheme: the theme controller writes through the repository port' => static function (): void {
		$controller = (string)file_get_contents(REPO_ROOT . '/upload/admin/controller/extension/theme/dockercart.php');

		Assert::contains('new ModelDesignThemeScheme($this->registry)', $controller, 'the adapter is instantiated directly — the loader proxy is not a repository');
		Assert::contains('instanceof \\Dockercart\\Theme\\Repository', $controller, 'the adapter is verified before the importer sees it');
		Assert::contains('new \\Dockercart\\Theme\\Importer(', $controller, 'panel preview uses the importer');
		Assert::contains("hasPermission('modify', 'extension/theme/dockercart')", $controller, 'panel actions are permission-gated by the theme');
		Assert::contains('panelAction($panel_action, $directory, $store_id', $controller, 'panel actions go through panelAction()');
	},

	'theme scheme: the theme controller builds the importer context from the repository' => static function (): void {
		$controller = (string)file_get_contents(REPO_ROOT . '/upload/admin/controller/extension/theme/dockercart.php');
		$model = (string)file_get_contents(REPO_ROOT . '/upload/admin/model/design/theme_scheme.php');

		Assert::contains('$repository->options($theme)', $controller, 'the panel asks the repository for the importer context');
		Assert::contains("'theme' => \$directory", $model, 'the theme directory is passed');
		Assert::contains("'themes' => \$this->themeDirectories()", $model, 'the known themes are passed');
		Assert::contains("'templates' => \$this->templates(\$directory)", $model, 'the theme templates are passed');
		Assert::contains("'default_language_id' => (int)\$this->config->get('config_language_id')", $model, 'the default language is passed');
	},
);
