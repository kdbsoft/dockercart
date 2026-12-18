<?php
/**
 * Module instance lists are scoped to the active theme.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Theme\Instances;

return array(
	'theme module instances: only rows owned by the requested theme survive' => static function (): void {
		$modules = array(
			array('module_id' => 1, 'scheme_theme' => 'dockercart'),
			array('module_id' => 2, 'scheme_theme' => 'boston'),
			array('module_id' => 3, 'scheme_theme' => ''),
			array('module_id' => 4, 'scheme_theme' => 'dockercart'),
			array('module_id' => 5),
		);

		Assert::same(
			array(1, 4),
			array_column(Instances::forTheme($modules, 'dockercart'), 'module_id'),
			'active theme instances only'
		);

		Assert::same(
			array(2),
			array_column(Instances::forTheme($modules, 'boston'), 'module_id'),
			'another theme keeps its own instances'
		);

		Assert::same(
			array(3, 5),
			array_column(Instances::forTheme($modules, ''), 'module_id'),
			'without a resolved theme only untagged instances remain'
		);
	},

	'theme module instances: the model filters by theme and stamps manual additions' => static function (): void {
		$model = repo_file('upload/admin/model/setting/module.php');

		Assert::contains(
			'public function addModule($code, $data, $scheme_theme = null, $scheme_key = \'\')',
			$model,
			'addModule accepts an omitted theme'
		);
		Assert::contains(
			"\$scheme_theme = \$this->getActiveThemeDirectory();",
			$model,
			'a manually added instance belongs to the active theme'
		);
		Assert::contains(
			'public function getModulesByCodeForTheme($code, string $theme)',
			$model,
			'the model exposes a theme-scoped instance query'
		);
		Assert::contains(
			'\\Dockercart\\Theme\\Instances::forTheme($this->getModulesByCode($code), $theme);',
			$model,
			'the scoped query delegates to the pure filter'
		);
		Assert::contains(
			'return $this->model_design_layout->themeDirectoryForStore(0);',
			$model,
			'the active theme directory comes from the store 0 theme resolver'
		);
	},

	'theme module instances: every admin instance list uses the active-theme query' => static function (): void {
		$marketplace = repo_file('upload/admin/controller/marketplace/extension.php');
		Assert::contains('$active_theme_directory = $this->model_setting_module->getActiveThemeDirectory();', $marketplace);
		Assert::contains('getModulesByCodeForTheme($code, $active_theme_directory)', $marketplace);
		Assert::notContains('getModulesByCode($code)', $marketplace, 'marketplace module cards must not list every theme');

		$legacy = repo_file('upload/admin/controller/extension/extension/module.php');
		Assert::contains('getModulesByCodeForTheme($extension, $active_theme_directory)', $legacy);
		Assert::notContains('getModulesByCode($extension)', $legacy, 'legacy module list must not list every theme');

		$layout = repo_file('upload/admin/controller/design/layout.php');
		Assert::contains(
			"buildBuilderPalette((int)\$data['current_language_id'], \$layout_theme)",
			$layout,
			'the layout builder palette follows the layout theme'
		);
		Assert::contains('getModulesByCodeForTheme($code, $theme)', $layout);

		$shop_features = repo_file('upload/admin/controller/extension/module/dockercart_shop_features.php');
		Assert::contains("getModulesByCodeForTheme('dockercart_shop_features', \$this->model_setting_module->getActiveThemeDirectory())", $shop_features);

		$newsletter = repo_file('upload/admin/controller/extension/module/dockercart_newsletter.php');
		Assert::contains("getModulesByCodeForTheme('dockercart_newsletter', \$theme)", $newsletter);
		Assert::contains("INNER JOIN `\" . DB_PREFIX . \"layout` l ON l.layout_id = lm.layout_id", $newsletter, 'the newsletter default instance comes from the active theme layout');
	},
);
