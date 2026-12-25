<?php
/**
 * The product page must price its variants with ONE bulk pass, and the shared
 * formula must stay shared.
 *
 * The page used to loop `ProductPricingCalculator::calculate()` per variant —
 * ~8 queries each (variant row, group price, tier, special, special end date,
 * reward, product row), i.e. ~490 SQL statements for a 32-variant product on
 * every page view. `calculateVariants()` does the same work from the bulk maps
 * the cart already uses, and `ProductConfigurable` memoizes its reads for the
 * request (the search module and the pricing calculator read the same rows).
 *
 * These are anchors, not a behavioural test: the prices themselves are pinned
 * by `pricing_tiers.php` (tier rule) and `price_presenter.php` (display rules),
 * and both paths still run through `priceForLine()`, so the numbers cannot
 * drift. What this file guards is the *wiring* — a future edit that puts the
 * per-variant loop back, or that hands `calculateVariants()` a different field
 * set, would silently undo the fix without failing any price assertion.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

return array(
	'the product page prices variants in one bulk pass' => static function (): void {
		$source = repo_file('upload/catalog/controller/product/product.php');

		Assert::contains('->calculateVariants((int)$product_id, $variants)', $source, 'the buy box uses the bulk variant pricing');

		// The old loop: `foreach ($variants as $v) { … ->calculate((int)$product_id, (int)$v['variant_id'], 1) }`
		Assert::true(
			!preg_match('/variant_pricing\[\(int\)\$v\[.variant_id.\]\]\s*=\s*\$variant_calculator->calculate/', $source),
			'the per-variant calculate() loop must not come back'
		);
	},

	'both pricing paths run through priceForLine()' => static function (): void {
		$source = repo_file('upload/system/library/product_pricing_calculator.php');

		$start = strpos($source, 'public function calculateVariants(');
		Assert::true($start !== false, 'calculateVariants() is still present');

		$end = strpos($source, '/* ─', (int) $start);
		Assert::true($end !== false, 'calculateVariants() body must end before the internal ladder marker');

		$body = substr($source, (int) $start, (int) $end - (int) $start);

		Assert::contains('priceForLine(', $body, 'the bulk variant path must reuse the single-line formula');
		Assert::contains('getVariantPricingByProductIds(', $body, 'variant group prices/specials/tiers come from the bulk map');
	},

	'calculateLines() is calculateForLines() without the promo layer' => static function (): void {
		$source = repo_file('upload/system/library/product_pricing_calculator.php');

		$start = strpos($source, 'public function calculateForLines(');
		Assert::true($start !== false, 'calculateForLines() is still present');

		$chain = substr($source, (int) $start, 600);

		Assert::contains('$this->calculateLines($lines, $preloaded)', $chain, 'the cart keeps the promo layer on top of the same base prices');
		Assert::contains('getPerProductDiscountsFor(', substr($source, (int) $start, 3000), 'BXGY still runs for cart lines');
	},

	'calculateLines() batch-loads rows instead of reading them per line' => static function (): void {
		$source = repo_file('upload/system/library/product_pricing_calculator.php');

		Assert::contains('private function preloadProductRows(', $source, 'products are batch-loaded');
		Assert::contains('private function preloadVariantRows(', $source, 'variants are batch-loaded');
		Assert::contains('private function preloadRewards(', $source, 'rewards are batch-loaded');
		Assert::contains('$this->seedPreloaded($preloaded)', $source, 'already-loaded maps are seeded first');
	},

	'the storefront API prices all variants in one bulk pass' => static function (): void {
		$source = repo_file('upload/system/library/dockercart/api/variants.php');

		Assert::contains('->calculateVariants($product_id, $variant_rows, 1)', $source, 'the API reuses the bulk variant pricing path');
		Assert::notContains('$calculator->calculate($product_id', $source, 'the per-variant calculate() loop must not come back');
	},

	'variant reads are memoized per request and dropped on every write' => static function (): void {
		$source = repo_file('upload/system/library/product_configurable.php');

		Assert::contains('private static $request_memo', $source, 'the request memo exists');
		Assert::contains('private function getVariantValuesByVariantIds(', $source, 'variant values are read in bulk');
		Assert::contains('array_column($query->rows, \'option_id\')', $source, 'axis value lists are read in bulk too');

		// Every mutator flushes first: a read after a write must never be stale.
		$mutators = array(
			'setConfigurableOptions', 'setConfigurable', 'addVariant', 'updateVariant',
			'updateVariantQuantity', 'updateVariantPrice', 'updateVariantPricing',
			'deleteVariant', 'deleteAllVariants', 'disableConfigurable', 'setDefaultVariant',
			'updateVariantDimensions', 'updateVariantCodes', 'updateVariantImage',
			'setVariantCustomerGroupPrice', 'deleteVariantCustomerGroupPrice',
			'deleteAllVariantCustomerGroupPrices', 'setVariantSpecials',
			'deleteAllVariantSpecials', 'setVariantDiscounts', 'deleteAllVariantDiscounts',
		);

		foreach ($mutators as $method) {
			$start = strpos($source, 'public function ' . $method . '(');
			Assert::true($start !== false, $method . '() is still present');

			$head = substr($source, (int) $start, 200);

			Assert::contains('self::flushRequestMemo();', $head, $method . '() must drop the request memo before it writes');
		}
	},

	'the one external variant-stock writer drops the memo too' => static function (): void {
		// DockercartWarehouse::setTotalQuantity() is the only writer of
		// `oc_product(_variant).quantity` outside ProductConfigurable. Without
		// the flush, an order placed and a stock badge rendered in the same
		// request would read the pre-update memo.
		$source = repo_file('upload/system/library/dockercart_warehouse.php');

		Assert::contains('ProductConfigurable::flushRequestMemo()', $source, 'setTotalQuantity() must drop the request memo');
	},

	'the memo also covers the calculator\'s own lookups' => static function (): void {
		$source = repo_file('upload/system/library/product_pricing_calculator.php');

		Assert::contains('public static function flushRequestMemo()', $source, 'the calculator exposes the shared flush');
		Assert::contains("'group_multiplier.'", $source, 'the customer-group multiplier is read once per request');
		Assert::contains("'reward.'", $source, 'reward points are read once per product');
		Assert::contains("'default_variant.'", $source, 'the default variant is read once per product');
	},
);
