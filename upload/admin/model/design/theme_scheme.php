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
			$instances[(int)$row['module_id']] = (string)$row['scheme_key'];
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
