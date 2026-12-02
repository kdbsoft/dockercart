<?php
/**
 * Price presentation rules (Dockercart\Catalog\PricePresenter).
 *
 * The same six decisions were written by hand on every surface that shows a
 * price (98 `$tax->calculate(...)` calls in 22 catalogue controllers), so this
 * suite pins the whole truth table:
 *
 *  - multi-currency: a product price is normalised to the base currency first,
 *    because `Currency::format()` treats its input as base currency;
 *  - `special` NULL means "no special", a number means "this is the charged price";
 *  - guests see prices only when the store allows it;
 *  - tax is added when `config_tax` is on and only then shown as a separate line;
 *  - "price on request" is the per-product flag OR the theme switch with a
 *    zero/hidden price;
 *  - availability: pre-order is not "out of stock", and the store may show a
 *    quantity instead of a generic "in stock".
 *
 * The pure rules are asserted directly; `present()` is asserted through a fake
 * registry (the test harness has no framework), which also proves that the
 * adapter only formats what the rules decided.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Catalog\PricePresenter;

/**
 * Minimal language stub: `Currency::format()` reads its decimal separators.
 */
final class PriceTestLanguage {
	public function get($key) {
		$map = array('decimal_point' => '.', 'thousand_point' => ',');

		return $map[$key] ?? '';
	}
}

/**
 * Tax stub: 20% on top when the store displays prices without tax.
 */
final class PriceTestTax {
	/**
	 * Mirrors Cart\Tax::calculate(). Class 1 is the plain 20% case used by the
	 * other cases; class 9 adds a fixed rate so the type filter (`'P'` / `'F'`)
	 * is observable.
	 */
	public function calculate($value, $tax_class_id, $calculate = true) {
		if (!$tax_class_id || !$calculate) {
			return $value;
		}

		$rates = ($tax_class_id === 9)
			? array('P' => (float)$value * 0.2, 'F' => 5.0)
			: array('P' => (float)$value * 0.2);

		$amount = 0.0;

		// Same conditions as Cart\Tax: anything that is not a type filter means
		// "every rate", and the filter is matched loosely (`'P'` / `'F'`).
		foreach ($rates as $type => $rate) {
			if ($calculate !== 'P' && $calculate !== 'F') {
				$amount += $rate;
			} elseif ($type === $calculate) {
				$amount += $rate;
			}
		}

		return (float)$value + $amount;
	}
}

/**
 * Customer stub.
 */
final class PriceTestCustomer {
	private $logged;

	public function __construct(bool $logged) {
		$this->logged = $logged;
	}

	public function isLogged() {
		return $this->logged;
	}
}

/**
 * Builds a registry around a `Cart\Currency` loaded from fake currency rows.
 *
 * @param array<string, mixed> $settings config values
 * @return \Registry
 */
$dc_registry = static function (array $settings, bool $logged = false) {
	$db = new FakeDb();

	// Currency::__construct() reads every row of `oc_currency`.
	$db->pushResult(array(
		array('currency_id' => 1, 'code' => 'USD', 'title' => 'US Dollar', 'symbol_left' => '$', 'symbol_right' => '', 'decimal_place' => 2, 'value' => 1.0),
		// Rate 2.0 => 1 EUR is worth 2 USD, so a EUR price halves when normalised.
		array('currency_id' => 2, 'code' => 'EUR', 'title' => 'Euro', 'symbol_left' => '', 'symbol_right' => '€', 'decimal_place' => 2, 'value' => 2.0),
	));

	$config = new Config();

	foreach ($settings as $key => $value) {
		$config->set($key, $value);
	}

	$session = new \stdClass();
	$session->data = array('currency' => 'USD');

	$registry = new Registry();
	$registry->set('db', $db);
	$registry->set('config', $config);
	$registry->set('language', new PriceTestLanguage());
	$registry->set('tax', new PriceTestTax());
	$registry->set('session', $session);
	$registry->set('customer', new PriceTestCustomer($logged));

	require_once DIR_SYSTEM . 'library/cart/currency.php';
	$registry->set('currency', new \Cart\Currency($registry));

	return $registry;
};

$dc_base_settings = static function (array $overrides = array()): array {
	return array_merge(array(
		'config_currency'                          => 'USD',
		'config_customer_price'                    => 0,
		'config_tax'                               => 0,
		'config_stock_display'                     => 0,
		'dockercart_theme_call_for_price_status'   => 0,
	), $overrides);
};

return array(
	'special is the charged price when it is a number' => static function (): void {
		// The catalogue model aggregates `oc_product_special` into `special`,
		// and reports "none" as NULL — never as 0 and never as a missing key.
		Assert::false(PricePresenter::hasSpecial(null), 'NULL means no special');
		Assert::false(PricePresenter::hasSpecial(''), 'an empty string means no special');

		Assert::true(PricePresenter::hasSpecial('1499.00'), 'a numeric special is a special');
		Assert::true(PricePresenter::hasSpecial(0), 'and so is a zero one (data anomaly, but not "none")');
	},

	'the discount badge never divides by a zero price' => static function (): void {
		Assert::same(25, PricePresenter::discountPercent(200.0, 150.0), '200 -> 150 is a quarter off');
		Assert::same(0, PricePresenter::discountPercent(0.0, 0.0), 'no base price, no badge');
		Assert::same(0, PricePresenter::discountPercent(100.0, 100.0), 'same price, no badge');
		Assert::same(0, PricePresenter::discountPercent(100.0, 120.0), 'a higher charge is not a discount');
		Assert::same(100, PricePresenter::discountPercent(100.0, 0.0), 'a free item is 100% off, not more');
	},

	'guests see prices only when the store allows it' => static function (): void {
		Assert::true(PricePresenter::isVisible(true, 1), 'a logged-in customer always sees prices');
		Assert::true(PricePresenter::isVisible(false, 0), 'guest prices are on by default');
		Assert::false(PricePresenter::isVisible(false, 1), 'config_customer_price hides prices from guests');
	},

	'price on request covers the product flag and the theme switch' => static function (): void {
		$flagged = array('call_for_price' => 1);
		$plain = array();

		Assert::true(PricePresenter::callForPrice($flagged, false, 100.0, 0), 'the per-product flag wins on its own');
		Assert::false(PricePresenter::callForPrice($plain, false, 100.0, 0), 'a normal price is a normal price');

		// The theme switch turns a zero or a hidden price into "ask us", but must
		// not touch a product that has a price.
		Assert::false(PricePresenter::callForPrice($plain, false, 100.0, 1), 'a visible price stays visible with the switch on');
		Assert::true(PricePresenter::callForPrice($plain, false, 0.0, 1), 'a zero price becomes "ask us"');
		Assert::true(PricePresenter::callForPrice($plain, false, -5.0, 1), 'a negative price too');
		Assert::true(PricePresenter::callForPrice($plain, true, 100.0, 1), 'a hidden price becomes "ask us"');
		Assert::false(PricePresenter::callForPrice($plain, true, 100.0, 0), 'with the switch off a hidden price is just hidden');
	},

	'availability: pre-order is not out of stock' => static function (): void {
		$product = array('preorder' => 0);
		$preorder = array('preorder' => 1);

		Assert::same(PricePresenter::STOCK_IN, PricePresenter::stockState($product, 5, 0), 'stock, store shows a label');
		Assert::same(PricePresenter::STOCK_QUANTITY, PricePresenter::stockState($product, 5, 1), 'stock, store shows the number');
		Assert::same(PricePresenter::STOCK_OUT, PricePresenter::stockState($product, 0, 0), 'nothing left');
		// A pre-order flag wins over the missing quantity: the product is orderable,
		// which is exactly why the state is separate from "out of stock". Both
		// existing renderers (cards and the comparison page) behave this way.
		Assert::same(PricePresenter::STOCK_PREORDER, PricePresenter::stockState($preorder, 0, 0), 'a pre-order is not out of stock');
		Assert::same(PricePresenter::STOCK_PREORDER, PricePresenter::stockState($preorder, 0, 1), 'and the stock display setting does not change that');
		Assert::same(PricePresenter::STOCK_IN, PricePresenter::stockState($preorder, 4, 0), 'a pre-order with stock on hand is simply in stock');

		Assert::true(PricePresenter::isBuyable(PricePresenter::STOCK_PREORDER), 'a pre-order product can be bought');
		Assert::true(PricePresenter::isBuyable(PricePresenter::STOCK_IN), 'in stock can be bought');
		Assert::false(PricePresenter::isBuyable(PricePresenter::STOCK_OUT), 'out of stock cannot');
	},

	'present() formats what the rules decided' => static function () use ($dc_registry, $dc_base_settings): void {
		$presenter = new PricePresenter($dc_registry($dc_base_settings()));
		$product = array('price' => 200.0, 'special' => null, 'currency_id' => 0, 'tax_class_id' => 0, 'quantity' => 3, 'preorder' => 0);

		$result = $presenter->present($product);

		Assert::same(200.0, (float)$result['base_price'], 'the base price is normalised to the base currency');
		Assert::false($result['has_special'], 'no special');
		Assert::same('$200.00', (string)$result['price'], 'the price is formatted in the session currency');
		Assert::false($result['special'], 'no struck-through price');
		Assert::same(0, (int)$result['discount_percent'], 'no badge');
		Assert::false($result['tax_amount'], 'no tax line when prices exclude tax is off');
		Assert::same(PricePresenter::STOCK_IN, (string)$result['stock_state'], 'in stock');
		Assert::true((bool)$result['buyable'], 'and buyable');

		$with_special = $presenter->present(array_merge($product, array('special' => '150.00')));
		Assert::true((bool)$with_special['has_special'], 'the special is detected');
		Assert::same('$150.00', (string)$with_special['special'], 'the special is the displayed price');
		Assert::same(25, (int)$with_special['discount_percent'], 'and the badge says 25% off');
		Assert::same(150.0, (float)$with_special['unit_price'], 'the charged amount is the special');
	},

	'a product row is already in the base currency' => static function () use ($dc_registry, $dc_base_settings): void {
		$presenter = new PricePresenter($dc_registry($dc_base_settings()));
		// `ModelCatalogProduct::normalizeProductRow()` normalises `price`/`special`
		// to the base currency and *still* returns the raw `currency_id`. Converting
		// the row again would halve (or double) the price of every product stored in
		// another currency — the old ProductCards copy did exactly that, and it only
		// stayed invisible because the demo catalogue is priced in one currency.
		$result = $presenter->present(array('price' => 100.0, 'special' => null, 'currency_id' => 2, 'tax_class_id' => 0, 'quantity' => 1));

		Assert::same(100.0, (float)$result['base_price'], 'a product-row amount is used as-is');
		Assert::same('$100.00', (string)$result['price'], 'and formatted once');

		// An override IS converted: that is the calculator's contract.
		$result = $presenter->present(array('price' => 100.0, 'currency_id' => 2, 'tax_class_id' => 0, 'quantity' => 1), array('base' => 100.0));

		Assert::same(50.0, (float)$result['base_price'], 'an override in the product currency is normalised');
	},

	'present() applies tax and the separate tax line' => static function () use ($dc_registry, $dc_base_settings): void {
		$presenter = new PricePresenter($dc_registry($dc_base_settings(array('config_tax' => 1))));
		$result = $presenter->present(array('price' => 100.0, 'special' => null, 'currency_id' => 0, 'tax_class_id' => 1, 'quantity' => 1));

		Assert::same('$120.00', (string)$result['price'], 'tax is added on top of the stored amount');
		Assert::same('$100.00', (string)$result['tax_amount'], 'and shown as its own line without tax added');
		// JSON-LD needs the number, not the string.
		Assert::same(120.0, (float)$result['unit_price_taxed'], 'the taxed unit price is exported as a number');
		Assert::same(120.0, (float)$result['base_price_taxed'], 'and so is the taxed original (for "you save")');
		$with_special_tax = $presenter->present(array('price' => 125.0, 'special' => '100.00', 'currency_id' => 0, 'tax_class_id' => 1, 'quantity' => 1));
		Assert::same(150.0, (float)$with_special_tax['base_price_taxed'], 'the original keeps its own taxed amount');

		$no_tax_class = $presenter->present(array('price' => 100.0, 'special' => null, 'currency_id' => 0, 'tax_class_id' => 0, 'quantity' => 1));
		Assert::same(100.0, (float)$no_tax_class['unit_price_taxed'], 'a tax-free product is not taxed');
	},

	'present() hides prices from guests and turns them into "on request"' => static function () use ($dc_registry, $dc_base_settings): void {
		$settings = $dc_base_settings(array('config_customer_price' => 1, 'dockercart_theme_call_for_price_status' => 1));

		$guest = new PricePresenter($dc_registry($settings, false));
		$result = $guest->present(array('price' => 100.0, 'special' => null, 'currency_id' => 0, 'tax_class_id' => 0, 'quantity' => 1));

		Assert::false($result['price'], 'a guest gets no price');
		Assert::true((bool)$result['price_hidden'], 'the price is reported as hidden');
		Assert::true((bool)$result['call_for_price'], 'and the CFP switch turns it into "ask us"');

		$member = new PricePresenter($dc_registry($settings, true));
		$result = $member->present(array('price' => 100.0, 'special' => null, 'currency_id' => 0, 'tax_class_id' => 0, 'quantity' => 1));

		Assert::same('$100.00', (string)$result['price'], 'a logged-in customer sees the price');
		Assert::false((bool)$result['call_for_price'], 'and it is not a request-only product');
	},

	'present() accepts variant amounts and a variant quantity' => static function () use ($dc_registry, $dc_base_settings): void {
		$presenter = new PricePresenter($dc_registry($dc_base_settings()));
		$product = array('price' => 200.0, 'special' => null, 'currency_id' => 0, 'tax_class_id' => 0, 'quantity' => 10);

		$result = $presenter->present($product, array('base' => 260.0, 'special' => 230.0, 'quantity' => 0));

		Assert::same(260.0, (float)$result['base_price'], 'the variant price wins over the product price');
		Assert::same(230.0, (float)$result['unit_price'], 'and so does the variant special');
		Assert::same(12, (int)$result['discount_percent'], 'the badge follows the variant amounts');
		Assert::same(PricePresenter::STOCK_OUT, (string)$result['stock_state'], 'the variant quantity decides availability');
		Assert::false((bool)$result['buyable'], 'a sold-out variant is not buyable');

		// The two callers of this override speak different currencies, so the
		// contract is explicit: amounts are in the product's currency unless
		// `currency_id => 0` says they are already base.
		$eur = array('price' => 200.0, 'special' => null, 'currency_id' => 2, 'tax_class_id' => 0, 'quantity' => 1);

		$from_calculator = $presenter->present($eur, array('base' => 100.0));
		Assert::same(50.0, (float)$from_calculator['base_price'], 'a calculator amount is converted from the product currency');

		$from_model = $presenter->present($eur, array('base' => 100.0, 'currency_id' => 0));
		Assert::same(100.0, (float)$from_model['base_price'], 'an already-normalised amount stays untouched');
	},

	'taxedAmount() applies the tax rule to a plain number' => static function () use ($dc_registry, $dc_base_settings): void {
		$presenter = new PricePresenter($dc_registry($dc_base_settings(array('config_tax' => 1))));
		Assert::same(120.0, $presenter->taxedAmount(100.0, 1), 'a taxed amount gains tax');
		Assert::same(100.0, $presenter->taxedAmount(100.0, 0), 'a tax-free class is untouched');

		$no_tax = new PricePresenter($dc_registry($dc_base_settings(array('config_tax' => 0))));
		Assert::same(100.0, $no_tax->taxedAmount(100.0, 1), 'config_tax = 0 disables the tax, whatever the class');
	},

	'taxedAmount() can narrow the rates by type (option adjustments)' => static function () use ($dc_registry, $dc_base_settings): void {
		// Tax class 9 carries one percentage rate (20%) and one fixed rate (5).
		$presenter = new PricePresenter($dc_registry($dc_base_settings(array('config_tax' => 1))));
		$amount = 100.0;

		Assert::same(125.0, $presenter->taxedAmount($amount, 9), 'no filter: every rate applies');
		Assert::same(120.0, $presenter->taxedAmount($amount, 9, 'P'), "'P' keeps the percentage rates only");
		Assert::same(105.0, $presenter->taxedAmount($amount, 9, 'F'), "'F' keeps the fixed rates only");
	},

	'lineAmounts() taxes and formats a cart line, nothing else' => static function () use ($dc_registry, $dc_base_settings): void {
		$presenter = new PricePresenter($dc_registry($dc_base_settings(array('config_tax' => 1))));

		// A line price is already final (options, quantity discount, BXGY) and is
		// in the session currency — the catalogue rules must not touch it.
		$line = array('price' => 100.0, 'tax_class_id' => 1, 'special' => 50.0, 'call_for_price' => 1, 'quantity' => 3, 'preorder' => 0);
		$amounts = $presenter->lineAmounts($line, 3.0);

		Assert::same(100.0, (float)$amounts['unit_raw'], 'the line amount is used as given (no conversion, no special)');
		Assert::same(120.0, (float)$amounts['unit_taxed'], 'tax is applied to the unit amount');
		Assert::same(360.0, (float)$amounts['total_taxed'], 'the total is unit x quantity');
		Assert::same('$120.00', (string)$amounts['unit'], 'the unit is formatted in the session currency');
		Assert::same('$360.00', (string)$amounts['total'], 'and so is the total');

		$tax_free = $presenter->lineAmounts(array('price' => 25.5, 'tax_class_id' => 0), 2.0);
		Assert::same(25.5, (float)$tax_free['unit_taxed'], 'a tax-free line is not taxed');
		Assert::same(51.0, (float)$tax_free['total_taxed'], 'and the total follows');
	},

	'stock labels come from the language file, numbers stay numbers' => static function (): void {
		$texts = array('text_instock' => 'In stock', 'text_out_of_stock' => 'Out of stock', 'text_preorder' => 'Pre-order');

		Assert::same('In stock', PricePresenter::stockLabel(PricePresenter::STOCK_IN, $texts, 5.0), 'in stock label');
		Assert::same('Pre-order', PricePresenter::stockLabel(PricePresenter::STOCK_PREORDER, $texts, 0.0), 'pre-order label');
		Assert::same('Out of stock', PricePresenter::stockLabel(PricePresenter::STOCK_OUT, $texts, 0.0), 'out of stock label');
		Assert::same(5.0, PricePresenter::stockLabel(PricePresenter::STOCK_QUANTITY, $texts, 5.0), 'the quantity is passed through raw');
	},

	'the storefront uses the presenter instead of its own copy' => static function (): void {
		// A debt guard: the rule set must not be re-implemented next to the class.
		// The budget can only go down — a new raw `$tax->calculate(` call in the
		// catalogue means the author skipped the presenter.
		$migrated = array(
			'catalog/controller/product/compare.php',
			'catalog/controller/extension/module/dockercart_compare.php',
			'catalog/controller/extension/module/featured.php',
			'catalog/controller/extension/module/bestseller.php',
			'catalog/controller/extension/module/latest.php',
			'catalog/controller/extension/module/special.php',
			'catalog/controller/product/category.php',
			'catalog/controller/product/search.php',
			'catalog/controller/product/manufacturer.php',
			'catalog/controller/product/special.php',
			'catalog/controller/product/new_arrivals.php',
			'catalog/controller/checkout/cart.php',
			'catalog/controller/checkout/confirm.php',
			'catalog/controller/common/cart.php',
			'catalog/controller/extension/module/dockercart_search.php',
			'catalog/controller/checkout/dockercart_checkout.php',
			'catalog/controller/account/viewed.php',
			'catalog/controller/blog/post.php',
		);

		foreach ($migrated as $file) {
			$source = (string)file_get_contents(UPLOAD_DIR . '/' . $file);

			Assert::notContains('tax->calculate(', $source, $file . ' must format prices through PricePresenter');
			// Availability is part of the same decision: a file that asks the
			// presenter for a price must not re-derive the stock label either.
			Assert::notContains('config_stock_display', $source, $file . ' must take availability from PricePresenter');
			Assert::notContains('convertProductPrice(', $source, $file . ' must normalise prices through PricePresenter');
		}

		$cards = (string)file_get_contents(UPLOAD_DIR . '/system/library/dockercart/catalog/product_cards.php');
		Assert::contains('PricePresenter', $cards, 'the shared card presenter delegates to the rules');

		$block = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/product.php');
		Assert::contains('PricePresenter::callForPrice', $block, 'the comparison block asks the rule instead of copying it');

		// Remaining debt: files that still compute a price by hand. The list may
		// shrink, never grow (see docs/guide.md §29).
		$debt = 0;

		foreach (glob(UPLOAD_DIR . '/catalog/controller/{,*/,*/*/}*.php', GLOB_BRACE) as $file) {
			$debt += substr_count((string)file_get_contents($file), 'tax->calculate(');
		}

		Assert::true($debt <= PricePresenterTestBudget::MAX_RAW_PRICE_CALLS, 'raw price computation grew: ' . $debt . ' (budget ' . PricePresenterTestBudget::MAX_RAW_PRICE_CALLS . ')');

		// Should the budget ever go down, fail loudly so the constant is updated.
		Assert::true($debt >= PricePresenterTestBudget::MAX_RAW_PRICE_CALLS - 2, 'budget is stale: ' . $debt . ' raw calls left, budget ' . PricePresenterTestBudget::MAX_RAW_PRICE_CALLS);
	},
);

/**
 * The current technical debt, in raw `$tax->calculate(` calls under
 * `upload/catalog/controller`. Lower it whenever a surface is migrated to
 * `Dockercart\Catalog\PricePresenter` (docs/guide.md §29).
 */
final class PricePresenterTestBudget {
	public const MAX_RAW_PRICE_CALLS = 0;
}
