<?php
/**
 * Probe process for tools/tests/cases/pricing_bulk_queries.php.
 *
 * Runs the real ProductPricingCalculator::calculateLines() against a recording
 * DB and a stub ProductConfigurable, so the suite can assert that a bulk call
 * reads products/variants/rewards in batches instead of one row per line.
 *
 * Prints one JSON object: scenario => ['pricing' => ..., 'queries' => ...].
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

define('DB_PREFIX', 'oc_');

$root = dirname(__DIR__, 3);

require_once $root . '/upload/system/engine/registry.php';

/**
 * Minimal ProductConfigurable stand-in: these scenarios only exercise the
 * per-product/per-variant/per-reward lookups, not variant pricing maps.
 */
final class ProductConfigurable {
	public function __construct($registry) {
	}

	public function getVariantPricingByProductIds($product_ids, $customer_group_id = 0) {
		return array('cg_prices' => array(), 'specials' => array(), 'discounts' => array());
	}

	public function getConfigurableDataByProductIds($product_ids) {
		return array('configurable' => array(), 'options' => array(), 'variants' => array());
	}

	public function getDefaultVariantsByProductIds($product_ids) {
		return array();
	}
}

require_once $root . '/upload/system/library/product_pricing_calculator.php';

final class PricingBulkQueriesDb {
	/** @var array<int, string> */
	public array $queries = [];

	/** @var array<int, array<string, mixed>> */
	public array $products = [];

	/** @var array<int, array<string, mixed>> */
	public array $variants = [];

	/** @var array<int, int> */
	public array $rewards = [];

	public function query($sql) {
		$this->queries[] = (string) $sql;

		$rows = array();
		$ids = $this->idsFromSql((string) $sql);

		if (strpos((string) $sql, '`' . DB_PREFIX . 'product_reward`') !== false) {
			foreach ($ids as $product_id) {
				if (isset($this->rewards[$product_id])) {
					$rows[] = array(
						'product_id' => $product_id,
						'points'     => $this->rewards[$product_id],
					);
				}
			}
		} elseif (strpos((string) $sql, '`' . DB_PREFIX . 'product_variant`') !== false) {
			foreach ($ids as $variant_id) {
				if (isset($this->variants[$variant_id]) && !empty($this->variants[$variant_id]['status'])) {
					$row = $this->variants[$variant_id];
					$row['variant_id'] = $variant_id;
					$rows[] = $row;
				}
			}
		} elseif (strpos((string) $sql, 'FROM `' . DB_PREFIX . 'product`') !== false) {
			foreach ($ids as $product_id) {
				if (isset($this->products[$product_id])) {
					$row = $this->products[$product_id];
					$row['product_id'] = $product_id;
					$rows[] = $row;
				}
			}
		}

		$result = new \stdClass();
		$result->rows = $rows;
		$result->num_rows = count($rows);
		$result->row = $rows[0] ?? array();

		return $result;
	}

	public function escape($value) {
		return addslashes((string) ($value === null ? '' : $value));
	}

	/**
	 * @return array<int, int>
	 */
	private function idsFromSql(string $sql): array {
		$ids = array();

		if (preg_match('/\bIN \(([^)]+)\)/', $sql, $match)) {
			foreach (explode(',', $match[1]) as $raw) {
				$id = (int) trim($raw, " '\"");
				if ($id > 0) {
					$ids[] = $id;
				}
			}

			return array_values(array_unique($ids));
		}

		if (preg_match("/\b(?:product_id|variant_id) = '(\d+)'/", $sql, $match)) {
			$ids[] = (int) $match[1];
		}

		return $ids;
	}
}

function pricing_probe_calculator(PricingBulkQueriesDb $db, int $group = 1): ProductPricingCalculator {
	$registry = new \Registry();
	$registry->set('db', $db);

	return new ProductPricingCalculator($registry, array(
		'customer_group_id'       => $group,
		'customer_group_discount' => 0,
		'customer_group_markup'   => 0,
	));
}

function pricing_probe_rows(PricingBulkQueriesDb $db, array $lines): array {
	ProductPricingCalculator::flushRequestMemo();

	$first = $db->queries;

	$pricing = pricing_probe_calculator($db)->calculateLines($lines);

	return array(
		'pricing' => $pricing,
		'queries' => array_slice($db->queries, count($first)),
	);
}

function pricing_probe_dataset(int $products = 20, int $variants = 5): array {
	$product_rows = array();
	$variant_rows = array();
	$rewards = array();
	$lines = array();

	for ($i = 1; $i <= $products; $i++) {
		$product_id = 100 + $i;
		$product_rows[$product_id] = array(
			'price'        => 100.0 + $i,
			'tax_class_id' => 2,
			'model'        => 'P' . $product_id,
			'sku'          => 'S' . $product_id,
		);
		$rewards[$product_id] = $i * 3;
		$lines[] = array(
			'product_id' => $product_id,
			'variant_id' => 0,
			'quantity'   => 1,
		);
	}

	for ($i = 1; $i <= $variants; $i++) {
		$variant_id = 500 + $i;
		$variant_rows[$variant_id] = array(
			'variant_id' => $variant_id,
			'price'      => 200.0 + $i,
			'model'      => 'PV' . $variant_id,
			'sku'        => 'SV' . $variant_id,
			'status'     => 1,
		);
		$lines[] = array(
			'product_id' => 100 + $i,
			'variant_id' => $variant_id,
			'quantity'   => 1,
		);
	}

	return array($product_rows, $variant_rows, $rewards, $lines);
}

function pricing_probe_db(array $product_rows, array $variant_rows, array $rewards): PricingBulkQueriesDb {
	$db = new PricingBulkQueriesDb();
	$db->products = $product_rows;
	$db->variants = $variant_rows;
	$db->rewards = $rewards;

	return $db;
}

$scenarios = array();

// 1. From-DB bulk path (20 products + 5 variants).
[$products20, $variants5, $rewards20, $lines25] = pricing_probe_dataset(20, 5);
$db = pricing_probe_db($products20, $variants5, $rewards20);
$scenarios['from_db'] = pricing_probe_rows($db, $lines25);

// 2. Same shape with fewer rows — the query count must not depend on row count.
[$products3, $variants2, $rewards3, $lines5] = pricing_probe_dataset(3, 2);
$db = pricing_probe_db($products3, $variants2, $rewards3);
$scenarios['from_db_small'] = pricing_probe_rows($db, $lines5);

// 3. Preloaded raw rows/reward map: no product/variant/reward SELECT at all.
$db = pricing_probe_db($products20, $variants5, $rewards20);
ProductPricingCalculator::flushRequestMemo();
$preloaded_pricing = pricing_probe_calculator($db)->calculateLines($lines25, array(
	'product_rows' => $products20,
	'variant_rows' => $variants5,
	'rewards'      => array(
		'customer_group_id' => 1,
		'points'            => $rewards20,
	),
));
$scenarios['preloaded'] = array(
	'pricing' => $preloaded_pricing,
	'queries' => $db->queries,
);

// 4. A reward map for another group must be ignored, not seeded.
[$products2, , $rewards2, $lines2] = pricing_probe_dataset(2, 0);
$db = pricing_probe_db($products2, array(), $rewards2);
ProductPricingCalculator::flushRequestMemo();
$wrong_group = array();
foreach ($rewards2 as $product_id => $points) {
	$wrong_group[$product_id] = 99999;
}
$foreign_preloaded = array(
	'product_rows' => $products2,
	'rewards'      => array(
		'customer_group_id' => 2,
		'points'            => $wrong_group,
	),
);
$scenarios['foreign_group'] = array(
	'pricing' => pricing_probe_calculator($db, 1)->calculateLines($lines2, $foreign_preloaded),
	'queries' => $db->queries,
);

// 5. A disabled variant in preloaded data must not be priced as active.
$disabled_product = array(
	201 => array(
		'price'        => 100.0,
		'tax_class_id' => 2,
		'model'        => 'P201',
		'sku'          => 'S201',
	),
);
$db = pricing_probe_db($disabled_product, array(), array(201 => 7));
ProductPricingCalculator::flushRequestMemo();
$scenarios['disabled_variant'] = array(
	'pricing' => pricing_probe_calculator($db)->calculateLines(
		array(array('product_id' => 201, 'variant_id' => 601, 'quantity' => 1)),
		array(
			'product_rows' => $disabled_product,
			'variant_rows' => array(
				601 => array(
					'variant_id' => 601,
					'price'      => 999.0,
					'model'      => 'Disabled',
					'sku'        => 'Disabled',
					'status'     => 0,
				),
			),
			'rewards' => array(
				'customer_group_id' => 1,
				'points'            => array(201 => 7),
			),
		)
	),
	'queries' => $db->queries,
);

echo json_encode($scenarios, JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE), PHP_EOL;
