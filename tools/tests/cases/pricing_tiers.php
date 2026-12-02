<?php
/**
 * Quantity tiers (`oc_dockercart_product_variant_discount`) must resolve to the
 * same price on the product page, in the cart and in an order.
 *
 * The product page and the single-line calculator ask
 * `ProductConfigurable::getVariantDiscountPrice()` (`ORDER BY quantity DESC …
 * LIMIT 1`), while the cart/order bulk path goes through
 * `ProductPricingCalculator::pickVariantDiscount()`. That bulk picker used to
 * return the *first* matching row of the bulk map — and the map is ordered
 * `quantity ASC` — so a cart line of 5 units silently got the 2+ tier and the
 * page's cheaper 5+ tier never reached the cart ("5 или более — 442 730 ₴, а в
 * корзине 457 996 ₴"). It now resolves the deepest satisfied tier, which is the
 * rule the single-line lookup, the admin order recalculation and the storefront
 * subtotal JS already followed.
 *
 * The picker is pure (it only reads the pre-loaded map), so it is exercised
 * through `tools/tests/fixtures/pricing_tier_probe.php` in its own process:
 * `order_currency.php` declares a stand-in `ProductPricingCalculator` in the
 * shared process, and PHP has one class table per process. The anchors at the
 * bottom keep the two SQL queries and the storefront JS on the same rule.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * Runs the probe once per suite run and returns `scenario => price|null`.
 *
 * @return array<string, float|null>
 */
function pricing_tier_probe(): array {
	static $scenarios = null;

	if ($scenarios !== null) {
		return $scenarios;
	}

	$script = TESTS_DIR . '/fixtures/pricing_tier_probe.php';
	Assert::true(is_file($script), 'missing fixture: ' . $script);

	$output = array();
	$status = 0;

	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1', $output, $status);

	$raw = implode("\n", $output);

	Assert::same(0, $status, 'the tier probe failed: ' . $raw);

	$decoded = json_decode($raw, true);

	Assert::true(is_array($decoded), 'the tier probe must print one JSON object, got: ' . $raw);

	$scenarios = array();

	foreach ($decoded as $name => $value) {
		$scenarios[(string) $name] = $value === null ? null : (float) $value;
	}

	return $scenarios;
}

return array(
	'the deepest satisfied tier wins, not the first row of the map' => static function (): void {
		// Exactly the reported product (variant 654): tiers 2+ 10485.82,
		// 5+ 9809.31, 10+ 9020.06.
		$picked = pricing_tier_probe();

		Assert::same(9809.31, $picked['tiers_qty5'], '5 units must get the 5+ tier');
		Assert::same(9809.31, $picked['tiers_qty7'], 'between tiers: the lower one applies');
		Assert::same(9020.06, $picked['tiers_qty10'], '10 units must get the 10+ tier');
		Assert::same(9020.06, $picked['tiers_qty25'], 'beyond the last tier: the deepest one');
		Assert::same(10485.82, $picked['tiers_qty2'], '2 units must get the 2+ tier');
		Assert::same(null, $picked['tiers_qty1'], 'below the first tier there is no discount');
	},

	'the row order of the bulk map is irrelevant' => static function (): void {
		$picked = pricing_tier_probe();

		Assert::same($picked['tiers_qty2'], $picked['shuffled_qty2'], 'quantity 2');
		Assert::same($picked['tiers_qty5'], $picked['shuffled_qty5'], 'quantity 5');
		Assert::same($picked['tiers_qty10'], $picked['shuffled_qty10'], 'quantity 10');
	},

	'another customer group never lends its tier' => static function (): void {
		$picked = pricing_tier_probe();

		Assert::same(9809.31, $picked['group_1_qty5'], 'group 1 sees its own row');
		Assert::same(1.0, $picked['group_2_qty5'], 'group 2 sees its own row');
		Assert::same(null, $picked['group_3_qty5'], 'an unrelated group has no tier');
	},

	'expired and not-yet-started tiers are skipped' => static function (): void {
		$picked = pricing_tier_probe();

		Assert::same(10485.82, $picked['future_qty5'], 'a future tier does not apply yet');
		Assert::same(10485.82, $picked['expired_qty10'], 'an expired tier does not apply any more');
	},

	'ties on quantity fall back to priority, then to price' => static function (): void {
		$picked = pricing_tier_probe();

		Assert::same(9500.0, $picked['tie_priority_qty5'], 'lower priority value wins');
		Assert::same(9700.0, $picked['tie_price_qty5'], 'same priority: the cheaper row wins');
	},

	'unknown variants and empty maps yield no discount' => static function (): void {
		$picked = pricing_tier_probe();

		Assert::same(null, $picked['no_rows_qty5'], 'no rows at all');
		Assert::same(null, $picked['unknown_variant'], 'unknown variant id');
	},

	// ── anchors: every surface keeps the same rule ───────────────────────

	'the bulk discount query orders the deepest tier first' => static function (): void {
		$source = repo_file('upload/system/library/product_configurable.php');

		$start = strpos($source, 'db->query("SELECT vd.*, pv.product_id FROM " . DB_PREFIX . "dockercart_product_variant_discount');
		Assert::true($start !== false, 'the bulk variant discount query is still present');

		$statement = substr($source, (int) $start, 400);
		$statement = substr($statement, 0, (int) strpos($statement, ');'));

		Assert::contains('ORDER BY vd.quantity DESC', $statement, 'the bulk map must lead with the deepest tier');
	},

	'the single-line lookup keeps its quantity DESC LIMIT 1 contract' => static function (): void {
		$source = repo_file('upload/system/library/product_configurable.php');

		$start = strpos($source, 'public function getVariantDiscountPrice(');
		Assert::true($start !== false, 'getVariantDiscountPrice() is still present');

		$statement = substr($source, (int) $start, 900);
		$statement = substr($statement, 0, (int) strpos($statement, 'num_rows'));

		Assert::contains('quantity DESC', $statement, 'the single-line path picks the deepest tier');
		Assert::contains('LIMIT 1', $statement, 'the single-line path picks one row');
	},

	'the product page JS picks the highest satisfied tier' => static function (): void {
		$twig = repo_file('upload/catalog/view/theme/dockercart/template/product/product.twig');

		Assert::contains('d.quantity > best.quantity', $twig, 'the storefront subtotal mirrors the cart tier');
	},
);
