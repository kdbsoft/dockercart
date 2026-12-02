<?php
declare(strict_types=1);

namespace Dockercart\Catalog;

/**
 * Minimum / step / rounding rules for a product quantity.
 *
 * These rules were copy-pasted into the one-page checkout, the cart drawer, the
 * cart page, the product page, the wishlist, the CFP request form, the API
 * payload and the API cart — each with its own idea of what `1,5` means and
 * whether a step of `0,5` accepts `1,25`. The rule itself is tiny and pure, so
 * it lives here once (docs §29 has the sibling story for prices).
 *
 * Everything is expressed **in cents** internally: comparing floats with `%`
 * silently fails for steps like `0.1` (`1.5 % 0.1` is not `0`).
 */
final class QuantityPolicy {
	/** Quantities are money-sized: two decimals, then rounded. */
	public const PRECISION = 2;

	/**
	 * Parse an operator/customer supplied quantity.
	 *
	 * A comma is a decimal separator in every locale this store ships, so it is
	 * normalised *before* the numeric check — `is_numeric('1,5')` is false.
	 */
	public static function normalize($value, float $default = 1.0): float {
		$normalized = str_replace(',', '.', trim((string)$value));

		if (!is_numeric($normalized)) {
			return round($default, self::PRECISION);
		}

		return round((float)$normalized, self::PRECISION);
	}

	/**
	 * The smallest orderable quantity; a missing or nonsense value means 1.
	 *
	 * @param array<string, mixed> $product
	 */
	public static function minimum(array $product): float {
		$minimum = isset($product['minimum']) ? (float)$product['minimum'] : 1.0;

		return round($minimum > 0 ? $minimum : 1.0, self::PRECISION);
	}

	/**
	 * The increment a quantity must land on; a missing or nonsense value means 1.
	 *
	 * @param array<string, mixed> $product
	 */
	public static function step(array $product): float {
		$step = isset($product['quantity_step']) ? (float)$product['quantity_step'] : 1.0;

		return round($step > 0 ? $step : 1.0, self::PRECISION);
	}

	/**
	 * Is `$quantity` a whole multiple of `$step`?
	 *
	 * A non-positive step is never satisfiable — refuse it instead of accepting
	 * every quantity (`% 0` would be a division by zero anyway).
	 */
	public static function isByStep(float $quantity, float $step): bool {
		$quantity_cents = (int)round($quantity * 100);
		$step_cents = (int)round($step * 100);

		if ($step_cents <= 0) {
			return false;
		}

		return $quantity_cents % $step_cents === 0;
	}

	/**
	 * Human-readable quantity: `2`, `1.5`, `0.25` — no trailing zeros.
	 */
	public static function format(float $quantity): string {
		$formatted = number_format($quantity, self::PRECISION, '.', '');

		return rtrim(rtrim($formatted, '0'), '.');
	}

	/**
	 * Raise a requested quantity to something orderable: at least the minimum and
	 * snapped **up** to the next step. Used where the customer cannot be asked
	 * (one-click add, API), while interactive forms use `validate()` and show an
	 * error instead of silently changing the number.
	 *
	 * @param array<string, mixed> $product
	 */
	public static function clamp(float $quantity, array $product): float {
		$minimum = self::minimum($product);
		$step = self::step($product);

		$quantity = max($quantity, $minimum);

		if ($step > 0) {
			$steps = (int)ceil(round($quantity * 100, 6) / round($step * 100, 6));

			$quantity = $steps * $step;
		}

		// Snapping up may land just below the minimum when the minimum itself is
		// not on the step grid — the minimum always wins.
		return round(max($quantity, $minimum), self::PRECISION);
	}

	/**
	 * Validate an explicit request.
	 *
	 * @param array<string, mixed> $product
	 * @return array{ok: bool, minimum: float, step: float}
	 */
	public static function validate(float $quantity, array $product): array {
		$minimum = self::minimum($product);
		$step = self::step($product);

		return array(
			'ok'      => $quantity >= $minimum && self::isByStep($quantity, $step),
			'minimum' => $minimum,
			'step'    => $step,
		);
	}
}
