<?php

declare(strict_types=1);

class ControllerExtensionStore extends Controller {
	/** @var array Absolute paths of files this request created (rollback only). */
	private $installed_new_paths = array();

	/** @var array Relative paths of files this request created (git-exclude rollback). */
	private $installed_new_rel_paths = array();

	private function loadStore(): DockercartExtensionStore {
		return new DockercartExtensionStore($this->registry);
	}

	public function index() {
		$this->load->language('extension/store');
		$this->document->setTitle($this->language->get('heading_title'));
		$this->document->addStyle('view/stylesheet/dockercart_store.css');

		if (!$this->user->hasPermission('access', 'extension/store')) {
			$this->response->redirect($this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true));

			return;
		}

		$data['user_token'] = $this->session->data['user_token'];

		// Batch update: the browser walks this list one SKU at a time through the
		// regular update action, so every extension keeps its own transaction,
		// rollback and error report instead of one long all-or-nothing request.
		$data['update_queue'] = array();
		$data['can_modify'] = $this->user->hasPermission('modify', 'extension/store');

		if (!is_file(DIR_SYSTEM . 'library/dockercart/extension_store.php')) {
			$data['error'] = 'Extension Store library not found.';
			$data['categories_tree'] = array();
			$data['offers'] = array();
			$data['licenses'] = array();
			$data['selected_category'] = '';
			$data['header'] = $this->load->controller('common/header');
			$data['column_left'] = $this->load->controller('common/column_left');
			$data['footer'] = $this->load->controller('common/footer');
			$this->response->setOutput($this->load->view('extension/store', $data));

			return;
		}

		$store = $this->loadStore();

		$yml = null;

		try {
			$lang = $store->resolveLanguage();
			$yml = $store->getYml($lang);
		} catch (Exception $e) {
			$data['error'] = $this->language->get('error_fetch');
		}

		$categories_tree = array();

		if ($yml !== null) {
			$categories_tree = $store->buildCategoriesTree($yml);
		}

		// Count offers per category from raw YML
		$category_counts = array();

		if ($yml !== null) {
			foreach ($yml->shop->offers->offer as $offer) {
				$cat_id = (string) $offer->categoryId;
				$category_counts[$cat_id] = ($category_counts[$cat_id] ?? 0) + 1;
			}
		}

		// Recursively enrich categories with cumulative counts
		$enrichCount = function (&$cats) use ($category_counts, &$enrichCount) {
			foreach ($cats as &$cat) {
				$count = $category_counts[$cat['id']] ?? 0;

				if (!empty($cat['children'])) {
					$enrichCount($cat['children']);

					foreach ($cat['children'] as $child) {
						$count += $child['count'];
					}
				}

				$cat['count'] = $count;
			}
			unset($cat);
		};

		$enrichCount($categories_tree);

		$selected_category = $this->request->get['category_id'] ?? '';
		$selected_category = (string) $selected_category;
		$offer_category_ids = null;

		if ($yml !== null && $selected_category !== '') {
			$offer_category_ids = $store->getCategoryDescendants($yml, $selected_category);
		}

		$offers = array();

		if ($yml !== null) {
			$offers = $store->getMergedOffers($yml, $offer_category_ids);
		}

		$data['categories_tree'] = $categories_tree;
		$data['offers'] = $offers;
		$data['selected_category'] = $selected_category;
		$data['licenses'] = $this->getLicensesData($yml);

		$data['platform_version'] = $store->platformVersion();

		if ($yml !== null) {
			// The browser-driven batch only walks add-ons this platform can install.
			// A newer release that requires a newer DockerCart stays visible on its card
			// with the requirement hint instead of failing one by one in the progress log.
			$data['update_queue'] = array_values(array_filter(
				$store->getAvailableUpdates($yml),
				static function (array $update): bool {
					return !empty($update['compatible']);
				}
			));
		}

		$data['detail_url'] = $this->url->link('extension/store/detail', 'user_token=' . $this->session->data['user_token'], true);
		$data['refresh_url'] = $this->url->link('extension/store/refresh', 'user_token=' . $this->session->data['user_token'], true);
		$data['install_url'] = $this->url->link('extension/store/install', 'user_token=' . $this->session->data['user_token'], true);
		$data['update_url'] = $this->url->link('extension/store/update', 'user_token=' . $this->session->data['user_token'], true);
		$data['activate_key_url'] = $this->url->link('extension/store/activateKey', 'user_token=' . $this->session->data['user_token'], true);
		$data['set_license_key_url'] = $this->url->link('extension/store/setLicenseKey', 'user_token=' . $this->session->data['user_token'], true);
		$data['verify_license_url'] = $this->url->link('extension/store/verifyLicense', 'user_token=' . $this->session->data['user_token'], true);
		$data['uninstall_url'] = $this->url->link('extension/store/uninstall', 'user_token=' . $this->session->data['user_token'], true);
		$data['base_url'] = $this->url->link('extension/store', 'user_token=' . $this->session->data['user_token'], true);

		$data['total_offers'] = count($offers);
		$data['total_categories_count'] = array_sum($category_counts);

		if (isset($this->session->data['error'])) {
			$data['error_warning'] = $this->session->data['error'];
			unset($this->session->data['error']);
		} else {
			$data['error_warning'] = '';
		}

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];
			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/store', $data));
	}

	public function detail() {
		$this->load->language('extension/store');
		$this->response->addHeader('Content-Type: application/json');

		$json = array();

		if ($this->request->server['REQUEST_METHOD'] !== 'GET') {
			$json['error'] = 'Invalid request method';
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (!$this->user->hasPermission('access', 'extension/store')) {
			$json['error'] = $this->language->get('error_permission');
			$this->response->setOutput(json_encode($json));

			return;
		}

		$sku = $this->request->get['sku'] ?? '';

		if (empty($sku)) {
			$json['error'] = 'Missing SKU';
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (!is_file(DIR_SYSTEM . 'library/dockercart/extension_store.php')) {
			$json['error'] = 'Library not found';
			$this->response->setOutput(json_encode($json));

			return;
		}

		try {
			$store = $this->loadStore();
			$lang = $store->resolveLanguage();
			$yml = $store->getYml($lang);

			foreach ($yml->shop->offers->offer as $offer) {
				if ((string) $offer['id'] === $sku) {
					$pictures = array();

					foreach ($offer->picture as $pic) {
						$pictures[] = (string) $pic;
					}

					$params = array();
					$yml_changelog = '';

					if (isset($offer->changelog)) {
						$yml_changelog = DockercartExtensionStore::changelogHtml((string) $offer->changelog);
					}

					foreach ($offer->param as $param) {
						$params[] = array(
							'name' => (string) $param['name'],
							'code' => (string) $param['code'],
							'value' => (string) $param,
						);
					}

					$name = (string) $offer->name;

					if (empty($name)) {
						$name = (string) $offer->model;
					}

					if (empty($name)) {
						$name = 'Extension #' . $sku;
					}

				$description = '';

				if (isset($offer->description)) {
					$description = DockercartExtensionStore::sanitizeHtml((string) $offer->description);
				}

					$buy_url = '';

					if (!empty((string) $offer->url)) {
						$raw_url = (string) $offer->url;

						if (preg_match('#^https?://#', $raw_url)) {
							$buy_url = $raw_url;
						} else {
							$buy_url = DockercartExtensionStore::STORE_DOMAIN . '/' . ltrim($raw_url, '/');
						}
					}

					if (empty($buy_url)) {
						$buy_url = DockercartExtensionStore::STORE_DOMAIN;
					}

					$yml_version = '';

					foreach ($offer->param as $param) {
						if ((string) $param['code'] === 'version') {
							$yml_version = (string) $param;
							break;
						}
					}

					$offer_min_version = $store->getOfferMinVersion($sku, $yml);
					$platform_version = $store->platformVersion();

					$offer_data = array(
						'id' => $sku,
						'sku' => $sku,
						'name' => $name,
						'description' => $description,
						'price' => (float) $offer->price,
						'currency' => (string) $offer->currencyId,
						'pictures' => $pictures,
						'params' => $params,
						'changelog' => $yml_changelog,
						'buy_url' => $buy_url,
						'available' => ((string) $offer['available']) === 'true',
						'version' => $yml_version,
						'min_version' => $offer_min_version,
						'platform_version' => $platform_version,
						'compatible' => !DockercartExtensionStore::requiresNewerPlatform($offer_min_version, $platform_version),
						'installed_version' => null,
						'is_licensed' => false,
						'license_key' => null,
						'license_status' => null,
						'state' => 'buy',
						'update_available' => false,
					);

					$licensed_modules = $store->getLicensedModules();

					foreach ($licensed_modules as $mod) {
						if (!empty($mod['sku']) && $mod['sku'] === $sku) {
							$offer_data['is_licensed'] = true;
							$offer_data['license_key'] = $mod['licenseKey'] ?? null;
							$offer_data['license_status'] = $mod['licenseStatus'] ?? null;
							break;
						}
					}

					$meta = $store->getInstalledMeta($sku);

					if ($meta) {
						$offer_data['installed_version'] = $meta['installed_version'];
					}

					if ($offer_data['installed_version'] && $offer_data['version']) {
						$offer_data['update_available'] = version_compare($offer_data['version'], $offer_data['installed_version'], '>');
					}

					$offer_data['state'] = $store->resolveState(array_merge($offer_data, [
						'update_available' => $offer_data['update_available'],
						'license_status' => $offer_data['license_status'],
					]));

					// The versions API localizes changelogs by `lang`; the YML feed is
					// fetched in the same language, so both blocks agree.
					$versions = $store->getModuleVersions($sku, $lang);

					if (empty($versions) && $offer_data['version']) {
						$versions = array(
							array(
								'version' => $offer_data['version'],
								'changelog' => $yml_changelog,
								'isCurrent' => true,
							),
						);
					}

					$target_version = $store->getCurrentVersion($versions);

					if ($target_version === '') {
						$target_version = (string) $offer_data['version'];
					}

					// The feed's changelog is the current release's notes; the versions
					// API sometimes has no body for that row, so keep the feed text as
					// a fallback instead of showing an empty "what's new" block.
					foreach ($versions as &$ver) {
						if ((string) ($ver['version'] ?? '') === $target_version && trim((string) ($ver['changelog'] ?? '')) === '') {
							$ver['changelog'] = $yml_changelog;
						}
					}
					unset($ver);

					$offer_data['versions'] = $versions;
					$offer_data['changelog'] = $store->getChangelogHtml($versions, '', $target_version);
					$offer_data['update_changelog'] = '';

					if ($offer_data['installed_version'] && $offer_data['update_available']) {
						$offer_data['update_changelog'] = $store->getChangelogHtml($versions, (string) $offer_data['installed_version'], $target_version);
					}

					$json = $offer_data;

					break;
				}
			}

			if (!isset($json['id'])) {
				$json['error'] = 'Extension not found';
			}
		} catch (Exception $e) {
			$this->log->write('Extension Store detail error: ' . $e->getMessage());
			$json['error'] = $this->language->get('text_error_detail');
		}

		$this->response->setOutput(json_encode($json));
	}

	public function install() {
		$this->load->language('extension/store');
		$this->response->addHeader('Content-Type: application/json');

		$json = array();

		if ($this->request->server['REQUEST_METHOD'] !== 'POST') {
			$json['error'] = 'Invalid request method';
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (!$this->user->hasPermission('modify', 'extension/store')) {
			$json['error'] = $this->language->get('error_permission');
			$this->response->setOutput(json_encode($json));

			return;
		}

		$sku = $this->request->post['sku'] ?? '';

		if (empty($sku)) {
			$json['error'] = 'Missing SKU';
			$this->response->setOutput(json_encode($json));

			return;
		}

		$license_key = $this->request->post['license_key'] ?? '';

		$token = '';
		$code = '';
		$type = 'module';
		$extension_install_id = 0;

		try {
			$this->db->query("START TRANSACTION");

			$store = $this->loadStore();

			$meta = $store->getInstalledMeta($sku);

			if ($meta) {
				throw new DockercartStoreInstallException($this->language->get('error_already_installed'));
			}

			// The catalog is what the operator read on the store page: refuse before
			// the download when it declares a newer platform than the one running.
			$catalog_min_version = $this->assertCatalogCompatible($store, $sku);

			$versions = $store->getModuleVersions($sku);

			if (empty($versions)) {
				throw new DockercartStoreInstallException('No versions available for this extension');
			}

			$current_version = null;
			$version_id = null;

			foreach ($versions as $v) {
				if (!empty($v['isCurrent'])) {
					$current_version = $v;
					$version_id = $v['id'] ?? null;
					break;
				}
			}

			if ($current_version === null) {
				$current_version = $versions[0];
				$version_id = $versions[0]['id'] ?? null;
			}

			if ($version_id === null) {
				throw new DockercartStoreInstallException('No downloadable version found');
			}

			$download_data = $store->getDownloadUrl($sku, $version_id, $license_key);

			if ($download_data === null || empty($download_data['downloadUrl'])) {
				$this->log->write('Extension Store install: getDownloadUrl returned null/empty — sku=' . $sku . ' version_id=' . $version_id);
				throw new DockercartStoreInstallException($this->language->get('error_download_failed'));
			}

			if (!empty($download_data['licenseKey'])) {
				$license_key = $download_data['licenseKey'];
			}

			$zip_content = $this->downloadFile($download_data['downloadUrl']);

			if ($zip_content === false) {
				throw new DockercartStoreInstallException($this->language->get('error_download_failed'));
			}

			$token = token(10);
			$tmp_file = DIR_UPLOAD . $token . '.tmp';

			file_put_contents($tmp_file, $zip_content);

			// Validate the actual package against the store item before a single
			// file is written or a single row is inserted: the manifest code must
			// belong to this SKU, the declared type must be installable and the
			// package must ship the controller behind extension/{type}/{code}.
			$manifest = $this->readPackageManifest($tmp_file);

			$type = $this->resolvePackageType($manifest['type']);

			// The add-on convention is `dockercart_<sku>`, a theme's code is its
			// directory and controller name (`boston` → theme/boston/), so the
			// manifest decides between the two forms — expectedCodes().
			$code = DockercartExtensionStore::resolvePackageCode($sku, $manifest['code']);

			if ($code === '') {
				throw new DockercartStoreInstallException('Invalid extension code');
			}

			$this->assertPackageMatches($manifest, $code, $type, $tmp_file, true, $catalog_min_version);

			$this->session->data['store_install_token'] = $token;

			$this->load->model('setting/extension');

			$extension_install_id = $this->model_setting_extension->addExtensionInstall($sku . '_' . $current_version['version'] . '.ocmod.zip');

			$install_result = $this->runOcmodInstall($token, $extension_install_id);

			if (!empty($install_result['error'])) {
				throw new DockercartStoreInstallException($install_result['error']);
			}

			$this->clearModificationCache();

			// Re-check installation status (TOCTOU guard)
			if ($store->getInstalledMeta($sku)) {
				throw new DockercartStoreInstallException($this->language->get('error_already_installed'));
			}

			// The install hook is dispatched through Action::execute(), which
			// returns an Exception object when the controller is missing — verify
			// the controller exists on disk before writing any state.
			if (!is_file(DIR_APPLICATION . 'controller/extension/' . $type . '/' . $code . '.php')) {
				throw new DockercartStoreInstallException(sprintf($this->language->get('error_package_no_controller'), $type, $code));
			}

			$this->model_setting_extension->install($type, $code);

			$this->load->model('user/user_group');
			$this->model_user_user_group->addPermission($this->user->getGroupId(), 'access', 'extension/' . $type . '/' . $code);
			$this->model_user_user_group->addPermission($this->user->getGroupId(), 'modify', 'extension/' . $type . '/' . $code);

			$controller_result = $this->load->controller('extension/' . $type . '/' . $code . '/install');

			if ($controller_result instanceof \Exception) {
				throw new DockercartStoreInstallException($controller_result->getMessage());
			}

			$module_info = $store->getModuleInfo($sku);

			$store->setInstalledMeta(
				$code, $sku, $current_version['version'], 'store', $extension_install_id,
				name:        $module_info['name'] ?? null,
				author:      $module_info['author'] ?? null,
				author_email: $module_info['authorEmail'] ?? null,
				license_type: $module_info['licenseType'] ?? null,
				link:        $module_info['link'] ?? null,
				extension_type: $type
			);

			$this->load->library('dockercart/licensing');
			$licensing = new DockercartLicensing($this->registry);

			if (!empty($license_key)) {
				$licensing->setLicenseKey($code, $sku, $license_key);
				$licensing->activate($code, $license_key);
			}

			$this->db->query("COMMIT");

			$json['success'] = true;
			$json['message'] = sprintf($this->language->get('text_install_success'), $current_version['version']);
		} catch (\Throwable $e) {
			// Remove the files this request created. extension_path rows only
			// exist inside the still-open transaction.
			$this->rollbackInstalledFiles();

			if ($token !== '') {
				$this->cleanupTemp(DIR_UPLOAD . 'tmp-' . $token);

				if (is_file(DIR_UPLOAD . $token . '.tmp')) {
					unlink(DIR_UPLOAD . $token . '.tmp');
				}
			}

			$this->db->query("ROLLBACK");

			$this->log->write('Extension Store install EXCEPTION: ' . get_class($e) . ' ' . $e->getMessage() . ' file=' . $e->getFile() . ' line=' . $e->getLine());

			if ($e instanceof DockercartStoreInstallException) {
				$json['error'] = $e->getMessage();
			} else {
				$json['error'] = $this->language->get('error_download_failed');
			}
		}

		$this->response->setOutput(json_encode($json));
	}

	public function update() {
		$this->load->language('extension/store');
		$this->response->addHeader('Content-Type: application/json');

		$json = array();

		// Empty when the add-on's own `update` hook re-armed it cleanly.
		$sync_error = '';

		if ($this->request->server['REQUEST_METHOD'] !== 'POST') {
			$json['error'] = 'Invalid request method';
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (!$this->user->hasPermission('modify', 'extension/store')) {
			$json['error'] = $this->language->get('error_permission');
			$this->response->setOutput(json_encode($json));

			return;
		}

		$sku = $this->request->post['sku'] ?? '';

		if (empty($sku)) {
			$json['error'] = 'Missing SKU';
			$this->response->setOutput(json_encode($json));

			return;
		}

		$license_key = $this->request->post['license_key'] ?? '';

		$token = '';

		try {
			$this->db->query("START TRANSACTION");

			$store = $this->loadStore();

			$meta = $store->getInstalledMeta($sku);

			if (!$meta) {
				$this->db->query("ROLLBACK");
				$json['error'] = $this->language->get('error_not_installed');
				$this->response->setOutput(json_encode($json));

				return;
			}

			$code = $meta['code'];
			$type = $this->normalizeInstalledType($meta['extension_type'] ?? 'module');

			// Same rule as install(): a store item that advertises a newer platform
			// than this one must not update, even though the installed copy is older.
			$catalog_min_version = $this->assertCatalogCompatible($store, $sku);

			$versions = $store->getModuleVersions($sku);

			if (empty($versions)) {
				$this->db->query("ROLLBACK");
				$json['error'] = 'No versions available';
				$this->response->setOutput(json_encode($json));

				return;
			}

			$current_version = null;
			$version_id = null;

			foreach ($versions as $v) {
				if (!empty($v['isCurrent'])) {
					$current_version = $v;
					$version_id = $v['id'] ?? null;
					break;
				}
			}

			if ($current_version === null) {
				$current_version = $versions[0];
				$version_id = $versions[0]['id'] ?? null;
			}

			if (!version_compare($current_version['version'], $meta['installed_version'], '>')) {
				$this->db->query("ROLLBACK");
				$json['error'] = $this->language->get('error_up_to_date');
				$this->response->setOutput(json_encode($json));

				return;
			}

			if ($version_id === null) {
				$this->db->query("ROLLBACK");
				$json['error'] = 'No downloadable version found';
				$this->response->setOutput(json_encode($json));

				return;
			}

			if (empty($license_key)) {
				$this->load->library('dockercart/licensing');
				$licensing = new DockercartLicensing($this->registry);
				$license = $licensing->getLicense($meta['code']);
				$license_key = $license['license_key'] ?? '';

				if (!empty($license_key)) {
					$validation = $licensing->validate($meta['code']);
					if (empty($validation['valid'])) {
						$this->db->query("ROLLBACK");
						$json['error'] = $this->language->get('error_license_expired');
						$this->response->setOutput(json_encode($json));

						return;
					}
				}
			}

			$download_data = $store->getDownloadUrl($sku, $version_id, $license_key);

			if ($download_data === null || empty($download_data['downloadUrl'])) {
				$this->log->write('Extension Store update: getDownloadUrl returned null/empty — sku=' . $sku . ' version_id=' . $version_id);
				$this->db->query("ROLLBACK");
				$json['error'] = $this->language->get('error_download_failed');
				$this->response->setOutput(json_encode($json));

				return;
			}

			$zip_content = $this->downloadFile($download_data['downloadUrl']);

			if ($zip_content === false) {
				$this->db->query("ROLLBACK");
				$json['error'] = $this->language->get('error_download_failed');
				$this->response->setOutput(json_encode($json));

				return;
			}

			$token = token(10);
			$tmp_file = DIR_UPLOAD . $token . '.tmp';

			file_put_contents($tmp_file, $zip_content);

			// The update archive must belong to the installed extension.
			$manifest = $this->readPackageManifest($tmp_file);

			$this->assertPackageMatches($manifest, $code, $type, $tmp_file, false, $catalog_min_version);

			$this->load->model('setting/extension');

			$extension_install_id = $this->model_setting_extension->addExtensionInstall($sku . '_' . $current_version['version'] . '_update.ocmod.zip');

			$install_result = $this->runOcmodInstall($token, $extension_install_id);

			if (!empty($install_result['error'])) {
				throw new DockercartStoreInstallException($install_result['error']);
			}

			$this->clearModificationCache();

			$from_version = $meta['installed_version'];

			// A package update replaces the files but runs no install hook, so this is
			// the add-on's only chance to re-arm what it wrote once at install time:
			// `oc_event` listeners, schema columns, scheduler tasks, menu entries and
			// setting keys added by the new version. Failures are reported, never
			// fatal — the files are already replaced, so rolling back the transaction
			// would leave `installed_version` behind the code on disk.
			$sync_error = $this->runUpdateHook($type, $code, [
				'from' => $from_version,
				'to' => $current_version['version'],
				'token' => $token,
			]);

			// Consolidate: replace the previous install record with this update's record.
			// processInstallXml already removed the old modification row (by code),
			// and the new files have overwritten the old ones on disk. We only need to
			// drop the stale extension_install + extension_path rows and repoint the meta.
			$old_extension_install_id = (int)($meta['extension_install_id'] ?? 0);

			if ($old_extension_install_id && $old_extension_install_id !== $extension_install_id) {
				$this->model_setting_extension->deleteExtensionPathsByExtensionInstallId($old_extension_install_id);
				$this->model_setting_extension->deleteExtensionInstall($old_extension_install_id);

				$store->updateInstalledMetaExtensionInstallId($code, $extension_install_id);
			}

			$store->updateInstalledMetaVersion($code, $current_version['version']);

			$this->db->query("COMMIT");

			$theme_scheme_messages = array();
			$theme_scheme_warnings = array();

			if ($type === 'theme') {
				$this->load->model('setting/setting');
				$this->load->model('design/theme_scheme');

				foreach ($this->model_design_theme_scheme->stores() as $theme_store_id) {
					$theme_store_id = (int)$theme_store_id;
					$store_config = $this->model_setting_setting->getSetting('config', $theme_store_id);

					if ((string)($store_config['config_theme'] ?? '') !== $code) {
						continue;
					}

					$report = $this->model_design_theme_scheme->applyForTheme($code, $theme_store_id, false, true);
					$status = (string)($report['status'] ?? '');

					if ($status === 'applied') {
						$theme_scheme_messages[] = sprintf(
							$this->language->get('text_update_theme_scheme'),
							$this->model_design_theme_scheme->autoReportCounts($report)
						);
					} elseif (in_array($status, array('error', 'invalid'), true)) {
						$detail = isset($report['errors']) && is_array($report['errors']) && $report['errors'] !== array()
							? implode('; ', $report['errors'])
							: $status;

						$theme_scheme_warnings[] = sprintf($this->language->get('text_update_theme_scheme_failed'), $theme_store_id, $detail);
						$this->log->write('Extension Store update: theme scheme for store ' . $theme_store_id . ' failed: ' . $detail);
					}
				}
			}

			$json['success'] = true;
			$json['message'] = sprintf($this->language->get('text_update_success'), $from_version, $current_version['version']);
			$json['new_version'] = $current_version['version'];

			if ($theme_scheme_messages !== array()) {
				$json['message'] .= ' — ' . implode(' ', $theme_scheme_messages);
			}

			if ($sync_error !== '') {
				$json['message'] .= ' — ' . $this->language->get('text_update_sync_failed');
				$json['sync_warning'] = $sync_error;
			}

			if ($theme_scheme_warnings !== array()) {
				$json['sync_warning'] = trim((string)($json['sync_warning'] ?? '') . ' ' . implode(' ', $theme_scheme_warnings));
			}
		} catch (\Throwable $e) {
			// Best-effort rollback of files this update created; files that
			// overwrote earlier versions are left in place.
			$this->rollbackInstalledFiles();

			if ($token !== '') {
				$this->cleanupTemp(DIR_UPLOAD . 'tmp-' . $token);

				if (is_file(DIR_UPLOAD . $token . '.tmp')) {
					unlink(DIR_UPLOAD . $token . '.tmp');
				}
			}

			$this->db->query("ROLLBACK");
			$this->log->write('Extension Store update error: ' . get_class($e) . ' ' . $e->getMessage());

			if ($e instanceof DockercartStoreInstallException) {
				$json['error'] = $e->getMessage();
			} else {
				$json['error'] = $this->language->get('error_download_failed');
			}
		}

		$this->response->setOutput(json_encode($json));
	}

	public function uninstall() {
		$this->load->language('extension/store');
		$this->response->addHeader('Content-Type: application/json');

		$json = array();

		if ($this->request->server['REQUEST_METHOD'] !== 'POST') {
			$json['error'] = 'Invalid request method';
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (!$this->user->hasPermission('modify', 'extension/store')) {
			$json['error'] = $this->language->get('error_permission');
			$this->response->setOutput(json_encode($json));

			return;
		}

		$sku = $this->request->post['sku'] ?? '';

		if (empty($sku)) {
			$json['error'] = 'Missing SKU';
			$this->response->setOutput(json_encode($json));

			return;
		}

		try {
			$this->db->query("START TRANSACTION");

			$store = $this->loadStore();

			$meta = $store->getInstalledMeta($sku);

			if (!$meta) {
				$this->db->query("ROLLBACK");
				$json['error'] = $this->language->get('error_not_installed');
				$this->response->setOutput(json_encode($json));

				return;
			}

			$code = $meta['code'];
			$type = $this->normalizeInstalledType($meta['extension_type'] ?? 'module');

			$this->load->model('setting/extension');
			$this->load->model('setting/module');

			$extension_install_id = $meta['extension_install_id'];

			// Call the extension's own uninstall hook. A missing controller
			// (Action::execute returns an Exception object) must not block
			// cleanup of the orphaned install.
			$controller_result = $this->load->controller('extension/' . $type . '/' . $code . '/uninstall');

			if ($controller_result instanceof \Exception) {
				$this->log->write('Extension Store uninstall: uninstall hook ' . $type . '/' . $code . ' is not callable — continuing with cleanup');
			}

			// Remove files
			if ($extension_install_id) {
				$paths = $this->model_setting_extension->getExtensionPathsByExtensionInstallId($extension_install_id);

				DockercartInstallHelper::syncGitExclude(array_column($paths, 'path'), 'remove');

				rsort($paths);

				foreach ($paths as $result) {
					$source = DockercartInstallHelper::getSourcePath($result['path']);

					if ($source) {
						if (is_file($source)) {
							if (!unlink($source)) {
								$this->log->write('Extension Store uninstall: failed to unlink ' . $source);
							}
						} elseif (is_dir($source)) {
							$files = array();
							$path = array($source);

							while (count($path) != 0) {
								$next = array_shift($path);

								foreach (array_diff(scandir($next), array('.', '..')) as $file) {
									$file = $next . '/' . $file;

									if (is_dir($file)) {
										$path[] = $file;
									}

									$files[] = $file;
								}
							}

							rsort($files);

							foreach ($files as $file) {
								if (is_file($file)) {
									if (!unlink($file)) {
										$this->log->write('Extension Store uninstall: failed to unlink ' . $file);
									}
								} elseif (is_dir($file) && DockercartInstallHelper::isDirEmpty($file)) {
									if (!rmdir($file)) {
										$this->log->write('Extension Store uninstall: failed to rmdir ' . $file);
									}
								}
							}

							if (DockercartInstallHelper::isDirEmpty($source)) {
								if (!rmdir($source)) {
									$this->log->write('Extension Store uninstall: failed to rmdir ' . $source);
								}
							}
						}
					}

					$this->model_setting_extension->deleteExtensionPath($result['extension_path_id']);
				}

				// Remove modification
				$this->load->model('setting/modification');
				$this->model_setting_modification->deleteModificationsByExtensionInstallId($extension_install_id);

				// Remove install record
				$this->model_setting_extension->deleteExtensionInstall($extension_install_id);
			}

			// Uninstall extension
			$this->model_setting_extension->uninstall($type, $code);
			$this->model_setting_module->deleteModulesByCode($code);

			// Remove permissions
			$this->load->model('user/user_group');
			$this->model_user_user_group->removePermissions('extension/' . $type . '/' . $code);

			// Remove meta
			$store->removeInstalledMeta($code);

			// Remove license
			if (class_exists('DockercartLicensing')) {
				$licensing = new DockercartLicensing($this->registry);
				$licensing->removeLicense($code);
			}

			$this->clearModificationCache();

			$this->db->query("COMMIT");

			$json['success'] = true;
			$json['message'] = $this->language->get('text_uninstall_success');
		} catch (\Throwable $e) {
			$this->db->query("ROLLBACK");
			$this->log->write('Extension Store uninstall error: ' . get_class($e) . ' ' . $e->getMessage());
			$json['error'] = $this->language->get('text_error');
		}

		$this->response->setOutput(json_encode($json));
	}

	public function activateKey() {
		$this->load->language('extension/store');
		$this->response->addHeader('Content-Type: application/json');

		$json = array();

		if ($this->request->server['REQUEST_METHOD'] !== 'POST') {
			$json['error'] = 'Invalid request method';
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (!$this->user->hasPermission('modify', 'extension/store')) {
			$json['error'] = $this->language->get('error_permission');
			$this->response->setOutput(json_encode($json));

			return;
		}

		$sku = $this->request->post['sku'] ?? '';
		$license_key = $this->request->post['license_key'] ?? '';

		if (empty($sku) || empty($license_key)) {
			$json['error'] = 'SKU and license key are required';
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (!preg_match('/^[a-zA-Z0-9_\-]+$/', $sku)) {
			$json['error'] = 'Invalid SKU format';
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (strlen($license_key) < 10 || strlen($license_key) > 255) {
			$json['error'] = 'Invalid license key format';
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (!is_file(DIR_SYSTEM . 'library/dockercart/licensing.php')) {
			$json['error'] = 'Licensing library not found';
			$this->response->setOutput(json_encode($json));

			return;
		}

		// Prefer the code the install wrote — a theme's code is its directory
		// name, so `dockercart_<sku>` would point the key at a row update() and
		// uninstall() never read.
		$meta = $this->loadStore()->getInstalledMeta($sku);
		$code = $meta['code'] ?? ('dockercart_' . preg_replace('/^dockercart_/', '', $sku));

		// Check if this key is already used by another module
		$licensing = new DockercartLicensing($this->registry);
		$existing_key = $licensing->getLicenseByKey($license_key);

		if ($existing_key && $existing_key['module_code'] !== $code) {
			$json['error'] = 'This license key is already assigned to another module';
			$this->response->setOutput(json_encode($json));

			return;
		}
		$licensing = new DockercartLicensing($this->registry);
		$licensing->setLicenseKey($code, $sku, $license_key);

		$result = $licensing->activate($code, $license_key);

		if (!empty($result['success'])) {
			$validate_result = $licensing->validate($code, true);

			$json['success'] = true;
			$json['message'] = $this->language->get('text_license_activated');
			$json['valid'] = !empty($validate_result['valid']);
		} else {
			$json['error'] = $result['error'] ?? $this->language->get('error_license_activation');
		}

		$this->response->setOutput(json_encode($json));
	}

	public function setLicenseKey() {
		$this->load->language('extension/store');
		$this->response->addHeader('Content-Type: application/json');

		$json = array();

		if ($this->request->server['REQUEST_METHOD'] !== 'POST') {
			$json['error'] = 'Invalid request method';
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (!$this->user->hasPermission('modify', 'extension/store')) {
			$json['error'] = $this->language->get('error_permission');
			$this->response->setOutput(json_encode($json));

			return;
		}

		$module_code = $this->request->post['module_code'] ?? '';
		$license_key = $this->request->post['license_key'] ?? '';
		$sku = $this->request->post['sku'] ?? '';

		if (empty($module_code) || empty($license_key)) {
			$json['error'] = 'Module code and license key are required';
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (!preg_match('/^[a-zA-Z0-9_]+$/', $module_code)) {
			$json['error'] = 'Invalid module code format';
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (strlen($license_key) < 10 || strlen($license_key) > 255) {
			$json['error'] = 'Invalid license key format';
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (!is_file(DIR_SYSTEM . 'library/dockercart/licensing.php')) {
			$json['error'] = 'Licensing library not found';
			$this->response->setOutput(json_encode($json));

			return;
		}

		$licensing = new DockercartLicensing($this->registry);
		$licensing->setLicenseKey($module_code, $sku, $license_key);

		$json['success'] = true;
		$json['message'] = $this->language->get('text_license_key_updated');

		$this->response->setOutput(json_encode($json));
	}

	public function verifyLicense() {
		$this->load->language('extension/store');
		$this->response->addHeader('Content-Type: application/json');

		$json = array();

		if ($this->request->server['REQUEST_METHOD'] !== 'POST') {
			$json['error'] = 'Invalid request method';
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (!$this->user->hasPermission('modify', 'extension/store')) {
			$json['error'] = $this->language->get('error_permission');
			$this->response->setOutput(json_encode($json));

			return;
		}

		$module_code = $this->request->post['module_code'] ?? '';

		if (empty($module_code)) {
			$json['error'] = 'Module code is required';
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (!preg_match('/^[a-zA-Z0-9_]+$/', $module_code)) {
			$json['error'] = 'Invalid module code format';
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (!is_file(DIR_SYSTEM . 'library/dockercart/licensing.php')) {
			$json['error'] = 'Licensing library not found';
			$this->response->setOutput(json_encode($json));

			return;
		}

		$licensing = new DockercartLicensing($this->registry);

		$result = $licensing->validate($module_code, true);

		if (!empty($result['valid'])) {
			$json['success'] = true;
			$json['message'] = $this->language->get('text_license_verified');
			$json['status'] = $result['status'] ?? 'active';
		} else {
			$reason = $result['reason'] ?? 'unknown';
			$json['error'] = $this->language->get('error_license_' . $reason);
			if (empty($json['error']) || $json['error'] === 'error_license_' . $reason) {
				$json['error'] = $this->language->get('error_license_invalid');
			}
		}

		$this->response->setOutput(json_encode($json));
	}

	public function refresh() {
		$this->load->language('extension/store');

		if (!$this->user->hasPermission('modify', 'extension/store')) {
			$this->session->data['error'] = $this->language->get('error_permission');
			$this->response->redirect($this->url->link('extension/store', 'user_token=' . $this->session->data['user_token'], true));

			return;
		}

		if (!is_file(DIR_SYSTEM . 'library/dockercart/extension_store.php')) {
			$this->response->redirect($this->url->link('extension/store', 'user_token=' . $this->session->data['user_token'], true));

			return;
		}

		$store = $this->loadStore();
		$store->clearCache();

		if (is_file(DIR_SYSTEM . 'library/dockercart/licensing.php')) {
			$licensing = new DockercartLicensing($this->registry);
			$licensing->autoPopulate();
		}

		$this->session->data['success'] = $this->language->get('text_cache_cleared');
		$this->response->redirect($this->url->link('extension/store', 'user_token=' . $this->session->data['user_token'], true));
	}

	private function getLicensesData($yml = null): array {
		if (!is_file(DIR_SYSTEM . 'library/dockercart/licensing.php')) {
			return array();
		}

		$licensing = new DockercartLicensing($this->registry);

		$licenses = $licensing->getAllLicenses();

		$name_map = array();
		$version_map = array();
		$min_version_map = array();

		if ($yml !== null) {
			foreach ($yml->shop->offers->offer as $offer) {
				$sku = (string)$offer['id'];
				$name = (string)$offer->name;

				if (empty($name)) {
					$name = (string)$offer->model;
				}

				if (!empty($sku) && !empty($name)) {
					$name_map[$sku] = $name;
				}

				if (!empty($sku)) {
					$yml_version = '';
					$yml_min_version = '';

					foreach ($offer->param as $param) {
						$code = (string)$param['code'];

						if ($code === 'version') {
							$yml_version = (string)$param;
						} elseif ($code === DockercartExtensionStore::MIN_PLATFORM_PARAM) {
							$yml_min_version = trim((string)$param);
						}
					}

					if ($yml_version !== '') {
						$version_map[$sku] = $yml_version;
					}

					if ($yml_min_version !== '') {
						$min_version_map[$sku] = $yml_min_version;
					}
				}
			}
		}

		foreach ($licenses as &$license) {
			$license['is_installed'] = false;
			$license['installed_version'] = null;
			$license['latest_version'] = null;
			$license['update_available'] = false;
			$license['min_version'] = null;
			$license['compatible'] = true;

			if (!empty($license['sku']) && isset($name_map[$license['sku']])) {
				$license['ext_name'] = $name_map[$license['sku']];
				$license['ext_sku'] = $license['sku'];
			}

			if (!empty($license['sku'])) {
				$meta = $this->db->query(
					"SELECT `name`, `sku`, `installed_version` FROM `" . DB_PREFIX . "dockercart_extension_meta`
					 WHERE `sku` = '" . $this->db->escape($license['sku']) . "'
					 LIMIT 1"
				);
				if ($meta->num_rows) {
					$license['is_installed'] = true;
					$license['installed_version'] = $meta->row['installed_version'];

					if (empty($license['ext_name'])) {
						$license['ext_name'] = $meta->row['name'];
						$license['ext_sku'] = $meta->row['sku'];
					}
				}

				if (isset($version_map[$license['sku']])) {
					$license['latest_version'] = $version_map[$license['sku']];
				}

				if (isset($min_version_map[$license['sku']])) {
					$license['min_version'] = $min_version_map[$license['sku']];
				}
			}

			$license['compatible'] = !DockercartExtensionStore::requiresNewerPlatform((string)($license['min_version'] ?? ''), $this->getPlatformVersion());

			if ($license['installed_version'] && $license['latest_version']) {
				if (version_compare($license['latest_version'], $license['installed_version'], '>')) {
					$license['update_available'] = true;
				}
			}

			if (empty($license['ext_name'])) {
				$license['ext_name'] = $license['module_code'];
			}
			if (empty($license['ext_sku'])) {
				$license['ext_sku'] = $license['sku'] ?: $license['module_code'];
			}
		}
		unset($license);

		return $licenses;
	}

	private function downloadFile(string $url) {
		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_TIMEOUT, 300);
		curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
		curl_setopt($ch, CURLOPT_ENCODING, '');
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

		$gateway_ip = @gethostbyname('host.docker.internal');

		if ($gateway_ip !== 'host.docker.internal') {
			$parsed = parse_url($url);
			$host = $parsed['host'] ?? '';

			if (str_contains($host, 'developer.dockercart.net')) {
				$port = $parsed['port'] ?? (strtolower($parsed['scheme'] ?? 'http') === 'https' ? 443 : 80);
				curl_setopt($ch, CURLOPT_RESOLVE, array(
					$host . ':' . $port . ':' . $gateway_ip
				));
			}
		}

		$response = curl_exec($ch);
		$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$curl_error = curl_error($ch);
		curl_close($ch);

		if ($http_code !== 200 || $response === false) {
			$this->log->write('Extension Store downloadFile failed: URL=' . $url . ' HTTP=' . $http_code . ' cURL=' . $curl_error);
			return false;
		}

		return $response;
	}

	private function runOcmodInstall(string $token, int $extension_install_id): array {
		$this->session->data['install_token'] = $token;

		$tmp_dir = DIR_UPLOAD . 'tmp-' . $token;

		$zip = new \ZipArchive();

		if ($zip->open(DIR_UPLOAD . $token . '.tmp') !== true) {
			return array('error' => 'Failed to open zip file');
		}

		if (!is_dir($tmp_dir)) {
			mkdir($tmp_dir, 0755, true);
		}

		$zip->extractTo($tmp_dir);
		$zip->close();

		unlink(DIR_UPLOAD . $token . '.tmp');

		$upload_dir = $tmp_dir . '/upload';

		if (is_dir($upload_dir)) {
			$not_writable = DockercartInstallHelper::checkWritable($upload_dir);

			if (!empty($not_writable)) {
				$this->cleanupTemp($tmp_dir);
				return array('error' => sprintf($this->language->get('error_writable'), implode('<br>', $not_writable)));
			}

			$this->moveFiles($upload_dir, $extension_install_id);

			$this->load->model('setting/extension');
			$paths = $this->model_setting_extension->getExtensionPathsByExtensionInstallId($extension_install_id);
			DockercartInstallHelper::syncGitExclude(array_column($paths, 'path'), 'add');
		}

		$install_xml = $tmp_dir . '/install.xml';

		if (file_exists($install_xml)) {
			$this->processInstallXml($install_xml, $extension_install_id);
		}

		$this->cleanupTemp($tmp_dir);

		return array('success' => true);
	}

	private function moveFiles(string $source, int $extension_install_id): void {
		$this->load->model('setting/extension');

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($source, \RecursiveDirectoryIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::SELF_FIRST
		);

		foreach ($iterator as $item) {
			$relative = substr($item->getPathname(), strlen($source) + 1);

			if ($item->isDir()) {
				continue;
			}

			$parts = explode('/', $relative, 2);

			if (count($parts) < 2) {
				continue;
			}

			$prefix = $parts[0];
			$sub_path = $parts[1];

			$dest = $this->resolveDestination($prefix, $sub_path);

			if ($dest === null) {
				$this->log->write('Extension Store install: skipped unmapped package path ' . $prefix . '/' . $sub_path);
				continue;
			}

			$dest_dir = dirname($dest);

			if (!is_dir($dest_dir)) {
				mkdir($dest_dir, 0755, true);
			}

			$existed = is_file($dest);

			if (!copy($item->getPathname(), $dest)) {
				throw new \Exception('Failed to copy installed file ' . $prefix . '/' . $sub_path . ' to ' . $dest);
			}

			if (!$existed) {
				$this->installed_new_paths[] = $dest;
				$this->installed_new_rel_paths[] = $prefix . '/' . $sub_path;
			}

			unlink($item->getPathname());

			$this->model_setting_extension->addExtensionPath($extension_install_id, $prefix . '/' . $sub_path);
		}
	}

	private function resolveDestination(string $prefix, string $sub_path): ?string {
		if (preg_match('#(?:^|/)\.\.(?:/|$)#', $sub_path)) {
			return null;
		}

		// Single source of truth for the installed-path -> webroot mapping, so
		// the store flow understands the same directories as the classic
		// installer (admin, catalog, image, system, bin, cron).
		$source = DockercartInstallHelper::getSourcePath($prefix . '/' . $sub_path);

		return $source !== '' ? $source : null;
	}

	/**
	 * Reads install.xml straight from the downloaded archive (before extraction)
	 * so the package can be attributed to the store item without touching the
	 * filesystem or the database.
	 */
	private function readPackageManifest(string $zip_path): array {
		$zip = new \ZipArchive();

		if ($zip->open($zip_path) !== true) {
			throw new DockercartStoreInstallException($this->language->get('error_package_invalid'));
		}

		$xml_content = $zip->getFromName('install.xml');

		$zip->close();

		if ($xml_content === false || $xml_content === '') {
			throw new DockercartStoreInstallException($this->language->get('error_package_invalid'));
		}

		$xml = new \DOMDocument();

		$use_errors = libxml_use_internal_errors(true);
		$loaded = $xml->loadXML($xml_content, LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($use_errors);

		if (!$loaded) {
			throw new DockercartStoreInstallException($this->language->get('error_package_invalid'));
		}

		$value = function (string $tag) use ($xml): string {
			$node = $xml->getElementsByTagName($tag)->item(0);

			return $node ? trim($node->nodeValue) : '';
		};

		return array(
			'name'        => $value('name'),
			'code'        => $value('code'),
			'type'        => $value('type'),
			'version'     => $value('version'),
			'min_version' => DockercartExtensionStore::manifestMinVersion($xml),
		);
	}

	/**
	 * Verifies that the package manifest belongs to the expected extension and
	 * can be installed on this platform. Throws instead of writing anything.
	 *
	 * The minimum platform version is declared twice: by the catalog offer the
	 * operator saw on the store page (`$catalog_min_version`) and by install.xml.
	 * The stricter of the two wins — a package can raise the bar, never lower it.
	 */
	private function assertPackageMatches(array $manifest, string $code, string $type, string $zip_path, bool $require_controller, string $catalog_min_version = ''): void {
		if ($manifest['code'] === '') {
			throw new DockercartStoreInstallException($this->language->get('error_package_invalid'));
		}

		if ($manifest['code'] !== $code) {
			throw new DockercartStoreInstallException(sprintf($this->language->get('error_package_mismatch'), $manifest['code'], $code));
		}

		if ($manifest['type'] !== '' && strtolower($manifest['type']) !== $type) {
			throw new DockercartStoreInstallException(sprintf($this->language->get('error_package_type'), $manifest['type']));
		}

		if ($require_controller && !$this->packageContainsController($zip_path, $type, $code)) {
			throw new DockercartStoreInstallException(sprintf($this->language->get('error_package_no_controller'), $type, $code));
		}

		$required = DockercartExtensionStore::strictestRequirement($catalog_min_version, (string)($manifest['min_version'] ?? ''));

		if (DockercartExtensionStore::requiresNewerPlatform($required, $this->getPlatformVersion())) {
			throw new DockercartStoreInstallException(sprintf($this->language->get('error_min_version'), $required, $this->getPlatformVersion()));
		}
	}

	/**
	 * Rejects an add-on whose catalog entry requires a newer platform than the
	 * running one and returns the catalog minimum ('' when it declares none), so
	 * the package check can re-use the value instead of parsing the catalog twice.
	 */
	private function assertCatalogCompatible(DockercartExtensionStore $store, string $sku): string {
		$required = $store->getOfferMinVersion($sku);
		$platform_version = $this->getPlatformVersion();

		if (DockercartExtensionStore::requiresNewerPlatform($required, $platform_version)) {
			throw new DockercartStoreInstallException(sprintf($this->language->get('error_min_version'), $required, $platform_version));
		}

		return $required;
	}

	private function packageContainsController(string $zip_path, string $type, string $code): bool {
		$zip = new \ZipArchive();

		if ($zip->open($zip_path) !== true) {
			return false;
		}

		$found = $zip->locateName('upload/admin/controller/extension/' . $type . '/' . $code . '.php') !== false;

		$zip->close();

		return $found;
	}

	/**
	 * Resolves the installable extension type declared by the package. Falls
	 * back to "module" when the manifest predates the <type> element.
	 */
	private function resolvePackageType(string $type): string {
		$type = strtolower(trim($type));

		if ($type === '') {
			return 'module';
		}

		if (!preg_match('/^[a-z0-9_]+$/', $type) || !in_array($type, $this->getValidExtensionTypes(), true)) {
			throw new DockercartStoreInstallException(sprintf($this->language->get('error_package_type'), $type));
		}

		return $type;
	}

	/**
	 * Normalizes the extension type stored in the meta table, falling back to
	 * "module" for legacy/unknown values so existing installs keep working.
	 */
	private function normalizeInstalledType(string $type): string {
		$type = strtolower(trim($type));

		if ($type === '' || !preg_match('/^[a-z0-9_]+$/', $type) || !in_array($type, $this->getValidExtensionTypes(), true)) {
			return 'module';
		}

		return $type;
	}

	private function getValidExtensionTypes(): array {
		$types = array();
		$files = glob(DIR_APPLICATION . 'controller/extension/extension/*.php');

		if ($files) {
			foreach ($files as $file) {
				$type = basename($file, '.php');

				if ($type !== 'promotion') {
					$types[] = $type;
				}
			}
		}

		return $types;
	}

	private function getPlatformVersion(): string {
		return DockercartExtensionStore::runningPlatformVersion();
	}

	/**
	 * Rolls back files written by a failed install/update request. Only files
	 * that did not exist before the request are removed, and only when still
	 * present; pre-existing files that were overwritten are left untouched.
	 */
	private function rollbackInstalledFiles(): void {
		if (!empty($this->installed_new_rel_paths)) {
			DockercartInstallHelper::syncGitExclude(array_reverse($this->installed_new_rel_paths), 'remove');
			$this->installed_new_rel_paths = array();
		}

		foreach (array_reverse($this->installed_new_paths) as $path) {
			if (is_file($path) && !unlink($path)) {
				$this->log->write('Extension Store install rollback: failed to unlink ' . $path);
			}
		}

		$this->installed_new_paths = array();
	}

	private function processInstallXml(string $xml_path, int $extension_install_id): void {
		$this->load->model('setting/modification');

		$xml_content = file_get_contents($xml_path);

		if ($xml_content === false || $xml_content === '') {
			return;
		}

		$xml = new \DOMDocument();
		$xml->loadXML($xml_content, LIBXML_NONET);

		$code = '';
		$name = '';
		$author = '';
		$version = '';
		$link = '';

		$name_nodes = $xml->getElementsByTagName('name');

		if ($name_nodes->length > 0) {
			$name = $name_nodes->item(0)->nodeValue;
		}

		$code_nodes = $xml->getElementsByTagName('code');

		if ($code_nodes->length > 0) {
			$code = $code_nodes->item(0)->nodeValue;
		}

		$author_nodes = $xml->getElementsByTagName('author');

		if ($author_nodes->length > 0) {
			$author = $author_nodes->item(0)->nodeValue;
		}

		$version_nodes = $xml->getElementsByTagName('version');

		if ($version_nodes->length > 0) {
			$version = $version_nodes->item(0)->nodeValue;
		}

		$link_nodes = $xml->getElementsByTagName('link');

		if ($link_nodes->length > 0) {
			$link = $link_nodes->item(0)->nodeValue;
		}

		if (!empty($code)) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "modification` WHERE `code` = '" . $this->db->escape($code) . "'");
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "modification` SET `extension_install_id` = '" . (int)$extension_install_id . "', `name` = '" . $this->db->escape($name) . "', `code` = '" . $this->db->escape($code) . "', `author` = '" . $this->db->escape($author) . "', `version` = '" . $this->db->escape($version) . "', `link` = '" . $this->db->escape($link) . "', `xml` = '" . $this->db->escape(file_get_contents($xml_path)) . "', `status` = 1, `date_added` = NOW()");
	}

	private function cleanupTemp(string $dir): void {
		$this->recursiveRmdir($dir);
	}

	private function recursiveRmdir(string $dir): void {
		if (!is_dir($dir)) {
			return;
		}

		$items = array_diff(scandir($dir), array('.', '..'));

		foreach ($items as $item) {
			$path = $dir . '/' . $item;

			if (is_dir($path)) {
				$this->recursiveRmdir($path);
			} else {
				unlink($path);
			}
		}

		rmdir($dir);
	}

	private function clearModificationCache(): void {
		$files = glob(DIR_MODIFICATION . '*');

		foreach ($files as $file) {
			if (is_file($file) && basename($file) !== 'index.html') {
				unlink($file);
			}
		}
	}

	/**
	 * Runs the add-on's `update` hook after its package was replaced.
	 *
	 * Opcache keeps a compiled script for up to `opcache.revalidate_freq`
	 * seconds, so without the invalidation the freshly unpacked controller could
	 * still be the previous version — one that may not implement `update()` at
	 * all, which would silently skip the re-arm step.
	 *
	 * The hook is optional: an add-on without `update()` answers with a missing
	 * method, which the loader turns into `null`.
	 *
	 * @param string $type extension type (module, payment, shipping, theme, ...)
	 * @param string $code extension code
	 * @param array<string, mixed> $context from/to versions + temp upload token
	 * @return string empty on success, the failure message otherwise
	 */
	private function runUpdateHook(string $type, string $code, array $context): string {
		$file = DIR_APPLICATION . 'controller/extension/' . $type . '/' . $code . '.php';

		if (is_file($file) && function_exists('opcache_invalidate')) {
			@opcache_invalidate($file, true);
		}

		try {
			$result = $this->load->controller('extension/' . $type . '/' . $code . '/update', $context);
		} catch (\Throwable $e) {
			$this->log->write('Extension Store update: ' . $type . '/' . $code . ' update hook failed — ' . get_class($e) . ': ' . $e->getMessage());

			return $e->getMessage();
		}

		if ($result instanceof \Exception) {
			$this->log->write('Extension Store update: ' . $type . '/' . $code . ' update hook returned an error — ' . $result->getMessage());

			return $result->getMessage();
		}

		return '';
	}
}

/**
 * Raised for user-facing install/update validation failures (package mismatch,
 * unsupported type, missing controller, unsupported platform version). The
 * message is shown to the admin instead of the generic download error.
 */
class DockercartStoreInstallException extends \RuntimeException {
}
