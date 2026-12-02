<?php
/**
 * Probe process for tools/tests/cases/pricing_tiers.php.
 *
 * The suite cannot load the real `ProductPricingCalculator` in the shared
 * process: `tools/tests/cases/order_currency.php` declares a stand-in class with
 * the same name (it drives `ModelSaleOrder` with a fixed price), and PHP has one
 * class table per process. So the pure quantity-tier picker is exercised here,
 * in isolation, and this script only *reports* what it picked — the assertions
 * live in the case file.
 *
 * Prints one JSON object: `scenario => picked price (float) | null`.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

define('DB_PREFIX', 'oc_');

$root = dirname(__DIR__, 3);

require_once $root . '/upload/system/engine/registry.php';
require_once $root . '/upload/system/library/product_pricing_calculator.php';

/**
 * The calculator only touches the registry's db for lookups this probe never
 * triggers (customer group multiplier is passed in the config array).
 */
final class PricingTierProbeDb {
	public function query($sql) {
		$result = new \stdClass();
		$result->rows = array();
		$result->num_rows = 0;
		$result->row = array();

		return $result;
	}

	public function escape($value) {
		return addslashes((string) $value);
	}
}

/**
 * One `oc_dockercart_product_variant_discount` row for variant 654.
 */
$row = static function ($quantity, $price, $group = 1, $priority = 1, $date_start = '0000-00-00', $date_end = '0000-00-00'): array {
	return array(
		'variant_discount_id' => 1,
		'variant_id'          => 654,
		'customer_group_id'   => $group,
		'quantity'            => $quantity,
		'priority'            => $priority,
		'price'               => $price,
		'date_start'          => $date_start,
		'date_end'            => $date_end,
		'auto_renew'          => 0,
	);
};

// The reported product: variant 654 = 11275.07 with a 10147.56 special price
// and tiers 2+ 10485.82 / 5+ 9809.31 / 10+ 9020.06.
$tiers = array($row(2, 10485.82), $row(5, 9809.31), $row(10, 9020.06));
$shuffled = array($tiers[2], $tiers[0], $tiers[1]);

$registry = new \Registry();
$registry->set('db', new PricingTierProbeDb());

$pickers = array();

// The tier picker reads the customer group from the calculator instance, so one
// calculator per group is the only way to observe group filtering.
$pickerFor = static function ($group) use ($registry, &$pickers) {
	if (!isset($pickers[$group])) {
		$calculator = new ProductPricingCalculator($registry, array(
			'customer_group_id'       => (int) $group,
			'customer_group_discount' => 0,
			'customer_group_markup'   => 0,
		));

		$pickers[$group] = $calculator;
	}

	return $pickers[$group];
};

$pick = static function (array $rows, $quantity, $group = 1, $variant_id = 654) use ($pickerFor) {
	$map = array('discounts' => array(654 => $rows));

	$picker = new ReflectionMethod(ProductPricingCalculator::class, 'pickVariantDiscount');
	$picker->setAccessible(true);

	return $picker->invoke($pickerFor($group), $map, (int) $variant_id, (float) $quantity);
};

$now = time();

$scenarios = array(
	'tiers_qty1'       => $pick($tiers, 1),
	'tiers_qty2'       => $pick($tiers, 2),
	'tiers_qty5'       => $pick($tiers, 5),
	'tiers_qty7'       => $pick($tiers, 7),
	'tiers_qty10'      => $pick($tiers, 10),
	'tiers_qty25'      => $pick($tiers, 25),
	'shuffled_qty2'    => $pick($shuffled, 2),
	'shuffled_qty5'    => $pick($shuffled, 5),
	'shuffled_qty10'   => $pick($shuffled, 10),
	'group_1_qty5'     => $pick(array($row(5, 9809.31, 1), $row(5, 1.0, 2)), 5, 1),
	'group_2_qty5'     => $pick(array($row(5, 9809.31, 1), $row(5, 1.0, 2)), 5, 2),
	'group_3_qty5'     => $pick(array($row(5, 9809.31, 1), $row(5, 1.0, 2)), 5, 3),
	'future_qty5'      => $pick(array($row(2, 10485.82), $row(5, 9809.31, 1, 1, date('Y-m-d H:i:s', $now + 86400))), 5),
	'expired_qty10'    => $pick(array($row(2, 10485.82), $row(10, 9020.06, 1, 1, '0000-00-00', date('Y-m-d H:i:s', $now - 86400))), 10),
	'tie_priority_qty5' => $pick(array($row(5, 9809.31, 1, 3), $row(5, 9500.00, 1, 1)), 5),
	'tie_price_qty5'   => $pick(array($row(5, 9809.31, 1, 1), $row(5, 9700.00, 1, 1)), 5),
	'no_rows_qty5'     => $pick(array(), 5),
	'unknown_variant'  => $pick($tiers, 5, 1, 999),
);

echo json_encode($scenarios, JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE), PHP_EOL;
