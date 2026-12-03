<?php
/**
 * Similar-products index: scoring, precomputation and lookup.
 *
 * The product page never computes similarity itself. This class
 *
 *   - scores product pairs from six signals (spec overlap, price corridor,
 *     category overlap, brand, co-view and co-purchase behaviour) plus the
 *     manually pinned `oc_product_similar` pairs,
 *   - keeps the top-N pairs per product in `oc_dockercart_product_similarity`,
 *   - prebuilds the ready-to-render comparison payload per language in
 *     `oc_dockercart_product_compare` (see Dockercart\Catalog\Comparison),
 *   - and answers the storefront with one indexed SELECT (`forProduct()`).
 *
 * Candidates are bounded twice, so a catalogue of 300k products costs a linear
 * number of bounded queries instead of one quadratic self-join:
 *
 *   - `dc_sim_cat_top` keeps the `CANDIDATES` most-viewed products of every
 *     category; the pair query ranks the union per product, which is exactly
 *     the set the unbounded category self-join produced (every member of the
 *     global top-K is inside the top-K of at least one of its categories),
 *   - products are scored in `BATCH`-sized chunks, so no query ever carries a
 *     list of the whole catalogue.
 *
 * A run is `full` (whole catalogue, weekly), `incremental` (products whose
 * `date_modified` moved since the previous run) or `product` (one product, from
 * the admin panel). A heartbeat lock in `oc_setting` keeps two runs apart.
 *
 * Weights are constants, exactly like Delivery::limits(), so the formula is
 * testable and documented in one place.
 *
 * @package    DockerCart
 * @subpackage Library
 */

declare(strict_types=1);

namespace Dockercart\Catalog;

final class Similarity {
	/** Score weights; they sum to 1.0 (before bonuses/penalties). */
	public const WEIGHTS = array(
		'spec'     => 0.40,
		'price'    => 0.20,
		'category' => 0.10,
		'brand'    => 0.10,
		'views'    => 0.15,
		'orders'   => 0.05,
	);

	/** Manually pinned pairs (`oc_product_similar`) are always worth showing. */
	public const MANUAL_BONUS = 0.30;

	/** Out-of-stock substitutes are worse; in-stock ones are better. */
	public const STOCK_BONUS = 0.10;

	public const OUT_OF_STOCK_PENALTY = 0.15;

	/**
	 * Candidates considered per product when building pairs, and the size of the
	 * per-category pool (`dc_sim_cat_top`) they are drawn from.
	 */
	public const CANDIDATES = 300;

	/** Products per scoring batch — bounds every rebuild query and its temp tables. */
	public const BATCH = 1000;

	/** Products per payload chunk (attribute + similar reads, payload writes). */
	public const PAYLOAD_CHUNK = 500;

	/** Payload rows per multi-row INSERT. */
	public const INSERT_CHUNK = 100;

	/**
	 * `auto` mode rebuilds the whole catalogue when the last full run is older
	 * than this — behaviour signals and candidate popularity drift, and the
	 * incremental pass only re-scores changed products.
	 */
	public const FULL_REBUILD_DAYS = 7;

	/** A manual "rebuild now" up to this many products runs inside the request. */
	public const SYNC_LIMIT = 2000;

	/**
	 * Seconds one invocation may spend before it saves its cursor and stops.
	 * A catalogue larger than `~150k` products needs more than one nightly run for
	 * a full sweep, so the sweep resumes on the next run instead of being killed by
	 * the scheduler (`SCHEDULER_WORKER_TIMEOUT`, 1 h) half-way and starting over.
	 * 0 disables the budget (CLI with `--budget=0`).
	 */
	public const RUN_BUDGET = 1800;

	/** A run that has not updated its heartbeat for this long is considered dead. */
	public const LOCK_TTL = 900;

	/**
	 * Products per scoring sub-batch. `scoreBatch()` splits a `BATCH` into these
	 * so the lock heartbeat is refreshed *inside* the expensive part of a batch
	 * (the co-view join), not only after it: one 1000-product batch took ~20 min
	 * on a store with 750k view rows, while `LOCK_TTL` is 15 min — a live worker
	 * looked dead and a second run could steal its lock.
	 */
	public const SCORE_CHUNK = 250;

	/**
	 * Behaviour window for co-view signals, in days. Views older than this say
	 * nothing about today's substitutes and are not copied into `dc_sim_viewer`;
	 * the raw log is pruned to the same window (see `pruneViewedProducts()`).
	 */
	public const VIEW_WINDOW_DAYS = 90;

	/** Rows per `DELETE` when pruning `oc_dockercart_viewed_product`. */
	public const VIEW_PRUNE_CHUNK = 10000;

	/**
	 * Version of the *scoring recipe* (spec language, behaviour window,
	 * fingerprints). A saved sweep cursor from another recipe is discarded, so a
	 * deploy never mixes pairs produced by two different scoring rules — the old
	 * code scored with a hard-coded language and an unbounded view history.
	 * Bump this whenever the pair builder changes in a way that must re-score.
	 */
	public const SCORE_VERSION = 2;

	/** `oc_setting` keys this class owns (code `dockercart_compare`). */
	public const SETTING_STAMP = 'dockercart_compare_index_stamp';
	public const SETTING_LAST_RUN = 'dockercart_compare_last_run';
	public const SETTING_LAST_ATTEMPT = 'dockercart_compare_last_attempt';
	public const SETTING_LAST_FULL = 'dockercart_compare_last_full';
	public const SETTING_NEEDS_FULL = 'dockercart_compare_needs_full';
	public const SETTING_LOCK = 'dockercart_compare_run_lock';

	/** Prefix of the resumable-sweep state (`..._state_full` / `..._state_incremental`). */
	public const SETTING_STATE = 'dockercart_compare_state_';

	/** Counters a sweep accumulates across its runs (for the admin card). */
	public const SWEEP_COUNTERS = array('pairs', 'payloads', 'no_attributes', 'no_similar', 'too_few_rows', 'category_off', 'batches');

	/** Pairs written per product. */
	public const TOP_N = 12;

	/** Pairs below this score are not stored at all. */
	public const MIN_STORE_SCORE = 0.30;

	/** The storefront ignores rows older than this. */
	public const STALE_DAYS = 14;

	/**
	 * Rows the worker has not refreshed for this many days are deleted at the end
	 * of a *full* run — the fallback bound; a sweep that spans several runs deletes
	 * everything it did not refresh since its own start instead (see
	 * `cleanupOrphans()`). Deliberately much shorter than `STALE_DAYS`: this is the
	 * worker's own garbage collection, not the storefront's staleness bound — the
	 * storefront falls back to the live build for `STALE_DAYS`, while the worker
	 * simply removes what the sweep should have refreshed. An *incremental* run
	 * never sweeps: it refreshed a few products and would delete everything it did
	 * not touch.
	 */
	public const CLEANUP_DAYS = 2;

	/** @var \DB */
	private $db;

	/** @var \Config */
	private $config;

	/** @var \Log|null */
	private $log;

	/** Token of the run lock this process owns ('' when it holds none). */
	private $lock_token = '';

	public function __construct(\Registry $registry) {
		$this->db = $registry->get('db');
		$this->config = $registry->get('config');
		$this->log = $registry->get('log');
	}

	// ────────────────────────────────────────────────────────────
	//  Pure scoring helpers (unit-tested without a database)
	// ────────────────────────────────────────────────────────────

	/**
	 * Jaccard index: shared / union, guarded against empty sets.
	 *
	 * @param float $shared
	 * @param float $a_total
	 * @param float $b_total
	 * @return float
	 */
	public static function jaccard(float $shared, float $a_total, float $b_total): float {
		$union = $a_total + $b_total - $shared;

		if ($union <= 0) {
			return 0.0;
		}

		return max(0.0, min(1.0, $shared / $union));
	}

	/**
	 * Cosine-style similarity for behavioural counts.
	 *
	 * @param float $shared
	 * @param float $a_total
	 * @param float $b_total
	 * @return float
	 */
	public static function cosine(float $shared, float $a_total, float $b_total): float {
		if ($shared <= 0 || $a_total <= 0 || $b_total <= 0) {
			return 0.0;
		}

		return max(0.0, min(1.0, $shared / sqrt($a_total * $b_total)));
	}

	/**
	 * Price proximity: 1.0 for the same price, 0.0 at a 3× gap and beyond.
	 *
	 * @param float $a
	 * @param float $b
	 * @return float
	 */
	public static function priceScore(float $a, float $b): float {
		if ($a <= 0 || $b <= 0) {
			return 0.0;
		}

		$ratio = abs(log($a / $b));

		return max(0.0, 1.0 - $ratio / log(3.0));
	}

	/**
	 * Combine the component scores into the final 0..1 ranking.
	 *
	 * @param array<string, float> $parts spec, price, category, brand, views,
	 *        orders (each 0..1), in_stock (bool), manual (bool)
	 * @return float
	 */
	public static function score(array $parts): float {
		$total = 0.0;

		foreach (self::WEIGHTS as $key => $weight) {
			$value = (float)($parts[$key] ?? 0.0);
			$total += $weight * max(0.0, min(1.0, $value));
		}

		$total += !empty($parts['in_stock']) ? self::STOCK_BONUS : -self::OUT_OF_STOCK_PENALTY;
		$total += !empty($parts['manual']) ? self::MANUAL_BONUS : 0.0;

		return round(max(0.0, min(1.0, $total)), 4);
	}

	/**
	 * Split ids into bounded batches (unique, ordered like the input).
	 *
	 * @param array<int, mixed> $ids
	 * @param int               $size
	 * @return array<int, array<int, int>>
	 */
	public static function batches(array $ids, int $size = self::BATCH): array {
		$size = max(1, $size);
		$ids = array_values(array_unique(array_map('intval', $ids)));

		return $ids ? array_chunk($ids, $size) : array();
	}

	/**
	 * Normalise the requested run mode.
	 *
	 * `auto` is what the scheduler uses: incremental daily, a full sweep once the
	 * last one is older than `FULL_REBUILD_DAYS` (behaviour signals and candidate
	 * popularity drift, and an incremental pass only re-scores changed products).
	 * An unknown value falls back to `auto`, never to "do nothing".
	 *
	 * @param string $mode     'auto' | 'full' | 'incremental'
	 * @param int    $last_full unix stamp of the last successful full run (0 = never)
	 * @param int    $now
	 * @return string 'full' | 'incremental'
	 */
	public static function resolveMode(string $mode, int $last_full, int $now = 0): string {
		$mode = strtolower(trim($mode));

		if ($mode === 'full' || $mode === 'incremental') {
			return $mode;
		}

		$now = $now ?: time();

		if ($last_full <= 0 || ($now - $last_full) >= self::FULL_REBUILD_DAYS * 86400) {
			return 'full';
		}

		return 'incremental';
	}

	/**
	 * Group prepared pair rows by product, keeping the first `$limit` of each.
	 *
	 * The SQL already ordered every partition (in stock first, then score); this
	 * only slices it, so one bulk query replaces one `forProduct()` per product
	 * in the payload phase while keeping the exact storefront order.
	 *
	 * @param array<int, array<string, mixed>> $rows
	 * @param int                              $limit
	 * @return array<int, array<int, array{product_id:int,score:float,reason:string}>>
	 */
	public static function groupPairs(array $rows, int $limit = self::TOP_N): array {
		$limit = max(1, $limit);
		$grouped = array();

		foreach ($rows as $row) {
			$product_id = (int)($row['product_id'] ?? 0);
			$similar_id = (int)($row['similar_id'] ?? 0);

			if ($product_id <= 0 || $similar_id <= 0 || $similar_id === $product_id) {
				continue;
			}

			if (isset($grouped[$product_id]) && count($grouped[$product_id]) >= $limit) {
				continue;
			}

			$grouped[$product_id][] = array(
				'product_id' => $similar_id,
				'score'      => (float)($row['score'] ?? 0.0),
				'reason'     => (string)($row['reason'] ?? ''),
			);
		}

		return $grouped;
	}

	/**
	 * A lock whose heartbeat stopped is dead (a killed worker must not block the
	 * next run forever). The heartbeat, not the PID, is what is checked: the
	 * scheduler, the web panel and a CLI rebuild live in different containers.
	 *
	 * @param array<string, mixed> $lock
	 * @param int                  $now
	 * @return bool
	 */
	public static function lockStale(array $lock, int $now = 0): bool {
		$now = $now ?: time();

		foreach (array('heartbeat', 'started_at') as $key) {
			if (empty($lock[$key])) {
				continue;
			}

			$stamp = strtotime((string)$lock[$key]);

			if ($stamp !== false) {
				return ($now - $stamp) > self::LOCK_TTL;
			}
		}

		return true;
	}

	/**
	 * Decide whether a cached/rendered payload has to be rebuilt.
	 *
	 * @param array $rows rows of `oc_dockercart_product_compare` (0 or 1 is enough)
	 * @param int   $now
	 * @return bool
	 */
	public static function isStale(array $rows, int $now = 0): bool {
		if (!$rows) {
			return true;
		}

		$now = $now ?: time();
		$oldest = null;

		foreach ($rows as $row) {
			$stamp = isset($row['date_modified']) ? strtotime((string)$row['date_modified']) : false;

			if ($stamp === false) {
				return true;
			}

			if ($oldest === null || $stamp < $oldest) {
				$oldest = $stamp;
			}
		}

		return ($now - (int)$oldest) > self::STALE_DAYS * 86400;
	}

	/** Hard cap on competitor columns (the table is unusable beyond this). */
	public const MAX_COLUMNS = 3;

	/**
	 * Normalised payload-shaping settings.
	 *
	 * The worker, the storefront fallback and the cache guard all read them from
	 * here, so a value can never be normalised one way in one place and another
	 * way elsewhere (that would make every fingerprint mismatch and silently
	 * disable the fast path).
	 *
	 * @param \Config $config
	 * @return array{columns:int,rows:int,min_score:float,fingerprint:string}
	 */
	public static function payloadSettings($config): array {
		$columns = (int)($config->get('module_dockercart_compare_columns') ?? 0);

		if ($columns <= 0) {
			$columns = 2;
		}

		$columns = max(1, min(self::MAX_COLUMNS, $columns));

		$rows = (int)($config->get('module_dockercart_compare_rows') ?? 0);

		if ($rows <= 0) {
			$rows = Comparison::VISIBLE_DEFAULT;
		}

		$rows = max(Comparison::MIN_SPEC_ROWS, $rows);

		$min_score = $config->has('module_dockercart_compare_min_score')
			? (float)$config->get('module_dockercart_compare_min_score')
			: 0.35;

		$min_score = max(0.0, min(1.0, $min_score));

		return array(
			'columns'     => $columns,
			'rows'        => $rows,
			'min_score'   => $min_score,
			'fingerprint' => self::settingsFingerprint($columns, $rows, $min_score),
		);
	}

	/**
	 * Fingerprint of the settings that shape a payload (columns, visible rows,
	 * minimum score). The worker stamps it into every payload; the storefront
	 * discards a payload whose fingerprint no longer matches the configuration,
	 * so a settings change takes effect immediately instead of at the next
	 * nightly rebuild.
	 *
	 * @param int   $columns
	 * @param int   $rows
	 * @param float $min_score
	 * @return string
	 */
	public static function settingsFingerprint(int $columns, int $rows, float $min_score): string {
		return substr(md5($columns . '|' . $rows . '|' . number_format($min_score, 4, '.', '')), 0, 12);
	}

	/**
	 * Drop the prepared payloads and bump the index stamp.
	 *
	 * Used when the module settings change shape (columns/rows/min score) or a
	 * category switch / attribute rule changes the row set: the storefront then
	 * falls back to the live build — still correct, a few queries more — until the
	 * worker (or the "rebuild now" button) refills the table.
	 *
	 * The `needs_full` marker is what makes that refill happen: an incremental run
	 * only touches products whose `date_modified` moved, so without the marker the
	 * catalogue would stay payload-less until the next weekly sweep.
	 *
	 * @return void
	 */
	public function invalidate(): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "dockercart_product_compare`");

		$this->setNeedsFull(true);

		$this->touchStamp();
	}

	// ────────────────────────────────────────────────────────────
	//  Storefront lookup
	// ────────────────────────────────────────────────────────────

	/**
	 * Top similar products for one product, in-stock first.
	 *
	 * @param int   $product_id
	 * @param int   $limit
	 * @param float $min_score
	 * @return array<int, array{product_id:int, score:float, reason:string}>
	 */
	public function forProduct(int $product_id, int $limit = self::TOP_N, float $min_score = 0.0): array {
		$product_id = (int)$product_id;
		$limit = max(1, (int)$limit);
		$store_id = (int)($this->config->get('config_store_id') ?? 0);

		if ($product_id <= 0) {
			return array();
		}

		$query = $this->db->query(
			"SELECT s.similar_id AS product_id, s.score, s.reason
			 FROM `" . DB_PREFIX . "dockercart_product_similarity` s
			 JOIN `" . DB_PREFIX . "product` p ON (p.product_id = s.similar_id AND p.status = '1' AND p.date_available <= NOW() AND p.discontinued = '0')
			 JOIN `" . DB_PREFIX . "product_to_store` p2s ON (p2s.product_id = s.similar_id AND p2s.store_id = '" . $store_id . "')
			 WHERE s.product_id = '" . $product_id . "'
			   AND s.score >= '" . (float)max(0.0, min(1.0, $min_score)) . "'
			   AND s.similar_id <> '" . $product_id . "'
			 ORDER BY (p.quantity <= 0 AND p.preorder = '0') ASC, s.score DESC, s.similar_id ASC
			 LIMIT " . $limit
		);

		$rows = array();

		foreach ($query->rows as $row) {
			$rows[] = array(
				'product_id' => (int)$row['product_id'],
				'score'      => (float)$row['score'],
				'reason'     => (string)$row['reason'],
			);
		}

		return $rows;
	}

	/**
	 * Stored payload for one product/language (null when absent or stale).
	 *
	 * @param int $product_id
	 * @param int $language_id
	 * @return array{payload:array<string,mixed>,rows_total:int,source:string}|null
	 */
	public function payload(int $product_id, int $language_id) {
		$query = $this->db->query(
			"SELECT payload, rows_total, source, date_modified
			 FROM `" . DB_PREFIX . "dockercart_product_compare`
			 WHERE product_id = '" . (int)$product_id . "' AND language_id = '" . (int)$language_id . "'"
		);

		if (!$query->num_rows) {
			return null;
		}

		$row = $query->row;

		if (self::isStale(array($row))) {
			return null;
		}

		$payload = json_decode((string)$row['payload'], true);

		if (!is_array($payload) || empty($payload['rows']) || empty($payload['columns'])) {
			return null;
		}

		return array(
			'payload'    => $payload,
			'rows_total' => (int)$row['rows_total'],
			'source'     => (string)$row['source'],
		);
	}

	/**
	 * Index version, used in the storefront cache key.
	 *
	 * @return int
	 */
	public function stamp(): int {
		return (int)($this->config->get('dockercart_compare_index_stamp') ?? 0);
	}

	/**
	 * Counters for the admin statistics card.
	 *
	 * @return array<string, mixed>
	 */
	public function indexStats(): array {
		$stats = array(
			'pairs'          => 0,
			'payloads'       => 0,
			'products'       => 0,
			'indexed'        => 0,
			'no_attributes'  => 0,
			'no_payload'     => 0,
			'no_similar'     => 0,
			'too_few_rows'   => 0,
			'category_off'   => 0,
			'last_run'       => '',
			'last_mode'      => '',
			'last_full'      => '',
			'last_seconds'   => 0,
			'last_incomplete' => false,
			'last_done'      => 0,
			'last_total'     => 0,
			'last_error'     => '',
			'last_attempt'   => array(),
			'stamp'          => $this->stamp(),
			'running'        => false,
			'progress'       => array('stage' => '', 'done' => 0, 'total' => 0),
			'pending'        => array(),
			'needs_full'     => $this->needsFull(),
		);

		$pairs = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "dockercart_product_similarity`");
		$stats['pairs'] = (int)($pairs->row['total'] ?? 0);

		// Deliberately no MAX(date_modified) here: that is the write time of a
		// *payload*, which a budget-stopped sweep refreshes product by product.
		// Reporting it as "last rebuild" made the card look fresh after a partial
		// run (and fall back to "never" after invalidate() truncated the table).
		// The attempt record below is the only source for the badge.
		$payloads = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "dockercart_product_compare`");
		$stats['payloads'] = (int)($payloads->row['total'] ?? 0);

		$products = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "product` p JOIN `" . DB_PREFIX . "product_to_store` p2s ON (p2s.product_id = p.product_id AND p2s.store_id = '0') WHERE p.status = '1' AND p.date_available <= NOW() AND p.discontinued = '0'");
		$stats['products'] = (int)($products->row['total'] ?? 0);

		$indexed = $this->db->query("SELECT COUNT(DISTINCT product_id) AS total FROM `" . DB_PREFIX . "dockercart_product_compare`");
		$stats['indexed'] = (int)($indexed->row['total'] ?? 0);

		$stats['no_attributes'] = max(0, $stats['products'] - $stats['indexed']);

		$meta = $this->db->query("SELECT `value` FROM `" . DB_PREFIX . "setting` WHERE store_id = '0' AND `key` = '" . self::SETTING_LAST_RUN . "' ORDER BY setting_id DESC LIMIT 1");

		if ($meta->num_rows) {
			$decoded = json_decode((string)$meta->row['value'], true);

			if (is_array($decoded)) {
				$stats['category_off'] = (int)($decoded['category_off'] ?? 0);
				// The last run knows *why* a product produced no payload; the
				// arithmetic above can only say "some products have no block".
				$stats['no_payload'] = (int)($decoded['no_attributes'] ?? 0);
				$stats['no_similar'] = (int)($decoded['no_similar'] ?? 0);
				$stats['too_few_rows'] = (int)($decoded['too_few_rows'] ?? 0);
				$stats['last_seconds'] = (float)($decoded['seconds'] ?? 0);
				$stats['last_run'] = (string)($decoded['date'] ?? '');
				$stats['last_mode'] = (string)($decoded['mode'] ?? '');
			}
		}

		$stats['last_full'] = $this->getSetting(self::SETTING_LAST_FULL);

		// The badge reports the last *attempt*, not the last completed sweep: a
		// run stopped by RUN_BUDGET (or killed by the database) is exactly what the
		// operator needs to see, and "never" while the index is half-built is a
		// lie. The counters above stay from the last completed run — they describe
		// the whole catalogue and a partial pass cannot know them.
		$attempt = json_decode($this->getSetting(self::SETTING_LAST_ATTEMPT), true);

		if (is_array($attempt) && !empty($attempt['date'])) {
			$stats['last_attempt'] = $attempt;
			$stats['last_run'] = (string)$attempt['date'];
			$stats['last_mode'] = (string)($attempt['mode'] ?? '');
			$stats['last_seconds'] = (float)($attempt['seconds'] ?? 0);
			$stats['last_incomplete'] = !empty($attempt['incomplete']);
			$stats['last_done'] = (int)($attempt['done'] ?? 0);
			$stats['last_total'] = (int)($attempt['total'] ?? 0);
			$stats['last_error'] = (string)($attempt['error'] ?? '');
		}

		// A sweep that ran out of time: say so instead of showing an old "last run"
		// and letting the operator think the index is current. The state goes through
		// the same checks as `resumeState()`: a cursor saved by another payload shape
		// or another scoring recipe (or an incremental state whose `since` no longer
		// matches) will never be resumed, so showing it as "unfinished" is a phantom
		// progress bar that survives until the next completed sweep.
		$fingerprint = self::payloadSettings($this->config)['fingerprint'];

		foreach (array('full', 'incremental') as $sweep_mode) {
			$raw = $this->getSetting($this->stateKey($sweep_mode));

			if ($raw === '') {
				continue;
			}

			$state = json_decode($raw, true);

			if (!is_array($state)) {
				continue;
			}

			$since = $sweep_mode === 'incremental' ? $this->incrementalSince() : '';

			if (!$this->stateUsable($sweep_mode, $state, $fingerprint, $since)) {
				continue;
			}

			$stats['pending'] = array(
				'mode'       => $sweep_mode,
				'done'       => (int)($state['done'] ?? $state['cursor'] ?? 0),
				'total'      => (int)($state['total'] ?? 0),
				'started_at' => (string)($state['started_at'] ?? ''),
			);

			break;
		}

		// A run in progress, so the panel can say what it is doing instead of
		// looking frozen (a full sweep of a large catalogue is not instant).
		$lock = $this->runLock();

		if ($lock !== null && !self::lockStale($lock)) {
			$stats['running'] = true;
			$stats['progress'] = array(
				'stage' => (string)($lock['stage'] ?? ''),
				'done'  => (int)($lock['done'] ?? 0),
				'total' => (int)($lock['total'] ?? 0),
				'mode'  => (string)($lock['mode'] ?? ''),
			);
		}

		return $stats;
	}

	// ────────────────────────────────────────────────────────────
	//  Rebuild (scheduler worker)
	// ────────────────────────────────────────────────────────────

	/**
	 * Rebuild pairs + payloads.
	 *
	 * Works in product batches and saves its cursor after each one, so a sweep too
	 * large for a single invocation (`RUN_BUDGET`) resumes where it stopped instead
	 * of starting over — a 300k catalogue needs more than one night.
	 *
	 * @param array $options product_id (int), mode ('auto'|'full'|'incremental'),
	 *                       since (Y-m-d H:i:s, incremental start override),
	 *                       budget (seconds, 0 = no limit), languages (int[]),
	 *                       verbose (callable|null)
	 * @return array<string, mixed> run statistics (`skipped` is 'locked' when
	 *         another rebuild is already running, `incomplete` when the budget ran out)
	 */
	public function rebuild(array $options = array()): array {
		$started = microtime(true);
		$product_id = (int)($options['product_id'] ?? 0);
		$verbose = $options['verbose'] ?? null;
		$budget = max(0, (int)($options['budget'] ?? self::RUN_BUDGET));
		$settings = self::payloadSettings($this->config);

		$stats = array(
			'mode'          => 'full',
			'pairs'         => 0,
			'products'      => 0,
			'processed'     => 0,
			'payloads'      => 0,
			'no_attributes' => 0,
			'no_similar'    => 0,
			'too_few_rows'  => 0,
			'category_off'  => 0,
			'batches'       => 0,
			'total'         => 0,
			'cursor'        => 0,
			'incomplete'    => false,
			'seconds'       => 0.0,
			'skipped'       => '',
		);

		$requested = self::resolveMode((string)($options['mode'] ?? 'auto'), $this->lastFullAt());

		if (!$this->acquireLock($product_id > 0 ? 'product' : $requested)) {
			$stats['skipped'] = 'locked';

			$this->say($verbose, 'another rebuild is already running — skipped');

			return $stats;
		}

		$mode = $product_id > 0 ? 'product' : $requested;

		// Attempt bookkeeping. Written in the `finally` below, so a pass stopped by
		// the budget — or killed by the database — still shows up on the admin card
		// instead of looking like it never ran.
		$attempt = array(
			'started_at' => date('Y-m-d H:i:s'),
			'done'       => 0,
			'total'      => 0,
			'error'      => '',
		);

		try {
			// Targets first: an idle incremental night is then one cheap query
			// instead of building the helper tables for nothing.
			if ($product_id > 0) {
				$mode = 'product';
				$since = '';
				$state = array();
				$targets = $this->visibleProductIds($product_id);
			} elseif ($requested === 'incremental' && !$this->needsFull()) {
				$mode = 'incremental';
				$since = $this->incrementalSince((string)($options['since'] ?? ''));
				$state = $this->resumeState($mode, $settings['fingerprint'], $since);
				$targets = $this->changedProductIds($since, (int)($state['cursor'] ?? 0));
			} else {
				// `needsFull()`: the prepared payloads were dropped (shape change,
				// attribute rule, category switch) and only a full sweep refills
				// them — an incremental pass would leave the catalogue without a
				// block until the next weekly run.
				$mode = 'full';
				$since = '';
				$state = $this->resumeState($mode, $settings['fingerprint'], '');
				$targets = $this->visibleProductIds(0, (int)($state['cursor'] ?? 0));
			}

			$sweep_total = (int)($state['total'] ?? count($targets));
			$already = max(0, $sweep_total - count($targets));
			$done = $already;

			$counters = array();

			foreach (self::SWEEP_COUNTERS as $key) {
				$counters[$key] = (int)($state['counters'][$key] ?? 0);
			}

			$sweep = array(
				'mode'        => $mode,
				'since'       => $since,
				'cursor'      => (int)($state['cursor'] ?? 0),
				'total'       => $sweep_total,
				'fingerprint' => $settings['fingerprint'],
				'scoring'     => self::SCORE_VERSION,
				'started_at'  => (string)($state['started_at'] ?? date('Y-m-d H:i:s')),
				'counters'    => $counters,
			);

			$stats['mode'] = $mode;
			$stats['products'] = count($targets);
			$stats['total'] = $sweep_total;

			$attempt['started_at'] = $sweep['started_at'];
			$attempt['total'] = max($sweep_total, count($targets));

			$this->say($verbose, 'mode: ' . $mode . ', targets: ' . count($targets)
				. ($already > 0 ? ' (continuing at product ' . (int)$sweep['cursor'] . ' of ' . $sweep_total . ')' : ''));

			if ($targets) {
				$language_id = $this->specLanguageId();

				$this->say($verbose, 'spec language: ' . $language_id);

				// Bound the co-view source first: the view log is the one input that
				// grows with *sessions*, not with the catalogue, and abandoned guest
				// sessions used to make one batch take ~20 minutes.
				$this->pruneViewedProducts();

				// Every mode builds the totals: an incremental run keeps the
				// candidate pool and the weights in step with today's views,
				// prices and stock — only the pair *set* is narrowed.
				$this->createHelperTables($language_id);

				// Loaded once per invocation, not per batch: the payload phase would
				// otherwise re-read the category tree and the unit catalogue for
				// every 1000 products.
				$context = array(
					'settings'   => $settings,
					'languages'  => !empty($options['languages']) ? array_map('intval', (array)$options['languages']) : $this->activeLanguageIds(),
					'visibility' => $this->productVisibilityMap(),
					'rules'      => AttributeRules::load($this->db),
					'units'      => UnitCatalog::load($this->db),
				);

				$batches = self::batches($targets, self::BATCH);
				$last_index = count($batches) - 1;

				foreach ($batches as $index => $batch) {
					$stats['batches']++;
					$counters['batches']++;

					$pairs = $this->scoreBatch($batch, function (): void {
						$this->heartbeat();
					});
					$stats['pairs'] += $pairs;
					$counters['pairs'] += $pairs;

					$payload_stats = $this->buildPayloads($batch, $context, $verbose);

					foreach ($payload_stats as $key => $value) {
						$stats[$key] += $value;
						$counters[$key] += $value;
					}

					$done += count($batch);
					$attempt['done'] = $done;
					$sweep['cursor'] = (int)end($batch);
					$sweep['done'] = $done;
					$sweep['counters'] = $counters;

					$this->saveState($mode, $sweep);
					$this->setProgress('pairs', $done, max($sweep_total, $done));

					$this->say($verbose, 'batch ' . $stats['batches'] . ': ' . count($batch) . ' products, ' . $pairs . ' pairs');

					if ($budget > 0 && $index < $last_index && (microtime(true) - $started) >= $budget) {
						$stats['incomplete'] = true;

						break;
					}
				}
			}

			$attempt['done'] = $done;
			$stats['cursor'] = (int)$sweep['cursor'];
			$stats['processed'] = max(0, $done - $already);

			if ($stats['incomplete']) {
				$this->say($verbose, 'time budget reached — the sweep continues on the next run at product ' . $stats['cursor']);
			} else {
				$this->clearState($mode);

				if ($mode === 'full') {
					// Cleanup runs *after* the rebuild, never before: it drops rows that a
					// full sweep should already have refreshed, and deleting them up front
					// made a rebuild that died half-way (a killed CLI run, a request
					// timeout) leave the storefront without prepared payloads until the
					// next successful sweep. After a *full* sweep only — an incremental
					// run must not sweep rows it did not touch.
					$this->cleanupOrphans($sweep['started_at']);
					$this->setLastFull();
					$this->setNeedsFull(false);
				}

				// Bump the index version only when something actually changed: an idle
				// incremental night must not flush every storefront block cache.
				if ($mode === 'product' || $targets || $mode === 'full') {
					$this->touchStamp();
				}

				// A single-product rebuild is not a catalogue run: recording it would
				// overwrite the last-run card (and the incremental `since` window)
				// with "1 product".
				if ($mode !== 'product') {
					$counters['mode'] = $mode;
					$counters['products'] = $sweep_total;
					$counters['seconds'] = round(microtime(true) - $started, 2);
					$counters['sweep_started'] = $sweep['started_at'];

					$this->recordRun($counters);
				}
			}
		} catch (\Throwable $e) {
			// A pass killed by the database ("MySQL server has gone away" after a
			// MariaDB restart) leaves an attempt too; the exception still escapes.
			$stats['incomplete'] = true;
			$attempt['error'] = $e->getMessage();

			throw $e;
		} finally {
			try {
				$this->releaseLock();
			} catch (\Throwable $e) {
				// A lock that cannot be deleted expires through LOCK_TTL anyway;
				// never replace the run's real exception with a cleanup error.
			}

			$stats['seconds'] = round(microtime(true) - $started, 2);

			// A single-product rebuild is not a catalogue run and keeps its record
			// out of the card (see recordRun()).
			if ($mode === 'full' || $mode === 'incremental') {
				try {
					$this->recordAttempt($stats, $mode, $attempt);
				} catch (\Throwable $e) {
					// Bookkeeping must not hide the real failure — the database may be
					// exactly what is gone, and the next run rewrites the attempt.
				}
			}
		}

		$stats['seconds'] = round(microtime(true) - $started, 2);

		return $stats;
	}

	/**
	 * Visible product ids of the default store, after a sweep cursor.
	 *
	 * @param int $product_id 0 = all
	 * @param int $after      only ids greater than this (resumed sweep)
	 * @return array<int, int>
	 */
	private function visibleProductIds(int $product_id, int $after = 0): array {
		$sql = "SELECT p.product_id FROM `" . DB_PREFIX . "product` p
			JOIN `" . DB_PREFIX . "product_to_store` p2s ON (p2s.product_id = p.product_id AND p2s.store_id = '0')
			WHERE p.status = '1' AND p.date_available <= NOW() AND p.discontinued = '0'";

		if ($product_id > 0) {
			$sql .= " AND p.product_id = '" . $product_id . "'";
		} elseif ($after > 0) {
			$sql .= " AND p.product_id > '" . $after . "'";
		}

		$sql .= " ORDER BY p.product_id ASC";

		$ids = array();

		foreach ($this->db->query($sql)->rows as $row) {
			$ids[] = (int)$row['product_id'];
		}

		return $ids;
	}

	/**
	 * Products an incremental run has to re-score.
	 *
	 * `oc_product.date_modified` is the one signal every writer bumps — the
	 * product form, the warehouse (stock moves) and the admin REST API — so it
	 * catches edits, new products, restocks and link changes without a dirty
	 * queue to maintain. Behaviour signals of *unchanged* products drift until
	 * the next full sweep (`FULL_REBUILD_DAYS`); that is the accepted trade-off.
	 *
	 * @param string $since 'Y-m-d H:i:s'
	 * @param int    $after resumed sweep cursor
	 * @return array<int, int>
	 */
	private function changedProductIds(string $since, int $after = 0): array {
		$sql = "SELECT p.product_id FROM `" . DB_PREFIX . "product` p
			 JOIN `" . DB_PREFIX . "product_to_store` p2s ON (p2s.product_id = p.product_id AND p2s.store_id = '0')
			 WHERE p.status = '1' AND p.date_available <= NOW() AND p.discontinued = '0'
			   AND p.date_modified >= '" . $this->db->escape($since) . "'";

		if ($after > 0) {
			$sql .= " AND p.product_id > '" . $after . "'";
		}

		$sql .= " ORDER BY p.product_id ASC";

		$ids = array();

		foreach ($this->db->query($sql)->rows as $row) {
			$ids[] = (int)$row['product_id'];
		}

		return $ids;
	}

	/**
	 * Lower bound of an incremental run: the start of the previous run minus a
	 * safety window, so a product edited *while* that run was executing cannot
	 * fall between two runs.
	 *
	 * @param string $override `--since=` / options['since']
	 * @return string 'Y-m-d H:i:s'
	 */
	private function incrementalSince(string $override = ''): string {
		$override = trim($override);

		if ($override !== '' && strtotime($override) !== false) {
			return date('Y-m-d H:i:s', (int)strtotime($override));
		}

		$last = $this->lastRunStats();
		$end = strtotime((string)($last['sweep_started'] ?? $last['date'] ?? ''));

		if ($end === false) {
			// No previous run to lean on: the oldest possible stamp turns this
			// into the full sweep a first run has to be.
			return '1970-01-01 00:00:00';
		}

		$margin = max(3600, (int)($last['seconds'] ?? 0) + 300);

		return date('Y-m-d H:i:s', $end - $margin);
	}

	// ────────────────────────────────────────────────────────────
	//  Run lock / run bookkeeping (`oc_setting`, code dockercart_compare)
	// ────────────────────────────────────────────────────────────

	/**
	 * Current run lock, or null when no rebuild is running.
	 *
	 * @return array<string, mixed>|null
	 */
	public function runLock() {
		$value = $this->getSetting(self::SETTING_LOCK);

		if ($value === '') {
			return null;
		}

		$decoded = json_decode($value, true);

		return is_array($decoded) ? $decoded : null;
	}

	/**
	 * @param string $mode
	 * @return bool true when this process owns the lock
	 */
	private function acquireLock(string $mode): bool {
		$lock = $this->runLock();

		if ($lock !== null && !self::lockStale($lock)) {
			return false;
		}

		// Ownership token: a worker whose lock was stolen (heartbeat older than
		// LOCK_TTL while a slow statement ran) must not keep writing progress into
		// — or delete at the end — the new owner's lock.
		$this->lock_token = bin2hex(random_bytes(8));

		$this->writeLock(array(
			'pid'        => function_exists('getmypid') ? (int)getmypid() : 0,
			'token'      => $this->lock_token,
			'mode'       => $mode,
			'stage'      => 'start',
			'done'       => 0,
			'total'      => 0,
			'started_at' => date('Y-m-d H:i:s'),
			'heartbeat'  => date('Y-m-d H:i:s'),
		));

		return true;
	}

	/**
	 * @param array<string, mixed> $lock
	 * @return bool
	 */
	private function ownsLock(array $lock): bool {
		return $this->lock_token !== '' && hash_equals($this->lock_token, (string)($lock['token'] ?? ''));
	}

	/**
	 * Refresh the heartbeat without touching the progress counters.
	 *
	 * Called between `SCORE_CHUNK` sub-batches: the co-view join of one 1000-product
	 * batch can run longer than `LOCK_TTL`, and a live worker whose lock looks dead
	 * is exactly how two sweeps end up fighting over the same index.
	 *
	 * @return void
	 */
	private function heartbeat(): void {
		$lock = $this->runLock();

		if ($lock === null || !$this->ownsLock($lock)) {
			return;
		}

		$lock['heartbeat'] = date('Y-m-d H:i:s');

		$this->writeLock($lock);
	}

	/**
	 * Heartbeat + progress, so the admin panel can show what is running and a
	 * killed worker becomes stealable instead of blocking every later run.
	 *
	 * @param string $stage pairs | payloads
	 * @param int    $done
	 * @param int    $total
	 * @return void
	 */
	private function setProgress(string $stage, int $done, int $total): void {
		$lock = $this->runLock();

		if ($lock === null || !$this->ownsLock($lock)) {
			return;
		}

		$lock['stage'] = $stage;
		$lock['done'] = max(0, $done);
		$lock['total'] = max(0, $total);
		$lock['heartbeat'] = date('Y-m-d H:i:s');

		$this->writeLock($lock);
	}

	/**
	 * @param array<string, mixed> $lock
	 * @return void
	 */
	private function writeLock(array $lock): void {
		$this->setSetting(self::SETTING_LOCK, (string)json_encode($lock, JSON_UNESCAPED_UNICODE));
	}

	/**
	 * Delete *our* lock row. A token mismatch means the lock was stolen (a run
	 * that overran LOCK_TTL and kept going), and the new owner's lock stays.
	 *
	 * @return void
	 */
	private function releaseLock(): void {
		if ($this->lock_token === '') {
			return;
		}

		$this->db->query(
			"DELETE FROM `" . DB_PREFIX . "setting` WHERE store_id = '0' AND `key` = '" . $this->db->escape(self::SETTING_LOCK) . "'"
			. " AND `value` LIKE '%" . $this->db->escape('"token":"' . $this->lock_token . '"') . "%'"
		);

		$this->lock_token = '';
	}

	/**
	 * Saved cursor of an unfinished sweep (`full` / `incremental`).
	 *
	 * A resume is only valid for the same mode, the same payload shape (a changed
	 * columns/rows/score setting rebuilds every payload), the same scoring recipe
	 * (`SCORE_VERSION`) and, for an incremental sweep, the same `since` window —
	 * otherwise the state is stale and the sweep starts over.
	 *
	 * @param string $mode        full | incremental
	 * @param string $fingerprint payload-settings fingerprint
	 * @param string $since       incremental lower bound ('' for a full sweep)
	 * @return array<string, mixed>
	 */
	private function resumeState(string $mode, string $fingerprint, string $since): array {
		$raw = $this->getSetting($this->stateKey($mode));

		if ($raw === '') {
			return array();
		}

		$state = json_decode($raw, true);

		if (!is_array($state) || !$this->stateUsable($mode, $state, $fingerprint, $since)) {
			return array();
		}

		return $state;
	}

	/**
	 * True when a saved sweep cursor can still be resumed.
	 *
	 * One predicate for the worker (`resumeState()`) and the admin card
	 * (`indexStats()` pending line): the card must not advertise progress of a
	 * sweep that the worker will ignore — a changed payload shape, a changed
	 * `SCORE_VERSION`, or an incremental `since` window that no longer matches all
	 * mean the next run starts over.
	 *
	 * @param string               $mode        full | incremental
	 * @param array<string, mixed> $state
	 * @param string               $fingerprint payload-settings fingerprint
	 * @param string               $since       expected incremental lower bound ('' for full)
	 * @return bool
	 */
	private function stateUsable(string $mode, array $state, string $fingerprint, string $since): bool {
		if ((string)($state['fingerprint'] ?? '') !== $fingerprint) {
			return false;
		}

		if ((int)($state['scoring'] ?? 0) !== self::SCORE_VERSION) {
			return false;
		}

		if ($mode === 'incremental' && (string)($state['since'] ?? '') !== $since) {
			return false;
		}

		return true;
	}

	/**
	 * @param string               $mode
	 * @param array<string, mixed> $state
	 * @return void
	 */
	private function saveState(string $mode, array $state): void {
		if ($mode !== 'full' && $mode !== 'incremental') {
			// A single-product rebuild is not a sweep: no cursor to resume.
			return;
		}

		$this->setSetting($this->stateKey($mode), (string)json_encode($state, JSON_UNESCAPED_UNICODE));
	}

	/**
	 * @param string $mode
	 * @return void
	 */
	private function clearState(string $mode): void {
		if ($mode !== 'full' && $mode !== 'incremental') {
			return;
		}

		$this->deleteSetting($this->stateKey($mode));
	}

	/**
	 * @param string $mode
	 * @return string
	 */
	private function stateKey(string $mode): string {
		return self::SETTING_STATE . $mode;
	}

	/**
	 * Unix stamp of the last successful full run (0 = never).
	 *
	 * @return int
	 */
	private function lastFullAt(): int {
		$stamp = strtotime($this->getSetting(self::SETTING_LAST_FULL));

		return $stamp === false ? 0 : (int)$stamp;
	}

	/**
	 * @return void
	 */
	private function setLastFull(): void {
		$this->setSetting(self::SETTING_LAST_FULL, date('Y-m-d H:i:s'));
	}

	/**
	 * True when the prepared payloads were dropped and only a full sweep can
	 * refill them.
	 *
	 * @return bool
	 */
	public function needsFull(): bool {
		return $this->getSetting(self::SETTING_NEEDS_FULL) === '1';
	}

	/**
	 * @param bool $needs
	 * @return void
	 */
	private function setNeedsFull(bool $needs): void {
		$this->setSetting(self::SETTING_NEEDS_FULL, $needs ? '1' : '0');
	}

	/**
	 * Last run summary (`recordRun()` JSON), or an empty array.
	 *
	 * @return array<string, mixed>
	 */
	private function lastRunStats(): array {
		$decoded = json_decode($this->getSetting(self::SETTING_LAST_RUN), true);

		return is_array($decoded) ? $decoded : array();
	}

	/**
	 * One setting row of this module (`oc_setting` has no unique key on
	 * (store_id, key), so every write covers all duplicate rows).
	 *
	 * @param string $key
	 * @param string $value
	 * @return void
	 */
	private function setSetting(string $key, string $value): void {
		$this->db->query(
			"UPDATE `" . DB_PREFIX . "setting` SET `value` = '" . $this->db->escape($value) . "', `code` = 'dockercart_compare' WHERE store_id = '0' AND `key` = '" . $this->db->escape($key) . "'"
		);

		if ($this->db->countAffected() === 0) {
			$this->db->query(
				"INSERT INTO `" . DB_PREFIX . "setting` (store_id, `code`, `key`, `value`, serialized)
				 SELECT '0', 'dockercart_compare', '" . $this->db->escape($key) . "', '" . $this->db->escape($value) . "', '0'
				 WHERE NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "setting` WHERE store_id = '0' AND `key` = '" . $this->db->escape($key) . "')"
			);
		}

		$this->config->set($key, $value);
	}

	/**
	 * Newest value of one module setting ('' when absent).
	 *
	 * @param string $key
	 * @return string
	 */
	private function getSetting(string $key): string {
		$query = $this->db->query(
			"SELECT `value` FROM `" . DB_PREFIX . "setting` WHERE store_id = '0' AND `key` = '" . $this->db->escape($key) . "' ORDER BY setting_id DESC LIMIT 1"
		);

		return $query->num_rows ? (string)$query->row['value'] : '';
	}

	/**
	 * @param string $key
	 * @return void
	 */
	private function deleteSetting(string $key): void {
		$this->db->query(
			"DELETE FROM `" . DB_PREFIX . "setting` WHERE store_id = '0' AND `key` = '" . $this->db->escape($key) . "'"
		);
	}


	/**
	 * Score every candidate pair of one product batch.
	 *
	 * The batch is split into `SCORE_CHUNK` sub-batches and the lock heartbeat is
	 * refreshed between them (see `heartbeat()`): the co-view staging join used to
	 * run for ~20 minutes for a 1000-product batch, longer than `LOCK_TTL`, so a
	 * live worker looked dead and a second run could steal its lock.
	 *
	 * @param array<int, int> $batch
	 * @param callable|null   $heartbeat called between sub-batches
	 * @return int pairs written
	 */
	private function scoreBatch(array $batch, $heartbeat = null): int {
		$pairs = 0;

		foreach (self::batches($batch, self::SCORE_CHUNK) as $chunk) {
			$pairs += $this->scoreChunk($chunk);

			if (is_callable($heartbeat)) {
				call_user_func($heartbeat);
			}
		}

		return $pairs;
	}

	/**
	 * Score one sub-batch: generate its candidate pairs, stage the six signals and
	 * write the top-N winners of every product.
	 *
	 * @param array<int, int> $batch
	 * @return int pairs written
	 */
	private function scoreChunk(array $batch): int {
		$in = implode(',', array_map('intval', $batch));

		// TRUNCATE, not DELETE: a temporary InnoDB table keeps the space a DELETE
		// freed, so 100 batches of 300k rows grew `ibtmp1` into gigabytes. Truncate
		// drops and recreates the tablespace.
		foreach (array('dc_sim_pairs', 'dc_sim_spec', 'dc_sim_view', 'dc_sim_order', 'dc_sim_cat', 'dc_sim_top') as $table) {
			$this->db->query("TRUNCATE TABLE `" . $table . "`");
		}

		$this->db->query(
			"INSERT IGNORE INTO `dc_sim_pairs` (product_id, similar_id)
			 SELECT product_id, similar_id FROM (
				SELECT a.product_id, tc.product_id AS similar_id,
				       ROW_NUMBER() OVER (PARTITION BY a.product_id ORDER BY tc.view_total DESC, tc.product_id ASC) AS rn
				FROM `" . DB_PREFIX . "product_to_category` a
				JOIN `dc_sim_cat_top` tc ON (tc.category_id = a.category_id AND tc.product_id <> a.product_id)
				WHERE a.product_id IN (" . $in . ")
			 ) ranked
			 WHERE ranked.rn <= " . self::CANDIDATES
		);

		// Manually pinned pairs count even across categories.
		$this->db->query(
			"INSERT IGNORE INTO `dc_sim_pairs` (product_id, similar_id)
			 SELECT m.product_id, m.similar_id FROM `dc_sim_manual` m
			 JOIN `dc_sim_totals` t ON (t.product_id = m.similar_id)
			 WHERE m.product_id IN (" . $in . ")"
		);

		$pair_count = (int)($this->db->query("SELECT COUNT(*) AS total FROM `dc_sim_pairs`")->row['total'] ?? 0);

		if ($pair_count === 0) {
			return 0;
		}

		$this->db->query(
			"INSERT IGNORE INTO `dc_sim_spec` (product_id, similar_id, shared)
			 SELECT STRAIGHT_JOIN p.product_id, p.similar_id, COUNT(*) AS shared
			 FROM `dc_sim_pairs` p
			 JOIN `dc_sim_attr` pa1 ON (pa1.product_id = p.product_id)
			 JOIN `dc_sim_attr` pa2 ON (pa2.product_id = p.similar_id AND pa2.attribute_id = pa1.attribute_id AND pa2.fingerprint = pa1.fingerprint)
			 GROUP BY p.product_id, p.similar_id"
		);

		$this->db->query(
			"INSERT IGNORE INTO `dc_sim_cat` (product_id, similar_id, shared)
			 SELECT STRAIGHT_JOIN p.product_id, p.similar_id, COUNT(*) AS shared
			 FROM `dc_sim_pairs` p
			 JOIN `" . DB_PREFIX . "product_to_category` c1 ON (c1.product_id = p.product_id)
			 JOIN `" . DB_PREFIX . "product_to_category` c2 ON (c2.product_id = p.similar_id AND c2.category_id = c1.category_id)
			 GROUP BY p.product_id, p.similar_id"
		);

		$this->db->query(
			"INSERT IGNORE INTO `dc_sim_view` (product_id, similar_id, shared)
			 SELECT STRAIGHT_JOIN p.product_id, p.similar_id, COUNT(*) AS shared
			 FROM `dc_sim_pairs` p
			 JOIN `dc_sim_viewer` v1 ON (v1.product_id = p.product_id)
			 JOIN `dc_sim_viewer` v2 ON (v2.viewer_key = v1.viewer_key AND v2.product_id = p.similar_id)
			 GROUP BY p.product_id, p.similar_id"
		);

		$this->db->query(
			"INSERT IGNORE INTO `dc_sim_order` (product_id, similar_id, shared)
			 SELECT STRAIGHT_JOIN p.product_id, p.similar_id, COUNT(*) AS shared
			 FROM `dc_sim_pairs` p
			 JOIN `dc_sim_ordered` o1 ON (o1.product_id = p.product_id)
			 JOIN `dc_sim_ordered` o2 ON (o2.order_id = o1.order_id AND o2.product_id = p.similar_id)
			 GROUP BY p.product_id, p.similar_id"
		);

		$weights = self::WEIGHTS;

		$spec_expr = "IF(GREATEST(0, ta.spec_total + tb.spec_total - COALESCE(sp.shared, 0)) > 0,
			COALESCE(sp.shared, 0) / GREATEST(0, ta.spec_total + tb.spec_total - COALESCE(sp.shared, 0)), 0)";

		$price_expr = "IF(ta.base_price > 0 AND tb.base_price > 0,
			GREATEST(0, 1 - ABS(LN(ta.base_price / tb.base_price)) / LN(3)), 0)";

		$cat_expr = "IF(GREATEST(0, ta.cat_total + tb.cat_total - COALESCE(cs.shared, 0)) > 0,
			COALESCE(cs.shared, 0) / GREATEST(0, ta.cat_total + tb.cat_total - COALESCE(cs.shared, 0)), 0)";

		$brand_expr = "IF(ta.manufacturer_id > 0 AND ta.manufacturer_id = tb.manufacturer_id, 1, 0)";

		$view_expr = "IF(ta.view_total > 0 AND tb.view_total > 0,
			COALESCE(vs.shared, 0) / SQRT(ta.view_total * tb.view_total), 0)";

		$order_expr = "IF(ta.order_total > 0 AND tb.order_total > 0,
			COALESCE(os.shared, 0) / SQRT(ta.order_total * tb.order_total), 0)";

		$score_expr = "
			GREATEST(0, LEAST(1,
				" . $weights['spec'] . " * (" . $spec_expr . ")
				+ " . $weights['price'] . " * (" . $price_expr . ")
				+ " . $weights['category'] . " * (" . $cat_expr . ")
				+ " . $weights['brand'] . " * (" . $brand_expr . ")
				+ " . $weights['views'] . " * (" . $view_expr . ")
				+ " . $weights['orders'] . " * (" . $order_expr . ")
				+ IF(tb.in_stock = 1, " . self::STOCK_BONUS . ", -" . self::OUT_OF_STOCK_PENALTY . ")
			))";

		$reason_expr = "CASE
			WHEN m.similar_id IS NOT NULL THEN 'manual'
			WHEN COALESCE(sp.shared, 0) > 0 THEN 'spec'
			WHEN COALESCE(vs.shared, 0) > 0 OR COALESCE(os.shared, 0) > 0 THEN 'behavior'
			ELSE 'category'
		END";

		$components = "
			SELECT STRAIGHT_JOIN p.product_id, p.similar_id,
			       " . $spec_expr . " AS spec_score,
			       " . $price_expr . " AS price_score,
			       " . $brand_expr . " AS brand_score,
			       COALESCE(vs.shared, 0) AS co_view,
			       COALESCE(os.shared, 0) AS co_purchase,
			       " . $reason_expr . " AS reason,
			       LEAST(1, (" . $score_expr . ") + IF(m.similar_id IS NOT NULL, " . self::MANUAL_BONUS . ", 0)) AS score
			FROM `dc_sim_pairs` p
			JOIN `dc_sim_totals` ta ON (ta.product_id = p.product_id)
			JOIN `dc_sim_totals` tb ON (tb.product_id = p.similar_id)
			LEFT JOIN `dc_sim_spec` sp ON (sp.product_id = p.product_id AND sp.similar_id = p.similar_id)
			LEFT JOIN `dc_sim_cat` cs ON (cs.product_id = p.product_id AND cs.similar_id = p.similar_id)
			LEFT JOIN `dc_sim_view` vs ON (vs.product_id = p.product_id AND vs.similar_id = p.similar_id)
			LEFT JOIN `dc_sim_order` os ON (os.product_id = p.product_id AND os.similar_id = p.similar_id)
			LEFT JOIN `dc_sim_manual` m ON (m.product_id = p.product_id AND m.similar_id = p.similar_id)";

		// Stage the winners first: an INSERT..SELECT ... ON DUPLICATE KEY UPDATE
		// counts updated rows twice, so the staged table is also what makes the
		// run statistics truthful. (`dc_sim_top` was truncated with the other
		// staging tables at the start of the batch.)
		$this->db->query(
			"INSERT INTO `dc_sim_top`
				(product_id, similar_id, score, spec_score, price_score, brand_score, co_view, co_purchase, reason)
			 SELECT product_id, similar_id, score, spec_score, price_score, brand_score, co_view, co_purchase, reason
			 FROM (
				SELECT c.*, ROW_NUMBER() OVER (PARTITION BY c.product_id ORDER BY c.score DESC, c.similar_id ASC) AS rn
				FROM (" . $components . ") c
				WHERE c.score >= " . self::MIN_STORE_SCORE . "
			 ) ranked
			 WHERE ranked.rn <= " . self::TOP_N
		);

		$staged = (int)($this->db->query("SELECT COUNT(*) AS total FROM `dc_sim_top`")->row['total'] ?? 0);

		if ($staged > 0) {
			$this->db->query(
				"INSERT INTO `" . DB_PREFIX . "dockercart_product_similarity`
					(product_id, similar_id, score, spec_score, price_score, brand_score, co_view, co_purchase, reason, date_modified)
				 SELECT product_id, similar_id, score, spec_score, price_score, brand_score, co_view, co_purchase, reason, NOW()
				 FROM `dc_sim_top`
				 ON DUPLICATE KEY UPDATE
					score = VALUES(score),
					spec_score = VALUES(spec_score),
					price_score = VALUES(price_score),
					brand_score = VALUES(brand_score),
					co_view = VALUES(co_view),
					co_purchase = VALUES(co_purchase),
					reason = VALUES(reason),
					date_modified = NOW()"
			);
		}

		return $staged;
	}

	/**
	 * Keep the most explanatory reason a product produced no payload.
	 *
	 * A product is checked once per language, but the admin card counts *products*.
	 * When languages disagree (attributes in uk, none in ru) the more fundamental
	 * reason wins: missing attributes, then no candidates, then too few comparable
	 * rows. A product that produced a payload in any language is excluded by the
	 * caller and never reaches the counters.
	 *
	 * @param array<int, string> $reasons product_id => reason code
	 * @param int                $product_id
	 * @param string             $reason no_attributes | no_similar | too_few_rows
	 * @return void
	 */
	private static function noteReason(array &$reasons, int $product_id, string $reason): void {
		$rank = array('no_attributes' => 3, 'no_similar' => 2, 'too_few_rows' => 1);

		if (!isset($reasons[$product_id]) || ($rank[$reason] ?? 0) > ($rank[$reasons[$product_id]] ?? 0)) {
			$reasons[$product_id] = $reason;
		}
	}

	/**
	 * Build the per-language comparison payloads for the given products.
	 *
	 * @param array<int, int> $targets
	 * @param array           $options
	 * @param callable|null   $verbose
	 * @return array{payloads:int,no_attributes:int,category_off:int}
	 */
	/**
	 * Build the per-language comparison payloads for one batch of products.
	 *
	 * Called once per scored batch (not once per run) so a sweep can stop at any
	 * batch boundary and resume: the products already scored have their payload
	 * written, and nothing is rebuilt twice.
	 *
	 * @param array<int, int>      $targets
	 * @param array<string, mixed> $context settings, languages, visibility, rules, units
	 * @param callable|null        $verbose
	 * @return array<string, int>
	 */
	private function buildPayloads(array $targets, array $context, $verbose): array {
		$stats = array('payloads' => 0, 'no_attributes' => 0, 'no_similar' => 0, 'too_few_rows' => 0, 'category_off' => 0);

		$payload_settings = $context['settings'];
		$languages = $context['languages'];
		$visibility = $context['visibility'];

		$min_score = (float)$payload_settings['min_score'];
		$visible_rows = (int)$payload_settings['rows'];
		$columns_limit = (int)$payload_settings['columns'];

		// Comparison rules (`oc_attribute.compare_direction`) and the unit
		// catalogue are read once per invocation (`rebuild()` builds the context):
		// the storefront's live fallback reads the very same maps, so a hidden or
		// "bigger is better" attribute behaves identically in both paths.
		$rules = $context['rules'];
		$units = $context['units'];

		$total_targets = count($targets);
		$done_targets = 0;

		foreach (array_chunk($targets, self::PAYLOAD_CHUNK) as $chunk) {
			$chunk = array_map('intval', $chunk);
			$done_targets += count($chunk);

			$modified = $this->productModifiedAt($chunk);

			// One prepared-pairs read per chunk (the storefront order, sliced per
			// product) instead of one `forProduct()` per product: 300k products ×
			// 3 languages used to be 900k round trips on their own.
			$similar_map = $this->similarMap($chunk, $columns_limit, $min_score);

			// Why a product has no block is a property of the *product*, not of a
			// (product, language) pair: on a two-language store every counter was
			// doubled ("attributes: none 4272" next to 3539 products). The category
			// and pair checks are language-independent and run once here; a product
			// that gets a payload in at least one language is never counted as
			// "without a block".
			$reasons = array();
			$written = array();
			$ready = array();

			foreach ($chunk as $product_id) {
				$product_id = (int)$product_id;

				if (empty($visibility[$product_id])) {
					$stats['category_off']++;

					continue;
				}

				$column_ids = array();

				foreach ($similar_map[$product_id] ?? array() as $similar) {
					$column_ids[] = (int)$similar['product_id'];
				}

				$ready[$product_id] = $column_ids;

				if (!$column_ids) {
					self::noteReason($reasons, $product_id, 'no_similar');
				}
			}

			foreach ($languages as $language_id) {
				$attributes = $this->attributesByProduct(array_keys($ready), (int)$language_id);
				$payloads = array();

				foreach ($ready as $product_id => $column_ids) {
					$product_id = (int)$product_id;

					if (empty($attributes[$product_id])) {
						self::noteReason($reasons, $product_id, 'no_attributes');

						continue;
					}

					if (!$column_ids) {
						// `no_similar` was already recorded before the language loop.
						continue;
					}

					$needed = array_merge(array($product_id), $column_ids);

					$missing = array_diff($needed, array_keys($attributes));

					if ($missing) {
						foreach ($this->attributesByProduct(array_values($missing), (int)$language_id) as $pid => $rows) {
							$attributes[$pid] = $rows;
						}
					}

					$payload = Comparison::buildPayload($product_id, $column_ids, $attributes, $visible_rows, $rules, $units);

					if (!$payload['rows']) {
						// Only identity attributes (brand/model/colour), or fewer
						// than Comparison::MIN_SPEC_ROWS comparable rows: nothing
						// worth a table. Counted apart from `no_attributes` so the
						// reason a product has no block is diagnosable.
						self::noteReason($reasons, $product_id, 'too_few_rows');

						continue;
					}

					// The storefront compares this stamp with the product's current
					// date_modified: an edited product falls back to a live build, so
					// the table can never advertise specs the admin already changed.
					// The raw datetime travels next to the unix stamp so the check
					// never depends on the time zone the database and PHP run in.
					$payload['owner_modified'] = (int)($modified[$product_id]['stamp'] ?? 0);
					$payload['owner_modified_raw'] = (string)($modified[$product_id]['raw'] ?? '');
					$payload['settings'] = $payload_settings['fingerprint'];

					$payloads[] = array(
						'product_id'  => $product_id,
						'language_id' => (int)$language_id,
						'payload'     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
						'rows_total'  => count($payload['rows']),
					);

					// A payload in any language is a compare block for this product.
					$written[$product_id] = true;
				}

				// One multi-row INSERT per `INSERT_CHUNK` payloads: a statement per
				// product was a round trip per product × language.
				foreach (array_chunk($payloads, self::INSERT_CHUNK) as $rows) {
					$values = array();

					foreach ($rows as $row) {
						$values[] = "('" . (int)$row['product_id'] . "', '" . (int)$row['language_id'] . "',
							'" . $this->db->escape($row['payload']) . "', '" . (int)$row['rows_total'] . "', 'index', NOW())";

						$stats['payloads']++;
					}

					$this->db->query(
						"INSERT INTO `" . DB_PREFIX . "dockercart_product_compare`
							(product_id, language_id, payload, rows_total, source, date_modified)
						 VALUES " . implode(',', $values) . "
						 ON DUPLICATE KEY UPDATE
							payload = VALUES(payload), rows_total = VALUES(rows_total), source = 'index', date_modified = NOW()"
					);
				}

				// Products of this chunk that produced no payload must not keep a
				// stale one: they lost their attributes or their whole category
				// was switched off.
				$handled = array();

				foreach ($payloads as $row) {
					$handled[(int)$row['product_id']] = true;
				}

				$stale = array();

				foreach ($chunk as $product_id) {
					if (!isset($handled[(int)$product_id])) {
						$stale[] = (int)$product_id;
					}
				}

				if ($stale) {
					$this->db->query(
						"DELETE FROM `" . DB_PREFIX . "dockercart_product_compare`
						 WHERE language_id = '" . (int)$language_id . "'
						   AND product_id IN (" . implode(',', $stale) . ")"
					);
				}
			}

			// Count each product once: only those that produced no payload in any
			// language are "without a prepared block"; `noteReason()` keeps the most
			// explanatory reason when languages disagree.
			foreach ($reasons as $product_id => $reason) {
				if (!isset($written[$product_id])) {
					$stats[$reason]++;
				}
			}

			$this->setProgress('payloads', $done_targets, $total_targets);

			$this->say($verbose, 'payloads: ' . $stats['payloads'] . ' (no attributes: ' . $stats['no_attributes']
				. ', no similar products: ' . $stats['no_similar']
				. ', too few comparable rows: ' . $stats['too_few_rows']
				. ', category off: ' . $stats['category_off'] . ')');
		}

		return $stats;
	}

	/**
	 * Prepared pairs for a whole chunk of products, grouped per product and
	 * sliced to `$limit` each.
	 *
	 * Same filters and order as `forProduct()` (the storefront's own query), so a
	 * prepared payload and a live fallback still rank identically.
	 *
	 * @param array<int, int> $product_ids
	 * @param int             $limit
	 * @param float           $min_score
	 * @return array<int, array<int, array{product_id:int,score:float,reason:string}>>
	 */
	private function similarMap(array $product_ids, int $limit, float $min_score): array {
		if (!$product_ids) {
			return array();
		}

		$store_id = (int)($this->config->get('config_store_id') ?? 0);
		$limit = max(1, $limit);

		$query = $this->db->query(
			"SELECT product_id, similar_id, score, reason FROM (
				SELECT s.product_id, s.similar_id, s.score, s.reason,
				       ROW_NUMBER() OVER (
						PARTITION BY s.product_id
						ORDER BY (p.quantity <= 0 AND p.preorder = '0') ASC, s.score DESC, s.similar_id ASC
				       ) AS rn
				FROM `" . DB_PREFIX . "dockercart_product_similarity` s
				JOIN `" . DB_PREFIX . "product` p ON (p.product_id = s.similar_id AND p.status = '1' AND p.date_available <= NOW() AND p.discontinued = '0')
				JOIN `" . DB_PREFIX . "product_to_store` p2s ON (p2s.product_id = s.similar_id AND p2s.store_id = '" . $store_id . "')
				WHERE s.product_id IN (" . implode(',', array_map('intval', $product_ids)) . ")
				  AND s.score >= '" . (float)max(0.0, min(1.0, $min_score)) . "'
				  AND s.similar_id <> s.product_id
			 ) ranked
			 WHERE ranked.rn <= " . $limit
		);

		return self::groupPairs($query->rows, $limit);
	}

	/**
	 * Flat attribute rows per product for one language.
	 *
	 * @param array<int, int> $product_ids
	 * @param int             $language_id
	 * @return array<int, array<int, array{attribute_id:int,name:string,text:string}>>
	 */
	private function attributesByProduct(array $product_ids, int $language_id): array {
		if (!$product_ids) {
			return array();
		}

		$query = $this->db->query(
			"SELECT pa.product_id, pa.attribute_id, ad.name, pa.text
			 FROM `" . DB_PREFIX . "product_attribute` pa
			 JOIN `" . DB_PREFIX . "attribute` a ON (a.attribute_id = pa.attribute_id AND a.status = '1')
			 JOIN `" . DB_PREFIX . "attribute_description` ad ON (ad.attribute_id = pa.attribute_id AND ad.language_id = '" . (int)$language_id . "')
			 WHERE pa.product_id IN (" . implode(',', array_map('intval', $product_ids)) . ")
			   AND pa.language_id = '" . (int)$language_id . "'
			 ORDER BY a.sort_order ASC, ad.name ASC"
		);

		$result = array();

		foreach ($query->rows as $row) {
			$result[(int)$row['product_id']][] = array(
				'attribute_id' => (int)$row['attribute_id'],
				'name'         => (string)$row['name'],
				'text'         => (string)$row['text'],
			);
		}

		return $result;
	}

	/**
	 * `compare_block` decision for every visible product (one category path
	 * read, no per-product query).
	 *
	 * @return array<int, bool>
	 */
	private function productVisibilityMap(): array {
		$chains = array();

		$path_query = $this->db->query(
			"SELECT cp.category_id, cp.path_id, cp.level, c.compare_block
			 FROM `" . DB_PREFIX . "category_path` cp
			 LEFT JOIN `" . DB_PREFIX . "category` c ON (c.category_id = cp.path_id)
			 ORDER BY cp.category_id ASC, cp.level ASC"
		);

		foreach ($path_query->rows as $row) {
			$chains[(int)$row['category_id']][] = $row;
		}

		$product_query = $this->db->query(
			"SELECT p.product_id, p.main_category_id,
			        (SELECT MIN(p2c.category_id) FROM `" . DB_PREFIX . "product_to_category` p2c WHERE p2c.product_id = p.product_id) AS first_category_id
			 FROM `" . DB_PREFIX . "product` p
			 JOIN `" . DB_PREFIX . "product_to_store` p2s ON (p2s.product_id = p.product_id AND p2s.store_id = '0')
			 WHERE p.status = '1' AND p.date_available <= NOW() AND p.discontinued = '0'"
		);

		$visibility = array();

		foreach ($product_query->rows as $row) {
			$category_id = (int)$row['main_category_id'];

			if ($category_id <= 0) {
				$category_id = (int)$row['first_category_id'];
			}

			$visibility[(int)$row['product_id']] = $category_id > 0 && CompareVisibility::resolve($chains[$category_id] ?? array());
		}

		return $visibility;
	}

	/**
	 * `oc_product.date_modified` per product, as a unix timestamp.
	 *
	 * @param array<int, int> $product_ids
	 * @return array<int, int>
	 */
	/**
	 * `oc_product.date_modified` per product: the raw value (authority, time zone
	 * independent) and its unix stamp (read by older payloads).
	 *
	 * @param array<int, int> $product_ids
	 * @return array<int, array{stamp:int,raw:string}>
	 */
	private function productModifiedAt(array $product_ids): array {
		if (!$product_ids) {
			return array();
		}

		$query = $this->db->query(
			"SELECT product_id, date_modified, UNIX_TIMESTAMP(date_modified) AS modified
			 FROM `" . DB_PREFIX . "product`
			 WHERE product_id IN (" . implode(',', array_map('intval', $product_ids)) . ")"
		);

		$result = array();

		foreach ($query->rows as $row) {
			$result[(int)$row['product_id']] = array(
				'stamp' => (int)$row['modified'],
				'raw'   => (string)$row['date_modified'],
			);
		}

		return $result;
	}

	/**
	 * Active language ids of the catalogue.
	 *
	 * @return array<int, int>
	 */
	private function activeLanguageIds(): array {
		$ids = array();

		foreach ($this->db->query("SELECT language_id FROM `" . DB_PREFIX . "language` WHERE status = '1' ORDER BY language_id ASC")->rows as $row) {
			$ids[] = (int)$row['language_id'];
		}

		if (!$ids) {
			$ids[] = $this->specLanguageId();
		}

		return $ids;
	}

	/**
	 * Language the spec fingerprints are built in — the store's default language.
	 *
	 * `config_language_id` is a *runtime* value: the storefront sets it to the
	 * visitor's language and the admin to the operator's UI language, so a rebuild
	 * must not take the spec language from it. `config_language` (a code) is the
	 * store default and is what `oc_setting` actually holds. The worker used to
	 * hard-code `1`, so on a store whose languages are 2/3 the `dc_sim_attr` insert
	 * matched nothing, `spec_total` stayed 0 and the 0.40 spec weight was dead for
	 * every pair — silently, because a zero score is a valid score.
	 *
	 * @return int
	 */
	private function specLanguageId(): int {
		$code = (string)($this->config->get('config_language') ?? '');

		if ($code !== '') {
			$query = $this->db->query(
				"SELECT language_id FROM `" . DB_PREFIX . "language`
				 WHERE code = '" . $this->db->escape($code) . "' AND status = '1'
				 LIMIT 1"
			);

			if ($query->num_rows) {
				return (int)$query->row['language_id'];
			}
		}

		// A legacy/misconfigured store without `config_language`, or a code that no
		// longer exists: the runtime id is still a better guess than 1.
		$configured_id = (int)($this->config->get('config_language_id') ?? 0);

		if ($configured_id > 0) {
			$query = $this->db->query("SELECT language_id FROM `" . DB_PREFIX . "language` WHERE language_id = '" . $configured_id . "'");

			if ($query->num_rows) {
				return $configured_id;
			}
		}

		$query = $this->db->query(
			"SELECT language_id FROM `" . DB_PREFIX . "language`
			 WHERE status = '1'
			 ORDER BY language_id ASC
			 LIMIT 1"
		);

		if ($query->num_rows) {
			return (int)$query->row['language_id'];
		}

		// No language rows at all (a half-installed database): keep the old
		// fallback so the run fails on the real problem, not on a division.
		return $configured_id > 0 ? $configured_id : 1;
	}

	/**
	 * Delete view history outside the behaviour window.
	 *
	 * `oc_dockercart_viewed_product` is pruned by nothing else — only a manual
	 * TRUNCATE in the viewed-products report — so it accumulates abandoned guest
	 * sessions forever. Every one of them was copied into `dc_sim_viewer` and
	 * joined on every batch, which is what turned one batch into ~20 minutes and
	 * pushed MariaDB into its temp/tmpdir limits. Chunked so the DELETE never
	 * holds a long lock on the live table.
	 *
	 * @return void
	 */
	private function pruneViewedProducts(): void {
		do {
			$this->db->query(
				"DELETE FROM `" . DB_PREFIX . "dockercart_viewed_product`
				 WHERE date_modified < (NOW() - INTERVAL " . (int)self::VIEW_WINDOW_DAYS . " DAY)
				 LIMIT " . (int)self::VIEW_PRUNE_CHUNK
			);

			$affected = (int)$this->db->countAffected();
		} while ($affected >= self::VIEW_PRUNE_CHUNK);
	}

	/**
	 * Per-product totals the scoring joins reuse (price, brand, stock,
	 * attribute/category/behaviour counts), plus the behavioural sources and the
	 * pinned manual pairs.
	 *
	 * @param int $language_id
	 * @return void
	 */
	private function createHelperTables(int $language_id): void {
		$base_currency = (string)($this->config->get('config_currency') ?? '');
		$base_value = 1.0;

		if ($base_currency !== '') {
			$query = $this->db->query("SELECT `value` FROM `" . DB_PREFIX . "currency` WHERE code = '" . $this->db->escape($base_currency) . "' AND status = '1'");

			if ($query->num_rows) {
				$base_value = (float)$query->row['value'];
			}
		}

		$this->db->query("DROP TEMPORARY TABLE IF EXISTS `dc_sim_totals`");
		$this->db->query(
			"CREATE TEMPORARY TABLE `dc_sim_totals` (
				product_id INT NOT NULL,
				base_price DECIMAL(20,8) NOT NULL DEFAULT 0,
				manufacturer_id INT NOT NULL DEFAULT 0,
				in_stock TINYINT(1) NOT NULL DEFAULT 0,
				spec_total INT NOT NULL DEFAULT 0,
				cat_total INT NOT NULL DEFAULT 0,
				view_total INT NOT NULL DEFAULT 0,
				order_total INT NOT NULL DEFAULT 0,
				PRIMARY KEY (product_id)
			 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
		);

		$this->db->query("DROP TEMPORARY TABLE IF EXISTS `dc_sim_viewer`");
		$this->db->query("CREATE TEMPORARY TABLE `dc_sim_viewer` (product_id INT NOT NULL, viewer_key VARCHAR(140) NOT NULL, KEY idx_viewer (viewer_key), KEY idx_product (product_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

		// Only the behaviour window: a session from last year says nothing about
		// today's substitutes, and abandoned guest sessions outnumber real viewers
		// by orders of magnitude on a busy store (750k rows / 657k viewers, 99% of
		// them older than 30 days). The raw log is pruned to the same window below.
		$this->db->query(
			"INSERT INTO `dc_sim_viewer` (product_id, viewer_key)
			 SELECT product_id, COALESCE(CONCAT('c', customer_id), CONCAT('s', session_id))
			 FROM `" . DB_PREFIX . "dockercart_viewed_product`
			 WHERE date_modified >= (NOW() - INTERVAL " . (int)self::VIEW_WINDOW_DAYS . " DAY)
			   AND (customer_id IS NOT NULL OR (session_id IS NOT NULL AND session_id <> ''))"
		);

		$this->db->query("DROP TEMPORARY TABLE IF EXISTS `dc_sim_ordered`");
		$this->db->query("CREATE TEMPORARY TABLE `dc_sim_ordered` (product_id INT NOT NULL, order_id INT NOT NULL, KEY idx_order (order_id), KEY idx_product (product_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		$this->db->query(
			"INSERT INTO `dc_sim_ordered` (product_id, order_id)
			 SELECT product_id, order_id FROM `" . DB_PREFIX . "order_product`"
		);

		$this->db->query(
			"INSERT INTO `dc_sim_totals` (product_id, base_price, manufacturer_id, in_stock, cat_total)
			 SELECT p.product_id,
			        CASE WHEN COALESCE(p.currency_id, 0) <= 0 THEN p.price
			             ELSE p.price * (" . (float)$base_value . " / COALESCE((SELECT cur.`value` FROM `" . DB_PREFIX . "currency` cur WHERE cur.currency_id = p.currency_id), " . (float)$base_value . "))
			        END,
			        p.manufacturer_id,
			        IF(p.quantity > 0 OR p.preorder = '1', 1, 0),
			        (SELECT COUNT(*) FROM `" . DB_PREFIX . "product_to_category` p2c WHERE p2c.product_id = p.product_id)
			 FROM `" . DB_PREFIX . "product` p
			 JOIN `" . DB_PREFIX . "product_to_store` p2s ON (p2s.product_id = p.product_id AND p2s.store_id = '0')
			 WHERE p.status = '1' AND p.date_available <= NOW() AND p.discontinued = '0'
			 ON DUPLICATE KEY UPDATE base_price = VALUES(base_price)"
		);

		$this->db->query("DROP TEMPORARY TABLE IF EXISTS `dc_sim_agg`");
		$this->db->query("CREATE TEMPORARY TABLE `dc_sim_agg` (product_id INT NOT NULL, total INT NOT NULL DEFAULT 0, PRIMARY KEY (product_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

		// Normalised spec fingerprints, built once per run. The pair × attribute
		// join used to read `oc_product_attribute.text` (MEDIUMTEXT) for every
		// candidate pair and de-duplicate it with COUNT(DISTINCT CONCAT(...)) —
		// a temp table and a sort per pair group, ~40% of the whole run. One row
		// per (product, attribute) is guaranteed by the table's primary key, so
		// the shared count is a plain COUNT(*), and the join is index-only.
		$this->db->query("DROP TEMPORARY TABLE IF EXISTS `dc_sim_attr`");
		$this->db->query(
			"CREATE TEMPORARY TABLE `dc_sim_attr` (
				product_id INT NOT NULL,
				attribute_id INT NOT NULL,
				fingerprint BIGINT UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY (product_id, attribute_id)
			 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
		);
		$this->db->query(
			"INSERT INTO `dc_sim_attr` (product_id, attribute_id, fingerprint)
			 SELECT pa.product_id, pa.attribute_id, CRC32(CONCAT(pa.attribute_id, '|', LOWER(TRIM(pa.text))))
			 FROM `" . DB_PREFIX . "product_attribute` pa
			 WHERE pa.language_id = '" . (int)$language_id . "'"
		);

		$this->db->query(
			"INSERT INTO `dc_sim_agg` (product_id, total)
			 SELECT a.product_id, COUNT(*) FROM `dc_sim_attr` a GROUP BY a.product_id"
		);

		$this->db->query(
			"UPDATE `dc_sim_totals` t
			 JOIN `dc_sim_agg` a ON (a.product_id = t.product_id)
			 SET t.spec_total = a.total"
		);

		$this->db->query("DELETE FROM `dc_sim_agg`");
		$this->db->query(
			"INSERT INTO `dc_sim_agg` (product_id, total)
			 SELECT v.product_id, COUNT(DISTINCT v.viewer_key) FROM `dc_sim_viewer` v GROUP BY v.product_id"
		);
		$this->db->query(
			"UPDATE `dc_sim_totals` t
			 JOIN `dc_sim_agg` a ON (a.product_id = t.product_id)
			 SET t.view_total = a.total"
		);

		$this->db->query("DELETE FROM `dc_sim_agg`");
		$this->db->query(
			"INSERT INTO `dc_sim_agg` (product_id, total)
			 SELECT o.product_id, COUNT(DISTINCT o.order_id) FROM `dc_sim_ordered` o GROUP BY o.product_id"
		);
		$this->db->query(
			"UPDATE `dc_sim_totals` t
			 JOIN `dc_sim_agg` a ON (a.product_id = t.product_id)
			 SET t.order_total = a.total"
		);

		$this->db->query("DROP TEMPORARY TABLE IF EXISTS `dc_sim_agg`");

		// Candidate pool: the `CANDIDATES` most-viewed products of every category.
		// Ranking candidates by views is exactly what the old category self-join
		// did *after* materialising every pair, so the pool keeps the result set
		// identical (a product outside the top-K of every one of its categories
		// cannot be in the global top-K of their union) while the join shrinks
		// from O(category²) to O(category × K).
		$this->db->query("DROP TEMPORARY TABLE IF EXISTS `dc_sim_cat_top`");
		$this->db->query(
			"CREATE TEMPORARY TABLE `dc_sim_cat_top` (
				category_id INT NOT NULL,
				product_id INT NOT NULL,
				view_total INT NOT NULL DEFAULT 0,
				PRIMARY KEY (category_id, product_id),
				KEY idx_view (category_id, view_total)
			 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
		);
		$this->db->query(
			"INSERT INTO `dc_sim_cat_top` (category_id, product_id, view_total)
			 SELECT category_id, product_id, view_total FROM (
				SELECT p2c.category_id, p2c.product_id, t.view_total,
				       ROW_NUMBER() OVER (PARTITION BY p2c.category_id ORDER BY t.view_total DESC, p2c.product_id ASC) AS rn
				FROM `" . DB_PREFIX . "product_to_category` p2c
				JOIN `dc_sim_totals` t ON (t.product_id = p2c.product_id)
			 ) ranked
			 WHERE ranked.rn <= " . self::CANDIDATES
		);

		$this->db->query("DROP TEMPORARY TABLE IF EXISTS `dc_sim_manual`");
		$this->db->query("CREATE TEMPORARY TABLE `dc_sim_manual` (product_id INT NOT NULL, similar_id INT NOT NULL, PRIMARY KEY (product_id, similar_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		$this->db->query(
			"INSERT IGNORE INTO `dc_sim_manual` (product_id, similar_id)
			 SELECT ps.product_id, ps.similar_id
			 FROM `" . DB_PREFIX . "product_similar` ps
			 JOIN `dc_sim_totals` t ON (t.product_id = ps.similar_id)
			 WHERE ps.similar_id <> ps.product_id"
		);

		foreach (array(
			// Staging table for one batch's winners (see scoreBatch()).
			'dc_sim_top' => "product_id INT NOT NULL, similar_id INT NOT NULL, score DECIMAL(6,4) NOT NULL DEFAULT 0,"
				. " spec_score DECIMAL(6,4) NOT NULL DEFAULT 0, price_score DECIMAL(6,4) NOT NULL DEFAULT 0,"
				. " brand_score DECIMAL(6,4) NOT NULL DEFAULT 0, co_view INT NOT NULL DEFAULT 0,"
				. " co_purchase INT NOT NULL DEFAULT 0, reason VARCHAR(24) NOT NULL DEFAULT '',"
				. " PRIMARY KEY (product_id, similar_id)",
			'dc_sim_pairs' => 'product_id INT NOT NULL, similar_id INT NOT NULL, PRIMARY KEY (product_id, similar_id)',
			'dc_sim_spec' => 'product_id INT NOT NULL, similar_id INT NOT NULL, shared INT NOT NULL DEFAULT 0, PRIMARY KEY (product_id, similar_id)',
			'dc_sim_cat' => 'product_id INT NOT NULL, similar_id INT NOT NULL, shared INT NOT NULL DEFAULT 0, PRIMARY KEY (product_id, similar_id)',
			'dc_sim_view' => 'product_id INT NOT NULL, similar_id INT NOT NULL, shared INT NOT NULL DEFAULT 0, PRIMARY KEY (product_id, similar_id)',
			'dc_sim_order' => 'product_id INT NOT NULL, similar_id INT NOT NULL, shared INT NOT NULL DEFAULT 0, PRIMARY KEY (product_id, similar_id)') as $table => $definition) {
			$this->db->query("DROP TEMPORARY TABLE IF EXISTS `" . $table . "`");
			$this->db->query("CREATE TEMPORARY TABLE `" . $table . "` (" . $definition . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		}
	}

	/**
	 * Drop pairs that point at products which no longer exist / are no longer
	 * visible, and rows nobody refreshed for `CLEANUP_DAYS`.
	 *
	 * Only a full run calls this (see `rebuild()`): the sweep is only safe when
	 * every row was just refreshed.
	 *
	 * @return void
	 */
	/**
	 * Drop pairs and payloads that point at products which no longer exist / are
	 * no longer visible, and rows this sweep did not refresh.
	 *
	 * Only a completed full sweep calls this (see `rebuild()`): the sweep is only
	 * safe when every visible product was just refreshed.
	 *
	 * "Not refreshed by this sweep" is measured against the **sweep start**, not
	 * against a fixed day window: a 300k catalogue completes over several runs
	 * (see `RUN_BUDGET`), and a two-day window would delete the products of the
	 * first night. `CLEANUP_DAYS` remains the fallback when no sweep start is
	 * known.
	 *
	 * @param string $sweep_started 'Y-m-d H:i:s' ('' = use the day window)
	 * @return void
	 */
	private function cleanupOrphans(string $sweep_started = ''): void {
		$before = $sweep_started !== ''
			? "'" . $this->db->escape($sweep_started) . "'"
			: "(NOW() - INTERVAL " . (int)self::CLEANUP_DAYS . " DAY)";

		$this->db->query(
			"DELETE s FROM `" . DB_PREFIX . "dockercart_product_similarity` s
			 LEFT JOIN `" . DB_PREFIX . "product` p ON (p.product_id = s.similar_id)
			 WHERE p.product_id IS NULL
			    OR s.date_modified < " . $before
		);

		$this->db->query(
			"DELETE c FROM `" . DB_PREFIX . "dockercart_product_compare` c
			 LEFT JOIN `" . DB_PREFIX . "product` p ON (p.product_id = c.product_id)
			 WHERE p.product_id IS NULL
			    OR c.date_modified < " . $before
		);
	}

	/**
	 * Bump the index version so storefront block caches invalidate without any
	 * key scanning.
	 *
	 * @return void
	 */
	private function touchStamp(): void {
		$this->setSetting(self::SETTING_STAMP, (string)time());
	}

	/**
	 * Persist the last-run summary for the admin statistics card.
	 *
	 * @param array $stats
	 * @return void
	 */
	private function recordRun(array $stats): void {
		$value = json_encode(array(
			'date'          => date('Y-m-d H:i:s'),
			'mode'          => (string)($stats['mode'] ?? 'full'),
			'singles'       => $stats['pairs'],
			'payloads'      => $stats['payloads'],
			'products'      => $stats['products'],
			// Why a product has no block: no attributes at all, no similar
			// products above the score floor, or too few comparable rows (only
			// identity attributes). Counted apart instead of one lump number.
			'no_attributes' => (int)($stats['no_attributes'] ?? 0),
			'no_similar'    => (int)($stats['no_similar'] ?? 0),
			'too_few_rows'  => (int)($stats['too_few_rows'] ?? 0),
			'category_off'  => $stats['category_off'],
			'batches'       => (int)($stats['batches'] ?? 0),
			// Start of the sweep that produced this run: an incremental sweep may
			// span several invocations, and the next `since` has to cover the whole
			// span, not just the last night.
			'sweep_started' => (string)($stats['sweep_started'] ?? date('Y-m-d H:i:s')),
			'seconds'       => $stats['seconds'],
		), JSON_UNESCAPED_UNICODE);

		$this->setSetting(self::SETTING_LAST_RUN, $value);
	}

	/**
	 * Persist every finished invocation, complete or not.
	 *
	 * `recordRun()` only runs when a sweep fits into RUN_BUDGET, so a catalogue
	 * whose batches exceed the budget never recorded anything and the card said
	 * "never" forever — while the index was half-built. This attempt record is the
	 * badge's source; `SETTING_LAST_RUN` keeps describing the last completed run
	 * (the per-catalogue counters and the incremental `since` window).
	 *
	 * @param array<string, mixed> $stats
	 * @param string               $mode  full | incremental
	 * @param array<string, mixed> $attempt started_at, done, total, error
	 * @return void
	 */
	private function recordAttempt(array $stats, string $mode, array $attempt): void {
		$value = json_encode(array(
			'date'       => date('Y-m-d H:i:s'),
			'started_at' => (string)($attempt['started_at'] ?? ''),
			'mode'       => $mode,
			// A crashed pass is as unfinished as a budget-stopped one; the admin
			// card must show both instead of a stale "last rebuild".
			'incomplete' => !empty($stats['incomplete']) || (string)($attempt['error'] ?? '') !== '',
			'done'       => (int)($attempt['done'] ?? 0),
			'total'      => (int)($attempt['total'] ?? 0),
			'cursor'     => (int)($stats['cursor'] ?? 0),
			'products'   => (int)($stats['processed'] ?? 0),
			'pairs'      => (int)($stats['pairs'] ?? 0),
			'payloads'   => (int)($stats['payloads'] ?? 0),
			'batches'    => (int)($stats['batches'] ?? 0),
			'seconds'    => (float)($stats['seconds'] ?? 0),
			'error'      => (string)($attempt['error'] ?? ''),
		), JSON_UNESCAPED_UNICODE);

		$this->setSetting(self::SETTING_LAST_ATTEMPT, $value);
	}

	/**
	 * @param callable|null $verbose
	 * @param string        $message
	 * @return void
	 */
	private function say($verbose, string $message): void {
		if (is_callable($verbose)) {
			call_user_func($verbose, $message);
		}
	}

}
