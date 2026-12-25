<?php
class ControllerMarketingHolidaySale extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('marketing/holiday_sale');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('marketing/holiday_sale');

		$this->getList();
	}

	public function add() {
		$this->load->language('marketing/holiday_sale');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('marketing/holiday_sale');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validateForm()) {
			$data = $this->parsePost();
			$holiday_sale_id = $this->model_marketing_holiday_sale->addHolidaySale($data);

			$this->applyCampaign($holiday_sale_id, $data);

			$this->session->data['success'] = $this->language->get('text_success');

			$url = $this->listUrl();

			$this->response->redirect($this->url->link('marketing/holiday_sale', 'user_token=' . $this->session->data['user_token'] . $url, true));
		}

		$this->getForm();
	}

	public function edit() {
		$this->load->language('marketing/holiday_sale');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('marketing/holiday_sale');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validateForm()) {
			$data = $this->parsePost();
			$holiday_sale_id = (int)$this->request->get['holiday_sale_id'];

			$this->model_marketing_holiday_sale->editHolidaySale($holiday_sale_id, $data);

			$this->applyCampaign($holiday_sale_id, $data);

			$this->session->data['success'] = $this->language->get('text_success');

			$url = $this->listUrl();

			$this->response->redirect($this->url->link('marketing/holiday_sale', 'user_token=' . $this->session->data['user_token'] . $url, true));
		}

		$this->getForm();
	}

	public function delete() {
		$this->load->language('marketing/holiday_sale');

		$this->load->model('marketing/holiday_sale');

		if (isset($this->request->post['selected']) && $this->validateDelete()) {
			$library = $this->library();

			foreach ($this->request->post['selected'] as $holiday_sale_id) {
				$library->removeGenerated((int)$holiday_sale_id);
				$this->model_marketing_holiday_sale->deleteHolidaySale((int)$holiday_sale_id);
			}

			$this->session->data['success'] = $this->language->get('text_success');

			$url = $this->listUrl();

			$this->response->redirect($this->url->link('marketing/holiday_sale', 'user_token=' . $this->session->data['user_token'] . $url, true));
		}

		$this->getList();
	}

	/**
	 * Clone a campaign (same discount/rules, empty period) and open it for
	 * editing — the yearly re-run of the same holiday.
	 */
	public function copy() {
		$this->load->language('marketing/holiday_sale');

		$this->load->model('marketing/holiday_sale');

		if (isset($this->request->get['holiday_sale_id']) && $this->validateDelete()) {
			$copy_id = $this->model_marketing_holiday_sale->copyHolidaySale((int)$this->request->get['holiday_sale_id']);

			if ($copy_id > 0) {
				$this->session->data['success'] = $this->language->get('text_success');

				$this->response->redirect($this->url->link('marketing/holiday_sale/edit', 'user_token=' . $this->session->data['user_token'] . '&holiday_sale_id=' . $copy_id, true));
			}
		}

		$this->getList();
	}

	/**
	 * Re-materialise one campaign from today's prices/rules.
	 */
	public function reapply() {
		$this->load->language('marketing/holiday_sale');

		$this->load->model('marketing/holiday_sale');

		if (isset($this->request->get['holiday_sale_id']) && $this->validateDelete()) {
			$holiday_sale_id = (int)$this->request->get['holiday_sale_id'];
			$sale = $this->model_marketing_holiday_sale->getHolidaySale($holiday_sale_id);

			if ($sale) {
				$counts = $this->applyCampaign($holiday_sale_id, $sale);

				$this->session->data['success'] = sprintf(
					$this->language->get('text_reapplied'),
					(int)($counts['products'] ?? 0),
					(int)($counts['applied'] ?? 0)
				);
			}

			$url = $this->listUrl();

			$this->response->redirect($this->url->link('marketing/holiday_sale', 'user_token=' . $this->session->data['user_token'] . $url, true));
		}

		$this->getList();
	}

	/**
	 * AJAX dry-run for the form's preview block: counts against the posted
	 * (unsaved) rules, writes nothing.
	 */
	public function preview() {
		$this->load->language('marketing/holiday_sale');

		$json = array('error' => $this->language->get('error_preview'));

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->user->hasPermission('access', 'marketing/holiday_sale')) {
			$data = $this->parsePost();

			if (\Dockercart\Catalog\HolidaySales::isValidDiscount($data['discount_type'], (float)$data['discount_value'])) {
				$json = $this->library()->previewRules($data, $this->rulesFromData($data));
			} else {
				$json = array('error' => $this->language->get('error_discount'));
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * AJAX: enabled variants of one product, for the per-variant selects in
	 * the manual include/exclude wells.
	 */
	public function variants() {
		$json = array();

		if ($this->user->hasPermission('access', 'marketing/holiday_sale') && isset($this->request->get['product_id'])) {
			$this->load->model('catalog/product_configurable');

			foreach ($this->model_catalog_product_configurable->getVariants((int)$this->request->get['product_id']) as $variant) {
				$parts = array();

				foreach ((array)($variant['values'] ?? array()) as $value) {
					if (!empty($value['name'])) {
						$parts[] = $value['name'];
					}
				}

				$label = $parts ? implode(' / ', $parts) : ('#' . (int)$variant['variant_id']);

				if (!empty($variant['sku'])) {
					$label .= ' (' . $variant['sku'] . ')';
				}

				$json[] = array(
					'variant_id' => (int)$variant['variant_id'],
					'label'      => $label,
				);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * GET: the fill-in CSV template for the manual product list.
	 */
	public function templateCsv() {
		$this->load->language('marketing/holiday_sale');

		if (!$this->user->hasPermission('access', 'marketing/holiday_sale')) {
			$this->response->redirect($this->url->link('error/permission', 'user_token=' . $this->session->data['user_token'], true));

			return;
		}

		$this->sendCsv(\Dockercart\Admin\HolidaySaleCsv::templateCsv(), 'holiday-sale-template');
	}

	/**
	 * GET: the campaign's current manual list as CSV (same format the
	 * import reads back, so a list can round-trip through a spreadsheet).
	 */
	public function exportProducts() {
		$this->load->language('marketing/holiday_sale');
		$this->load->model('marketing/holiday_sale');

		if (!$this->user->hasPermission('access', 'marketing/holiday_sale')) {
			$this->response->redirect($this->url->link('error/permission', 'user_token=' . $this->session->data['user_token'], true));

			return;
		}

		$holiday_sale_id = isset($this->request->get['holiday_sale_id']) ? (int)$this->request->get['holiday_sale_id'] : 0;
		$rules = $holiday_sale_id > 0 ? $this->model_marketing_holiday_sale->getProductRules($holiday_sale_id) : array();
		$product_ids = array_map(static function ($row) {
			return (int)$row['product_id'];
		}, $rules);
		$skus = $this->model_marketing_holiday_sale->getProductSkus($product_ids);
		$variant_skus = $this->model_marketing_holiday_sale->getVariantSkus($product_ids);

		$variant_labels = array();

		foreach ($rules as $rule) {
			$product_id = (int)$rule['product_id'];

			if ((int)$rule['variant_id'] > 0 && !isset($variant_labels[$product_id])) {
				$variant_labels[$product_id] = array();

				foreach ($this->variantOptions($product_id) as $option) {
					$variant_labels[$product_id][(int)$option['variant_id']] = $option['label'];
				}
			}
		}

		$rows = array();

		foreach ($rules as $rule) {
			$product_id = (int)$rule['product_id'];
			$variant_id = (int)$rule['variant_id'];

			$rows[] = array(
				'sku'           => $skus[$product_id] ?? '',
				'name'          => (string)($rule['name'] ?? ''),
				'variant_sku'   => $variant_id > 0 ? ($variant_skus[$product_id][$variant_id] ?? '') : '',
				'variant_label' => $variant_id > 0 ? ($variant_labels[$product_id][$variant_id] ?? '') : '',
				'mode'          => (int)$rule['mode'],
			);
		}

		$this->sendCsv(\Dockercart\Admin\HolidaySaleCsv::productsCsv($rows), 'holiday-sale-products');
	}

	/**
	 * POST (multipart): validate an uploaded product-list CSV and return
	 * its rows for the form's wells. Nothing is written here — the operator
	 * reviews the imported list in the form and saves the campaign as
	 * usual. All-or-nothing: one bad line rejects the whole file, with the
	 * line number, so a 300-row file takes one round trip to fix.
	 */
	public function importProducts() {
		$this->load->language('marketing/holiday_sale');

		$json = array('success' => false, 'message' => '', 'errors' => array(), 'rows' => array());

		if (!$this->user->hasPermission('modify', 'marketing/holiday_sale')) {
			$json['message'] = $this->language->get('error_permission');
		} else {
			$json = $this->importProductFile();
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
	}

	/**
	 * @return array<string,mixed>
	 */
	private function importProductFile() {
		$file = $this->readHolidayCsvUpload();

		if (isset($file['error'])) {
			return array('success' => false, 'message' => $file['error'], 'errors' => array($file['error']), 'rows' => array());
		}

		$header = $file['header'];
		$errors = array();
		$rows = array();
		$seen = array();
		$modes = array();
		$names = array();
		$variants_by_product = array();
		$language_id = (int)$this->config->get('config_language_id');

		foreach ($file['rows'] as $line => $cells) {
			$parsed = \Dockercart\Admin\HolidaySaleCsv::productRow($header, $cells);

			if ($parsed['error'] !== null) {
				$errors[] = $this->csvLineError($line, 'error_csv_' . $parsed['error'], $parsed['value']);
				continue;
			}

			$resolved = $this->resolveCsvArticles((string)$parsed['sku'], (string)$parsed['variant_sku']);

			if ($resolved['error'] !== null) {
				$errors[] = $this->csvLineError($line, 'error_csv_' . $resolved['error'], $resolved['value']);
				continue;
			}

			$product_id = (int)$resolved['product_id'];
			$variant_id = (int)$resolved['variant_id'];

			$key = $product_id . ':' . $variant_id;
		$mode = (int)$parsed['mode'];

		if (isset($modes[$key]) && $modes[$key] !== $mode) {
			$errors[] = $this->csvLineError($line, 'error_csv_conflicting_mode', (string)$product_id);
			continue;
		}

		$modes[$key] = $mode;

		if (isset($seen[$key . ':' . $mode])) {
			continue;
		}

		$seen[$key . ':' . $mode] = true;

		if (!isset($names[$product_id])) {
			$query = $this->db->query("SELECT `name` FROM `" . DB_PREFIX . "product_description` WHERE `product_id` = '" . $product_id . "' AND `language_id` = '" . $language_id . "' LIMIT 1");
			$names[$product_id] = $query->num_rows ? (string)$query->row['name'] : ('#' . $product_id);
		}

		if (!isset($variants_by_product[$product_id])) {
			$variants_by_product[$product_id] = $this->variantOptions($product_id);
		}

		$rows[] = array(
			'product_id' => $product_id,
			'variant_id' => $variant_id,
			'mode'       => $mode,
			'name'       => $names[$product_id],
			'variants'   => $variants_by_product[$product_id],
		);
	}

		if ($errors) {
			return array(
				'success' => false,
				'message' => $this->language->get('error_import_nothing_applied'),
				'errors'  => $errors,
				'rows'    => array(),
			);
		}

		return array(
			'success' => true,
			'message' => sprintf($this->language->get('text_import_done'), count($rows)),
			'errors'  => array(),
			'rows'    => $rows,
		);
	}

	/**
	 * Resolve a CSV row's articles to (product_id, variant_id). The file
	 * carries SKUs only: a product sku must match exactly one product, a
	 * variant sku is looked up inside that product — or on its own when
	 * the row names no product, in which case it must match exactly one
	 * variant in the catalogue.
	 *
	 * @return array{product_id:int,variant_id:int,error:string|null,value:string}
	 */
	private function resolveCsvArticles($sku, $variant_sku) {
		$empty = array('product_id' => 0, 'variant_id' => 0, 'error' => null, 'value' => '');

		if ($sku !== '') {
			$query = $this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "product` WHERE `sku` = '" . $this->db->escape($sku) . "'");

			if (!$query->num_rows) {
				$empty['error'] = 'sku_not_found';
				$empty['value'] = $sku;

				return $empty;
			}

			if ($query->num_rows > 1) {
				$empty['error'] = 'sku_ambiguous';
				$empty['value'] = $sku;

				return $empty;
			}

			$product_id = (int)$query->row['product_id'];
			$empty['product_id'] = $product_id;

			if ($variant_sku === '') {
				return $empty;
			}

			$query = $this->db->query("SELECT `variant_id` FROM `" . DB_PREFIX . "product_variant` WHERE `product_id` = '" . $product_id . "' AND `sku` = '" . $this->db->escape($variant_sku) . "'");

			if (!$query->num_rows) {
				$empty['error'] = 'variant_not_found';
				$empty['value'] = $variant_sku;

				return $empty;
			}

			if ($query->num_rows > 1) {
				$empty['error'] = 'variant_sku_ambiguous';
				$empty['value'] = $variant_sku;

				return $empty;
			}

			$empty['variant_id'] = (int)$query->row['variant_id'];

			return $empty;
		}

		$query = $this->db->query("SELECT `variant_id`, `product_id` FROM `" . DB_PREFIX . "product_variant` WHERE `sku` = '" . $this->db->escape($variant_sku) . "'");

		if (!$query->num_rows) {
			$empty['error'] = 'variant_sku_not_found';
			$empty['value'] = $variant_sku;

			return $empty;
		}

		if ($query->num_rows > 1) {
			$empty['error'] = 'variant_sku_ambiguous';
			$empty['value'] = $variant_sku;

			return $empty;
		}

		$empty['product_id'] = (int)$query->row['product_id'];
		$empty['variant_id'] = (int)$query->row['variant_id'];

		return $empty;
	}

	/**
	 * Read + validate the uploaded CSV shell (the rows are parsed by
	 * `HolidaySaleCsv::productRow()`): upload ok, size ceiling, UTF-8,
	 * a product-identifying header column, blank lines skipped, row ceiling.
	 *
	 * @return array<string,mixed>
	 */
	private function readHolidayCsvUpload() {
		$file = $this->request->files['file'] ?? null;

		if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name'] ?? ''))) {
			return array('error' => $this->language->get('error_import_upload'));
		}

		if ((int)($file['size'] ?? 0) > \Dockercart\Admin\HolidaySaleCsv::MAX_BYTES) {
			$limit = (int)(\Dockercart\Admin\HolidaySaleCsv::MAX_BYTES / 1048576);

			return array('error' => sprintf($this->language->get('error_import_size'), $limit));
		}

		$handle = fopen((string)$file['tmp_name'], 'r');

		if ($handle === false) {
			return array('error' => $this->language->get('error_import_upload'));
		}

		$header = null;
		$rows = array();
		$line = 0;

		while (($cells = fgetcsv($handle, 0, ',', '"', '')) !== false) {
			$line++;

			if (!is_array($cells)) {
				continue;
			}

			if (!mb_check_encoding(implode('', $cells), 'UTF-8')) {
				fclose($handle);

				return array('error' => sprintf($this->language->get('error_import_encoding'), $line));
			}

			if ($header === null) {
				$header = \Dockercart\Admin\HolidaySaleCsv::headerMap($cells);

				if (!\Dockercart\Admin\HolidaySaleCsv::hasSkuColumn($header)) {
					fclose($handle);

					return array('error' => $this->language->get('error_import_header'));
				}

				continue;
			}

			if (\Dockercart\Admin\HolidaySaleCsv::isBlank($cells)) {
				continue;
			}

			if (count($rows) >= \Dockercart\Admin\HolidaySaleCsv::MAX_ROWS) {
				fclose($handle);

				return array('error' => sprintf($this->language->get('error_import_too_many'), \Dockercart\Admin\HolidaySaleCsv::MAX_ROWS));
			}

			$rows[$line] = $cells;
		}

		fclose($handle);

		if ($header === null || !$rows) {
			return array('error' => $this->language->get('error_import_empty'));
		}

		return array('header' => $header, 'rows' => $rows);
	}

	/**
	 * "Line 12: …" with the offending cell substituted when the string takes it.
	 *
	 * @param int    $line
	 * @param string $key
	 * @param string $value
	 */
	private function csvLineError($line, $key, $value) {
		$message = (string)$this->language->get($key);

		if (strpos($message, '%s') !== false) {
			$message = sprintf($message, $value);
		}

		return sprintf((string)$this->language->get('error_import_line'), $line, $message);
	}

	/**
	 * Send a CSV download (timestamped filename, like the compare panel).
	 *
	 * @param string $csv
	 * @param string $slug
	 */
	private function sendCsv($csv, $slug) {
		$this->response->addHeader('Content-Type: text/csv; charset=utf-8');
		$this->response->addHeader('Content-Disposition: attachment; filename="' . $slug . '-' . date('Ymd-His') . '.csv"');
		$this->response->setOutput($csv);
	}

	protected function getList() {
		if (isset($this->request->get['sort'])) {
			$sort = $this->request->get['sort'];
		} else {
			$sort = 'hs.date_start';
		}

		$order = isset($this->request->get['order']) ? $this->request->get['order'] : 'ASC';
		$page = isset($this->request->get['page']) ? (int)$this->request->get['page'] : 1;

		$url = $this->listUrl();

		$data['add'] = $this->url->link('marketing/holiday_sale/add', 'user_token=' . $this->session->data['user_token'] . $url, true);
		$data['delete'] = $this->url->link('marketing/holiday_sale/delete', 'user_token=' . $this->session->data['user_token'] . $url, true);
		$data['text_list_subtitle'] = $this->language->get('text_list_subtitle');

		$filter_data = array(
			'sort'  => $sort,
			'order' => $order,
			'start' => ($page - 1) * $this->config->get('config_limit_admin'),
			'limit' => $this->config->get('config_limit_admin'),
		);

		$total = $this->model_marketing_holiday_sale->getTotalHolidaySales();
		$results = $this->model_marketing_holiday_sale->getHolidaySales($filter_data);
		$library = $this->library();
		$now = time();

		$data['holiday_sales'] = array();

		foreach ($results as $result) {
			$state = \Dockercart\Catalog\HolidaySales::state($result, $now);
			$holiday_sale_id = (int)$result['holiday_sale_id'];

			$data['holiday_sales'][] = array(
				'holiday_sale_id' => $holiday_sale_id,
				'name'            => $result['name'] !== null && $result['name'] !== '' ? $result['name'] : ('#' . $holiday_sale_id),
				'discount'        => $this->discountText($result),
				'date_start'      => $result['date_start'] ? date($this->language->get('date_format_short'), strtotime($result['date_start'])) : '-',
				'date_end'        => $result['date_end'] ? date($this->language->get('date_format_short'), strtotime($result['date_end'])) : '-',
				'state'           => $state,
				'state_text'      => $this->language->get('state_' . $state),
				'status'          => $result['status'] ? $this->language->get('text_enabled') : $this->language->get('text_disabled'),
				'products'        => $library->productCount($holiday_sale_id),
				'edit'            => $this->url->link('marketing/holiday_sale/edit', 'user_token=' . $this->session->data['user_token'] . '&holiday_sale_id=' . $holiday_sale_id . $url, true),
				'copy'            => $this->url->link('marketing/holiday_sale/copy', 'user_token=' . $this->session->data['user_token'] . '&holiday_sale_id=' . $holiday_sale_id . $url, true),
				'reapply'         => $this->url->link('marketing/holiday_sale/reapply', 'user_token=' . $this->session->data['user_token'] . '&holiday_sale_id=' . $holiday_sale_id . $url, true),
				'storefront'      => defined('HTTP_CATALOG') ? $this->publicStorefrontBaseUrl() . 'index.php?route=product/holiday_sale&holiday_sale_id=' . $holiday_sale_id : '',
			);
		}

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : (isset($this->session->data['error']) ? $this->session->data['error'] : '');

		if (isset($this->session->data['error'])) {
			unset($this->session->data['error']);
		}

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];
			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		$data['selected'] = isset($this->request->post['selected']) ? (array)$this->request->post['selected'] : array();

		$url_order = '';

		if ($order == 'ASC') {
			$url_order .= '&order=DESC';
		} else {
			$url_order .= '&order=ASC';
		}

		if (isset($this->request->get['page'])) {
			$url_order .= '&page=' . $this->request->get['page'];
		}

		$data['sort_name'] = $this->url->link('marketing/holiday_sale', 'user_token=' . $this->session->data['user_token'] . '&sort=hsd.name' . $url_order, true);
		$data['sort_date_start'] = $this->url->link('marketing/holiday_sale', 'user_token=' . $this->session->data['user_token'] . '&sort=hs.date_start' . $url_order, true);
		$data['sort_date_end'] = $this->url->link('marketing/holiday_sale', 'user_token=' . $this->session->data['user_token'] . '&sort=hs.date_end' . $url_order, true);
		$data['sort_status'] = $this->url->link('marketing/holiday_sale', 'user_token=' . $this->session->data['user_token'] . '&sort=hs.sort_order' . $url_order, true);

		$pagination = new Pagination();
		$pagination->total = $total;
		$pagination->page = $page;
		$pagination->limit = $this->config->get('config_limit_admin');
		$pagination->url = $this->url->link('marketing/holiday_sale', 'user_token=' . $this->session->data['user_token'] . $this->listUrl() . '&page={page}', true);

		$data['pagination'] = $pagination->render();
		$data['results'] = $pagination->renderResults($this->language->get('text_pagination'));

		$data['sort'] = $sort;
		$data['order'] = $order;

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('marketing/holiday_sale_list', $data));
	}

	protected function getForm() {
		$data['text_form_subtitle'] = !isset($this->request->get['holiday_sale_id'])
			? $this->language->get('text_add_subtitle')
			: $this->language->get('text_edit_subtitle');
		$data['text_card'] = $this->language->get('text_card');
		$data['text_rules_card'] = $this->language->get('text_rules_card');
		$data['text_badge_card'] = $this->language->get('text_badge_card');
		$data['text_parameters_card'] = $this->language->get('text_parameters_card');
		$data['text_preview'] = $this->language->get('text_preview');
		$data['text_preview_hint'] = $this->language->get('help_preview');

		$data['user_token'] = $this->session->data['user_token'];

		$holiday_sale_id = isset($this->request->get['holiday_sale_id']) ? (int)$this->request->get['holiday_sale_id'] : 0;
		$data['holiday_sale_id'] = $holiday_sale_id;

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
		$data['error_name'] = isset($this->error['name']) ? $this->error['name'] : array();
		$data['error_date_start'] = isset($this->error['date_start']) ? $this->error['date_start'] : '';
		$data['error_date_end'] = isset($this->error['date_end']) ? $this->error['date_end'] : '';
		$data['error_discount'] = isset($this->error['discount']) ? $this->error['discount'] : '';

		$url = $this->listUrl();

		if (!$holiday_sale_id) {
			$data['action'] = $this->url->link('marketing/holiday_sale/add', 'user_token=' . $this->session->data['user_token'] . $url, true);
		} else {
			$data['action'] = $this->url->link('marketing/holiday_sale/edit', 'user_token=' . $this->session->data['user_token'] . '&holiday_sale_id=' . $holiday_sale_id . $url, true);
		}

		$data['cancel'] = $this->url->link('marketing/holiday_sale', 'user_token=' . $this->session->data['user_token'] . $url, true);
		$data['template_csv'] = $this->url->link('marketing/holiday_sale/templateCsv', 'user_token=' . $this->session->data['user_token'], true);
		$data['export_csv'] = $holiday_sale_id ? $this->url->link('marketing/holiday_sale/exportProducts', 'user_token=' . $this->session->data['user_token'] . '&holiday_sale_id=' . $holiday_sale_id, true) : '';
		$data['import_csv_url'] = $this->url->link('marketing/holiday_sale/importProducts', 'user_token=' . $this->session->data['user_token'], true);

		$sale_info = array();

		if ($holiday_sale_id && $this->request->server['REQUEST_METHOD'] != 'POST') {
			$sale_info = $this->model_marketing_holiday_sale->getHolidaySale($holiday_sale_id) ?: array();
		}

		$this->load->model('localisation/language');
		$data['languages'] = $this->model_localisation_language->getLanguages();

		// Occasion presets: localised names by language id, the next period
		// and the suggested badge. The form applies them client-side; all
		// values stay editable before saving.
		$data['holiday_presets'] = array();
		$now = new \DateTimeImmutable();
		$admin_language_id = (int)$this->config->get('config_language_id');

		foreach (\Dockercart\Catalog\HolidaySales::presetIds() as $preset_id) {
			$period = \Dockercart\Catalog\HolidaySales::presetPeriod($preset_id, $now);
			$badge = \Dockercart\Catalog\HolidaySales::PRESET_BADGES[$preset_id] ?? array('style' => '', 'icon' => '');
			$names_by_code = \Dockercart\Catalog\HolidaySales::PRESET_NAMES[$preset_id];
			$names = array();

			foreach ($data['languages'] as $language) {
				$names[(int)$language['language_id']] = $names_by_code[$language['code']] ?? ($names_by_code['en-gb'] ?? $preset_id);
			}

			$data['holiday_presets'][] = array(
				'id'          => $preset_id,
				'label'       => $names[$admin_language_id] ?? ($names_by_code['en-gb'] ?? $preset_id),
				'names'       => $names,
				'date_start'  => $period ? date('Y-m-d\\TH:i', strtotime($period['start'])) : '',
				'date_end'    => $period ? date('Y-m-d\\TH:i', strtotime($period['end'])) : '',
				'badge_style' => $badge['style'],
				'badge_icon'  => $badge['icon'],
			);
		}

		$posted = $this->request->server['REQUEST_METHOD'] == 'POST';

		if ($posted && isset($this->request->post['holiday_sale'])) {
			$data['holiday_sale'] = $this->request->post['holiday_sale'];
		} elseif ($holiday_sale_id) {
			$data['holiday_sale'] = $this->model_marketing_holiday_sale->getDescriptions($holiday_sale_id);
		} else {
			$data['holiday_sale'] = array();
		}

		$data['holiday_sale_name'] = '';

		if ($holiday_sale_id && isset($data['holiday_sale'][(int)$this->config->get('config_language_id')]['name'])) {
			$data['holiday_sale_name'] = $data['holiday_sale'][(int)$this->config->get('config_language_id')]['name'];
		}

		$data['date_start'] = $posted && isset($this->request->post['date_start'])
			? $this->request->post['date_start']
			: ($sale_info['date_start'] ?? '');
		$data['date_end'] = $posted && isset($this->request->post['date_end'])
			? $this->request->post['date_end']
			: ($sale_info['date_end'] ?? '');
		$data['date_start_value'] = $this->datetimeLocal($data['date_start']);
		$data['date_end_value'] = $this->datetimeLocal($data['date_end']);

		$data['discount_type'] = $posted && isset($this->request->post['discount_type'])
			? $this->request->post['discount_type']
			: ($sale_info['discount_type'] ?? \Dockercart\Catalog\HolidaySales::TYPE_PERCENT);
		$data['discount_value'] = $posted && isset($this->request->post['discount_value'])
			? $this->request->post['discount_value']
			: ($sale_info['discount_value'] ?? '');
		$data['priority'] = $posted && isset($this->request->post['priority'])
			? $this->request->post['priority']
			: ($sale_info['priority'] ?? \Dockercart\Catalog\HolidaySales::SPECIAL_PRIORITY);
		$data['status'] = $posted
			? (!empty($this->request->post['status']) ? 1 : 0)
			: (isset($sale_info['status']) ? (int)$sale_info['status'] : 1);
		$data['sort_order'] = $posted && isset($this->request->post['sort_order'])
			? $this->request->post['sort_order']
			: ($sale_info['sort_order'] ?? 0);

		$data['badge_style'] = $posted && isset($this->request->post['badge_style'])
			? $this->request->post['badge_style']
			: ($sale_info['badge_style'] ?? \Dockercart\Catalog\HolidaySales::BADGE_STYLE_DEFAULT);
		$data['badge_icon'] = $posted && isset($this->request->post['badge_icon'])
			? $this->request->post['badge_icon']
			: ($sale_info['badge_icon'] ?? \Dockercart\Catalog\HolidaySales::BADGE_ICON_DEFAULT);

		$data['badge_styles'] = array();

		foreach (\Dockercart\Catalog\HolidaySales::BADGE_STYLES as $style_key => $style_class) {
			$data['badge_styles'][] = array(
				'key'   => $style_key,
				'class' => $style_class,
				'label' => $this->language->get('text_badge_style_' . $style_key),
			);
		}
		$data['badge_icons'] = \Dockercart\Catalog\HolidaySales::BADGE_ICONS;
		$data['badge_default_name'] = $this->language->get('text_badge_preview');

		if ($posted && isset($this->request->post['category_id'])) {
			$category_ids = array_map('intval', (array)$this->request->post['category_id']);
		} elseif ($holiday_sale_id) {
			$category_ids = $this->model_marketing_holiday_sale->getCategoryIds($holiday_sale_id);
		} else {
			$category_ids = array();
		}

		$this->load->model('catalog/category');

		$data['holiday_sale_category'] = array();

		foreach ($category_ids as $category_id) {
			$category_info = $this->model_catalog_category->getCategory($category_id);

			if ($category_info) {
				$data['holiday_sale_category'][] = array(
					'category_id' => $category_info['category_id'],
					'name'        => ($category_info['path'] ? $category_info['path'] . ' > ' : '') . $category_info['name'],
				);
			}
		}

		if ($posted && isset($this->request->post['manufacturer_id'])) {
			$manufacturer_ids = array_map('intval', (array)$this->request->post['manufacturer_id']);
		} elseif ($holiday_sale_id) {
			$manufacturer_ids = $this->model_marketing_holiday_sale->getManufacturerIds($holiday_sale_id);
		} else {
			$manufacturer_ids = array();
		}

		$data['manufacturers'] = array();

		foreach ($this->model_marketing_holiday_sale->getManufacturers() as $manufacturer) {
			$data['manufacturers'][] = array(
				'manufacturer_id' => (int)$manufacturer['manufacturer_id'],
				'name'            => $manufacturer['name'],
				'selected'        => in_array((int)$manufacturer['manufacturer_id'], $manufacturer_ids, true),
			);
		}

		// Manual include/exclude wells as parallel product/variant arrays.
		if ($posted) {
			$parsed = isset($this->request->post['include_product']) ? $this->parsePost() : null;
			$rules = $parsed ? $parsed['product_rules'] : array();
		} elseif ($holiday_sale_id) {
			$rules = $this->model_marketing_holiday_sale->getProductRules($holiday_sale_id);
		} else {
			$rules = array();
		}

		$this->load->model('catalog/product');
		$this->load->model('catalog/product_configurable');

		$data['include_products'] = array();
		$data['exclude_products'] = array();

		foreach ($rules as $rule) {
			$item = array(
				'product_id' => (int)$rule['product_id'],
				'variant_id' => (int)$rule['variant_id'],
				'name'       => $rule['name'] ?? '',
				'variants'   => $this->variantOptions((int)$rule['product_id']),
			);

			if (!empty($item['name'])) {
				// keep
			} else {
				$product_info = $this->model_catalog_product->getProduct((int)$rule['product_id']);
				$item['name'] = $product_info ? $product_info['name'] : ('#' . (int)$rule['product_id']);
			}

			if ((int)($rule['mode'] ?? 1) === 0) {
				$data['exclude_products'][] = $item;
			} else {
				$data['include_products'][] = $item;
			}
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('marketing/holiday_sale_form', $data));
	}

	protected function validateForm() {
		if (!$this->user->hasPermission('modify', 'marketing/holiday_sale')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		$default_language_id = (int)$this->config->get('config_language_id');
		$name = isset($this->request->post['holiday_sale'][$default_language_id]['name'])
			? trim((string)$this->request->post['holiday_sale'][$default_language_id]['name'])
			: '';

		if (utf8_strlen($name) < 1 || utf8_strlen($name) > 128) {
			$this->error['name'][$default_language_id] = $this->language->get('error_name');
		}

		$start = isset($this->request->post['date_start']) ? strtotime(str_replace('T', ' ', (string)$this->request->post['date_start'])) : false;
		$end = isset($this->request->post['date_end']) ? strtotime(str_replace('T', ' ', (string)$this->request->post['date_end'])) : false;

		if ($start === false || $start <= 0) {
			$this->error['date_start'] = $this->language->get('error_date_start');
		}

		if ($end === false || $end <= 0) {
			$this->error['date_end'] = $this->language->get('error_date_end');
		}

		if ($start && $end && $end <= $start) {
			$this->error['date_end'] = $this->language->get('error_date_end');
		}

		$type = isset($this->request->post['discount_type']) ? (string)$this->request->post['discount_type'] : '';
		$value = isset($this->request->post['discount_value']) ? (float)$this->request->post['discount_value'] : 0.0;

		if (!\Dockercart\Catalog\HolidaySales::isValidDiscount($type, $value)) {
			$this->error['discount'] = $this->language->get('error_discount');
		}

		return !$this->error;
	}

	protected function validateDelete() {
		if (!$this->user->hasPermission('modify', 'marketing/holiday_sale')) {
			$this->error['warning'] = $this->language->get('error_permission');

			return false;
		}

		return true;
	}

	/**
	 * Normalise the posted form into the model's data shape (also used by
	 * preview(), so what previews is exactly what would save).
	 */
	protected function parsePost() {
		$post = $this->request->post;

		$type = isset($post['discount_type']) && in_array($post['discount_type'], array('percent', 'fixed'), true)
			? (string)$post['discount_type']
			: 'percent';

		$style = isset($post['badge_style']) ? (string)$post['badge_style'] : '';

		if (!isset(\Dockercart\Catalog\HolidaySales::BADGE_STYLES[$style])) {
			$style = \Dockercart\Catalog\HolidaySales::BADGE_STYLE_DEFAULT;
		}

		$icon = isset($post['badge_icon']) ? (string)$post['badge_icon'] : '';

		// The icon is optional: an explicit empty choice stays empty.
		if ($icon !== '' && !in_array($icon, \Dockercart\Catalog\HolidaySales::BADGE_ICONS, true)) {
			$icon = \Dockercart\Catalog\HolidaySales::BADGE_ICON_DEFAULT;
		}

		$product_rules = array();

		foreach (array(1 => 'include', 0 => 'exclude') as $mode => $prefix) {
			$product_ids = isset($post[$prefix . '_product']) ? (array)$post[$prefix . '_product'] : array();
			$variant_ids = isset($post[$prefix . '_variant']) ? (array)$post[$prefix . '_variant'] : array();

			foreach ($product_ids as $index => $product_id) {
				$product_id = (int)$product_id;

				if ($product_id <= 0) {
					continue;
				}

				$product_rules[] = array(
					'product_id' => $product_id,
					'variant_id' => isset($variant_ids[$index]) ? (int)$variant_ids[$index] : 0,
					'mode'       => $mode,
				);
			}
		}

		// De-duplicate identical rows (the JS well can re-add one item).
		$seen = array();
		$unique_rules = array();

		foreach ($product_rules as $rule) {
			$key = $rule['product_id'] . ':' . $rule['variant_id'] . ':' . $rule['mode'];

			if (!isset($seen[$key])) {
				$seen[$key] = true;
				$unique_rules[] = $rule;
			}
		}

		return array(
			'date_start'      => $this->normalizeDatetime($post['date_start'] ?? ''),
			'date_end'        => $this->normalizeDatetime($post['date_end'] ?? ''),
			'discount_type'   => $type,
			'discount_value'  => isset($post['discount_value']) ? (float)$post['discount_value'] : 0,
			'priority'        => isset($post['priority']) && (int)$post['priority'] > 0 ? (int)$post['priority'] : \Dockercart\Catalog\HolidaySales::SPECIAL_PRIORITY,
			'status'          => !empty($post['status']) ? 1 : 0,
			'badge_style'     => $style,
			'badge_icon'      => $icon,
			'sort_order'      => isset($post['sort_order']) ? (int)$post['sort_order'] : 0,
			'holiday_sale'    => isset($post['holiday_sale']) ? (array)$post['holiday_sale'] : array(),
			'category_id'     => isset($post['category_id']) ? array_map('intval', (array)$post['category_id']) : array(),
			'manufacturer_id' => isset($post['manufacturer_id']) ? array_map('intval', (array)$post['manufacturer_id']) : array(),
			'product_rules'   => $unique_rules,
		);
	}

	/**
	 * @param array<string, mixed> $data parsePost() shape
	 * @return array{category_ids: array<int, int>, manufacturer_ids: array<int, int>, products: array<int, array<string, mixed>>}
	 */
	protected function rulesFromData(array $data) {
		return array(
			'category_ids'     => (array)($data['category_id'] ?? array()),
			'manufacturer_ids' => (array)($data['manufacturer_id'] ?? array()),
			'products'         => (array)($data['product_rules'] ?? array()),
		);
	}

	/**
	 * @param array<string, mixed> $data
	 * @return array{applied: int, skipped_cheaper: int, skipped_no_price: int, excluded: int, products: int}
	 */
	protected function applyCampaign($holiday_sale_id, array $data) {
		$empty = array('applied' => 0, 'skipped_cheaper' => 0, 'skipped_no_price' => 0, 'excluded' => 0, 'products' => 0);
		$library = $this->library();
		$sale = $library->getSale((int)$holiday_sale_id);

		if (!$sale) {
			// Freshly saved campaign read back through the model ids.
			$sale = $data;
			$sale['holiday_sale_id'] = (int)$holiday_sale_id;
		}

		try {
			if (empty($sale['status'])) {
				$library->removeGenerated((int)$holiday_sale_id);

				return $empty;
			}

			return $library->materialize($sale);
		} catch (\Throwable $e) {
			$this->session->data['error'] = $this->language->get('error_apply');
			$this->log->write('Holiday sale apply failed for #' . (int)$holiday_sale_id . ': ' . $e->getMessage());

			return $empty;
		}
	}

	protected function library() {
		return new \Dockercart\Catalog\HolidaySales($this->registry);
	}

	/**
	 * @return array<int, array{variant_id: int, label: string}>
	 */
	protected function variantOptions($product_id) {
		$options = array();

		if (!isset($this->model_catalog_product_configurable)) {
			$this->load->model('catalog/product_configurable');
		}

		foreach ($this->model_catalog_product_configurable->getVariants((int)$product_id) as $variant) {
			$parts = array();

			foreach ((array)($variant['values'] ?? array()) as $value) {
				if (!empty($value['name'])) {
					$parts[] = $value['name'];
				}
			}

			$options[] = array(
				'variant_id' => (int)$variant['variant_id'],
				'label'      => $parts ? implode(' / ', $parts) : ('#' . (int)$variant['variant_id']),
			);
		}

		return $options;
	}

	protected function discountText($result) {
		if (($result['discount_type'] ?? '') === 'fixed') {
			return '-' . rtrim(rtrim((string)(float)$result['discount_value'], '0'), '.');
		}

		return '-' . rtrim(rtrim((string)(float)$result['discount_value'], '0'), '.') . '%';
	}

	protected function normalizeDatetime($value) {
		$value = str_replace('T', ' ', trim((string)$value));

		if ($value === '') {
			return '0000-00-00 00:00:00';
		}

		$ts = strtotime($value);

		return $ts === false ? '0000-00-00 00:00:00' : date('Y-m-d H:i:s', $ts);
	}

	protected function datetimeLocal($value) {
		$ts = $value ? strtotime((string)$value) : false;

		return $ts ? date('Y-m-d\TH:i', $ts) : '';
	}

	protected function listUrl() {
		$url = '';

		if (isset($this->request->get['sort'])) {
			$url .= '&sort=' . $this->request->get['sort'];
		}

		if (isset($this->request->get['order'])) {
			$url .= '&order=' . $this->request->get['order'];
		}

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . $this->request->get['page'];
		}

		return $url;
	}
}
