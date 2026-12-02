<?php
/**
 * Quantity rules (Dockercart\Catalog\QuantityPolicy).
 *
 * The minimum / step / rounding rules were duplicated in eight places (one-page
 * checkout, cart drawer, cart page, product page, wishlist, CFP form, API
 * payload, API cart). The rules are tiny, so the only thing that keeps them from
 * drifting again is a truth table — this file.
 */

use Dockercart\Catalog\QuantityPolicy;

return array(
	'normalize() accepts a comma decimal and rejects junk' => static function (): void {
		Assert::same(1.5, QuantityPolicy::normalize('1,5'), 'a comma is a decimal separator');
		Assert::same(1.5, QuantityPolicy::normalize(' 1.5 '), 'whitespace is trimmed');
		Assert::same(2.0, QuantityPolicy::normalize('2'), 'integers come back as floats');
		Assert::same(1.0, QuantityPolicy::normalize('abc'), 'junk falls back to the default');
		Assert::same(3.0, QuantityPolicy::normalize('', 3.0), 'an empty value uses the given default');
		Assert::same(1.23, QuantityPolicy::normalize('1.234'), 'the result is rounded to two decimals');
	},

	'minimum() and step() never return a value that blocks the customer' => static function (): void {
		Assert::same(1.0, QuantityPolicy::minimum(array()), 'a missing minimum means one');
		Assert::same(1.0, QuantityPolicy::minimum(array('minimum' => 0)), 'zero is not a minimum');
		Assert::same(1.0, QuantityPolicy::minimum(array('minimum' => -5)), 'a negative minimum is nonsense');
		Assert::same(2.5, QuantityPolicy::minimum(array('minimum' => '2.5')), 'a real minimum is kept');

		Assert::same(1.0, QuantityPolicy::step(array()), 'a missing step means one');
		Assert::same(1.0, QuantityPolicy::step(array('quantity_step' => 0)), 'a zero step would accept nothing');
		Assert::same(0.5, QuantityPolicy::step(array('quantity_step' => '0.5')), 'a real step is kept');
	},

	'isByStep() compares cents, so 0.1 steps work' => static function (): void {
		Assert::true(QuantityPolicy::isByStep(1.5, 0.5), '1.5 is three steps of 0.5');
		Assert::false(QuantityPolicy::isByStep(1.25, 0.5), '1.25 is not on the 0.5 grid');
		Assert::true(QuantityPolicy::isByStep(1.5, 0.1), 'float modulo would fail here, cents do not');
		Assert::true(QuantityPolicy::isByStep(3.0, 3.0), 'the step itself is valid');
		Assert::false(QuantityPolicy::isByStep(2.0, 0), 'a zero step is never satisfied');
	},

	'format() drops trailing zeros' => static function (): void {
		Assert::same('2', QuantityPolicy::format(2.0), 'whole numbers have no decimals');
		Assert::same('1.5', QuantityPolicy::format(1.5), 'one decimal is kept');
		Assert::same('0.25', QuantityPolicy::format(0.25), 'two decimals are kept');
		Assert::same('10', QuantityPolicy::format(10.0), 'no thousands separator');
	},

	'clamp() snaps up to the minimum and the step' => static function (): void {
		$half = array('minimum' => 1, 'quantity_step' => 0.5);

		Assert::same(1.0, QuantityPolicy::clamp(0, $half), 'zero is raised to the minimum');
		Assert::same(1.5, QuantityPolicy::clamp(1.2, $half), 'a bad quantity is snapped up to the grid');
		Assert::same(2.0, QuantityPolicy::clamp(2.0, $half), 'a valid quantity is left alone');

		// When the minimum is not on the step grid, the grid wins: 3 units of a
		// product sold in 2s cannot be ordered, so the floor becomes 4.
		Assert::same(4.0, QuantityPolicy::clamp(0.5, array('minimum' => 3, 'quantity_step' => 2)), 'the result must stay orderable');
		Assert::same(4.0, QuantityPolicy::clamp(3.1, array('minimum' => 3, 'quantity_step' => 2)), 'and the step applies above the minimum');
	},

	'validate() reports, it does not rewrite the request' => static function (): void {
		$product = array('minimum' => 2, 'quantity_step' => 2);

		$ok = QuantityPolicy::validate(4.0, $product);
		Assert::same(true, $ok['ok'], '4 is two steps of 2 and above the minimum');

		$too_small = QuantityPolicy::validate(1.0, $product);
		Assert::same(false, $too_small['ok'], '1 is below the minimum');
		Assert::same(2.0, $too_small['minimum'], 'the report carries the minimum for the error message');
		Assert::same(2.0, $too_small['step'], 'and the step');

		$off_grid = QuantityPolicy::validate(3.0, $product);
		Assert::same(false, $off_grid['ok'], '3 is above the minimum but off the step grid');

		$defaults = QuantityPolicy::validate(1.0, array());
		Assert::same(true, $defaults['ok'], 'a product without rules accepts any positive quantity');
	},

	'no storefront surface re-implements the quantity rules' => static function (): void {
		$migrated = array(
			'catalog/controller/checkout/dockercart_checkout.php',
			'catalog/controller/checkout/cart.php',
			'catalog/controller/common/cart.php',
			'catalog/controller/product/product.php',
			'catalog/controller/account/wishlist.php',
			'catalog/controller/extension/module/dockercart_cfp_request.php',
			'system/library/dockercart/api/store_cart.php',
		);

		foreach ($migrated as $file) {
			$source = (string)file_get_contents(UPLOAD_DIR . '/' . $file);

			// A quantity may come from the database, but it may not be normalised,
			// clamped or formatted here — that is QuantityPolicy's job.
			Assert::notContains("number_format((float)$value, 2", $source, $file . ' must format quantities through QuantityPolicy');
			Assert::notContains("number_format((float)$quantity, 2", $source, $file . ' must format quantities through QuantityPolicy');
			Assert::notContains('$step_cents = (int)round', $source, $file . ' must check steps through QuantityPolicy');
		}
	},
);
