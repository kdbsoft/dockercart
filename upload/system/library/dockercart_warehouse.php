<?php
/**
 * DockerCart Warehouse (core)
 *
 * Multi-warehouse + dropship allocation, stock source-of-truth management and
 * working-schedule helpers. oc_product.quantity / oc_product_variant.quantity
 * are kept as denormalised SUM caches across warehouses and rewritten on every
 * mutation via recomputeTotals(); the source of truth is always oc_warehouse_stock.
 *
 * All stock writes go through this library regardless of
 * config_warehouse_enabled: with the feature off, allocation/estimates return
 * the legacy single logical warehouse but adjustStock() still journalises into
 * oc_warehouse_stock and rewrites the caches, so the caches can never drift
 * from the stock rows (the daily audit simply confirms the invariant).
 *
 * Dropship warehouses are "unlimited": an owned row with unlimited=1 never
 * blocks allocation (available = +INF). A per-line lead_time can override the
 * warehouse supplier_lead_time for estimated ship date purposes.
 */

declare(strict_types=1);

/** @property \DB $db
 * @property \Config $config
 * @property \Session $session
 * @property \Language $language */
class DockercartWarehouse {
	/** Sentinel quantity for an "unlimited" (dropship) stock row. */
	public const UNLIMITED = 999999;

	/** @var \Registry */
	private $registry;

	public function __construct($registry) {
		$this->registry = $registry;
	}

	public function __get($key) {
		return $this->registry->get($key);
	}

	/**
	 * Is the multi-warehouse feature enabled for the storefront?
	 */
	public function isEnabled(): bool {
		return (bool)$this->config->get('config_warehouse_enabled');
	}

	/**
	 * Ordered list of active warehouses (status=1) by priority DESC, sort_order
	 * ASC. When the feature is disabled only the legacy default is returned.
	 */
	public function getWarehouses(): array {
		$sql = "SELECT w.*, COALESCE(wd.name, w.name) AS name, COALESCE(wd.city, w.city) AS city, COALESCE(wd.address_1, w.address_1) AS address_1, COALESCE(wd.address_2, w.address_2) AS address_2 FROM `" . DB_PREFIX . "warehouse` w LEFT JOIN `" . DB_PREFIX . "warehouse_description` wd ON (wd.warehouse_id = w.warehouse_id AND wd.language_id = '" . (int)$this->config->get('config_language_id') . "') WHERE w.`status` = '1' ORDER BY w.`priority` DESC, w.`sort_order` ASC, w.`warehouse_id` ASC";

		$query = $this->db->query($sql);

		return $query->rows;
	}

	/**
	 * All warehouses regardless of status (admin lists).
	 */
	public function getAllWarehouses(): array {
		$sql = "SELECT w.*, COALESCE(wd.name, w.name) AS name, COALESCE(wd.city, w.city) AS city, COALESCE(wd.address_1, w.address_1) AS address_1, COALESCE(wd.address_2, w.address_2) AS address_2 FROM `" . DB_PREFIX . "warehouse` w LEFT JOIN `" . DB_PREFIX . "warehouse_description` wd ON (wd.warehouse_id = w.warehouse_id AND wd.language_id = '" . (int)$this->config->get('config_language_id') . "') ORDER BY w.`is_default` DESC, w.`priority` DESC, w.`sort_order` ASC, w.`warehouse_id` ASC";

		$query = $this->db->query($sql);

		return $query->rows;
	}

	/**
	 * Single warehouse by id, or null.
	 */
	public function getWarehouse(int $warehouse_id): ?array {
		$sql = "SELECT w.*, COALESCE(wd.name, w.name) AS name, COALESCE(wd.city, w.city) AS city, COALESCE(wd.address_1, w.address_1) AS address_1, COALESCE(wd.address_2, w.address_2) AS address_2 FROM `" . DB_PREFIX . "warehouse` w LEFT JOIN `" . DB_PREFIX . "warehouse_description` wd ON (wd.warehouse_id = w.warehouse_id AND wd.language_id = '" . (int)$this->config->get('config_language_id') . "') WHERE w.`warehouse_id` = '" . (int)$warehouse_id . "'";

		$query = $this->db->query($sql);

		return $query->num_rows ? $query->row : null;
	}

	/**
	 * Default warehouse id (1 when the feature is off / a default is unset).
	 */
	public function getDefaultWarehouseId(): int {
		$def = $this->config->get('config_warehouse_default_id');

		if ($def) {
			return (int)$def;
		}

		$query = $this->db->query("SELECT `warehouse_id` FROM `" . DB_PREFIX . "warehouse` WHERE `is_default` = '1' ORDER BY `warehouse_id` ASC LIMIT 1");

		if ($query->num_rows) {
			return (int)$query->row['warehouse_id'];
		}

		return 1;
	}

	/**
	 * Available quantity of a line on a warehouse = stock - held reservations
	 * of that warehouse. Dropship (unlimited) rows return +INF. When warehouses
	 * are disabled all stock is treated as available on the default warehouse.
	 *
	 * @return float PHP_FLOAT_MAX for unlimited
	 */
	public function getAvailableForLine(int $product_id, int $variant_id, int $warehouse_id): float {
		$stock_query = $this->db->query("SELECT `quantity`, `unlimited` FROM `" . DB_PREFIX . "warehouse_stock` WHERE `warehouse_id` = '" . (int)$warehouse_id . "' AND `product_id` = '" . (int)$product_id . "' AND `variant_id` = '" . (int)$variant_id . "'");

		$stock = (float)($stock_query->num_rows ? $stock_query->row['quantity'] : 0);
		$unlimited = (bool)($stock_query->num_rows ? $stock_query->row['unlimited'] : 0);

		if ($unlimited) {
			return PHP_FLOAT_MAX;
		}

		$reserved_query = $this->db->query("SELECT COALESCE(SUM(`quantity`), 0) AS reserved FROM `" . DB_PREFIX . "stock_reservation` WHERE `warehouse_id` = '" . (int)$warehouse_id . "' AND `product_id` = '" . (int)$product_id . "' AND `variant_id` = '" . (int)$variant_id . "' AND (order_id IS NOT NULL OR expires_at > NOW())");

		return max(0.0, $stock - (float)$reserved_query->row['reserved']);
	}

	/**
	 * Batch version of getAvailableForLine(): one query for stocks and one
	 * for reservations, keyed by "product_id:variant_id:warehouse_id".
	 * Dropship unlimited rows map to PHP_FLOAT_MAX.
	 *
	 * @param array<int, array{product_id:int,variant_id:int}> $lines
	 * @param array<int> $warehouse_ids
	 * @return array<string,float>
	 */
	public function getAvailableBatch(array $lines, array $warehouse_ids): array {
		if (!$lines || !$warehouse_ids) {
			return [];
		}

		$warehouse_ids = array_values(array_unique(array_map('intval', $warehouse_ids)));
		$in_warehouses = implode(',', $warehouse_ids);

		// Unique product:variant pairs.
		$pair_map = [];
		foreach ($lines as $line) {
			$key = (int)$line['product_id'] . ':' . (int)($line['variant_id'] ?? 0);
			$pair_map[$key] = [(int)$line['product_id'], (int)($line['variant_id'] ?? 0)];
		}

		if (!$pair_map) {
			return [];
		}

		$conditions = [];
		foreach ($pair_map as [$pid, $vid]) {
			$conditions[] = "(product_id = '" . (int)$pid . "' AND variant_id = '" . (int)$vid . "')";
		}
		$where_pairs = implode(' OR ', $conditions);

		// Stock rows: warehouse_id + product_id + variant_id => quantity + unlimited.
		$stock_map = [];
		$stock_query = $this->db->query("SELECT warehouse_id, product_id, variant_id, quantity, unlimited FROM `" . DB_PREFIX . "warehouse_stock` WHERE warehouse_id IN (" . $in_warehouses . ") AND (" . $where_pairs . ")");
		foreach ($stock_query->rows as $row) {
			$key = (int)$row['product_id'] . ':' . (int)$row['variant_id'] . ':' . (int)$row['warehouse_id'];
			$stock_map[$key] = $row;
		}

		// Reservations grouped by the same triple.
		$reserved_map = [];
		$res_query = $this->db->query("SELECT warehouse_id, product_id, variant_id, COALESCE(SUM(quantity),0) AS reserved FROM `" . DB_PREFIX . "stock_reservation` WHERE warehouse_id IN (" . $in_warehouses . ") AND (order_id IS NOT NULL OR expires_at > NOW()) AND (" . $where_pairs . ") GROUP BY warehouse_id, product_id, variant_id");
		foreach ($res_query->rows as $row) {
			$key = (int)$row['product_id'] . ':' . (int)$row['variant_id'] . ':' . (int)$row['warehouse_id'];
			$reserved_map[$key] = (float)$row['reserved'];
		}

		$result = [];
		foreach ($pair_map as [$pid, $vid]) {
			foreach ($warehouse_ids as $wid) {
				$key = $pid . ':' . $vid . ':' . $wid;
				$stock_row = $stock_map[$key] ?? null;
				$stock = $stock_row ? (float)$stock_row['quantity'] : 0.0;
				$unlimited = $stock_row ? (bool)$stock_row['unlimited'] : false;
				if ($unlimited) {
					$result[$key] = PHP_FLOAT_MAX;
				} else {
					$reserved = $reserved_map[$key] ?? 0.0;
					$result[$key] = max(0.0, $stock - $reserved);
				}
			}
		}

		return $result;
	}

	/**
	 * Batch version of the reservation half of getAvailableForLine(): held
	 * quantity per (product, variant, warehouse), keyed by
	 * "product_id:variant_id:warehouse_id". A reservation counts while it belongs
	 * to an order or has not expired yet — the same rule getAvailableBatch() uses.
	 *
	 * @param array<int, array{product_id:int,variant_id:int}> $lines
	 * @param array<int> $warehouse_ids
	 * @return array<string,float>
	 */
	public function getReservedBatch(array $lines, array $warehouse_ids): array {
		if (!$lines || !$warehouse_ids) {
			return [];
		}

		$warehouse_ids = array_values(array_unique(array_map('intval', $warehouse_ids)));
		$in_warehouses = implode(',', $warehouse_ids);

		$pair_map = [];

		foreach ($lines as $line) {
			$key = (int)$line['product_id'] . ':' . (int)($line['variant_id'] ?? 0);
			$pair_map[$key] = [(int)$line['product_id'], (int)($line['variant_id'] ?? 0)];
		}

		if (!$pair_map) {
			return [];
		}

		$conditions = [];

		foreach ($pair_map as [$pid, $vid]) {
			$conditions[] = "(product_id = '" . (int)$pid . "' AND variant_id = '" . (int)$vid . "')";
		}

		$reserved = [];

		$query = $this->db->query("SELECT warehouse_id, product_id, variant_id, COALESCE(SUM(quantity), 0) AS reserved FROM `" . DB_PREFIX . "stock_reservation` WHERE warehouse_id IN (" . $in_warehouses . ") AND (order_id IS NOT NULL OR expires_at > NOW()) AND (" . implode(' OR ', $conditions) . ") GROUP BY warehouse_id, product_id, variant_id");

		foreach ($query->rows as $row) {
			$reserved[(int)$row['product_id'] . ':' . (int)$row['variant_id'] . ':' . (int)$row['warehouse_id']] = (float)$row['reserved'];
		}

		// Materialise the zero rows too: callers (the stock API) index the map per
		// matrix row and should not have to distinguish "no reservation" from
		// "pair not queried".
		foreach ($pair_map as [$pid, $vid]) {
			foreach ($warehouse_ids as $wid) {
				$key = $pid . ':' . $vid . ':' . $wid;

				if (!isset($reserved[$key])) {
					$reserved[$key] = 0.0;
				}
			}
		}

		return $reserved;
	}

	/**
	 * Total stock of a product line across all warehouses (source of truth).
	 * Unlimited rows contribute the UNLIMITED sentinel.
	 */
	public function getStockSum(int $product_id, int $variant_id = 0): float {
		$query = $this->db->query("SELECT SUM(`quantity`) AS total, MIN(`unlimited`) AS unlimited FROM `" . DB_PREFIX . "warehouse_stock` WHERE `product_id` = '" . (int)$product_id . "' AND `variant_id` = '" . (int)$variant_id . "'");

		if (!$query->num_rows) {
			return 0.0;
		}

		if ((int)$query->row['unlimited']) {
			return (float)self::UNLIMITED;
		}

		return (float)($query->row['total'] ?? 0);
	}

	/**
	 * Catalog-facing quantity edit: set the total stock of a line by applying
	 * the difference as an 'adjustment' movement. The delta hits the DEFAULT
	 * warehouse first; when that row cannot absorb the whole delta (a negative
	 * delta meeting a 0-qty row), the remainder is spread over the other
	 * warehouses (in their configured order) so the requested total is always
	 * reached — never silently dropped. Returns the actual resulting total.
	 *
	 * No-op for configurable products (their variants own the stock) and when
	 * the total already matches; missing stock rows are auto-created.
	 */
	public function setTotalQuantity(int $product_id, float $new_total, int $variant_id = 0, array $context = []): float {
		$product_id = (int)$product_id;
		$variant_id = (int)$variant_id;

		// Configurable products carry no head-level stock: their variants do.
		if (!$variant_id && $this->isConfigurableProduct($product_id)) {
			return 0.0;
		}

		$target = max(0.0, (float)$new_total);
		$current = $this->getStockSum($product_id, $variant_id);

		if (abs($target - $current) < 0.0001) {
			return $current;
		}

		$delta = $target - $current;

		$this->db->query("START TRANSACTION");

		try {
			$default_warehouse_id = $this->getDefaultWarehouseId();

			// The default warehouse absorbs as much of the delta as it can
			// (quantities are clamped at 0, so a negative delta may saturate).
			$applied = $this->applyStockDelta($default_warehouse_id, $product_id, $variant_id, $delta, $context, 'adjustment');
			$delta -= $applied['applied'];

			// Negative remainder: take it from the other warehouses so the
			// requested total is actually reached.
			if (abs($delta) > 0.0001) {
				foreach ($this->getAllWarehouses() as $warehouse) {
					if ((int)$warehouse['warehouse_id'] === $default_warehouse_id) {
						continue;
					}

					$applied = $this->applyStockDelta((int)$warehouse['warehouse_id'], $product_id, $variant_id, $delta, $context, 'adjustment');
					$delta -= $applied['applied'];

					if (abs($delta) <= 0.0001) {
						break;
					}
				}
			}

			$this->recomputeTotals($product_id);

			$this->db->query("COMMIT");
		} catch (\Throwable $e) {
			$this->db->query("ROLLBACK");
			throw $e;
		}

		return $target - $delta;
	}

	/**
	 * Allocation of cart lines to warehouses.
	 *
	 * Lines: array of ['product_id'=>int,'variant_id'=>int,'quantity'=>float,
	 *                   'subtract'=>bool,'name'=>string,'warehouse_id'=>?int]
	 *
	 * Behaviour (config_warehouse_enabled): candidates are active warehouses
	 * whose available >= qty (dropship rows participate when
	 * config_warehouse_dropship_checkout, ordered priority DESC). Default is
	 * "one warehouse per order": the first candidate that can take the whole
	 * cart wins. When config_warehouse_split_allowed, falls back to per-line
	 * allocation. A forced warehouse (seller moved a line, or pickup chosen)
	 * is preferred and reported separately.
	 *
	 * @return array{alloc: array<string,int>, lines: array<string,array>,
	 *                split: bool, estimate: array<string,string>}
	 */
	public function allocate(array $lines): array {
		$alloc = [];
		$estimate = [];
		$split = false;

		if (!$this->isEnabled()) {
			// Legacy single logical warehouse.
			$default = $this->getDefaultWarehouseId();

			foreach ($lines as $idx => $line) {
				$alloc[$idx] = (int)($line['warehouse_id'] > 0 ? $line['warehouse_id'] : $default);
			}

			return ['alloc' => $alloc, 'lines' => $lines, 'split' => false, 'estimate' => $estimate];
		}

		$warehouses = $this->getWarehouses();
		$candidates = [];

		foreach ($warehouses as $w) {
			if ($w['type'] === 'dropship' && !$this->config->get('config_warehouse_dropship_checkout')) {
				continue;
			}

			$candidates[] = $w;
		}

		if (!$candidates) {
			// No usable warehouses: fall back to default (best effort).
			$default = $this->getDefaultWarehouseId();

			foreach ($lines as $idx => $line) {
				$alloc[$idx] = $default;
			}

			return ['alloc' => $alloc, 'lines' => $lines, 'split' => false, 'estimate' => $estimate];
		}

		// Batch availability for all (product, variant, warehouse) triples.
		// Two queries total instead of N×M individual getAvailableForLine calls.
		$warehouse_ids = array_column($candidates, 'warehouse_id');
		foreach ($lines as $line) {
			if (!empty($line['warehouse_id'])) {
				$wid = (int)$line['warehouse_id'];
				if (!in_array($wid, $warehouse_ids, true)) {
					$warehouse_ids[] = $wid;
				}
			}
		}
		$available_batch = $this->getAvailableBatch($lines, $warehouse_ids);
		$candidate_ids = array_flip(array_column($candidates, 'warehouse_id'));

		$lineFitsBatch = function(array $line, int $warehouse_id) use ($available_batch, $candidate_ids): bool {
			if (empty($line['subtract'])) {
				return true;
			}
			if (!isset($candidate_ids[$warehouse_id])) {
				// Warehouse not in candidates (e.g. disabled dropship) never fits.
				return false;
			}
			$key = (int)$line['product_id'] . ':' . (int)($line['variant_id'] ?? 0) . ':' . $warehouse_id;
			$available = $available_batch[$key] ?? 0.0;
			return $available >= (float)$line['quantity'];
		};

		$cartFitsBatch = function(array $check_lines, array $warehouse) use ($lineFitsBatch): bool {
			$wid = (int)$warehouse['warehouse_id'];
			foreach ($check_lines as $l) {
				if (!empty($l['warehouse_id']) && (int)$l['warehouse_id'] !== $wid) {
					return false;
				}
				if (!empty($l['subtract']) && !$lineFitsBatch($l, $wid)) {
					return false;
				}
			}
			return true;
		};

		// Can one warehouse close the whole cart? Any line explicitly forced to
		// a specific warehouse disables whole-cart satisfaction.
		$forced_all_good = true;
		$any_forced = false;

		foreach ($lines as $idx => $line) {
			if (!empty($line['warehouse_id'])) {
				$any_forced = true;

				if (!$lineFitsBatch($line, (int)$line['warehouse_id'])) {
					$forced_all_good = false;
				}
			}
		}

		if (!$any_forced || $forced_all_good) {
			foreach ($candidates as $w) {
				if ($cartFitsBatch($lines, $w)) {
					$warehouse_id = (int)$w['warehouse_id'];
					$split = false;

					foreach ($lines as $idx => $line) {
						$alloc[$idx] = $warehouse_id;
						$estimate[$idx] = $this->estimateShipDate($warehouse_id, $line, null);
					}

					return ['alloc' => $alloc, 'lines' => $lines, 'split' => $split, 'estimate' => $estimate];
				}
			}
		}

		// config_warehouse_split_allowed=0 => keep one warehouse per order.
		// When no single warehouse can cover the whole cart and splitting is
		// disabled, assign everything to the default (forced lines stay forced)
		// and report split=false so the caller can handle the shortfall via
		// hasStock / reservation checks instead of silently splitting.
		if (!$this->config->get('config_warehouse_split_allowed')) {
			$single = $this->getDefaultWarehouseId();

			foreach ($lines as $idx => $line) {
				$forced = (int)($line['warehouse_id'] ?? 0);
				$target = $forced > 0 ? $forced : $single;
				$alloc[$idx] = $target;
				$estimate[$idx] = $this->estimateShipDate($target, $line, null);
			}

			return ['alloc' => $alloc, 'lines' => $lines, 'split' => false, 'estimate' => $estimate];
		}

		// Split mode invented per-line (or a forced warehouse that could not
		// take everything): allocate each line to the best possible warehouse.
		$split = true;

		foreach ($lines as $idx => $line) {
			$forced = (int)($line['warehouse_id'] ?? 0);

			if ($forced > 0) {
				$alloc[$idx] = $forced;
				$estimate[$idx] = $this->estimateShipDate($forced, $line, null);
				continue;
			}

			$best = null;

			foreach ($candidates as $w) {
				if ($lineFitsBatch($line, (int)$w['warehouse_id'])) {
					$best = (int)$w['warehouse_id'];
					break;
				}
			}

			$alloc[$idx] = $best ?: $this->getDefaultWarehouseId();
			$estimate[$idx] = $this->estimateShipDate($alloc[$idx], $line, null);
		}

		return ['alloc' => $alloc, 'lines' => $lines, 'split' => $split, 'estimate' => $estimate];
	}

	/**
	 * Does a single cart all fit on the given warehouse?
	 */
	protected function cartFits(array $lines, array $warehouse): bool {
		foreach ($lines as $line) {
			// A line forced to another warehouse can never sit on $warehouse.
			if (!empty($line['warehouse_id']) && (int)$line['warehouse_id'] !== (int)$warehouse['warehouse_id']) {
				return false;
			}

			if ($line['subtract'] && !$this->lineFits($line, (int)$warehouse['warehouse_id'], [$warehouse])) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Can a single line be taken by the given warehouse? Non-subtract lines
	 * (no stock tracking / preorder) always fit.
	 */
	protected function lineFits(array $line, int $warehouse_id, array $candidates = []): bool {
		if (empty($line['subtract'])) {
			return true;
		}

		if ($candidates) {
			$found = false;

			foreach ($candidates as $w) {
				if ((int)$w['warehouse_id'] === $warehouse_id) {
					$found = true;
					break;
				}
			}

			if (!$found) {
				return false;
			}
		}

		return $this->getAvailableForLine((int)$line['product_id'], (int)$line['variant_id'], $warehouse_id) >= (float)$line['quantity'];
	}

	/**
	 * Estimated ship date for a line from a warehouse: today + prepare_days
	 * working days (through the schedule + holidays), plus a dropship lead time
	 * override when the stock row or supplier carries one.
	 */
	public function estimateShipDate(int $warehouse_id, array $line, ?string $from = null): string {
		$from = $from ?: date('Y-m-d');
		$warehouse = $this->getWarehouse($warehouse_id);

		if (!$warehouse) {
			return $from;
		}

		// Lead time = stock-row override > supplier lead time > 0.
		$stock = $this->db->query("SELECT `lead_time` FROM `" . DB_PREFIX . "warehouse_stock` WHERE `warehouse_id` = '" . (int)$warehouse_id . "' AND `product_id` = '" . (int)$line['product_id'] . "' AND `variant_id` = '" . (int)$line['variant_id'] . "'");

		$lead_time = $stock->num_rows ? max(0, (int)$stock->row['lead_time']) : 0;

		if ($lead_time <= 0) {
			$lead_time = (int)$warehouse['supplier_lead_time'];
		}

		$prepare_days = (int)$warehouse['prepare_days'] + $lead_time;

		$dt = new \DateTime($from);
		$days = 0;

		while ($days < $prepare_days) {
			$dt->modify('+1 day');

			if ($this->isWorkingDay($warehouse_id, $dt)) {
				$days++;
			}
		}

		return $dt->format('Y-m-d');
	}

	/**
	 * Nearest pickup slot for a warehouse with self-pickup: the next open
	 * window (day of week + time) from the reference instant. Returns null when
	 * pickup is not configured or the schedule has no windows.
	 */
	public function nextPickupSlot(int $warehouse_id, ?string $from = null): ?array {
		$warehouse = $this->getWarehouse($warehouse_id);

		if (!$warehouse || !$warehouse['allow_pickup']) {
			return null;
		}

		$from = $from ?: date('Y-m-d H:i:s');

		if (!preg_match('/\d{2}:\d{2}/', (string)$from)) {
			$from .= ' 00:00:00';
		}

		$dt = new \DateTime($from);

		// Look ahead a day at a time until we find an open day with a window.
		for ($i = 0; $i < 30; $i++) {
			$dow = (int)$dt->format('N'); // 1=Mon..7=Sun

			if (!$this->isWorkingDay($warehouse_id, $dt)) {
				$dt->modify('+1 day');

				continue;
			}

			$schedule = $this->db->query("SELECT `schedule_id` FROM `" . DB_PREFIX . "warehouse_schedule` WHERE `warehouse_id` = '" . (int)$warehouse_id . "' AND `day_of_week` = '" . (int)$dow . "' AND `is_open` = '1'");

			if (!$schedule->num_rows) {
				// No explicit schedule row (isWorkingDay fell back to the
				// default Mon-Sat): assume a whole working day 09:00-18:00.
				return [
					'date' => $dt->format('Y-m-d'),
					'time_from' => '09:00',
					'time_to' => '18:00',
				];
			}

			$windows = $this->db->query("SELECT `time_from`, `time_to` FROM `" . DB_PREFIX . "warehouse_schedule_window` WHERE `schedule_id` = '" . (int)$schedule->row['schedule_id'] . "' ORDER BY `time_from` ASC");

			// No explicit windows => open the whole working day (09:00-18:00).
			if (!$windows->num_rows) {
				return [
					'date' => $dt->format('Y-m-d'),
					'time_from' => '09:00',
					'time_to' => '18:00',
				];
			}

			$today = $dt->format('Y-m-d');
			$now_time = $dt->format('H:i:s');

			foreach ($windows->rows as $window) {
				// Prefer a window later today, else the first window of the day.
				if ($window['time_from'] > $now_time) {
					return [
						'date' => $today,
						'time_from' => substr((string)$window['time_from'], 0, 5),
						'time_to' => substr((string)$window['time_to'], 0, 5),
					];
				}
			}

			// All today's windows already passed: first window tomorrow.
			$first = $windows->rows[0];

			// Advance the reference to the start of the next day.
			$dt->modify('+1 day')->setTime(0, 0);

			return [
				'date' => $dt->format('Y-m-d'),
				'time_from' => substr((string)$first['time_from'], 0, 5),
				'time_to' => substr((string)$first['time_to'], 0, 5),
			];
		}

		return null;
	}

	/**
	 * Is the given date a working day for the warehouse? A warehouse-specific
	 * holiday overrides the week schedule; a shared holiday (warehouse_id=0)
	 * applies to every warehouse that has no specific holiday for that date.
	 */
	public function isWorkingDay(int $warehouse_id, \DateTime $date): bool {
		$date_str = $date->format('Y-m-d');
		$dow = (int)$date->format('N');

		// Holidays: specific for the warehouse, else shared.
		$holiday = $this->db->query("SELECT `is_open` FROM `" . DB_PREFIX . "warehouse_holiday` WHERE `date` = '" . $this->db->escape($date_str) . "' AND (`warehouse_id` = '" . (int)$warehouse_id . "' OR `warehouse_id` = '0') ORDER BY CASE WHEN `warehouse_id` = '" . (int)$warehouse_id . "' THEN 0 ELSE 1 END LIMIT 1");

		if ($holiday->num_rows) {
			return (bool)$holiday->row['is_open'];
		}

		// No specific schedule row => assume open unless a weekday row says closed.
		$schedule = $this->db->query("SELECT `is_open` FROM `" . DB_PREFIX . "warehouse_schedule` WHERE `warehouse_id` = '" . (int)$warehouse_id . "' AND `day_of_week` = '" . (int)$dow . "'");

		if ($schedule->num_rows) {
			return (bool)$schedule->row['is_open'];
		}

		// Default: closed on Sunday, open Mon-Sat.
		return $dow !== 7;
	}

	/**
	 * Atomic stock mutation. Locks the stock row, applies a signed delta,
	 * writes a movement journal entry and rewrites the denormalised
	 * product/variant quantity caches from the stock source of truth.
	 *
	 * This is the standalone entry point (manages its own transaction).
	 * Callers that already hold an outer transaction (e.g. order status
	 * transitions) must use adjustStockWithoutTransaction() to avoid
	 * nested START TRANSACTION which implicitly commits the outer one in
	 * MySQL.
	 *
	 * @return float resulting quantity of the target warehouse row
	 */
	public function adjustStock(int $warehouse_id, int $product_id, int $variant_id, float $delta, string $type, array $context = []): float {
		$warehouse_id = (int)$warehouse_id;
		$product_id = (int)$product_id;
		$variant_id = (int)$variant_id;

		// Configurable products carry no head-level stock: their variants do.
		if (!$variant_id && $this->isConfigurableProduct($product_id)) {
			return 0.0;
		}

		$allowed = ['inbound', 'outbound', 'adjustment', 'transfer_in', 'transfer_out', 'order_subtract', 'order_restock', 'return'];

		if (!in_array($type, $allowed, true)) {
			$type = 'adjustment';
		}

		$this->db->query("START TRANSACTION");

		try {
			$result = $this->applyStockDelta($warehouse_id, $product_id, $variant_id, $delta, $context, $type);

			// Denormalised cache: always rewritten from the stock source of
			// truth, so cache drift can never accumulate between modes.
			$this->recomputeTotals($product_id);

			$this->db->query("COMMIT");
		} catch (\Throwable $e) {
			$this->db->query("ROLLBACK");

			throw $e;
		}

		return $result['quantity'];
	}

	/**
	 * Same as adjustStock() but assumes the caller already holds a
	 * transaction (no START/COMMIT/ROLLBACK). Use inside order status
	 * transitions and other outer transactions to avoid MySQL's implicit
	 * commit on nested START TRANSACTION.
	 *
	 * @return float resulting quantity of the target warehouse row
	 */
	public function adjustStockWithoutTransaction(int $warehouse_id, int $product_id, int $variant_id, float $delta, string $type, array $context = []): float {
		$warehouse_id = (int)$warehouse_id;
		$product_id = (int)$product_id;
		$variant_id = (int)$variant_id;

		if (!$variant_id && $this->isConfigurableProduct($product_id)) {
			return 0.0;
		}

		$allowed = ['inbound', 'outbound', 'adjustment', 'transfer_in', 'transfer_out', 'order_subtract', 'order_restock', 'return'];

		if (!in_array($type, $allowed, true)) {
			$type = 'adjustment';
		}

		$result = $this->applyStockDelta($warehouse_id, $product_id, $variant_id, $delta, $context, $type);
		$this->recomputeTotals($product_id);

		return $result['quantity'];
	}

	/**
	 * Absolute per-warehouse write: "warehouse W must hold $quantity of this
	 * line". The counterpart of adjustStock(): the value is absolute, not a
	 * signed delta, so the method computes and journals the difference.
	 *
	 * Semantics:
	 *  - $quantity is clamped at 0; delta = target - stored quantity.
	 *  - `unlimited` / `lead_time` are written only when their key is present
	 *    in $options and not null. Absent/null means "keep the stored value",
	 *    so a file/feed without that column cannot clear a manual dropship
	 *    flag, and a sentinel total is not mistaken for a quantity change.
	 *  - a missing row is only materialised when $quantity > 0 or
	 *    `unlimited === true`: "0 and not unlimited" is exactly what a missing
	 *    row already means.
	 *  - when the quantity and flags already match the stored row nothing is
	 *    written: changed=false, no movement — an export → import round-trip
	 *    stays idempotent.
	 *  - a quantity change journals exactly one 'adjustment' movement (and
	 *    therefore publishes stock.changed) through journalMovement(), never a
	 *    direct INSERT.
	 *  - a configurable product carries no head-level stock (variant_id = 0):
	 *    changed=false with reason='configurable_head'. No exception is
	 *    thrown; the caller decides whether that is an error or a line to
	 *    skip.
	 *  - `subtract = 0` (preorder) is not filtered here: the caller owns
	 *    tracksStock(), matching the admin stock matrix.
	 *  - `$options[reference|comment|user_id]` land in the journal verbatim
	 *    ('admin-cell', 'admin-csv', 'excel-import:<id>', 'yml-import:<id>').
	 *
	 * Opens its own transaction and rewrites the denormalised caches through
	 * recomputeTotals() once, for the one product. A caller that already holds
	 * a transaction (batch import, stock matrix CSV) MUST use
	 * setWarehouseQuantityWithoutTransaction() instead: a nested
	 * START TRANSACTION implicitly commits the outer one in MySQL and breaks
	 * its atomicity.
	 *
	 * @param array{unlimited?:bool|null, lead_time?:int|null, reference?:string, comment?:string, user_id?:int} $options
	 * @return array{created:bool, changed:bool, quantity:float, delta:float, reason:string}
	 */
	public function setWarehouseQuantity(int $warehouse_id, int $product_id, int $variant_id, float $quantity, array $options = []): array {
		$this->db->query("START TRANSACTION");

		try {
			$result = $this->setWarehouseQuantityWithoutTransaction($warehouse_id, $product_id, $variant_id, $quantity, $options);

			// Only a real write can change a cache (the quantity or the
			// unlimited sentinel); a no-op import round-trip stays query-free.
			if ($result['changed']) {
				$this->recomputeTotals($product_id);
			}

			$this->db->query("COMMIT");
		} catch (\Throwable $e) {
			$this->db->query("ROLLBACK");

			throw $e;
		}

		return $result;
	}

	/**
	 * Same as setWarehouseQuantity() but assumes the caller already holds a
	 * transaction (no START/COMMIT/ROLLBACK) and does not call
	 * recomputeTotals() — a batch caller recomputes once per product after all
	 * lines are written.
	 *
	 * @param array{unlimited?:bool|null, lead_time?:int|null, reference?:string, comment?:string, user_id?:int} $options
	 * @return array{created:bool, changed:bool, quantity:float, delta:float, reason:string}
	 */
	public function setWarehouseQuantityWithoutTransaction(int $warehouse_id, int $product_id, int $variant_id, float $quantity, array $options = []): array {
		$warehouse_id = (int)$warehouse_id;
		$product_id = (int)$product_id;
		$variant_id = (int)$variant_id;

		// Configurable products carry no head-level stock: their variants do.
		if (!$variant_id && $this->isConfigurableProduct($product_id)) {
			return ['created' => false, 'changed' => false, 'quantity' => 0.0, 'delta' => 0.0, 'reason' => 'configurable_head'];
		}

		// Match the DECIMAL(15,4) column: 1.234567 is stored as 1.2346 and the
		// returned quantity must be the value that is actually stored.
		$target = round(max(0.0, $quantity), 4);

		// null/absent = "do not touch" (see the method contract).
		$unlimited = array_key_exists('unlimited', $options) && $options['unlimited'] !== null ? ((bool)$options['unlimited'] ? 1 : 0) : null;
		$lead_time = array_key_exists('lead_time', $options) && $options['lead_time'] !== null ? (int)$options['lead_time'] : null;

		// Existence is decided by a SELECT, not by ROW_COUNT/affected rows
		// after the INSERT: those cannot tell "created" from "already there".
		$existing = $this->db->query("SELECT `stock_id` FROM `" . DB_PREFIX . "warehouse_stock` WHERE `warehouse_id` = '" . (int)$warehouse_id . "' AND `product_id` = '" . (int)$product_id . "' AND `variant_id` = '" . (int)$variant_id . "'");

		$created = false;

		if (!$existing->num_rows) {
			if ($target <= 0 && $unlimited !== 1) {
				return ['created' => false, 'changed' => false, 'quantity' => 0.0, 'delta' => 0.0, 'reason' => ''];
			}

			// ON DUPLICATE KEY guards the INSERT/INSERT race: both writers end
			// up on the same row and serialize on the SELECT ... FOR UPDATE.
			$this->db->query("INSERT INTO `" . DB_PREFIX . "warehouse_stock` (`warehouse_id`, `product_id`, `variant_id`, `quantity`, `unlimited`, `lead_time`)
				VALUES ('" . (int)$warehouse_id . "', '" . (int)$product_id . "', '" . (int)$variant_id . "', '0', '0', '0')
				ON DUPLICATE KEY UPDATE `stock_id` = LAST_INSERT_ID(`stock_id`)");

			$created = true;
		}

		$lock = $this->db->query("SELECT `stock_id`, `quantity`, `unlimited`, `lead_time` FROM `" . DB_PREFIX . "warehouse_stock` WHERE `warehouse_id` = '" . (int)$warehouse_id . "' AND `product_id` = '" . (int)$product_id . "' AND `variant_id` = '" . (int)$variant_id . "' FOR UPDATE");

		$current = (float)$lock->row['quantity'];
		$stored_unlimited = (int)$lock->row['unlimited'];
		$stored_lead_time = (int)$lock->row['lead_time'];
		$delta = round($target - $current, 4);

		if (abs($delta) <= 0.0001) {
			// Sub-precision noise (and the -0.0 rounding can produce) is not a
			// stock movement; flags can still make this a real write.
			$delta = 0.0;
		}

		$changed = $delta !== 0.0
			|| ($unlimited !== null && $unlimited !== $stored_unlimited)
			|| ($lead_time !== null && $lead_time !== $stored_lead_time);

		if (!$changed) {
			return ['created' => $created, 'changed' => false, 'quantity' => $current, 'delta' => 0.0, 'reason' => ''];
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "warehouse_stock` SET `quantity` = '" . (float)$target . "', `unlimited` = '" . (int)($unlimited ?? $stored_unlimited) . "', `lead_time` = '" . (int)($lead_time ?? $stored_lead_time) . "' WHERE `stock_id` = '" . (int)$lock->row['stock_id'] . "'");

		if ($delta !== 0.0) {
			$this->journalMovement($warehouse_id, $product_id, $variant_id, $delta, 'adjustment', [
				'reference' => (string)($options['reference'] ?? ''),
				'comment'   => (string)($options['comment'] ?? ''),
				'user_id'   => (int)($options['user_id'] ?? 0),
			], $target);
		}

		return ['created' => $created, 'changed' => true, 'quantity' => $target, 'delta' => $delta, 'reason' => ''];
	}

	/**
	 * Apply a signed delta to a single warehouse stock row (clamped at 0),
	 * inside the calling transaction. The row is created on demand and locked
	 * FOR UPDATE so concurrent mutations serialize on it. Writes a movement
	 * journal entry for the actually-applied amount.
	 *
	 * @return array{applied: float, quantity: float} applied delta and resulting row quantity
	 */
	protected function applyStockDelta(int $warehouse_id, int $product_id, int $variant_id, float $delta, array $context, string $type = 'adjustment'): array {
		if (abs($delta) < 0.0001) {
			return ['applied' => 0.0, 'quantity' => $this->getRowQuantity($warehouse_id, $product_id, $variant_id)];
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "warehouse_stock` (`warehouse_id`, `product_id`, `variant_id`, `quantity`, `unlimited`, `lead_time`)
			VALUES ('" . (int)$warehouse_id . "', '" . (int)$product_id . "', '" . (int)$variant_id . "', '0', '0', '0')
			ON DUPLICATE KEY UPDATE `stock_id` = LAST_INSERT_ID(`stock_id`)");

		$lock = $this->db->query("SELECT `stock_id`, `quantity`, `unlimited` FROM `" . DB_PREFIX . "warehouse_stock` WHERE `warehouse_id` = '" . (int)$warehouse_id . "' AND `product_id` = '" . (int)$product_id . "' AND `variant_id` = '" . (int)$variant_id . "' FOR UPDATE");

		$new_qty = max(0.0, (float)$lock->row['quantity'] + $delta);
		$applied = $new_qty - (float)$lock->row['quantity'];

		if (abs($applied) < 0.0001) {
			return ['applied' => 0.0, 'quantity' => $new_qty];
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "warehouse_stock` SET `quantity` = '" . (float)$new_qty . "' WHERE `stock_id` = '" . (int)$lock->row['stock_id'] . "'");

		$this->journalMovement($warehouse_id, $product_id, $variant_id, $applied, $type, $context, $new_qty);

		return ['applied' => (float)$applied, 'quantity' => (float)$new_qty];
	}

	/**
	 * Does stock tracking apply to a catalog line? Mirrors the legacy
	 * `AND subtract = '1'` guards: variants carry their own flag, simple
	 * products use the head row's. Non-tracked lines (e.g. preorders with
	 * subtract off) must never hit the stock rows.
	 */
	public function tracksStock(int $product_id, int $variant_id = 0): bool {
		if ($variant_id > 0) {
			$query = $this->db->query("SELECT `subtract` FROM `" . DB_PREFIX . "product_variant` WHERE `variant_id` = '" . (int)$variant_id . "' AND `product_id` = '" . (int)$product_id . "'");

			return $query->num_rows > 0 && (int)$query->row['subtract'] === 1;
		}

		$query = $this->db->query("SELECT `subtract` FROM `" . DB_PREFIX . "product` WHERE `product_id` = '" . (int)$product_id . "'");

		return $query->num_rows > 0 && (int)$query->row['subtract'] === 1;
	}

	/**
	 * Does the catalog row behind a stock position still exist?
	 *
	 * A deleted product (or variant) must never get a stock row re-created by a
	 * late movement: `fk_ws_product` rejects such an INSERT at the SQL level, so
	 * the warehouse writers that `tracksStock()` does not already guard ask here
	 * first and answer "no" instead of throwing. Unlike `tracksStock()` this says
	 * nothing about `subtract`, so a non-tracked (preorder) line can still be
	 * moved between warehouses.
	 */
	public function exists(int $product_id, int $variant_id = 0): bool {
		if ($product_id <= 0) {
			return false;
		}

		if ($variant_id > 0) {
			return (bool)$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "product_variant` WHERE `variant_id` = '" . (int)$variant_id . "' AND `product_id` = '" . (int)$product_id . "'")->num_rows;
		}

		return (bool)$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "product` WHERE `product_id` = '" . (int)$product_id . "'")->num_rows;
	}

	/**
	 * Quantity of a single warehouse stock row (0 when missing).
	 */
	protected function getRowQuantity(int $warehouse_id, int $product_id, int $variant_id): float {
		$query = $this->db->query("SELECT `quantity` FROM `" . DB_PREFIX . "warehouse_stock` WHERE `warehouse_id` = '" . (int)$warehouse_id . "' AND `product_id` = '" . (int)$product_id . "' AND `variant_id` = '" . (int)$variant_id . "'");

		return $query->num_rows ? (float)$query->row['quantity'] : 0.0;
	}

	/**
	 * Atomic batch of stock adjustments in a single transaction.
	 *
	 * Every line goes through applyStockDelta() — the same locked write path as
	 * adjustStock() — so the movement journal ('adjustment') and the denormalised
	 * product/variant caches stay consistent. Unlike adjustStock(), which clamps a
	 * negative delta at 0, a shortfall rolls the whole batch back: an external
	 * system must never believe a delta was applied when the stock could not cover
	 * it. Nothing is committed unless every line applies exactly as requested.
	 *
	 * Lines: [['warehouse_id' => int, 'product_id' => int, 'variant_id' => int,
	 *          'delta' => float, 'reference' => string, 'comment' => string], …]
	 *
	 * @param array $context movement context shared by the batch (reference/comment/user_id)
	 * @return array{ok: bool, lines: array, short: array} per-line results; 'short'
	 *               holds the lines whose delta could not be applied in full
	 */
	public function adjustStockBatch(array $lines, array $context = []): array {
		$results = [];
		$short = [];

		$this->db->query("START TRANSACTION");

		try {
			$product_ids = [];

			foreach (array_values($lines) as $index => $line) {
				$warehouse_id = (int)($line['warehouse_id'] ?? 0);
				$product_id = (int)($line['product_id'] ?? 0);
				$variant_id = (int)($line['variant_id'] ?? 0);
				$delta = (float)($line['delta'] ?? 0);

				$line_context = array_merge($context, [
					'reference' => (string)($line['reference'] ?? ($context['reference'] ?? '')),
					'comment'   => (string)($line['comment'] ?? ($context['comment'] ?? '')),
				]);

				$applied = $this->applyStockDelta($warehouse_id, $product_id, $variant_id, $delta, $line_context, 'adjustment');

				$results[$index] = [
					'warehouse_id'    => $warehouse_id,
					'product_id'      => $product_id,
					'variant_id'      => $variant_id,
					'requested_delta' => $delta,
					'applied'         => (float)$applied['applied'],
					'quantity'        => (float)$applied['quantity'],
				];

				if (abs($applied['applied'] - $delta) > 0.0001) {
					$short[$index] = $results[$index];
				}

				$product_ids[$product_id] = true;
			}

			if ($short) {
				$this->db->query("ROLLBACK");

				return ['ok' => false, 'lines' => array_values($results), 'short' => $short];
			}

			foreach (array_keys($product_ids) as $product_id) {
				$this->recomputeTotals((int)$product_id);
			}

			$this->db->query("COMMIT");
		} catch (\Throwable $e) {
			$this->db->query("ROLLBACK");

			throw $e;
		}

		return ['ok' => true, 'lines' => array_values($results), 'short' => []];
	}

	/**
	 * Move stock between warehouses atomically (transfer completion / manual
	 * order-line move). Writes transfer_out/transfer_in movements and, when a
	 * transfer exists, marks its items fulfilled.
	 *
	 * Single transaction with direct applyStockDelta calls — never via
	 * adjustStock() to avoid nested START TRANSACTION (which implicitly
	 * commits the outer one in MySQL). Recompute is done once per product
	 * after both deltas.
	 */
	public function moveStock(int $from_warehouse_id, int $to_warehouse_id, int $product_id, int $variant_id, float $quantity, array $context = []): bool {
		if ($from_warehouse_id === $to_warehouse_id || $quantity <= 0) {
			return false;
		}

		if (!$variant_id && $this->isConfigurableProduct($product_id)) {
			return false;
		}

		// Nothing to move: the product/variant was deleted after the movement was
		// scheduled (in-flight transfer, order line reassignment).
		if (!$this->exists($product_id, $variant_id)) {
			return false;
		}

		$this->db->query("START TRANSACTION");

		try {
			$this->applyStockDelta($from_warehouse_id, $product_id, $variant_id, -$quantity, $context, 'transfer_out');
			$this->applyStockDelta($to_warehouse_id, $product_id, $variant_id, $quantity, $context, 'transfer_in');
			$this->recomputeTotals($product_id);

			$this->db->query("COMMIT");
		} catch (\Throwable $e) {
			$this->db->query("ROLLBACK");

			throw $e;
		}

		return true;
	}

	/**
	 * Recompute the denormalised product/variant quantity cache from the stock
	 * source of truth. Drift detection lives in auditAll() and the admin stock
	 * screen "Recalculate"; this method only rewrites the caches and never
	 * writes movement rows.
	 */
	public function recomputeTotals(int $product_id): void {
		$product_id = (int)$product_id;
		$sentinel = (int)(string)self::UNLIMITED;
		$is_configurable = $this->isConfigurableProduct($product_id);

		// Cache invalidation stamp: when the recompute actually changes cached
		// values, oc_product.date_modified is bumped so the Redis product cache
		// (getProduct()/getProductsByIds(), keyed on the date_modified stamp)
		// rotates for every warehouse write path — orders, stock matrix edits,
		// transfers, supplier orders. Catalog-side paths already touch via
		// ProductConfigurable::touchProduct().
		$before = $this->getCachedQuantities($product_id);

		// Sum per variant across warehouses (join for variant status).
		$variant_rows = $this->db->query("SELECT ws.`variant_id`, MIN(ws.`unlimited`) AS has_unlimited, SUM(ws.`quantity`) AS total, MAX(pv.`status`) AS variant_status FROM `" . DB_PREFIX . "warehouse_stock` ws LEFT JOIN `" . DB_PREFIX . "product_variant` pv ON (pv.`variant_id` = ws.`variant_id`) WHERE ws.`product_id` = '" . (int)$product_id . "' GROUP BY ws.`variant_id`");

		$variant_totals = [];

		foreach ($variant_rows->rows as $row) {
			$vid = (int)$row['variant_id'];

			$variant_totals[$vid] = [
				'unlimited' => (bool)$row['has_unlimited'],
				'total' => (float)$row['total'],
				'active' => $vid === 0 || (int)$row['variant_status'] === 1,
			];
		}

		if ($is_configurable) {
			// Configurable products carry no head-level stock: the admin card
			// displays SUM(active variants), so the cache must match exactly.
			unset($variant_totals[0]);

			$product_qty = 0;
			$any_unlimited_active = false;

			foreach ($variant_totals as $info) {
				if (!$info['active']) {
					continue;
				}

				if ($info['unlimited']) {
					$any_unlimited_active = true;
					break;
				}

				$product_qty += (int)round($info['total']);
			}

			if ($any_unlimited_active) {
				$product_qty = $sentinel;
			}

			$this->db->query("UPDATE `" . DB_PREFIX . "product` SET `quantity` = '" . $product_qty . "' WHERE `product_id` = '" . (int)$product_id . "'");
		} elseif (isset($variant_totals[0])) {
			// Simple (variant_id=0) total feeds oc_product.quantity.
			$product_qty = $sentinel;

			if (!$variant_totals[0]['unlimited']) {
				$product_qty = (int)round($variant_totals[0]['total']);

				foreach ($variant_totals as $vid => $info) {
					if ($vid === 0 || $info['unlimited']) {
						continue;
					}

					$product_qty += (int)round($info['total']);
				}
			}

			$this->db->query("UPDATE `" . DB_PREFIX . "product` SET `quantity` = '" . (int)$product_qty . "' WHERE `product_id` = '" . (int)$product_id . "'");
		}

		foreach ($variant_totals as $vid => $info) {
			if ($vid === 0) {
				continue;
			}

			$this->db->query("UPDATE `" . DB_PREFIX . "product_variant` SET `quantity` = '" . (float)$info['total'] . "' WHERE `variant_id` = '" . (int)$vid . "'");
		}

		$after = $this->getCachedQuantities($product_id);

		foreach ($after as $vid => $qty) {
			if (!isset($before[$vid]) || abs((float)$before[$vid] - (float)$qty) > 0.0001) {
				$this->db->query("UPDATE `" . DB_PREFIX . "product` SET `date_modified` = NOW() WHERE `product_id` = '" . $product_id . "'");

				break;
			}
		}

		// This is the one writer of `oc_product.quantity` / `oc_product_variant.
		// quantity` that does not go through ProductConfigurable, so drop its
		// request memo by hand: an order placed and a stock figure rendered in
		// the same request must not disagree.
		if (class_exists('ProductConfigurable', false)) {
			\ProductConfigurable::flushRequestMemo();
		}
	}

	/**
	 * Whether the product is configurable (its variants sell, not the head row).
	 */
	public function isConfigurableProduct(int $product_id): bool {
		$query = $this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "product_configurable` WHERE `product_id` = '" . (int)$product_id . "' AND `is_configurable` = '1'");

		return $query->num_rows > 0;
	}

	/**
	 * Write a stock movement journal row and publish stock.changed.
	 *
	 * This is the single choke point for stock events: every library path
	 * (adjustStock*, setTotalQuantity, moveStock, order transitions, returns,
	 * transfers, audit backfills) and the admin stock matrix call it. It must
	 * run inside the caller's transaction; the outbox row is then committed
	 * (or rolled back) together with the stock change.
	 *
	 * @return int movement_id (0 when the insert failed)
	 */
	public function journalMovement(int $warehouse_id, int $product_id, int $variant_id, float $delta, string $type, array $context = [], ?float $quantity_after = null): int {
		$movement_id = $this->recordMovement($warehouse_id, $product_id, $variant_id, $delta, $type, $context);

		if ($movement_id <= 0 || abs($delta) < 0.0001) {
			return $movement_id;
		}

		if ($quantity_after === null) {
			$quantity_after = $this->getRowQuantity($warehouse_id, $product_id, $variant_id);
		}

		$dispatcher = new \Dockercart\Webhook\Dispatcher($this->registry);
		$dispatcher->emit('stock.changed', [
			'warehouse_id' => $warehouse_id,
			'product_id'   => $product_id,
			'variant_id'   => $variant_id,
			'delta'        => round($delta, 4),
			'quantity'     => round((float)$quantity_after, 4),
			'type'         => $type,
			'reference'    => (string)($context['reference'] ?? ''),
			'order_id'     => (int)($context['order_id'] ?? 0),
			'transfer_id'  => (int)($context['transfer_id'] ?? 0),
			'movement_id'  => $movement_id,
			'version'      => $movement_id,
		]);

		return $movement_id;
	}

	/**
	 * Write a stock movement journal row.
	 *
	 * @return int movement_id
	 */
	protected function recordMovement(int $warehouse_id, int $product_id, int $variant_id, float $delta, string $type, array $context): int {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "warehouse_stock_movement` SET
			`warehouse_id` = '" . (int)$warehouse_id . "',
			`product_id` = '" . (int)$product_id . "',
			`variant_id` = '" . (int)$variant_id . "',
			`type` = '" . $this->db->escape($type) . "',
			`quantity` = '" . (float)$delta . "',
			`reference` = '" . $this->db->escape((string)($context['reference'] ?? '')) . "',
			`order_id` = '" . (int)($context['order_id'] ?? 0) . "',
			`transfer_id` = '" . (int)($context['transfer_id'] ?? 0) . "',
			`user_id` = '" . (int)($context['user_id'] ?? 0) . "',
			`comment` = '" . $this->db->escape((string)($context['comment'] ?? '')) . "',
			`date_added` = NOW()");

		return (int)$this->db->getLastId();
	}

	/**
	 * Daily audit: recompute every product cache and report how many cached
	 * values drifted from the warehouse source of truth. Drift is healed by
	 * the recompute; legacy products that still carry quantity only in the
	 * cache (no warehouse rows) are backfilled first so the audit does not
	 * zero legitimate stock. Backfill rows are journaled as 'audit-backfill'.
	 * The same check on demand: admin stock screen "Recalculate"
	 * (ModelWarehouseStock::recalculate()).
	 *
	 * @return array{checked:int, drifted:int, backfilled:int}
	 */
	public function auditAll(): array {
		$backfilled = $this->backfillMissingRowsForAudit();
		$products = $this->db->query("SELECT DISTINCT `product_id` FROM `" . DB_PREFIX . "warehouse_stock`");

		$checked = 0;
		$drifted = 0;

		foreach ($products->rows as $row) {
			$product_id = (int)$row['product_id'];

			$before = $this->getCachedQuantities($product_id);

			$this->recomputeTotals($product_id);

			$after = $this->getCachedQuantities($product_id);

			foreach ($after as $vid => $qty) {
				if (!isset($before[$vid]) || abs((float)$before[$vid] - (float)$qty) > 0.0001) {
					$drifted++;
				}
			}

			$checked++;
		}

		return ['checked' => $checked, 'drifted' => $drifted, 'backfilled' => $backfilled];
	}

	/**
	 * Backfill cache-only legacy stock as default-warehouse rows for audit.
	 * Mirrors ModelWarehouseStock::backfillMissingRows() but runs from the
	 * library context (no admin user).
	 *
	 * @return int number of rows created
	 */
	protected function backfillMissingRowsForAudit(): int {
		$default_warehouse_id = $this->getDefaultWarehouseId();
		$backfilled = 0;

		$this->db->query("START TRANSACTION");

		try {
			$products = $this->db->query("SELECT p.`product_id`, p.`quantity` FROM `" . DB_PREFIX . "product` p
				WHERE p.`subtract` = '1' AND p.`quantity` > 0
				AND NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "product_configurable` pc WHERE pc.`product_id` = p.`product_id` AND pc.`is_configurable` = '1')
				AND NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "warehouse_stock` ws WHERE ws.`product_id` = p.`product_id`)");

			foreach ($products->rows as $row) {
				$product_id = (int)$row['product_id'];
				$this->db->query("INSERT INTO `" . DB_PREFIX . "warehouse_stock` SET `warehouse_id` = '" . (int)$default_warehouse_id . "', `product_id` = '" . $product_id . "', `variant_id` = '0', `quantity` = '" . (float)$row['quantity'] . "', `unlimited` = '0', `lead_time` = '0'");
				$this->journalMovement($default_warehouse_id, $product_id, 0, (float)$row['quantity'], 'adjustment', ['reference' => 'audit-backfill', 'user_id' => 0], (float)$row['quantity']);
				$backfilled++;
			}

			$variants = $this->db->query("SELECT pv.`product_id`, pv.`variant_id`, pv.`quantity` FROM `" . DB_PREFIX . "product_variant` pv
				INNER JOIN `" . DB_PREFIX . "product_configurable` pc ON (pc.`product_id` = pv.`product_id` AND pc.`is_configurable` = '1')
				WHERE pv.`status` = '1' AND pv.`subtract` = '1' AND pv.`quantity` > 0
				AND NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "warehouse_stock` ws WHERE ws.`product_id` = pv.`product_id` AND ws.`variant_id` = pv.`variant_id`)");

			foreach ($variants->rows as $row) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "warehouse_stock` SET `warehouse_id` = '" . (int)$default_warehouse_id . "', `product_id` = '" . (int)$row['product_id'] . "', `variant_id` = '" . (int)$row['variant_id'] . "', `quantity` = '" . (float)$row['quantity'] . "', `unlimited` = '0', `lead_time` = '0'");
				$this->journalMovement($default_warehouse_id, (int)$row['product_id'], (int)$row['variant_id'], (float)$row['quantity'], 'adjustment', ['reference' => 'audit-backfill', 'user_id' => 0], (float)$row['quantity']);
				$backfilled++;
			}

			$this->db->query("COMMIT");

			return $backfilled;
		} catch (\Throwable $e) {
			$this->db->query("ROLLBACK");

			throw $e;
		}
	}

	/**
	 * Cached product/variant quantities keyed by variant id (0 = head row).
	 *
	 * @return array<int, float>
	 */
	protected function getCachedQuantities(int $product_id): array {
		$query = $this->db->query("SELECT p.`quantity` AS product_qty, pv.`variant_id`, pv.`quantity` AS variant_qty FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "product_variant` pv ON (pv.product_id = p.product_id) WHERE p.`product_id` = '" . (int)$product_id . "'");

		$map = [];

		foreach ($query->rows as $row) {
			if ((int)$row['variant_id']) {
				$map[(int)$row['variant_id']] = (float)$row['variant_qty'];
			} else {
				$map[0] = (float)$row['product_qty'];
			}
		}

		return $map;
	}
}