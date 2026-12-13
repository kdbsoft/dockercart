<?php

declare(strict_types=1);

namespace Dockercart\Catalog;

/**
 * Brand colour of the storefront theme.
 *
 * The operator picks one hex colour in the theme settings
 * (`dockercart_theme_brand_color`, extension/module/dockercart_theme); the
 * storefront publishes it as CSS custom properties and the theme paints with
 * them:
 *
 *   --dc-brand          base colour (buttons, links, active states)
 *   --dc-brand-hover    12 % darker, for hover/active states
 *   --dc-brand-soft     10 % colour + 90 % white, for tinted backgrounds
 *   --dc-brand-contrast #ffffff or #111827, readable text on --dc-brand
 *
 * The bundled free `dockercart` theme hard-codes Tailwind's blue palette and
 * therefore never consumes these tokens: the setting is advertised as a
 * paid-theme feature and is applied only when the active theme directory is not
 * the bundled one (`isSupportedBy()`). This class is the single place that
 * decides both the derivation and that rule — the storefront event
 * (`catalog/controller/event/theme_brand.php`) and the admin form
 * both read them from here.
 *
 * Guarded by `tools/tests/cases/brand_color.php`.
 */
final class BrandColor {
	/**
	 * `oc_setting` key written by the theme settings form.
	 */
	public const SETTING_KEY = 'dockercart_theme_brand_color';

	/**
	 * Directory of the bundled free theme — the one theme that ignores the
	 * setting.
	 */
	public const FREE_THEME_DIRECTORY = 'dockercart';

	/**
	 * Fallback used for the admin preview when no colour is stored yet.
	 */
	public const DEFAULT_BRAND = '#2563eb';

	/**
	 * Relative luminance above which dark text is readable on the colour.
	 */
	private const CONTRAST_THRESHOLD = 0.55;

	/**
	 * How far the hover token moves towards black (0–1).
	 */
	private const HOVER_DARKEN = 0.12;

	/**
	 * How much of the brand colour is mixed into white for the soft token (0–1).
	 */
	private const SOFT_TINT = 0.10;

	/**
	 * Resolve the storefront theme directory the way `startup/theme` does:
	 * the `theme_<code>_directory` setting wins, the theme code is the fallback.
	 */
	public static function resolveDirectory(string $theme_code, string $configured_directory): string {
		$directory = strtolower(trim($configured_directory));

		if ($directory !== '') {
			return $directory;
		}

		return strtolower(trim($theme_code));
	}

	/**
	 * Brand tokens are a paid-theme feature: the bundled free theme is excluded.
	 */
	public static function isSupportedBy(string $template_directory): bool {
		$directory = strtolower(trim($template_directory));

		return $directory !== '' && $directory !== self::FREE_THEME_DIRECTORY;
	}

	/**
	 * Normalise any accepted spelling to `#rrggbb`.
	 *
	 * Accepts `#abc`, `#AABBCC`, `abc` or `AABBCC`; everything else (named
	 * colours, `rgb()`, alpha, garbage) is rejected so a value that reaches the
	 * storefront is always a safe 7-character CSS colour.
	 */
	public static function normalise(?string $value): ?string {
		$value = strtolower(trim((string)$value));

		if (strpos($value, '#') === 0) {
			$value = substr($value, 1);
		}

		if (!preg_match('/^(?:[0-9a-f]{3}|[0-9a-f]{6})$/', $value)) {
			return null;
		}

		if (strlen($value) === 3) {
			$value = $value[0] . $value[0] . $value[1] . $value[1] . $value[2] . $value[2];
		}

		return '#' . $value;
	}

	/**
	 * Derived token set for a stored value.
	 *
	 * @return array{brand: string, hover: string, soft: string, contrast: string}
	 */
	public static function palette(?string $value): array {
		$brand = self::normalise($value) ?? self::DEFAULT_BRAND;

		$channels = self::channels($brand);

		$hover = array();
		$soft = array();

		foreach ($channels as $channel) {
			$hover[] = (int)round($channel * (1 - self::HOVER_DARKEN));
			$soft[] = (int)round($channel * self::SOFT_TINT + 255 * (1 - self::SOFT_TINT));
		}

		return array(
			'brand' => $brand,
			'hover' => self::toHex($hover),
			'soft' => self::toHex($soft),
			'contrast' => self::luminance($channels) > self::CONTRAST_THRESHOLD ? '#111827' : '#ffffff',
		);
	}

	/**
	 * The `<style>` block the storefront injects into `<head>`.
	 *
	 * Returns an empty string when no (valid) colour is configured, so a store
	 * that never touched the setting ships no extra markup.
	 */
	public static function css(?string $value): string {
		if (self::normalise($value) === null) {
			return '';
		}

		$palette = self::palette($value);

		return '<style id="dc-brand-tokens">:root{'
			. '--dc-brand:' . $palette['brand'] . ';'
			. '--dc-brand-hover:' . $palette['hover'] . ';'
			. '--dc-brand-soft:' . $palette['soft'] . ';'
			. '--dc-brand-contrast:' . $palette['contrast'] . ';'
			. '}</style>';
	}

	/**
	 * @return array{0: int, 1: int, 2: int}
	 */
	private static function channels(string $hex): array {
		return array(
			(int)hexdec(substr($hex, 1, 2)),
			(int)hexdec(substr($hex, 3, 2)),
			(int)hexdec(substr($hex, 5, 2)),
		);
	}

	/**
	 * @param array<int, int> $channels
	 */
	private static function toHex(array $channels): string {
		return sprintf('#%02x%02x%02x', $channels[0], $channels[1], $channels[2]);
	}

	/**
	 * WCAG 2 relative luminance of an sRGB colour (0 = black, 1 = white).
	 *
	 * @param array<int, int> $channels
	 */
	private static function luminance(array $channels): float {
		$linear = array();

		foreach ($channels as $channel) {
			$value = $channel / 255;

			$linear[] = $value <= 0.03928 ? $value / 12.92 : pow(($value + 0.055) / 1.055, 2.4);
		}

		return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
	}
}
