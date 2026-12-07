<?php
declare(strict_types=1);

namespace Dockercart\Checkout;

/**
 * Reward points a customer may spend on the current cart.
 *
 * The rule was written twice — once in the one-page checkout's JSON endpoint
 * (`checkout/dockercart_checkout/reward`) and once inline on the cart page — and
 * both places also had to agree with `extension/total/reward`, which computes the
 * discount from `session[reward] / points_total`. Two copies of "the maximum is
 * min(balance, cart points)" is how a customer gets an «Maximum points you can use
 * is 350» message and then a 0 ₴ discount.
 *
 * Pure arithmetic, so the whole truth table is cheap to pin in
 * `tools/tests/cases/cart_ajax.php`.
 */
final class Reward {
	/**
	 * Points the cart is worth: the sum of every line's `points` (Cart::getProducts()
	 * already multiplies the product's points by its quantity).
	 *
	 * @param array<int,array<string,mixed>> $cart_products
	 */
	public static function pointsTotal(array $cart_products): int {
		$points_total = 0;

		foreach ($cart_products as $product) {
			$points_total += (int)($product['points'] ?? 0);
		}

		return $points_total;
	}

	/**
	 * The most points that actually change the totals: the customer's balance, but
	 * never more than the cart can absorb. Zero means "reward points are off the
	 * table" (guest, empty cart, no product earns points).
	 *
	 * @param array<int,array<string,mixed>> $cart_products
	 */
	public static function maximum(int $balance, array $cart_products): int {
		if ($balance <= 0) {
			return 0;
		}

		return min($balance, self::pointsTotal($cart_products));
	}
}
