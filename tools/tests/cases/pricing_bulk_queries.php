<?php
/**
 * Bulk pricing must not read products, variants and rewards one row at a time.
 *
 * `ProductPricingCalculator::calculateLines()` used to call getProductRow()
 * and getReward() per line (and getVariantRow() per variant line), even when
 * the caller had already loaded those rows. The probe runs the real calculator
 * in its own process (order_currency.php declares a stand-in class here) with
 * a recording DB and asserts the number of queries stays constant and that
 * preloaded raw rows/reward maps are reused safely.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * @return array<string, array{pricing: array, queries: array<int, string>}>
 */
function pricing_bulk_queries_probe(): array {
	static $scenarios = null;

	if ($scenarios !== null) {
		return $scenarios;
	}

	$script = TESTS_DIR . '/fixtures/pricing_bulk_queries_probe.php';
	Assert::true(is_file($script), 'missing fixture: ' . $script);

	$output = array();
	$status = 0;
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1', $output, $status);

	$raw = implode("\n", $output);
	Assert::same(0, $status, 'the bulk pricing probe failed: ' . $raw);

	$decoded = json_decode($raw, true);
	Assert::true(is_array($decoded), 'the bulk pricing probe must print one JSON object, got: ' . $raw);

	$scenarios = $decoded;

	return $scenarios;
}

/**
 * @param array<int, string> $queries
 * @return array<int, string>
 */
function pricing_bulk_queries_for_table(array $queries, string $table): array {
	$needle = 'FROM `' . DB_PREFIX . $table . '`';

	return array_values(array_filter($queries, static function (string $sql) use ($needle): bool {
		return strpos($sql, $needle) !== false;
	}));
}

return array(
	'bulk pricing reads products, variants and rewards in one query each' => static function (): void {
		$scenario = pricing_bulk_queries_probe()['from_db'];
		$queries = $scenario['queries'];

		Assert::count(6, $queries, 'one batch per lookup type, independent of the number of lines');

		foreach (array('product', 'product_variant', 'product_reward') as $table) {
			$hits = pricing_bulk_queries_for_table($queries, $table);
			Assert::count(1, $hits, $table . ' must be read in exactly one batch');
			Assert::contains(' IN (', $hits[0], $table . ' must use an IN (...) batch');
		}

		$joined = implode("\n", $queries);
		Assert::notContains("FROM `" . DB_PREFIX . "product` WHERE product_id = '", $joined, 'no per-product product SELECT');
		Assert::notContains("FROM `" . DB_PREFIX . "product_variant` WHERE variant_id = '", $joined, 'no per-variant variant SELECT');
		Assert::notContains("FROM `" . DB_PREFIX . "product_reward` WHERE product_id = '", $joined, 'no per-product reward SELECT');
	},

	'query count does not grow with the number of lines' => static function (): void {
		$probe = pricing_bulk_queries_probe();

		Assert::count(6, $probe['from_db']['queries'], '20 products + 5 variants');
		Assert::count(6, $probe['from_db_small']['queries'], '3 products + 2 variants');
	},

	'bulk results keep prices and reward points' => static function (): void {
		$pricing = pricing_bulk_queries_probe()['from_db']['pricing'];

		Assert::same(101.0, $pricing['101:0']['price'], 'product price from the bulk row');
		Assert::same(3, $pricing['101:0']['reward'], 'reward from the bulk reward map');
		Assert::same(60, $pricing['120:0']['reward'], 'last product reward');
		Assert::same(201.0, $pricing['101:501']['price'], 'variant price from the bulk variant row');
		Assert::same('PV501', $pricing['101:501']['model'], 'variant model from the bulk row');
		Assert::same('SV501', $pricing['101:501']['variant_sku'], 'variant sku from the bulk row');
		Assert::same(3, $pricing['101:501']['reward'], 'product reward applies to its variant line');
	},

	'preloaded maps avoid product, variant and reward queries' => static function (): void {
		$probe = pricing_bulk_queries_probe();
		$scenario = $probe['preloaded'];

		Assert::same($probe['from_db']['pricing'], $scenario['pricing'], 'preloaded maps must produce the same prices/rewards as DB rows');

		Assert::count(3, $scenario['queries'], 'only the pre-existing bulk discount/group/special queries remain');
		Assert::count(0, pricing_bulk_queries_for_table($scenario['queries'], 'product'), 'no product SELECT');
		Assert::count(0, pricing_bulk_queries_for_table($scenario['queries'], 'product_variant'), 'no variant SELECT');
		Assert::count(0, pricing_bulk_queries_for_table($scenario['queries'], 'product_reward'), 'no reward SELECT');
	},

	'a reward map for another customer group is ignored' => static function (): void {
		$scenario = pricing_bulk_queries_probe()['foreign_group'];
		$queries = $scenario['queries'];

		$reward_queries = pricing_bulk_queries_for_table($queries, 'product_reward');
		Assert::count(1, $reward_queries, 'the calculator queries the active group itself');
		Assert::contains('customer_group_id = \'1\'', $reward_queries[0], 'the active group is requested');
		Assert::same(3, $scenario['pricing']['101:0']['reward'], 'must not inherit the foreign group value');
		Assert::same(6, $scenario['pricing']['102:0']['reward'], 'must not inherit the foreign group value');
	},

	'a disabled preloaded variant is not priced as active' => static function (): void {
		$scenario = pricing_bulk_queries_probe()['disabled_variant'];
		$pricing = $scenario['pricing']['201:601'];

		Assert::same(0, $pricing['variant_id'], 'falls back to the product row');
		Assert::same(100.0, $pricing['price'], 'uses the product price, not the disabled variant price');
		Assert::same(7, $pricing['reward'], 'reward still comes from the preloaded map');

		$variant_queries = pricing_bulk_queries_for_table($scenario['queries'], 'product_variant');
		Assert::count(1, $variant_queries, 'the ignored row is re-checked in one active-variant batch');
		Assert::contains("status = '1'", $variant_queries[0], 'only active variants are considered');
		Assert::notContains("WHERE variant_id = '", implode("\n", $scenario['queries']), 'no single variant lookup');
	},

	'the bulk calculator preloads memo instead of per-line row reads' => static function (): void {
		$source = repo_file('upload/system/library/product_pricing_calculator.php');

		$start = strpos($source, 'public function calculateLines(');
		Assert::true($start !== false, 'calculateLines() is still present');
		$end = strpos($source, 'public function calculateVariants(', (int) $start);
		Assert::true($end !== false, 'calculateVariants() follows calculateLines()');
		$body = substr($source, (int) $start, (int) $end - (int) $start);

		Assert::contains('$this->seedPreloaded($preloaded)', $body, 'preloaded rows are seeded');
		Assert::contains('$this->preloadProductRows($product_ids)', $body, 'products are preloaded in bulk');
		Assert::contains('$this->preloadVariantRows($variant_ids)', $body, 'variants are preloaded in bulk');
		Assert::contains('$this->preloadRewards($product_ids)', $body, 'rewards are preloaded in bulk');
	},

	'the loading call sites reuse their already-loaded maps' => static function (): void {
		$model = repo_file('upload/catalog/model/catalog/product.php');
		Assert::contains('->calculateForLines($bulk_lines, $preloaded_products)', $model, 'listing batch passes product/reward maps');
		Assert::contains('->calculateLines(array_values($default_pricing_lines), $default_preloaded)', $model, 'default-variant batch passes variant/product/reward maps');
		Assert::notContains("SELECT date_modified FROM \" . DB_PREFIX . \"product WHERE product_id = '\" . (int)\$pid", $model, 'cache stamp must not re-read date_modified per product');

		$cart = repo_file('upload/system/library/cart/cart.php');
		Assert::contains('"product_rows" => $product_rows', $cart, 'cart passes product rows');
		Assert::contains('"variant_rows" => $variant_rows', $cart, 'cart passes variant rows');
		Assert::contains('"points" => $reward_map', $cart, 'cart passes the reward map');

		$api = repo_file('upload/system/library/dockercart/api/store_catalog.php');
		Assert::contains('calculateForLines($lines, $preloaded)', $api, 'store API passes product rows');
	},
);
