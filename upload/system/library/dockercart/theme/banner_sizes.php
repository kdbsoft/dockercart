<?php
/**
 * Theme banner dimensions — pure helpers over a validated scheme document.
 *
 * A theme declares the primary size it expects for a banner under
 * `banners.<key>.width` / `height` and may declare an explicit portrait pair
 * under `portrait_width` / `portrait_height`. There is no implicit portrait
 * size: without an explicit pair the portrait dimensions stay 0 × 0. The
 * admin shows the declared orientations in the banner editor and the Layout
 * Builder, falling back to a module's configured `width`/`height` when the
 * theme does not declare one.
 *
 * @package    DockerCart
 * @subpackage Theme
 */

declare(strict_types=1);

namespace Dockercart\Theme;

final class BannerSizes {
	/** Largest accepted banner dimension, in pixels. */
	public const MAX_PIXELS = 100000;

	/** Minimum resize width for a full-width banner (desktop viewport). */
	public const FULL_WIDTH_MIN_WIDTH = 1920;

	/**
	 * Banner declarations that carry a usable primary size.
	 *
	 * @param array<string, mixed> $document      normalized scheme document
	 * @param string               $language_code preferred name language
	 *
	 * @return array<string, array{key: string, name: string, names: array<string, string>, width: int, height: int, portrait_width: int, portrait_height: int}>
	 */
	public static function declared(array $document, string $language_code = ''): array {
		$banners = isset($document['banners']) && is_array($document['banners']) ? $document['banners'] : array();
		$declared = array();

		foreach ($banners as $key => $banner) {
			if (!is_array($banner)) {
				continue;
			}

			$width = isset($banner['width']) && is_numeric($banner['width']) ? (int)$banner['width'] : 0;
			$height = isset($banner['height']) && is_numeric($banner['height']) ? (int)$banner['height'] : 0;

			if ($width <= 0 || $height <= 0) {
				continue;
			}

			$names = self::nameMap($banner['name'] ?? array());
			$portrait = self::portraitPair($banner);
			$declared[(string)$key] = array(
				'key' => (string)$key,
				'name' => self::pickName($names, $language_code, (string)$key),
				'names' => $names,
				'width' => $width,
				'height' => $height,
				'portrait_width' => $portrait['width'],
				'portrait_height' => $portrait['height'],
			);
		}

		return $declared;
	}

	/**
	 * Sized declarations that belong to a banner.
	 *
	 * Explicit keys (an applied snapshot binding or a scheme instance reference)
	 * win over a case-insensitive localized name match.
	 *
	 * @param array<string, mixed> $document
	 * @param array<int, string>   $bound_keys
	 * @param array<int, string>   $names
	 *
	 * @return array<int, string>
	 */
	public static function matchKeys(array $document, array $bound_keys, array $names): array {
		$declared = self::declared($document);
		$matched = array();

		foreach ($bound_keys as $key) {
			$key = (string)$key;

			if (isset($declared[$key]) && !in_array($key, $matched, true)) {
				$matched[] = $key;
			}
		}

		if ($matched !== array()) {
			return $matched;
		}

		$wanted = array();

		foreach ($names as $name) {
			$name = mb_strtolower(trim((string)$name));

			if ($name !== '') {
				$wanted[$name] = true;
			}
		}

		if ($wanted === array()) {
			return array();
		}

		foreach ($declared as $key => $declaration) {
			foreach ($declaration['names'] as $name) {
				if (isset($wanted[mb_strtolower(trim((string)$name))])) {
					$matched[] = $key;
					break;
				}
			}
		}

		return $matched;
	}

	/**
	 * Width the banner image must be resized to.
	 *
	 * A full-width banner ignores the configured width for layout and bleeds
	 * across the viewport, so its source image is generated at a desktop width
	 * instead of being upscaled by CSS from the configured crop size. The
	 * configured width still defines the crop aspect ratio (with the height).
	 *
	 * @param array<string, mixed> $setting
	 */
	public static function resizeWidth(array $setting): int {
		$width = isset($setting['width']) && is_numeric($setting['width']) ? (int)$setting['width'] : 0;

		if (!empty($setting['full_width'])) {
			return max(self::FULL_WIDTH_MIN_WIDTH, $width);
		}

		return $width;
	}

	/**
	 * Module setting `width`/`height` as a usable size pair (modules store
	 * strings). Modules declare no separate portrait pair.
	 *
	 * @param array<string, mixed> $setting
	 *
	 * @return array{width: int, height: int, portrait_width: int, portrait_height: int}|null
	 */
	public static function fromSetting(array $setting): ?array {
		$width = isset($setting['width']) && is_numeric($setting['width']) ? (int)$setting['width'] : 0;
		$height = isset($setting['height']) && is_numeric($setting['height']) ? (int)$setting['height'] : 0;

		if ($width <= 0 || $height <= 0) {
			return null;
		}

		return array(
			'width' => $width,
			'height' => $height,
			'portrait_width' => 0,
			'portrait_height' => 0,
		);
	}

	/**
	 * Recommended size first, configured module size as the fallback.
	 *
	 * @param array<string, mixed>|null $recommended
	 * @param array<string, mixed>|null $configured
	 *
	 * @return array{width: int, height: int, portrait_width: int, portrait_height: int, source: string, label: string, portrait_label: string}|null
	 */
	public static function resolve(?array $recommended, ?array $configured): ?array {
		$size = self::size($recommended);

		if ($size !== null) {
			return self::resolved($recommended, $size, 'recommended');
		}

		$size = self::size($configured);

		if ($size !== null) {
			return self::resolved($configured, $size, 'configured');
		}

		return null;
	}

	/** Full human-readable size: `1000 × 300 px`. */
	public static function label(int $width, int $height): string {
		if ($width <= 0 || $height <= 0) {
			return '';
		}

		return $width . ' × ' . $height . ' px';
	}

	/** Compact badge label: `1000×300`. */
	public static function short(int $width, int $height): string {
		if ($width <= 0 || $height <= 0) {
			return '';
		}

		return $width . '×' . $height;
	}

	/**
	 * @param array<string, mixed> $source
	 * @param array{width: int, height: int} $size
	 *
	 * @return array{width: int, height: int, portrait_width: int, portrait_height: int, source: string, label: string, portrait_label: string}
	 */
	private static function resolved(array $source, array $size, string $source_name): array {
		$portrait = self::portraitPair($source);

		return array(
			'width' => $size['width'],
			'height' => $size['height'],
			'portrait_width' => $portrait['width'],
			'portrait_height' => $portrait['height'],
			'source' => $source_name,
			'label' => self::label($size['width'], $size['height']),
			'portrait_label' => self::label($portrait['width'], $portrait['height']),
		);
	}

	/**
	 * Explicit portrait pair only — 0 × 0 when the source declares none.
	 *
	 * @param array<string, mixed> $size
	 *
	 * @return array{width: int, height: int}
	 */
	public static function portraitPair(array $size): array {
		$width = isset($size['portrait_width']) && is_numeric($size['portrait_width']) ? (int)$size['portrait_width'] : 0;
		$height = isset($size['portrait_height']) && is_numeric($size['portrait_height']) ? (int)$size['portrait_height'] : 0;

		if ($width > 0 && $height > 0) {
			return array('width' => $width, 'height' => $height);
		}

		return array('width' => 0, 'height' => 0);
	}

	/** Orientation of a size pair: landscape, portrait, square or '' when invalid. */
	public static function orientation(int $width, int $height): string {
		if ($width <= 0 || $height <= 0) {
			return '';
		}

		if ($width > $height) {
			return 'landscape';
		}

		if ($height > $width) {
			return 'portrait';
		}

		return 'square';
	}

	/**
	 * Display labels for one size array (primary pair + optional explicit portrait pair).
	 *
	 * @param array<string, mixed>|null $size
	 *
	 * @return array{primary: string, orientation: string, portrait: string}
	 */
	public static function labels(?array $size): array {
		$resolved = self::size($size);

		if ($resolved === null) {
			return array('primary' => '', 'orientation' => '', 'portrait' => '');
		}

		$portrait = self::portraitPair($size);

		return array(
			'primary' => self::label($resolved['width'], $resolved['height']),
			'orientation' => self::orientation($resolved['width'], $resolved['height']),
			'portrait' => self::label($portrait['width'], $portrait['height']),
		);
	}

	/**
	 * @param array<string, mixed>|null $size
	 *
	 * @return array{width: int, height: int}|null
	 */
	private static function size(?array $size): ?array {
		if ($size === null) {
			return null;
		}

		$width = isset($size['width']) && is_numeric($size['width']) ? (int)$size['width'] : 0;
		$height = isset($size['height']) && is_numeric($size['height']) ? (int)$size['height'] : 0;

		if ($width <= 0 || $height <= 0) {
			return null;
		}

		return array('width' => $width, 'height' => $height);
	}

	/**
	 * @param mixed $value
	 *
	 * @return array<string, string>
	 */
	private static function nameMap($value): array {
		$map = array();

		if (!is_array($value)) {
			return $map;
		}

		foreach ($value as $language => $name) {
			if (is_string($name) && trim($name) !== '') {
				$map[(string)$language] = trim($name);
			}
		}

		return $map;
	}

	/**
	 * @param array<string, string> $names
	 */
	private static function pickName(array $names, string $language_code, string $fallback): string {
		if ($language_code !== '' && isset($names[$language_code])) {
			return $names[$language_code];
		}

		foreach ($names as $name) {
			return $name;
		}

		return $fallback;
	}
}
