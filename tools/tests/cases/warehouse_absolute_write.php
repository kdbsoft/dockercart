<?php
/**
 * Absolute per-warehouse writes: one core writer for every "warehouse W must
 * hold N" caller (admin stock matrix, CSV import, excel/YML imports).
 *
 * Before this API each caller carried its own locked writer: the admin matrix
 * (setCell), its CSV import (applyCellUpdates) and the fork's import modules
 * all repeated the same INSERT/SELECT … FOR UPDATE/UPDATE/journal sequence,
 * with drifting semantics (variants, unlimited/lead_time, stock_id vs the
 * (warehouse, product, variant) key).
 *
 * These tests run the library against FakeDb (no MariaDB): they pin the
 * absolute semantics, idempotency, the null-flag rule and the transaction
 * split, plus the anti-duplication anchors for the admin model.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

require_once DIR_SYSTEM . 'library/dockercart_warehouse.php';

/**
 * Warehouse double: journal and cache recompute are recorded, not executed
 * (the real journal would emit stock.changed into the webhook outbox).
 */
final class AbsoluteWarehouseFixture extends \DockercartWarehouse {
	/** @var array<int, array<string, mixed>> */
	public array $movements = [];

	/** @var array<int, int> */
	public array $recomputed = [];

	public function journalMovement(int $warehouse_id, int $product_id, int $variant_id, float $delta, string $type, array $context = [], ?float $quantity_after = null): int {
		$this->movements[] = [
			'warehouse_id'   => $warehouse_id,
			'product_id'     => $product_id,
			'variant_id'     => $variant_id,
			'delta'          => $delta,
			'type'           => $type,
			'context'        => $context,
			'quantity_after' => $quantity_after,
		];

		return count($this->movements);
	}

	public function recomputeTotals(int $product_id): void {
		$this->recomputed[] = $product_id;
	}
}

/**
 * @param array<string, mixed> $existing_row answer for the pre-INSERT SELECT (empty = missing)
 * @param array<string, mixed> $locked_row answer for the SELECT … FOR UPDATE
 */
function absolute_write_fixture(FakeDb $db, bool $configurable = false, array $existing_row = [], array $locked_row = []): AbsoluteWarehouseFixture {
	$db->pushResult($configurable ? [['product_id' => 42]] : []);
	$db->pushResult($existing_row ? [$existing_row] : []);
	$db->pushResult($locked_row ? [$locked_row] : []);

	$registry = new \Registry();
	$registry->set('db', $db);

	return new AbsoluteWarehouseFixture($registry);
}

/**
 * @return array<int, string> statements that write the stock table
 */
function absolute_write_updates(FakeDb $db): array {
	$updates = [];

	foreach ($db->queries as $sql) {
		if (preg_match('/^\s*UPDATE\s+`oc_warehouse_stock`/i', $sql)) {
			$updates[] = $sql;
		}
	}

	return $updates;
}

/**
 * @return array<int, string> statements that create a stock row
 */
function absolute_write_inserts(FakeDb $db): array {
	$inserts = [];

	foreach ($db->queries as $sql) {
		if (preg_match('/^\s*INSERT\s+INTO\s+`oc_warehouse_stock`/i', $sql)) {
			$inserts[] = $sql;
		}
	}

	return $inserts;
}

/**
 * Source of one method body (brace walk), or '' when it is missing.
 */
function absolute_write_method_body(string $file, string $method): string {
	$source = repo_file($file);
	$position = strpos($source, 'function ' . $method . '(');

	if ($position === false) {
		return '';
	}

	$start = strpos($source, '{', $position);

	if ($start === false) {
		return '';
	}

	$depth = 0;
	$length = strlen($source);

	for ($i = $start; $i < $length; $i++) {
		if ($source[$i] === '{') {
			$depth++;
		} elseif ($source[$i] === '}') {
			$depth--;

			if ($depth === 0) {
				return substr($source, $start, $i - $start + 1);
			}
		}
	}

	return '';
}

return [
	'absolute: the library exposes the transactional pair and keeps deltas protected' => static function (): void {
		$source = repo_file('upload/system/library/dockercart_warehouse.php');

		Assert::contains('public function setWarehouseQuantity(int $warehouse_id, int $product_id, int $variant_id, float $quantity, array $options = []): array', $source);
		Assert::contains('public function setWarehouseQuantityWithoutTransaction(int $warehouse_id, int $product_id, int $variant_id, float $quantity, array $options = []): array', $source);
		Assert::contains("reason' => 'configurable_head'", $source);

		// Only the absolute writer is public: the delta primitive stays protected.
		Assert::contains('protected function applyStockDelta(', $source);
		Assert::true(!preg_match('/public function applyStockDelta\(/', $source), 'applyStockDelta() must stay protected');
	},

	'absolute: writes the target and journals the delta with the caller context' => static function (): void {
		$db = new FakeDb();
		$warehouse = absolute_write_fixture($db, false, ['stock_id' => 5], ['stock_id' => 5, 'quantity' => 10, 'unlimited' => 0, 'lead_time' => 0]);

		$result = $warehouse->setWarehouseQuantityWithoutTransaction(3, 42, 0, 7, [
			'reference' => 'excel-import:9',
			'comment'   => 'row 9',
			'user_id'   => 4,
		]);

		Assert::same([
			'created'  => false,
			'changed'  => true,
			'quantity' => 7.0,
			'delta'    => -3.0,
			'reason'   => '',
		], $result);

		Assert::count(1, $warehouse->movements);
		Assert::same(-3.0, $warehouse->movements[0]['delta']);
		Assert::same('adjustment', $warehouse->movements[0]['type']);
		Assert::same('excel-import:9', $warehouse->movements[0]['context']['reference']);
		Assert::same('row 9', $warehouse->movements[0]['context']['comment']);
		Assert::same(4, $warehouse->movements[0]['context']['user_id']);
		Assert::same(7.0, $warehouse->movements[0]['quantity_after']);

		Assert::count(1, absolute_write_updates($db));
		Assert::contains("`quantity` = '7'", absolute_write_updates($db)[0]);
		Assert::false($db->hasTransactionStatement(), 'the non-transaction variant must not open a transaction');
		Assert::same([], $warehouse->recomputed, 'the non-transaction variant leaves recomputeTotals() to the batch caller');
	},

	'absolute: repeating the same quantity and flags writes nothing' => static function (): void {
		$db = new FakeDb();
		$warehouse = absolute_write_fixture($db, false, ['stock_id' => 5], ['stock_id' => 5, 'quantity' => 7, 'unlimited' => 1, 'lead_time' => 2]);

		$result = $warehouse->setWarehouseQuantityWithoutTransaction(3, 42, 0, 7, [
			'unlimited' => true,
			'lead_time' => 2,
			'reference' => 'yml-import:12',
		]);

		Assert::same(['created' => false, 'changed' => false, 'quantity' => 7.0, 'delta' => 0.0, 'reason' => ''], $result);
		Assert::count(0, $warehouse->movements, 'a round-trip must not journal a movement');
		Assert::count(0, absolute_write_updates($db), 'a round-trip must not UPDATE the row');
	},

	'absolute: a missing zero row without unlimited is not created' => static function (): void {
		$db = new FakeDb();
		$warehouse = absolute_write_fixture($db);

		$result = $warehouse->setWarehouseQuantityWithoutTransaction(3, 42, 0, 0);

		Assert::same(['created' => false, 'changed' => false, 'quantity' => 0.0, 'delta' => 0.0, 'reason' => ''], $result);
		Assert::count(0, absolute_write_inserts($db), 'zero stock without a dropship flag needs no row');
		Assert::count(0, $warehouse->movements);

		// The FOR UPDATE lock only follows a row that exists (or was created).
		foreach ($db->queries as $sql) {
			Assert::notContains('FOR UPDATE', $sql);
		}
	},

	'absolute: unlimited=true materialises a missing zero row without a movement' => static function (): void {
		$db = new FakeDb();
		$warehouse = absolute_write_fixture($db, false, [], ['stock_id' => 9, 'quantity' => 0, 'unlimited' => 0, 'lead_time' => 0]);

		$result = $warehouse->setWarehouseQuantityWithoutTransaction(3, 42, 0, 0, ['unlimited' => true]);

		Assert::true($result['created'], 'the dropship flag is worth a row of its own');
		Assert::true($result['changed']);
		Assert::same(0.0, $result['delta']);
		Assert::count(1, absolute_write_inserts($db));
		Assert::count(0, $warehouse->movements, 'no quantity moved, so no journal row');
		Assert::contains("`unlimited` = '1'", absolute_write_updates($db)[0]);
	},

	'absolute: null or absent flags keep the stored unlimited/lead_time' => static function (): void {
		$db = new FakeDb();
		$warehouse = absolute_write_fixture($db, false, ['stock_id' => 5], ['stock_id' => 5, 'quantity' => 4, 'unlimited' => 1, 'lead_time' => 3]);

		$result = $warehouse->setWarehouseQuantityWithoutTransaction(3, 42, 0, 6, [
			'unlimited' => null,
			'lead_time' => null,
		]);

		Assert::true($result['changed']);
		$update = absolute_write_updates($db)[0];
		Assert::contains("`unlimited` = '1'", $update, 'an absent flag column must not clear the dropship row');
		Assert::contains("`lead_time` = '3'", $update);
	},

	'absolute: negative input is clamped to zero' => static function (): void {
		$db = new FakeDb();
		$warehouse = absolute_write_fixture($db, false, ['stock_id' => 5], ['stock_id' => 5, 'quantity' => 3, 'unlimited' => 0, 'lead_time' => 0]);

		$result = $warehouse->setWarehouseQuantityWithoutTransaction(3, 42, 0, -5);

		Assert::same(0.0, $result['quantity']);
		Assert::same(-3.0, $result['delta']);
		Assert::contains("`quantity` = '0'", absolute_write_updates($db)[0]);
	},

	'absolute: variants bypass the configurable-head guard and are written' => static function (): void {
		$db = new FakeDb();
		$db->pushResult([['stock_id' => 77]]);
		$db->pushResult([['stock_id' => 77, 'quantity' => 2, 'unlimited' => 0, 'lead_time' => 0]]);

		$registry = new \Registry();
		$registry->set('db', $db);
		$warehouse = new AbsoluteWarehouseFixture($registry);

		$result = $warehouse->setWarehouseQuantityWithoutTransaction(3, 42, 12, 5, ['reference' => 'excel-import:21']);

		Assert::true($result['changed']);
		Assert::same(12, $warehouse->movements[0]['variant_id']);

		foreach ($db->queries as $sql) {
			Assert::notContains('product_configurable', $sql, 'a variant line must not pay for the configurable lookup');
		}
	},

	'absolute: a configurable head is refused without throwing or writing' => static function (): void {
		$db = new FakeDb();
		$db->pushResult([['product_id' => 42]]);

		$registry = new \Registry();
		$registry->set('db', $db);
		$warehouse = new AbsoluteWarehouseFixture($registry);

		$result = $warehouse->setWarehouseQuantityWithoutTransaction(3, 42, 0, 5);

		Assert::same('configurable_head', $result['reason']);
		Assert::false($result['changed']);
		Assert::false($result['created']);
		Assert::count(0, $warehouse->movements);
		Assert::count(0, absolute_write_updates($db));
		Assert::count(0, absolute_write_inserts($db));
	},

	'absolute: the transactional wrapper commits and recomputes once' => static function (): void {
		$db = new FakeDb();
		$warehouse = absolute_write_fixture($db, false, ['stock_id' => 5], ['stock_id' => 5, 'quantity' => 10, 'unlimited' => 0, 'lead_time' => 0]);

		$result = $warehouse->setWarehouseQuantity(3, 42, 0, 12, ['reference' => 'admin-cell']);

		Assert::true($result['changed']);
		Assert::same([42], $warehouse->recomputed, 'the single-item wrapper recomputes the product cache');
		Assert::true($db->hasTransactionStatement());
		Assert::contains('START TRANSACTION', implode("\n", $db->queries));
		Assert::contains('COMMIT', implode("\n", $db->queries));
	},

	'absolute: a no-op inside the wrapper does not recompute' => static function (): void {
		$db = new FakeDb();
		$warehouse = absolute_write_fixture($db, false, ['stock_id' => 5], ['stock_id' => 5, 'quantity' => 10, 'unlimited' => 0, 'lead_time' => 0]);

		$result = $warehouse->setWarehouseQuantity(3, 42, 0, 10);

		Assert::false($result['changed']);
		Assert::same([], $warehouse->recomputed, 'an unchanged row leaves the cache alone');
		Assert::true($db->hasTransactionStatement(), 'the wrapper still owns its transaction boundary');
	},

	'absolute: a database failure inside the wrapper rolls back' => static function (): void {
		$db = new FakeDb();
		$warehouse = absolute_write_fixture($db, false, ['stock_id' => 5], ['stock_id' => 5, 'quantity' => 10, 'unlimited' => 0, 'lead_time' => 0]);
		$db->failOn('UPDATE `oc_warehouse_stock`');

		Assert::throws(\Exception::class, static function () use ($warehouse): void {
			$warehouse->setWarehouseQuantity(3, 42, 0, 12);
		});

		Assert::contains('ROLLBACK', implode("\n", $db->queries), 'a failed absolute write must not leave a half-applied transaction');
	},

	'admin matrix: setCell and CSV import delegate to the core absolute writer' => static function (): void {
		$file = 'upload/admin/model/warehouse/stock.php';

		$cell = absolute_write_method_body($file, 'setCell');
		Assert::true($cell !== '', 'setCell() not found');
		Assert::contains('setWarehouseQuantity(', $cell);
		Assert::contains("'reference' => 'admin-cell'", $cell, 'the movement reference must not change');
		Assert::notContains('UPDATE `', $cell, 'setCell must not write stock rows itself');
		Assert::notContains('FOR UPDATE', $cell);
		Assert::notContains('journalMovement(', $cell);

		$csv = absolute_write_method_body($file, 'applyCellUpdates');
		Assert::true($csv !== '', 'applyCellUpdates() not found');
		Assert::contains('setWarehouseQuantityWithoutTransaction(', $csv, 'the batch caller must not nest transactions');
		Assert::contains("'reference' => 'admin-csv'", $csv, 'the movement reference must not change');
		Assert::contains('recomputeTotals(', $csv, 'the batch recomputes once per product');
		Assert::notContains('UPDATE `', $csv, 'the CSV import must not write stock rows itself');
		Assert::notContains('journalMovement(', $csv, 'journaling belongs to the library');
		Assert::contains('START TRANSACTION', $csv, 'the batch keeps one outer transaction');
		Assert::contains('COMMIT', $csv);
	},

	'no direct warehouse_stock quantity writes outside the library' => static function (): void {
		// Row creation is allowed where a position is materialised without a
		// quantity change: the library itself, a reservation's ensure-row and
		// the admin ensure/backfill seeders. Quantity UPDATEs are library-only.
		$allow_update = ['upload/system/library/dockercart_warehouse.php'];
		$allow_insert = [
			'upload/system/library/dockercart_warehouse.php',
			'upload/system/library/dockercart_stock_reservation.php',
			'upload/admin/model/warehouse/stock.php',
		];

		$offenders = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(UPLOAD_DIR, \FilesystemIterator::SKIP_DOTS));

		foreach ($files as $file) {
			if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
				continue;
			}

			$relative = ltrim(str_replace(REPO_ROOT, '', $file->getPathname()), '/');
			$source = (string)file_get_contents($file->getPathname());

			// Only real SQL literals: `UPDATE " . DB_PREFIX . "warehouse_stock`.
			preg_match_all('/\b(UPDATE|INSERT\s+INTO)\s+`"\s*\.\s*DB_PREFIX\s*\.\s*"warehouse_stock`/i', $source, $matches, PREG_SET_ORDER);

			foreach ($matches as $match) {
				$write = stripos($match[1], 'UPDATE') === 0 ? 'update' : 'insert';
				$allowed = $write === 'update' ? $allow_update : $allow_insert;

				if (!in_array($relative, $allowed, true)) {
					$offenders[] = $relative . ' :: ' . $match[0];
				}
			}
		}

		Assert::same([], $offenders, 'every stock write must go through DockercartWarehouse');
	},
];
