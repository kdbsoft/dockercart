<?php
/**
 * Recycle bin = real undo for a product.
 *
 * `deleteProduct()` removes ~30 child tables, `deleteAllVariants()` the variant
 * stack and `deleteFilesByProduct()` even the attachment payloads. The trash
 * snapshot has to capture all of it and restore the product under its ORIGINAL
 * id, otherwise "delete > restore" silently produces a different product (new
 * id, no stock, no variants, no options) and breaks every external reference:
 * order lines, API consumers, analytics.
 *
 * The restore path needs a full admin stack to execute, so the model is driven
 * with FakeDb here (queries in, statements recorded out) - the same approach the
 * webhook and pricing cases use.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

if (!defined('DIR_STORAGE')) {
	define('DIR_STORAGE', sys_get_temp_dir() . '/dockercart-recycle-bin-tests/');
}

require_once DIR_SYSTEM . 'engine/loader.php';
require_once UPLOAD_DIR . '/system/library/dockercart_warehouse.php';
require_once UPLOAD_DIR . '/admin/model/catalog/product_file.php';
require_once UPLOAD_DIR . '/admin/model/tool/recycle_bin.php';

/**
 * Cache stub: the restore path drops product/seo_url keys and bumps the seo
 * version, nothing else.
 */
final class RecycleBinTestCache {
	public array $deleted = [];

	public array $data = [];

	public function get($key) {
		return $this->data[$key] ?? false;
	}

	public function set($key, $value, $expire = null) {
		$this->data[$key] = $value;

		return true;
	}

	public function delete($key) {
		$this->deleted[] = $key;

		return true;
	}
}

/**
 * Seo-url model stub: registering it keeps Loader::model() from including the
 * real admin model just to bump a cache version.
 */
final class RecycleBinTestSeoUrl {
	public function invalidateSeoUrlCache() {
	}

	public function getSeoUrl($seo_url_id) {
		return array();
	}
}

/**
 * Exposes the protected payload helpers so the copy/restore/purge round trip can
 * be checked without a database.
 */
final class RecycleBinPayloadProbe extends ModelToolRecycleBin {
	public function directory(int $trash_id): string {
		return $this->payloadDirectory($trash_id);
	}

	public function stash(int $trash_id, array $rows, string $column): void {
		$this->stashPayloads($trash_id, $rows, $column);
	}

	public function restoreFiles(int $trash_id): void {
		$this->restorePayloads($trash_id);
	}

	public function purgeFiles(int $trash_id): void {
		$this->purgePayloads($trash_id);
	}
}

/**
 * @return array{0: ModelToolRecycleBin, 1: FakeDb, 2: RecycleBinTestCache}
 */
function recycle_bin_harness(?string $class = null): array {
	$class = $class ?? ModelToolRecycleBin::class;

	$config = new Config();
	$config->set('config_language_id', 1);

	$db = new FakeDb();
	$cache = new RecycleBinTestCache();

	$registry = new Registry();
	$registry->set('db', $db);
	$registry->set('config', $config);
	$registry->set('cache', $cache);
	$registry->set('model_design_seo_url', new RecycleBinTestSeoUrl());
	$registry->set('load', new Loader($registry));

	return array(new $class($registry), $db, $cache);
}

/**
 * Returns the source of a method body ('' when the method is missing).
 */
function recycle_bin_method_body(string $file, string $method): string {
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
 * Statements of one kind, matching a fragment (FakeDb::inserts() only filters
 * INSERTs).
 *
 * @return array<int, string>
 */
function recycle_bin_statements(FakeDb $db, string $kind, string $fragment): array {
	$matches = array();

	foreach ($db->queries as $sql) {
		if (stripos(ltrim($sql), $kind) === 0 && strpos($sql, $fragment) !== false) {
			$matches[] = $sql;
		}
	}

	return $matches;
}

/**
 * Product snapshot used by the restore tests (one variant, one stock row).
 *
 * Column order matters for the two `referenceExists()` lookups: `manufacturer_id`
 * is verified before `main_category_id`.
 *
 * @return array<string, mixed>
 */
function recycle_bin_product_snapshot(): array {
	return array(
		'primary' => array(
			'product_id'      => 4242,
			'model'           => 'UNDO-1',
			'sku'             => 'UNDO-SKU',
			'price'           => '10.0000',
			'quantity'        => 5,
			'manufacturer_id' => 5,
			'main_category_id' => 9,
			'status'          => 1,
			'date_added'      => '2026-01-01 00:00:00',
			'date_modified'   => '2026-01-01 00:00:00',
		),
		'description' => array(
			array('product_id' => 4242, 'language_id' => 1, 'name' => 'Undo product', 'description' => '', 'tag' => '', 'meta_title' => '', 'meta_description' => '', 'meta_keyword' => ''),
		),
		'to_store' => array(
			array('product_id' => 4242, 'store_id' => 0),
		),
		'seo_url' => array(),
		'related' => array(
			'product_variant' => array(
				array('variant_id' => 777, 'product_id' => 4242, 'sku' => 'UNDO-RED', 'price' => '10.0000', 'quantity' => 5, 'subtract' => 1, 'status' => 1, 'variant_hash' => 'abc'),
			),
			'product_variant_value' => array(
				array('variant_id' => 777, 'product_id' => 4242, 'option_id' => 1, 'option_value_id' => 2),
			),
			'warehouse_stock' => array(
				array('stock_id' => 900, 'warehouse_id' => 1, 'product_id' => 4242, 'variant_id' => 777, 'quantity' => '5.0000', 'unlimited' => 0, 'lead_time' => 0),
			),
		),
	);
}

/**
 * Queues what a restore() of recycle_bin_product_snapshot() reads first.
 */
function recycle_bin_queue_restore(FakeDb $db, int $trash_id, bool $id_taken = false): void {
	$db->pushResult(array(array(
		'trash_id'    => $trash_id,
		'entity_type' => 'product',
		'entity_id'   => 4242,
		'name'        => 'Undo product',
		'data'        => json_encode(recycle_bin_product_snapshot(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
		'deleted_by'  => 1,
		'deleted_at'  => '2026-01-01 00:00:00',
		'restored_at' => null,
	)));

	// "is the id still free?"
	$db->pushResult($id_taken ? array(array('1' => 1)) : array());

	// referenceExists(manufacturer_id): the manufacturer survived -> keep it.
	$db->pushResult(array(array('1' => 1)));

	// referenceExists(main_category_id): the category is gone -> reset to 0.
	$db->pushResult(array());
}

return [
	'recycle bin: every table the product delete removes is snapshotted' => static function (): void {
		[$model] = recycle_bin_harness();
		$descriptors = $model->getEntityDescriptors();

		Assert::true(isset($descriptors['product']['related']), 'the product descriptor must list its child tables');

		$captured = array();

		foreach ($descriptors['product']['related'] as $rel) {
			$captured[] = $rel['table'];
		}

		// Handled by dedicated descriptor keys / intentionally not restored.
		$allowlist = array('product', 'product_description', 'product_to_store', 'seo_url', 'warehouse_stock_movement', 'stock_reservation');

		$removed = array();

		foreach (array(
			'upload/admin/model/catalog/product.php' => 'deleteProduct',
			'upload/admin/model/catalog/product_file.php' => 'deleteFilesByProduct',
			'upload/system/library/product_configurable.php' => 'deleteAllVariants',
		) as $file => $method) {
			$body = recycle_bin_method_body($file, $method);

			Assert::true($body !== '', $file . '::' . $method . '() not found');

			preg_match_all('/DB_PREFIX\s*\.\s*"([a-z_]+)/', $body, $matches);

			foreach ($matches[1] as $table) {
				$removed[$table] = true;
			}
		}

		$missing = array();

		foreach (array_keys($removed) as $table) {
			if (!in_array($table, $captured, true) && !in_array($table, $allowlist, true)) {
				$missing[] = $table;
			}
		}

		Assert::count(0, $missing, 'a deleted table without a snapshot entry is data loss on restore: ' . implode(', ', $missing));
	},

	'recycle bin: variants are purged while the product row still exists' => static function (): void {
		$body = recycle_bin_method_body('upload/admin/model/catalog/product.php', 'deleteProduct');

		Assert::true($body !== '', 'deleteProduct() not found');

		$variants = strpos($body, 'deleteAllVariants(');
		$product = strpos($body, '"product WHERE product_id');

		Assert::true($variants !== false && $product !== false, 'both statements must exist');
		Assert::true($variants < $product, 'fk_pv_product CASCADE drops the variants with the product row, so deleteAllVariants() must run first or it has no ids to clean');
	},

	'recycle bin: the variant promo tables cascade with their variant' => static function (): void {
		$files = glob(REPO_ROOT . '/docker/mysql/migrations/*_variant_promo_fk.sql') ?: [];

		Assert::count(1, $files, 'exactly one *_variant_promo_fk.sql migration must exist');

		$sql = (string) file_get_contents($files[0]);

		foreach (['fk_vcgp_variant', 'fk_vsp_variant', 'fk_vd_variant'] as $name) {
			Assert::contains('CONSTRAINT `' . $name . '`', $sql, $name . ' must be named so the guard can match it');
			Assert::same(1, substr_count($sql, 'CONSTRAINT `' . $name . '`'), $name . ' must be added exactly once');
		}

		Assert::same(3, substr_count($sql, 'ON DELETE CASCADE'), 'all three promo tables must cascade');
		Assert::true(strpos($sql, 'DELETE p FROM') < strpos($sql, 'ADD CONSTRAINT'), 'orphans must be swept before the constraints are added');
	},

	'recycle bin: the child tables are restored before their parents' => static function (): void {
		[$model] = recycle_bin_harness();
		$descriptors = $model->getEntityDescriptors();

		$order = array();

		foreach ($descriptors['product']['related'] as $index => $rel) {
			Assert::false(isset($order[$rel['table']]), $rel['table'] . ' is listed twice');
			$order[$rel['table']] = $index;
		}

		// fk_pv_product / fk_pvv_variant / fk_ws_product / fk_pc_product / fk_pco_product.
		foreach (array(
			array('product_option', 'product_option_value'),
			array('product_option_value', 'dockercart_product_option_value_customer_group_price'),
			array('product_variant', 'product_variant_value'),
			array('product_variant', 'dockercart_product_variant_customer_group_price'),
			array('product_variant', 'dockercart_product_variant_special'),
			array('product_variant', 'dockercart_product_variant_discount'),
			array('product_variant', 'product_configurable'),
			array('warehouse_stock', 'product_file'),
			array('product_file', 'product_file_description'),
		) as [$parent, $child]) {
			Assert::true(isset($order[$parent], $order[$child]), $parent . '/' . $child . ' must both be captured');
			Assert::true($order[$parent] < $order[$child], $child . ' must be inserted after ' . $parent);
		}
	},

	'recycle bin: the product comes back under its original id' => static function (): void {
		[$model, $db] = recycle_bin_harness();
		recycle_bin_queue_restore($db, 5);

		Assert::true($model->restore(5), 'restore() must succeed');
		Assert::same('', $model->getRestoreError());

		$inserts = $db->inserts('INSERT INTO `oc_product`');

		Assert::count(1, $inserts, 'the product row must be re-inserted exactly once');
		Assert::contains('`product_id`', $inserts[0], 'the snapshot id must be part of the insert');
		Assert::contains("'4242'", $inserts[0], 'the product must come back under its original id');

		// fk_verify: the manufacturer survived, the category did not.
		Assert::contains('`manufacturer_id`', $inserts[0]);
		Assert::contains("'5', '0', '1'", $inserts[0], 'manufacturer 5 must be kept and the deleted category reset to 0');

		$variants = $db->inserts('INSERT INTO `oc_product_variant`');

		Assert::count(1, $variants, 'the variant must be restored');
		Assert::contains('`variant_id`', $variants[0], 'child pk columns are kept, so intra-child references stay valid');
		Assert::contains("'777'", $variants[0]);

		$stock = $db->inserts('INSERT INTO `oc_warehouse_stock`');

		Assert::count(1, $stock, 'the warehouse stock row must be restored');
		Assert::contains("'777'", $stock[0], 'the stock row must keep pointing at the same variant');

		Assert::count(1, recycle_bin_statements($db, 'UPDATE', 'oc_trash'), 'the entry must be marked as restored');
	},

	'recycle bin: a taken id refuses the restore instead of cloning the product' => static function (): void {
		[$model, $db] = recycle_bin_harness();
		recycle_bin_queue_restore($db, 5, true);

		Assert::false($model->restore(5), 'restore() must fail when the id is taken');
		Assert::same('id_taken', $model->getRestoreError());
		Assert::count(0, $db->inserts('INSERT INTO `oc_product`'), 'nothing may be written on a refused restore');
		Assert::count(0, recycle_bin_statements($db, 'UPDATE', 'oc_trash'), 'the entry must stay restorable');
	},

	'recycle bin: holds and the movement journal are never restored' => static function (): void {
		[$model, $db] = recycle_bin_harness();
		recycle_bin_queue_restore($db, 6);

		Assert::true($model->restore(6));

		Assert::count(0, $db->inserts('oc_stock_reservation'), 'holds are transient state, not product data');
		Assert::count(0, $db->inserts('oc_warehouse_stock_movement'), 'the journal is append-only history');
	},

	'recycle bin: attachment payloads survive a delete and come back' => static function (): void {
		$root = DIR_STORAGE . 'documents/product/';

		if (!is_dir($root)) {
			mkdir($root, 0775, true);
		}

		$payload = $root . 'undo-attachment.pdf';
		file_put_contents($payload, 'undo-me');

		[$model] = recycle_bin_harness(RecycleBinPayloadProbe::class);
		$probe = $model instanceof RecycleBinPayloadProbe ? $model : null;

		Assert::true($probe !== null);

		$directory = $probe->directory(31);

		Assert::same(DIR_STORAGE . 'trash/31/', $directory, 'the copies must live in their own trash folder');

		$probe->stash(31, array(
			array('storage_key' => 'undo-attachment.pdf'),
			array('storage_key' => '../../etc/passwd'),
		), 'storage_key');

		Assert::true(is_file($directory . 'undo-attachment.pdf'), 'the payload must be copied into the trash');
		Assert::false(is_file($directory . 'passwd'), 'basename() must neutralise path traversal');

		// The product delete unlinks the original right after the capture.
		unlink($payload);

		$probe->restoreFiles(31);

		Assert::true(is_file($payload), 'the restore must put the payload back');
		Assert::same('undo-me', (string) file_get_contents($payload));

		$probe->purgeFiles(31);

		Assert::false(is_dir($directory), 'purging the entry must drop its payload folder');

		@unlink($payload);
		@rmdir($root);
		@rmdir(DIR_STORAGE . 'documents');
		@rmdir(DIR_STORAGE . 'trash');
	},

	'recycle bin: the trash list never loads the snapshot payload' => static function (): void {
		[$model, $db] = recycle_bin_harness();

		$model->getTrash(array('start' => 0, 'limit' => 20));

		Assert::count(1, $db->queries);
		$sql = $db->queries[0];

		Assert::notContains('t.*', $sql, 'the list must name its columns - data now holds the whole product');
		Assert::notContains('`data`', $sql);
		Assert::contains('t.trash_id', $sql);
	},
];
