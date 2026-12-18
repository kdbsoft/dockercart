<?php
class ControllerMarketplaceExtension extends Controller {
	private $error = array();

	// System extensions that cannot be uninstalled or disabled
	private $system_extensions = array(
		'dockercart_theme',
		'dockercart_checkout',
		'dockercart_search',
	);

	// Module extensions that support creating multiple instances (stored in oc_module)
	private $multi_instance_modules = array(
		'carousel',
		'html',
		'bestseller',
		'featured',
		'banner',
		'dockercart_category_tree',
		'dockercart_shop_features',
		'special',
		'dockercart_brand_carousel',
		'dockercart_seo_description',
		'slideshow',
		'dockercart_blog_latest',
		'latest',
		'dockercart_newsletter',
	);

	// Blog management pages (posts, categories, authors, comments, settings) are
	// managed via the Blog menu — keep them out of Add-ons. Only the
	// "latest articles" widget (dockercart_blog_latest) stays visible.
	// Account menu is rendered directly via common/account_menu (not a layout
	// widget) and Store is a legacy multistore switcher unused in single-store
	// setup — keep both out of Add-ons.
	private $hidden_extensions = array(
		'module' => array(
			'dockercart_blog',
			'dockercart_blog_author',
			'dockercart_blog_category',
			'dockercart_blog_comment',
			'dockercart_blog_post',
			'account',
			'store',
		),
	);

	// Icon map per extension type
	private $type_icons = array(
		'module'    => 'puzzle',
		'payment'   => 'credit-card',
		'shipping'  => 'truck',
		'total'     => 'calculator',
		'analytics' => 'line-chart',
		'report'    => 'bar-chart',
		'feed'      => 'rss',
		'theme'     => 'paintbrush',
		'captcha'   => 'shield',
		'advertise' => 'megaphone',
		'fraud'     => 'ban',
		'menu'      => 'menu',
		'currency'  => 'banknote',
	);

	public function index() {
		$this->load->language('marketplace/extension');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['user_token'] = $this->session->data['user_token'];
		$data['filter_type'] = isset($this->request->get['type']) ? (string)$this->request->get['type'] : '';

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];
			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		if (isset($this->session->data['error'])) {
			$data['error_warning'] = $this->session->data['error'];
			unset($this->session->data['error']);
		} else {
			$data['error_warning'] = '';
		}

		$this->load->model('setting/extension');
		$this->load->model('setting/module');
		$this->load->model('setting/store');
		$this->load->model('setting/setting');

		$active_theme_directory = $this->model_setting_module->getActiveThemeDirectory();

		$data['groups']       = array();
		$data['type_filters'] = array();

		$type_files = glob(DIR_APPLICATION . 'controller/extension/extension/*.php', GLOB_BRACE);

		if ($type_files) {
			foreach ($type_files as $type_file) {
				$type = basename($type_file, '.php');

				if ($type === 'promotion') {
					continue;
				}

				// Order Totals management has moved to DockerCart Checkout
				// (extension/module/dockercart_checkout) — keep it out of Add-ons.
				if ($type === 'total') {
					continue;
				}

				if (!$this->user->hasPermission('access', 'extension/extension/' . $type)) {
					continue;
				}

				$this->load->language('extension/extension/' . $type, 'type_lang');
				$type_label = $this->language->get('type_lang')->get('heading_title');
				$type_icon  = isset($this->type_icons[$type]) ? $this->type_icons[$type] : 'plug';

				$installed_list = $this->model_setting_extension->getInstalled($type);

				// Clean up orphaned installs
				foreach ($installed_list as $key => $value) {
					if (!is_file(DIR_APPLICATION . 'controller/extension/' . $type . '/' . $value . '.php')
						&& !is_file(DIR_APPLICATION . 'controller/' . $type . '/' . $value . '.php')
					) {
						$this->log->write('Marketplace: removed orphaned extension record "' . $type . '/' . $value . '" — controller file is missing');
						$this->model_setting_extension->uninstall($type, $value);
						unset($installed_list[$key]);
					}
				}

				$ext_files = glob(DIR_APPLICATION . 'controller/extension/' . $type . '/*.php');

				if (!$ext_files) {
					continue;
				}

				$extensions = array();

				foreach ($ext_files as $ext_file) {
					$code = basename($ext_file, '.php');

					if (isset($this->hidden_extensions[$type]) && in_array($code, $this->hidden_extensions[$type], true)) {
						continue;
					}

					$this->load->language('extension/' . $type . '/' . $code, 'ext_lang');
					$name = $this->language->get('ext_lang')->get('heading_title');

					$installed = in_array($code, $installed_list);

					$status_raw  = $this->resolveStatus($type, $code, $installed);
					$status_text = $status_raw
						? $this->language->get('text_enabled')
						: $this->language->get('text_disabled');

					// Resolve primary edit URL
					if (in_array($type, array('analytics', 'theme'))) {
						$edit_url = $this->url->link('extension/' . $type . '/' . $code, 'user_token=' . $this->session->data['user_token'] . '&store_id=0', true);
					} else {
						$edit_url = $this->url->link('extension/' . $type . '/' . $code, 'user_token=' . $this->session->data['user_token'], true);
					}

					// Module instance count + list
					$instance_count = 0;
					$has_enabled_instance = false;
					$instances = array();
					if ($type === 'module' && $installed) {
					$modules = $this->model_setting_module->getModulesByCodeForTheme($code, $active_theme_directory);
					$instance_count = count($modules);
					$language_id = (int)$this->config->get('config_language_id');
					foreach ($modules as $module) {
						$setting_info = $module['setting'] ? json_decode($module['setting'], true) : array();
						$module_name = $module['name'];
						if (isset($setting_info['name_translation'][$language_id]) && $setting_info['name_translation'][$language_id] !== '') {
							$module_name = $setting_info['name_translation'][$language_id];
						}
						$module_enabled = isset($setting_info['status']) && $setting_info['status'];
						if ($module_enabled) {
							$has_enabled_instance = true;
						}
						$instances[] = array(
							'module_id' => $module['module_id'],
							'name'      => $module_name,
							'status'    => $module_enabled ? $this->language->get('text_enabled') : $this->language->get('text_disabled'),
							'edit'      => $this->url->link('extension/module/' . $code, 'user_token=' . $this->session->data['user_token'] . '&module_id=' . $module['module_id'], true),
							'delete'    => $this->url->link('marketplace/extension/deleteModule', 'user_token=' . $this->session->data['user_token'] . '&module_id=' . $module['module_id'], true)
						);
					}
				}

				// If at least one instance is enabled → extension shows Enabled; all disabled → Disabled
					if ($instance_count > 0) {
						$status_raw  = $has_enabled_instance;
						$status_text = $has_enabled_instance
							? $this->language->get('text_enabled')
							: $this->language->get('text_disabled');
					}

				// Optional sort_order
					$sort_order = '';
					if (in_array($type, array('payment', 'shipping', 'total', 'menu'))) {
						$sort_order = (string)$this->config->get($type . '_' . $code . '_sort_order');
					}

					// External link / logo
					$ext_link = '';
					$text_link = $this->language->get('ext_lang')->get('text_' . $code);
					if ($text_link !== 'text_' . $code) {
						$ext_link = $text_link;
					}

				$extensions[] = array(
					'code'           => $code,
					'name'           => $name,
					'installed'      => $installed,
					'status_raw'     => $status_raw,
					'status'         => $status_text,
					'edit'           => $edit_url,
					'install_url'    => $this->url->link('marketplace/extension/install', 'user_token=' . $this->session->data['user_token'] . '&type=' . $type . '&extension=' . $code, true),
					'uninstall_url'  => $this->url->link('marketplace/extension/uninstall', 'user_token=' . $this->session->data['user_token'] . '&type=' . $type . '&extension=' . $code, true),
					'instance_count' => $instance_count,
					'instances'      => $instances,
					'sort_order'     => $sort_order,
					'ext_link'       => $ext_link,
					'is_official'    => (strpos($code, 'dockercart_') === 0),
					'is_system'      => $this->isSystemExtension($code),
					'is_multi_instance' => ($type === 'module' && in_array($code, $this->multi_instance_modules)),
				);
				}

				// Sort by name
				usort($extensions, function($a, $b) {
					return strcmp($a['name'], $b['name']);
				});

				$data['groups'][] = array(
					'type'       => $type,
					'label'      => $type_label,
					'icon'       => $type_icon,
					'extensions' => $extensions,
				);

				$data['type_filters'][] = array(
					'type'  => $type,
					'label' => $type_label,
					'icon'  => $type_icon,
					'count' => count($extensions),
				);
			}
		}

		$data['text_enabled']       = $this->language->get('text_enabled');
		$data['text_disabled']      = $this->language->get('text_disabled');
		$data['text_all']           = $this->language->get('text_all');
		$data['text_installed']     = $this->language->get('text_installed');
		$data['text_not_installed'] = $this->language->get('text_not_installed');
		$data['text_search']        = $this->language->get('text_search');
		$data['text_no_results']    = $this->language->get('text_no_results');
		$data['text_instances']     = $this->language->get('text_instances');
		$data['text_confirm']       = $this->language->get('text_confirm');
		$data['text_official']      = $this->language->get('text_official');
		$data['text_system']        = $this->language->get('text_system');

		$data['text_confirm_instance'] = $this->language->get('text_confirm_instance');

		$data['button_install']   = $this->language->get('button_install');
		$data['button_uninstall'] = $this->language->get('button_uninstall');
		$data['button_edit']      = $this->language->get('button_edit');
		$data['button_add']       = $this->language->get('button_add');
		$data['button_delete']    = $this->language->get('button_delete');

		$data['header']      = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer']      = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('marketplace/extension', $data));
	}

	public function install() {
		$this->load->language('marketplace/extension');

		$json = array();

		$type      = isset($this->request->get['type'])      ? (string)$this->request->get['type']      : '';
		$extension = isset($this->request->get['extension']) ? (string)$this->request->get['extension'] : '';

		$valid_types = $this->getValidTypes();

		if (!in_array($type, $valid_types)) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!$this->user->hasPermission('modify', 'extension/extension/' . $type)) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (empty($extension) || strlen($extension) < 1 || strlen($extension) > 64
			|| !preg_match('/^[a-zA-Z0-9_]+$/', $extension)
		) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->load->model('setting/extension');

			$this->model_setting_extension->install($type, $extension);

			$this->load->model('user/user_group');
			$this->model_user_user_group->addPermission($this->user->getGroupId(), 'access', 'extension/' . $type . '/' . $extension);
			$this->model_user_user_group->addPermission($this->user->getGroupId(), 'modify', 'extension/' . $type . '/' . $extension);

			// Call the extension's own install method if it exists
			$this->load->controller('extension/' . $type . '/' . $extension . '/install');

			$this->session->data['success'] = $this->language->get('text_success');

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function uninstall() {
		$this->load->language('marketplace/extension');

		$json = array();

		$type      = isset($this->request->get['type'])      ? (string)$this->request->get['type']      : '';
		$extension = isset($this->request->get['extension']) ? (string)$this->request->get['extension'] : '';

		$valid_types = $this->getValidTypes();

		if (!in_array($type, $valid_types)) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!$this->user->hasPermission('modify', 'extension/extension/' . $type)) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (empty($extension) || strlen($extension) < 1 || strlen($extension) > 64
			|| !preg_match('/^[a-zA-Z0-9_]+$/', $extension)
		) {
			$json['error'] = $this->language->get('error_permission');
		} elseif ($this->isSystemExtension($extension)) {
			$json['error'] = $this->language->get('error_system_extension');
		} else {
			$this->load->model('setting/extension');

			$this->model_setting_extension->uninstall($type, $extension);

			if ($type === 'module') {
				$this->load->model('setting/module');
				$this->model_setting_module->deleteModulesByCode($extension);
			}

			$this->load->controller('extension/' . $type . '/' . $extension . '/uninstall');

			$this->load->model('user/user_group');
			$this->model_user_user_group->removePermissions('extension/' . $type . '/' . $extension);

			if (class_exists('DockercartExtensionStore')) {
				$store = new DockercartExtensionStore($this->registry);
				$store->removeInstalledMeta($extension);
			}

			if (class_exists('DockercartLicensing')) {
				$licensing = new DockercartLicensing($this->registry);
				$licensing->removeLicense($extension);
			}

			$this->session->data['success'] = $this->language->get('text_success');

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function update() {
		$this->load->language('marketplace/extension');

		$json = array();

		$type      = isset($this->request->get['type'])      ? (string)$this->request->get['type']      : '';
		$extension = isset($this->request->get['extension']) ? (string)$this->request->get['extension'] : '';

		$valid_types = $this->getValidTypes();

		if (!in_array($type, $valid_types)) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!$this->user->hasPermission('modify', 'extension/extension/' . $type)) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (empty($extension) || strlen($extension) < 1 || strlen($extension) > 64
			|| !preg_match('/^[a-zA-Z0-9_]+$/', $extension)
		) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$from_version = $this->request->get['from'] ?? '0.0.0';
			$to_version = $this->request->get['to'] ?? '';

			$this->load->controller('extension/' . $type . '/' . $extension . '/update', array(
				'from' => $from_version,
				'to' => $to_version,
			));

			$this->session->data['success'] = $this->language->get('text_success');

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function refreshMenu() {
		$output = $this->load->controller('common/column_left');
		$this->response->setOutput($output);
	}

	public function deleteModule() {
		$this->load->language('marketplace/extension');

		$json = array();

		if (!$this->user->hasPermission('modify', 'marketplace/extension')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!isset($this->request->get['module_id'])) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->load->model('setting/module');

			$module_info = $this->model_setting_module->getModule((int)$this->request->get['module_id']);

			if (isset($module_info['code']) && $this->isSystemExtension($module_info['code'])) {
				$json['error'] = $this->language->get('error_system_extension');
			} else {
				$this->model_setting_module->deleteModule((int)$this->request->get['module_id']);

				$json['success'] = $this->language->get('text_success');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function getValidTypes() {
		$files = glob(DIR_APPLICATION . 'controller/extension/extension/*.php');
		if (!$files) {
			return array();
		}
		$types = array();
		foreach ($files as $file) {
			$t = basename($file, '.php');
			if ($t !== 'promotion') {
				$types[] = $t;
			}
		}
		return $types;
	}

	private function isSystemExtension($code) {
		return in_array($code, $this->system_extensions);
	}

	private function resolveStatus($type, $code, $installed) {
		if (!$installed) {
			return false;
		}
		// Blog sub-modules inherit status from the main blog module
		if ($type === 'module' && strpos($code, 'dockercart_blog_') === 0 && $code !== 'dockercart_blog') {
			return (bool)$this->config->get('module_dockercart_blog_status');
		}
		if ($type === 'feed') {
			$status = $this->config->get('feed_' . $code . '_status');
			if ($status === null) {
				$status = $this->config->get('module_' . $code . '_status');
			}
			if ($status === null) {
				$status = $this->config->get($code . '_status');
			}
			return (bool)$status;
		}
		$status = $this->config->get($type . '_' . $code . '_status');
		if ($status === null) {
			$status = $this->config->get($code . '_status');
		}
		return (bool)$status;
	}
}
