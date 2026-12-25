<?php

declare(strict_types=1);

namespace Dockercart\Catalog;

/**
 * Category images in the storefront menu (paid themes only).
 *
 * The operator switches the feature on in the theme settings
 * (`dockercart_theme_menu_category_images`, extension/module/dockercart_theme,
 * right below the brand colour); when it is on, the header menu controllers
 * (`catalog/controller/common/menu.php` and the mobile tree in
 * `catalog/controller/common/header.php`) add a resized `image` thumbnail to
 * every category node (`category.image`, 80×80), falling back to the first
 * product photo in the category when the category has no `image` of its own,
 * and the theme renders it in place of the small category `icon`. The paid
 * themes' flat mega-menu image cards use `image/category-placeholder.svg`
 * when neither photo exists.
 *
 * Like the brand colour, this is a paid-theme feature: the bundled free
 * `dockercart` theme keeps showing only the icons. The free-theme rule and
 * the theme-directory resolution are not reimplemented here — they delegate
 * to {@see BrandColor}, the single source of truth for both. This class only
 * adds the on/off setting check on top of that rule.
 *
 * When the feature is off (or the theme is the free one) the controllers
 * leave `image` empty, so a store that never touched the setting ships no
 * extra thumbnail work.
 *
 * Guarded by `tools/tests/cases/theme_menu_category_images.php`.
 */
final class MenuCategoryImages {
	/**
	 * `oc_setting` key written by the theme settings form.
	 */
	public const SETTING_KEY = 'dockercart_theme_menu_category_images';

	/**
	 * Whether the stored setting value turns the feature on.
	 *
	 * The form posts `1`/`0`, so only `1`, `'1'` and `true` enable it;
	 * anything else (a missing row, `'0'`, garbage) means off.
	 */
	public static function isSettingEnabled(mixed $value): bool {
		return $value === 1 || $value === '1' || $value === true;
	}

	/**
	 * Category images are a paid-theme feature: the bundled free theme is
	 * excluded (see {@see BrandColor::isSupportedBy()}).
	 */
	public static function isSupportedBy(string $template_directory): bool {
		return BrandColor::isSupportedBy($template_directory);
	}

	/**
	 * Resolve the storefront theme directory the way `startup/theme` does
	 * (see {@see BrandColor::resolveDirectory()}).
	 */
	public static function resolveDirectory(string $theme_code, string $configured_directory): string {
		return BrandColor::resolveDirectory($theme_code, $configured_directory);
	}

	/**
	 * The full gate: the operator switched the feature on and the active
	 * theme is a paid one.
	 */
	public static function isEnabled(mixed $value, string $template_directory): bool {
		return self::isSettingEnabled($value) && self::isSupportedBy($template_directory);
	}
}
