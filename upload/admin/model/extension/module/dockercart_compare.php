<?php
/**
 * "Compare with similar products" — admin model.
 *
 * Owns installation (extension row, defaults, scheduler task), the statistics
 * card data and the on-demand index rebuild. The heavy lifting lives in
 * Dockercart\Catalog\Similarity so the scheduler worker and this button run
 * exactly the same code.
 *
 * @package    DockerCart
 * @subpackage Module
 */

declare(strict_types=1);

class ModelExtensionModuleDockercartCompare extends Model {
	/** Setting keys the module form owns (all prefixed, as editSetting requires). */
	public const SETTING_KEYS = array(
		'module_dockercart_compare_status',
		'module_dockercart_compare_columns',
		'module_dockercart_compare_rows',
		'module_dockercart_compare_min_score',
		'module_dockercart_compare_show_price',
		'module_dockercart_compare_show_stock',
		'module_dockercart_compare_show_rating',
	);

	public const TASK_TYPE = 'dockercart_similar_index';

	/** View event that enriches the product comparison page when the module is on. */
	public const EVENT_CODE = 'dockercart_compare_page';

	/**
	 * Install: extension row, defaults and the nightly scheduler task.
	 *
	 * @return void
	 */
	public function install() {
		$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "extension` (`type`, `code`) VALUES ('module', 'dockercart_compare')");

		$this->cache->delete('extension');

		$this->load->model('setting/setting');

		$defaults = array(
			'module_dockercart_compare_status'     => 0,
			'module_dockercart_compare_columns'    => 2,
			'module_dockercart_compare_rows'       => 8,
			'module_dockercart_compare_min_score'  => 0.35,
			'module_dockercart_compare_show_price' => 1,
			'module_dockercart_compare_show_stock' => 1,
			'module_dockercart_compare_show_rating' => 1,
		);

		// Insert only when the key is genuinely absent — checked in SQL, not with
		// $this->config->has(). A CLI/bootstrap context may not have loaded the
		// settings yet, and a duplicate `oc_setting` row makes the last one win
		// (that is how a "0" can silently shadow an enabled module).
		foreach ($defaults as $key => $value) {
			$this->insertSettingIfMissing('module_dockercart_compare', $key, (string)$value);
		}

		$this->insertSettingIfMissing('dockercart_compare', 'dockercart_compare_index_stamp', '0');

		$this->registerTask();
		$this->registerEvent();
	}

	/**
	 * Uninstall: keep the data (pairs/payloads rebuild themselves), drop the
	 * task and the settings.
	 *
	 * @return void
	 */
	public function uninstall() {
		$this->load->model('setting/setting');

		$this->model_setting_setting->deleteSetting('module_dockercart_compare');

		$scheduler = $this->scheduler();

		if ($scheduler !== null) {
			$scheduler->unregisterTask(self::TASK_TYPE);
		}

		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode(self::EVENT_CODE);
	}

	/**
	 * Idempotent registration of the storefront view hook.
	 *
	 * The page controller itself knows nothing about this module; the event is
	 * the only wiring between them, so turning the module off (or uninstalling
	 * it) returns the comparison page to its plain table.
	 *
	 * @return void
	 */
	private function registerEvent(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode(self::EVENT_CODE);
		$this->model_setting_event->addEvent(
			self::EVENT_CODE,
			'catalog/view/product/compare/before',
			'extension/module/dockercart_compare/eventCompareView',
			1,
			0
		);
	}

	/**
	 * Insert a setting row only when no row with that key exists (store 0).
	 *
	 * @param string $code
	 * @param string $key
	 * @param string $value
	 * @return void
	 */
	private function insertSettingIfMissing($code, $key, $value) {
		$this->db->query(
			"INSERT INTO `" . DB_PREFIX . "setting` (store_id, `code`, `key`, `value`, serialized)
			 SELECT '0', '" . $this->db->escape($code) . "', '" . $this->db->escape($key) . "', '" . $this->db->escape($value) . "', '0'
			 WHERE NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "setting` WHERE store_id = '0' AND `key` = '" . $this->db->escape($key) . "')"
		);
	}

	/**
	 * Idempotent task row (also seeded by the migration, this covers a manual
	 * reinstall after somebody deleted the row).
	 *
	 * @return void
	 */
	private function registerTask() {
		$scheduler = $this->scheduler();

		if ($scheduler !== null) {
			$scheduler->registerTask(
				self::TASK_TYPE,
				'Similar products index',
				'php /var/www/html/bin/dockercart_similar_index.php',
				\DockercartScheduler::DEFAULT_SCHEDULE,
				true
			);
		}
	}

	/**
	 * The shared scheduler registry (`DockercartScheduler`), or null when the
	 * framework did not install it (CLI bootstraps that skip framework.php).
	 *
	 * `system/framework.php` registers it on every request, so no
	 * `load->library()` is needed. The registry read goes through Model::__get;
	 * an `instanceof` guard is used instead of `isset()` because Model has no
	 * __isset — an `isset()` check here silently skips the registration.
	 *
	 * @return \DockercartScheduler|null
	 */
	private function scheduler() {
		$scheduler = $this->registry->get('dockercart_scheduler');

		return $scheduler instanceof \DockercartScheduler ? $scheduler : null;
	}

	/**
	 * Store the schedule chosen in the module form.
	 *
	 * The schedule is *not* a module setting: it lives in the scheduler's task
	 * row, which is what the daemon reads. The form therefore writes through
	 * DockercartScheduler — one place, visible in System → Scheduler too.
	 *
	 * @param string $schedule preset key, cron expression or '' to disable
	 * @return void
	 */
	public function updateSchedule($schedule) {
		$scheduler = $this->scheduler();

		if ($scheduler !== null) {
			$scheduler->updateTaskSchedule(self::TASK_TYPE, (string)$schedule);

			return;
		}

		// Framework did not expose the registry object (unusual CLI bootstrap):
		// keep the normalisation rules instead of writing raw input.
		$schedule = \DockercartScheduler::normalizeSchedule((string)$schedule);

		$this->db->query(
			"UPDATE `" . DB_PREFIX . "dockercart_scheduler_task`
			 SET `cron_schedule` = '" . $this->db->escape($schedule) . "',
			     `cron_enabled`  = " . ($schedule !== '' ? 1 : 0) . ",
			     `status`        = 1,
			     `date_modified` = NOW()
			 WHERE `task_type` = '" . $this->db->escape(self::TASK_TYPE) . "'"
		);
	}

	/**
	 * Attribute rules for the settings panel (`oc_attribute.compare_direction`).
	 *
	 * `hide` and the forced directions are what the admin edits here; `auto` rows
	 * are included too, so the panel can show every attribute with its current
	 * choice and the resolved default next to it.
	 *
	 * @param bool $only_used hide attributes no product uses
	 * @return array<int, array{attribute_id:int,name:string,group:string,products:int,direction:string}>
	 */
	public function getAttributeRules($only_used = true) {
		$rules = new \Dockercart\Catalog\AttributeRules($this->registry);

		return $rules->rows((int)$this->config->get('config_language_id'), (bool)$only_used);
	}

	/**
	 * Number of attributes in the catalogue (to word the "show unused" toggle).
	 *
	 * @return int
	 */
	public function getAttributeTotal() {
		$rules = new \Dockercart\Catalog\AttributeRules($this->registry);

		return $rules->total();
	}

	/**
	 * Save the panel's rules and drop the prepared payloads.
	 *
	 * The payloads are positional (a row that is hidden changes the visible row
	 * set), so a rule change invalidates them the same way a columns/rows change
	 * does: the storefront falls back to the live build, which reads the rules
	 * from the database and is therefore already correct, and the worker refills
	 * the fast path on its next run (or via "Rebuild now").
	 *
	 * @param array $map attribute_id => rule
	 * @return int rows saved
	 */
	public function saveAttributeRules(array $map) {
		$rules = new \Dockercart\Catalog\AttributeRules($this->registry);

		$saved = $rules->save($map);

		if ($saved > 0) {
			$this->invalidate();
		}

		return $saved;
	}

	/**
	 * Unit rows shown in the module panel — disabled ones included, otherwise an
	 * operator could switch a unit off and never switch it back on.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function getUnits() {
		$rows = array();

		foreach (\Dockercart\Catalog\UnitCatalog::allRows($this->db) as $row) {
			$synonyms = $row['synonyms'];

			if (is_string($synonyms)) {
				$decoded = json_decode($synonyms, true);
				$synonyms = is_array($decoded) ? $decoded : array();
			}

			$rows[] = array(
				'unit_id'     => (int)$row['unit_id'],
				'unit_code'   => (string)$row['unit_code'],
				'family_code' => (string)$row['family_code'],
				'factor'      => (float)$row['factor'],
				'synonyms'    => array_values(array_map('strval', (array)$synonyms)),
				'status'      => (int)$row['status'] === 1,
				'sort_order'  => (int)$row['sort_order'],
			);
		}

		return $rows;
	}

	/**
	 * Save the editable unit catalogue: rows are keyed by `unit_id`, so renaming
	 * a unit renames the row instead of leaving the old code behind, a new row is
	 * an insert, and a ticked "delete" removes the row. Payloads carry computed
	 * best/delta values, so any change invalidates them.
	 *
	 * @param array $rows numbered rows from the form
	 * @return int rows written or removed
	 */
	public function saveUnits(array $rows) {
		$saved = 0;

		foreach ($rows as $row) {
			if (!is_array($row)) {
				continue;
			}

			$unit_id = (int)($row['unit_id'] ?? 0);

			if ($unit_id > 0 && !empty($row['delete'])) {
				$this->db->query("DELETE FROM `" . DB_PREFIX . "dockercart_compare_unit` WHERE `unit_id` = '" . $unit_id . "'");

				$saved++;

				continue;
			}

			// A fresh "Add unit" row posts an empty code until the operator types
			// one: skipping it keeps the button harmless when it is left blank.
			if (\Dockercart\Catalog\UnitCatalog::cleanCode($row['unit_code'] ?? '') === '') {
				continue;
			}

			if ($this->saveUnitRow($unit_id, $row)) {
				$saved++;
			}
		}

		if ($saved > 0) {
			$this->invalidate();
		}

		return $saved;
	}

	/**
	 * Import unit rows read from a CSV file.
	 *
	 * `unit_code` is the unique key of the table, so one code path serves both
	 * halves of an import: an existing unit is updated (family, factor,
	 * synonyms, status, sort order) and a missing one is created — exactly the
	 * upsert the factory presets use. Rows are validated and normalised by
	 * `Dockercart\Catalog\CompareCsv` before they get here, so an unusable row
	 * never reaches the database; the caller applies nothing unless the whole
	 * file parsed, which keeps a half-imported catalogue impossible.
	 *
	 * Payloads carry computed best/delta values, so any written row invalidates
	 * them (once, not per row).
	 *
	 * @param array<int,array<string,mixed>> $rows CompareCsv::unitRow() results
	 * @return int rows written
	 */
	public function importUnits(array $rows) {
		$saved = 0;

		foreach ($rows as $row) {
			if ($this->insertUnitRow($row)) {
				$saved++;
			}
		}

		if ($saved > 0) {
			$this->invalidate();
		}

		return $saved;
	}

	/**
	 * Restore the factory catalogue (the same rows a fresh install receives).
	 *
	 * @return int rows restored
	 */
	public function resetUnits() {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "dockercart_compare_unit`");

		$defaults = \Dockercart\Catalog\UnitCatalog::defaultRows();

		foreach ($defaults as $row) {
			$this->insertUnitRow($row);
		}

		$this->invalidate();

		return count($defaults);
	}

	/**
	 * Normalise + upsert one form row, keyed by `unit_id` when it exists.
	 *
	 * @param int                 $unit_id
	 * @param array<string,mixed> $row
	 * @return bool
	 */
	private function saveUnitRow(int $unit_id, array $row): bool {
		$unit = \Dockercart\Catalog\UnitCatalog::cleanCode($row['unit_code'] ?? '');
		$family = $this->resolveFamily($row);
		$factor = $this->unitFactor($row['factor'] ?? 0);

		if ($unit === '' || $family === '' || $factor <= 0) {
			return false;
		}

		$values = array(
			'unit_code'   => $unit,
			'family_code' => $family,
			'factor'      => $factor,
			'synonyms'    => $row['synonyms'] ?? array(),
			'status'      => empty($row['status']) ? 0 : 1,
			'sort_order'  => (int)($row['sort_order'] ?? 0),
		);

		if ($unit_id > 0) {
			// Renaming onto a code that already exists would violate the unique
			// key: drop the submitted row and update the holder of the code
			// instead — that is what the operator asked for by typing that code.
			$conflict = $this->db->query("SELECT `unit_id` FROM `" . DB_PREFIX . "dockercart_compare_unit` WHERE `unit_code` = '" . $this->db->escape($unit) . "' AND `unit_id` <> '" . $unit_id . "'");

			if ($conflict->num_rows) {
				$this->db->query("DELETE FROM `" . DB_PREFIX . "dockercart_compare_unit` WHERE `unit_id` = '" . $unit_id . "'");

				$unit_id = (int)$conflict->row['unit_id'];
			}

			$this->db->query(
				"UPDATE `" . DB_PREFIX . "dockercart_compare_unit` SET `unit_code` = '" . $this->db->escape($values['unit_code']) . "', `family_code` = '" . $this->db->escape($values['family_code']) . "', `factor` = '" . (float)$values['factor'] . "', `synonyms` = '" . $this->db->escape($this->unitSynonyms($values['synonyms'])) . "', `status` = '" . (int)$values['status'] . "', `sort_order` = '" . (int)$values['sort_order'] . "' WHERE `unit_id` = '" . $unit_id . "'"
			);

			return true;
		}

		$this->insertUnitRow($values);

		return true;
	}

	/**
	 * The panel offers the family vocabulary as a select; "__custom" reveals a
	 * free-text field for a family this build does not know yet.
	 *
	 * @param array<string,mixed> $row
	 * @return string
	 */
	private function resolveFamily(array $row): string {
		$family = (string)($row['family_code'] ?? '');

		if ($family === '__custom') {
			$family = (string)($row['family_code_custom'] ?? '');
		}

		return \Dockercart\Catalog\UnitCatalog::cleanCode($family);
	}

	/**
	 * A decimal separator may arrive as a comma (a Ukrainian keyboard layout does
	 * not offer "." on the numeric pad). PHP casts "0,5" to 0.0, which would
	 * silently drop the row, so normalise the separator first.
	 *
	 * @param mixed $raw
	 * @return float
	 */
	private function unitFactor($raw): float {
		return (float)str_replace(array(',', ' '), array('.', ''), (string)$raw);
	}

	/**
	 * @param mixed $raw comma-separated string or array
	 * @return string JSON list
	 */
	private function unitSynonyms($raw): string {
		$synonyms = array();
		$raw = is_array($raw) ? $raw : explode(',', (string)$raw);

		foreach ($raw as $synonym) {
			$synonym = trim((string)$synonym);

			if ($synonym !== '' && count($synonyms) < 30) {
				$synonyms[] = $synonym;
			}
		}

		return (string)json_encode(array_values(array_unique($synonyms)), JSON_UNESCAPED_UNICODE);
	}

	/**
	 * One validated, idempotent insert (the presets reuse it).
	 *
	 * @param array<string,mixed> $row
	 * @return bool true when a row was written
	 */
	private function insertUnitRow(array $row) {
		$unit = \Dockercart\Catalog\UnitCatalog::cleanCode($row['unit_code'] ?? '');
		$family = \Dockercart\Catalog\UnitCatalog::cleanCode($row['family_code'] ?? '');
		$factor = $this->unitFactor($row['factor'] ?? 0);

		if ($unit === '' || $family === '' || $factor <= 0) {
			return false;
		}

		$json = $this->unitSynonyms($row['synonyms'] ?? array());
		$sort = (int)($row['sort_order'] ?? 0);
		// Presets carry status=true; a missing key means a fresh row, which the
		// operator expects to be live immediately.
		$status = array_key_exists('status', $row) && empty($row['status']) ? 0 : 1;

		$this->db->query(
			"INSERT INTO `" . DB_PREFIX . "dockercart_compare_unit` (`unit_code`, `family_code`, `factor`, `synonyms`, `status`, `sort_order`)"
			. " VALUES ('" . $this->db->escape($unit) . "', '" . $this->db->escape($family) . "', '" . (float)$factor . "', '" . $this->db->escape($json) . "', '" . $status . "', '" . $sort . "')"
			. " ON DUPLICATE KEY UPDATE `family_code` = VALUES(`family_code`), `factor` = VALUES(`factor`), `synonyms` = VALUES(`synonyms`), `status` = VALUES(`status`), `sort_order` = VALUES(`sort_order`)"
		);

		return true;
	}

	/**
	 * Drop the prepared payloads + block caches (settings changed shape).
	 *
	 * @return void
	 */
	public function invalidate() {
		$similarity = new \Dockercart\Catalog\Similarity($this->registry);

		$similarity->invalidate();
	}

	/**
	 * Statistics card data.
	 *
	 * @return array<string, mixed>
	 */
	public function getStats() {
		$similarity = new \Dockercart\Catalog\Similarity($this->registry);

		return $similarity->indexStats();
	}

	/**
	 * Rebuild the index on demand (synchronously — only for a small catalogue;
	 * the controller picks the background path above `Similarity::SYNC_LIMIT`).
	 *
	 * The operator clicked «Rebuild index now», so the default is a full sweep —
	 * `auto` would only re-score products changed since the last run, which looks
	 * like a no-op right after a successful nightly pass.
	 *
	 * @param int    $product_id 0 = whole catalogue
	 * @param string $mode       'full' | 'incremental'
	 * @return array<string, mixed>
	 */
	public function rebuild($product_id = 0, $mode = 'full') {
		$similarity = new \Dockercart\Catalog\Similarity($this->registry);

		return $similarity->rebuild(array(
			'product_id' => (int)$product_id,
			'mode'       => (string)$mode,
		));
	}

	/**
	 * True when a synchronous rebuild would outlive the request
	 * (`max_execution_time = 300`) and has to run detached instead.
	 *
	 * @return bool
	 */
	public function needsBackgroundRun(): bool {
		$stats = $this->getStats();

		return (int)$stats['products'] > \Dockercart\Catalog\Similarity::SYNC_LIMIT;
	}

	/**
	 * Start the CLI worker detached from the request.
	 *
	 * Same pattern as the updater (`tool/update`): `setsid`/`nohup` so the worker
	 * survives the response, a log under `storage/logs`, and a check that the
	 * worker really picked the run up — "queued" must not be a lie when `exec()`
	 * is disabled. The CLI worker itself refuses to run twice (heartbeat lock).
	 *
	 * @return bool true when the worker started
	 */
	public function startBackgroundRebuild(): bool {
		$similarity = new \Dockercart\Catalog\Similarity($this->registry);

		if ($similarity->runLock() !== null) {
			return true;
		}

		$script = dirname(rtrim(DIR_SYSTEM, '/')) . '/bin/dockercart_similar_index.php';
		$log = rtrim(DIR_LOGS, '/') . '/compare-index.log';

		if (!is_file($script)) {
			return false;
		}

		$detach = trim((string)@shell_exec('command -v setsid')) !== '' ? 'setsid' : 'nohup';

		$cmd = $detach . ' php ' . escapeshellarg($script) . ' --full'
			. ' > ' . escapeshellarg($log) . ' 2>&1 < /dev/null &';

		@exec($cmd);

		// The worker writes the lock as its first database statement; poll it
		// briefly so a disabled `exec()` is reported instead of pretended.
		for ($i = 0; $i < 10; $i++) {
			usleep(100000);

			if ($similarity->runLock() !== null) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Scheduler row for the task card (last run / result).
	 *
	 * @return array<string, mixed>
	 */
	public function getTask() {
		$query = $this->db->query("SELECT task_id, cron_enabled, cron_schedule, last_run, last_result FROM `" . DB_PREFIX . "dockercart_scheduler_task` WHERE `task_type` = '" . $this->db->escape(self::TASK_TYPE) . "'");

		return $query->num_rows ? $query->row : array();
	}
}
