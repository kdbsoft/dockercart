<?php
/**
 * Category images in the storefront menu (Dockercart\Catalog\MenuCategoryImages).
 *
 * The "show category images in the menu" setting in the theme settings is a
 * paid-theme feature, exactly like the brand colour: saved everywhere, but
 * applied only when the active theme directory is not the bundled free
 * `dockercart` one. When it is on (and the theme is paid), the menu
 * controllers add an 80×80 `image` thumbnail to every category node, falling
 * back to the first product photo when the category has no own image, and the
 * templates render it instead of the small category icon.
 *
 * The suite pins
 *  - the on/off spellings and the paid-theme gate (pure checks),
 *  - the admin field with its PRO note, its save/install wiring and the
 *    three language files,
 *  - the storefront wiring: `isEnabled` in both menu controllers, the
 *    80×80 resize, the cache-key bump with the flag in the key (so toggling
 *    the setting applies immediately instead of after the TTL), and the
 *    `category.image` rendering with the icon kept only while the option
 *    is off.
 *
 * Static + pure checks only: no DB, no HTTP, no framework.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Catalog\MenuCategoryImages;

const MENU_CATEGORY_IMAGES_TWIG = 'upload/admin/view/template/extension/module/dockercart_theme.twig';
const MENU_CATEGORY_IMAGES_ADMIN_CONTROLLER = 'upload/admin/controller/extension/module/dockercart_theme.php';
const MENU_CATEGORY_IMAGES_MENU_CONTROLLER = 'upload/catalog/controller/common/menu.php';
const MENU_CATEGORY_IMAGES_HEADER_CONTROLLER = 'upload/catalog/controller/common/header.php';
const MENU_CATEGORY_IMAGES_MENU_TWIG = 'upload/catalog/view/theme/dockercart/template/common/menu.twig';
const MENU_CATEGORY_IMAGES_HEADER_TWIG = 'upload/catalog/view/theme/dockercart/template/common/header.twig';

/**
 * Load an admin language file and return its `$_` map.
 *
 * @return array<string, string>
 */
function menu_category_images_language(string $locale): array {
	$file = REPO_ROOT . '/upload/admin/language/' . $locale . '/extension/module/dockercart_theme.php';

	if (!is_file($file)) {
		throw new TestFailure('missing language file: ' . $locale);
	}

	$language = static function (string $path): array {
		// phpcs:ignore
		$_ = array();
		require $path;

		return $_;
	};

	return $language($file);
}

return array(
	'menu category images: only 1, "1" and true switch the setting on' => static function (): void {
		foreach (array(1, '1', true) as $enabled) {
			Assert::true(MenuCategoryImages::isSettingEnabled($enabled), 'must accept ' . json_encode($enabled));
		}

		foreach (array(0, '0', false, null, '', 'yes', 'on', '01', 2) as $disabled) {
			Assert::false(MenuCategoryImages::isSettingEnabled($disabled), 'must reject ' . json_encode($disabled));
		}
	},

	'menu category images: the setting key is the dockercart_theme row the form posts' => static function (): void {
		Assert::same('dockercart_theme_menu_category_images', MenuCategoryImages::SETTING_KEY);
	},

	'menu category images: enabled only on a paid theme' => static function (): void {
		Assert::true(MenuCategoryImages::isEnabled('1', 'boston'), 'on + paid theme');
		Assert::false(MenuCategoryImages::isEnabled('1', 'dockercart'), 'on + bundled free theme stays off');
		Assert::false(MenuCategoryImages::isEnabled('1', ' DockerCart '), 'the exclusion is case- and whitespace-insensitive');
		Assert::false(MenuCategoryImages::isEnabled('1', ''), 'an unknown theme never receives images');
		Assert::false(MenuCategoryImages::isEnabled('0', 'boston'), 'off + paid theme');
		Assert::false(MenuCategoryImages::isEnabled(null, 'boston'), 'a missing setting row means off');
		Assert::false(MenuCategoryImages::isEnabled('yes', 'boston'), 'garbage means off');
	},

	'menu category images: the paid-theme rule delegates to BrandColor' => static function (): void {
		Assert::true(MenuCategoryImages::isSupportedBy('boston'));
		Assert::false(MenuCategoryImages::isSupportedBy('dockercart'));
		Assert::same('boston', MenuCategoryImages::resolveDirectory('boston', '  Boston '), 'the configured directory wins, lowercased');
		Assert::same('boston', MenuCategoryImages::resolveDirectory('boston', ''), 'the theme code is the fallback');
	},

	'menu category images: the admin form sits under the brand colour with its PRO note' => static function (): void {
		$twig = repo_file(MENU_CATEGORY_IMAGES_TWIG);

		Assert::contains('name="dockercart_theme_menu_category_images"', $twig, 'the field must post the setting key');
		Assert::contains('entry_menu_category_images', $twig);
		Assert::contains('help_menu_category_images', $twig);
		Assert::contains('help_menu_category_images_pro', $twig, 'the badge needs its explanation');
		Assert::contains('text_brand_color_pro', $twig, 'the shared "paid themes only" badge must stay');
		Assert::contains('data-toggle="tooltip"', $twig, 'the note is a Bootstrap tooltip, not a native title');
		Assert::contains('menu_category_images_supported', $twig, 'the paid/free state note must stay');
	},

	'menu category images: the admin section follows the brand colour section' => static function (): void {
		$twig = repo_file(MENU_CATEGORY_IMAGES_TWIG);

		$brand_end = strpos($twig, 'Section: Brand colour end');
		$section = strpos($twig, 'Section: Category images in menu');

		Assert::true($brand_end !== false, 'brand colour section anchor');
		Assert::true($section !== false, 'category images section anchor');
		Assert::true($section > $brand_end, 'the new option must sit below the brand colour');
	},

	'menu category images: the admin controller stores the key and defaults it off' => static function (): void {
		$source = repo_file(MENU_CATEGORY_IMAGES_ADMIN_CONTROLLER);

		Assert::contains('MenuCategoryImages::SETTING_KEY', $source, 'the form must read the library setting key');
		Assert::contains("'dockercart_theme_menu_category_images' => MenuCategoryImages::isSettingEnabled(", $source, 'the saved value must come from the library gate');
		Assert::contains("'dockercart_theme_menu_category_images' => 0,", $source, 'install() must seed the off default');
		Assert::contains('dockercart_theme_menu_category_images int 0|1', $source, 'the settings docblock must document the key');
	},

	'menu category images: the desktop menu controller builds 80x80 thumbnails behind the gate' => static function (): void {
		$source = repo_file(MENU_CATEGORY_IMAGES_MENU_CONTROLLER);

		Assert::contains('MenuCategoryImages::isEnabled', $source, 'the paid-theme gate must run in the menu controller');
		Assert::contains("MenuCategoryImages::SETTING_KEY", $source);
		Assert::contains('$data[\'menu_category_images_enabled\']', $source, 'the flag must reach the template');
		Assert::contains('resize($category[\'image\'], 80, 80)', $source, 'thumbnails are built once in the helper');
		Assert::contains('getFirstProductImageByCategoryId', $source, 'an empty category image falls back to the first product photo');
		Assert::contains('resize($first_product_image, 80, 80)', $source, 'the product-image fallback uses the same 80x80 thumb');
		Assert::contains('categoryMenuImage($grandchild', $source);
		Assert::contains('categoryMenuImage($child', $source);
		Assert::contains('categoryMenuImage($category', $source);
		Assert::contains("'category.menu.tree.v6.'", $source, 'the tree cache key must be bumped for the fallback');
		Assert::true(strpos($source, "'category.menu.tree.v5.'") === false, 'the retired v5 key must not come back');
		Assert::contains("'.' . (int)\$menu_category_images_enabled", $source, 'the flag must be part of the cache key (immediate toggle)');
	},

	'menu category images: the mobile tree is gated and cached the same way' => static function (): void {
		$source = repo_file(MENU_CATEGORY_IMAGES_HEADER_CONTROLLER);

		Assert::contains('MenuCategoryImages::isEnabled', $source, 'the paid-theme gate must run in the header controller');
		Assert::contains('$data[\'menu_category_images_enabled\']', $source, 'the flag must reach the mobile template');
		Assert::contains('mobileCategoryImage($child, $menu_category_images_enabled)', $source, 'child thumbs use the shared helper');
		Assert::contains('mobileCategoryImage($category, $menu_category_images_enabled)', $source, 'top-level thumbs use the shared helper');
		Assert::contains('resize($image, 80, 80)', $source, 'thumbnails are built once in the helper');
		Assert::contains('getFirstProductImageByCategoryId', $source, 'an empty category image falls back to the first product photo');
		Assert::contains("'category.mobile.tree.v5.'", $source, 'the mobile tree cache key must be bumped for the fallback');
		Assert::true(strpos($source, "'category.mobile.tree.v4.'") === false, 'the retired v4 key must not come back');
		Assert::contains("'.' . (int)\$menu_category_images_enabled", $source, 'the flag must be part of the cache key (immediate toggle)');
	},

	'menu category images: every menu surface renders image only while the option is on' => static function (): void {
		$menu = repo_file(MENU_CATEGORY_IMAGES_MENU_TWIG);
		$header = repo_file(MENU_CATEGORY_IMAGES_HEADER_TWIG);

		// horizontal top (with and without children), vertical left list
		Assert::same(3, substr_count($menu, 'src="{{ category.image }}"'), 'top-level image in vertical + both horizontal branches');
		// vertical right panel group + horizontal dropdown child
		Assert::same(2, substr_count($menu, 'src="{{ child.image }}"'), 'child image in the vertical panel and the dropdown');
		Assert::same(1, substr_count($header, 'src="{{ category.image }}"'), 'mobile top-level image');
		Assert::same(1, substr_count($header, 'src="{{ child.image }}"'), 'mobile child image');

		Assert::true(substr_count($menu, 'menu_category_images_enabled') >= 5, 'every surface branches on the flag');
		Assert::contains('{% elseif category.icon %}', $menu, 'the icon stays while the option is off');
		Assert::contains('{% elseif child.icon %}', $menu);
		Assert::contains('{% elseif category.icon %}', $header);
		Assert::contains('{% elseif child.icon %}', $header);
		Assert::contains('object-cover', $menu, 'photos are cropped into their thumbs, not letterboxed');
		Assert::contains('object-cover', $header);
	},

	'menu category images: every locale ships the same new strings' => static function (): void {
		$keys = array(
			'entry_menu_category_images',
			'help_menu_category_images',
			'help_menu_category_images_pro',
			'text_menu_category_images_state_paid',
			'text_menu_category_images_state_free',
		);

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$language = menu_category_images_language($locale);

			foreach ($keys as $key) {
				Assert::true(
					isset($language[$key]) && trim((string)$language[$key]) !== '',
					$locale . ' is missing ' . $key
				);
			}

			Assert::contains('%s', $language['text_menu_category_images_state_paid'], $locale . ' must name the active theme');
			Assert::contains('%s', $language['text_menu_category_images_state_free'], $locale . ' must name the active theme');
		}
	},
);
