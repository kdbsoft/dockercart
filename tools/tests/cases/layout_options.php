<?php
/**
 * Admin layout selectors — one theme's composition per store.
 *
 * Every layout belongs to a theme (`oc_layout.theme`, platform default
 * `dockercart`): the selectors offer the store's active theme only, and a
 * selection that falls outside that set survives as a flagged fallback so a
 * form save never silently reassigns it.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Layout\Options;

return array(
	'layout options: the active theme\'s layouts only, other themes stay hidden' => static function (): void {
		$layouts = array(
			array('layout_id' => 1, 'name' => 'Homepage', 'theme' => 'dockercart'),
			array('layout_id' => 2, 'name' => 'Product', 'theme' => 'dockercart'),
			array('layout_id' => 3, 'name' => 'Same Name', 'theme' => 'boston'),
			array('layout_id' => 4, 'name' => 'Another Name', 'theme' => 'boston'),
			array('layout_id' => 5, 'name' => 'Dockercart Duplicate', 'theme' => 'dockercart'),
		);

		$options = Options::forTheme($layouts, 'dockercart');

		Assert::same(array(1, 2, 5), array_column($options, 'layout_id'), 'the active theme\'s layouts only');

		foreach ($options as $option) {
			Assert::false($option['fallback'], 'normal options are not fallback');
			Assert::same('dockercart', $option['theme'], 'offered options carry the active theme');
		}
	},

	'layout options: a selected layout of another theme stays in the list as fallback' => static function (): void {
		$layouts = array(
			array('layout_id' => 1, 'name' => 'Homepage', 'theme' => 'dockercart'),
			array('layout_id' => 2, 'name' => 'Old Homepage', 'theme' => 'boston'),
		);

		$foreign = Options::forTheme($layouts, 'dockercart', 2);

		Assert::same(array(1, 2), array_column($foreign, 'layout_id'), 'the foreign selection is preserved');
		Assert::false($foreign[0]['fallback'], 'the theme option is normal');
		Assert::true($foreign[1]['fallback'], 'the preserved foreign option is flagged');
		Assert::same('boston', $foreign[1]['theme'], 'the preserved option keeps its theme');

		$normal = Options::forTheme($layouts, 'dockercart', 1);

		Assert::same(array(1), array_column($normal, 'layout_id'), 'a selected visible layout is not duplicated');
	},

	'layout options: without a resolved theme only the selection survives' => static function (): void {
		$layouts = array(
			array('layout_id' => 1, 'name' => 'Homepage', 'theme' => 'dockercart'),
			array('layout_id' => 2, 'name' => 'Old Theme', 'theme' => 'boston'),
		);

		// Defensive: the model resolves a concrete theme (the platform default),
		// so an empty one offers nothing but a kept selection.
		$options = Options::forTheme($layouts, '', 0);

		Assert::same(array(), $options, 'no theme → no options');

		$selected = Options::forTheme($layouts, '', 2);

		Assert::same(array(2), array_column($selected, 'layout_id'), 'the selection is still kept');
		Assert::true($selected[0]['fallback'], 'and flagged as fallback');
	},

	'layout options: the model resolves the store theme and passes it to the options' => static function (): void {
		$model = repo_file('upload/admin/model/design/layout.php');
		$scheme = repo_file('upload/admin/model/design/theme_scheme.php');

		Assert::contains('public function themeDirectoryForStore(int $store_id, string $theme_code = \'\'): string', $model);
		Assert::contains('public function getLayoutsForStore(int $store_id, int $selected_layout_id = 0, string $theme_code = \'\'): array', $model);
		Assert::contains('\\Dockercart\\Layout\\Options::forTheme($this->getLayouts(), $theme, $selected_layout_id);', $model);
		Assert::contains('\\Dockercart\\Layout\\Resolver::DEFAULT_THEME', $model, 'an unresolved theme reads the platform default');
		Assert::contains("return \$this->model_design_layout->themeDirectoryForStore(\$store_id);", $scheme, 'the scheme model delegates theme resolution');
	},

	'layout options: the five admin controllers use the per-store selector' => static function (): void {
		foreach (array('catalog/product.php', 'catalog/category.php', 'catalog/information.php') as $controller) {
			$source = repo_file('upload/admin/controller/' . $controller);

			Assert::contains('foreach ($data[\'stores\'] as &$store)', $source, $controller . ' scopes options per store');
			Assert::contains('getLayoutsForStore($store_id, $selected_layout_id)', $source, $controller . ' passes the selected layout');
			Assert::notContains('$data[\'layouts\'] = $this->model_design_layout->getLayouts();', $source, $controller . ' no longer renders every layout');
		}

		Assert::contains(
			'$data[\'layouts\'] = $this->model_design_layout->getLayoutsForStore(0, (int)$data[\'config_layout_id\'], (string)$data[\'config_theme\']);',
			repo_file('upload/admin/controller/setting/setting.php')
		);
		Assert::contains(
			'$data[\'layouts\'] = $this->model_design_layout->getLayoutsForStore($theme_store_id, (int)$data[\'config_layout_id\'], (string)$data[\'config_theme\']);',
			repo_file('upload/admin/controller/setting/store.php')
		);
	},

	'layout options: the templates read store.layouts and label preserved fallback values' => static function (): void {
		foreach (array('catalog/product_form.twig', 'catalog/category_form.twig', 'catalog/information_form.twig') as $template) {
			$source = repo_file('upload/admin/view/template/' . $template);

			Assert::contains('{% for layout in store.layouts %}', $source, $template . ' uses per-store options');
			Assert::contains('layout.fallback', $source, $template . ' renders the fallback marker');
			Assert::contains('({{ layout.theme }})', $source, $template . ' labels a fallback with its concrete theme');
			Assert::notContains('text_layout_shared', $source, $template . ' has no shared label any more');
			Assert::notContains('{% for layout in layouts %}', $source, $template . ' must not use the global list');
		}

		foreach (array('setting/setting.twig', 'setting/store_form.twig') as $template) {
			$source = repo_file('upload/admin/view/template/' . $template);

			Assert::contains('{% for layout in layouts %}', $source, $template . ' keeps its single-store list');
			Assert::contains('layout.fallback', $source, $template . ' renders the fallback marker');
			Assert::notContains('text_layout_shared', $source, $template . ' has no shared label any more');
			Assert::notContains('dcLayoutSharedLabel', $source, $template . ' has no shared JS label any more');
		}
	},

	'layout options: switching theme refreshes the settings select and ignores foreign layouts on storefront' => static function (): void {
		foreach (array('setting/setting.php', 'setting/store.php') as $controller) {
			$source = repo_file('upload/admin/controller/' . $controller);

			Assert::contains("\$data['layout_options'] = array();", $source, $controller . ' builds options per installed theme');
			Assert::contains("\$data['layout_options_json'] = json_encode", $source, $controller . ' embeds the options map safely');
			Assert::contains('getLayoutsForStore(', $source, $controller . ' reads each theme\'s options');
			Assert::notContains('layout_shared_label_json', $source, $controller . ' no longer ships a shared label');
		}

		foreach (array('setting/setting.twig', 'setting/store_form.twig') as $template) {
			$source = repo_file('upload/admin/view/template/' . $template);

			Assert::contains('var dcLayoutOptions = {{ layout_options_json|raw }};', $source, $template . ' receives the options map');
			Assert::contains("var select = $('#input-layout').empty();", $source, $template . ' rebuilds the layout select');
			Assert::contains('String(layout.layout_id) === String(current)', $source, $template . ' preserves the current selection');
			Assert::contains("' (' + layout.theme + ')'", $source, $template . ' a fallback is labelled with its concrete theme');
			Assert::notContains('dcLayoutSharedLabel', $source, $template . ' the shared label variable is gone');
		}

		$resolver = repo_file('upload/system/library/dockercart/layout/resolver.php');
		$catalog_layout = repo_file('upload/catalog/model/design/layout.php');

		Assert::contains("if (\$layout_id > 0 && !\$this->layoutAllowed(\$layout_id, \$theme))", $resolver, 'explicit assignments from another theme are ignored');
		Assert::contains('private function layoutAllowed(int $layout_id, string $theme): bool', $resolver);
		Assert::contains('return $layout_theme === $theme;', $resolver, 'layout ownership is a strict theme match');
		Assert::contains('public function getLayoutTheme($layout_id)', $catalog_layout);
		Assert::contains("'layout.theme.'", $catalog_layout, 'layout theme reads are cached under the layout prefix');
	},

	'layout options: no locale still carries the shared fallback labels' => static function (): void {
		$sections = array('catalog/product', 'catalog/category', 'catalog/information', 'setting/setting', 'setting/store', 'design/layout');

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			foreach ($sections as $section) {
				$path = UPLOAD_DIR . '/admin/language/' . $locale . '/' . $section . '.php';

				if (!is_file($path)) {
					continue;
				}

				$source = (string) file_get_contents($path);

				Assert::notContains('text_layout_shared', $source, $locale . '/' . $section . ': text_layout_shared is gone');
				Assert::notContains('text_shared_theme', $source, $locale . '/' . $section . ': text_shared_theme is gone');
			}
		}
	},
);
