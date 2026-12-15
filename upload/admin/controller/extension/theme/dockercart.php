<?php
class ControllerExtensionThemeDockercart extends Controller {
	private $error = array();

	public function install() {
		$this->load->model('setting/store');
		$this->load->model('setting/setting');

		$stores = array(array('store_id' => 0));
		$stores = array_merge($stores, $this->model_setting_store->getStores());

		foreach ($stores as $store) {
			$store_id = (int)$store['store_id'];

			$default_settings = $this->model_setting_setting->getSetting('theme_default', $store_id);
			$dockercart_settings = array();

			foreach ($default_settings as $key => $value) {
				if (strpos($key, 'theme_default_') === 0) {
					$new_key = 'theme_dockercart_' . substr($key, strlen('theme_default_'));
					$dockercart_settings[$new_key] = $value;
				}
			}

			$dockercart_settings = array_merge(array(
				'theme_dockercart_directory'                  => 'dockercart',
				'theme_dockercart_status'                     => 1,
				'theme_dockercart_product_limit'              => 15,
				'theme_dockercart_product_description_length' => 100,
				'theme_dockercart_image_resize_mode'          => 'contain',
				'theme_dockercart_image_webp_status'          => 0,
				'theme_dockercart_image_webp_quality'         => 90,
				'theme_dockercart_image_category_width'       => 80,
				'theme_dockercart_image_category_height'      => 80,
				'theme_dockercart_image_product_width'        => 228,
				'theme_dockercart_image_product_height'       => 228,
				'theme_dockercart_image_additional_width'     => 74,
				'theme_dockercart_image_additional_height'    => 74,
				'theme_dockercart_image_related_width'        => 80,
				'theme_dockercart_image_related_height'       => 80,
				'theme_dockercart_image_compare_width'        => 224,
				'theme_dockercart_image_compare_height'       => 224,
				'theme_dockercart_image_cart_width'           => 47,
				'theme_dockercart_image_cart_height'          => 47
			), $dockercart_settings);

			$dockercart_settings['theme_dockercart_directory'] = 'dockercart';
			$dockercart_settings['theme_dockercart_status'] = 1;

			$this->model_setting_setting->editSetting('theme_dockercart', $dockercart_settings, $store_id);
		}
	}

	public function index() {
		$this->load->language('extension/theme/dockercart');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		$store_id = isset($this->request->get['store_id']) ? (int)$this->request->get['store_id'] : 0;
		$setting_info = $this->model_setting_setting->getSetting('theme_dockercart', $store_id);

		// The scheme panel posts back to this page. Handle it before the form
		// save: the panel carries no theme setting fields, so editSetting()
		// would wipe the theme's settings if the request fell through.
		$panel_action = isset($this->request->post['theme_scheme_action']) ? (string)$this->request->post['theme_scheme_action'] : (isset($this->request->get['theme_scheme_action']) ? (string)$this->request->get['theme_scheme_action'] : '');

		if ($panel_action !== '') {
			$this->load->language('design/theme_scheme_panel');

			$directory = isset($setting_info['theme_dockercart_directory']) ? (string)$setting_info['theme_dockercart_directory'] : 'dockercart';
			$directory = (string)preg_replace('/[^a-z0-9_.-]/i', '', $directory);
			$page_url = $this->url->link('extension/theme/dockercart', 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $store_id, true);

			if (!$this->user->hasPermission('modify', 'extension/theme/dockercart')) {
				$this->session->data['theme_scheme_panel_error'] = $this->language->get('panel_error_permission');
				$this->response->redirect($page_url);

				return;
			}

			$this->load->model('design/theme_scheme');
			$result = $this->model_design_theme_scheme->panelAction($panel_action, $directory, $store_id, $this->request->post, isset($this->request->files) ? $this->request->files : array());

			if (($result['type'] ?? '') === 'download') {
				$filename = isset($result['filename']) ? basename((string)$result['filename']) : \Dockercart\Theme\Scheme::FILE;
				$content = (string)($result['content'] ?? '');

				$this->response->addHeader('Content-Type: application/json; charset=utf-8');
				$this->response->addHeader('Content-Disposition: attachment; filename="' . $filename . '"');
				$this->response->addHeader('Content-Length: ' . strlen($content));
				$this->response->setOutput($content);

				return;
			}

			if (($result['type'] ?? '') === 'preview') {
				$this->response->redirect($this->url->link('extension/theme/dockercart', 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $store_id . '&theme_scheme_preview=1', true));

				return;
			}

			if (($result['type'] ?? '') === 'redirect' && ($result['status'] ?? '') === 'success') {
				$this->session->data['theme_scheme_panel_success'] = (string)($result['message'] ?? '');
			} else {
				$this->session->data['theme_scheme_panel_error'] = (string)($result['message'] ?? $this->language->get('panel_error_action'));
			}

			if (!empty($result['warnings']) || !empty($result['skipped'])) {
				$this->session->data['theme_scheme_panel_report'] = array(
					'warnings' => isset($result['warnings']) && is_array($result['warnings']) ? $result['warnings'] : array(),
					'skipped' => isset($result['skipped']) && is_array($result['skipped']) ? $result['skipped'] : array(),
				);
			}

			$this->response->redirect($page_url);

			return;
		}

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$this->model_setting_setting->editSetting('theme_dockercart', $this->request->post, $this->request->get['store_id']);

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->buildExtensionBackUrl('theme'));
		}

		if (isset($this->error['warning'])) {
			$data['error_warning'] = $this->error['warning'];
		} else {
			$data['error_warning'] = '';
		}

		if (isset($this->error['product_limit'])) {
			$data['error_product_limit'] = $this->error['product_limit'];
		} else {
			$data['error_product_limit'] = '';
		}

		if (isset($this->error['product_description_length'])) {
			$data['error_product_description_length'] = $this->error['product_description_length'];
		} else {
			$data['error_product_description_length'] = '';
		}

		if (isset($this->error['image_category'])) {
			$data['error_image_category'] = $this->error['image_category'];
		} else {
			$data['error_image_category'] = '';
		}

		if (isset($this->error['image_product'])) {
			$data['error_image_product'] = $this->error['image_product'];
		} else {
			$data['error_image_product'] = '';
		}

		if (isset($this->error['image_additional'])) {
			$data['error_image_additional'] = $this->error['image_additional'];
		} else {
			$data['error_image_additional'] = '';
		}

		if (isset($this->error['image_related'])) {
			$data['error_image_related'] = $this->error['image_related'];
		} else {
			$data['error_image_related'] = '';
		}

		if (isset($this->error['image_compare'])) {
			$data['error_image_compare'] = $this->error['image_compare'];
		} else {
			$data['error_image_compare'] = '';
		}

		if (isset($this->error['image_cart'])) {
			$data['error_image_cart'] = $this->error['image_cart'];
		} else {
			$data['error_image_cart'] = '';
		}

		$data['action'] = $this->url->link('extension/theme/dockercart', 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $store_id, true);

		$data['cancel'] = $this->buildExtensionBackUrl('theme');

		if (isset($this->request->post['theme_dockercart_directory'])) {
			$data['theme_dockercart_directory'] = $this->request->post['theme_dockercart_directory'];
		} elseif (isset($setting_info['theme_dockercart_directory'])) {
			$data['theme_dockercart_directory'] = $setting_info['theme_dockercart_directory'];
		} else {
			$data['theme_dockercart_directory'] = 'dockercart';
		}

		$data['directories'] = array();

		$directories = glob(DIR_CATALOG . 'view/theme/*', GLOB_ONLYDIR);

		foreach ($directories as $directory) {
			$data['directories'][] = basename($directory);
		}

		if (isset($this->request->post['theme_dockercart_product_limit'])) {
			$data['theme_dockercart_product_limit'] = $this->request->post['theme_dockercart_product_limit'];
		} elseif (isset($setting_info['theme_dockercart_product_limit'])) {
			$data['theme_dockercart_product_limit'] = $setting_info['theme_dockercart_product_limit'];
		} else {
			$data['theme_dockercart_product_limit'] = 15;
		}

		if (isset($this->request->post['theme_dockercart_status'])) {
			$data['theme_dockercart_status'] = $this->request->post['theme_dockercart_status'];
		} elseif (isset($setting_info['theme_dockercart_status'])) {
			$data['theme_dockercart_status'] = $setting_info['theme_dockercart_status'];
		} else {
			$data['theme_dockercart_status'] = 1;
		}

		if (isset($this->request->post['theme_dockercart_product_description_length'])) {
			$data['theme_dockercart_product_description_length'] = $this->request->post['theme_dockercart_product_description_length'];
		} elseif (isset($setting_info['theme_dockercart_product_description_length'])) {
			$data['theme_dockercart_product_description_length'] = $setting_info['theme_dockercart_product_description_length'];
		} else {
			$data['theme_dockercart_product_description_length'] = 100;
		}

		if (isset($this->request->post['theme_dockercart_image_resize_mode'])) {
			$data['theme_dockercart_image_resize_mode'] = $this->request->post['theme_dockercart_image_resize_mode'];
		} elseif (isset($setting_info['theme_dockercart_image_resize_mode'])) {
			$data['theme_dockercart_image_resize_mode'] = $setting_info['theme_dockercart_image_resize_mode'];
		} else {
			$data['theme_dockercart_image_resize_mode'] = 'contain';
		}

		if (isset($this->request->post['theme_dockercart_image_webp_status'])) {
			$data['theme_dockercart_image_webp_status'] = $this->request->post['theme_dockercart_image_webp_status'];
		} elseif (isset($setting_info['theme_dockercart_image_webp_status'])) {
			$data['theme_dockercart_image_webp_status'] = $setting_info['theme_dockercart_image_webp_status'];
		} else {
			$data['theme_dockercart_image_webp_status'] = 0;
		}

		if (isset($this->request->post['theme_dockercart_image_webp_quality'])) {
			$data['theme_dockercart_image_webp_quality'] = $this->request->post['theme_dockercart_image_webp_quality'];
		} elseif (isset($setting_info['theme_dockercart_image_webp_quality'])) {
			$data['theme_dockercart_image_webp_quality'] = $setting_info['theme_dockercart_image_webp_quality'];
		} else {
			$data['theme_dockercart_image_webp_quality'] = 90;
		}

		if (isset($this->request->post['theme_dockercart_image_category_width'])) {
			$data['theme_dockercart_image_category_width'] = $this->request->post['theme_dockercart_image_category_width'];
		} elseif (isset($setting_info['theme_dockercart_image_category_width'])) {
			$data['theme_dockercart_image_category_width'] = $setting_info['theme_dockercart_image_category_width'];
		} else {
			$data['theme_dockercart_image_category_width'] = 80;
		}

		if (isset($this->request->post['theme_dockercart_image_category_height'])) {
			$data['theme_dockercart_image_category_height'] = $this->request->post['theme_dockercart_image_category_height'];
		} elseif (isset($setting_info['theme_dockercart_image_category_height'])) {
			$data['theme_dockercart_image_category_height'] = $setting_info['theme_dockercart_image_category_height'];
		} else {
			$data['theme_dockercart_image_category_height'] = 80;
		}

		if (isset($this->request->post['theme_dockercart_image_product_width'])) {
			$data['theme_dockercart_image_product_width'] = $this->request->post['theme_dockercart_image_product_width'];
		} elseif (isset($setting_info['theme_dockercart_image_product_width'])) {
			$data['theme_dockercart_image_product_width'] = $setting_info['theme_dockercart_image_product_width'];
		} else {
			$data['theme_dockercart_image_product_width'] = 228;
		}

		if (isset($this->request->post['theme_dockercart_image_product_height'])) {
			$data['theme_dockercart_image_product_height'] = $this->request->post['theme_dockercart_image_product_height'];
		} elseif (isset($setting_info['theme_dockercart_image_product_height'])) {
			$data['theme_dockercart_image_product_height'] = $setting_info['theme_dockercart_image_product_height'];
		} else {
			$data['theme_dockercart_image_product_height'] = 228;
		}

		if (isset($this->request->post['theme_dockercart_image_additional_width'])) {
			$data['theme_dockercart_image_additional_width'] = $this->request->post['theme_dockercart_image_additional_width'];
		} elseif (isset($setting_info['theme_dockercart_image_additional_width'])) {
			$data['theme_dockercart_image_additional_width'] = $setting_info['theme_dockercart_image_additional_width'];
		} else {
			$data['theme_dockercart_image_additional_width'] = 74;
		}

		if (isset($this->request->post['theme_dockercart_image_additional_height'])) {
			$data['theme_dockercart_image_additional_height'] = $this->request->post['theme_dockercart_image_additional_height'];
		} elseif (isset($setting_info['theme_dockercart_image_additional_height'])) {
			$data['theme_dockercart_image_additional_height'] = $setting_info['theme_dockercart_image_additional_height'];
		} else {
			$data['theme_dockercart_image_additional_height'] = 74;
		}

		if (isset($this->request->post['theme_dockercart_image_related_width'])) {
			$data['theme_dockercart_image_related_width'] = $this->request->post['theme_dockercart_image_related_width'];
		} elseif (isset($setting_info['theme_dockercart_image_related_width'])) {
			$data['theme_dockercart_image_related_width'] = $setting_info['theme_dockercart_image_related_width'];
		} else {
			$data['theme_dockercart_image_related_width'] = 80;
		}

		if (isset($this->request->post['theme_dockercart_image_related_height'])) {
			$data['theme_dockercart_image_related_height'] = $this->request->post['theme_dockercart_image_related_height'];
		} elseif (isset($setting_info['theme_dockercart_image_related_height'])) {
			$data['theme_dockercart_image_related_height'] = $setting_info['theme_dockercart_image_related_height'];
		} else {
			$data['theme_dockercart_image_related_height'] = 80;
		}

		if (isset($this->request->post['theme_dockercart_image_compare_width'])) {
			$data['theme_dockercart_image_compare_width'] = $this->request->post['theme_dockercart_image_compare_width'];
		} elseif (isset($setting_info['theme_dockercart_image_compare_width'])) {
			$data['theme_dockercart_image_compare_width'] = $setting_info['theme_dockercart_image_compare_width'];
		} else {
			$data['theme_dockercart_image_compare_width'] = 224;
		}

		if (isset($this->request->post['theme_dockercart_image_compare_height'])) {
			$data['theme_dockercart_image_compare_height'] = $this->request->post['theme_dockercart_image_compare_height'];
		} elseif (isset($setting_info['theme_dockercart_image_compare_height'])) {
			$data['theme_dockercart_image_compare_height'] = $setting_info['theme_dockercart_image_compare_height'];
		} else {
			$data['theme_dockercart_image_compare_height'] = 224;
		}

		if (isset($this->request->post['theme_dockercart_image_cart_width'])) {
			$data['theme_dockercart_image_cart_width'] = $this->request->post['theme_dockercart_image_cart_width'];
		} elseif (isset($setting_info['theme_dockercart_image_cart_width'])) {
			$data['theme_dockercart_image_cart_width'] = $setting_info['theme_dockercart_image_cart_width'];
		} else {
			$data['theme_dockercart_image_cart_width'] = 47;
		}

		if (isset($this->request->post['theme_dockercart_image_cart_height'])) {
			$data['theme_dockercart_image_cart_height'] = $this->request->post['theme_dockercart_image_cart_height'];
		} elseif (isset($setting_info['theme_dockercart_image_cart_height'])) {
			$data['theme_dockercart_image_cart_height'] = $setting_info['theme_dockercart_image_cart_height'];
		} else {
			$data['theme_dockercart_image_cart_height'] = 47;
		}

		$directory = isset($this->request->post['theme_dockercart_directory']) ? (string)$this->request->post['theme_dockercart_directory'] : (isset($setting_info['theme_dockercart_directory']) ? (string)$setting_info['theme_dockercart_directory'] : 'dockercart');
		$directory = (string)preg_replace('/[^a-z0-9_.-]/i', '', $directory);

		$data['theme_scheme_panel'] = $this->themeSchemePanel(
			$store_id,
			$directory,
			'dockercart',
			!empty($this->request->get['theme_scheme_preview']),
			$data['action']
		);

		$data['text_edit_subtitle'] = $this->language->get('text_edit_subtitle');
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/theme/dockercart', $data));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/theme/dockercart')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		if (!$this->request->post['theme_dockercart_product_limit']) {
			$this->error['product_limit'] = $this->language->get('error_limit');
		}

		if (!$this->request->post['theme_dockercart_product_description_length']) {
			$this->error['product_description_length'] = $this->language->get('error_limit');
		}

		if (!$this->request->post['theme_dockercart_image_category_width'] || !$this->request->post['theme_dockercart_image_category_height']) {
			$this->error['image_category'] = $this->language->get('error_image_category');
		}

		if (!$this->request->post['theme_dockercart_image_product_width'] || !$this->request->post['theme_dockercart_image_product_height']) {
			$this->error['image_product'] = $this->language->get('error_image_product');
		}

		if (!$this->request->post['theme_dockercart_image_additional_width'] || !$this->request->post['theme_dockercart_image_additional_height']) {
			$this->error['image_additional'] = $this->language->get('error_image_additional');
		}

		if (!$this->request->post['theme_dockercart_image_related_width'] || !$this->request->post['theme_dockercart_image_related_height']) {
			$this->error['image_related'] = $this->language->get('error_image_related');
		}

		if (!$this->request->post['theme_dockercart_image_compare_width'] || !$this->request->post['theme_dockercart_image_compare_height']) {
			$this->error['image_compare'] = $this->language->get('error_image_compare');
		}

		if (!$this->request->post['theme_dockercart_image_cart_width'] || !$this->request->post['theme_dockercart_image_cart_height']) {
			$this->error['image_cart'] = $this->language->get('error_image_cart');
		}

		if (isset($this->request->post['theme_dockercart_image_webp_quality'])) {
			$webp_quality = (int)$this->request->post['theme_dockercart_image_webp_quality'];

			if ($webp_quality < 1 || $webp_quality > 100) {
				$this->error['warning'] = $this->language->get('error_webp_quality');
			}
		}

		return !$this->error;
	}

	/**
	 * Renders the scheme panel embedded in the theme settings page.
	 */
	private function themeSchemePanel(int $store_id, string $theme, string $code, bool $preview, string $action_url): string {
		$this->load->language('design/theme_scheme_panel');
		$this->document->addStyle('view/stylesheet/dockercart_theme_scheme.css');
		$this->document->addScript('view/javascript/dockercart_theme_scheme.js');

		$repository = $this->themeSchemeRepository();

		$data = array(
			'panel_action' => $action_url,
			'panel_download' => $this->appendQuery($action_url, 'theme_scheme_action=download'),
			'user_token' => $this->session->data['user_token'],
			'theme' => $theme,
			'code' => $code,
			'store_id' => $store_id,
			'preview_mode' => $preview,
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
				'skipped' => isset($report['skipped']) && is_array($report['skipped']) ? $this->themeSchemeSkipRows($report['skipped'], 'panel_reason_') : array(),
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
			$data['preview_layouts'] = $this->themeSchemeActionRows($plan['layouts'] ?? array(), 'panel_action_');
			$data['preview_instances'] = $this->themeSchemeActionRows($plan['instances'] ?? array(), 'panel_action_');
			$data['preview_skipped'] = $this->themeSchemeSkipRows($plan['skipped'] ?? array(), 'panel_reason_');
			$data['preview_revision'] = (string)($plan['revision'] ?? '');
			$data['preview_reset'] = !empty($plan['reset']);
			$data['banner_options'] = $this->themeSchemeBanners();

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
	 * @return array<int, array{banner_id: int, name: string}>
	 */
	private function themeSchemeBanners(): array {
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
	 * @param array<string, array<string, mixed>> $rows
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function themeSchemeActionRows(array $rows, string $prefix): array {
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
	 * @param array<int, array<string, mixed>> $skips
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function themeSchemeSkipRows(array $skips, string $prefix): array {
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

	/**
	 * Storage adapter with the importer's port.
	 */
	private function themeSchemeRepository(): \Dockercart\Theme\Repository {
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
