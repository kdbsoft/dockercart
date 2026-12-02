<?php
/**
 * The store's price-presentation rules, in one place.
 *
 * The same six decisions used to be written by hand on every surface that shows
 * a price (product page, product cards, category, search, cart, compare):
 *
 *  1. a product price is denominated in `oc_product.currency_id` and must be
 *     normalised to the store base currency before formatting
 *     (`Cart\Currency::convertProductPrice()`);
 *  2. `oc_product_special` yields `special = NULL` when there is none, and a
 *     special replaces the displayed price (the original stays struck through);
 *  3. the customer sees a price only when logged in or when the store allows
 *     guest prices (`config_customer_price`);
 *  4. tax is added on top of the stored amount when `config_tax` is on
 *     (`Tax::calculate($amount, $tax_class_id, $config_tax)`), and the tax amount
 *     itself is only shown in that mode;
 *  5. a product without a usable price is "call for price" — per-product
 *     `oc_product.call_for_price`, or the theme switch
 *     `dockercart_theme_call_for_price_status` treating a zero/hidden price as
 *     "ask us";
 *  6. availability: pre-order, out of stock, a quantity or a generic "in stock"
 *     (`config_stock_display`).
 *
 * They were duplicated 98 times as `$tax->calculate(...)` across 22 catalogue
 * controllers, so a rule change (or a bug) had to be found and fixed in all of
 * them — and they drifted (`ProductCards` ignored the call-for-price switch, the
 * comparison page treated `special = 0` differently from the block).
 *
 * The rules are **pure static functions** on purpose: they take plain values and
 * return plain values, so the test suite can pin the whole truth table without a
 * database, a session or a registry. Only `present()` touches the framework, and
 * it delegates every decision back to those statics — a caller never re-implements
 * a rule, it only maps the result to its own view data.
 *
 * @package    DockerCart
 * @subpackage Library
 */

declare(strict_types=1);

namespace Dockercart\Catalog;

final class PricePresenter {
	/** Availability states returned by `stockState()`. */
	public const STOCK_IN = 'in_stock';

	public const STOCK_QUANTITY = 'quantity';

	public const STOCK_PREORDER = 'preorder';

	public const STOCK_OUT = 'out_of_stock';

	/** @var \Registry */
	private $registry;

	/**
	 * @param \Registry|\stdClass $registry anything with a `get($key)`
	 */
	public function __construct($registry) {
		$this->registry = $registry;
	}

	// ────────────────────────────────────────────────────────────
	//  Pure rules (unit-tested, no framework)
	// ────────────────────────────────────────────────────────────

	/**
	 * Does the product carry an active special?
	 *
	 * `oc_product_special` is aggregated by the catalogue model into
	 * `special = NULL` when there is none, so `NULL` (and a missing key) means
	 * "no special". A numeric value — including `0` — is a special.
	 *
	 * @param mixed $special
	 * @return bool
	 */
	public static function hasSpecial($special): bool {
		if (!isset($special) || is_null($special) || $special === '') {
			return false;
		}

		return (float)$special >= 0;
	}

	/**
	 * Discount badge percentage, clamped to 0..100.
	 *
	 * A zero (or negative) original price has no meaningful percentage, so the
	 * badge is suppressed instead of dividing by it.
	 *
	 * @param float $base_price original price (base currency)
	 * @param float $unit_price price actually charged (base currency)
	 * @return int
	 */
	public static function discountPercent(float $base_price, float $unit_price): int {
		if ($base_price <= 0 || $unit_price >= $base_price) {
			return 0;
		}

		$percent = (int)round((1 - ($unit_price / $base_price)) * 100);

		return max(0, min(100, $percent));
	}

	/**
	 * May this visitor see prices at all?
	 *
	 * `$customer_logged` is taken loosely on purpose: `Cart\Customer::isLogged()`
	 * returns the customer id (int) or null, not a bool, and every caller in this
	 * project passes it straight through.
	 *
	 * @param mixed $customer_logged
	 * @param mixed $config_customer_price `config_customer_price` (0 = guests see prices)
	 * @return bool
	 */
	public static function isVisible($customer_logged, $config_customer_price): bool {
		return (bool)$customer_logged || !$config_customer_price;
	}

	/**
	 * Is this product "price on request"?
	 *
	 * The per-product flag always wins. The theme switch additionally treats a
	 * hidden price (guest, `config_customer_price`) or a non-positive amount as
	 * "ask us" — otherwise the table/card would advertise `0 ₴` and a cart button
	 * for something that cannot be bought.
	 *
	 * @param array<string, mixed> $product      product row (reads `call_for_price`)
	 * @param bool                 $price_hidden the formatted price is unavailable
	 * @param float                $base_price   normalised price
	 * @param mixed                $theme_switch `dockercart_theme_call_for_price_status`
	 * @return bool
	 */
	public static function callForPrice(array $product, bool $price_hidden, float $base_price, $theme_switch): bool {
		if (!empty($product['call_for_price'])) {
			return true;
		}

		if (!$theme_switch) {
			return false;
		}

		return $price_hidden || $base_price <= 0;
	}

	/**
	 * Availability state, before any localisation.
	 *
	 * A pre-order product is *not* out of stock (it can be bought), which is why
	 * the state is its own value and not a flag on `out_of_stock`.
	 *
	 * @param array<string, mixed> $product    product row (reads `preorder`)
	 * @param float                $quantity   effective quantity (variant wins over product)
	 * @param mixed                $config_stock_display show the number instead of "in stock"
	 * @return string one of the STOCK_* constants
	 */
	public static function stockState(array $product, float $quantity, $config_stock_display): string {
		if ($quantity > 0) {
			return $config_stock_display ? self::STOCK_QUANTITY : self::STOCK_IN;
		}

		return !empty($product['preorder']) ? self::STOCK_PREORDER : self::STOCK_OUT;
	}

	/**
	 * Is the availability buyable right now (in stock or pre-order)?
	 *
	 * @param string $stock_state
	 * @return bool
	 */
	public static function isBuyable(string $stock_state): bool {
		return $stock_state === self::STOCK_IN || $stock_state === self::STOCK_QUANTITY || $stock_state === self::STOCK_PREORDER;
	}

	/**
	 * Rating is only meaningful when reviews are enabled.
	 *
	 * @param mixed $config_review_status
	 * @return bool
	 */
	public static function showRating($config_review_status): bool {
		return (bool)$config_review_status;
	}

	// ────────────────────────────────────────────────────────────
	//  Storefront adapter
	// ────────────────────────────────────────────────────────────

	/**
	 * Everything a template needs to render one product's price.
	 *
	 * Amounts may be supplied explicitly — a configurable variant carries its own
	 * price/special, and the comparison page resolves them through
	 * `ProductPricingCalculator`. Two callers speak two different currencies and
	 * the difference is easy to get wrong, so it is explicit:
	 *
	 *  - **the product row is already in the base currency.**
	 *    `ModelCatalogProduct::normalizeProductRow()` normalises `price`/`special`
	 *    and still returns the raw `currency_id`, so converting them again would
	 *    halve or double a price for every product stored in another currency
	 *    (the old `ProductCards` did exactly that);
	 *  - `base` / `special` are amounts *in the currency named by* `currency_id`
	 *    (default: the product's own `oc_product.currency_id`) and are normalised
	 *    here — that is what `ProductPricingCalculator` returns;
	 *  - pass `currency_id => 0` with an override when those amounts are already
	 *    in the base currency.
	 *
	 * @param array<string, mixed> $product product row from the catalogue model
	 * @param array<string, mixed> $amounts optional `base`, `special`, `currency_id`,
	 *        `quantity` — variants override the product's own values
	 * @return array<string, mixed>
	 */
	/**
	 * Everything a template needs to render one product's price.
	 *
	 * Returned keys:
	 *  - `base_price` / `unit_price` — normalised to the store base currency;
	 *  - `unit_price_taxed` — the same charged amount with tax applied (float,
	 *    base currency) for JSON-LD and arithmetic;
	 *  - `has_special`, `discount_percent` — the badge;
	 *  - `price` / `special` — formatted strings, or `false` (hidden or CFP);
	 *  - `tax_amount` — formatted tax when prices exclude it, else `false`;
	 *  - `call_for_price`, `price_hidden`, `stock_state`, `buyable`, `stock_quantity`.
	 *
	 * @param array<string, mixed> $product product row from the catalogue model
	 * @param array<string, mixed> $amounts optional overrides, see above
	 * @return array<string, mixed>
	 */
	public function present(array $product, array $amounts = array()): array {
		$config = $this->registry->get('config');
		$currency = $this->registry->get('currency');
		$tax = $this->registry->get('tax');
		$session = $this->registry->get('session');
		$customer = $this->registry->get('customer');

		$currency_id = array_key_exists('currency_id', $amounts)
			? (int)$amounts['currency_id']
			: (isset($product['currency_id']) ? (int)$product['currency_id'] : 0);
		$tax_class_id = isset($product['tax_class_id']) ? (int)$product['tax_class_id'] : 0;

		// The product row is already normalised (see the class docblock); only an
		// explicitly supplied override is converted from its own currency.
		$base_price = array_key_exists('base', $amounts)
			? (float)$currency->convertProductPrice((float)$amounts['base'], $currency_id)
			: (float)($product['price'] ?? 0);

		$special_source = array_key_exists('special', $amounts) ? $amounts['special'] : ($product['special'] ?? null);
		$has_special = self::hasSpecial($special_source);
		$special_raw = 0.0;

		if ($has_special) {
			$special_raw = array_key_exists('special', $amounts)
				? (float)$currency->convertProductPrice((float)$special_source, $currency_id)
				: (float)$special_source;
		}

		$unit_price = $has_special ? $special_raw : $base_price;
		$quantity = array_key_exists('quantity', $amounts)
			? (float)$amounts['quantity']
			: (float)($product['quantity'] ?? 0);

		$session_currency = isset($session->data['currency']) ? (string)$session->data['currency'] : (string)$config->get('config_currency');
		$config_tax = $config->get('config_tax');

		$price_hidden = !self::isVisible($customer->isLogged(), $config->get('config_customer_price'));
		$call_for_price = self::callForPrice($product, $price_hidden, $base_price, $config->get('dockercart_theme_call_for_price_status'));

		if ($price_hidden || $call_for_price) {
			$price = false;
			$special = false;
		} else {
			$price = $currency->format($tax->calculate($base_price, $tax_class_id, $config_tax), $session_currency);

			$special = $has_special
				? $currency->format($tax->calculate($special_raw, $tax_class_id, $config_tax), $session_currency)
				: false;
		}

		$stock_state = self::stockState($product, $quantity, $config->get('config_stock_display'));

		return array(
			'base_price'       => $base_price,
			'unit_price'       => $unit_price,
			// The charged amount with tax applied, still a number: JSON-LD
			// (`schema_price`) and the cart need the value, not the formatted string.
			'unit_price_taxed' => (float)$tax->calculate($unit_price, $tax_class_id, $config_tax),
			// The original amount with tax applied (for "you save" arithmetic).
			'base_price_taxed' => (float)$tax->calculate($base_price, $tax_class_id, $config_tax),
			'has_special'      => $has_special,
			'discount_percent' => self::discountPercent($base_price, $unit_price),
			'price'            => $price,
			'special'          => $special,
			// The tax amount is only a separate line when prices exclude tax.
			'tax_amount'       => $config_tax ? $currency->format($unit_price, $session_currency) : false,
			'call_for_price'   => $call_for_price,
			'price_hidden'     => $price_hidden,
			'stock_quantity'   => $quantity,
			'stock_state'      => $stock_state,
			'buyable'          => self::isBuyable($stock_state),
		);
	}

	/**
	 * Apply the store's tax rule to an already-normalised amount.
	 *
	 * For the places that hold a **number** rather than a product row — variant
	 * prices, tier prices, price ranges — there is nothing to normalise and
	 * nothing to format: only the `config_tax` decision belongs here, so those
	 * sites stop re-deriving it (`docs` §29).
	 *
	 * `$rate_type` narrows the tax rates by their OpenCart type: `'P'` percentage
	 * only, `'F'` fixed only, `null` (default) every rate. Option **adjustments**
	 * pass `'P'` — a fixed rate is a per-order amount and would be counted once
	 * per option value, which is why the legacy option code filtered it out. That
	 * inconsistency with the product price itself is a known product decision,
	 * not an accident of this helper.
	 */
	public function taxedAmount(float $amount, int $tax_class_id, ?string $rate_type = null): float {
		$config = $this->registry->get('config');
		$tax = $this->registry->get('tax');

		if (!$config->get('config_tax')) {
			return $amount;
		}

		return (float)$tax->calculate($amount, $tax_class_id, $rate_type === null ? true : $rate_type);
	}

	/**
	 * Amounts for one **cart/order line**.
	 *
	 * A line amount is final: option costs, quantity discounts and BXGY are
	 * already inside `$line['price']`, and it is denominated in the session
	 * currency (the cart converted it). So only two rules apply here — tax and
	 * formatting — which is why the catalogue rules of `present()` (special,
	 * call-for-price, availability, base-currency normalisation) must **not** run
	 * on it. That is also why this is a sibling method and not a flag.
	 *
	 * @param array<string, mixed> $line     cart/order line (`price`, `tax_class_id`)
	 * @param float                $quantity
	 * @return array{unit_raw:float,unit_taxed:float,total_taxed:float,unit:string,total:string}
	 */
	public function lineAmounts(array $line, float $quantity = 1.0): array {
		$config = $this->registry->get('config');
		$tax = $this->registry->get('tax');
		$currency = $this->registry->get('currency');
		$session = $this->registry->get('session');

		$session_currency = isset($session->data['currency'])
			? (string)$session->data['currency']
			: (string)$config->get('config_currency');

		$unit_raw = (float)($line['price'] ?? 0);
		$unit_taxed = (float)$tax->calculate($unit_raw, (int)($line['tax_class_id'] ?? 0), $config->get('config_tax'));
		$total_taxed = $unit_taxed * $quantity;

		return array(
			'unit_raw'    => $unit_raw,
			'unit_taxed'  => $unit_taxed,
			'total_taxed' => $total_taxed,
			'unit'        => $currency->format($unit_taxed, $session_currency),
			'total'       => $currency->format($total_taxed, $session_currency),
		);
	}

	/**
	 * Map a stock state to a storefront label, with the language file's strings.
	 *
	 * @param string $stock_state one of the STOCK_* constants
	 * @param array<string, string> $texts `text_instock`, `text_out_of_stock`, `text_preorder`
	 * @param float  $quantity
	 * @return string|float the quantity when the store shows numbers
	 */
	public static function stockLabel(string $stock_state, array $texts, float $quantity) {
		switch ($stock_state) {
			case self::STOCK_QUANTITY:
				return $quantity;
			case self::STOCK_IN:
				return (string)($texts['text_instock'] ?? '');
			case self::STOCK_PREORDER:
				return (string)($texts['text_preorder'] ?? '');
			default:
				return (string)($texts['text_out_of_stock'] ?? '');
		}
	}
}
