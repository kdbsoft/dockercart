<?php
/**
 * Theme page schemes: apply a theme's default composition to a store.
 *
 * Each theme may ship `catalog/view/theme/<directory>/scheme.json` — the layouts,
 * routes and modules its demo shows. This page previews what applying it would
 * change, applies it (3-way merge, see `Dockercart\Theme\Importer`) and reverts
 * it. Layouts are theme-scoped (`oc_layout.theme`), so a theme's composition
 * lives next to the store's own layouts and switches with the store theme —
 * nothing is rebound.
 *
 * Banners are the store's content: the scheme references them by a logical key
 * and the operator binds each key to an existing banner here. An unbound key
 * skips its module with a report line; nothing is created implicitly except the
 * optional "create an empty banner" shortcut.
 *
 * @package    DockerCart
 * @subpackage Admin
 */

class ControllerDesignThemeScheme extends Controller {
	public function index() {
		$this->load->language('design/theme_scheme');

		$this->document->setTitle($this->language->get('heading_title'));

		if (!$this->user->hasPermission('access', 'design/theme_scheme')) {
			$this->session->data['error_warning'] = $this->language->get('error_permission');

			$this->response->redirect($this->url->link('design/layout', 'user_token=' . $this->session->data['user_token'], true));
		}

		$this->load->model('setting/store');

		$store_id = $this->storeId();
		$repository = $this->repository();

		$data['themes'] = array();

		foreach ($this->themes() as $theme) {
			$file = $this->schemeFile($theme['directory']);

			if ($file === '') {
				continue;
			}

			$importer = new \Dockercart\Theme\Importer($repository);

			$state = $importer->state($file, $store_id, $this->options($theme['directory']));

			$data['themes'][] = array(
				'directory' => $theme['directory'],
				'name' => $theme['name'],
				'ok' => $state['ok'],
				'errors' => $state['ok'] ? array() : $state['errors'],
				'warnings' => $state['ok'] ? $state['warnings'] : array(),
				'layouts' => $state['layouts'] ?? 0,
				'instances' => $state['instances'] ?? 0,
				'unresolved' => isset($state['unresolved']) ? array_values($state['unresolved']) : array(),
				'applied_at' => isset($state['applied']['applied_at']) ? $state['applied']['applied_at'] : '',
				'up_to_date' => !empty($state['up_to_date']),
				'applied' => !empty($state['applied']),
				'preview' => $this->url->link('design/theme_scheme/preview', 'user_token=' . $this->session->data['user_token'] . '&theme=' . rawurlencode($theme['directory']) . '&store_id=' . $store_id, true),
				'revert' => $this->url->link('design/theme_scheme/revert', 'user_token=' . $this->session->data['user_token'] . '&theme=' . rawurlencode($theme['directory']) . '&store_id=' . $store_id, true),
				'layouts_url' => $this->url->link('design/layout', 'user_token=' . $this->session->data['user_token'] . '&theme=' . rawurlencode($theme['directory']), true),
			);
		}

		$data['store_id'] = $store_id;
		$data['stores'] = $this->stores();

		$data['action'] = $this->url->link('design/theme_scheme', 'user_token=' . $this->session->data['user_token'], true);
		$data['user_token'] = $this->session->data['user_token'];
		$data['back'] = $this->url->link('design/layout', 'user_token=' . $this->session->data['user_token'], true);

		$data = array_merge($data, $this->flash());

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('design/theme_scheme_list', $data));
	}

	/**
	 * Shows what an apply would change and lets the operator bind banners.
	 */
	public function preview() {
		$this->document->setTitle($this->language->get('heading_title'));

		if (!$this->user->hasPermission('access', 'design/theme_scheme')) {
			$this->session->data['error_warning'] = $this->language->get('error_permission');

			$this->response->redirect($this->url->link('design/layout', 'user_token=' . $this->session->data['user_token'], true));
		}

		$this->load->language('design/theme_scheme');
		$this->load->model('design/banner');

		$theme = $this->theme();

		if ($theme === '') {
			$this->session->data['error_warning'] = $this->language->get('error_theme');

			$this->response->redirect($this->listUrl());

			return;
		}

		$store_id = $this->storeId();
		$options = $this->options($theme) + array('banners' => $this->bannerBindings());

		$importer = new \Dockercart\Theme\Importer($this->repository());

		$plan = $importer->preview($this->schemeFile($theme), $store_id, $options);

		$data['ok'] = $plan['ok'];
		$data['errors'] = $plan['errors'];
		$data['warnings'] = $plan['warnings'] ?? array();
		$data['theme'] = $theme;
		$data['theme_name'] = $this->themeName($theme);
		$data['store_id'] = $store_id;
		$data['layouts'] = $this->actionRows($plan['layouts'] ?? array());
		$data['instances'] = $this->actionRows($plan['instances'] ?? array());
		$data['skipped'] = $this->skipRows($plan['skipped'] ?? array());
		$data['revision'] = $plan['revision'] ?? '';
		$data['reset'] = !empty($plan['reset']);
		$data['stores'] = $this->stores();

		$banners = array();

		foreach ($this->banners() as $banner) {
			$banners[] = array(
				'banner_id' => (int)$banner['banner_id'],
				'name' => $banner['name'],
			);
		}

		$data['banner_options'] = $banners;
		$data['banner_bindings'] = $this->bannerBindings();

		$banner_rows = array();

		foreach ($plan['banners'] ?? array() as $key => $banner) {
			$banner_rows[] = array(
				'key' => (string)$key,
				'name' => (string)$banner['name'],
				'names' => $banner['names'],
				'banner_id' => $banner['id'],
				'required' => !empty($banner['required']),
				'unresolved' => $banner['id'] === null,
			);
		}

		$data['banners'] = $banner_rows;

		$data['action'] = $this->url->link('design/theme_scheme/apply', 'user_token=' . $this->session->data['user_token'], true);
		$data['create_banner'] = $this->url->link('design/theme_scheme/banner', 'user_token=' . $this->session->data['user_token'], true);
		$data['user_token'] = $this->session->data['user_token'];
		$data['back'] = $this->listUrl($theme, $store_id);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('design/theme_scheme_preview', $data));
	}

	/**
	 * Applies the scheme (POST only) to one store or to every store.
	 */
	public function apply() {
		$this->load->language('design/theme_scheme');

		if (!$this->user->hasPermission('modify', 'design/theme_scheme')) {
			$this->session->data['error_warning'] = $this->language->get('error_permission');

			$this->response->redirect($this->listUrl());

			return;
		}

		if ($this->request->server['REQUEST_METHOD'] !== 'POST') {
			$this->response->redirect($this->listUrl());

			return;
		}

		$theme = $this->theme();

		if ($theme === '' || $this->schemeFile($theme) === '') {
			$this->session->data['error_warning'] = $this->language->get('error_scheme');

			$this->response->redirect($this->listUrl());

			return;
		}

		$options = $this->options($theme) + array(
			'banners' => $this->bannerBindings(),
			'reset' => !empty($this->request->post['reset']),
		);

		$repository = $this->repository();
		$importer = new \Dockercart\Theme\Importer($repository);
		$file = $this->schemeFile($theme);

		$store_ids = !empty($this->request->post['all_stores']) ? $repository->stores() : array($this->storeId());

		$counts = array();
		$warnings = array();
		$skipped = array();
		$failed = array();

		foreach ($store_ids as $store_id) {
			$result = $importer->apply($file, (int)$store_id, $options);

			if (!$result['ok']) {
				foreach ($result['errors'] as $error) {
					$failed[] = sprintf($this->language->get('error_store_apply'), $store_id, $error);
				}

				continue;
			}

			foreach ($result['counts'] as $kind => $actions) {
				foreach ($actions as $action => $count) {
					$counts[$kind . '.' . $action] = ($counts[$kind . '.' . $action] ?? 0) + (int)$count;
				}
			}

			foreach ($result['warnings'] as $warning) {
				$warnings[] = $warning;
			}

			foreach ($this->skipRows($result['skipped']) as $skip) {
				$skipped[] = $skip;
			}
		}

		if ($failed !== array()) {
			$this->session->data['error_warning'] = implode('<br />', $failed);
		}

		if ($counts !== array()) {
			$summary = array();

			foreach ($counts as $key => $count) {
				[$kind, $action] = explode('.', $key, 2);

				$summary[] = $this->language->get('text_' . $kind) . ': ' . $count . ' ' . $this->actionLabel($action);
			}

			$this->session->data['success'] = $this->language->get('text_success_apply') . ' ' . implode(', ', $summary);
		}

		if ($warnings !== array() || $skipped !== array()) {
			$this->session->data['theme_scheme_report'] = array(
				'warnings' => array_values(array_unique($warnings)),
				'skipped' => $skipped,
			);
		}

		$this->response->redirect($this->listUrl($theme, $this->storeId()));
	}

	/**
	 * Removes the scheme's composition for one store (POST only).
	 */
	public function revert() {
		$this->load->language('design/theme_scheme');

		if (!$this->user->hasPermission('modify', 'design/theme_scheme')) {
			$this->session->data['error_warning'] = $this->language->get('error_permission');

			$this->response->redirect($this->listUrl());

			return;
		}

		if ($this->request->server['REQUEST_METHOD'] !== 'POST') {
			$this->response->redirect($this->listUrl());

			return;
		}

		$theme = $this->theme();

		if ($theme === '') {
			$this->session->data['error_warning'] = $this->language->get('error_theme');

			$this->response->redirect($this->listUrl());

			return;
		}

		$importer = new \Dockercart\Theme\Importer($this->repository());

		$result = $importer->revert($theme, $this->storeId());

		if (!$result['ok']) {
			$this->session->data['error_warning'] = implode('<br />', $result['errors']);
		} else {
			$this->session->data['success'] = $this->language->get('text_success_revert');
		}

		if (!empty($result['warnings'])) {
			$this->session->data['theme_scheme_report'] = array('warnings' => $result['warnings'], 'skipped' => array());
		}

		$this->response->redirect($this->listUrl($theme, $this->storeId()));
	}

	/**
	 * Creates an empty banner for an unresolved scheme key (operator shortcut).
	 */
	public function banner() {
		$this->load->language('design/theme_scheme');

		if (!$this->user->hasPermission('modify', 'design/theme_scheme')) {
			$this->session->data['error_warning'] = $this->language->get('error_permission');

			$this->response->redirect($this->listUrl());

			return;
		}

		if ($this->request->server['REQUEST_METHOD'] !== 'POST') {
			$this->response->redirect($this->listUrl());

			return;
		}

		$theme = $this->theme();
		$key = isset($this->request->post['banner_key']) ? preg_replace('/[^a-z0-9_-]/', '', (string)$this->request->post['banner_key']) : '';

		if ($theme === '' || $key === '') {
			$this->response->redirect($this->listUrl());

			return;
		}

		$file = $this->schemeFile($theme);
		$result = \Dockercart\Theme\Scheme::read($file, array('theme' => $theme));

		if (!$result['ok'] || !isset($result['document']['banners'][$key])) {
			$this->session->data['error_warning'] = $this->language->get('error_scheme');

			$this->response->redirect($this->listUrl($theme, $this->storeId()));

			return;
		}

		$this->load->model('design/banner');
		$this->load->model('localisation/language');

		$banner = $result['document']['banners'][$key];
		$languages = $this->model_localisation_language->getLanguages();

		$descriptions = array();

		foreach ($languages as $language) {
			$code = (string)$language['code'];
			$name = $banner['name'][$code] ?? (string)reset($banner['name']);

			$descriptions[(int)$language['language_id']] = array(
				'name' => $name,
				'title' => '',
			);
		}

		$banner_id = (int)$this->model_design_banner->addBanner(array(
			'status' => 1,
			'banner_description' => $descriptions,
			'banner_image' => array(),
		));

		$this->session->data['success'] = $this->language->get('text_success_banner');

		$bindings = $this->bannerBindings();
		$bindings[$key] = $banner_id;

		$this->response->redirect($this->previewUrl($theme, $this->storeId(), $bindings));
	}

	/**
	 * Importer options shared by state/preview/apply.
	 *
	 * @return array<string, mixed>
	 */
	private function options(string $theme): array {
		return array(
			'theme' => $theme,
			'themes' => array_column($this->themes(), 'directory'),
			'templates' => $this->templates($theme),
			'default_language_id' => (int)$this->config->get('config_language_id'),
		);
	}

	/**
	 * Routes the theme ships a template for (relative to `template/`).
	 *
	 * Used by the validator: adding a zone the platform default does not render
	 * is only allowed when the theme draws that page itself.
	 *
	 * @return array<int, string>
	 */
	private function templates(string $theme): array {
		$root = DIR_CATALOG . 'view/theme/' . $theme . '/template/';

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
	 * Theme directories with a display name from their scheme file.
	 *
	 * @return array<int, array{directory: string, name: string}>
	 */
	private function themes(): array {
		$themes = array();

		foreach (glob(DIR_CATALOG . 'view/theme/*', GLOB_ONLYDIR) ?: array() as $directory) {
			$theme = basename($directory);

			$themes[] = array('directory' => $theme, 'name' => $this->themeName($theme));
		}

		return $themes;
	}

	private function themeName(string $theme): string {
		$file = $this->schemeFile($theme);

		if ($file === '') {
			return $theme;
		}

		$result = \Dockercart\Theme\Scheme::read($file);

		if (!$result['ok'] || empty($result['document']['name'])) {
			return $theme;
		}

		$names = $result['document']['name'];

		return (string)reset($names);
	}

	/**
	 * Path of a theme's scheme file, '' when the theme has none.
	 */
	private function schemeFile(string $theme): string {
		if ($theme === '') {
			return '';
		}

		$file = DIR_CATALOG . 'view/theme/' . $theme . '/' . \Dockercart\Theme\Scheme::FILE;

		return is_file($file) ? $file : '';
	}

	/**
	 * Theme from the request, only when it is an installed directory.
	 */
	private function theme(): string {
		$theme = isset($this->request->get['theme']) ? (string)$this->request->get['theme'] : '';

		$theme = (string)preg_replace('/[^a-z0-9_.-]/i', '', $theme);

		if ($theme === '' && isset($this->request->post['theme'])) {
			$theme = (string)preg_replace('/[^a-z0-9_.-]/i', '', (string)$this->request->post['theme']);
		}

		if ($theme === '' || !is_dir(DIR_CATALOG . 'view/theme/' . $theme)) {
			return '';
		}

		return $theme;
	}

	private function storeId(): int {
		if (isset($this->request->post['store_id'])) {
			return (int)$this->request->post['store_id'];
		}

		return isset($this->request->get['store_id']) ? (int)$this->request->get['store_id'] : 0;
	}

	/**
	 * Manual banner bindings from the request: scheme key => banner id.
	 *
	 * @return array<string, int>
	 */
	private function bannerBindings(): array {
		$source = isset($this->request->post['banner']) && is_array($this->request->post['banner']) ? $this->request->post['banner'] : (isset($this->request->get['banner']) && is_array($this->request->get['banner']) ? $this->request->get['banner'] : array());

		$bindings = array();

		foreach ($source as $key => $banner_id) {
			$key = (string)preg_replace('/[^a-z0-9_-]/', '', (string)$key);
			$banner_id = (int)$banner_id;

			if ($key !== '' && $banner_id > 0) {
				$bindings[$key] = $banner_id;
			}
		}

		return $bindings;
	}

	/**
	 * @return array<int, array{banner_id: int, name: string}>
	 */
	private function banners(): array {
		$this->load->model('design/banner');

		$banners = array();

		foreach ($this->model_design_banner->getBanners(array('sort' => 'name', 'order' => 'ASC')) as $banner) {
			$banners[] = array(
				'banner_id' => (int)$banner['banner_id'],
				'name' => (string)$banner['name'],
			);
		}

		return $banners;
	}

	/**
	 * @return array<int, array{store_id: int, name: string}>
	 */
	private function stores(): array {
		$this->load->model('setting/store');

		$stores = array(array('store_id' => 0, 'name' => $this->config->get('config_name')));

		foreach ($this->model_setting_store->getStores() as $store) {
			$stores[] = array('store_id' => (int)$store['store_id'], 'name' => $store['name']);
		}

		return $stores;
	}

	/**
	 * Narrows plan rows to what a template renders.
	 *
	 * @param array<string, array<string, mixed>> $rows
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function actionRows(array $rows): array {
		$result = array();

		foreach ($rows as $key => $row) {
			$result[] = array(
				'key' => (string)$key,
				'action' => $this->actionLabel((string)$row['action']),
				'action_code' => (string)$row['action'],
				'label' => (string)($row['label'] ?? $key),
				'code' => (string)($row['code'] ?? ''),
				'id' => $row['id'],
			);
		}

		return $result;
	}

	/**
	 * Translate the machine reason of a skipped module for the report.
	 *
	 * @param array<int, array<string, mixed>> $skips
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function skipRows(array $skips): array {
		$rows = array();

		foreach ($skips as $skip) {
			$reason = (string)($skip['reason'] ?? '');
			$label = $this->language->get('text_reason_' . $reason);

			$skip['reason'] = $label === 'text_reason_' . $reason ? $reason : $label;

			$rows[] = $skip;
		}

		return $rows;
	}

	private function actionLabel(string $action): string {
		$key = 'text_action_' . $action;

		$label = $this->language->get($key);

		return $label === $key ? $action : $label;
	}

	/**
	 * Flash messages for the list page.
	 *
	 * @return array<string, mixed>
	 */
	private function flash(): array {
		$data = array(
			'error_warning' => '',
			'success' => '',
			'report' => null,
		);

		if (isset($this->session->data['error_warning'])) {
			$data['error_warning'] = $this->session->data['error_warning'];

			unset($this->session->data['error_warning']);
		}

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		}

		if (isset($this->session->data['theme_scheme_report'])) {
			$data['report'] = $this->session->data['theme_scheme_report'];

			unset($this->session->data['theme_scheme_report']);
		}

		return $data;
	}

	private function listUrl(string $theme = '', int $store_id = 0): string {
		$url = 'user_token=' . $this->session->data['user_token'];

		if ($store_id > 0) {
			$url .= '&store_id=' . $store_id;
		}

		return $this->url->link('design/theme_scheme', $url, true);
	}

	/**
	 * @param array<string, int> $bindings
	 */
	private function previewUrl(string $theme, int $store_id, array $bindings): string {
		$url = 'user_token=' . $this->session->data['user_token'] . '&theme=' . rawurlencode($theme) . '&store_id=' . $store_id;

		foreach ($bindings as $key => $banner_id) {
			$url .= '&banner[' . rawurlencode($key) . ']=' . (int)$banner_id;
		}

		return $this->url->link('design/theme_scheme/preview', $url, true);
	}

	/**
	 * Storage adapter with the importer's port.
	 *
	 * Instantiated directly (not through `$this->load->model()`) because the
	 * importer needs the object, not the loader's call-forwarding proxy.
	 */
	private function repository(): \Dockercart\Theme\Repository {
		if (!$this->registry->has('model_design_theme_scheme')) {
			include_once(modification(DIR_APPLICATION . 'model/design/theme_scheme.php'));

			$this->registry->set('model_design_theme_scheme', new ModelDesignThemeScheme($this->registry));
		}

		$repository = $this->registry->get('model_design_theme_scheme');

		if (!$repository instanceof \Dockercart\Theme\Repository) {
			throw new \RuntimeException('The theme scheme storage adapter is not a repository');
		}

		return $repository;
	}
}
