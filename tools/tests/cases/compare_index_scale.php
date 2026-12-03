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
			'scoring'     => Similarity::SCORE_VERSION,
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

	'a sweep saved by another scoring recipe starts over' => static function (): void {
		$db = new FakeDb();

		$saved = array(
			'mode'        => 'full',
			'since'       => '',
			'cursor'      => 42000,
			'total'       => 100000,
			'fingerprint' => Similarity::settingsFingerprint(2, 8, 0.35),
			// No `scoring` key: the state was written before the store-language /
			// view-window fix, so its pairs cannot be mixed with the new recipe.
			'started_at'  => date('Y-m-d H:i:s', time() - 86400),
			'counters'    => array('pairs' => 500),
		);

		$db->pushResult(array(array('value' => '')));
		$db->pushResult(array());
		$db->pushResult(array(array('value' => (string)json_encode($saved))));
		$db->pushResult(array());

		$result = (new Similarity(dc_scale_registry($db)))->rebuild(array('mode' => 'full'));

		Assert::same(0, (int)$result['cursor'], 'the old cursor is not resumed');
		Assert::same(0, (int)$result['total'], 'and the sweep size is recomputed');
	},

	'an unfinished sweep stays unfinished when the budget runs out' => static function (): void {
		$source = (string)file_get_contents(UPLOAD_DIR . '/system/library/dockercart/catalog/similarity.php');

		Assert::contains('$stats[\'incomplete\'] = true;', $source, 'the run reports that it stopped early');
		Assert::contains('$this->saveState($mode, $sweep);', $source, 'the cursor is saved after every batch');
		Assert::contains('if ($budget > 0 && $index < $last_index && (microtime(true) - $started) >= $budget)', $source, 'the budget is checked between batches');
		Assert::contains('if ($stats[\'incomplete\']) {', $source, 'an incomplete sweep skips cleanup, last_full and recordRun');
		Assert::contains('RUN_BUDGET', $source, 'a default budget exists');

		// The attempt is written in the `finally`, outside the complete/incomplete
		// branch: that is the whole point — a budget stop or a database error must
		// not leave the card saying "never".
		Assert::contains("SETTING_LAST_ATTEMPT", $source, 'attempts have their own setting');
		Assert::contains('$this->recordAttempt($stats, $mode, $attempt);', $source, 'every finished sweep records an attempt');
		Assert::contains('$attempt[\'error\'] = $e->getMessage();', $source, 'a crashed pass records why it died');
	},

	'the last-run card reports the last attempt, not payload write times' => static function (): void {
		$db = new FakeDb();

		// Order of indexStats() reads: needs_full, pairs, payloads, products,
		// indexed, completed last_run, last_full, last_attempt, sweep state
		// (full + incremental), run lock.
		$db->pushResult(array());
		$db->pushResult(array(array('total' => 5379)));
		$db->pushResult(array(array('total' => 183)));
		$db->pushResult(array(array('total' => 3539)));
		$db->pushResult(array(array('total' => 183)));
		$db->pushResult(array(array('value' => (string)json_encode(array(
			'date'    => '2026-12-01 10:00:00',
			'mode'    => 'full',
			'seconds' => 60,
		)))));
		$db->pushResult(array(array('value' => '2026-11-01 10:00:00')));
		$db->pushResult(array(array('value' => (string)json_encode(array(
			'date'       => '2026-12-03 15:15:14',
			'started_at' => '2026-12-03 14:44:40',
			'mode'       => 'full',
			'incomplete' => true,
			'done'       => 2000,
			'total'      => 3539,
			'seconds'    => 1833.73,
			'error'      => '',
		)))));
		$db->pushResult(array(array('value' => (string)json_encode(array(
			'mode'        => 'full',
			'cursor'      => 4629,
			'done'        => 2000,
			'total'       => 3539,
			'started_at'  => '2026-12-03 14:44:40',
			'fingerprint' => Similarity::payloadSettings(new \Config())['fingerprint'],
			'scoring'     => Similarity::SCORE_VERSION,
		)))));
		$db->pushResult(array());
		$db->pushResult(array());

		$stats = (new Similarity(dc_scale_registry($db)))->indexStats();

		Assert::same('2026-12-03 15:15:14', $stats['last_run'], 'the badge shows the attempt, not the completed run');
		Assert::true($stats['last_incomplete'], 'an interrupted sweep is visible as such');
		Assert::same(2000, $stats['last_done'], 'the card can say how far it got');
		Assert::same(3539, $stats['last_total'], 'and of how many products');
		Assert::same(1833.73, $stats['last_seconds'], 'the attempt duration comes from the attempt');
		Assert::same(2000, $stats['pending']['done'] ?? 0, 'a resumable sweep still shows its progress');

		$payload_sql = '';

		foreach ($db->queries as $sql) {
			if (strpos($sql, 'dockercart_product_compare') !== false && stripos($sql, 'SELECT COUNT') === 0) {
				$payload_sql = $sql;
			}
		}

		Assert::notContains('MAX(date_modified)', $payload_sql, 'a partial payload write is not a rebuild timestamp');
		Assert::notContains('MAX(date_modified) AS last_run', repo_file('upload/system/library/dockercart/catalog/similarity.php'), 'the payload table is no longer a last-run source at all');
	},

	'a stale sweep cursor is not advertised as pending work' => static function (): void {
		$db = new FakeDb();

		// indexStats() read order: needs_full, pairs, payloads, products, indexed,
		// last_run, last_full, last_attempt, state_full, state_incremental, lock.
		$db->pushResult(array());
		$db->pushResult(array(array('total' => 5379)));
		$db->pushResult(array(array('total' => 183)));
		$db->pushResult(array(array('total' => 3539)));
		$db->pushResult(array(array('total' => 183)));
		$db->pushResult(array());
		$db->pushResult(array());
		$db->pushResult(array());

		// Same shape the 14:44 sweep saved: no `scoring` key, so resumeState()
		// discards it and the worker starts from zero. The card must not keep
		// showing its 2000 / 3539 forever.
		$db->pushResult(array(array('value' => (string)json_encode(array(
			'mode'        => 'full',
			'cursor'      => 4629,
			'done'        => 2000,
			'total'       => 3539,
			'started_at'  => '2026-12-03 14:44:40',
			'fingerprint' => Similarity::payloadSettings(new \Config())['fingerprint'],
		)))));
		$db->pushResult(array());
		$db->pushResult(array());

		$stats = (new Similarity(dc_scale_registry($db)))->indexStats();

		Assert::same(array(), $stats['pending'], 'a cursor the worker would discard is not shown as unfinished');
	},


	'a completed run records its attempt and builds specs in the store language' => static function (): void {
		$db = new FakeDb();

		// 1) last_full, 2) run lock (free), 3) no saved sweep, 4) one product,
		// 5) the resolved spec language, 6-7) its category chain + visibility.
		// Everything after that may answer empty.
		$db->pushResult(array());
		$db->pushResult(array());
		$db->pushResult(array());
		$db->pushResult(array(array('product_id' => 10)));
		$db->pushResult(array(array('language_id' => 7)));
		$db->pushResult(array(array('category_id' => 5, 'path_id' => 5, 'level' => 0, 'compare_block' => 'inherit')));
		$db->pushResult(array(array('product_id' => 10, 'main_category_id' => 5, 'first_category_id' => 5)));

		$similarity = new Similarity(dc_scale_registry($db, array('config_language' => 'ru-ua')));
		$result = $similarity->rebuild(array('mode' => 'full', 'languages' => array(1, 2)));

		Assert::false((bool)$result['incomplete'], 'one product fits into the budget');
		Assert::same('full', (string)$result['mode']);

		$all = implode("\n", $db->queries);

		Assert::contains("pa.language_id = '7'", $all, 'spec fingerprints come from the store language, not a hard-coded 1');
		Assert::contains('dockercart_compare_last_attempt', $all, 'the attempt is recorded');
		Assert::contains('\"incomplete\":false', $all, 'a finished run says so');
		Assert::contains('date_modified >= (NOW() - INTERVAL 90 DAY)', $all, 'the co-view source is bounded by the behaviour window');
		Assert::contains('DELETE FROM `oc_dockercart_viewed_product`', $all, 'the raw view log is pruned');
		Assert::contains('LIMIT 10000', $all, 'the prune is chunked, not one long DELETE');

		$last_run_sql = '';

		foreach ($db->queries as $sql) {
			if (strpos($sql, 'dockercart_compare_last_run') !== false) {
				$last_run_sql = str_replace('\\"', '"', $sql);
			}
		}

		Assert::true((bool)preg_match('/"no_attributes":(\d+)/', $last_run_sql, $match), 'the last-run record carries the reason counter');
		Assert::same('1', $match[1], 'a product without attributes is counted once, not once per language');
		Assert::true((bool)preg_match('/"batches":(\d+)/', $last_run_sql, $match), 'the last-run record carries the batch count');
		Assert::same('1', $match[1], 'the batch count is no longer 0');
	},

	'a crashed run still records an attempt with the error' => static function (): void {
		$db = new FakeDb();

		$db->pushResult(array());
		$db->pushResult(array());
		$db->pushResult(array());
		$db->pushResult(array(array('product_id' => 10)));
		$db->pushResult(array(array('language_id' => 3)));

		$db->failOn('dc_sim_attr', 'MySQL server has gone away');

		Assert::throws(\Exception::class, static function () use ($db): void {
			(new Similarity(dc_scale_registry($db, array('config_language' => 'ru-ua'))))->rebuild(array('mode' => 'full'));
		}, 'the database error still escapes the worker');

		$all = implode("\n", $db->queries);

		Assert::contains('dockercart_compare_last_attempt', $all, 'a killed pass is not "never ran"');
		Assert::contains('\"incomplete\":true', $all, 'it is marked unfinished');
		Assert::contains('MySQL server has gone away', $all, 'and carries the reason');
	},

	'the lock is only held and released by its owner' => static function (): void {
		$db = new FakeDb();
		$db->pushResult(array()); // no lock yet

		$similarity = new Similarity(dc_scale_registry($db));

		$acquire = new \ReflectionMethod(Similarity::class, 'acquireLock');
		$release = new \ReflectionMethod(Similarity::class, 'releaseLock');
		$token_property = new \ReflectionProperty(Similarity::class, 'lock_token');

		$acquire->setAccessible(true);
		$release->setAccessible(true);
		$token_property->setAccessible(true);

		Assert::true($acquire->invoke($similarity, 'full'), 'a free lock is taken');

		$token = (string)$token_property->getValue($similarity);

		Assert::same(16, strlen($token), 'the lock carries an ownership token');

		$before = count($db->queries);
		$release->invoke($similarity);
		$delete = implode("\n", array_slice($db->queries, $before));

		Assert::contains('dockercart_compare_run_lock', $delete, 'the release targets the run lock');
		Assert::contains($token, $delete, 'and only the row carrying our token (a stolen lock survives)');
		Assert::same('', (string)$token_property->getValue($similarity), 'the token is cleared after the release');

		// A worker whose lock was stolen must not write progress into it.
		$stolen = new FakeDb();
		$stolen->pushResult(array(array('value' => (string)json_encode(array(
			'token'     => 'someone-elses-token',
			'heartbeat' => date('Y-m-d H:i:s'),
		)))));

		$other = new Similarity(dc_scale_registry($stolen));
		$progress = new \ReflectionMethod(Similarity::class, 'setProgress');
		$progress->setAccessible(true);
		$progress->invoke($other, 'pairs', 10, 100);

		Assert::notContains('UPDATE `oc_setting`', implode("\n", $stolen->queries), 'a lock owned by another worker is left alone');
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
		Assert::contains('foreach (self::batches($batch, self::SCORE_CHUNK) as $chunk)', $source, 'a batch is scored in SCORE_CHUNK sub-batches');
		Assert::contains('$this->heartbeat();', $source, 'the lock heartbeat is refreshed between sub-batches');
		Assert::contains('$this->pruneViewedProducts();', $source, 'the view log is pruned before it is copied');
		Assert::contains('INTERVAL " . (int)self::VIEW_WINDOW_DAYS . " DAY', $source, 'behaviour signals are bounded by a day window');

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
		Assert::notContains("config_language_id', 1", $worker, 'the worker does not hard-code a language id (the library resolves the store language)');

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
