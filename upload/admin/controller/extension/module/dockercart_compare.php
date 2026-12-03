<?php
/**
 * "Compare with similar products" — module settings page.
 *
 * Global switches only: the per-category on/off lives on the category form
 * (`oc_category.compare_block`). This page also shows the index statistics and
 * lets the operator rebuild the index without waiting for the nightly task.
 *
 * @package    DockerCart
 * @subpackage Module
 */

declare(strict_types=1);

class ControllerExtensionModuleDockercartCompare extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/dockercart_compare');

		// Captured before the scheduler strings are loaded: that language file
		// carries its own `heading_title` ("Scheduler") and would otherwise
		// overwrite the module title, which is exactly the bug that showed
		// "Планировщик" on this page.
		$heading_title = $this->language->get('heading_title');

		// Preset labels are the scheduler's own strings, so a module form and the
		// scheduler page always call the same schedule the same way.
		$this->load->language('tool/dockercart_scheduler');
		$this->load->model('extension/module/dockercart_compare');
		$this->load->model('setting/setting');

		$this->document->setTitle($heading_title);

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			// editSetting() deletes ALL rows with this code first, so every key the
			// module owns must be present in the payload. A key the browser did not
			// post (an unchecked checkbox, a page rendered before a field existed)
			// would otherwise be dropped and the storefront would silently fall back
			// to a default — same hazard the search module documents.
			foreach (\ModelExtensionModuleDockercartCompare::SETTING_KEYS as $key) {
				if (!isset($this->request->post[$key])) {
					$defaults = array(
						'module_dockercart_compare_status'     => 0,
						'module_dockercart_compare_columns'    => 2,
						'module_dockercart_compare_rows'       => 8,
						'module_dockercart_compare_min_score'  => 0.35,
						'module_dockercart_compare_show_price' => 0,
						'module_dockercart_compare_show_stock' => 0,
						'module_dockercart_compare_show_rating' => 0,
					);

					$this->request->post[$key] = $this->config->has($key) ? $this->config->get($key) : $defaults[$key];
				}
			}

			$shape_changed = $this->shapeChanged();

			$this->model_setting_setting->editSetting('module_dockercart_compare', $this->request->post);

			// `compare_schedule` deliberately carries no `module_` prefix: the
			// schedule belongs to the scheduler task row only, and editSetting()
			// would otherwise persist a second copy in oc_setting.
			if (isset($this->request->post['compare_schedule'])) {
				$this->model_extension_module_dockercart_compare->updateSchedule((string)$this->request->post['compare_schedule']);
			}

			// Attribute rules: `compare_rules[attribute_id]` — deliberately without
			// the `module_` prefix, so editSetting() above cannot persist them in
			// `oc_setting`; the column on `oc_attribute` is the only copy. Saving
			// them invalidates the payloads (the model does that), because a hidden
			// row changes the visible row set.
			if (isset($this->request->post['compare_rules']) && is_array($this->request->post['compare_rules'])) {
				$this->model_extension_module_dockercart_compare->saveAttributeRules($this->request->post['compare_rules']);
			}

			// Unit catalogue: no `module_` prefix — it is its own table, not a
			// store setting that editSetting() would delete on the next save.
			if (!empty($this->request->post['compare_units_reset'])) {
				$this->model_extension_module_dockercart_compare->resetUnits();
			} elseif (isset($this->request->post['compare_units']) && is_array($this->request->post['compare_units'])) {
				$this->model_extension_module_dockercart_compare->saveUnits($this->request->post['compare_units']);
			}

			if ($shape_changed) {
				// Columns/rows/min score are baked into the prepared payloads:
				// drop them (and the block cache) so the new shape is live at once.
				$this->model_extension_module_dockercart_compare->invalidate();
			}

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('extension/module/dockercart_compare', 'user_token=' . $this->session->data['user_token'], true));
		}

		$data['heading_title'] = $heading_title;
		$data['error_warning'] = $this->error['warning'] ?? '';

		$data['action'] = $this->url->link('extension/module/dockercart_compare', 'user_token=' . $this->session->data['user_token'], true);
		$data['cancel'] = $this->buildExtensionBackUrl();
		$data['recalc_url'] = $this->url->link('extension/module/dockercart_compare/recalc', 'user_token=' . $this->session->data['user_token'], true);
		$data['recalc_status_url'] = $this->url->link('extension/module/dockercart_compare/recalc', 'user_token=' . $this->session->data['user_token'] . '&status=1', true);
		$data['category_url'] = $this->url->link('catalog/category', 'user_token=' . $this->session->data['user_token'], true);

		$data['module_dockercart_compare_status'] = $this->configValue('module_dockercart_compare_status', 0);
		$data['module_dockercart_compare_columns'] = $this->configValue('module_dockercart_compare_columns', 2);
		$data['module_dockercart_compare_rows'] = $this->configValue('module_dockercart_compare_rows', 8);
		$data['module_dockercart_compare_min_score'] = $this->configValue('module_dockercart_compare_min_score', 0.35);
		$data['module_dockercart_compare_show_price'] = $this->configValue('module_dockercart_compare_show_price', 1);
		$data['module_dockercart_compare_show_stock'] = $this->configValue('module_dockercart_compare_show_stock', 1);
		$data['module_dockercart_compare_show_rating'] = $this->configValue('module_dockercart_compare_show_rating', 1);

		$data['stats'] = $this->model_extension_module_dockercart_compare->getStats();
		$data['task'] = $this->model_extension_module_dockercart_compare->getTask();

		// Attribute rules panel. `unused=1` shows the attributes no product uses
		// (they would otherwise crowd the list); everything else is filtered
		// client-side, so the panel never needs a round trip per keystroke.
		$show_unused = !empty($this->request->get['unused']);

		$data['compare_rules'] = $this->model_extension_module_dockercart_compare->getAttributeRules(!$show_unused);
		$data['compare_rules_total'] = $this->model_extension_module_dockercart_compare->getAttributeTotal();
		$data['compare_rules_used'] = count($this->model_extension_module_dockercart_compare->getAttributeRules(true));
		$data['compare_show_unused'] = $show_unused;
		$data['compare_unused_url'] = $this->url->link('extension/module/dockercart_compare', 'user_token=' . $this->session->data['user_token'] . ($show_unused ? '' : '&unused=1'), true);
		$data['compare_direction_options'] = $this->directionOptions();

		// What the name dictionary would decide, so the admin can see why a row is
		// "auto" and what an untouched attribute does today.
		foreach ($data['compare_rules'] as &$rule_row) {
			$auto = \Dockercart\Catalog\Comparison::direction($rule_row['name']);
			$rule_row['auto_direction'] = $auto;
			$rule_row['auto_label'] = $this->language->get('text_auto_' . $auto);
			// Identity data (brand, model, colour) never reaches the table, so
			// "auto: no winner" would be misleading for it.
			$rule_row['skipped'] = \Dockercart\Catalog\Comparison::isSkippedName($rule_row['name']);
		}

		unset($rule_row);

		// Group dropdown: the distinct group names actually present (a shop with
		// many attributes mostly narrows by group, not by name).
		$data['compare_groups'] = array();

		foreach ($data['compare_rules'] as $rule_row) {
			$group = trim((string)$rule_row['group']);

			if ($group !== '') {
				$data['compare_groups'][$group] = $group;
			}
		}

		ksort($data['compare_groups'], SORT_NATURAL | SORT_FLAG_CASE);
		$data['compare_groups'] = array_values($data['compare_groups']);

		// Schedule: the presets the daemon understands (DockercartScheduler::SCHEDULES),
		// labelled with the scheduler's translations. A raw cron expression set in
		// System → Scheduler is kept as an extra option rather than silently lost.
		$current_schedule = isset($this->request->post['compare_schedule'])
			? (string)$this->request->post['compare_schedule']
			: (string)($data['task']['cron_schedule'] ?? \DockercartScheduler::DEFAULT_SCHEDULE);

		$data['compare_units'] = $this->model_extension_module_dockercart_compare->getUnits();

		// CSV round trip for both tables: the panels edit row by row, which does not
		// scale to a few hundred attributes — the owner already keeps that list in a
		// spreadsheet. The export links are plain downloads; the imports are AJAX
		// posts from the same page (a nested <form> inside the settings form is not
		// valid HTML), so the import never submits the module form.
		$data['export_rules_url'] = $this->url->link('extension/module/dockercart_compare/exportRules', 'user_token=' . $this->session->data['user_token'], true);
		$data['import_rules_url'] = $this->url->link('extension/module/dockercart_compare/importRules', 'user_token=' . $this->session->data['user_token'], true);
		$data['export_units_url'] = $this->url->link('extension/module/dockercart_compare/exportUnits', 'user_token=' . $this->session->data['user_token'], true);
		$data['import_units_url'] = $this->url->link('extension/module/dockercart_compare/importUnits', 'user_token=' . $this->session->data['user_token'], true);

		// Families are a code vocabulary in the engine but a labellable concept in
		// the panel: the select shows the localized name and posts the code, so a
		// translated admin never sees "bytes". A family stored by an older build
		// (or set by hand) is appended with its code, so a save cannot lose it.
		$families = array();

		foreach (\Dockercart\Catalog\UnitCatalog::FAMILIES as $family_code) {
			$families[$family_code] = $this->language->get('text_unit_family_' . $family_code);
		}

		foreach ($data['compare_units'] as $unit_row) {
			$family_code = (string)$unit_row['family_code'];

			if ($family_code !== '' && !isset($families[$family_code])) {
				$families[$family_code] = $family_code;
			}
		}

		$data['compare_unit_families'] = array();

		foreach ($families as $family_code => $family_label) {
			$data['compare_unit_families'][] = array('code' => $family_code, 'label' => $family_label);
		}

		// The vocabulary itself (not the DB values), so the panel can tell a
		// known family apart from a custom code a stored row carries.
		$data['compare_unit_codes'] = \Dockercart\Catalog\UnitCatalog::FAMILIES;

		$data['compare_schedule'] = $current_schedule;
		$data['compare_schedules'] = array();

		foreach (\DockercartScheduler::SCHEDULES as $preset) {
			$data['compare_schedules'][] = array(
				'value' => $preset,
				'label' => $this->language->get(\DockercartScheduler::SCHEDULE_LABELS[$preset]),
			);
		}

		if ($current_schedule !== '' && !\DockercartScheduler::isPreset($current_schedule)) {
			$data['compare_schedules'][] = array(
				'value' => $current_schedule,
				'label' => $this->language->get('text_custom') . ': ' . $current_schedule,
			);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/dockercart_compare', $data));
	}

	/**
	 * AJAX: rebuild the similarity index right now (whole catalogue or one product),
	 * or report the progress of a background run (`?status=1`).
	 *
	 * A full sweep of a large catalogue cannot run inside the request
	 * (`max_execution_time = 300`), so above `Similarity::SYNC_LIMIT` the work is
	 * handed to the CLI worker (detached, same code path as the scheduler) and the
	 * panel polls `?status=1` until the heartbeat lock disappears.
	 *
	 * @return void
	 */
	public function recalc() {
		$this->load->language('extension/module/dockercart_compare');

		$json = array('success' => false, 'message' => $this->language->get('error_permission'));

		if ($this->user->hasPermission('modify', 'extension/module/dockercart_compare')) {
			$this->load->model('extension/module/dockercart_compare');

			try {
				if (!empty($this->request->get['status'])) {
					$stats = $this->model_extension_module_dockercart_compare->getStats();

					$json['success'] = true;
					$json['running'] = !empty($stats['running']);
					$json['stats'] = $stats;
					$json['message'] = $json['running']
						? sprintf(
							$this->language->get('text_recalc_progress'),
							(int)($stats['progress']['done'] ?? 0),
							(int)($stats['progress']['total'] ?? 0)
						)
						: $this->language->get('text_recalc_idle');
				} else {
					$product_id = (int)($this->request->get['product_id'] ?? 0);

					if ($product_id === 0 && $this->model_extension_module_dockercart_compare->needsBackgroundRun()) {
						if ($this->model_extension_module_dockercart_compare->startBackgroundRebuild()) {
							$json['success'] = true;
							$json['queued'] = true;
							$json['message'] = $this->language->get('text_recalc_queued');
						} else {
							$json['message'] = $this->language->get('error_recalc_start');
						}
					} else {
						$result = $this->model_extension_module_dockercart_compare->rebuild($product_id);

						$json['success'] = true;
						$json['incomplete'] = !empty($result['incomplete']);
						$json['message'] = $json['incomplete']
							? sprintf(
								$this->language->get('text_recalc_partial'),
								(int)$result['cursor'],
								(int)$result['total']
							)
							: sprintf(
								$this->language->get('text_recalc_done'),
								(int)$result['processed'],
								(int)$result['pairs'],
								(int)$result['payloads'],
								(float)$result['seconds']
							);
					}

					$json['stats'] = $this->model_extension_module_dockercart_compare->getStats();
				}
			} catch (\Throwable $e) {
				$json['success'] = false;
				$json['message'] = $this->language->get('error_recalc') . ' ' . $e->getMessage();

				$this->log->write('[dockercart-compare] manual rebuild failed: ' . $e->getMessage());
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
	}

	/**
	 * GET: download the attribute rules as CSV (export → edit → import).
	 *
	 * Every attribute is exported, not only the used ones: the file is meant to be
	 * filled in a spreadsheet, and an attribute no product uses yet still carries a
	 * rule the operator wants to set before the products arrive.
	 *
	 * @return void
	 */
	public function exportRules() {
		$this->load->language('extension/module/dockercart_compare');
		$this->load->model('extension/module/dockercart_compare');

		if (!$this->user->hasPermission('access', 'extension/module/dockercart_compare')) {
			$this->response->redirect($this->url->link('error/permission', 'user_token=' . $this->session->data['user_token'], true));
		}

		$this->sendCsv(
			\Dockercart\Catalog\CompareCsv::rulesCsv($this->model_extension_module_dockercart_compare->getAttributeRules(false)),
			'compare-attributes'
		);
	}

	/**
	 * POST (multipart): import attribute rules from a CSV file.
	 *
	 * Applies nothing unless every row of the file is valid (the same all-or-nothing
	 * rule the stock import uses), and reports each problem with its line number, so
	 * one round trip fixes a whole table. Only `attribute_id` + `direction` are read
	 * back; the name/group columns are context for the human editing the file.
	 *
	 * @return void
	 */
	public function importRules() {
		$this->load->language('extension/module/dockercart_compare');
		$this->load->model('extension/module/dockercart_compare');

		$json = array('success' => false, 'message' => '', 'errors' => array());

		if (!$this->user->hasPermission('modify', 'extension/module/dockercart_compare')) {
			$json['message'] = $this->language->get('error_permission');
		} else {
			$json = $this->importRuleFile();
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
	}

	/**
	 * GET: download the unit catalogue as CSV.
	 *
	 * Disabled rows are included — the file is a snapshot of the table, and a
	 * round trip must not silently switch a unit back on.
	 *
	 * @return void
	 */
	public function exportUnits() {
		$this->load->language('extension/module/dockercart_compare');
		$this->load->model('extension/module/dockercart_compare');

		if (!$this->user->hasPermission('access', 'extension/module/dockercart_compare')) {
			$this->response->redirect($this->url->link('error/permission', 'user_token=' . $this->session->data['user_token'], true));
		}

		$this->sendCsv(
			\Dockercart\Catalog\CompareCsv::unitsCsv($this->model_extension_module_dockercart_compare->getUnits()),
			'compare-units'
		);
	}

	/**
	 * POST (multipart): import the unit catalogue from a CSV file.
	 *
	 * `unit_code` is the key: an existing unit is updated, a missing one is created.
	 * Nothing is written unless every row is valid.
	 *
	 * @return void
	 */
	public function importUnits() {
		$this->load->language('extension/module/dockercart_compare');
		$this->load->model('extension/module/dockercart_compare');

		$json = array('success' => false, 'message' => '', 'errors' => array());

		if (!$this->user->hasPermission('modify', 'extension/module/dockercart_compare')) {
			$json['message'] = $this->language->get('error_permission');
		} else {
			$json = $this->importUnitFile();
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
	}

	/**
	 * Install/uninstall hooks (also driven by the extension list).
	 *
	 * @return void
	 */
	public function install() {
		$this->load->model('extension/module/dockercart_compare');
		$this->model_extension_module_dockercart_compare->install();
	}

	public function uninstall() {
		$this->load->model('extension/module/dockercart_compare');
		$this->model_extension_module_dockercart_compare->uninstall();
	}

	/**
	 * True when a setting that shapes the prepared payloads is being changed.
	 *
	 * @return bool
	 */
	private function shapeChanged(): bool {
		foreach (array('module_dockercart_compare_columns', 'module_dockercart_compare_rows', 'module_dockercart_compare_min_score') as $key) {
			$new = (string)($this->request->post[$key] ?? '');
			$old = (string)($this->config->get($key) ?? '');

			if ($key === 'module_dockercart_compare_min_score') {
				if (abs((float)$new - (float)$old) > 1e-9) {
					return true;
				}

				continue;
			}

			if ((int)$new !== (int)$old) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Attribute-rules import: parse the whole file, then save.
	 *
	 * @return array{success:bool,message:string,errors:array<int,string>}
	 */
	private function importRuleFile(): array {
		$file = $this->readCsvUpload(\Dockercart\Catalog\CompareCsv::RULE_REQUIRED);

		if (isset($file['error'])) {
			return array('success' => false, 'message' => $file['error'], 'errors' => array());
		}

		// Existence is a database question, so it stays here: a file built from
		// another shop's export must not silently point at unrelated attributes.
		$known = array();

		foreach ($this->model_extension_module_dockercart_compare->getAttributeRules(false) as $attribute) {
			$known[(int)$attribute['attribute_id']] = true;
		}

		$errors = array();
		$map = array();

		foreach ($file['rows'] as $line => $cells) {
			$row = \Dockercart\Catalog\CompareCsv::ruleRow($file['header'], $cells);

			if ($row['error'] !== null) {
				$errors[] = $this->lineError((int)$line, 'error_rule_' . $row['error'], $row['value']);

				continue;
			}

			if (!isset($known[$row['attribute_id']])) {
				$errors[] = $this->lineError((int)$line, 'error_rule_unknown', (string)$row['attribute_id']);

				continue;
			}

			$map[$row['attribute_id']] = $row['direction'];
		}

		if ($errors) {
			return array(
				'success' => false,
				'message' => $this->language->get('error_import_nothing_saved'),
				'errors'  => $errors,
			);
		}

		// saveAttributeRules() skips rows whose rule did not change and only drops
		// the prepared payloads when something actually moved.
		$changed = $this->model_extension_module_dockercart_compare->saveAttributeRules($map);

		return array(
			'success' => true,
			'message' => sprintf($this->language->get('text_import_rules_done'), count($map), (int)$changed),
			'errors'  => array(),
		);
	}

	/**
	 * Unit-catalogue import: parse the whole file, then upsert by `unit_code`.
	 *
	 * @return array{success:bool,message:string,errors:array<int,string>}
	 */
	private function importUnitFile(): array {
		$file = $this->readCsvUpload(\Dockercart\Catalog\CompareCsv::UNIT_REQUIRED);

		if (isset($file['error'])) {
			return array('success' => false, 'message' => $file['error'], 'errors' => array());
		}

		$errors = array();
		$rows = array();
		$seen = array();

		foreach ($file['rows'] as $line => $cells) {
			$row = \Dockercart\Catalog\CompareCsv::unitRow($file['header'], $cells);

			if ($row['error'] !== null) {
				$errors[] = $this->lineError((int)$line, 'error_unit_' . $row['error'], $row['value']);

				continue;
			}

			// Two rows for one code would make the result depend on their order.
			if (isset($seen[$row['unit_code']])) {
				$errors[] = $this->lineError((int)$line, 'error_unit_duplicate', $row['unit_code']);

				continue;
			}

			$seen[$row['unit_code']] = true;
			$rows[] = $row;
		}

		if ($errors) {
			return array(
				'success' => false,
				'message' => $this->language->get('error_import_nothing_saved'),
				'errors'  => $errors,
			);
		}

		$saved = $this->model_extension_module_dockercart_compare->importUnits($rows);

		return array(
			'success' => true,
			'message' => sprintf($this->language->get('text_import_units_done'), (int)$saved),
			'errors'  => array(),
		);
	}

	/**
	 * Read + validate the uploaded CSV.
	 *
	 * Returns `['error' => message]` or `['header' => column map, 'rows' => [line => cells]]`.
	 * The header must carry the required columns; blank lines are skipped; the row
	 * and byte ceilings exist so a mis-picked file cannot loop for minutes.
	 *
	 * @param array<int,string> $required
	 * @return array<string,mixed>
	 */
	private function readCsvUpload(array $required): array {
		$file = $this->request->files['file'] ?? null;

		if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name'] ?? ''))) {
			return array('error' => $this->language->get('error_import_upload'));
		}

		$limit = (int)(\Dockercart\Catalog\CompareCsv::MAX_BYTES / 1048576);

		if ((int)($file['size'] ?? 0) > \Dockercart\Catalog\CompareCsv::MAX_BYTES) {
			return array('error' => sprintf($this->language->get('error_import_size'), $limit));
		}

		$handle = fopen((string)$file['tmp_name'], 'r');

		if ($handle === false) {
			return array('error' => $this->language->get('error_import_upload'));
		}

		$header = null;
		$rows = array();
		$line = 0;

		// Escape '' = RFC 4180 quoting only, no proprietary backslash handling.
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
				$header = \Dockercart\Catalog\CompareCsv::headerMap($cells);

				if (!\Dockercart\Catalog\CompareCsv::hasColumns($header, $required)) {
					fclose($handle);

					return array('error' => sprintf($this->language->get('error_import_header'), implode(', ', $required)));
				}

				continue;
			}

			if (\Dockercart\Catalog\CompareCsv::isBlank($cells)) {
				continue;
			}

			if (count($rows) >= \Dockercart\Catalog\CompareCsv::MAX_ROWS) {
				fclose($handle);

				return array('error' => sprintf($this->language->get('error_import_too_many'), \Dockercart\Catalog\CompareCsv::MAX_ROWS));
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
	 * "Line 12: …" — the line number is what makes a 300-row file fixable.
	 *
	 * @param int    $line
	 * @param string $key    language key of the reason
	 * @param string $value  offending cell, substituted when the string takes it
	 * @return string
	 */
	private function lineError(int $line, string $key, string $value): string {
		$message = (string)$this->language->get($key);

		if (strpos($message, '%s') !== false) {
			$message = sprintf($message, $value);
		}

		return sprintf((string)$this->language->get('error_import_line'), $line, $message);
	}

	/**
	 * Send a CSV download (UTF-8 with BOM, timestamped name so two exports in one
	 * session do not overwrite each other).
	 *
	 * @param string $csv
	 * @param string $slug
	 * @return void
	 */
	private function sendCsv(string $csv, string $slug): void {
		$this->response->addHeader('Content-Type: text/csv; charset=utf-8');
		$this->response->addHeader('Content-Disposition: attachment; filename="' . $slug . '-' . date('Ymd-His') . '.csv"');
		$this->response->setOutput($csv);
	}

	/**
	 * The five rule choices, labelled once for the panel and the template.
	 *
	 * @return array<int, array{value:string,label:string}>
	 */
	private function directionOptions() {
		$options = array();

		foreach (\Dockercart\Catalog\AttributeRules::VALID as $value) {
			$options[] = array(
				'value' => $value,
				'label' => $this->language->get(\Dockercart\Catalog\AttributeRules::LABELS[$value]),
			);
		}

		return $options;
	}

	/**
	 * @param string $key
	 * @param mixed  $default
	 * @return mixed
	 */
	private function configValue($key, $default = null) {
		if (isset($this->request->post[$key])) {
			return $this->request->post[$key];
		}

		if ($this->config->has($key)) {
			return $this->config->get($key);
		}

		return $default;
	}

	/**
	 * @return bool
	 */
	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/dockercart_compare')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}
}
