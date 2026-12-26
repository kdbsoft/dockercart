<?php
/**
 * Banner dimensions resolver for the admin.
 *
 * Reads the desktop sizes declared by each theme's scheme.json and combines
 * them with the actual banner placements and module settings. Informational
 * only: nothing here validates or blocks a banner save.
 */

class ModelDesignBannerSize extends Model {
	/** @var array<string, array<string, mixed>> */
	private $contexts = array();

	/** @var array<int, array<int, string>> */
	private $banner_names = array();

	/** @var array<int, array<int, string>> */
	private $layout_routes = array();

	/** @var array<int, string> */
	private $language_codes = array();

	/**
	 * Scheme document, declared sizes and banner bindings for one theme.
	 *
	 * @return array<string, mixed>
	 */
	public function themeContext(string $theme, int $language_id): array {
		$cache_key = $theme . ':' . $language_id;

		if (isset($this->contexts[$cache_key])) {
			return $this->contexts[$cache_key];
		}

		$context = array(
			'theme' => $theme,
			'theme_name' => $theme,
			'document' => array(),
			'declared' => array(),
			'instances' => array(),
			'global_instances' => array(),
			'by_banner_id' => array(),
		);

		$file = DIR_CATALOG . 'view/theme/' . $theme . '/' . \Dockercart\Theme\Scheme::FILE;

		if (is_file($file)) {
			$result = \Dockercart\Theme\Scheme::read($file);

			if (!empty($result['ok']) && is_array($result['document'])) {
				$document = $result['document'];
				$language_code = $this->languageCode($language_id);

				$context['document'] = $document;
				$context['declared'] = \Dockercart\Theme\BannerSizes::declared($document, $language_code);
				$context['theme_name'] = $this->themeName($document, $language_code, $theme);

				$layouts = isset($document['layout']) && is_array($document['layout']) ? $document['layout'] : array();

				foreach ($layouts as $layout) {
					if (!is_array($layout)) {
						continue;
					}

					$layout_key = isset($layout['key']) ? (string)$layout['key'] : '';
					$modules = isset($layout['modules']) && is_array($layout['modules']) ? $layout['modules'] : array();

					foreach ($modules as $module) {
						if (!is_array($module) || !isset($module['instance']) || !is_array($module['instance'])) {
							continue;
						}

						$instance = $module['instance'];
						$instance_key = isset($instance['key']) ? (string)$instance['key'] : '';
						$setting = isset($instance['setting']) && is_array($instance['setting']) ? $instance['setting'] : array();
						$reference = isset($setting['banner_id']) ? (string)$setting['banner_id'] : '';

						if ($instance_key === '' || !str_starts_with($reference, '$banner:')) {
							continue;
						}

						$banner_key = substr($reference, strlen('$banner:'));

						if ($banner_key === '') {
							continue;
						}

						if ($layout_key !== '') {
							$context['instances'][$layout_key . '|' . $instance_key] = $banner_key;
						}

						if (!isset($context['global_instances'][$instance_key])) {
							$context['global_instances'][$instance_key] = $banner_key;
						}
					}
				}
			}
		}

		$context['by_banner_id'] = $this->appliedBannerKeys($theme);

		$this->contexts[$cache_key] = $context;

		return $context;
	}

	/**
	 * Banner size information for one module instance.
	 *
	 * @param array<string, mixed> $context
	 * @param array<string, mixed> $module_row
	 *
	 * @return array{recommended: array<string, mixed>|null, configured: array{width: int, height: int}|null, resolved: array<string, mixed>|null}|null
	 */
	public function moduleSize(array $context, array $module_row, string $layout_key = ''): ?array {
		$setting = isset($module_row['setting']) ? $module_row['setting'] : array();

		if (is_string($setting)) {
			$setting = json_decode($setting, true);
		}

		if (!is_array($setting)) {
			return null;
		}

		$banner_id = isset($setting['banner_id']) ? (int)$setting['banner_id'] : 0;

		if ($banner_id <= 0) {
			return null;
		}

		$configured = \Dockercart\Theme\BannerSizes::fromSetting($setting);
		$bound = array();
		$module_key = isset($module_row['scheme_key']) ? (string)$module_row['scheme_key'] : '';
		$instances = isset($context['instances']) && is_array($context['instances']) ? $context['instances'] : array();
		$global_instances = isset($context['global_instances']) && is_array($context['global_instances']) ? $context['global_instances'] : array();

		if ($module_key !== '') {
			if ($layout_key !== '' && isset($instances[$layout_key . '|' . $module_key])) {
				$bound[] = (string)$instances[$layout_key . '|' . $module_key];
			}

			if (isset($global_instances[$module_key])) {
				$bound[] = (string)$global_instances[$module_key];
			}
		}

		$by_banner = isset($context['by_banner_id']) && is_array($context['by_banner_id']) ? $context['by_banner_id'] : array();

		if (isset($by_banner[$banner_id]) && is_array($by_banner[$banner_id])) {
			foreach ($by_banner[$banner_id] as $key) {
				$bound[] = (string)$key;
			}
		}

		$bound = array_values(array_unique($bound));
		$document = isset($context['document']) && is_array($context['document']) ? $context['document'] : array();
		$declared = isset($context['declared']) && is_array($context['declared']) ? $context['declared'] : array();
		$keys = \Dockercart\Theme\BannerSizes::matchKeys($document, $bound, $this->bannerNames($banner_id));
		$recommended = null;

		foreach ($keys as $key) {
			if (!isset($declared[$key]) || !is_array($declared[$key])) {
				continue;
			}

			$declaration = $declared[$key];
			$portrait = \Dockercart\Theme\BannerSizes::portraitPair($declaration);

			$recommended = array(
				'width' => (int)$declaration['width'],
				'height' => (int)$declaration['height'],
				'portrait_width' => $portrait['width'],
				'portrait_height' => $portrait['height'],
				'key' => (string)$key,
				'name' => (string)$declaration['name'],
			);

			break;
		}

		return array(
			'recommended' => $recommended,
			'configured' => $configured,
			'resolved' => \Dockercart\Theme\BannerSizes::resolve($recommended, $configured),
		);
	}

	/**
	 * Placements and declared sizes for the banner editor.
	 *
	 * @return array{rows: array<int, array<string, mixed>>, has: bool}
	 */
	public function bannerInfo(int $banner_id, int $language_id): array {
		$rows = array();
		$query = $this->db->query("SELECT lm.layout_id, lm.position, lm.sort_order, l.theme, l.scheme_key AS layout_scheme_key, COALESCE(NULLIF(ld.name, ''), l.name) AS layout_name, m.module_id, m.code AS module_code, m.name AS module_name, m.scheme_key AS module_scheme_key, m.setting FROM " . DB_PREFIX . "layout_module lm INNER JOIN " . DB_PREFIX . "layout l ON (l.layout_id = lm.layout_id) INNER JOIN " . DB_PREFIX . "module m ON (lm.code = CONCAT(m.code, '.', m.module_id)) LEFT JOIN " . DB_PREFIX . "layout_description ld ON (ld.layout_id = l.layout_id AND ld.language_id = '" . (int)$language_id . "') ORDER BY l.theme ASC, layout_name ASC, lm.position ASC, lm.sort_order ASC");

		foreach ($query->rows as $row) {
			$setting = json_decode((string)$row['setting'], true);

			if (!is_array($setting) || (int)($setting['banner_id'] ?? 0) !== $banner_id) {
				continue;
			}

			$theme = (string)$row['theme'];
			$context = $this->themeContext($theme, $language_id);
			$module_row = array(
				'module_id' => (int)$row['module_id'],
				'code' => (string)$row['module_code'],
				'name' => (string)$row['module_name'],
				'setting' => $setting,
				'scheme_theme' => $theme,
				'scheme_key' => (string)$row['module_scheme_key'],
			);
			$size = $this->moduleSize($context, $module_row, (string)$row['layout_scheme_key']);
			$module_name = trim((string)$row['module_name']);

			if ($module_name === '') {
				$module_name = (string)$row['module_code'];
			}

			$recommended = $size !== null ? $size['recommended'] : null;
			$configured = $size !== null ? $size['configured'] : null;
			$resolved = $size !== null ? $size['resolved'] : null;
			$recommended_labels = \Dockercart\Theme\BannerSizes::labels($recommended);
			$configured_labels = \Dockercart\Theme\BannerSizes::labels($configured);
			$resolved_labels = \Dockercart\Theme\BannerSizes::labels($resolved);

			$rows[] = array(
				'theme' => $theme,
				'theme_name' => (string)($context['theme_name'] ?? $theme),
				'layout' => (string)($row['layout_name'] ?? ''),
				'layout_id' => (int)$row['layout_id'],
				'routes' => $this->layoutRoutes((int)$row['layout_id']),
				'position' => (string)$row['position'],
				'module' => $module_name,
				'module_code' => (string)$row['module_code'],
				'recommended' => $recommended,
				'configured' => $configured,
				'resolved' => $resolved,
				'recommended_label' => $recommended_labels['primary'],
				'recommended_orientation' => $recommended_labels['orientation'],
				'recommended_portrait_label' => $recommended_labels['portrait'],
				'configured_label' => $configured_labels['primary'],
				'configured_orientation' => $configured_labels['orientation'],
				'configured_portrait_label' => $configured_labels['portrait'],
				'size_label' => $resolved_labels['primary'],
				'size_orientation' => $resolved_labels['orientation'],
				'portrait_size_label' => $resolved_labels['portrait'],
			);
		}

		// An unplaced banner can still be bound to a theme declaration (for
		// example while building a new layout): show those sizes as reference.
		if ($rows === array()) {
			$this->load->model('design/theme_scheme');
			$names = $this->bannerNames($banner_id);

			foreach ($this->model_design_theme_scheme->themeDirectories() as $theme) {
				$theme = (string)$theme;
				$context = $this->themeContext($theme, $language_id);
				$by_banner = isset($context['by_banner_id']) && is_array($context['by_banner_id']) ? $context['by_banner_id'] : array();
				$bound = array();

				if (isset($by_banner[$banner_id]) && is_array($by_banner[$banner_id])) {
					foreach ($by_banner[$banner_id] as $key) {
						$bound[] = (string)$key;
					}
				}

				$document = isset($context['document']) && is_array($context['document']) ? $context['document'] : array();
				$declared = isset($context['declared']) && is_array($context['declared']) ? $context['declared'] : array();

				foreach (\Dockercart\Theme\BannerSizes::matchKeys($document, $bound, $names) as $key) {
					if (!isset($declared[$key]) || !is_array($declared[$key])) {
						continue;
					}

					$declaration = $declared[$key];
					$portrait = \Dockercart\Theme\BannerSizes::portraitPair($declaration);
					$recommended = array(
						'width' => (int)$declaration['width'],
						'height' => (int)$declaration['height'],
						'portrait_width' => $portrait['width'],
						'portrait_height' => $portrait['height'],
						'key' => (string)$key,
						'name' => (string)$declaration['name'],
					);
					$resolved = \Dockercart\Theme\BannerSizes::resolve($recommended, null);
					$recommended_labels = \Dockercart\Theme\BannerSizes::labels($recommended);
					$resolved_labels = \Dockercart\Theme\BannerSizes::labels($resolved);

					$rows[] = array(
						'theme' => $theme,
						'theme_name' => (string)($context['theme_name'] ?? $theme),
						'layout' => '',
						'layout_id' => 0,
						'routes' => array(),
						'position' => '',
						'module' => (string)$declaration['name'],
						'module_code' => '',
						'recommended' => $recommended,
						'configured' => null,
						'resolved' => $resolved,
						'recommended_label' => $recommended_labels['primary'],
						'recommended_orientation' => $recommended_labels['orientation'],
						'recommended_portrait_label' => $recommended_labels['portrait'],
						'configured_label' => '',
						'configured_orientation' => '',
						'configured_portrait_label' => '',
						'size_label' => $resolved_labels['primary'],
						'size_orientation' => $resolved_labels['orientation'],
						'portrait_size_label' => $resolved_labels['portrait'],
					);
				}
			}
		}

		return array(
			'rows' => $rows,
			'has' => $rows !== array(),
		);
	}

	/**
	 * Actual pixel dimensions of a local image inside `DIR_IMAGE`.
	 *
	 * @return array{width: int, height: int}|null
	 */
	public function imageDimensions(string $path): ?array {
		$path = trim($path);

		if ($path === '' || preg_match('#^[a-z][a-z0-9+.-]*:|^//#i', $path)) {
			return null;
		}

		$file = DIR_IMAGE . ltrim($path, '/');

		if (!is_file($file)) {
			return null;
		}

		$info = @getimagesize($file);

		if (!is_array($info) || (int)$info[0] <= 0 || (int)$info[1] <= 0) {
			return null;
		}

		return array('width' => (int)$info[0], 'height' => (int)$info[1]);
	}

	/**
	 * Snapshot banner bindings for one theme across every store.
	 *
	 * @return array<int, array<int, string>>
	 */
	private function appliedBannerKeys(string $theme): array {
		$query = $this->db->query("SELECT snapshot FROM " . DB_PREFIX . "theme_scheme WHERE theme = '" . $this->db->escape($theme) . "' AND scheme_key = '" . $this->db->escape(\Dockercart\Theme\Importer::SCHEME_KEY) . "'");
		$map = array();

		foreach ($query->rows as $row) {
			$snapshot = json_decode((string)$row['snapshot'], true);

			if (!is_array($snapshot) || !isset($snapshot['banners']) || !is_array($snapshot['banners'])) {
				continue;
			}

			foreach ($snapshot['banners'] as $key => $entry) {
				$banner_id = is_array($entry) ? (int)($entry['id'] ?? 0) : 0;

				if ($banner_id <= 0) {
					continue;
				}

				if (!isset($map[$banner_id])) {
					$map[$banner_id] = array();
				}

				if (!in_array((string)$key, $map[$banner_id], true)) {
					$map[$banner_id][] = (string)$key;
				}
			}
		}

		return $map;
	}

	/**
	 * Localized and base names of a banner.
	 *
	 * @return array<int, string>
	 */
	private function bannerNames(int $banner_id): array {
		if (isset($this->banner_names[$banner_id])) {
			return $this->banner_names[$banner_id];
		}

		$names = array();
		$this->load->model('design/banner');
		$banner = $this->model_design_banner->getBanner($banner_id);

		if (is_array($banner) && isset($banner['name']) && trim((string)$banner['name']) !== '') {
			$names[] = trim((string)$banner['name']);
		}

		foreach ($this->model_design_banner->getBannerDescriptions($banner_id) as $description) {
			if (is_array($description) && isset($description['name']) && trim((string)$description['name']) !== '') {
				$names[] = trim((string)$description['name']);
			}
		}

		$this->banner_names[$banner_id] = array_values(array_unique($names));

		return $this->banner_names[$banner_id];
	}

	/**
	 * @return array<int, string>
	 */
	private function layoutRoutes(int $layout_id): array {
		if (isset($this->layout_routes[$layout_id])) {
			return $this->layout_routes[$layout_id];
		}

		$query = $this->db->query("SELECT route FROM " . DB_PREFIX . "layout_route WHERE layout_id = '" . (int)$layout_id . "' ORDER BY route ASC");
		$routes = array();

		foreach ($query->rows as $row) {
			$routes[] = (string)$row['route'];
		}

		$this->layout_routes[$layout_id] = $routes;

		return $routes;
	}

	private function languageCode(int $language_id): string {
		if (isset($this->language_codes[$language_id])) {
			return $this->language_codes[$language_id];
		}

		$this->language_codes[$language_id] = '';
		$this->load->model('localisation/language');

		foreach ($this->model_localisation_language->getLanguages() as $language) {
			if ((int)$language['language_id'] === $language_id) {
				$this->language_codes[$language_id] = (string)$language['code'];
				break;
			}
		}

		return $this->language_codes[$language_id];
	}

	/**
	 * @param array<string, mixed> $document
	 */
	private function themeName(array $document, string $language_code, string $fallback): string {
		$names = isset($document['name']) && is_array($document['name']) ? $document['name'] : array();

		if ($language_code !== '' && isset($names[$language_code]) && is_string($names[$language_code]) && trim($names[$language_code]) !== '') {
			return trim($names[$language_code]);
		}

		foreach ($names as $name) {
			if (is_string($name) && trim($name) !== '') {
				return trim($name);
			}
		}

		return $fallback;
	}
}
