<?php
class ControllerCommonHeader extends Controller {
	public function index() {
		$data['title'] = $this->document->getTitle();

		if ($this->request->server['HTTPS']) {
			$data['base'] = HTTPS_SERVER;
		} else {
			$data['base'] = HTTP_SERVER;
		}

		if ($this->request->server['HTTPS']) {
            $server = HTTPS_CATALOG;
        } else {
            $server = HTTP_CATALOG;
        }

        if (is_file(DIR_IMAGE . $this->config->get('config_icon'))) {
			$this->document->addLink($server . 'image/' . $this->config->get('config_icon'), 'icon');
        }

		$data['description'] = $this->document->getDescription();
		$data['keywords'] = $this->document->getKeywords();
		$data['links'] = $this->document->getLinks();
		$data['styles'] = $this->document->getStyles();
		$data['scripts'] = $this->document->getScripts();
		$data['dockercart_version'] = defined('DOCKERCART_VERSION') ? DOCKERCART_VERSION : '';
		$data['lang'] = $this->language->get('code');
		$data['direction'] = $this->language->get('direction');
		$data['single_language'] = false;
		$data['current_language_name'] = '';

		$this->load->language('common/header');

		$data['text_logged'] = sprintf($this->language->get('text_logged'), $this->user->getUserName());

		$data['text_error_summary_one'] = $this->language->get('text_error_summary_one');
		$data['text_error_summary_many'] = $this->language->get('text_error_summary_many');

		if (!isset($this->request->get['user_token']) || !isset($this->session->data['user_token']) || ($this->request->get['user_token'] != $this->session->data['user_token'])) {
			$data['logged'] = '';
			$data['user_token'] = '';

			$data['home'] = $this->url->link('common/login', '', true);
		} else {
			$data['logged'] = true;
			$data['user_token'] = $this->session->data['user_token'];

			$data['home'] = $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true);
			$data['logout'] = $this->url->link('common/logout', 'user_token=' . $this->session->data['user_token'], true);
			$data['profile'] = $this->url->link('common/profile', 'user_token=' . $this->session->data['user_token'], true);

			$this->load->model('user/user');

			$this->load->model('tool/image');

			$user_info = $this->model_user_user->getUser($this->user->getId());

			if ($user_info) {
				$data['firstname'] = $user_info['firstname'];
				$data['lastname'] = $user_info['lastname'];
				$data['username']  = $user_info['username'];
				$data['user_group'] = $user_info['user_group'];

				if ($user_info['image'] && file_exists(DIR_IMAGE . $user_info['image'])) {
					$data['image'] = $this->model_tool_image->resize($user_info['image'], 45, 45);
				} else {
					$data['image'] = $this->model_tool_image->resize('profile.png', 45, 45);
				}
			} else {
				$data['firstname'] = '';
				$data['lastname'] = '';
				$data['user_group'] = '';
				$data['image'] = '';
			}

			// Online Stores
			$data['stores'] = array();

			$data['stores'][] = array(
				'name' => $this->config->get('config_name'),
				'href' => HTTP_CATALOG
			);

			$this->load->model('setting/store');

			$results = $this->model_setting_store->getStores();

			foreach ($results as $result) {
				$data['stores'][] = array(
					'name' => $result['name'],
					'href' => $result['url']
				);
			}

			// Languages
			$this->load->model('localisation/language');

			$all_languages = $this->model_localisation_language->getLanguages();

			$current_language_code = isset($this->session->data['language']) ? $this->session->data['language'] : $this->config->get('config_admin_language');

			$route = isset($this->request->get['route']) ? $this->request->get['route'] : 'common/dashboard';

			$url_params = 'user_token=' . $this->session->data['user_token'];

			$ignored = array('route', 'user_token', 'language');

			foreach ($this->request->get as $key => $value) {
				if (!in_array($key, $ignored)) {
					if (is_array($value)) {
						foreach ($value as $vk => $vv) {
							$url_params .= '&' . $key . '[' . $vk . ']=' . $vv;
						}
					} else {
						$url_params .= '&' . $key . '=' . $value;
					}
				}
			}

			$data['languages'] = array();
			$current_language_name = '';

			foreach ($all_languages as $code => $language) {
				if (!$language['status']) {
					continue;
				}

				$data['languages'][] = array(
					'name' => $language['name'],
					'code' => $language['code'],
					'href' => $this->url->link($route, $url_params . '&language=' . $language['code'], true)
				);

				if ($language['code'] === $current_language_code) {
					$current_language_name = $language['name'];
				}
			}

			$data['current_language_code'] = $current_language_code;
			$data['current_language_name'] = $current_language_name;

			$data['single_language'] = count($data['languages']) <= 1;

			$data['admin_search_url'] = $this->url->link('common/admin_search', 'user_token=' . $this->session->data['user_token'], true);
			$data['admin_search_suggest_url'] = $this->url->link('common/admin_search/suggest', 'user_token=' . $this->session->data['user_token'], true);

			// System Update availability bell
			$data['show_update_bell'] = false;

			if ($this->user->hasPermission('access', 'tool/update')) {
				$this->load->language('tool/update');
				$this->load->model('tool/update');

				// Serve only the cached result — never block the header (and thus
				// every admin page load) on a network request. The cache is kept
				// warm by the hourly scheduler worker or an explicit AJAX check.
				$update_info = $this->model_tool_update->getCachedUpdateInfo();

				$data['show_update_bell'] = true;
				$data['update_available'] = $update_info['update_available'];
				$data['update_remote_version'] = $update_info['remote'];
				$data['update_changelog'] = $update_info['changelog'];
				$data['update_url'] = $this->url->link('tool/update', 'user_token=' . $this->session->data['user_token'], true);
				$data['text_update_available'] = $this->language->get('text_update_available');
				$data['text_no_changelog'] = $this->language->get('text_no_changelog');
				$data['text_system_update'] = $this->language->get('text_system_update');
				$data['button_update'] = $this->language->get('button_update');
			}
		}

		$store_language_id = (int)$this->config->get('config_language_id');
		$store_language_code = (string)$this->config->get('config_language');

		if ($store_language_code !== '') {
			$this->load->model('localisation/language');
			$languages = $this->model_localisation_language->getLanguages();

			foreach ($languages as $language) {
				if (!empty($language['code']) && $language['code'] === $store_language_code) {
					$store_language_id = (int)$language['language_id'];
					break;
				}
			}
		}

		return $this->load->view('common/header', $data);
	}
}
