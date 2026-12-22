<?php
/**
 * Theme banner dimensions — pure helpers over a validated scheme document.
 *
 * A theme declares the desktop size it expects for a banner under
 * `banners.<key>.width` / `height`. The admin shows those sizes in the banner
 * editor and the Layout Builder, falling back to a module's configured
 * `width`/`height` when the theme does not declare one.
 *
 * @package    DockerCart
 * @subpackage Theme
 */

declare(strict_types=1);

namespace Dockercart\Theme;

final class BannerSizes {
	/** Largest accepted banner dimension, in pixels. */
	public const MAX_PIXELS = 100000;

	/**
	 * Banner declarations that carry a usable desktop size.
	 *
	 * @param array<string, mixed> $document      normalized scheme document
	 * @param string               $language_code preferred name language
	 *
	 * @return array<string, array{key: string, name: string, names: array<string, string>, width: int, height: int}>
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
			$declared[(string)$key] = array(
				'key' => (string)$key,
				'name' => self::pickName($names, $language_code, (string)$key),
				'names' => $names,
				'width' => $width,
				'height' => $height,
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
	 * Module setting `width`/`height` as a usable size (modules store strings).
	 *
	 * @param array<string, mixed> $setting
	 *
	 * @return array{width: int, height: int}|null
	 */
	public static function fromSetting(array $setting): ?array {
		$width = isset($setting['width']) && is_numeric($setting['width']) ? (int)$setting['width'] : 0;
		$height = isset($setting['height']) && is_numeric($setting['height']) ? (int)$setting['height'] : 0;

		if ($width <= 0 || $height <= 0) {
			return null;
		}

		return array('width' => $width, 'height' => $height);
	}

	/**
	 * Recommended size first, configured module size as the fallback.
	 *
	 * @param array<string, mixed>|null $recommended
	 * @param array<string, mixed>|null $configured
	 *
	 * @return array{width: int, height: int, source: string, label: string}|null
	 */
	public static function resolve(?array $recommended, ?array $configured): ?array {
		$size = self::size($recommended);

		if ($size !== null) {
			return array(
				'width' => $size['width'],
				'height' => $size['height'],
				'source' => 'recommended',
				'label' => self::label($size['width'], $size['height']),
			);
		}

		$size = self::size($configured);

		if ($size !== null) {
			return array(
				'width' => $size['width'],
				'height' => $size['height'],
				'source' => 'configured',
				'label' => self::label($size['width'], $size['height']),
			);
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
