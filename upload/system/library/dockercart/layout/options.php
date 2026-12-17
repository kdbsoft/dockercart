<?php
/**
 * DockerCart layout selector options.
 *
 * Layouts are theme-scoped (`oc_layout.theme`): a storefront renders the active
 * theme's layout for a route and falls back to a shared one (`theme = ''`).
 * A theme scheme usually duplicates the shared layouts under its own theme
 * with the same names, so an admin dropdown that listed every row showed the
 * same names twice.
 *
 * This class builds the option list for one store's active theme: the theme's
 * own layouts plus shared layouts whose names are not duplicated by the theme.
 * A user-created shared layout with a unique name is always offered, even when
 * it targets a route the theme also covers, so it can still be assigned as an
 * explicit override. A currently selected layout is always kept (flag
 * `fallback`) so saving an unrelated field never silently reassigns it.
 *
 * @package    DockerCart
 * @subpackage Layout
 */

declare(strict_types=1);

namespace Dockercart\Layout;

final class Options {
	/**
	 * Layout options for the active theme.
	 *
	 * @param array<int, array<string, mixed>> $layouts rows with layout_id, name, theme
	 *
	 * @return array<int, array{layout_id: int, name: string, theme: string, fallback: bool}>
	 */
	public static function forTheme(array $layouts, string $theme, int $selected_id = 0): array {
		$theme_names = array();

		if ($theme !== '') {
			foreach ($layouts as $layout) {
				$layout_theme = (string)($layout['theme'] ?? '');

				if ($layout_theme !== $theme) {
					continue;
				}

				$name_key = self::nameKey((string)($layout['name'] ?? ''));

				if ($name_key !== '') {
					$theme_names[$name_key] = true;
				}
			}
		}

		$options = array();
		$included = array();
		$selected_row = null;

		foreach ($layouts as $layout) {
			$layout_id = (int)($layout['layout_id'] ?? 0);

			if ($layout_id <= 0) {
				continue;
			}

			if ($layout_id === $selected_id) {
				$selected_row = $layout;
			}

			$layout_theme = (string)($layout['theme'] ?? '');

			if ($theme !== '' && $layout_theme === $theme) {
				// The active theme's own layouts are always offered.
			} elseif ($layout_theme === '') {
				if ($theme !== '') {
					$name_key = self::nameKey((string)($layout['name'] ?? ''));

					if ($name_key !== '' && isset($theme_names[$name_key])) {
						continue;
					}
				}
			} else {
				// Another theme's layout is not relevant to this store.
				continue;
			}

			$options[] = array(
				'layout_id' => $layout_id,
				'name' => (string)($layout['name'] ?? ''),
				'theme' => $layout_theme,
				'fallback' => false,
			);
			$included[$layout_id] = true;
		}

		if ($selected_id > 0 && !isset($included[$selected_id]) && $selected_row !== null) {
			$options[] = array(
				'layout_id' => $selected_id,
				'name' => (string)($selected_row['name'] ?? ''),
				'theme' => (string)($selected_row['theme'] ?? ''),
				'fallback' => true,
			);
		}

		return $options;
	}

	private static function nameKey(string $name): string {
		return mb_strtolower(trim($name));
	}
}
