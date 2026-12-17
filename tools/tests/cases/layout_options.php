<?php
/**
 * Admin layout selectors — theme-aware options without duplicated shared layouts.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Layout\Options;

return array(
	'layout options: theme layouts replace named shared duplicates and other themes stay hidden' => static function (): void {
		$layouts = array(
			array('layout_id' => 1, 'name' => 'Homepage', 'theme' => ''),
			array('layout_id' => 2, 'name' => 'Same Name', 'theme' => ''),
			array('layout_id' => 3, 'name' => 'Same Name', 'theme' => 'dockercart'),
			array('layout_id' => 4, 'name' => 'Covered Shared', 'theme' => ''),
			array('layout_id' => 5, 'name' => 'Theme Route', 'theme' => 'dockercart'),
			array('layout_id' => 6, 'name' => 'Homepage', 'theme' => 'boston'),
			array('layout_id' => 7, 'name' => 'Custom Shared', 'theme' => ''),
			array('layout_id' => 10, 'name' => 'Homepage', 'theme' => 'dockercart'),
		);

		$options = Options::forTheme($layouts, 'dockercart');

		Assert::same(
			array(3, 4, 5, 7, 10),
			array_column($options, 'layout_id'),
			'active theme layouts + unique shared layouts only'
		);

		foreach ($options as $option) {
			Assert::false($option['fallback'], 'normal options are not fallback');
		}
	},

	'layout options: a user-created shared layout stays even when its route is covered by the theme' => static function (): void {
		$layouts = array(
			array('layout_id' => 1, 'name' => 'Custom Promo', 'theme' => ''),
			array('layout_id' => 2, 'name' => 'Product', 'theme' => 'dockercart'),
		);

		$options = Options::forTheme($layouts, 'dockercart');

		Assert::same(array(1, 2), array_column($options, 'layout_id'), 'unique shared layout remains selectable for an explicit override');
	},

	'layout options: a selected hidden layout stays in the list as fallback' => static function (): void {
		$layouts = array(
			array('layout_id' => 1, 'name' => 'Homepage', 'theme' => ''),
			array('layout_id' => 2, 'name' => 'Homepage', 'theme' => 'dockercart'),
			array('layout_id' => 3, 'name' => 'Old Theme', 'theme' => 'boston'),
		);

		$shifted = Options::forTheme($layouts, 'dockercart', 1);

		Assert::same(array(2, 1), array_column($shifted, 'layout_id'), 'selected shared layout is preserved');
		Assert::false($shifted[0]['fallback'], 'the theme option is normal');
		Assert::true($shifted[1]['fallback'], 'the preserved shared option is flagged');
		Assert::same('', $shifted[1]['theme'], 'preserved shared option keeps its theme');

		$foreign = Options::forTheme($layouts, 'dockercart', 3);

		Assert::same(array(2, 3), array_column($foreign, 'layout_id'), 'selected layout from another theme is preserved');
		Assert::true($foreign[1]['fallback'], 'preserved foreign layout is flagged');
		Assert::same('boston', $foreign[1]['theme'], 'preserved foreign layout keeps its theme');

		$normal = Options::forTheme($layouts, 'dockercart', 2);

		Assert::same(array(2), array_column($normal, 'layout_id'), 'selected visible layout is not duplicated');
	},

	'layout options: without a resolved theme only shared layouts are offered' => static function (): void {
		$layouts = array(
			array('layout_id' => 1, 'name' => 'Shared', 'theme' => ''),
			array('layout_id' => 2, 'name' => 'DockerCart', 'theme' => 'dockercart'),
			array('layout_id' => 3, 'name' => 'Old Theme', 'theme' => 'boston'),
		);

		$options = Options::forTheme($layouts, '', 0);

		Assert::same(array(1), array_column($options, 'layout_id'), 'shared layouts only');

		$selected = Options::forTheme($layouts, '', 3);

		Assert::same(array(1, 3), array_column($selected, 'layout_id'), 'a selected foreign layout is still kept');
		Assert::true($selected[1]['fallback'], 'and flagged as fallback');
	},

	'layout options: the model resolves the store theme and passes it to the options' => static function (): void {
		$model = repo_file('upload/admin/model/design/layout.php');
		$scheme = repo_file('upload/admin/model/design/theme_scheme.php');

		Assert::contains('public function themeDirectoryForStore(int $store_id, string $theme_code = \'\'): string', $model);
		Assert::contains('public function getLayoutsForStore(int $store_id, int $selected_layout_id = 0, string $theme_code = \'\'): array', $model);
		Assert::contains('\\Dockercart\\Layout\\Options::forTheme($this->getLayouts(), $theme, $selected_layout_id);', $model);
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
			Assert::contains('text_layout_shared', $source, $template . ' labels shared fallbacks');
			Assert::notContains('{% for layout in layouts %}', $source, $template . ' must not use the global list');
		}

		foreach (array('setting/setting.twig', 'setting/store_form.twig') as $template) {
			$source = repo_file('upload/admin/view/template/' . $template);

			Assert::contains('{% for layout in layouts %}', $source, $template . ' keeps its single-store list');
			Assert::contains('layout.fallback', $source, $template . ' renders the fallback marker');
			Assert::contains('text_layout_shared', $source, $template . ' labels shared fallbacks');
		}
	},

	'layout options: switching theme refreshes the settings select and ignores foreign layouts on storefront' => static function (): void {
		foreach (array('setting/setting.php', 'setting/store.php') as $controller) {
			$source = repo_file('upload/admin/controller/' . $controller);

			Assert::contains("\$data['layout_options'] = array();", $source, $controller . ' builds options per installed theme');
			Assert::contains("\$data['layout_options_json'] = json_encode", $source, $controller . ' embeds the options map safely');
			Assert::contains('getLayoutsForStore(', $source, $controller . ' reads each theme\'s options');
		}

		foreach (array('setting/setting.twig', 'setting/store_form.twig') as $template) {
			$source = repo_file('upload/admin/view/template/' . $template);

			Assert::contains('var dcLayoutOptions = {{ layout_options_json|raw }};', $source, $template . ' receives the options map');
			Assert::contains('var dcLayoutSharedLabel = {{ layout_shared_label_json|raw }};', $source, $template . ' receives the shared label');
			Assert::contains("var select = $('#input-layout').empty();", $source, $template . ' rebuilds the layout select');
			Assert::contains('String(layout.layout_id) === String(current)', $source, $template . ' preserves the current selection');
		}

		$resolver = repo_file('upload/system/library/dockercart/layout/resolver.php');
		$catalog_layout = repo_file('upload/catalog/model/design/layout.php');

		Assert::contains("if (\$layout_id > 0 && !\$this->layoutAllowed(\$layout_id, \$theme))", $resolver, 'explicit assignments from another theme are ignored');
		Assert::contains('private function layoutAllowed(int $layout_id, string $theme): bool', $resolver);
		Assert::contains('public function getLayoutTheme($layout_id)', $catalog_layout);
		Assert::contains("'layout.theme.'", $catalog_layout, 'layout theme reads are cached under the layout prefix');
	},

	'layout options: every affected locale has the shared fallback label' => static function (): void {
		$expected = array(
			'en-gb' => 'shared',
			'ru-ua' => 'общий',
			'uk-ua' => 'спільний',
		);

		$sections = array('catalog/product', 'catalog/category', 'catalog/information', 'setting/setting', 'setting/store');

		foreach ($expected as $locale => $label) {
			foreach ($sections as $section) {
				$strings = read_language_file(UPLOAD_DIR . '/admin/language/' . $locale . '/' . $section . '.php');

				Assert::same($label, $strings['text_layout_shared'] ?? null, $locale . '/' . $section . ': text_layout_shared');
			}
		}
	},
);
