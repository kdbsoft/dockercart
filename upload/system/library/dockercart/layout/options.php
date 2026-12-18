<?php
/**
 * DockerCart layout selector options.
 *
 * Every layout belongs to a theme (`oc_layout.theme`, platform default
 * `dockercart`): a store renders its active theme's composition and never a
 * foreign one. This class builds the option list for one store's active theme
 * — the theme's own layouts; other themes' rows stay hidden. A currently
 * selected layout is always kept (flag `fallback`) so saving an unrelated field
 * never silently reassigns it, even when it belongs to another theme.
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

			if ($layout_theme !== $theme) {
				// Another theme's layout is not part of this store's composition.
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
}
