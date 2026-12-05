<?php
/**
 * Grouped shipping methods: one optional contract, no extension name in the core.
 *
 * A shipping extension may split one module into several quotes
 * (`gateway.standard`, `gateway.express`, …). The core learns that list from an
 * optional public `getCheckoutQuotes()` on the extension's admin model, the
 * per-order recalculation from an optional public `getQuoteForOrder()`, and the
 * order localizer resolves the stored quote through the same rows — this case
 * guards the library, the order-total hook and the localizer.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

if (!class_exists('Proxy', false)) {
	require_once DIR_SYSTEM . 'engine/proxy.php';
}

/**
 * Stand-in for `Loader`: publishes a proxy with only the hooks the fixture
 * declares, exactly like `Loader::model()` (public methods become dynamic proxy
 * properties, so `property_exists()` is the only usable detection).
 */
final class GroupedShippingTestLoader {
	/** @var Registry */
	private Registry $registry;

	/** @var array<string, array<int, array<string, mixed>>|null> */
	public array $quotes = [];

	/** @var array<string, callable> */
	public array $quote_for_order = [];

	public function __construct(Registry $registry) {
		$this->registry = $registry;
	}

	public function model(string $route) {
		$extension = str_starts_with($route, 'extension/shipping/')
			? substr($route, strlen('extension/shipping/'))
			: $route;

		if (!array_key_exists($extension, $this->quotes) && !isset($this->quote_for_order[$extension])) {
			throw new \Exception('Error: Could not load model ' . $route . '!');
		}

		$proxy = new Proxy();

		if (array_key_exists($extension, $this->quotes) && $this->quotes[$extension] !== null) {
			$rows = $this->quotes[$extension];

			$proxy->getCheckoutQuotes = static function (array $args = []) use ($rows): array {
				return $rows;
			};
		}

		if (isset($this->quote_for_order[$extension])) {
			$callback = $this->quote_for_order[$extension];

			// `Proxy::__call()` forwards the call arguments as the first
			// parameter, exactly like `Loader::callback()` expects.
			$proxy->getQuoteForOrder = static function (array $args = []) use ($callback) {
				return $callback(...$args);
			};
		}

		$this->registry->set('model_extension_shipping_' . $extension, $proxy);
	}
}

/**
 * @param array<string, array<int, array<string, mixed>>|null> $quotes
 * @param array<string, callable> $quote_for_order
 * @return array{0: Registry, 1: GroupedShippingTestLoader}
 */
function grouped_shipping_registry(array $quotes = [], array $quote_for_order = [], array $settings = []): array {
	$config = new Config();

	foreach ($settings as $key => $value) {
		$config->set($key, $value);
	}

	$registry = new Registry();
	$registry->set('config', $config);

	$loader = new GroupedShippingTestLoader($registry);
	$loader->quotes = $quotes;
	$loader->quote_for_order = $quote_for_order;

	$registry->set('load', $loader);

	return [$registry, $loader];
}

function grouped_shipping_methods(array $quotes = [], array $quote_for_order = []): \Dockercart\ShippingMethods {
	[$registry] = grouped_shipping_registry($quotes, $quote_for_order);

	return new \Dockercart\ShippingMethods($registry);
}

return [
	'quotes: the admin hook is read through the proxy and normalised' => static function (): void {
		$library = grouped_shipping_methods([
			'gateway' => [
				['code' => 'gateway.standard', 'title' => 'Standard', 'description' => '4–5 days', 'delivery_time' => '4–5 days'],
				['code' => 'gateway.express', 'title' => 'Express'],
				// Empty title falls back to the extension's heading title.
				['code' => 'gateway.pickup', 'title' => '   '],
				// A foreign code, an empty code and a duplicate never get in.
				['code' => 'other.standard', 'title' => 'Foreign'],
				['code' => '', 'title' => 'No code'],
				['title' => 'Missing code'],
				['code' => 'gateway.standard', 'title' => 'Second standard'],
			],
		]);

		$quotes = $library->quotes('gateway', 'Gateway');

		Assert::same(['gateway.standard', 'gateway.express', 'gateway.pickup'], array_keys($quotes));
		Assert::same('Standard', $quotes['gateway.standard']['title']);
		Assert::same('4–5 days', $quotes['gateway.standard']['description']);
		Assert::same('4–5 days', $quotes['gateway.standard']['delivery_time']);
		Assert::same('Gateway', $quotes['gateway.pickup']['title'], 'an empty title falls back to the extension title');
		Assert::same('', $quotes['gateway.express']['delivery_time']);
	},

	'quotes: no hook and an unknown model both yield []' => static function (): void {
		[$registry] = grouped_shipping_registry(['flat' => null]);

		Assert::same([], (new \Dockercart\ShippingMethods($registry))->quotes('flat', 'Flat'));
		Assert::same([], (new \Dockercart\ShippingMethods($registry))->quotes('missing', 'Missing'));
	},

	'quote: the stored full code finds its row, a plain extension code does not' => static function (): void {
		$library = grouped_shipping_methods([
			'gateway' => [
				['code' => 'gateway.standard', 'title' => 'Standard', 'delivery_time' => '4–5 days'],
				['code' => 'gateway.express', 'title' => 'Express'],
			],
		]);

		Assert::same('Standard', $library->quote('gateway.standard')['title']);
		Assert::same('4–5 days', $library->quote('gateway.standard')['delivery_time']);
		Assert::same(null, $library->quote('gateway'));
		Assert::same(null, $library->quote('gateway.unknown'));
		Assert::same(null, $library->quote('other.standard'));
	},

	'wiring: the universal shipping module publishes the hooks on both models' => static function (): void {
		foreach (['admin', 'catalog'] as $app) {
			$source = repo_file('upload/' . $app . '/model/extension/shipping/dockercart_universal.php');

			Assert::contains('getCheckoutQuotes(int $language_id = 0)', $source, $app . ': the order localizer needs the same list in the panel and on the storefront');
		}

		$admin = repo_file('upload/admin/model/extension/shipping/dockercart_universal.php');
		Assert::contains('getQuoteForOrder(array $order_info, float $subtotal, float $weight)', $admin, 'the order editor recalculates through this hook');
	},

	'quoteForOrder: the optional hook returns the normalized cost and title' => static function (): void {
		$received = [];

		$library = grouped_shipping_methods([], [
			'gateway' => static function (array $order_info, float $subtotal, float $weight) use (&$received): array {
				$received = [$order_info, $subtotal, $weight];

				return ['cost' => '12.50', 'title' => 'Express (2 days)'];
			},
		]);

		$order = ['shipping_code' => 'gateway.express', 'shipping_country_id' => 220, 'shipping_zone_id' => 0];
		$quote = $library->quoteForOrder('gateway.express', $order, 100.0, 2.5);

		Assert::same(['cost' => 12.5, 'title' => 'Express (2 days)'], $quote);
		Assert::same($order, $received[0], 'the order row is passed through untouched');
		Assert::same(100.0, $received[1], 'the subtotal is in the store currency');
		Assert::same(2.5, $received[2], 'the weight is in the store weight class');
	},

	'quoteForOrder: null cost, a broken answer and missing hooks are handled' => static function (): void {
		$library = grouped_shipping_methods([], [
			'gateway' => static function (): array {
				return ['cost' => null, 'title' => 'Free pickup'];
			},
			'broken'  => static function (): string {
				return 'not a quote';
			},
		]);

		Assert::same(['cost' => null, 'title' => 'Free pickup'], $library->quoteForOrder('gateway.pickup', [], 10.0, 1.0));
		Assert::same(null, $library->quoteForOrder('broken.quote', [], 10.0, 1.0), 'a non-array answer is ignored');
		Assert::same(null, $library->quoteForOrder('flat.flat', [], 10.0, 1.0), 'a module without the hook keeps today behaviour');
		Assert::same(null, $library->quoteForOrder('missing.quote', [], 10.0, 1.0));
	},

	'order localizer: the quote title and delivery time replace the stored snapshot' => static function (): void {
		require_once DIR_SYSTEM . 'library/order_localizer.php';

		[$registry] = grouped_shipping_registry([
			'gateway' => [
				['code' => 'gateway.standard', 'title' => 'Standard', 'delivery_time' => '4–5 days'],
				['code' => 'gateway.pickup', 'title' => 'Pickup', 'delivery_time' => ''],
			],
		], [], ['config_language_id' => 2]);

		$localizer = new \OrderLocalizer($registry);

		Assert::same(
			'Standard (4–5 days)',
			$localizer->shippingMethodTitle(['shipping_code' => 'gateway.standard', 'shipping_method' => 'Stored']),
			'the delivery time keeps its parentheses, exactly like the checkout quote'
		);
		Assert::same(
			'Pickup',
			$localizer->shippingMethodTitle(['shipping_code' => 'gateway.pickup', 'shipping_method' => 'Stored'])
		);
		Assert::same(
			'Stored',
			$localizer->shippingMethodTitle(['shipping_code' => 'gateway.unknown', 'shipping_method' => 'Stored']),
			'an unknown quote falls back to the stored snapshot'
		);
		Assert::same(
			'Stored',
			$localizer->shippingMethodTitle(['shipping_code' => '', 'shipping_method' => 'Stored'])
		);

		// The extension declares the quote but not in this language.
		[$registry] = grouped_shipping_registry([
			'gateway' => [
				['code' => 'gateway.standard', 'title' => '', 'delivery_time' => '4–5 days'],
			],
		], [], ['config_language_id' => 2]);

		Assert::same(
			'Stored',
			(new \OrderLocalizer($registry))->shippingMethodTitle(['shipping_code' => 'gateway.standard', 'shipping_method' => 'Stored']),
			'an empty title must not erase the stored snapshot'
		);
	},
];
