<?php
/**
 * Similarity index at catalogue scale.
 *
 * The rebuild is the part of the "compare with similar" block that has to be
 * cheap on a large catalogue: the storefront only ever reads one prepared
 * payload, while the worker must walk every product. These cases guard the
 * properties that keep that walk bounded:
 *
 *  - candidates come from a per-category pool (`dc_sim_cat_top`), never from a
 *    category self-join (that was O(category²) and made a 100k catalogue take
 *    ~32 hours),
 *  - products are scored in `Similarity::BATCH`-sized chunks, so no statement
 *    carries a list of the whole catalogue,
 *  - `full` / `incremental` / `auto` mode resolution and the heartbeat lock,
 *  - the payload phase reads pairs and writes rows in chunks instead of one
 *    query/statement per product.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Catalog\Similarity;

/**
 * Registry with a FakeDb, for the rebuild paths that touch the database.
 *
 * @param array<string, mixed> $config
 */
function dc_scale_registry(FakeDb $db, array $config = array()): \Registry {
	$registry = new \Registry();

	$config_object = new \Config();
	foreach ($config as $key => $value) {
		$config_object->set($key, $value);
	}

	$registry->set('config', $config_object);
	$registry->set('db', $db);

	return $registry;
}

return array(
	'ids are split into bounded batches' => static function (): void {
		$batches = Similarity::batches(range(1, 2500), 1000);

		Assert::count(3, $batches, '2500 ids in 1000-sized batches');
		Assert::count(1000, $batches[0]);
		Assert::count(1000, $batches[1]);
		Assert::count(500, $batches[2], 'the tail keeps its remainder');
		Assert::same(1, $batches[0][0], 'order is preserved');
		Assert::same(2500, $batches[2][499], 'the last id is the last element');

		Assert::same(array(), Similarity::batches(array()), 'nothing to score, no batches');

		$dupes = Similarity::batches(array('7', 7, 8, '8'), 10);

		Assert::count(1, $dupes, 'one batch');
		Assert::same(array(7, 8), $dupes[0], 'ids are ints and unique');

		Assert::same(1, count(Similarity::batches(array(1, 2, 3), 0)[0]), 'a zero batch size still makes progress');
	},

	'the run mode is incremental daily and full weekly' => static function (): void {
		$now = 1_800_000_000;
		$day = 86400;

		Assert::same('full', Similarity::resolveMode('full', $now, $now), 'an explicit full run is never downgraded');
		Assert::same('incremental', Similarity::resolveMode('incremental', 0, $now), 'an explicit incremental run is honoured');
		Assert::same('full', Similarity::resolveMode('auto', 0, $now), 'nothing was ever built — full');
		Assert::same('incremental', Similarity::resolveMode('auto', $now - 2 * $day, $now), 'two days after a full run — incremental');
		Assert::same('full', Similarity::resolveMode('auto', $now - (Similarity::FULL_REBUILD_DAYS * $day), $now), 'the weekly sweep is due on the boundary');
		Assert::same('full', Similarity::resolveMode('auto', $now - 30 * $day, $now), 'a month without a sweep — full');
		Assert::same('incremental', Similarity::resolveMode('nonsense', $now - $day, $now), 'an unknown mode falls back to auto, not to "do nothing"');
	},

	'prepared pairs are grouped per product and sliced' => static function (): void {
		$rows = array(
			array('product_id' => 1, 'similar_id' => 11, 'score' => 0.9, 'reason' => 'spec'),
			array('product_id' => 1, 'similar_id' => 12, 'score' => 0.8, 'reason' => 'category'),
			array('product_id' => 1, 'similar_id' => 13, 'score' => 0.7, 'reason' => 'spec'),
			array('product_id' => 2, 'similar_id' => 21, 'score' => 0.6, 'reason' => 'manual'),
			// A row the SQL should not have produced: self reference.
			array('product_id' => 2, 'similar_id' => 2, 'score' => 1.0, 'reason' => 'manual'),
		);

		$grouped = Similarity::groupPairs($rows, 2);

		Assert::count(2, $grouped, 'one entry per product');
		Assert::count(2, $grouped[1], 'the limit is applied per product, not globally');
		Assert::same(11, $grouped[1][0]['product_id'], 'the SQL order is kept (best first)');
		Assert::same(12, $grouped[1][1]['product_id'], 'the second column follows');
		Assert::same(0.9, $grouped[1][0]['score'], 'the score survives');
		Assert::same('category', $grouped[1][1]['reason'], 'so does the reason');
		Assert::count(1, $grouped[2], 'a self reference is dropped');

		Assert::same(array(), Similarity::groupPairs(array(), 3), 'no rows, no map');
	},

	'a dead heartbeat releases the lock' => static function (): void {
		$now = 1_800_000_000;

		Assert::false(
			Similarity::lockStale(array('heartbeat' => date('Y-m-d H:i:s', $now - 60)), $now),
			'a run that heartbeated a minute ago is alive'
		);

		Assert::true(
			Similarity::lockStale(array('heartbeat' => date('Y-m-d H:i:s', $now - Similarity::LOCK_TTL - 1)), $now),
			'a killed worker becomes stealable after LOCK_TTL'
		);

		Assert::true(
			Similarity::lockStale(array('started_at' => date('Y-m-d H:i:s', $now - 7200)), $now),
			'the start stamp is the fallback when no heartbeat exists'
		);

		Assert::true(Similarity::lockStale(array(), $now), 'a lock without any stamp is dead');
		Assert::true(Similarity::lockStale(array('heartbeat' => 'not a date'), $now), 'an unparsable stamp is dead');
	},

	'a second rebuild is refused while one is running' => static function (): void {
		$db = new FakeDb();

		// 1) last_full, 2) the run lock.
		$db->pushResult(array(array('value' => '')));
		$db->pushResult(array(array('value' => (string)json_encode(array(
			'pid'        => 4242,
			'mode'       => 'full',
			'stage'      => 'pairs',
			'done'       => 100,
			'total'      => 5000,
			'started_at' => date('Y-m-d H:i:s'),
			'heartbeat'  => date('Y-m-d H:i:s'),
		)))));

		$similarity = new Similarity(dc_scale_registry($db));
		$result = $similarity->rebuild();

		Assert::same('locked', (string)$result['skipped'], 'the second run reports why it did nothing');
		Assert::same(0, (int)$result['products'], 'and scores nothing');

		foreach ($db->queries as $sql) {
			Assert::notContains('dockercart_product_compare`', $sql, 'a refused run must not touch the prepared payloads');
			Assert::notContains('INSERT INTO', $sql, 'a refused run writes nothing');
		}
	},

	'a stale lock is stolen and a full run completes' => static function (): void {
		$db = new FakeDb();

		// 1) last_full, 2) the stale lock (no heartbeat for two days), 3) no saved
		// sweep state, 4) the visible products.
		$db->pushResult(array(array('value' => '')));
		$db->pushResult(array(array('value' => (string)json_encode(array(
			'pid'        => 1,
			'mode'       => 'full',
			'started_at' => date('Y-m-d H:i:s', time() - 2 * 86400),
			'heartbeat'  => date('Y-m-d H:i:s', time() - 2 * 86400),
		)))));
		$db->pushResult(array());
		$db->pushResult(array());

		$similarity = new Similarity(dc_scale_registry($db));
		$result = $similarity->rebuild();

		Assert::same('', (string)$result['skipped'], 'a dead lock does not block the run');
		Assert::same('full', (string)$result['mode'], 'a catalogue with no visible products is still a full run');
		Assert::false((bool)$result['incomplete'], 'nothing to do is a complete run');

		$all = implode("\n", $db->queries);

		Assert::contains('dockercart_compare_last_full', $all, 'the full run is recorded (that is what schedules the next sweep)');
		Assert::contains('DELETE FROM `oc_setting` WHERE store_id = \'0\' AND `key` = \'dockercart_compare_run_lock\'', $all, 'the lock is released in a finally block');
		Assert::false($db->hasTransactionStatement(), 'the rebuild never opens its own transaction');
	},

	'an unfinished sweep resumes from its cursor' => static function (): void {
		$db = new FakeDb();

		$saved = array(
			'mode'        => 'full',
			'since'       => '',
			'cursor'      => 42000,
			'total'       => 100000,
			'fingerprint' => Similarity::settingsFingerprint(2, 8, 0.35),
			'started_at'  => date('Y-m-d H:i:s', time() - 86400),
			'counters'    => array('pairs' => 500, 'payloads' => 42000, 'no_attributes' => 0, 'no_similar' => 0, 'too_few_rows' => 0, 'category_off' => 0),
		);

		// 1) last_full, 2) run lock (none), 3) the saved sweep, 4) the remaining ids.
		$db->pushResult(array(array('value' => '')));
		$db->pushResult(array());
		$db->pushResult(array(array('value' => (string)json_encode($saved))));
		$db->pushResult(array());

		$similarity = new Similarity(dc_scale_registry($db));
		$result = $similarity->rebuild();

		Assert::false((bool)$result['incomplete'], 'an empty tail completes the sweep');
		Assert::same(42000, (int)$result['cursor'], 'the reported cursor is the saved one');
		Assert::same(100000, (int)$result['total'], 'the sweep keeps its original size');

		$all = implode("\n", $db->queries);

		Assert::contains("p.product_id > '42000'", $all, 'only products after the cursor are re-scored');
		Assert::contains("'dockercart_compare_state_full'", $all, 'a completed sweep clears its state');
		Assert::contains('\"products\":100000', $all, 'the last-run card reports the whole sweep, not the empty tail');
	},

	'an unfinished sweep stays unfinished when the budget runs out' => static function (): void {
		$source = (string)file_get_contents(UPLOAD_DIR . '/system/library/dockercart/catalog/similarity.php');

		Assert::contains('$stats[\'incomplete\'] = true;', $source, 'the run reports that it stopped early');
		Assert::contains('$this->saveState($mode, $sweep);', $source, 'the cursor is saved after every batch');
		Assert::contains('if ($budget > 0 && $index < $last_index && (microtime(true) - $started) >= $budget)', $source, 'the budget is checked between batches');
		Assert::contains('if ($stats[\'incomplete\']) {', $source, 'an incomplete sweep skips cleanup, last_full and recordRun');
		Assert::contains('RUN_BUDGET', $source, 'a default budget exists');
	},

	'candidates come from a per-category pool, not a category self-join' => static function (): void {
		$source = (string)file_get_contents(UPLOAD_DIR . '/system/library/dockercart/catalog/similarity.php');

		Assert::contains('dc_sim_cat_top', $source, 'the pool table exists');
		Assert::contains(
			'ROW_NUMBER() OVER (PARTITION BY p2c.category_id ORDER BY t.view_total DESC, p2c.product_id ASC)',
			$source,
			'one pool per category, ranked by the same key the pair query uses'
		);
		Assert::contains(
			'JOIN `dc_sim_cat_top` tc ON (tc.category_id = a.category_id AND tc.product_id <> a.product_id)',
			$source,
			'pairs join the pool, not the whole category'
		);
		Assert::notContains(
			'JOIN `" . DB_PREFIX . "product_to_category` b ON (b.category_id = a.category_id',
			$source,
			'the O(category²) self-join is gone'
		);
		Assert::contains('WHERE ranked.rn <= " . self::CANDIDATES', $source, 'the per-product candidate cap is still applied');
	},

	'scoring and payloads run in bounded chunks' => static function (): void {
		$source = (string)file_get_contents(UPLOAD_DIR . '/system/library/dockercart/catalog/similarity.php');

		Assert::contains('$batches = self::batches($targets, self::BATCH);', $source, 'products are scored BATCH at a time');
		Assert::contains('foreach ($batches as $index => $batch)', $source, 'one batch at a time');
		Assert::contains('private function changedProductIds(', $source, 'incremental targets come from date_modified');
		Assert::contains('p.date_modified >=', $source, 'the incremental window is a real date bound');

		// Temp tables are the driver of every staging join. The optimizer has no
		// statistics for them, so without STRAIGHT_JOIN it happily starts from
		// `oc_product_to_category` (197k rows at 100k products) and probes the pair
		// table once per row — 41 s/batch instead of ~12 s.
		Assert::contains('SELECT STRAIGHT_JOIN p.product_id, p.similar_id, COUNT(*) AS shared', $source, 'spec/cat/view/order staging starts from the pair table');
		Assert::contains('SELECT STRAIGHT_JOIN p.product_id, p.similar_id,', $source, 'the scoring query starts from the pair table too');
		Assert::contains('TRUNCATE TABLE `" . $table . "`', $source, 'staging tables are truncated, not deleted (temp space is never reclaimed by DELETE)');
		Assert::notContains('DELETE FROM `" . $table . "`', $source, 'no DELETE on the staging tables');

		// The payload phase must not go back to one query/statement per product.
		$start = (int)strpos($source, 'private function buildPayloads(');
		$end = (int)strpos($source, 'private function similarMap(');
		$body = substr($source, $start, $end - $start);

		Assert::notContains('$this->forProduct(', $body, 'no per-product similar lookup');
		Assert::contains('$this->similarMap(', $body, 'pairs are read once per chunk');
		Assert::contains("foreach (array_chunk(\$payloads, self::INSERT_CHUNK)", $body, 'payloads are written in multi-row inserts');
		Assert::contains("implode(',', \$values)", $body, 'one INSERT carries INSERT_CHUNK rows');
		Assert::contains("setProgress('payloads'", $body, 'the admin panel gets progress');

		// The sweep is only safe after a full run.
		Assert::contains('if ($mode === \'full\') {', $source, 'cleanup is full-run only');
		Assert::contains('$this->cleanupOrphans($sweep[\'started_at\']);', $source, 'the sweep still happens, bounded by the sweep start (not a day window: a 300k sweep spans several nights)');
		Assert::contains('public function invalidate(): void {', $source, 'invalidate() exists');
		Assert::contains('$this->setNeedsFull(true);', $source, 'invalidate() forces the next run to be a full one');
	},

	'the worker exposes the modes and the admin panel does not block' => static function (): void {
		$worker = (string)file_get_contents(UPLOAD_DIR . '/bin/dockercart_similar_index.php');

		Assert::contains("'--full'", $worker, 'the CLI can force a full sweep');
		Assert::contains("'--incremental'", $worker, 'the CLI can force an incremental pass');
		Assert::contains("'mode'       => \$options['mode']", $worker, 'the mode reaches the library');
		Assert::contains("=== 'locked'", $worker, 'a skipped run is not an error');

		$controller = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/extension/module/dockercart_compare.php');
		$model = (string)file_get_contents(UPLOAD_DIR . '/admin/model/extension/module/dockercart_compare.php');

		Assert::contains('needsBackgroundRun()', $controller, 'a large catalogue does not run inside the request');
		Assert::contains('startBackgroundRebuild()', $controller, 'the worker is started detached');
		Assert::contains('?status=1', $controller, 'the panel can poll a running rebuild');
		Assert::contains('text_recalc_queued', $controller, 'the operator is told it runs in the background');

		Assert::contains('public function startBackgroundRebuild()', $model, 'the detach lives in the model');
		Assert::contains("'setsid' : 'nohup'", $model, 'same detach pattern as the updater');
		Assert::contains('runLock() !== null', $model, 'no second worker is spawned');
		Assert::contains('Similarity::SYNC_LIMIT', $model, 'the sync/background threshold is the library constant');

		$template = (string)file_get_contents(UPLOAD_DIR . '/admin/view/template/extension/module/dockercart_compare.twig');

		Assert::contains('dc-compare-progress', $template, 'the card shows progress');
		Assert::contains('json.queued', $template, 'the panel follows a background run');
		Assert::contains('startPolling();', $template, 'a reloaded page resumes polling');

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$file = (string)file_get_contents(UPLOAD_DIR . '/admin/language/' . $locale . '/extension/module/dockercart_compare.php');

			foreach (array('text_mode_full', 'text_mode_incremental', 'text_last_full', 'text_recalc_queued', 'text_recalc_progress', 'text_recalc_idle', 'error_recalc_start', 'text_rebuild_progress', 'text_seconds') as $key) {
				Assert::contains("\$_['" . $key . "']", $file, $key . ' missing in ' . $locale);
			}
		}
	},

	'a category switch invalidates the prepared payloads' => static function (): void {
		$category = (string)file_get_contents(UPLOAD_DIR . '/admin/model/catalog/category.php');

		// The switch decides which products get a payload, and an incremental run
		// never revisits products whose own date_modified did not move.
		Assert::contains('invalidateCompareOnSwitch(', $category, 'the switch is compared before the UPDATE');
		Assert::contains('$this->model_extension_module_dockercart_compare->invalidate();', $category, 'a changed switch drops the payloads');
		Assert::contains('if (!$current->num_rows || (string)$current->row[\'compare_block\'] === $new_value)', $category, 'an unrelated category save touches nothing');
	},
);
