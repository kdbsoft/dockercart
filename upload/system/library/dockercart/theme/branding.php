<?php

declare(strict_types=1);

namespace Dockercart\Theme;

/**
 * Resolves the store branding from the DockerCart Theme Settings module
 * (`extension/module/dockercart_theme`).
 *
 * The theme settings are the single source of the light/dark storefront logo
 * and the favicon master: storefront controllers, outgoing mail, the admin
 * favicon and the standalone builders all read them through this class.
 * Light artwork is for white surfaces (header, checkout, emails); dark artwork
 * is only used where the theme explicitly renders on a dark background and
 * never falls back to the light logo.
 *
 * Guarded by `tools/tests/cases/theme_branding.php`.
 */
final class Branding {
	/**
	 * `oc_setting` keys written by the theme settings form.
	 */
	public const LIGHT_LOGO_KEY = 'dockercart_theme_logo_light';
	public const DARK_LOGO_KEY = 'dockercart_theme_logo_dark';
	public const FAVICON_KEY = 'dockercart_theme_favicon_master';

	/**
	 * Pre-module storage location of the favicon master; still honoured when
	 * the current key has not been filled yet.
	 */
	public const LEGACY_FAVICON_KEY = 'theme_dockercart_favicon_master';

	/**
	 * Relative path of the light-banner logo, or '' when it is not set or the
	 * file is missing from the image directory.
	 */
	public static function lightLogo(\Config $config, string $imageDir = DIR_IMAGE): string {
		return self::existing((string)$config->get(self::LIGHT_LOGO_KEY), $imageDir);
	}

	/**
	 * Relative path of the dark-background logo, or '' when unset/missing.
	 * Never falls back to the light logo.
	 */
	public static function darkLogo(\Config $config, string $imageDir = DIR_IMAGE): string {
		return self::existing((string)$config->get(self::DARK_LOGO_KEY), $imageDir);
	}

	/**
	 * Relative path of the favicon master, or '' when neither the current nor
	 * the legacy setting points at an existing file.
	 */
	public static function favicon(\Config $config, string $imageDir = DIR_IMAGE): string {
		$path = trim((string)$config->get(self::FAVICON_KEY));

		if ($path === '') {
			$path = trim((string)$config->get(self::LEGACY_FAVICON_KEY));
		}

		return self::existing($path, $imageDir);
	}

	/**
	 * Public URL of a resolved branding image, or '' when no path is stored.
	 */
	public static function url(string $base, string $path): string {
		if ($path === '') {
			return '';
		}

		return rtrim($base, '/') . '/image/' . ltrim($path, '/');
	}

	private static function existing(string $path, string $imageDir): string {
		$path = trim($path);

		if ($path === '') {
			return '';
		}

		$file = rtrim($imageDir, '/') . '/' . ltrim($path, '/');

		return is_file($file) ? $path : '';
	}
}
