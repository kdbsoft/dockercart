<?php
/**
 * Warehouse stock must not outlive its product.
 *
 * `oc_warehouse_stock` is the source of truth behind the denormalised
 * `oc_product.quantity` cache, so a row pointing at a product that no longer
 * exists is not harmless: the stock matrix lists it with a blank name, editing
 * that cell journals a movement and publishes a `stock.changed` webhook for a
 * product nobody can fetch, and the warehouse card counts it. The "Recalculate"
 * button does not help - it only recomputes caches and backfills, it never
 * deletes.
 *
 * These are static checks (the delete path needs a full checkout/admin stack):
 * they pin the two deletion layers and the one thing that must NOT be deleted.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * Returns the source of a method body, or '' when the method is missing.
 */
function warehouse_cleanup_method_body(string $file, string $method): string {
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

/**
 * The FK migration that guards the tables (glob keeps the date out of the test).
 */
function warehouse_cleanup_migration(): string {
	$files = glob(REPO_ROOT . '/docker/mysql/migrations/*_warehouse_stock_product_fk.sql') ?: [];

	Assert::count(1, $files, 'exactly one *_warehouse_stock_product_fk.sql migration must exist');

	return (string)file_get_contents($files[0]);
}

return [
	'stock: deleting a product purges its warehouse stock and holds' => static function (): void {
		$body = warehouse_cleanup_method_body('upload/admin/model/catalog/product.php', 'deleteProduct');

		Assert::true($body !== '', 'deleteProduct() not found');
		Assert::contains('warehouse_stock WHERE product_id', $body, 'the stock rows must be deleted with the product');
		Assert::contains('stock_reservation WHERE product_id', $body, 'holds on a deleted product can never be released');
	},

	'stock: the purge covers the head row too (no variant_id condition)' => static function (): void {
		$body = warehouse_cleanup_method_body('upload/admin/model/catalog/product.php', 'deleteProduct');

		// deleteAllVariants() only removes variant_id > 0 rows; the product-level
		// DELETE must not repeat that mistake for the variant_id = 0 head row.
		$statements = [];

		foreach (preg_split('/\R/', $body) ?: [] as $line) {
			$code = trim((string) preg_replace('#//.*$#', '', $line));

			if (strpos($code, 'warehouse_stock') !== false || strpos($code, 'stock_reservation') !== false) {
				$statements[] = $code;
			}
		}

		Assert::count(2, $statements, 'both deletes must be plain product-level statements');

		foreach ($statements as $statement) {
			Assert::notContains('variant_id', $statement, 'the product delete must not be limited to variant rows');
		}
	},

	'stock: the movement journal survives a product delete' => static function (): void {
		$body = warehouse_cleanup_method_body('upload/admin/model/catalog/product.php', 'deleteProduct');

		Assert::notContains('warehouse_stock_movement', $body, 'the journal is history - a delete must not rewrite it');

		// Repo-wide: nothing may delete journal rows (same rule as oc_order_product).
		$offenders = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(UPLOAD_DIR, \FilesystemIterator::SKIP_DOTS));

		foreach ($files as $file) {
			if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
				continue;
			}

			$source = (string)file_get_contents($file->getPathname());

			if (preg_match('/DELETE\s+[^;]*warehouse_stock_movement/i', $source)) {
				$offenders[] = $file->getPathname();
			}
		}

		Assert::count(0, $offenders, 'the stock journal is append-only: ' . implode(', ', $offenders));
	},

	'stock: both admin and API deletes go through the same model method' => static function (): void {
		Assert::contains('deleteProduct(', repo_file('upload/admin/controller/catalog/product.php'), 'the admin controller must not delete rows itself');
		Assert::contains('$this->model_catalog_product->deleteProduct(', repo_file('upload/admin/controller/api/catalog/products.php'), 'the API delete must reuse the model');
	},

	'stock: a late movement cannot re-create the row of a deleted position' => static function (): void {
		$library = 'upload/system/library/dockercart_warehouse.php';

		// fk_ws_product turns such an INSERT into a DB error; the writers answer
		// "no" first so a stale admin action is a message, not a 500.
		Assert::contains('!$this->exists($product_id, $variant_id)', warehouse_cleanup_method_body($library, 'moveStock'), 'moveStock must refuse a vanished position');

		Assert::contains('$warehouse->exists(', warehouse_cleanup_method_body('upload/admin/model/sale/order.php', 'moveOrderProductToWarehouse'), 'the order line move must not update the snapshot it could not serve');
		Assert::contains('return null;', warehouse_cleanup_method_body('upload/admin/model/sale/order.php', 'moveOrderProductToWarehouse'), 'the controller already renders text_warehouse_move_failed for null');

		Assert::contains('$warehouse->exists(', warehouse_cleanup_method_body('upload/admin/model/warehouse/transfer.php', 'updateStatus'), 'an in-flight transfer must not complete silently when a line lost its product');
	},

	'stock: the FK migration sweeps historical orphans before adding constraints' => static function (): void {
		$sql = warehouse_cleanup_migration();

		foreach (['DELETE ws FROM `oc_warehouse_stock` ws', 'DELETE sr FROM `oc_stock_reservation` sr'] as $sweep) {
			Assert::contains($sweep, $sql, 'a pre-FK sweep is required, the ALTER fails while orphans exist');
		}

		Assert::same(2, substr_count($sql, 'WHERE p.`product_id` IS NULL'), 'both sweeps must match missing products');

		$sweep_at = strpos($sql, 'DELETE ws FROM');
		$fk_at = strpos($sql, 'ALTER TABLE `oc_warehouse_stock` ADD CONSTRAINT');

		Assert::true($sweep_at !== false && $fk_at !== false);
		Assert::true($sweep_at < $fk_at, 'the sweep must run before the constraints are added');
	},

	'stock: the constraints are named CASCADE guards, safe to re-run' => static function (): void {
		$sql = warehouse_cleanup_migration();

		foreach (['fk_ws_product', 'fk_sr_product'] as $name) {
			Assert::contains('CONSTRAINT `' . $name . '`', $sql, $name . ' must be named so the guard can match it');
			Assert::same(1, substr_count($sql, 'CONSTRAINT `' . $name . '`'), $name . ' must be added exactly once');
		}

		Assert::same(2, substr_count($sql, 'ON DELETE CASCADE'), 'both constraints must cascade with the product');
		Assert::same(2, substr_count($sql, 'information_schema.TABLE_CONSTRAINTS'), 'each constraint needs its own existence guard');
		Assert::contains('PREPARE stmt FROM @sql', $sql);
	},

	'stock: no FK is added on variant_id (0 is the head-row sentinel)' => static function (): void {
		$sql = warehouse_cleanup_migration();

		Assert::notContains('FOREIGN KEY (`variant_id`)', $sql, 'variant_id = 0 is not a product_variant row - the FK would reject every simple product');
		Assert::contains('variant_id = 0', $sql, 'the reason must stay documented in the migration');
	},

	'stock: the journal table is never cascaded' => static function (): void {
		$sql = warehouse_cleanup_migration();

		Assert::notContains('oc_warehouse_stock_movement` ADD CONSTRAINT', $sql);
		Assert::contains('`oc_warehouse_stock_movement`: the journal is history', $sql);
	},
];
