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

use Dockercart\Theme\Importer;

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

	/**
	 * Default layout id of one theme for a store.
	 *
	 * The theme layout bound to the store's empty route pattern is the default;
	 * when both a scheme-owned `default` row and a re-homed legacy row (no
	 * `scheme_key`) are bound, the scheme row wins, otherwise the lowest id.
	 * Without an empty-route binding, only a scheme-owned `default` row counts
	 * (the scheme apply adds the store binding). 0 when the theme has none.
	 *
	 * @param array<int, array<string, mixed>> $layouts rows with layout_id, theme, scheme_key
	 * @param array<int, array<string, mixed>> $routes rows with layout_id, store_id, route
	 */
	public static function defaultLayoutId(array $layouts, array $routes, string $theme, int $store_id = 0): int {
		if ($theme === '') {
			return 0;
		}

		$theme_layouts = array();

		foreach ($layouts as $layout) {
			$layout_id = (int)($layout['layout_id'] ?? 0);

			if ($layout_id <= 0 || (string)($layout['theme'] ?? '') !== $theme) {
				continue;
			}

			$theme_layouts[$layout_id] = $layout;
		}

		if ($theme_layouts === array()) {
			return 0;
		}

		$bound = array();

		foreach ($routes as $route) {
			if ((string)($route['route'] ?? '') !== '' || (int)($route['store_id'] ?? 0) !== $store_id) {
				continue;
			}

			$layout_id = (int)($route['layout_id'] ?? 0);

			if (isset($theme_layouts[$layout_id])) {
				$bound[$layout_id] = $layout_id;
			}
		}

		if ($bound !== array()) {
			$candidates = array_values($bound);
		} else {
			$candidates = array();

			foreach ($theme_layouts as $layout_id => $layout) {
				if ((string)($layout['scheme_key'] ?? '') === Importer::SCHEME_KEY) {
					$candidates[] = (int)$layout_id;
				}
			}
		}

		if ($candidates === array()) {
			return 0;
		}

		sort($candidates);

		foreach ($candidates as $layout_id) {
			if ((string)($theme_layouts[$layout_id]['scheme_key'] ?? '') === Importer::SCHEME_KEY) {
				return (int)$layout_id;
			}
		}

		return (int)$candidates[0];
	}
}
