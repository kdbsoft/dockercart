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

		foreach ($repository->themes() as $theme) {
			$file = $repository->schemeFile($theme['directory']);

			if ($file === '') {
				continue;
			}

			$importer = new \Dockercart\Theme\Importer($repository);

			$state = $importer->state($file, $store_id, $repository->options($theme['directory']));
			$code = $repository->installedThemeCode($theme['directory'], $store_id);
			$manage = '';

			if ($code !== '') {
				$manage = $this->url->link('extension/theme/' . $code, 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $store_id, true);
			}

			$data['themes'][] = array(
				'directory' => $theme['directory'],
				'name' => $theme['name'],
				'code' => $code,
				'installed' => $code !== '',
				'manage' => $manage,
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
	 * Renders the scheme panel embedded in a theme's settings page.
	 *
	 * Called only through `$this->load->controller('design/theme_scheme/panel', ...)`
	 * from the theme controller (not a public route): actions post back to the
	 * theme page itself, so the theme's own permissions gate them.
	 *
	 * @param array<string, mixed> $args
	 */
	public function panel(array $args = array()): string {
		$this->load->language('design/theme_scheme_panel');

		$repository = $this->repository();
		$theme = isset($args['theme']) ? (string)preg_replace('/[^a-z0-9_.-]/i', '', (string)$args['theme']) : '';
		$code = isset($args['code']) ? (string)preg_replace('/[^a-z0-9_.-]/i', '', (string)$args['code']) : '';
		$store_id = isset($args['store_id']) ? (int)$args['store_id'] : $this->storeId();
		$preview = !empty($args['preview']);
		$action_url = isset($args['action']) ? (string)$args['action'] : '';

		$data = array(
			'panel_action' => $action_url,
			'panel_download' => $this->appendQuery($action_url, 'theme_scheme_action=download'),
			'user_token' => $this->session->data['user_token'],
			'theme' => $theme,
			'code' => $code,
			'store_id' => $store_id,
			'preview_mode' => $preview,
			'detail_preview' => $theme !== '' ? $this->url->link('design/theme_scheme/preview', 'user_token=' . $this->session->data['user_token'] . '&theme=' . rawurlencode($theme) . '&store_id=' . $store_id, true) : '',
			'panel_success' => '',
			'panel_error' => '',
			'panel_report' => null,
		);

		if (isset($this->session->data['theme_scheme_panel_success'])) {
			$data['panel_success'] = (string)$this->session->data['theme_scheme_panel_success'];

			unset($this->session->data['theme_scheme_panel_success']);
		}

		if (isset($this->session->data['theme_scheme_panel_error'])) {
			$data['panel_error'] = (string)$this->session->data['theme_scheme_panel_error'];

			unset($this->session->data['theme_scheme_panel_error']);
		}

		if (isset($this->session->data['theme_scheme_panel_report']) && is_array($this->session->data['theme_scheme_panel_report'])) {
			$report = $this->session->data['theme_scheme_panel_report'];
			$data['panel_report'] = array(
				'warnings' => isset($report['warnings']) && is_array($report['warnings']) ? array_values($report['warnings']) : array(),
				'skipped' => isset($report['skipped']) && is_array($report['skipped']) ? $this->skipRows($report['skipped'], 'panel_reason_') : array(),
			);

			unset($this->session->data['theme_scheme_panel_report']);
		}

		$file = $theme !== '' ? $repository->schemeFile($theme) : '';
		$importer = new \Dockercart\Theme\Importer($repository);
		$state = null;

		if ($file !== '') {
			$state = $importer->state($file, $store_id, $repository->options($theme));
		}

		$valid = is_array($state) && !empty($state['ok']);
		$source = $theme !== '' ? $repository->exportSource($theme, $store_id) : 'store';

		$data['has_file'] = $file !== '';
		$data['valid'] = $valid;
		$data['errors'] = $valid ? array() : (is_array($state) ? ($state['errors'] ?? array()) : array());
		$data['warnings'] = $valid ? ($state['warnings'] ?? array()) : array();
		$data['source'] = $source;
		$data['source_label'] = (string)$this->language->get('panel_source_' . $source);
		$data['applied'] = $valid && isset($state['applied']) && $state['applied'] !== null;
		$data['up_to_date'] = $valid && !empty($state['up_to_date']);
		$data['layouts'] = $valid ? (int)($state['layouts'] ?? 0) : 0;
		$data['instances'] = $valid ? (int)($state['instances'] ?? 0) : 0;
		$data['unresolved'] = $valid && !empty($state['unresolved']) && is_array($state['unresolved']) ? array_values($state['unresolved']) : array();
		$data['revision'] = $valid ? (string)($state['revision'] ?? '') : '';

		$data['preview_ok'] = false;
		$data['preview_errors'] = array();
		$data['preview_warnings'] = array();
		$data['preview_layouts'] = array();
		$data['preview_instances'] = array();
		$data['preview_skipped'] = array();
		$data['preview_revision'] = '';
		$data['preview_reset'] = false;
		$data['banner_options'] = array();
		$data['banner_rows'] = array();
		$data['preview_unresolved_count'] = 0;

		if ($preview && $valid && $file !== '') {
			$plan = $importer->preview($file, $store_id, $repository->options($theme));

			$data['preview_ok'] = !empty($plan['ok']);
			$data['preview_errors'] = $plan['errors'] ?? array();
			$data['preview_warnings'] = $plan['warnings'] ?? array();
			$data['preview_layouts'] = $this->actionRows($plan['layouts'] ?? array(), 'panel_action_');
			$data['preview_instances'] = $this->actionRows($plan['instances'] ?? array(), 'panel_action_');
			$data['preview_skipped'] = $this->skipRows($plan['skipped'] ?? array(), 'panel_reason_');
			$data['preview_revision'] = (string)($plan['revision'] ?? '');
			$data['preview_reset'] = !empty($plan['reset']);
			$data['banner_options'] = $this->banners();

			$banner_rows = array();

			foreach ($plan['banners'] ?? array() as $key => $banner) {
				$banner_rows[] = array(
					'key' => (string)$key,
					'name' => (string)($banner['name'] ?? ''),
					'banner_id' => $banner['id'] ?? null,
					'required' => !empty($banner['required']),
					'unresolved' => ($banner['id'] ?? null) === null,
				);
			}

			$data['banner_rows'] = $banner_rows;
			$data['preview_unresolved_count'] = count($plan['unresolved'] ?? array());
		}

		$data['confirm_revert_js'] = htmlspecialchars((string)json_encode((string)$this->language->get('panel_confirm_revert'), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');

		return (string)$this->load->view('design/theme_scheme_panel', $data);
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
		$repository = $this->repository();
		$options = $repository->options($theme) + array('banners' => $this->bannerBindings());

		$importer = new \Dockercart\Theme\Importer($repository);

		$plan = $importer->preview($repository->schemeFile($theme), $store_id, $options);

		$code = $repository->installedThemeCode($theme, $store_id);

		$data['ok'] = $plan['ok'];
		$data['errors'] = $plan['errors'];
		$data['warnings'] = $plan['warnings'] ?? array();
		$data['theme'] = $theme;
		$data['theme_name'] = $repository->themeName($theme);
		$data['store_id'] = $store_id;
		$data['installed'] = $code !== '';
		$data['manage'] = $code !== '' ? $this->url->link('extension/theme/' . $code, 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $store_id, true) : '';
		$data['applied'] = $repository->applied($store_id, $theme, \Dockercart\Theme\Importer::SCHEME_KEY) !== null;
		$data['revert'] = $this->url->link('design/theme_scheme/revert', 'user_token=' . $this->session->data['user_token'] . '&theme=' . rawurlencode($theme) . '&store_id=' . $store_id, true);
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

		$data['confirm_revert_js'] = htmlspecialchars((string)json_encode((string)$this->language->get('text_confirm_revert'), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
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
		$repository = $this->repository();

		if ($theme === '' || $repository->schemeFile($theme) === '') {
			$this->session->data['error_warning'] = $this->language->get('error_scheme');

			$this->response->redirect($this->listUrl());

			return;
		}

		$options = $repository->options($theme) + array(
			'banners' => $this->bannerBindings(),
			'reset' => !empty($this->request->post['reset']),
		);

		$importer = new \Dockercart\Theme\Importer($repository);
		$file = $repository->schemeFile($theme);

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

		$file = $this->repository()->schemeFile($theme);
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
	 * @param string                              $prefix language key prefix
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function actionRows(array $rows, string $prefix = 'text_action_'): array {
		$result = array();

		foreach ($rows as $key => $row) {
			$action = (string)$row['action'];
			$label = (string)$this->language->get($prefix . $action);

			$result[] = array(
				'key' => (string)$key,
				'action' => $label === $prefix . $action ? $action : $label,
				'action_code' => $action,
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
	 * @param string                           $prefix language key prefix
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function skipRows(array $skips, string $prefix = 'text_reason_'): array {
		$rows = array();

		foreach ($skips as $skip) {
			$reason = (string)($skip['reason'] ?? '');
			$label = (string)$this->language->get($prefix . $reason);

			$skip['reason'] = $label === $prefix . $reason ? $reason : $label;

			$rows[] = $skip;
		}

		return $rows;
	}

	private function appendQuery(string $url, string $query): string {
		if ($url === '') {
			return '';
		}

		return $url . (strpos($url, '?') === false ? '?' : '&') . $query;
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
