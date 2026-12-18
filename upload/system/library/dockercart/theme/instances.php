<?php
/**
 * Theme ownership filter for module instances.
 *
 * A module instance belongs to the theme stored in `oc_module.scheme_theme`
 * (the theme directory; the platform default is `dockercart`). Instances
 * created by a theme page scheme carry their theme; manually created
 * instances are stamped with the active theme when they are added. The admin
 * instance lists are scoped to the active theme, so another theme's instances
 * never leak into them.
 *
 * @package    DockerCart
 * @subpackage Theme
 */

declare(strict_types=1);

namespace Dockercart\Theme;

final class Instances {
	/**
	 * Keeps only the instances owned by the given theme directory.
	 *
	 * @param array<int, array<string, mixed>> $modules rows from oc_module
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function forTheme(array $modules, string $theme): array {
		$theme = trim($theme);
		$result = array();

		foreach ($modules as $module) {
			if ((string)($module['scheme_theme'] ?? '') === $theme) {
				$result[] = $module;
			}
		}

		return $result;
	}
}
