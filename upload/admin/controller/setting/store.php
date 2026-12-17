<?php
class ControllerSettingStore extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('setting/store');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/store');

		$this->load->model('setting/setting');

		$this->getList();
	}

	public function add() {
		$this->load->language('setting/store');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/store');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validateForm()) {
			$store_id = $this->model_setting_store->addStore($this->request->post);

			$this->load->model('setting/setting');

			if (array_key_exists('config_theme_scheme_auto', $this->request->post)) {
				$this->request->post['config_theme_scheme_auto'] = ((string)$this->request->post['config_theme_scheme_auto'] === '1') ? '1' : '0';
			}

			$this->model_setting_setting->updateSetting('config', $this->request->post, $store_id);

			$this->session->data['success'] = $this->language->get('text_success');

			$this->applyThemeSchemeForStore(isset($this->request->post['config_theme']) ? (string)$this->request->post['config_theme'] : '', (int)$store_id, true, false);

			$this->response->redirect($this->url->link('setting/store', 'user_token=' . $this->session->data['user_token'], true));
		}

		$this->getForm();
	}

	public function edit() {
		$this->load->language('setting/store');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/store');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validateForm()) {
			$store_id = (int)$this->request->get['store_id'];

			$this->model_setting_store->editStore($this->request->get['store_id'], $this->request->post);

			$this->load->model('setting/setting');

			$previous_config = $this->model_setting_setting->getSetting('config', $store_id);
			$old_theme = isset($previous_config['config_theme']) ? (string)$previous_config['config_theme'] : '';

			if (array_key_exists('config_theme_scheme_auto', $this->request->post)) {
				$this->request->post['config_theme_scheme_auto'] = ((string)$this->request->post['config_theme_scheme_auto'] === '1') ? '1' : '0';
			}

			$this->model_setting_setting->updateSetting('config', $this->request->post, $this->request->get('store_id'));

			$this->session->data['success'] = $this->language->get('text_success');

			$new_theme = isset($this->request->post['config_theme']) ? (string)$this->request->post['config_theme'] : '';

			$this->applyThemeSchemeForStore($new_theme, $store_id, $new_theme !== '' && $new_theme !== $old_theme, false);

			$this->response->redirect($this->url->link('setting/store', 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $this->request->get['store_id'], true));
		}

		$this->getForm();
	}

	public function delete() {
		$this->load->language('setting/store');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/store');

		if (isset($this->request->post['selected']) && $this->validateDelete()) {
			$this->load->model('setting/setting');

			foreach ($this->request->post['selected'] as $store_id) {
				$this->model_setting_store->deleteStore($store_id);

				$this->model_setting_setting->deleteSetting('config', $store_id);
			}

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('setting/store', 'user_token=' . $this->session->data['user_token'], true));
		}

		$this->getList();
	}

	protected function getList() {
		$url = '';

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . $this->request->get['page'];
		}

		$data['add'] = $this->url->link('setting/store/add', 'user_token=' . $this->session->data['user_token'], true);
		$data['delete'] = $this->url->link('setting/store/delete', 'user_token=' . $this->session->data['user_token'], true);

		$data['stores'] = array();

		$data['stores'][] = array(
			'store_id' => 0,
			'name'     => $this->config->get('config_name') . $this->language->get('text_default'),
			'url'      => $this->config->get('config_secure') ? HTTPS_CATALOG : HTTP_CATALOG,
			'edit'     => $this->url->link('setting/setting', 'user_token=' . $this->session->data['user_token'], true)
		);

		$store_total = $this->model_setting_store->getTotalStores();

		$results = $this->model_setting_store->getStores();

		foreach ($results as $result) {
			$data['stores'][] = array(
				'store_id' => $result['store_id'],
				'name'     => $result['name'],
				'url'      => $result['url'],
				'edit'     => $this->url->link('setting/store/edit', 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $result['store_id'], true)
			);
		}

		$session_error = '';

		if (isset($this->session->data['error_warning'])) {
			$session_error = (string)$this->session->data['error_warning'];

			unset($this->session->data['error_warning']);
		}

		if (isset($this->error['warning'])) {
			$data['error_warning'] = $this->error['warning'];
		} elseif ($session_error !== '') {
			$data['error_warning'] = $session_error;
		} else {
			$data['error_warning'] = '';
		}

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		if (isset($this->request->post['selected'])) {
			$data['selected'] = (array)$this->request->post['selected'];
		} else {
			$data['selected'] = array();
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('setting/store_list', $data));
	}

	/**
	 * Auto-applies the active theme's page scheme after a store save.
	 */
	private function applyThemeSchemeForStore(string $code, int $store_id, bool $activation, bool $updated = false): void {
		$this->load->model('design/theme_scheme');

		$report = $this->model_design_theme_scheme->applyForTheme($code, $store_id, $activation, $updated);

		if (($report['status'] ?? '') === 'applied') {
			$flash = (string)$this->model_design_theme_scheme->autoApplyFlash($report);

			if ($flash !== '') {
				$this->session->data['success'] = trim((string)($this->session->data['success'] ?? '') . ' ' . $flash);
			}
		} elseif (in_array($report['status'] ?? '', array('error', 'invalid'), true)) {
			$this->session->data['error_warning'] = (string)$this->model_design_theme_scheme->autoApplyError($report);
		}
	}

	/**
	 * Store form mirrors setting/setting (the default-store form, the reference).
	 *
	 * Additional stores persist the same per-store config_* keys via
	 * ModelSettingSetting::updateSetting($code, $data, $store_id); on Add the
	 * fields fall back to the default store values so a new store starts as a
	 * copy of the reference instead of an empty divergent form.
	 */
	protected function getForm() {
		$data['text_form'] = !isset($this->request->get['store_id']) ? $this->language->get('text_add') : $this->language->get('text_edit');
		$data['text_form_subtitle'] = !isset($this->request->get['store_id'])
		    ? $this->language->get('text_add_store_subtitle')
		    : $this->language->get('text_edit_store_subtitle');

		if (isset($this->error['warning'])) {
			$data['error_warning'] = $this->error['warning'];
		} else {
			$data['error_warning'] = '';
		}

		if (isset($this->error['url'])) {
			$data['error_url'] = $this->error['url'];
		} else {
			$data['error_url'] = '';
		}

		if (isset($this->error['meta_title'])) {
			$data['error_meta_title'] = $this->error['meta_title'];
		} else {
			$data['error_meta_title'] = array();
		}

		if (isset($this->error['name'])) {
			$data['error_name'] = $this->error['name'];
		} else {
			$data['error_name'] = array();
		}

		if (isset($this->error['owner'])) {
			$data['error_owner'] = $this->error['owner'];
		} else {
			$data['error_owner'] = array();
		}

		if (isset($this->error['address'])) {
			$data['error_address'] = $this->error['address'];
		} else {
			$data['error_address'] = array();
		}

		if (isset($this->error['email'])) {
			$data['error_email'] = $this->error['email'];
		} else {
			$data['error_email'] = '';
		}

		if (isset($this->error['telephone'])) {
			$data['error_telephone'] = $this->error['telephone'];
		} else {
			$data['error_telephone'] = '';
		}

		if (isset($this->error['country'])) {
			$data['error_country'] = $this->error['country'];
		} else {
			$data['error_country'] = '';
		}

		if (isset($this->error['zone'])) {
			$data['error_zone'] = $this->error['zone'];
		} else {
			$data['error_zone'] = '';
		}

		if (isset($this->error['customer_group_display'])) {
			$data['error_customer_group_display'] = $this->error['customer_group_display'];
		} else {
			$data['error_customer_group_display'] = '';
		}

		if (isset($this->error['login_attempts'])) {
			$data['error_login_attempts'] = $this->error['login_attempts'];
		} else {
			$data['error_login_attempts'] = '';
		}

		if (isset($this->error['voucher_min'])) {
			$data['error_voucher_min'] = $this->error['voucher_min'];
		} else {
			$data['error_voucher_min'] = '';
		}

		if (isset($this->error['voucher_max'])) {
			$data['error_voucher_max'] = $this->error['voucher_max'];
		} else {
			$data['error_voucher_max'] = '';
		}

		if (isset($this->error['processing_status'])) {
			$data['error_processing_status'] = $this->error['processing_status'];
		} else {
			$data['error_processing_status'] = '';
		}

		if (isset($this->error['complete_status'])) {
			$data['error_complete_status'] = $this->error['complete_status'];
		} else {
			$data['error_complete_status'] = '';
		}

		if (isset($this->error['log'])) {
			$data['error_log'] = $this->error['log'];
		} else {
			$data['error_log'] = '';
		}

		if (isset($this->error['limit_admin'])) {
			$data['error_limit_admin'] = $this->error['limit_admin'];
		} else {
			$data['error_limit_admin'] = '';
		}

		if (isset($this->error['encryption'])) {
			$data['error_encryption'] = $this->error['encryption'];
		} else {
			$data['error_encryption'] = '';
		}

		if (isset($this->error['stock_reserve_minutes'])) {
			$data['error_stock_reserve_minutes'] = $this->error['stock_reserve_minutes'];
		} else {
			$data['error_stock_reserve_minutes'] = '';
		}

		if (isset($this->error['stock_reserve_stale_days'])) {
			$data['error_stock_reserve_stale_days'] = $this->error['stock_reserve_stale_days'];
		} else {
			$data['error_stock_reserve_stale_days'] = '';
		}

		if (isset($this->error['invoice_language'])) {
			$data['error_invoice_language'] = $this->error['invoice_language'];
		} else {
			$data['error_invoice_language'] = '';
		}

		if (isset($this->error['invoice_valid_days'])) {
			$data['error_invoice_valid_days'] = $this->error['invoice_valid_days'];
		} else {
			$data['error_invoice_valid_days'] = '';
		}

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		if (!isset($this->request->get['store_id'])) {
			$data['action'] = $this->url->link('setting/store/add', 'user_token=' . $this->session->data['user_token'], true);
		} else {
			$data['action'] = $this->url->link('setting/store/edit', 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $this->request->get['store_id'], true);
		}

		$data['cancel'] = $this->url->link('setting/store', 'user_token=' . $this->session->data['user_token'], true);

		$data['user_token'] = $this->session->data['user_token'];

		$store_info = array();

		if (isset($this->request->get['store_id']) && ($this->request->server['REQUEST_METHOD'] != 'POST')) {
			$this->load->model('setting/setting');

			$store_info = $this->model_setting_setting->getSetting('config', $this->request->get['store_id']);

			$this->load->model('setting/store');

			$store_data = $this->model_setting_store->getStore($this->request->get['store_id']);

			if ($store_data) {
				$store_info['config_url'] = $store_data['url'];
				$store_info['config_ssl'] = $store_data['ssl'];

				if (!isset($store_info['config_name']) || $store_info['config_name'] === '') {
					$store_info['config_name'] = $store_data['name'];
				}
			}
		}

		if (isset($this->request->post['config_url'])) {
			$data['config_url'] = $this->request->post['config_url'];
		} elseif (isset($store_info['config_url'])) {
			$data['config_url'] = $store_info['config_url'];
		} else {
			$data['config_url'] = '';
		}

		if (isset($this->request->post['config_ssl'])) {
			$data['config_ssl'] = $this->request->post['config_ssl'];
		} elseif (isset($store_info['config_ssl'])) {
			$data['config_ssl'] = $store_info['config_ssl'];
		} else {
			$data['config_ssl'] = '';
		}

		if (isset($this->request->post['config_meta_title_i18n'])) {
			$data['config_meta_title_i18n'] = $this->request->post['config_meta_title_i18n'];
		} elseif (isset($store_info['config_meta_title_i18n'])) {
			$data['config_meta_title_i18n'] = $store_info['config_meta_title_i18n'];
		} elseif ($this->config->get('config_meta_title_i18n')) {
			$data['config_meta_title_i18n'] = $this->config->get('config_meta_title_i18n');
		} else {
			$data['config_meta_title_i18n'] = array();
		}

		if (isset($this->request->post['config_meta_description_i18n'])) {
			$data['config_meta_description_i18n'] = $this->request->post['config_meta_description_i18n'];
		} elseif (isset($store_info['config_meta_description_i18n'])) {
			$data['config_meta_description_i18n'] = $store_info['config_meta_description_i18n'];
		} elseif ($this->config->get('config_meta_description_i18n')) {
			$data['config_meta_description_i18n'] = $this->config->get('config_meta_description_i18n');
		} else {
			$data['config_meta_description_i18n'] = array();
		}

		if (isset($this->request->post['config_meta_keyword_i18n'])) {
			$data['config_meta_keyword_i18n'] = $this->request->post['config_meta_keyword_i18n'];
		} elseif (isset($store_info['config_meta_keyword_i18n'])) {
			$data['config_meta_keyword_i18n'] = $store_info['config_meta_keyword_i18n'];
		} elseif ($this->config->get('config_meta_keyword_i18n')) {
			$data['config_meta_keyword_i18n'] = $this->config->get('config_meta_keyword_i18n');
		} else {
			$data['config_meta_keyword_i18n'] = array();
		}

		if (isset($this->request->post['config_meta_title'])) {
			$data['config_meta_title'] = $this->request->post['config_meta_title'];
		} elseif (isset($store_info['config_meta_title'])) {
			$data['config_meta_title'] = $store_info['config_meta_title'];
		} else {
			$data['config_meta_title'] = $this->config->get('config_meta_title');
		}

		if (isset($this->request->post['config_meta_description'])) {
			$data['config_meta_description'] = $this->request->post['config_meta_description'];
		} elseif (isset($store_info['config_meta_description'])) {
			$data['config_meta_description'] = $store_info['config_meta_description'];
		} else {
			$data['config_meta_description'] = $this->config->get('config_meta_description');
		}

		if (isset($this->request->post['config_meta_keyword'])) {
			$data['config_meta_keyword'] = $this->request->post['config_meta_keyword'];
		} elseif (isset($store_info['config_meta_keyword'])) {
			$data['config_meta_keyword'] = $store_info['config_meta_keyword'];
		} else {
			$data['config_meta_keyword'] = $this->config->get('config_meta_keyword');
		}

		if (isset($this->request->post['config_theme'])) {
			$data['config_theme'] = $this->request->post['config_theme'];
		} elseif (isset($store_info['config_theme'])) {
			$data['config_theme'] = $store_info['config_theme'];
		} else {
			$data['config_theme'] = $this->config->get('config_theme');
		}

		if (isset($this->request->post['config_theme_scheme_auto'])) {
			$data['config_theme_scheme_auto'] = ((string)$this->request->post['config_theme_scheme_auto'] === '0') ? 0 : 1;
		} elseif (isset($store_info['config_theme_scheme_auto'])) {
			$data['config_theme_scheme_auto'] = ((string)$store_info['config_theme_scheme_auto'] === '0') ? 0 : 1;
		} elseif ($this->config->get('config_theme_scheme_auto') !== null && $this->config->get('config_theme_scheme_auto') !== '') {
			$data['config_theme_scheme_auto'] = ((string)$this->config->get('config_theme_scheme_auto') === '0') ? 0 : 1;
		} else {
			$data['config_theme_scheme_auto'] = 1;
		}

		$data['themes'] = array();

		$this->load->model('setting/extension');

		$extensions = $this->model_setting_extension->getInstalled('theme');

		$theme_store_id = isset($this->request->get['store_id']) ? (int)$this->request->get['store_id'] : 0;

		$data['config_theme_edit'] = '';

		foreach ($extensions as $code) {
			$this->load->language('extension/theme/' . $code, 'extension');

			$theme_edit = '';

			if ($this->user->hasPermission('access', 'extension/theme/' . $code)) {
				$theme_edit = $this->url->link('extension/theme/' . $code, 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $theme_store_id, true);
			}

			$data['themes'][] = array(
				'text'  => $this->language->get('extension')->get('heading_title'),
				'value' => $code,
				'edit'  => $theme_edit
			);

			if ((string)$code === (string)$data['config_theme'] && $theme_edit !== '') {
				$data['config_theme_edit'] = $theme_edit;
			}
		}

		if (isset($this->request->post['config_layout_id'])) {
			$data['config_layout_id'] = $this->request->post['config_layout_id'];
		} elseif (isset($store_info['config_layout_id'])) {
			$data['config_layout_id'] = $store_info['config_layout_id'];
		} else {
			$data['config_layout_id'] = $this->config->get('config_layout_id');
		}

		$this->load->model('design/layout');

		$data['layouts'] = $this->model_design_layout->getLayoutsForStore($theme_store_id, (int)$data['config_layout_id'], (string)$data['config_theme']);

		$data['layout_options'] = array();

		foreach ($extensions as $code) {
			$code = (string)$code;

			$data['layout_options'][$code] = $code === (string)$data['config_theme']
				? $data['layouts']
				: $this->model_design_layout->getLayoutsForStore($theme_store_id, (int)$data['config_layout_id'], $code);
		}

		$data['layout_options_json'] = json_encode($data['layout_options'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
		$data['layout_shared_label_json'] = json_encode((string)$this->language->get('text_layout_shared'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);

		if (isset($this->request->post['config_name_i18n'])) {
			$data['config_name_i18n'] = $this->request->post['config_name_i18n'];
		} elseif (isset($store_info['config_name_i18n'])) {
			$data['config_name_i18n'] = $store_info['config_name_i18n'];
		} elseif ($this->config->get('config_name_i18n')) {
			$data['config_name_i18n'] = $this->config->get('config_name_i18n');
		} else {
			$data['config_name_i18n'] = array();
		}

		if (isset($this->request->post['config_owner_i18n'])) {
			$data['config_owner_i18n'] = $this->request->post['config_owner_i18n'];
		} elseif (isset($store_info['config_owner_i18n'])) {
			$data['config_owner_i18n'] = $store_info['config_owner_i18n'];
		} elseif ($this->config->get('config_owner_i18n')) {
			$data['config_owner_i18n'] = $this->config->get('config_owner_i18n');
		} else {
			$data['config_owner_i18n'] = array();
		}

		if (isset($this->request->post['config_address_i18n'])) {
			$data['config_address_i18n'] = $this->request->post['config_address_i18n'];
		} elseif (isset($store_info['config_address_i18n'])) {
			$data['config_address_i18n'] = $store_info['config_address_i18n'];
		} elseif ($this->config->get('config_address_i18n')) {
			$data['config_address_i18n'] = $this->config->get('config_address_i18n');
		} else {
			$data['config_address_i18n'] = array();
		}

		if (isset($this->request->post['config_name'])) {
			$data['config_name'] = $this->request->post['config_name'];
		} elseif (isset($store_info['config_name'])) {
			$data['config_name'] = $store_info['config_name'];
		} else {
			$data['config_name'] = $this->config->get('config_name');
		}

		if (isset($this->request->post['config_owner'])) {
			$data['config_owner'] = $this->request->post['config_owner'];
		} elseif (isset($store_info['config_owner'])) {
			$data['config_owner'] = $store_info['config_owner'];
		} else {
			$data['config_owner'] = $this->config->get('config_owner');
		}

		if (isset($this->request->post['config_address'])) {
			$data['config_address'] = $this->request->post['config_address'];
		} elseif (isset($store_info['config_address'])) {
			$data['config_address'] = $store_info['config_address'];
		} else {
			$data['config_address'] = $this->config->get('config_address');
		}

		if (isset($this->request->post['config_geocode'])) {
			$data['config_geocode'] = $this->request->post['config_geocode'];
		} elseif (isset($store_info['config_geocode'])) {
			$data['config_geocode'] = $store_info['config_geocode'];
		} else {
			$data['config_geocode'] = $this->config->get('config_geocode');
		}

		if (isset($this->request->post['config_email'])) {
			$data['config_email'] = $this->request->post['config_email'];
		} elseif (isset($store_info['config_email'])) {
			$data['config_email'] = $store_info['config_email'];
		} else {
			$data['config_email'] = $this->config->get('config_email');
		}

		if (isset($this->request->post['config_telephone'])) {
			$data['config_telephone'] = $this->request->post['config_telephone'];
		} elseif (isset($store_info['config_telephone'])) {
			$data['config_telephone'] = $store_info['config_telephone'];
		} else {
			$data['config_telephone'] = $this->config->get('config_telephone');
		}

		if (isset($this->request->post['config_fax'])) {
			$data['config_fax'] = $this->request->post['config_fax'];
		} elseif (isset($store_info['config_fax'])) {
			$data['config_fax'] = $store_info['config_fax'];
		} else {
			$data['config_fax'] = $this->config->get('config_fax');
		}

		if (isset($this->request->post['config_contact_form_status'])) {
			$data['config_contact_form_status'] = (int)$this->request->post['config_contact_form_status'];
		} elseif (isset($store_info['config_contact_form_status'])) {
			$data['config_contact_form_status'] = (int)$store_info['config_contact_form_status'];
		} elseif ($this->config->has('config_contact_form_status')) {
			$data['config_contact_form_status'] = (int)$this->config->get('config_contact_form_status');
		} else {
			$data['config_contact_form_status'] = 0;
		}

		$this->load->model('tool/image');

		if (isset($this->request->post['config_images']) && is_array($this->request->post['config_images'])) {
			$config_images = $this->normalizeConfigImages($this->request->post['config_images']);
		} elseif (isset($store_info['config_images']) && is_array($store_info['config_images'])) {
			$config_images = $this->normalizeConfigImages($store_info['config_images']);
		} else {
			$config_images = $this->normalizeConfigImages((array)$this->config->get('config_images'));
		}

		if (!$config_images) {
			$fallback_image = '';

			if (isset($this->request->post['config_image']) && $this->request->post['config_image']) {
				$fallback_image = $this->request->post['config_image'];
			} elseif (isset($store_info['config_image']) && $store_info['config_image']) {
				$fallback_image = $store_info['config_image'];
			} elseif ($this->config->get('config_image')) {
				$fallback_image = $this->config->get('config_image');
			}

			if ($fallback_image) {
				$config_images[] = $fallback_image;
			}
		}

		$data['config_images'] = array_pad(array_slice($config_images, 0, 5), 5, '');
		$data['config_image'] = $data['config_images'][0];

		$data['placeholder'] = $this->model_tool_image->resize('no_image.png', 100, 100);
		$data['config_images_thumb'] = array();

		foreach ($data['config_images'] as $config_image) {
			if ($config_image && is_file(DIR_IMAGE . $config_image)) {
				$data['config_images_thumb'][] = $this->model_tool_image->resize($config_image, 100, 100);
			} else {
				$data['config_images_thumb'][] = $data['placeholder'];
			}
		}

		$data['thumb'] = $data['config_images_thumb'][0];

		if (isset($this->request->post['config_open_i18n'])) {
			$data['config_open_i18n'] = $this->request->post['config_open_i18n'];
		} elseif (isset($store_info['config_open_i18n'])) {
			$data['config_open_i18n'] = $store_info['config_open_i18n'];
		} elseif ($this->config->get('config_open_i18n')) {
			$data['config_open_i18n'] = $this->config->get('config_open_i18n');
		} else {
			$data['config_open_i18n'] = array();
		}

		if (isset($this->request->post['config_comment_i18n'])) {
			$data['config_comment_i18n'] = $this->request->post['config_comment_i18n'];
		} elseif (isset($store_info['config_comment_i18n'])) {
			$data['config_comment_i18n'] = $store_info['config_comment_i18n'];
		} elseif ($this->config->get('config_comment_i18n')) {
			$data['config_comment_i18n'] = $this->config->get('config_comment_i18n');
		} else {
			$data['config_comment_i18n'] = array();
		}

		if (isset($this->request->post['config_open'])) {
			$data['config_open'] = $this->request->post['config_open'];
		} elseif (isset($store_info['config_open'])) {
			$data['config_open'] = $store_info['config_open'];
		} else {
			$data['config_open'] = $this->config->get('config_open');
		}

		if (isset($this->request->post['config_comment'])) {
			$data['config_comment'] = $this->request->post['config_comment'];
		} elseif (isset($store_info['config_comment'])) {
			$data['config_comment'] = $store_info['config_comment'];
		} else {
			$data['config_comment'] = $this->config->get('config_comment');
		}

		if (isset($this->request->post['config_country_id'])) {
			$data['config_country_id'] = $this->request->post['config_country_id'];
		} elseif (isset($store_info['config_country_id'])) {
			$data['config_country_id'] = $store_info['config_country_id'];
		} else {
			$data['config_country_id'] = $this->config->get('config_country_id');
		}

		$this->load->model('localisation/country');

		$data['countries'] = $this->model_localisation_country->getCountries();

		if (isset($this->request->post['config_zone_id'])) {
			$data['config_zone_id'] = (int)$this->request->post['config_zone_id'];
		} elseif (isset($store_info['config_zone_id'])) {
			$data['config_zone_id'] = (int)$store_info['config_zone_id'];
		} else {
			$data['config_zone_id'] = (int)$this->config->get('config_zone_id');
		}

		if (isset($this->request->post['config_timezone'])) {
			$data['config_timezone'] = $this->request->post['config_timezone'];
		} elseif (isset($store_info['config_timezone'])) {
			$data['config_timezone'] = $store_info['config_timezone'];
		} elseif ($this->config->has('config_timezone')) {
			$data['config_timezone'] = $this->config->get('config_timezone');
		} else {
			$data['config_timezone'] = 'UTC';
		}

		$data['timezones'] = array();

		$timestamp = time();

		$timezones = timezone_identifiers_list();

		foreach ($timezones as $timezone) {
			date_default_timezone_set($timezone);
			$hour = ' (' . date('P', $timestamp) . ')';
			$data['timezones'][] = array(
				'text'  => $timezone . $hour,
				'value' => $timezone
			);
		}

		date_default_timezone_set($this->config->get('config_timezone') ? $this->config->get('config_timezone') : 'UTC');

		if (isset($this->request->post['config_language'])) {
			$data['config_language'] = $this->request->post['config_language'];
		} elseif (isset($store_info['config_language'])) {
			$data['config_language'] = $store_info['config_language'];
		} else {
			$data['config_language'] = $this->config->get('config_language');
		}

		$this->load->model('localisation/language');

		$data['languages'] = $this->model_localisation_language->getLanguages();

		if (isset($this->request->post['config_meta_title_from_name_i18n']) && is_array($this->request->post['config_meta_title_from_name_i18n'])) {
			$meta_title_from_name = $this->request->post['config_meta_title_from_name_i18n'];
		} elseif (isset($store_info['config_meta_title_from_name_i18n'])) {
			$meta_title_from_name = $store_info['config_meta_title_from_name_i18n'];
		} else {
			$meta_title_from_name = $this->config->get('config_meta_title_from_name_i18n');
		}

		if (!is_array($meta_title_from_name)) {
			$meta_title_from_name = array();
		}

		$data['config_meta_title_from_name_i18n'] = array();

		foreach ($data['languages'] as $language) {
			$language_id = (int)$language['language_id'];

			if (array_key_exists($language_id, $meta_title_from_name)) {
				$data['config_meta_title_from_name_i18n'][$language_id] = !empty($meta_title_from_name[$language_id]) ? 1 : 0;
			} else {
				$meta_title = isset($data['config_meta_title_i18n'][$language_id]) ? (string)$data['config_meta_title_i18n'][$language_id] : '';
				$name = isset($data['config_name_i18n'][$language_id]) ? (string)$data['config_name_i18n'][$language_id] : '';

				$data['config_meta_title_from_name_i18n'][$language_id] = ($meta_title === '' || $meta_title === $name) ? 1 : 0;
			}
		}

		// The form shows one "same as store name" switch for every language, so it
		// reads as on only when no language opted out (a mixed legacy state renders
		// as off and the form normalises every flag on save).
		$data['meta_title_from_name_all'] = $data['config_meta_title_from_name_i18n'] && !in_array(0, $data['config_meta_title_from_name_i18n'], true);

		if (isset($this->request->post['config_admin_language'])) {
			$data['config_admin_language'] = $this->request->post['config_admin_language'];
		} elseif (isset($store_info['config_admin_language'])) {
			$data['config_admin_language'] = $store_info['config_admin_language'];
		} else {
			$data['config_admin_language'] = $this->config->get('config_admin_language');
		}

		if (isset($this->request->post['config_currency'])) {
			$data['config_currency'] = $this->request->post['config_currency'];
		} elseif (isset($store_info['config_currency'])) {
			$data['config_currency'] = $store_info['config_currency'];
		} else {
			$data['config_currency'] = $this->config->get('config_currency');
		}

		if (isset($this->request->post['config_currency_auto'])) {
			$data['config_currency_auto'] = $this->request->post['config_currency_auto'];
		} elseif (isset($store_info['config_currency_auto'])) {
			$data['config_currency_auto'] = $store_info['config_currency_auto'];
		} else {
			$data['config_currency_auto'] = $this->config->get('config_currency_auto');
		}

		if (isset($this->request->post['config_currency_engine'])) {
			$data['config_currency_engine'] = $this->request->post['config_currency_engine'];
		} elseif (isset($store_info['config_currency_engine'])) {
			$data['config_currency_engine'] = $store_info['config_currency_engine'];
		} else {
			$data['config_currency_engine'] = $this->config->get('config_currency_engine');
		}

		$this->load->model('localisation/currency');

		$data['currencies'] = $this->model_localisation_currency->getCurrencies();

		$data['currency_engines'] = array();

		$extension_codes = $this->model_setting_extension->getInstalled('currency');

		foreach ($extension_codes as $extension_code) {
			if ($this->config->get('currency_' . $extension_code . '_status')) {
				$this->load->language('extension/currency/' . $extension_code, 'currency_engine');
				$data['currency_engines'][] = array(
					'text'  => $this->language->get('currency_engine')->get('heading_title'),
					'value' => $extension_code
				);
			}
		}

		if (isset($this->request->post['config_symbol_left_space'])) {
			$data['config_symbol_left_space'] = $this->request->post['config_symbol_left_space'];
		} elseif (isset($store_info['config_symbol_left_space'])) {
			$data['config_symbol_left_space'] = $store_info['config_symbol_left_space'];
		} else {
			$data['config_symbol_left_space'] = $this->config->get('config_symbol_left_space');
		}

		if (isset($this->request->post['config_symbol_right_space'])) {
			$data['config_symbol_right_space'] = $this->request->post['config_symbol_right_space'];
		} elseif (isset($store_info['config_symbol_right_space'])) {
			$data['config_symbol_right_space'] = $store_info['config_symbol_right_space'];
		} else {
			$data['config_symbol_right_space'] = $this->config->get('config_symbol_right_space');
		}

		if (isset($this->request->post['config_length_class_id'])) {
			$data['config_length_class_id'] = $this->request->post['config_length_class_id'];
		} elseif (isset($store_info['config_length_class_id'])) {
			$data['config_length_class_id'] = $store_info['config_length_class_id'];
		} else {
			$data['config_length_class_id'] = $this->config->get('config_length_class_id');
		}

		$this->load->model('localisation/length_class');

		$data['length_classes'] = $this->model_localisation_length_class->getLengthClasses();

		if (isset($this->request->post['config_weight_class_id'])) {
			$data['config_weight_class_id'] = $this->request->post['config_weight_class_id'];
		} elseif (isset($store_info['config_weight_class_id'])) {
			$data['config_weight_class_id'] = $store_info['config_weight_class_id'];
		} else {
			$data['config_weight_class_id'] = $this->config->get('config_weight_class_id');
		}

		$this->load->model('localisation/weight_class');

		$data['weight_classes'] = $this->model_localisation_weight_class->getWeightClasses();

		if (isset($this->request->post['config_limit_admin'])) {
			$data['config_limit_admin'] = $this->request->post['config_limit_admin'];
		} elseif (isset($store_info['config_limit_admin'])) {
			$data['config_limit_admin'] = $store_info['config_limit_admin'];
		} else {
			$data['config_limit_admin'] = $this->config->get('config_limit_admin');
		}

		if (isset($this->request->post['config_product_count'])) {
			$data['config_product_count'] = $this->request->post['config_product_count'];
		} elseif (isset($store_info['config_product_count'])) {
			$data['config_product_count'] = $store_info['config_product_count'];
		} else {
			$data['config_product_count'] = $this->config->get('config_product_count');
		}

		if (isset($this->request->post['config_review_status'])) {
			$data['config_review_status'] = $this->request->post['config_review_status'];
		} elseif (isset($store_info['config_review_status'])) {
			$data['config_review_status'] = $store_info['config_review_status'];
		} else {
			$data['config_review_status'] = $this->config->get('config_review_status');
		}

		if (isset($this->request->post['config_review_guest'])) {
			$data['config_review_guest'] = $this->request->post['config_review_guest'];
		} elseif (isset($store_info['config_review_guest'])) {
			$data['config_review_guest'] = $store_info['config_review_guest'];
		} else {
			$data['config_review_guest'] = $this->config->get('config_review_guest');
		}

		// Wishlist/compare are on by default: a store that predates the
		// 20261216 migration has no row yet, and the form must not show "off".
		if (isset($this->request->post['config_wishlist_status'])) {
			$data['config_wishlist_status'] = $this->request->post['config_wishlist_status'];
		} elseif (isset($store_info['config_wishlist_status'])) {
			$data['config_wishlist_status'] = $store_info['config_wishlist_status'];
		} else {
			$wishlist_status = $this->config->get('config_wishlist_status');

			$data['config_wishlist_status'] = $wishlist_status === null ? 1 : $wishlist_status;
		}

		if (isset($this->request->post['config_compare_status'])) {
			$data['config_compare_status'] = $this->request->post['config_compare_status'];
		} elseif (isset($store_info['config_compare_status'])) {
			$data['config_compare_status'] = $store_info['config_compare_status'];
		} else {
			$compare_status = $this->config->get('config_compare_status');

			$data['config_compare_status'] = $compare_status === null ? 1 : $compare_status;
		}

		// The brands list page is on by default for the same reason: a store
		// that predates the 20261217 migration has no row yet.
		if (isset($this->request->post['config_manufacturer_status'])) {
			$data['config_manufacturer_status'] = $this->request->post['config_manufacturer_status'];
		} elseif (isset($store_info['config_manufacturer_status'])) {
			$data['config_manufacturer_status'] = $store_info['config_manufacturer_status'];
		} else {
			$manufacturer_status = $this->config->get('config_manufacturer_status');

			$data['config_manufacturer_status'] = $manufacturer_status === null ? 1 : $manufacturer_status;
		}

		if (isset($this->request->post['config_voucher_min'])) {
			$data['config_voucher_min'] = $this->request->post['config_voucher_min'];
		} elseif (isset($store_info['config_voucher_min'])) {
			$data['config_voucher_min'] = $store_info['config_voucher_min'];
		} else {
			$data['config_voucher_min'] = $this->config->get('config_voucher_min');
		}

		if (isset($this->request->post['config_voucher_max'])) {
			$data['config_voucher_max'] = $this->request->post['config_voucher_max'];
		} elseif (isset($store_info['config_voucher_max'])) {
			$data['config_voucher_max'] = $store_info['config_voucher_max'];
		} else {
			$data['config_voucher_max'] = $this->config->get('config_voucher_max');
		}

		if (isset($this->request->post['config_tax'])) {
			$data['config_tax'] = $this->request->post['config_tax'];
		} elseif (isset($store_info['config_tax'])) {
			$data['config_tax'] = $store_info['config_tax'];
		} else {
			$data['config_tax'] = $this->config->get('config_tax');
		}

		if (isset($this->request->post['config_tax_default'])) {
			$data['config_tax_default'] = $this->request->post['config_tax_default'];
		} elseif (isset($store_info['config_tax_default'])) {
			$data['config_tax_default'] = $store_info['config_tax_default'];
		} else {
			$data['config_tax_default'] = $this->config->get('config_tax_default');
		}

		if (isset($this->request->post['config_tax_customer'])) {
			$data['config_tax_customer'] = $this->request->post['config_tax_customer'];
		} elseif (isset($store_info['config_tax_customer'])) {
			$data['config_tax_customer'] = $store_info['config_tax_customer'];
		} else {
			$data['config_tax_customer'] = $this->config->get('config_tax_customer');
		}

		if (isset($this->request->post['config_customer_activity'])) {
			$data['config_customer_activity'] = $this->request->post['config_customer_activity'];
		} elseif (isset($store_info['config_customer_activity'])) {
			$data['config_customer_activity'] = $store_info['config_customer_activity'];
		} else {
			$data['config_customer_activity'] = $this->config->get('config_customer_activity');
		}

		if (isset($this->request->post['config_customer_search'])) {
			$data['config_customer_search'] = $this->request->post['config_customer_search'];
		} elseif (isset($store_info['config_customer_search'])) {
			$data['config_customer_search'] = $store_info['config_customer_search'];
		} else {
			$data['config_customer_search'] = $this->config->get('config_customer_search');
		}

		if (isset($this->request->post['config_customer_group_id'])) {
			$data['config_customer_group_id'] = $this->request->post['config_customer_group_id'];
		} elseif (isset($store_info['config_customer_group_id'])) {
			$data['config_customer_group_id'] = $store_info['config_customer_group_id'];
		} else {
			$data['config_customer_group_id'] = $this->config->get('config_customer_group_id');
		}

		$this->load->model('customer/customer_group');

		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		if (isset($this->request->post['config_customer_group_display'])) {
			$data['config_customer_group_display'] = $this->request->post['config_customer_group_display'];
		} elseif (isset($store_info['config_customer_group_display'])) {
			$data['config_customer_group_display'] = $store_info['config_customer_group_display'];
		} elseif ($this->config->get('config_customer_group_display')) {
			$data['config_customer_group_display'] = $this->config->get('config_customer_group_display');
		} else {
			$data['config_customer_group_display'] = array();
		}

		if (isset($this->request->post['config_customer_price'])) {
			$data['config_customer_price'] = $this->request->post['config_customer_price'];
		} elseif (isset($store_info['config_customer_price'])) {
			$data['config_customer_price'] = $store_info['config_customer_price'];
		} else {
			$data['config_customer_price'] = $this->config->get('config_customer_price');
		}

		if (isset($this->request->post['config_login_attempts'])) {
			$data['config_login_attempts'] = $this->request->post['config_login_attempts'];
		} elseif (isset($store_info['config_login_attempts'])) {
			$data['config_login_attempts'] = $store_info['config_login_attempts'];
		} elseif ($this->config->has('config_login_attempts')) {
			$data['config_login_attempts'] = $this->config->get('config_login_attempts');
		} else {
			$data['config_login_attempts'] = 5;
		}

		if (isset($this->request->post['config_account_id'])) {
			$data['config_account_id'] = $this->request->post['config_account_id'];
		} elseif (isset($store_info['config_account_id'])) {
			$data['config_account_id'] = $store_info['config_account_id'];
		} else {
			$data['config_account_id'] = $this->config->get('config_account_id');
		}

		if (isset($this->request->post['config_account_download_status'])) {
			$data['config_account_download_status'] = (int)$this->request->post['config_account_download_status'];
		} elseif (isset($store_info['config_account_download_status'])) {
			$data['config_account_download_status'] = (int)$store_info['config_account_download_status'];
		} elseif ($this->config->has('config_account_download_status')) {
			$data['config_account_download_status'] = (int)$this->config->get('config_account_download_status');
		} else {
			$data['config_account_download_status'] = 0;
		}

		$this->load->model('catalog/information');

		$data['informations'] = $this->model_catalog_information->getInformations();

		if (isset($this->request->post['config_cart_weight'])) {
			$data['config_cart_weight'] = $this->request->post['config_cart_weight'];
		} elseif (isset($store_info['config_cart_weight'])) {
			$data['config_cart_weight'] = $store_info['config_cart_weight'];
		} else {
			$data['config_cart_weight'] = $this->config->get('config_cart_weight');
		}

		if (isset($this->request->post['config_checkout_guest'])) {
			$data['config_checkout_guest'] = $this->request->post['config_checkout_guest'];
		} elseif (isset($store_info['config_checkout_guest'])) {
			$data['config_checkout_guest'] = $store_info['config_checkout_guest'];
		} else {
			$data['config_checkout_guest'] = $this->config->get('config_checkout_guest');
		}

		if (isset($this->request->post['config_checkout_id'])) {
			$data['config_checkout_id'] = $this->request->post['config_checkout_id'];
		} elseif (isset($store_info['config_checkout_id'])) {
			$data['config_checkout_id'] = $store_info['config_checkout_id'];
		} else {
			$data['config_checkout_id'] = $this->config->get('config_checkout_id');
		}

		if (isset($this->request->post['config_order_status_id'])) {
			$data['config_order_status_id'] = $this->request->post['config_order_status_id'];
		} elseif (isset($store_info['config_order_status_id'])) {
			$data['config_order_status_id'] = $store_info['config_order_status_id'];
		} else {
			$data['config_order_status_id'] = $this->config->get('config_order_status_id');
		}

		if (isset($this->request->post['config_processing_status'])) {
			$data['config_processing_status'] = $this->request->post['config_processing_status'];
		} elseif (isset($store_info['config_processing_status'])) {
			$data['config_processing_status'] = $store_info['config_processing_status'];
		} elseif ($this->config->get('config_processing_status')) {
			$data['config_processing_status'] = $this->config->get('config_processing_status');
		} else {
			$data['config_processing_status'] = array();
		}

		if (isset($this->request->post['config_complete_status'])) {
			$data['config_complete_status'] = $this->request->post['config_complete_status'];
		} elseif (isset($store_info['config_complete_status'])) {
			$data['config_complete_status'] = $store_info['config_complete_status'];
		} elseif ($this->config->get('config_complete_status')) {
			$data['config_complete_status'] = $this->config->get('config_complete_status');
		} else {
			$data['config_complete_status'] = array();
		}

		if (isset($this->request->post['config_fraud_status_id'])) {
			$data['config_fraud_status_id'] = $this->request->post['config_fraud_status_id'];
		} elseif (isset($store_info['config_fraud_status_id'])) {
			$data['config_fraud_status_id'] = $store_info['config_fraud_status_id'];
		} else {
			$data['config_fraud_status_id'] = $this->config->get('config_fraud_status_id');
		}

		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		if (isset($this->request->post['config_stock_display'])) {
			$data['config_stock_display'] = $this->request->post['config_stock_display'];
		} elseif (isset($store_info['config_stock_display'])) {
			$data['config_stock_display'] = $store_info['config_stock_display'];
		} else {
			$data['config_stock_display'] = $this->config->get('config_stock_display');
		}

		if (isset($this->request->post['config_stock_warning'])) {
			$data['config_stock_warning'] = $this->request->post['config_stock_warning'];
		} elseif (isset($store_info['config_stock_warning'])) {
			$data['config_stock_warning'] = $store_info['config_stock_warning'];
		} else {
			$data['config_stock_warning'] = $this->config->get('config_stock_warning');
		}

		if (isset($this->request->post['config_stock_checkout'])) {
			$data['config_stock_checkout'] = $this->request->post['config_stock_checkout'];
		} elseif (isset($store_info['config_stock_checkout'])) {
			$data['config_stock_checkout'] = $store_info['config_stock_checkout'];
		} else {
			$data['config_stock_checkout'] = $this->config->get('config_stock_checkout');
		}

		if (isset($this->request->post['config_stock_reserve_enabled'])) {
			$data['config_stock_reserve_enabled'] = $this->request->post['config_stock_reserve_enabled'];
		} elseif (isset($store_info['config_stock_reserve_enabled'])) {
			$data['config_stock_reserve_enabled'] = (int)$store_info['config_stock_reserve_enabled'];
		} elseif ($this->config->has('config_stock_reserve_enabled')) {
			$data['config_stock_reserve_enabled'] = (int)$this->config->get('config_stock_reserve_enabled');
		} else {
			$data['config_stock_reserve_enabled'] = 0;
		}

		if (isset($this->request->post['config_stock_reserve_minutes'])) {
			$data['config_stock_reserve_minutes'] = $this->request->post['config_stock_reserve_minutes'];
		} elseif (isset($store_info['config_stock_reserve_minutes'])) {
			$data['config_stock_reserve_minutes'] = (int)$store_info['config_stock_reserve_minutes'];
		} elseif ($this->config->has('config_stock_reserve_minutes')) {
			$data['config_stock_reserve_minutes'] = (int)$this->config->get('config_stock_reserve_minutes');
		} else {
			$data['config_stock_reserve_minutes'] = 30;
		}

		if (isset($this->request->post['config_stock_reserve_stale_days'])) {
			$data['config_stock_reserve_stale_days'] = $this->request->post['config_stock_reserve_stale_days'];
		} elseif (isset($store_info['config_stock_reserve_stale_days'])) {
			$data['config_stock_reserve_stale_days'] = (int)$store_info['config_stock_reserve_stale_days'];
		} elseif ($this->config->has('config_stock_reserve_stale_days')) {
			$data['config_stock_reserve_stale_days'] = (int)$this->config->get('config_stock_reserve_stale_days');
		} else {
			$data['config_stock_reserve_stale_days'] = 14;
		}

		foreach (array('config_warehouse_enabled', 'config_warehouse_split_allowed', 'config_warehouse_stock_display', 'config_warehouse_show_pickup', 'config_warehouse_estimate_enabled', 'config_warehouse_dropship_checkout') as $key) {
			if (isset($this->request->post[$key])) {
				$data[$key] = $this->request->post[$key];
			} elseif (isset($store_info[$key])) {
				$data[$key] = (int)$store_info[$key];
			} elseif ($this->config->has($key)) {
				$data[$key] = (int)$this->config->get($key);
			} else {
				$data[$key] = 0;
			}
		}

		if (isset($this->request->post['config_affiliate_group_id'])) {
			$data['config_affiliate_group_id'] = $this->request->post['config_affiliate_group_id'];
		} elseif (isset($store_info['config_affiliate_group_id'])) {
			$data['config_affiliate_group_id'] = $store_info['config_affiliate_group_id'];
		} else {
			$data['config_affiliate_group_id'] = $this->config->get('config_affiliate_group_id');
		}

		if (isset($this->request->post['config_affiliate_status'])) {
			$data['config_affiliate_status'] = (int)$this->request->post['config_affiliate_status'];
		} elseif (isset($store_info['config_affiliate_status'])) {
			$data['config_affiliate_status'] = (int)$store_info['config_affiliate_status'];
		} elseif ($this->config->has('config_affiliate_status')) {
			$data['config_affiliate_status'] = (int)$this->config->get('config_affiliate_status');
		} else {
			$data['config_affiliate_status'] = 0;
		}

		if (isset($this->request->post['config_affiliate_approval'])) {
			$data['config_affiliate_approval'] = $this->request->post['config_affiliate_approval'];
		} elseif (isset($store_info['config_affiliate_approval'])) {
			$data['config_affiliate_approval'] = $store_info['config_affiliate_approval'];
		} elseif ($this->config->has('config_affiliate_approval')) {
			$data['config_affiliate_approval'] = $this->config->get('config_affiliate_approval');
		} else {
			$data['config_affiliate_approval'] = '';
		}

		if (isset($this->request->post['config_affiliate_auto'])) {
			$data['config_affiliate_auto'] = $this->request->post['config_affiliate_auto'];
		} elseif (isset($store_info['config_affiliate_auto'])) {
			$data['config_affiliate_auto'] = $store_info['config_affiliate_auto'];
		} elseif ($this->config->has('config_affiliate_auto')) {
			$data['config_affiliate_auto'] = $this->config->get('config_affiliate_auto');
		} else {
			$data['config_affiliate_auto'] = '';
		}

		if (isset($this->request->post['config_affiliate_commission'])) {
			$data['config_affiliate_commission'] = $this->request->post['config_affiliate_commission'];
		} elseif (isset($store_info['config_affiliate_commission'])) {
			$data['config_affiliate_commission'] = $store_info['config_affiliate_commission'];
		} elseif ($this->config->has('config_affiliate_commission')) {
			$data['config_affiliate_commission'] = $this->config->get('config_affiliate_commission');
		} else {
			$data['config_affiliate_commission'] = '5.00';
		}

		if (isset($this->request->post['config_affiliate_id'])) {
			$data['config_affiliate_id'] = $this->request->post['config_affiliate_id'];
		} elseif (isset($store_info['config_affiliate_id'])) {
			$data['config_affiliate_id'] = $store_info['config_affiliate_id'];
		} else {
			$data['config_affiliate_id'] = $this->config->get('config_affiliate_id');
		}

		if (isset($this->request->post['config_return_id'])) {
			$data['config_return_id'] = $this->request->post['config_return_id'];
		} elseif (isset($store_info['config_return_id'])) {
			$data['config_return_id'] = $store_info['config_return_id'];
		} else {
			$data['config_return_id'] = $this->config->get('config_return_id');
		}

		if (isset($this->request->post['config_return_status_id'])) {
			$data['config_return_status_id'] = $this->request->post['config_return_status_id'];
		} elseif (isset($store_info['config_return_status_id'])) {
			$data['config_return_status_id'] = $store_info['config_return_status_id'];
		} else {
			$data['config_return_status_id'] = $this->config->get('config_return_status_id');
		}

		// Account returns page toggle — on by default, so a store that
		// predates the 20261218 migration keeps the page until it is switched off.
		if (isset($this->request->post['config_account_return_status'])) {
			$data['config_account_return_status'] = (int)$this->request->post['config_account_return_status'];
		} elseif (isset($store_info['config_account_return_status'])) {
			$data['config_account_return_status'] = (int)$store_info['config_account_return_status'];
		} else {
			$account_return_status = $this->config->get('config_account_return_status');
			$data['config_account_return_status'] = $account_return_status === null ? 1 : (int)$account_return_status;
		}

		$this->load->model('localisation/return_status');

		$data['return_statuses'] = $this->model_localisation_return_status->getReturnStatuses();

		if (isset($this->request->post['config_captcha'])) {
			$data['config_captcha'] = $this->request->post['config_captcha'];
		} elseif (isset($store_info['config_captcha'])) {
			$data['config_captcha'] = $store_info['config_captcha'];
		} else {
			$data['config_captcha'] = $this->config->get('config_captcha');
		}

		$data['captchas'] = array();

		$extensions = $this->model_setting_extension->getInstalled('captcha');

		foreach ($extensions as $code) {
			$this->load->language('extension/captcha/' . $code, 'extension');

			if ($this->config->get('captcha_' . $code . '_status')) {
				$data['captchas'][] = array(
					'text'  => $this->language->get('extension')->get('heading_title'),
					'value' => $code
				);
			}
		}

		if (isset($this->request->post['config_captcha_page'])) {
			$data['config_captcha_page'] = $this->request->post['config_captcha_page'];
		} elseif (isset($store_info['config_captcha_page'])) {
			$data['config_captcha_page'] = $store_info['config_captcha_page'];
		} elseif ($this->config->has('config_captcha_page')) {
			$data['config_captcha_page'] = $this->config->get('config_captcha_page');
		} else {
			$data['config_captcha_page'] = array();
		}

		$data['captcha_pages'] = array();

		$data['captcha_pages'][] = array(
			'text'  => $this->language->get('text_register'),
			'value' => 'register'
		);

		$data['captcha_pages'][] = array(
			'text'  => $this->language->get('text_guest'),
			'value' => 'guest'
		);

		$data['captcha_pages'][] = array(
			'text'  => $this->language->get('text_review'),
			'value' => 'review'
		);

		$data['captcha_pages'][] = array(
			'text'  => $this->language->get('text_return'),
			'value' => 'return'
		);

		$data['captcha_pages'][] = array(
			'text'  => $this->language->get('text_contact'),
			'value' => 'contact'
		);

		if (isset($this->request->post['config_logo'])) {
			$data['config_logo'] = $this->request->post['config_logo'];
		} elseif (isset($store_info['config_logo'])) {
			$data['config_logo'] = $store_info['config_logo'];
		} else {
			$data['config_logo'] = $this->config->get('config_logo');
		}

		if (isset($this->request->post['config_logo']) && is_file(DIR_IMAGE . $this->request->post['config_logo'])) {
			$data['logo'] = $this->model_tool_image->resize($this->request->post['config_logo'], 100, 100);
		} elseif (isset($store_info['config_logo']) && is_file(DIR_IMAGE . $store_info['config_logo'])) {
			$data['logo'] = $this->model_tool_image->resize($store_info['config_logo'], 100, 100);
		} elseif ($this->config->get('config_logo') && is_file(DIR_IMAGE . $this->config->get('config_logo'))) {
			$data['logo'] = $this->model_tool_image->resize($this->config->get('config_logo'), 100, 100);
		} else {
			$data['logo'] = $this->model_tool_image->resize('no_image.png', 100, 100);
		}

		if (isset($this->request->post['config_icon'])) {
			$data['config_icon'] = $this->request->post['config_icon'];
		} elseif (isset($store_info['config_icon'])) {
			$data['config_icon'] = $store_info['config_icon'];
		} else {
			$data['config_icon'] = $this->config->get('config_icon');
		}

		if (isset($this->request->post['config_icon']) && is_file(DIR_IMAGE . $this->request->post['config_icon'])) {
			$data['icon'] = $this->model_tool_image->resize($this->request->post['config_icon'], 100, 100);
		} elseif (isset($store_info['config_icon']) && is_file(DIR_IMAGE . $store_info['config_icon'])) {
			$data['icon'] = $this->model_tool_image->resize($store_info['config_icon'], 100, 100);
		} elseif ($this->config->get('config_icon') && is_file(DIR_IMAGE . $this->config->get('config_icon'))) {
			$data['icon'] = $this->model_tool_image->resize($this->config->get('config_icon'), 100, 100);
		} else {
			$data['icon'] = $this->model_tool_image->resize('no_image.png', 100, 100);
		}

		if (isset($this->request->post['config_image_max_dimension'])) {
			$data['config_image_max_dimension'] = $this->request->post['config_image_max_dimension'];
		} elseif (isset($store_info['config_image_max_dimension'])) {
			$data['config_image_max_dimension'] = $store_info['config_image_max_dimension'];
		} elseif ($this->config->has('config_image_max_dimension')) {
			$data['config_image_max_dimension'] = $this->config->get('config_image_max_dimension');
		} else {
			$data['config_image_max_dimension'] = '';
		}

		$data['config_mail_engine'] = 'smtp';

		if (isset($this->request->post['config_mail_smtp_hostname'])) {
			$data['config_mail_smtp_hostname'] = $this->request->post['config_mail_smtp_hostname'];
		} elseif (isset($store_info['config_mail_smtp_hostname'])) {
			$data['config_mail_smtp_hostname'] = $store_info['config_mail_smtp_hostname'];
		} else {
			$data['config_mail_smtp_hostname'] = $this->config->get('config_mail_smtp_hostname');
		}

		if (isset($this->request->post['config_mail_smtp_username'])) {
			$data['config_mail_smtp_username'] = $this->request->post['config_mail_smtp_username'];
		} elseif (isset($store_info['config_mail_smtp_username'])) {
			$data['config_mail_smtp_username'] = $store_info['config_mail_smtp_username'];
		} else {
			$data['config_mail_smtp_username'] = $this->config->get('config_mail_smtp_username');
		}

		if (isset($this->request->post['config_mail_smtp_password'])) {
			$data['config_mail_smtp_password'] = $this->request->post['config_mail_smtp_password'];
		} elseif (isset($store_info['config_mail_smtp_password'])) {
			$data['config_mail_smtp_password'] = $store_info['config_mail_smtp_password'];
		} else {
			$data['config_mail_smtp_password'] = $this->config->get('config_mail_smtp_password');
		}

		if (isset($this->request->post['config_mail_smtp_port'])) {
			$data['config_mail_smtp_port'] = $this->request->post['config_mail_smtp_port'];
		} elseif (isset($store_info['config_mail_smtp_port'])) {
			$data['config_mail_smtp_port'] = $store_info['config_mail_smtp_port'];
		} elseif ($this->config->has('config_mail_smtp_port')) {
			$data['config_mail_smtp_port'] = $this->config->get('config_mail_smtp_port');
		} else {
			$data['config_mail_smtp_port'] = 25;
		}

		if (isset($this->request->post['config_mail_smtp_timeout'])) {
			$data['config_mail_smtp_timeout'] = $this->request->post['config_mail_smtp_timeout'];
		} elseif (isset($store_info['config_mail_smtp_timeout'])) {
			$data['config_mail_smtp_timeout'] = $store_info['config_mail_smtp_timeout'];
		} elseif ($this->config->has('config_mail_smtp_timeout')) {
			$data['config_mail_smtp_timeout'] = $this->config->get('config_mail_smtp_timeout');
		} else {
			$data['config_mail_smtp_timeout'] = 5;
		}

		if (isset($this->request->post['config_mail_smtp_auth_method'])) {
			$data['config_mail_smtp_auth_method'] = $this->request->post['config_mail_smtp_auth_method'];
		} elseif (isset($store_info['config_mail_smtp_auth_method'])) {
			$data['config_mail_smtp_auth_method'] = $store_info['config_mail_smtp_auth_method'];
		} else {
			$data['config_mail_smtp_auth_method'] = $this->config->get('config_mail_smtp_auth_method');
		}

		if (isset($this->request->post['config_mail_smtp_oauth_token'])) {
			$data['config_mail_smtp_oauth_token'] = $this->request->post['config_mail_smtp_oauth_token'];
		} elseif (isset($store_info['config_mail_smtp_oauth_token'])) {
			$data['config_mail_smtp_oauth_token'] = $store_info['config_mail_smtp_oauth_token'];
		} else {
			$data['config_mail_smtp_oauth_token'] = $this->config->get('config_mail_smtp_oauth_token');
		}

		if (isset($this->request->post['config_mail_smtp_oauth_refresh_token'])) {
			$data['config_mail_smtp_oauth_refresh_token'] = $this->request->post['config_mail_smtp_oauth_refresh_token'];
		} elseif (isset($store_info['config_mail_smtp_oauth_refresh_token'])) {
			$data['config_mail_smtp_oauth_refresh_token'] = $store_info['config_mail_smtp_oauth_refresh_token'];
		} else {
			$data['config_mail_smtp_oauth_refresh_token'] = $this->config->get('config_mail_smtp_oauth_refresh_token');
		}

		if (isset($this->request->post['config_mail_smtp_oauth_client_id'])) {
			$data['config_mail_smtp_oauth_client_id'] = $this->request->post['config_mail_smtp_oauth_client_id'];
		} elseif (isset($store_info['config_mail_smtp_oauth_client_id'])) {
			$data['config_mail_smtp_oauth_client_id'] = $store_info['config_mail_smtp_oauth_client_id'];
		} else {
			$data['config_mail_smtp_oauth_client_id'] = $this->config->get('config_mail_smtp_oauth_client_id');
		}

		if (isset($this->request->post['config_mail_smtp_oauth_client_secret'])) {
			$data['config_mail_smtp_oauth_client_secret'] = $this->request->post['config_mail_smtp_oauth_client_secret'];
		} elseif (isset($store_info['config_mail_smtp_oauth_client_secret'])) {
			$data['config_mail_smtp_oauth_client_secret'] = $store_info['config_mail_smtp_oauth_client_secret'];
		} else {
			$data['config_mail_smtp_oauth_client_secret'] = $this->config->get('config_mail_smtp_oauth_client_secret');
		}

		if (isset($this->request->post['config_mail_alert'])) {
			$data['config_mail_alert'] = $this->request->post['config_mail_alert'];
		} elseif (isset($store_info['config_mail_alert'])) {
			$data['config_mail_alert'] = $store_info['config_mail_alert'];
		} elseif ($this->config->has('config_mail_alert')) {
			$data['config_mail_alert'] = $this->config->get('config_mail_alert');
		} else {
			$data['config_mail_alert'] = array();
		}

		$data['mail_alerts'] = array();

		$data['mail_alerts'][] = array(
			'text'  => $this->language->get('text_mail_account'),
			'value' => 'account'
		);

		$data['mail_alerts'][] = array(
			'text'  => $this->language->get('text_mail_affiliate'),
			'value' => 'affiliate'
		);

		$data['mail_alerts'][] = array(
			'text'  => $this->language->get('text_mail_order'),
			'value' => 'order'
		);

		$data['mail_alerts'][] = array(
			'text'  => $this->language->get('text_mail_review'),
			'value' => 'review'
		);

		if (isset($this->request->post['config_mail_alert_email'])) {
			$data['config_mail_alert_email'] = $this->request->post['config_mail_alert_email'];
		} elseif (isset($store_info['config_mail_alert_email'])) {
			$data['config_mail_alert_email'] = $store_info['config_mail_alert_email'];
		} else {
			$data['config_mail_alert_email'] = $this->config->get('config_mail_alert_email');
		}

		if (isset($this->request->post['config_secure'])) {
			$data['config_secure'] = $this->request->post['config_secure'];
		} elseif (isset($store_info['config_secure'])) {
			$data['config_secure'] = $store_info['config_secure'];
		} else {
			$data['config_secure'] = $this->config->get('config_secure');
		}

		if (isset($this->request->post['config_shared'])) {
			$data['config_shared'] = $this->request->post['config_shared'];
		} elseif (isset($store_info['config_shared'])) {
			$data['config_shared'] = $store_info['config_shared'];
		} else {
			$data['config_shared'] = $this->config->get('config_shared');
		}

		if (isset($this->request->post['config_robots'])) {
			$data['config_robots'] = $this->request->post['config_robots'];
		} elseif (isset($store_info['config_robots'])) {
			$data['config_robots'] = $store_info['config_robots'];
		} else {
			$data['config_robots'] = $this->config->get('config_robots');
		}

		if (isset($this->request->post['config_seo_url'])) {
			$data['config_seo_url'] = $this->request->post['config_seo_url'];
		} elseif (isset($store_info['config_seo_url'])) {
			$data['config_seo_url'] = $store_info['config_seo_url'];
		} else {
			$data['config_seo_url'] = $this->config->get('config_seo_url');
		}

		if (isset($this->request->post['config_product_cache_status'])) {
			$data['config_product_cache_status'] = (int)$this->request->post['config_product_cache_status'];
		} elseif (isset($store_info['config_product_cache_status'])) {
			$data['config_product_cache_status'] = (int)$store_info['config_product_cache_status'];
		} elseif ($this->config->has('config_product_cache_status')) {
			$data['config_product_cache_status'] = (int)$this->config->get('config_product_cache_status');
		} else {
			$data['config_product_cache_status'] = 0;
		}

		if (isset($this->request->post['config_file_max_size'])) {
			$data['config_file_max_size'] = $this->request->post['config_file_max_size'];
		} elseif (isset($store_info['config_file_max_size'])) {
			$data['config_file_max_size'] = $store_info['config_file_max_size'];
		} elseif ($this->config->get('config_file_max_size')) {
			$data['config_file_max_size'] = $this->config->get('config_file_max_size');
		} else {
			$data['config_file_max_size'] = 10485760;
		}

		if (isset($this->request->post['config_file_ext_allowed'])) {
			$data['config_file_ext_allowed'] = $this->request->post['config_file_ext_allowed'];
		} elseif (isset($store_info['config_file_ext_allowed'])) {
			$data['config_file_ext_allowed'] = $store_info['config_file_ext_allowed'];
		} else {
			$data['config_file_ext_allowed'] = $this->config->get('config_file_ext_allowed');
		}

		if (isset($this->request->post['config_file_mime_allowed'])) {
			$data['config_file_mime_allowed'] = $this->request->post['config_file_mime_allowed'];
		} elseif (isset($store_info['config_file_mime_allowed'])) {
			$data['config_file_mime_allowed'] = $store_info['config_file_mime_allowed'];
		} else {
			$data['config_file_mime_allowed'] = $this->config->get('config_file_mime_allowed');
		}

		if (isset($this->request->post['config_maintenance'])) {
			$data['config_maintenance'] = $this->request->post['config_maintenance'];
		} elseif (isset($store_info['config_maintenance'])) {
			$data['config_maintenance'] = $store_info['config_maintenance'];
		} else {
			$data['config_maintenance'] = $this->config->get('config_maintenance');
		}

		if (isset($this->request->post['config_password'])) {
			$data['config_password'] = $this->request->post['config_password'];
		} elseif (isset($store_info['config_password'])) {
			$data['config_password'] = $store_info['config_password'];
		} else {
			$data['config_password'] = $this->config->get('config_password');
		}

		if (isset($this->request->post['config_encryption'])) {
			$data['config_encryption'] = $this->request->post['config_encryption'];
		} elseif (isset($store_info['config_encryption'])) {
			$data['config_encryption'] = $store_info['config_encryption'];
		} else {
			$data['config_encryption'] = $this->config->get('config_encryption');
		}

		if (isset($this->request->post['config_compression'])) {
			$data['config_compression'] = $this->request->post['config_compression'];
		} elseif (isset($store_info['config_compression'])) {
			$data['config_compression'] = $store_info['config_compression'];
		} else {
			$data['config_compression'] = $this->config->get('config_compression');
		}

		if (isset($this->request->post['config_error_display'])) {
			$data['config_error_display'] = $this->request->post['config_error_display'];
		} elseif (isset($store_info['config_error_display'])) {
			$data['config_error_display'] = $store_info['config_error_display'];
		} else {
			$data['config_error_display'] = $this->config->get('config_error_display');
		}

		if (isset($this->request->post['config_error_log'])) {
			$data['config_error_log'] = $this->request->post['config_error_log'];
		} elseif (isset($store_info['config_error_log'])) {
			$data['config_error_log'] = $store_info['config_error_log'];
		} else {
			$data['config_error_log'] = $this->config->get('config_error_log');
		}

		if (isset($this->request->post['config_error_filename'])) {
			$data['config_error_filename'] = $this->request->post['config_error_filename'];
		} elseif (isset($store_info['config_error_filename'])) {
			$data['config_error_filename'] = $store_info['config_error_filename'];
		} else {
			$data['config_error_filename'] = $this->config->get('config_error_filename');
		}

		if (isset($this->request->post['config_invoice_prefix'])) {
			$data['config_invoice_prefix'] = $this->request->post['config_invoice_prefix'];
		} elseif (isset($store_info['config_invoice_prefix'])) {
			$data['config_invoice_prefix'] = $store_info['config_invoice_prefix'];
		} else {
			$data['config_invoice_prefix'] = $this->config->get('config_invoice_prefix');
		}

		if (isset($this->request->post['config_invoice_valid_days'])) {
			$data['config_invoice_valid_days'] = $this->request->post['config_invoice_valid_days'];
		} elseif (isset($store_info['config_invoice_valid_days'])) {
			$data['config_invoice_valid_days'] = $store_info['config_invoice_valid_days'];
		} else {
			$data['config_invoice_valid_days'] = $this->config->get('config_invoice_valid_days');
		}

		if (isset($this->request->post['config_invoice_language'])) {
			$data['config_invoice_language'] = $this->request->post['config_invoice_language'];
		} elseif (isset($store_info['config_invoice_language'])) {
			$data['config_invoice_language'] = $store_info['config_invoice_language'];
		} else {
			$data['config_invoice_language'] = $this->config->get('config_invoice_language');
		}

		if (isset($this->request->post['config_seller_name_i18n'])) {
			$data['config_seller_name_i18n'] = $this->request->post['config_seller_name_i18n'];
		} elseif (isset($store_info['config_seller_name_i18n'])) {
			$data['config_seller_name_i18n'] = $store_info['config_seller_name_i18n'];
		} elseif ($this->config->get('config_seller_name_i18n')) {
			$data['config_seller_name_i18n'] = $this->config->get('config_seller_name_i18n');
		} else {
			$data['config_seller_name_i18n'] = array();
		}

		if (isset($this->request->post['config_seller_address_i18n'])) {
			$data['config_seller_address_i18n'] = $this->request->post['config_seller_address_i18n'];
		} elseif (isset($store_info['config_seller_address_i18n'])) {
			$data['config_seller_address_i18n'] = $store_info['config_seller_address_i18n'];
		} elseif ($this->config->get('config_seller_address_i18n')) {
			$data['config_seller_address_i18n'] = $this->config->get('config_seller_address_i18n');
		} else {
			$data['config_seller_address_i18n'] = array();
		}

		if (isset($this->request->post['config_seller_name'])) {
			$data['config_seller_name'] = $this->request->post['config_seller_name'];
		} elseif (isset($store_info['config_seller_name'])) {
			$data['config_seller_name'] = $store_info['config_seller_name'];
		} else {
			$data['config_seller_name'] = $this->config->get('config_seller_name');
		}

		if (isset($this->request->post['config_seller_address'])) {
			$data['config_seller_address'] = $this->request->post['config_seller_address'];
		} elseif (isset($store_info['config_seller_address'])) {
			$data['config_seller_address'] = $store_info['config_seller_address'];
		} else {
			$data['config_seller_address'] = $this->config->get('config_seller_address');
		}

		if (isset($this->request->post['config_seller_email'])) {
			$data['config_seller_email'] = $this->request->post['config_seller_email'];
		} elseif (isset($store_info['config_seller_email'])) {
			$data['config_seller_email'] = $store_info['config_seller_email'];
		} else {
			$data['config_seller_email'] = $this->config->get('config_seller_email');
		}

		if (isset($this->request->post['config_seller_telephone'])) {
			$data['config_seller_telephone'] = $this->request->post['config_seller_telephone'];
		} elseif (isset($store_info['config_seller_telephone'])) {
			$data['config_seller_telephone'] = $store_info['config_seller_telephone'];
		} else {
			$data['config_seller_telephone'] = $this->config->get('config_seller_telephone');
		}

		if (isset($this->request->post['config_seller_tax_numbers'])) {
			$data['config_seller_tax_numbers'] = $this->normalizeSellerTaxNumbers($this->request->post['config_seller_tax_numbers']);
		} elseif (isset($store_info['config_seller_tax_numbers'])) {
			$data['config_seller_tax_numbers'] = $this->normalizeSellerTaxNumbers($store_info['config_seller_tax_numbers']);
		} elseif ($this->config->get('config_seller_tax_numbers')) {
			$data['config_seller_tax_numbers'] = $this->normalizeSellerTaxNumbers($this->config->get('config_seller_tax_numbers'));
		} else {
			$data['config_seller_tax_numbers'] = array();
		}

		$data['seller_tax_types'] = $this->getSellerTaxTypes();

		if (isset($this->request->post['config_seller_bank_name'])) {
			$data['config_seller_bank_name'] = $this->request->post['config_seller_bank_name'];
		} elseif (isset($store_info['config_seller_bank_name'])) {
			$data['config_seller_bank_name'] = $store_info['config_seller_bank_name'];
		} else {
			$data['config_seller_bank_name'] = $this->config->get('config_seller_bank_name');
		}

		if (isset($this->request->post['config_seller_bank_account'])) {
			$data['config_seller_bank_account'] = $this->request->post['config_seller_bank_account'];
		} elseif (isset($store_info['config_seller_bank_account'])) {
			$data['config_seller_bank_account'] = $store_info['config_seller_bank_account'];
		} else {
			$data['config_seller_bank_account'] = $this->config->get('config_seller_bank_account');
		}

		if (isset($this->request->post['config_seller_bank_swift'])) {
			$data['config_seller_bank_swift'] = $this->request->post['config_seller_bank_swift'];
		} elseif (isset($store_info['config_seller_bank_swift'])) {
			$data['config_seller_bank_swift'] = $store_info['config_seller_bank_swift'];
		} else {
			$data['config_seller_bank_swift'] = $this->config->get('config_seller_bank_swift');
		}

		if (isset($this->request->post['config_seller_invoice_logo'])) {
			$data['config_seller_invoice_logo'] = $this->request->post['config_seller_invoice_logo'];
		} elseif (isset($store_info['config_seller_invoice_logo'])) {
			$data['config_seller_invoice_logo'] = $store_info['config_seller_invoice_logo'];
		} else {
			$data['config_seller_invoice_logo'] = $this->config->get('config_seller_invoice_logo');
		}

		if (isset($this->request->post['config_seller_officer'])) {
			$data['config_seller_officer'] = $this->request->post['config_seller_officer'];
		} elseif (isset($store_info['config_seller_officer'])) {
			$data['config_seller_officer'] = $store_info['config_seller_officer'];
		} else {
			$data['config_seller_officer'] = $this->config->get('config_seller_officer');
		}

		if (isset($this->request->post['config_seller_officer_role'])) {
			$data['config_seller_officer_role'] = $this->request->post['config_seller_officer_role'];
		} elseif (isset($store_info['config_seller_officer_role'])) {
			$data['config_seller_officer_role'] = $store_info['config_seller_officer_role'];
		} else {
			$data['config_seller_officer_role'] = $this->config->get('config_seller_officer_role');
		}

		if (isset($this->request->post['config_seller_signature_image'])) {
			$data['config_seller_signature_image'] = $this->request->post['config_seller_signature_image'];
		} elseif (isset($store_info['config_seller_signature_image'])) {
			$data['config_seller_signature_image'] = $store_info['config_seller_signature_image'];
		} else {
			$data['config_seller_signature_image'] = $this->config->get('config_seller_signature_image');
		}

		if (isset($this->request->post['config_seller_stamp_image'])) {
			$data['config_seller_stamp_image'] = $this->request->post['config_seller_stamp_image'];
		} elseif (isset($store_info['config_seller_stamp_image'])) {
			$data['config_seller_stamp_image'] = $store_info['config_seller_stamp_image'];
		} else {
			$data['config_seller_stamp_image'] = $this->config->get('config_seller_stamp_image');
		}

		$data['seller_invoice_logo_thumb'] = '';
		if (!empty($data['config_seller_invoice_logo']) && is_file(DIR_IMAGE . $data['config_seller_invoice_logo'])) {
			$data['seller_invoice_logo_thumb'] = $this->model_tool_image->resize($data['config_seller_invoice_logo'], 100, 100);
		}

		if (empty($data['seller_invoice_logo_thumb'])) {
			$data['seller_invoice_logo_thumb'] = $this->model_tool_image->resize('no_image.png', 100, 100);
		}

		$data['seller_signature_image_url'] = $this->invoiceImageUrlFor($data['config_seller_signature_image'], 'signature');
		$data['seller_stamp_image_url'] = $this->invoiceImageUrlFor($data['config_seller_stamp_image'], 'stamp');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('setting/store_form', $data));
	}

	protected function validateForm() {
		if (!$this->user->hasPermission('modify', 'setting/store')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		$this->syncConfigImagesInPost();

		if (isset($this->request->post['config_seller_tax_numbers'])) {
			$this->request->post['config_seller_tax_numbers'] = $this->normalizeSellerTaxNumbers($this->request->post['config_seller_tax_numbers']);
		}

		if (!isset($this->request->post['config_contact_form_status'])) {
			$this->request->post['config_contact_form_status'] = 0;
		}

		if (!$this->request->post['config_url']) {
			$this->error['url'] = $this->language->get('error_url');
		}

		if (isset($this->request->post['config_invoice_language']) && $this->request->post['config_invoice_language'] !== '') {
			$this->load->model('localisation/language');

			$invoice_language_valid = false;

			foreach ($this->model_localisation_language->getLanguages() as $language) {
				if ($language['code'] === $this->request->post['config_invoice_language'] && !empty($language['status'])) {
					$invoice_language_valid = true;
					break;
				}
			}

			if (!$invoice_language_valid) {
				$this->error['invoice_language'] = $this->language->get('error_invoice_language');
			}
		} elseif (!isset($this->request->post['config_invoice_language'])) {
			$this->request->post['config_invoice_language'] = '';
		}

		if (isset($this->request->post['config_invoice_valid_days'])) {
			$valid_days = (int)$this->request->post['config_invoice_valid_days'];

			if ($valid_days < 0) {
				$this->error['invoice_valid_days'] = $this->language->get('error_invoice_valid_days');
			} else {
				$this->request->post['config_invoice_valid_days'] = $valid_days;
			}
		}

		$meta_title_from_name = isset($this->request->post['config_meta_title_from_name_i18n']) && is_array($this->request->post['config_meta_title_from_name_i18n']) ? $this->request->post['config_meta_title_from_name_i18n'] : array();
		$store_names = isset($this->request->post['config_name_i18n']) && is_array($this->request->post['config_name_i18n']) ? $this->request->post['config_name_i18n'] : array();

		if ($meta_title_from_name) {
			$flags = array();

			foreach ($meta_title_from_name as $language_id => $checked) {
				$flags[(int)$language_id] = !empty($checked) ? 1 : 0;
			}

			$this->request->post['config_meta_title_from_name_i18n'] = $flags;
		}

		if (isset($this->request->post['config_meta_title_i18n'])) {
			foreach ($this->request->post['config_meta_title_i18n'] as $language_id => $value) {
				if (!empty($meta_title_from_name[$language_id])) {
					$value = isset($store_names[$language_id]) ? $store_names[$language_id] : '';
					$this->request->post['config_meta_title_i18n'][$language_id] = $value;
				}

				if ((utf8_strlen($value) < 1) || (utf8_strlen($value) > 255)) {
					$this->error['meta_title'][$language_id] = $this->language->get('error_meta_title');
				}
			}

			$default_lang_id = $this->config->get('config_language_id');
			if (isset($this->request->post['config_meta_title_i18n'][$default_lang_id])) {
				$this->request->post['config_meta_title'] = $this->request->post['config_meta_title_i18n'][$default_lang_id];
			}
		} elseif (!isset($this->request->post['config_meta_title']) || (utf8_strlen($this->request->post['config_meta_title']) < 1)) {
			$this->error['meta_title'][0] = $this->language->get('error_meta_title');
		}

		if (isset($this->request->post['config_meta_description_i18n'])) {
			$default_lang_id = $this->config->get('config_language_id');
			if (isset($this->request->post['config_meta_description_i18n'][$default_lang_id])) {
				$this->request->post['config_meta_description'] = $this->request->post['config_meta_description_i18n'][$default_lang_id];
			}
		}

		if (isset($this->request->post['config_meta_keyword_i18n'])) {
			$default_lang_id = $this->config->get('config_language_id');
			if (isset($this->request->post['config_meta_keyword_i18n'][$default_lang_id])) {
				$this->request->post['config_meta_keyword'] = $this->request->post['config_meta_keyword_i18n'][$default_lang_id];
			}
		}

		if (isset($this->request->post['config_name_i18n'])) {
			foreach ($this->request->post['config_name_i18n'] as $language_id => $value) {
				if ((utf8_strlen($value) < 1) || (utf8_strlen($value) > 255)) {
					$this->error['name'][$language_id] = $this->language->get('error_name');
				}
			}

			$default_lang_id = $this->config->get('config_language_id');
			if (isset($this->request->post['config_name_i18n'][$default_lang_id])) {
				$this->request->post['config_name'] = $this->request->post['config_name_i18n'][$default_lang_id];
			}
		} elseif (!isset($this->request->post['config_name']) || (utf8_strlen($this->request->post['config_name']) < 1)) {
			$this->error['name'][0] = $this->language->get('error_name');
		}

		if (!isset($this->request->post['config_name']) || $this->request->post['config_name'] === '') {
			$this->error['name'][0] = $this->language->get('error_name');
		}

		if (isset($this->request->post['config_owner_i18n'])) {
			foreach ($this->request->post['config_owner_i18n'] as $language_id => $value) {
				if ((utf8_strlen($value) < 3) || (utf8_strlen($value) > 64)) {
					$this->error['owner'][$language_id] = $this->language->get('error_owner');
				}
			}

			$default_lang_id = $this->config->get('config_language_id');
			if (isset($this->request->post['config_owner_i18n'][$default_lang_id])) {
				$this->request->post['config_owner'] = $this->request->post['config_owner_i18n'][$default_lang_id];
			}
		} elseif (isset($this->request->post['config_owner']) && ((utf8_strlen($this->request->post['config_owner']) < 3) || (utf8_strlen($this->request->post['config_owner']) > 64))) {
			$this->error['owner'][0] = $this->language->get('error_owner');
		}

		if (isset($this->request->post['config_address_i18n'])) {
			foreach ($this->request->post['config_address_i18n'] as $language_id => $value) {
				$address = trim((string)$value);

				if ($address !== '' && ((utf8_strlen($address) < 3) || (utf8_strlen($address) > 256))) {
					$this->error['address'][$language_id] = $this->language->get('error_address');
				}
			}

			$default_lang_id = $this->config->get('config_language_id');
			if (isset($this->request->post['config_address_i18n'][$default_lang_id])) {
				$this->request->post['config_address'] = $this->request->post['config_address_i18n'][$default_lang_id];
			}
		} elseif (isset($this->request->post['config_address'])) {
			$address = trim((string)$this->request->post['config_address']);

			if ($address !== '' && ((utf8_strlen($address) < 3) || (utf8_strlen($address) > 256))) {
				$this->error['address'][0] = $this->language->get('error_address');
			}
		}

		if (isset($this->request->post['config_open_i18n'])) {
			$default_lang_id = $this->config->get('config_language_id');
			if (isset($this->request->post['config_open_i18n'][$default_lang_id])) {
				$this->request->post['config_open'] = $this->request->post['config_open_i18n'][$default_lang_id];
			}
		}

		if (isset($this->request->post['config_comment_i18n'])) {
			$default_lang_id = $this->config->get('config_language_id');
			if (isset($this->request->post['config_comment_i18n'][$default_lang_id])) {
				$this->request->post['config_comment'] = $this->request->post['config_comment_i18n'][$default_lang_id];
			}
		}

		if (!isset($this->request->post['config_email']) || (utf8_strlen($this->request->post['config_email']) > 96) || !filter_var($this->request->post['config_email'], FILTER_VALIDATE_EMAIL)) {
			$this->error['email'] = $this->language->get('error_email');
		}

		$telephone = isset($this->request->post['config_telephone']) ? trim((string)$this->request->post['config_telephone']) : '';

		if ($telephone !== '' && ((utf8_strlen($telephone) < 3) || (utf8_strlen($telephone) > 32))) {
			$this->error['telephone'] = $this->language->get('error_telephone');
		}

		if (!empty($this->request->post['config_customer_group_display']) && !in_array($this->request->post['config_customer_group_id'], $this->request->post['config_customer_group_display'])) {
			$this->error['customer_group_display'] = $this->language->get('error_customer_group_display');
		}

		if (isset($this->request->post['config_limit_admin']) && !$this->request->post['config_limit_admin']) {
			$this->error['limit_admin'] = $this->language->get('error_limit');
		}

		if (isset($this->request->post['config_login_attempts']) && $this->request->post['config_login_attempts'] < 1) {
			$this->error['login_attempts'] = $this->language->get('error_login_attempts');
		}

		if (isset($this->request->post['config_voucher_min']) && !$this->request->post['config_voucher_min']) {
			$this->error['voucher_min'] = $this->language->get('error_voucher_min');
		}

		if (isset($this->request->post['config_voucher_max']) && !$this->request->post['config_voucher_max']) {
			$this->error['voucher_max'] = $this->language->get('error_voucher_max');
		}

		if (!isset($this->request->post['config_processing_status'])) {
			$this->error['processing_status'] = $this->language->get('error_processing_status');
		}

		if (!isset($this->request->post['config_complete_status'])) {
			$this->error['complete_status'] = $this->language->get('error_complete_status');
		}

		if (isset($this->request->post['config_error_filename'])) {
			if (!$this->request->post['config_error_filename']) {
				$this->error['log'] = $this->language->get('error_log_required');
			} elseif (preg_match('/\.\.[\/\\\]?/', $this->request->post['config_error_filename'])) {
				$this->error['log'] = $this->language->get('error_log_invalid');
			} elseif (substr($this->request->post['config_error_filename'], strrpos($this->request->post['config_error_filename'], '.')) != '.log') {
				$this->error['log'] = $this->language->get('error_log_extension');
			}
		}

		if (isset($this->request->post['config_encryption']) && ((utf8_strlen($this->request->post['config_encryption']) < 32) || (utf8_strlen($this->request->post['config_encryption']) > 1024))) {
			$this->error['encryption'] = $this->language->get('error_encryption');
		}

		if (isset($this->request->post['config_stock_reserve_minutes']) && (!is_numeric($this->request->post['config_stock_reserve_minutes']) || (int)$this->request->post['config_stock_reserve_minutes'] < 0)) {
			$this->error['stock_reserve_minutes'] = $this->language->get('error_stock_reserve_minutes');
		}

		if (isset($this->request->post['config_stock_reserve_stale_days']) && (!is_numeric($this->request->post['config_stock_reserve_stale_days']) || (int)$this->request->post['config_stock_reserve_stale_days'] < 0)) {
			$this->error['stock_reserve_stale_days'] = $this->language->get('error_stock_reserve_stale_days');
		}

		if ($this->error && !isset($this->error['warning'])) {
			$this->error['warning'] = $this->language->get('error_warning');
		}

		return !$this->error;
	}

	private function normalizeConfigImages($images) {
		$result = array();

		foreach ((array)$images as $image) {
			$image = trim((string)$image);

			if ($image === '' || in_array($image, $result)) {
				continue;
			}

			$result[] = $image;

			if (count($result) >= 5) {
				break;
			}
		}

		return $result;
	}

	private function syncConfigImagesInPost() {
		$images = array();

		if (isset($this->request->post['config_images']) && is_array($this->request->post['config_images'])) {
			$images = $this->normalizeConfigImages($this->request->post['config_images']);
		} elseif (!empty($this->request->post['config_image'])) {
			$images = $this->normalizeConfigImages(array($this->request->post['config_image']));
		}

		$this->request->post['config_images'] = $images;
		$this->request->post['config_image'] = isset($images[0]) ? $images[0] : '';
	}

	/**
	 * Seller tax-number types as code => translated label (see setting/setting).
	 */
	private function getSellerTaxTypes() {
		$types = array('VAT', 'EIN', 'TIN', 'ABN', 'GST', 'EDRPOU', 'IPN', 'CVR', 'Momsreg.nr', 'Orgnr', 'SIRET', 'CIF', 'P.IVA', 'Other');
		$labels = array();

		foreach ($types as $type) {
			$key = 'text_seller_tax_type_' . $type;

			$labels[$type] = isset($this->language->data[$key]) ? (string)$this->language->data[$key] : $type;
		}

		return $labels;
	}

	private function invoiceImageUrlFor($filename, $name) {
		$filename = basename((string)$filename);

		if ($filename === '' || $filename === '.' || $filename === '..') {
			return '';
		}

		if (!is_file(DIR_STORAGE . 'documents/signature/' . $filename)) {
			return '';
		}

		return $this->url->link('setting/invoice_image/image', 'user_token=' . $this->session->data['user_token'] . '&name=' . $name, true);
	}

	private function normalizeSellerTaxNumbers($tax_numbers) {
		$result = array();

		foreach ((array)$tax_numbers as $tax_number) {
			if (!is_array($tax_number)) {
				continue;
			}

			$type = isset($tax_number['type']) ? (string)$tax_number['type'] : '';
			$value = isset($tax_number['value']) ? (string)$tax_number['value'] : '';

			if ($value === '') {
				continue;
			}

			$result[] = array(
				'type'  => $type,
				'value' => $value
			);
		}

		return $result;
	}

	protected function validateDelete() {
		if (!$this->user->hasPermission('modify', 'setting/store')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		$this->load->model('sale/order');

		foreach ($this->request->post['selected'] as $store_id) {
			if (!$store_id) {
				$this->error['warning'] = $this->language->get('error_default');
			}

			$store_total = $this->model_sale_order->getTotalOrdersByStoreId($store_id);

			if ($store_total) {
				$this->error['warning'] = sprintf($this->language->get('error_store'), $store_total);
			}
		}

		return !$this->error;
	}
}
