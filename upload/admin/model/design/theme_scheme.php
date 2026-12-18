<?php
/**
 * Theme page scheme — admin storage adapter.
 *
 * Implements `Dockercart\Theme\Repository` on top of the existing admin models,
 * so the storefront cache prefixes keep being invalidated by the models that own
 * those tables:
 *
 *   - layouts, descriptions and `layout_module` rows → `design/layout`
 *     (`addLayout`/`editLayout`/`deleteLayout`, each drops `layout`)
 *   - module instances → `setting/module` (`addModule`/`editModule`/
 *     `deleteModule`, each drops `module`, the delete also `layout`)
 *
 * Only per-store `oc_layout_route` rows (a layout's content is global, its
 * bindings are not) and the scheme bookkeeping table are written here directly —
 * both cached prefixes are dropped in the same call.
 *
 * @package    DockerCart
 * @subpackage Admin
 */

class ModelDesignThemeScheme extends Model implements \Dockercart\Theme\Repository {
	public function languages(): array {
		$this->load->model('localisation/language');

		$languages = array();

		foreach ($this->model_localisation_language->getLanguages() as $language) {
			$languages[(string)$language['code']] = (int)$language['language_id'];
		}

		return $languages;
	}

	public function installedModules(): array {
		$this->load->model('setting/extension');

		return array_values(array_map('strval', $this->model_setting_extension->getInstalled('module')));
	}

	public function stores(): array {
		$this->load->model('setting/store');

		$stores = array(0);

		foreach ($this->model_setting_store->getStores() as $store) {
			$stores[] = (int)$store['store_id'];
		}

		return $stores;
	}

	public function layoutByScheme(string $theme, string $scheme_key): ?array {
		$this->load->model('design/layout');

		return $this->model_design_layout->getLayoutByScheme($theme, $scheme_key);
	}

	public function unclaimedLayouts(string $theme): array {
		$this->load->model('design/layout');

		$layouts = array();

		foreach ($this->model_design_layout->getLayouts(array('theme' => $theme)) as $row) {
			if ((string)($row['scheme_key'] ?? '') === '') {
				$layouts[] = $row;
			}
		}

		return $layouts;
	}

	public function unclaimedModules(string $theme): array {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "module WHERE scheme_theme = '" . $this->db->escape($theme) . "' AND scheme_key = '' ORDER BY module_id ASC");

		$modules = array();

		foreach ($query->rows as $row) {
			$row['module_id'] = (int)$row['module_id'];
			$row['setting'] = json_decode((string)$row['setting'], true);

			if (!is_array($row['setting'])) {
				$row['setting'] = array();
			}

			$modules[] = $row;
		}

		return $modules;
	}

	public function claimLayout(int $layout_id, string $scheme_key): void {
		$this->load->model('design/layout');

		$this->model_design_layout->claimSchemeKey($layout_id, $scheme_key);
	}

	public function claimModule(int $module_id, string $scheme_key): void {
		$this->load->model('setting/module');

		$this->model_setting_module->claimSchemeKey($module_id, $scheme_key);
	}

	public function layoutRoutes(int $layout_id): array {
		$this->load->model('design/layout');

		$routes = array();

		foreach ($this->model_design_layout->getLayoutRoutes($layout_id) as $row) {
			$routes[] = array(
				'store_id' => (int)$row['store_id'],
				'route' => (string)$row['route'],
			);
		}

		return $routes;
	}

	public function layoutModules(int $layout_id): array {
		$this->load->model('design/layout');

		$modules = array();

		foreach ($this->model_design_layout->getLayoutModules($layout_id) as $row) {
			$modules[] = array(
				'code' => (string)$row['code'],
				'position' => (string)$row['position'],
				'sort_order' => (int)$row['sort_order'],
			);
		}

		return $modules;
	}

	public function layoutNames(int $layout_id): array {
		$this->load->model('design/layout');

		$names = array();

		foreach ($this->model_design_layout->getLayoutDescriptions($layout_id) as $language_id => $description) {
			$names[(int)$language_id] = (string)$description['name'];
		}

		ksort($names);

		return $names;
	}

	public function createLayout(array $data): int {
		$this->load->model('design/layout');

		return (int)$this->model_design_layout->addLayout($this->layoutPayload($data, true));
	}

	public function updateLayout(int $layout_id, array $data): void {
		$this->load->model('design/layout');

		$this->model_design_layout->editLayout($layout_id, $this->layoutPayload($data, false));
	}

	public function deleteLayout(int $layout_id): void {
		$this->load->model('design/layout');

		$this->model_design_layout->deleteLayout($layout_id);
	}

	public function saveRoutes(int $layout_id, int $store_id, array $routes): void {
		$this->db->query("DELETE FROM " . DB_PREFIX . "layout_route WHERE layout_id = '" . (int)$layout_id . "' AND store_id = '" . (int)$store_id . "'");

		foreach ($routes as $route) {
			$this->db->query("INSERT INTO " . DB_PREFIX . "layout_route SET layout_id = '" . (int)$layout_id . "', store_id = '" . (int)$store_id . "', route = '" . $this->db->escape((string)$route) . "'");
		}

		$this->cache->delete('layout');
	}

	public function deleteRoutes(int $layout_id, int $store_id): void {
		$this->db->query("DELETE FROM " . DB_PREFIX . "layout_route WHERE layout_id = '" . (int)$layout_id . "' AND store_id = '" . (int)$store_id . "'");

		$this->cache->delete('layout');
	}

	public function routeStores(int $layout_id): array {
		$query = $this->db->query("SELECT DISTINCT store_id FROM " . DB_PREFIX . "layout_route WHERE layout_id = '" . (int)$layout_id . "' ORDER BY store_id");

		$stores = array();

		foreach ($query->rows as $row) {
			$stores[] = (int)$row['store_id'];
		}

		return $stores;
	}

	public function moduleByScheme(string $theme, string $scheme_key): ?array {
		$this->load->model('setting/module');

		return $this->model_setting_module->getModuleByScheme($theme, $scheme_key);
	}

	public function schemeInstances(string $theme): array {
		$query = $this->db->query("SELECT module_id, scheme_key FROM " . DB_PREFIX . "module WHERE scheme_theme = '" . $this->db->escape($theme) . "' ORDER BY module_id");

		$instances = array();

		foreach ($query->rows as $row) {
			if ((string)$row['scheme_key'] !== '') {
				$instances[(int)$row['module_id']] = (string)$row['scheme_key'];
			}
		}

		return $instances;
	}

	public function module(int $module_id): ?array {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "module WHERE module_id = '" . (int)$module_id . "'");

		if (!$query->num_rows) {
			return null;
		}

		$row = $query->row;
		$row['module_id'] = (int)$row['module_id'];
		$row['setting'] = json_decode((string)$row['setting'], true);

		if (!is_array($row['setting'])) {
			$row['setting'] = array();
		}

		return $row;
	}

	public function createModule(string $code, array $data, string $theme, string $scheme_key): int {
		$this->load->model('setting/module');

		return (int)$this->model_setting_module->addModule($code, $data, $theme, $scheme_key);
	}

	public function updateModule(int $module_id, array $data): void {
		$this->load->model('setting/module');

		$this->model_setting_module->editModule($module_id, $data);
	}

	public function deleteModule(int $module_id): void {
		$this->load->model('setting/module');

		$this->model_setting_module->deleteModule($module_id);
	}

	public function banner(int $banner_id): ?array {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "banner WHERE banner_id = '" . (int)$banner_id . "'");

		return $query->num_rows ? $query->row : null;
	}

	public function bannersByName(array $names): array {
		$names = array_values(array_unique(array_filter(array_map(static function ($name): string {
			return mb_strtolower(trim((string)$name));
		}, $names), static function (string $name): bool {
			return $name !== '';
		})));

		if ($names === array()) {
			return array();
		}

		$quoted = array();

		foreach ($names as $name) {
			$quoted[] = "'" . $this->db->escape($name) . "'";
		}

		$list = implode(', ', $quoted);

		$query = $this->db->query("SELECT b.banner_id FROM " . DB_PREFIX . "banner b LEFT JOIN " . DB_PREFIX . "banner_description bd ON (bd.banner_id = b.banner_id) WHERE LOWER(TRIM(bd.name)) IN (" . $list . ") OR LOWER(TRIM(b.name)) IN (" . $list . ") GROUP BY b.banner_id ORDER BY b.banner_id ASC");

		$ids = array();

		foreach ($query->rows as $row) {
			$ids[] = (int)$row['banner_id'];
		}

		return $ids;
	}

	public function applied(int $store_id, string $theme, string $scheme_key): ?array {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "theme_scheme WHERE store_id = '" . (int)$store_id . "' AND theme = '" . $this->db->escape($theme) . "' AND scheme_key = '" . $this->db->escape($scheme_key) . "'");

		if (!$query->num_rows) {
			return null;
		}

		$row = $query->row;
		$row['snapshot'] = json_decode((string)$row['snapshot'], true);

		if (!is_array($row['snapshot'])) {
			$row['snapshot'] = array();
		}

		return $row;
	}

	public function saveApplied(int $store_id, string $theme, string $scheme_key, string $version, array $snapshot): void {
		$this->db->query("INSERT INTO " . DB_PREFIX . "theme_scheme SET store_id = '" . (int)$store_id . "', theme = '" . $this->db->escape($theme) . "', scheme_key = '" . $this->db->escape($scheme_key) . "', version = '" . $this->db->escape($version) . "', applied_at = NOW(), snapshot = '" . $this->db->escape((string)json_encode($snapshot)) . "' ON DUPLICATE KEY UPDATE version = VALUES(version), applied_at = VALUES(applied_at), snapshot = VALUES(snapshot)");
	}

	public function deleteApplied(int $store_id, string $theme, string $scheme_key): void {
		$this->db->query("DELETE FROM " . DB_PREFIX . "theme_scheme WHERE store_id = '" . (int)$store_id . "' AND theme = '" . $this->db->escape($theme) . "' AND scheme_key = '" . $this->db->escape($scheme_key) . "'");
	}

	public function begin(): void {
		$this->db->query('START TRANSACTION');
	}

	public function commit(): void {
		$this->db->query('COMMIT');
	}

	public function rollback(): void {
		$this->db->query('ROLLBACK');
	}

	/**
	 * Theme directories found on disk.
	 *
	 * @return array<int, string>
	 */
	public function themeDirectories(): array {
		$directories = array();

		foreach (glob(DIR_CATALOG . 'view/theme/*', GLOB_ONLYDIR) ?: array() as $path) {
			$directory = basename($path);

			if ($directory !== '') {
				$directories[] = $directory;
			}
		}

		sort($directories);

		return $directories;
	}

	/**
	 * Every theme directory with its scheme display name.
	 *
	 * @return array<int, array{directory: string, name: string}>
	 */
	public function themes(): array {
		$themes = array();

		foreach ($this->themeDirectories() as $directory) {
			$themes[] = array('directory' => $directory, 'name' => $this->themeName($directory));
		}

		return $themes;
	}

	public function themeName(string $directory): string {
		$file = $this->schemeFile($directory);

		if ($file !== '') {
			$result = \Dockercart\Theme\Scheme::read($file);

			if ($result['ok'] && !empty($result['document']['name']) && is_array($result['document']['name'])) {
				$name = reset($result['document']['name']);

				if (is_string($name) && $name !== '') {
					return $name;
				}
			}
		}

		return $directory;
	}

	/**
	 * Path of a theme's scheme file, '' when the theme has no file yet.
	 */
	public function schemeFile(string $directory): string {
		if ($directory === '') {
			return '';
		}

		$file = $this->schemePath($directory);

		return is_file($file) ? $file : '';
	}

	public function schemePath(string $directory): string {
		return DIR_CATALOG . 'view/theme/' . $directory . '/' . \Dockercart\Theme\Scheme::FILE;
	}

	/**
	 * Routes the theme ships a template for (relative to `template/`).
	 *
	 * @return array<int, string>
	 */
	public function templates(string $directory): array {
		$root = DIR_CATALOG . 'view/theme/' . $directory . '/template/';

		if (!is_dir($root)) {
			return array();
		}

		$routes = array();

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
		);

		foreach ($iterator as $file) {
			if (!$file->isFile() || $file->getExtension() !== 'twig') {
				continue;
			}

			$routes[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root), -strlen('.twig')));
		}

		sort($routes);

		return $routes;
	}

	/**
	 * Importer options shared by state/preview/apply/export.
	 *
	 * @return array<string, mixed>
	 */
	public function options(string $directory): array {
		return array(
			'theme' => $directory,
			'themes' => $this->themeDirectories(),
			'templates' => $this->templates($directory),
			'default_language_id' => (int)$this->config->get('config_language_id'),
		);
	}

	/**
	 * Validator context for a theme directory.
	 *
	 * @return array<string, mixed>
	 */
	public function validationContext(string $directory): array {
		return array(
			'theme' => $directory,
			'themes' => $this->themeDirectories(),
			'languages' => array_keys($this->languages()),
			'modules' => $this->installedModules(),
			'templates' => $this->templates($directory),
		);
	}

	/**
	 * Installed theme code whose directory is `$directory` for a store, '' when
	 * the theme is not installed.
	 */
	public function installedThemeCode(string $directory, int $store_id): string {
		$this->load->model('setting/extension');
		$this->load->model('setting/setting');

		foreach ($this->model_setting_extension->getInstalled('theme') as $code) {
			$code = (string)$code;
			$settings = $this->model_setting_setting->getSetting('theme_' . $code, $store_id);
			$theme_directory = isset($settings['theme_' . $code . '_directory']) ? (string)$settings['theme_' . $code . '_directory'] : $code;

			if ($theme_directory === '') {
				$theme_directory = $code;
			}

			if ($theme_directory === $directory) {
				return $code;
			}
		}

		return '';
	}

	/**
	 * Whether building a scheme reads the theme's own layouts or the store's
	 * effective composition.
	 */
	public function exportSource(string $directory, int $store_id): string {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM " . DB_PREFIX . "layout l INNER JOIN " . DB_PREFIX . "layout_route lr ON (lr.layout_id = l.layout_id) WHERE l.theme = '" . $this->db->escape($directory) . "' AND lr.store_id = '" . (int)$store_id . "'");

		return !empty($query->row['total']) ? 'theme' : 'store';
	}

	/**
	 * Exports the theme's own composition (or the store's effective composition)
	 * as a portable scheme document.
	 *
	 * @return array{ok: bool, errors: array<int, string>, warnings: array<int, string>, source: string, document: array<string, mixed>}
	 */
	public function exportDocument(string $directory, int $store_id): array {
		$directory = (string)preg_replace('/[^a-z0-9_.-]/i', '', $directory);

		if ($directory === '' || !is_dir(DIR_CATALOG . 'view/theme/' . $directory)) {
			return array(
				'ok' => false,
				'errors' => array('unknown theme directory: ' . $directory),
				'warnings' => array(),
				'source' => 'store',
				'document' => array(),
			);
		}

		$languages = $this->languages();
		$warnings = array();
		$installed = $this->installedModules();
		$default_language_id = (int)$this->config->get('config_language_id');

		$source = 'theme';
		$layout_entries = $this->themeExportLayouts($directory, $store_id);

		if ($layout_entries === array()) {
			$source = 'store';
			$layout_entries = $this->effectiveStoreLayouts($store_id);
		}

		$module_rows = $this->moduleRows();
		$layouts = array();

		foreach ($layout_entries as $layout_id => $entry) {
			$row = $entry['row'];
			$routes = $entry['routes'];

			if ($routes === array()) {
				$warnings[] = 'layout "' . (string)($row['name'] ?? $layout_id) . '" has no routes for this store; skipped';
				continue;
			}

			$names = array();

			$this->load->model('design/layout');

			foreach ($this->model_design_layout->getLayoutDescriptions((int)$layout_id) as $language_id => $description) {
				$name = isset($description['name']) ? trim((string)$description['name']) : '';

				if ($name !== '') {
					$names[(int)$language_id] = $name;
				}
			}

			// Legacy rows may only carry a non-installed language_id (e.g. 0):
			// fall back to the layout's own name for the store default language.
			$known_languages = array_map('intval', array_values($languages));
			$has_known_name = false;

			foreach (array_keys($names) as $language_id) {
				if (in_array((int)$language_id, $known_languages, true)) {
					$has_known_name = true;
					break;
				}
			}

			if (!$has_known_name) {
				$fallback_name = isset($row['name']) ? trim((string)$row['name']) : '';

				if ($fallback_name !== '') {
					$names[(int)$default_language_id] = $fallback_name;
				}
			}

			$modules = array();

			foreach ($this->model_design_layout->getLayoutModules((int)$layout_id) as $module_row) {
				$parsed = self::parseModuleCode((string)$module_row['code']);

				$module = array(
					'code' => $parsed['code'],
					'module_id' => $parsed['module_id'],
					'position' => (string)$module_row['position'],
					'sort' => (int)$module_row['sort_order'],
				);

				if ($parsed['module_id'] !== null) {
					$module_id = (int)$parsed['module_id'];
					$stored = $module_rows[$module_id] ?? null;

					if ($stored === null) {
						$module['found'] = false;
					} else {
						$module_code = trim((string)($stored['code'] ?? ''));

						if ($module_code !== '') {
							$module['code'] = $module_code;
						}

						$setting = json_decode((string)($stored['setting'] ?? ''), true);

						if (!is_array($setting)) {
							$setting = array();
						}

						$module['setting'] = $setting;
						$module['scheme_key'] = (string)($stored['scheme_key'] ?? '');

						if (isset($setting['name_translation']) && is_array($setting['name_translation'])) {
							$instance_names = array();

							foreach ($setting['name_translation'] as $language_id => $name) {
								if (is_scalar($name) && trim((string)$name) !== '') {
									$instance_names[(int)$language_id] = trim((string)$name);
								}
							}

							if ($instance_names !== array()) {
								$module['names'] = $instance_names;
							}
						}

						$row_name = trim((string)($stored['name'] ?? ''));

						if ($row_name !== '') {
							$module['name'] = $row_name;
						}
					}
				}

				$modules[] = $module;
			}

			$layouts[] = array(
				'layout_id' => (int)$layout_id,
				'scheme_key' => (string)($row['scheme_key'] ?? ''),
				'names' => $names,
				'routes' => $routes,
				'modules' => $modules,
			);
		}

		$assignments = $this->layoutAssignmentCount();

		if ($assignments > 0) {
			$warnings[] = 'product/category/information layout assignments cannot be represented in a scheme (' . $assignments . ' found)';
		}

		$existing = null;
		$file = $this->schemeFile($directory);

		if ($file !== '') {
			$raw = file_get_contents($file);

			if ($raw !== false) {
				$decoded = json_decode($raw, true);

				if (is_array($decoded)) {
					$existing = $decoded;
				}
			}
		}

		$applied = $this->applied($store_id, $directory, \Dockercart\Theme\Importer::SCHEME_KEY);
		$applied_banners = array();

		if ($applied !== null && is_array($applied['snapshot'] ?? null) && is_array($applied['snapshot']['banners'] ?? null)) {
			foreach ($applied['snapshot']['banners'] as $key => $entry) {
				$applied_banners[(string)$key] = (int)($entry['id'] ?? 0);
			}
		}

		$result = \Dockercart\Theme\Exporter::build(array(
			'theme' => $directory,
			'languages' => $languages,
			'layouts' => $layouts,
			'banners' => $this->bannerCatalog(),
			'applied' => $applied_banners,
			'installed' => $installed,
			'existing' => $existing,
		));

		$errors = $result['errors'];
		$all_warnings = array_values(array_unique(array_merge($warnings, $result['warnings'])));

		if ($errors === array()) {
			$validated = \Dockercart\Theme\Scheme::validate($result['document'], $this->validationContext($directory));

			if (!$validated['ok']) {
				$errors = $validated['errors'];
			} else {
				$result['document'] = $validated['document'];
				$all_warnings = array_values(array_unique(array_merge($all_warnings, $validated['warnings'])));
			}
		}

		return array(
			'ok' => $errors === array(),
			'errors' => array_values($errors),
			'warnings' => $all_warnings,
			'source' => $source,
			'document' => $result['document'],
		);
	}

	/**
	 * Validates and atomically writes a `scheme.json` for a theme directory.
	 *
	 * @return array{ok: bool, errors: array<int, string>, warnings: array<int, string>, document?: array<string, mixed>}
	 */
	public function saveSchemeDocument(string $directory, string $raw): array {
		$directory = (string)preg_replace('/[^a-z0-9_.-]/i', '', $directory);

		if ($directory === '' || !is_dir(DIR_CATALOG . 'view/theme/' . $directory)) {
			return array('ok' => false, 'errors' => array('unknown theme directory: ' . $directory), 'warnings' => array());
		}

		$data = json_decode($raw, true);

		if (!is_array($data)) {
			return array('ok' => false, 'errors' => array('invalid JSON: ' . json_last_error_msg()), 'warnings' => array());
		}

		$validated = \Dockercart\Theme\Scheme::validate($data, $this->validationContext($directory));

		if (!$validated['ok']) {
			return array('ok' => false, 'errors' => $validated['errors'], 'warnings' => $validated['warnings']);
		}

		$path = $this->schemePath($directory);
		$dir = dirname($path);

		if (!is_writable($dir)) {
			return array('ok' => false, 'errors' => array('the theme directory is not writable; use Download to save the file manually'), 'warnings' => $validated['warnings']);
		}

		$tmp = $path . '.tmp';
		$content = \Dockercart\Theme\Exporter::encode($validated['document']);
		$written = @file_put_contents($tmp, $content, LOCK_EX);

		if ($written === false) {
			return array('ok' => false, 'errors' => array('could not write ' . \Dockercart\Theme\Scheme::FILE . '; use Download to save the file manually'), 'warnings' => $validated['warnings']);
		}

		if (!@rename($tmp, $path)) {
			@unlink($tmp);

			return array('ok' => false, 'errors' => array('could not replace ' . \Dockercart\Theme\Scheme::FILE . '; use Download to save the file manually'), 'warnings' => $validated['warnings']);
		}

		return array(
			'ok' => true,
			'errors' => array(),
			'warnings' => $validated['warnings'],
			'document' => $validated['document'],
		);
	}

	/**
	 * Handles one theme settings panel action.
	 *
	 * @param array<string, mixed> $post
	 * @param array<string, mixed> $files
	 *
	 * @return array<string, mixed> `type` = redirect|download|preview|error
	 */
	public function panelAction(string $action, string $directory, int $store_id, array $post = array(), array $files = array()): array {
		$this->load->language('design/theme_scheme_panel');

		$action = strtolower(trim($action));
		$directory = (string)preg_replace('/[^a-z0-9_.-]/i', '', $directory);

		if ($directory === '' || !is_dir(DIR_CATALOG . 'view/theme/' . $directory)) {
			return $this->panelError(array($this->language->get('panel_error_theme')));
		}

		switch ($action) {
			case 'build':
				$export = $this->exportDocument($directory, $store_id);

				if (!$export['ok']) {
					return $this->panelError($export['errors']);
				}

				$save = $this->saveSchemeDocument($directory, \Dockercart\Theme\Exporter::encode($export['document']));

				if (!$save['ok']) {
					return $this->panelError($save['errors']);
				}

				$source_label = $this->language->get('panel_source_' . (string)($export['source'] ?? 'store'));
				$message = sprintf(
					(string)$this->language->get('panel_text_built'),
					$source_label,
					count($export['document']['layout'] ?? array()),
					self::documentInstanceCount($export['document'] ?? array())
				);

				return $this->panelRedirect('success', $message, array_merge($export['warnings'], $save['warnings']));

			case 'download':
				$file = $this->schemeFile($directory);

				if ($file !== '') {
					$content = file_get_contents($file);

					if ($content !== false) {
						return array('type' => 'download', 'filename' => \Dockercart\Theme\Scheme::FILE, 'content' => $content);
					}
				}

				$export = $this->exportDocument($directory, $store_id);

				if (!$export['ok']) {
					return $this->panelError($export['errors']);
				}

				return array(
					'type' => 'download',
					'filename' => \Dockercart\Theme\Scheme::FILE,
					'content' => \Dockercart\Theme\Exporter::encode($export['document']),
				);

			case 'upload':
				$upload = isset($files['scheme_file']) && is_array($files['scheme_file']) ? $files['scheme_file'] : null;

				if ($upload === null || (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
					return $this->panelError(array($this->language->get('panel_error_upload')));
				}

				$tmp = (string)($upload['tmp_name'] ?? '');
				$max = 2 * 1024 * 1024;
				$size = $tmp !== '' && is_file($tmp) ? filesize($tmp) : false;

				if ($tmp === '' || !is_uploaded_file($tmp) || $size === false || $size <= 0 || $size > $max) {
					return $this->panelError(array($this->language->get('panel_error_upload')));
				}

				$raw = file_get_contents($tmp);

				if ($raw === false) {
					return $this->panelError(array($this->language->get('panel_error_upload')));
				}

				$save = $this->saveSchemeDocument($directory, $raw);

				if (!$save['ok']) {
					return $this->panelError($save['errors']);
				}

				return $this->panelRedirect('success', (string)$this->language->get('panel_text_uploaded'), $save['warnings']);

			case 'preview':
				return array('type' => 'preview');

			case 'apply':
				$file = $this->schemeFile($directory);

				if ($file === '') {
					return $this->panelError(array($this->language->get('panel_error_no_scheme')));
				}

				$bindings = array();

				if (isset($post['banner']) && is_array($post['banner'])) {
					foreach ($post['banner'] as $key => $banner_id) {
						$key = (string)preg_replace('/[^a-z0-9_-]/', '', (string)$key);
						$banner_id = (int)$banner_id;

						if ($key !== '' && $banner_id > 0) {
							$bindings[$key] = $banner_id;
						}
					}
				}

				$options = $this->options($directory);
				$options['banners'] = $bindings;
				$options['reset'] = !empty($post['reset']);

				$importer = new \Dockercart\Theme\Importer($this);
				$result = $importer->apply($file, $store_id, $options);

				if (!$result['ok']) {
					return $this->panelError($result['errors']);
				}

				$message = sprintf(
					(string)$this->language->get('panel_text_applied'),
					count($result['layouts']),
					count($result['instances']),
					count($result['skipped'])
				);

				if (!empty($result['unresolved'])) {
					$message .= ' ' . sprintf((string)$this->language->get('panel_text_unresolved'), count($result['unresolved']));
				}

				return $this->panelRedirect('success', $message, $result['warnings'], $result['skipped']);

			case 'revert':
				$importer = new \Dockercart\Theme\Importer($this);
				$result = $importer->revert($directory, $store_id);

				if (!$result['ok']) {
					return $this->panelError($result['errors']);
				}

				return $this->panelRedirect('success', (string)$this->language->get('panel_text_reverted'), $result['warnings'] ?? array());
		}

		return $this->panelError(array($this->language->get('panel_error_action')));
	}

	/**
	 * Auto-applies a theme's scheme on activation or package update.
	 *
	 * Never throws: activation of a theme must not fail because its scheme is
	 * invalid or a module is missing. Returns a structured report so callers can
	 * flash the result (`status` = disabled|no_scheme|invalid|up_to_date|skipped|applied|error).
	 *
	 * @return array<string, mixed>
	 */
	public function applyForTheme(string $code, int $store_id, bool $activation, bool $updated = false): array {
		$code = (string)preg_replace('/[^a-z0-9_.-]/i', '', $code);
		$report = array(
			'status' => 'no_scheme',
			'code' => $code,
			'theme' => '',
			'store_id' => $store_id,
			'errors' => array(),
			'warnings' => array(),
			'layouts' => 0,
			'instances' => 0,
			'skipped' => 0,
			'unresolved' => 0,
			'counts' => array(),
			'skipped_rows' => array(),
			'unresolved_rows' => array(),
		);

		if ($code === '') {
			return $report;
		}

		try {
			$this->load->model('setting/setting');

			$config = $this->model_setting_setting->getSetting('config', $store_id);
			$auto = $config['config_theme_scheme_auto'] ?? '1';

			if ((string)$auto === '0') {
				$report['status'] = 'disabled';

				return $report;
			}

			$theme_settings = $this->model_setting_setting->getSetting('theme_' . $code, $store_id);
			$directory = isset($theme_settings['theme_' . $code . '_directory']) ? (string)$theme_settings['theme_' . $code . '_directory'] : '';

			if ($directory === '') {
				$directory = $code;
			}

			$directory = (string)preg_replace('/[^a-z0-9_.-]/i', '', $directory);
			$report['theme'] = $directory;

			$file = $this->schemeFile($directory);

			if ($file === '') {
				return $report;
			}

			$importer = new \Dockercart\Theme\Importer($this);
			$options = $this->options($directory);
			$state = $importer->state($file, $store_id, $options);

			if (!$state['ok']) {
				// An invalid file should not turn every ordinary settings save
				// into a warning: report it on the lifecycle events only.
				if ($activation || $updated) {
					$report['status'] = 'invalid';
					$report['errors'] = $state['errors'];
					$this->log->write('Theme scheme "' . $directory . '" is invalid for store ' . $store_id . ': ' . implode('; ', $state['errors']));
				} else {
					$report['status'] = 'skipped';
				}

				return $report;
			}

			if (!\Dockercart\Theme\Activation::shouldApply($state, $activation, $updated)) {
				$report['status'] = !empty($state['up_to_date']) ? 'up_to_date' : 'skipped';

				return $report;
			}

			$result = $importer->apply($file, $store_id, $options);

			if (!$result['ok']) {
				$report['status'] = 'error';
				$report['errors'] = $result['errors'];
				$this->log->write('Theme scheme "' . $directory . '" could not be applied to store ' . $store_id . ': ' . implode('; ', $result['errors']));

				return $report;
			}

			$report['status'] = 'applied';
			$report['layouts'] = count($result['layouts']);
			$report['instances'] = count($result['instances']);
			$report['skipped'] = count($result['skipped']);
			$report['unresolved'] = count($result['unresolved']);
			$report['counts'] = $result['counts'];
			$report['warnings'] = $result['warnings'];
			$report['skipped_rows'] = $result['skipped'];
			$report['unresolved_rows'] = $result['unresolved'];

			return $report;
		} catch (\Throwable $exception) {
			$report['status'] = 'error';
			$report['errors'] = array($exception->getMessage());
			$this->log->write('Theme scheme auto-apply failed for "' . $code . '" store ' . $store_id . ': ' . $exception->getMessage());

			return $report;
		}
	}

	/**
	 * Points a store's default layout at its active theme's own default after a
	 * theme activation.
	 *
	 * `config_layout_id` is one setting per store, not per theme: a value left
	 * from the previous theme is ignored by the storefront resolver and shown as
	 * a foreign fallback in the settings selector. On activation, when the saved
	 * default belongs to another theme (or is missing), re-home it to the new
	 * theme's default layout (`scheme_key = 'default'`, or the legacy empty-route
	 * row) so the storefront fallback and the selector follow the switch. An
	 * explicit selection already inside the active theme is kept.
	 */
	public function alignDefaultLayout(string $code, int $store_id, string $directory = ''): void {
		$this->load->model('design/layout');
		$this->load->model('setting/setting');

		if ($directory === '') {
			$directory = $this->model_design_layout->themeDirectoryForStore($store_id, $code);
		}

		$directory = (string)preg_replace('/[^a-z0-9_.-]/i', '', $directory);

		if ($directory === '') {
			return;
		}

		$config = $this->model_setting_setting->getSetting('config', $store_id);
		$current = isset($config['config_layout_id']) ? (int)$config['config_layout_id'] : 0;

		if ($current > 0) {
			$row = $this->model_design_layout->getLayout($current);

			if (is_array($row) && !empty($row['layout_id']) && (string)$row['theme'] === $directory) {
				return;
			}
		}

		$default = $this->model_design_layout->getDefaultLayoutForTheme($directory, $store_id);

		if (!is_array($default) || empty($default['layout_id'])) {
			return;
		}

		$target = (int)$default['layout_id'];

		if ($target <= 0 || $target === $current) {
			return;
		}

		$this->model_setting_setting->updateSetting('config', array('config_layout_id' => $target), $store_id);
	}

	/**
	 * Counts summary used by the auto-apply flash messages (caller loads a
	 * language file that defines `text_theme_scheme_counts`).
	 *
	 * @param array<string, mixed> $report
	 */
	public function autoReportCounts(array $report): string {
		return sprintf(
			(string)$this->language->get('text_theme_scheme_counts'),
			(int)($report['layouts'] ?? 0),
			(int)($report['instances'] ?? 0),
			(int)($report['skipped'] ?? 0)
		);
	}

	/**
	 * Success flash line for an auto-applied scheme (`text_theme_scheme_applied`
	 * and `_counts` keys from the caller's locale). Revert lives in the theme
	 * settings panel.
	 *
	 * @param array<string, mixed> $report
	 */
	public function autoApplyFlash(array $report): string {
		if (($report['status'] ?? '') !== 'applied') {
			return '';
		}

		return sprintf((string)$this->language->get('text_theme_scheme_applied'), $this->autoReportCounts($report));
	}

	/**
	 * Error flash line for a failed auto-apply (`error_theme_scheme_apply`).
	 *
	 * @param array<string, mixed> $report
	 */
	public function autoApplyError(array $report): string {
		$errors = isset($report['errors']) && is_array($report['errors']) ? $report['errors'] : array();
		$detail = $errors !== array() ? implode('; ', $errors) : (string)($report['status'] ?? 'error');

		return sprintf((string)$this->language->get('error_theme_scheme_apply'), $detail);
	}

	/**
	 * Theme-scoped layouts bound to a store.
	 *
	 * @return array<int, array{row: array<string, mixed>, routes: array<int, string>}>
	 */
	private function themeExportLayouts(string $directory, int $store_id): array {
		$query = $this->db->query("SELECT DISTINCT l.* FROM " . DB_PREFIX . "layout l INNER JOIN " . DB_PREFIX . "layout_route lr ON (lr.layout_id = l.layout_id) WHERE l.theme = '" . $this->db->escape($directory) . "' AND lr.store_id = '" . (int)$store_id . "' ORDER BY l.layout_id ASC");

		$layouts = array();

		foreach ($query->rows as $row) {
			$layout_id = (int)$row['layout_id'];
			$routes = $this->routesForStore($layout_id, $store_id);

			if ($routes !== array()) {
				$layouts[$layout_id] = array('row' => $row, 'routes' => $routes);
			}
		}

		return $layouts;
	}

	/**
	 * Effective composition for a store: every route resolved like the
	 * storefront (the active theme's layouts, `route DESC` tie-break).
	 *
	 * @return array<int, array{row: array<string, mixed>, routes: array<int, string>}>
	 */
	private function effectiveStoreLayouts(int $store_id): array {
		$active = $this->storeThemeDirectory($store_id);

		$query = $this->db->query("SELECT lr.layout_id, lr.route, l.* FROM " . DB_PREFIX . "layout_route lr INNER JOIN " . DB_PREFIX . "layout l ON (l.layout_id = lr.layout_id) WHERE lr.store_id = '" . (int)$store_id . "' AND l.theme = '" . $this->db->escape($active) . "' ORDER BY lr.route DESC, l.layout_id ASC");

		$chosen = array();
		$rows = array();

		foreach ($query->rows as $row) {
			$route = (string)$row['route'];

			if (isset($chosen[$route])) {
				continue;
			}

			$layout_id = (int)$row['layout_id'];
			$chosen[$route] = $layout_id;
			$rows[$layout_id] = $row;
		}

		$layouts = array();

		foreach ($rows as $layout_id => $row) {
			$routes = array();

			foreach ($chosen as $route => $chosen_layout_id) {
				if ((int)$chosen_layout_id === (int)$layout_id) {
					$routes[] = (string)$route;
				}
			}

			$layouts[(int)$layout_id] = array('row' => $row, 'routes' => $routes);
		}

		ksort($layouts);

		return $layouts;
	}

	private function storeThemeDirectory(int $store_id): string {
		$this->load->model('design/layout');

		return $this->model_design_layout->themeDirectoryForStore($store_id);
	}

	/**
	 * @return array<int, string>
	 */
	private function routesForStore(int $layout_id, int $store_id): array {
		$query = $this->db->query("SELECT route FROM " . DB_PREFIX . "layout_route WHERE layout_id = '" . (int)$layout_id . "' AND store_id = '" . (int)$store_id . "' ORDER BY route ASC");

		$routes = array();

		foreach ($query->rows as $row) {
			$route = (string)$row['route'];

			if (!in_array($route, $routes, true)) {
				$routes[] = $route;
			}
		}

		return $routes;
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function moduleRows(): array {
		$query = $this->db->query("SELECT module_id, name, code, scheme_theme, scheme_key, setting FROM " . DB_PREFIX . "module ORDER BY module_id ASC");

		$rows = array();

		foreach ($query->rows as $row) {
			$rows[(int)$row['module_id']] = $row;
		}

		return $rows;
	}

	/**
	 * Banner rows with their localized names for the exporter.
	 *
	 * @return array<int, array{name: string, descriptions: array<int, string>}>
	 */
	private function bannerCatalog(): array {
		$this->load->model('design/banner');

		$query = $this->db->query("SELECT banner_id, name FROM " . DB_PREFIX . "banner ORDER BY banner_id ASC");
		$banners = array();

		foreach ($query->rows as $row) {
			$banner_id = (int)$row['banner_id'];
			$descriptions = array();

			foreach ($this->model_design_banner->getBannerDescriptions($banner_id) as $language_id => $description) {
				$name = isset($description['name']) ? trim((string)$description['name']) : '';

				if ($name !== '') {
					$descriptions[(int)$language_id] = $name;
				}
			}

			$banners[$banner_id] = array(
				'name' => (string)$row['name'],
				'descriptions' => $descriptions,
			);
		}

		return $banners;
	}

	private function layoutAssignmentCount(): int {
		$count = 0;

		foreach (array('product_to_layout', 'category_to_layout', 'information_to_layout') as $table) {
			$query = $this->db->query("SELECT COUNT(*) AS total FROM " . DB_PREFIX . $table . " WHERE layout_id > 0");
			$count += (int)$query->row['total'];
		}

		return $count;
	}

	/**
	 * @return array{code: string, module_id: int|null}
	 */
	private static function parseModuleCode(string $code): array {
		$dot = strrpos($code, '.');

		if ($dot !== false) {
			$suffix = substr($code, $dot + 1);

			if ($suffix !== '' && ctype_digit($suffix) && (int)$suffix > 0) {
				return array('code' => substr($code, 0, $dot), 'module_id' => (int)$suffix);
			}
		}

		return array('code' => $code, 'module_id' => null);
	}

	/**
	 * @param array<string, mixed> $document
	 */
	private static function documentInstanceCount(array $document): int {
		$count = 0;

		foreach (isset($document['layout']) && is_array($document['layout']) ? $document['layout'] : array() as $layout) {
			foreach (isset($layout['modules']) && is_array($layout['modules']) ? $layout['modules'] : array() as $module) {
				if (is_array($module) && isset($module['instance']) && is_array($module['instance'])) {
					$count++;
				}
			}
		}

		return $count;
	}

	/**
	 * @param array<int, string> $errors
	 *
	 * @return array<string, mixed>
	 */
	private function panelError(array $errors): array {
		$errors = array_values($errors);

		return array(
			'type' => 'error',
			'status' => 'error',
			'errors' => $errors,
			'message' => implode('<br />', $errors),
		);
	}

	/**
	 * @param array<int, string>              $warnings
	 * @param array<int, array<string, mixed>> $skipped
	 *
	 * @return array<string, mixed>
	 */
	private function panelRedirect(string $status, string $message, array $warnings = array(), array $skipped = array()): array {
		return array(
			'type' => 'redirect',
			'status' => $status,
			'message' => $message,
			'warnings' => array_values($warnings),
			'skipped' => array_values($skipped),
		);
	}

	/**
	 * Payload of `ModelDesignLayout::addLayout()/editLayout()`.
	 *
	 * `theme`/`scheme_key` are written on create only: `editLayout()` must not
	 * re-home a layout the operator edited.
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return array<string, mixed>
	 */
	private function layoutPayload(array $data, bool $create): array {
		$descriptions = array();

		foreach ($data['names'] as $language_id => $name) {
			$descriptions[(int)$language_id] = array('name' => (string)$name);
		}

		$routes = array();

		foreach ($data['routes'] as $row) {
			$routes[] = array(
				'store_id' => (int)$row['store_id'],
				'route' => (string)$row['route'],
			);
		}

		$modules = array();

		foreach ($data['modules'] as $row) {
			$modules[] = array(
				'code' => (string)$row['code'],
				'position' => (string)$row['position'],
				'sort_order' => (int)$row['sort_order'],
			);
		}

		$payload = array(
			'name' => (string)($data['name'] ?? ''),
			'layout_description' => $descriptions,
			'layout_route' => $routes,
			'layout_module' => $modules,
		);

		if ($create) {
			$payload['theme'] = (string)$data['theme'];
			$payload['scheme_key'] = (string)$data['scheme_key'];
		}

		return $payload;
	}
}
