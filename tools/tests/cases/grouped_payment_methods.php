<?php
/**
 * Grouped payment methods: one optional contract, no extension name in the core.
 *
 * A payment extension may split one gateway into several checkout methods
 * (`gateway.card`, `gateway.applePay`, …). The core learns that list from an
 * optional public `getCheckoutMethods()` on the extension's admin model and the
 * per-method stock hold window from the `reserve_minutes` quote field — this
 * case guards the library, the override resolution, the TTL resolver and the
 * architectural rule that no module name remains in the payment paths. Its
 * guard map is also the single place where the shipping paths are registered
 * (`Dockercart\ShippingMethods`, phase 2), so the whole checkout side is held
 * to the same rule.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

if (!class_exists('Proxy', false)) {
	require_once DIR_SYSTEM . 'engine/proxy.php';
}

/**
 * Stand-in for `Loader`: publishes a proxy for the extensions the fixture
 * knows about, exactly like `Loader::model()` (public methods become dynamic
 * proxy properties, so `property_exists()` is the only usable detection).
 */
final class GroupedPaymentTestLoader {
	/** @var Registry */
	private Registry $registry;

	/** @var array<string, array<int, array<string, mixed>>|null> */
	public array $models = [];

	/** @var array<int, string> */
	public array $routes = [];

	public function __construct(Registry $registry) {
		$this->registry = $registry;
	}

	public function model(string $route) {
		$this->routes[] = $route;

		$extension = str_starts_with($route, 'extension/payment/')
			? substr($route, strlen('extension/payment/'))
			: $route;

		if (!array_key_exists($extension, $this->models)) {
			throw new \Exception('Error: Could not load model ' . $route . '!');
		}

		$rows = $this->models[$extension];
		$proxy = new Proxy();

		if ($rows !== null) {
			// `Proxy::__call()` forwards the call arguments as the first
			// parameter, exactly like `Loader::callback()` expects.
			$proxy->getCheckoutMethods = static function ($args = []) use ($rows): array {
				return $rows;
			};
		}

		$this->registry->set('model_extension_payment_' . $extension, $proxy);
	}
}

/**
 * @param array<string, array<int, array<string, mixed>>|null> $models
 * @return array{0: Registry, 1: GroupedPaymentTestLoader}
 */
function grouped_payment_registry(array $models = [], array $settings = []): array {
	$config = new Config();

	foreach ($settings as $key => $value) {
		$config->set($key, $value);
	}

	$registry = new Registry();
	$registry->set('config', $config);

	$loader = new GroupedPaymentTestLoader($registry);
	$loader->models = $models;

	$registry->set('load', $loader);

	return [$registry, $loader];
}

function grouped_payment_methods(array $models = [], array $settings = []): \Dockercart\PaymentMethods {
	[$registry] = grouped_payment_registry($models, $settings);

	return new \Dockercart\PaymentMethods($registry);
}

return [
	'methods: the admin hook is read through the proxy and normalised' => static function (): void {
		$library = grouped_payment_methods([
			'gateway' => [
				['code' => 'gateway.card', 'title' => 'Card', 'description' => 'Visa / Mastercard'],
				['code' => 'gateway.applePay', 'title' => 'Apple Pay'],
				// Empty title falls back to the extension's heading title.
				['code' => 'gateway.googlePay', 'title' => '   '],
				// A foreign code, an empty code and a duplicate never get in.
				['code' => 'other.card', 'title' => 'Foreign'],
				['code' => '', 'title' => 'No code'],
				['title' => 'Missing code'],
				['code' => 'gateway.card', 'title' => 'Second card'],
			],
		]);

		$methods = $library->methods('gateway', 'Gateway');

		Assert::same(['gateway.card', 'gateway.applePay', 'gateway.googlePay'], array_keys($methods));
		Assert::same('Card', $methods['gateway.card']['title']);
		Assert::same('Visa / Mastercard', $methods['gateway.card']['description']);
		Assert::same('Gateway', $methods['gateway.googlePay']['title'], 'an empty title falls back to the extension title');
		Assert::same('', $methods['gateway.applePay']['description']);
	},

	'methods: cache is per extension, title and language' => static function (): void {
		$library = grouped_payment_methods([
			'gateway' => [
				['code' => 'gateway.card', 'title' => 'Card'],
			],
		]);

		$first = $library->methods('gateway', 'Gateway', 1);
		$second = $library->methods('gateway', 'Gateway', 1);

		Assert::same($first, $second);
		Assert::same(1, count($library->methods('gateway', 'Gateway', 2)), 'another language is a separate cache entry');
	},

	'methods: no hook, an unknown model and a throwing loader all yield []' => static function (): void {
		$without_hook = grouped_payment_methods([
			'flat' => null,
		]);

		Assert::same([], $without_hook->methods('flat', 'Flat'));

		$missing = grouped_payment_methods([]);

		Assert::same([], $missing->methods('missing', 'Missing'));
	},

	'method: the stored full code finds its row, a plain extension code does not' => static function (): void {
		$library = grouped_payment_methods([
			'gateway' => [
				['code' => 'gateway.card', 'title' => 'Card'],
				['code' => 'gateway.applePay', 'title' => 'Apple Pay'],
			],
		]);

		Assert::same('Apple Pay', $library->method('gateway.applePay')['title']);
		Assert::same(null, $library->method('gateway'));
		Assert::same(null, $library->method('gateway.unknown'));
		Assert::same(null, $library->method('other.card'));
	},

	'wiring: the universal payment module publishes the hook on both models' => static function (): void {
		foreach (['admin', 'catalog'] as $app) {
			$source = repo_file('upload/' . $app . '/model/extension/payment/dockercart_universal.php');

			Assert::contains('getCheckoutMethods(int $language_id = 0)', $source, $app . ': the order localizer needs the same list in the panel and on the storefront');
		}
	},

	'override: the full method code wins, the extension code is the fallback' => static function (): void {
		$MethodOverride = \Dockercart\Checkout\MethodOverride::class;

		$overrides = [
			'gateway.applePay' => [
				'enabled'     => 1,
				'title'       => ['en-gb' => 'Apple Pay (custom)'],
				'description' => ['en-gb' => 'One-tap with Face ID'],
			],
			'gateway' => [
				'enabled'     => 1,
				'title'       => ['en-gb' => 'Gateway'],
				'description' => ['en-gb' => 'Pay with the gateway'],
			],
		];

		$methods = $MethodOverride::payment([
			'gateway.applePay' => ['title' => 'Apple Pay', 'description' => 'Raw'],
			'gateway.card'     => ['title' => 'Card', 'description' => 'Raw'],
			'flat'             => ['title' => 'Flat'],
		], $overrides, 'en-gb');

		Assert::same('Apple Pay (custom)', $methods['gateway.applePay']['title'], 'the full-code key wins for its own method');
		Assert::same('One-tap with Face ID', $methods['gateway.applePay']['description']);
		Assert::same('Gateway', $methods['gateway.card']['title'], 'a method without its own override inherits the extension rename');
		Assert::same('Pay with the gateway', $methods['gateway.card']['description']);
		Assert::same('Flat', $methods['flat']['title'], 'another extension is untouched');
	},

	'override: a disabled full-code entry keeps the extension rename' => static function (): void {
		$MethodOverride = \Dockercart\Checkout\MethodOverride::class;

		$overrides = [
			'gateway.applePay' => [
				'enabled' => 0,
				'title'   => ['en-gb' => 'Hidden'],
			],
			'gateway' => [
				'enabled' => 1,
				'title'   => ['en-gb' => 'Gateway'],
			],
		];

		$methods = $MethodOverride::payment([
			'gateway.applePay' => ['title' => 'Apple Pay'],
		], $overrides, 'en-gb');

		Assert::same('Gateway', $methods['gateway.applePay']['title']);
	},

	'override: the legacy plain-string title still works at both levels' => static function (): void {
		$MethodOverride = \Dockercart\Checkout\MethodOverride::class;

		$methods = $MethodOverride::payment([
			'gateway.card'     => ['title' => 'Card'],
			'gateway.applePay' => ['title' => 'Apple Pay'],
		], [
			'gateway.card' => ['enabled' => 1, 'title' => 'Old style card'],
			'gateway'      => ['enabled' => '1', 'title' => 'Old style gateway'],
		], 'de-de');

		Assert::same('Old style card', $methods['gateway.card']['title'], 'the full-code legacy title wins');
		Assert::same('Old style gateway', $methods['gateway.applePay']['title']);
	},

	'ttl: reserve_minutes on the quote overrides the store-wide window' => static function (): void {
		require_once DIR_SYSTEM . 'library/dockercart_stock_reservation.php';

		[$registry] = grouped_payment_registry([], ['config_stock_reserve_minutes' => 30]);
		$reservation = new \DockercartStockReservation($registry);

		Assert::same(30, $reservation->resolveTtlMinutes([]), 'a method without the field uses the global window');
		Assert::same(30, $reservation->resolveTtlMinutes(['reserve_minutes' => null]), 'null means the global window');
		Assert::same(0, $reservation->resolveTtlMinutes(['reserve_minutes' => 0]), '0 means do not hold');
		Assert::same(15, $reservation->resolveTtlMinutes(['reserve_minutes' => '15']));
		Assert::same(30, $reservation->resolveTtlMinutes(['reserve_minutes' => '']), 'an empty value means the global window');
		Assert::same(30, $reservation->resolveTtlMinutes(null), 'a missing/non-array session method uses the global window');
		Assert::same(45, $reservation->resolveTtlMinutes([], 45), 'an explicit default wins over the setting');
		Assert::same(0, $reservation->resolveTtlMinutes(['reserve_minutes' => 0], 45), 'the method value wins over the default');
	},

	'architecture: no extension name remains in the core checkout paths' => static function (): void {
		$forbidden = ['dockercart_universal', 'dockercart_wayforpay', 'paypal_express', 'liqpay', 'portmone', 'stripe'];

		$guarded = [
			'system/library/dockercart/payment_methods.php'             => $forbidden,
			'system/library/dockercart/shipping_methods.php'            => $forbidden,
			'system/library/dockercart_stock_reservation.php'           => $forbidden,
			'system/library/dockercart/checkout/method_override.php'    => $forbidden,
			'system/library/dockercart/api/store_methods.php'           => $forbidden,
			'system/library/dockercart/api/store_checkout.php'          => $forbidden,
			'system/library/order_localizer.php'                        => $forbidden,
			'catalog/model/catalog/product_method.php'                  => $forbidden,
			'catalog/model/checkout/dockercart_checkout.php'            => $forbidden,
			'catalog/controller/checkout/dockercart_checkout.php'       => $forbidden,
			'admin/controller/sale/order.php'                           => $forbidden,
			'admin/controller/sale/order_detail.php'                    => $forbidden,
			'admin/model/sale/order.php'                                => $forbidden,
			'admin/controller/extension/module/dockercart_checkout.php' => $forbidden,
		];

		foreach ($guarded as $relative => $needles) {
			$source = repo_file('upload/' . $relative);

			foreach ($needles as $needle) {
				Assert::notContains($needle, $source, $relative . ' must not name an extension');
			}
		}
	},
];
