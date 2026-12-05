<?php
/**
 * DockerCart Checkout method-name overrides reach every surface that names a
 * method — the one-page checkout *and* the product page.
 *
 * The checkout settings (`module_dockercart_checkout_shipping_override`,
 * `module_dockercart_checkout_payment_override`) let the operator rename a
 * shipping quote, a single payment method or a whole payment extension per
 * language. The product page asks `ModelCheckoutDockercartCheckout`, so the
 * rules live in `Dockercart\Checkout\MethodOverride`, the model applies them,
 * and the checkout controller no longer carries its own copy (a second
 * implementation is how the product page printed raw titles while the checkout
 * printed the custom ones).
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

final class CheckoutOverrideTestSession {
	/** @var array<string, mixed> */
	public array $data = [];
}

final class CheckoutOverrideTestCart {
	public function getTaxes() {
		return [];
	}

	public function getTotal() {
		return 100.0;
	}

	public function hasRecurringProducts() {
		return false;
	}
}

/**
 * Stand-in for `ModelSettingExtension`: extension rows per type, because the
 * checkout model asks for `shipping` and `payment` in the same instance.
 */
final class CheckoutOverrideTestExtensions {
	/** @var array<string, array<int, array<string, mixed>>> */
	public array $rows = ['shipping' => [], 'payment' => []];

	public function getExtensions($type) {
		return $this->rows[$type] ?? [];
	}
}

final class CheckoutOverrideTestShippingModel {
	/** @var array<string, mixed> */
	public array $quote = [];

	/** @var array<int, array<string, mixed>> */
	public array $calls = [];

	public function getQuote($address) {
		$this->calls[] = $address;

		return $this->quote;
	}
}

final class CheckoutOverrideTestPaymentModel {
	/** @var array<string, mixed>|null */
	public $method = null;

	/** @var array<int, array<string, mixed>> */
	public array $calls = [];

	public function getMethod($address, $total) {
		$this->calls[] = ['address' => $address, 'total' => $total];

		return $this->method;
	}
}

/**
 * A registry wired to fake extensions: the checkout model asks them exactly
 * like the real ones, but nothing is included from disk and nothing is queried.
 *
 * @param array<string, mixed> $settings
 * @param array<string, mixed> $session
 */
function checkout_override_registry(array $settings, array $session): Registry {
	if (!class_exists('Loader', false)) {
		require_once DIR_SYSTEM . 'engine/loader.php';
		require_once DIR_SYSTEM . 'engine/proxy.php';
		require_once DIR_SYSTEM . 'engine/action.php';
		require_once DIR_SYSTEM . 'engine/event.php';
	}

	$config = new Config();

	foreach ($settings as $key => $value) {
		$config->set($key, $value);
	}

	$session_object = new CheckoutOverrideTestSession();
	$session_object->data = $session;

	$registry = new Registry();
	$registry->set('db', new FakeDb());
	$registry->set('config', $config);
	$registry->set('session', $session_object);
	$registry->set('cart', new CheckoutOverrideTestCart());
	$registry->set('event', new Event($registry));
	$registry->set('load', new Loader($registry));

	return $registry;
}

/**
 * Checkout model over two shipping modules and two payment extensions, with
 * both override settings on the config — the exact shape the storefront builds.
 *
 * One universal shipping module offers two quotes (only one of them renamed),
 * a pickup module offers one; the universal gateway has two sub-methods and
 * PayPal is a legacy single-method extension.
 *
 * @param array<string, mixed> $settings
 * @param array<string, mixed> $session
 * @return array{
 *     0: ModelCheckoutDockercartCheckout,
 *     1: CheckoutOverrideTestShippingModel,
 *     2: CheckoutOverrideTestShippingModel,
 *     3: CheckoutOverrideTestPaymentModel,
 *     4: CheckoutOverrideTestPaymentModel
 * }
 */
function checkout_override_fixture(array $settings, array $session = ['language' => 'ru-ua']): array {
	require_once DIR_CATALOG . 'model/checkout/dockercart_checkout.php';

	$model = new ModelCheckoutDockercartCheckout(checkout_override_registry(
		$settings + [
			'shipping_dockercart_universal_status'        => 1,
			'shipping_dockercart_warehouse_pickup_status' => 1,
			'payment_dockercart_universal_status'         => 1,
			'payment_paypal_express_status'               => 1,
		],
		$session
	));

	$universal_shipping = new CheckoutOverrideTestShippingModel();
	$universal_shipping->quote = [
		'title'      => 'Shipping',
		'quote'      => [
			'dockercart_universal_3' => [
				'code'       => 'dockercart_universal_3',
				'title'      => 'Standard Shipping (4–5 days)',
				'sort_order' => 0,
			],
			'dockercart_universal_4' => [
				'code'       => 'dockercart_universal_4',
				'title'      => 'Express Shipping (2-3 days)',
				'sort_order' => 1,
			],
		],
		'sort_order' => 0,
		'error'      => '',
	];

	$pickup = new CheckoutOverrideTestShippingModel();
	$pickup->quote = [
		'title'      => 'Self-pickup',
		'quote'      => [
			'pickup_1' => [
				'code'       => 'pickup_1',
				'title'      => 'Main warehouse — Kyiv',
				'sort_order' => 0,
			],
		],
		'sort_order' => 1,
		'error'      => '',
	];

	$universal_payment = new CheckoutOverrideTestPaymentModel();
	$universal_payment->method = [
		'code'       => 'dockercart_universal',
		'title'      => 'Payment',
		'sort_order' => 0,
		'quote'      => [
			[
				'code'       => 'dockercart_universal.dockercart_universal_4',
				'title'      => 'Cash on Delivery',
				'sort_order' => 0,
				'is_online'  => 0,
			],
			[
				'code'       => 'dockercart_universal.dockercart_universal_5',
				'title'      => 'Card payment',
				'sort_order' => 1,
				'is_online'  => 1,
			],
		],
	];

	$paypal = new CheckoutOverrideTestPaymentModel();
	$paypal->method = [
		'code'       => 'paypal_express',
		'title'      => 'PayPal',
		'sort_order' => 2,
	];

	$extensions = new CheckoutOverrideTestExtensions();
	$extensions->rows = [
		'shipping' => [
			['code' => 'dockercart_universal'],
			['code' => 'dockercart_warehouse_pickup'],
		],
		'payment' => [
			['code' => 'dockercart_universal'],
			['code' => 'paypal_express'],
		],
	];

	$model->__set('model_setting_extension', $extensions);
	$model->__set('model_extension_shipping_dockercart_universal', $universal_shipping);
	$model->__set('model_extension_shipping_dockercart_warehouse_pickup', $pickup);
	$model->__set('model_extension_payment_dockercart_universal', $universal_payment);
	$model->__set('model_extension_payment_paypal_express', $paypal);

	return [$model, $universal_shipping, $pickup, $universal_payment, $paypal];
}

/**
 * Stored override documents in both languages, as the admin form posts them.
 *
 * @return array<string, string>
 */
function checkout_override_settings(): array {
	return [
		'module_dockercart_checkout_shipping_override' => json_encode([
			'dockercart_universal.dockercart_universal_4' => [
				'enabled'     => 1,
				'title'       => ['en-gb' => 'Express courier', 'ru-ua' => 'Кур’єр-експрес'],
				'description' => ['en-gb' => 'Delivered next day', 'ru-ua' => 'Доставка наступного дня'],
			],
			// Off on purpose: a switched-off override keeps the extension name.
			'dockercart_universal.dockercart_universal_3' => [
				'enabled' => 0,
				'title'   => ['ru-ua' => 'Do not apply'],
			],
		]),
		'module_dockercart_checkout_payment_override' => json_encode([
			'dockercart_universal' => [
				'enabled' => 1,
				'title'   => ['en-gb' => 'Pay on delivery', 'ru-ua' => 'Оплата при отриманні'],
			],
			'paypal_express' => [
				'enabled' => 1,
				'title'   => ['en-gb' => 'PayPal (cards)', 'ru-ua' => 'PayPal (картки)'],
			],
		]),
	];
}

return [
	'parse: JSON documents, arrays and garbage' => static function (): void {
		$MethodOverride = \Dockercart\Checkout\MethodOverride::class;

		Assert::same(['a' => 1], $MethodOverride::parse('{"a":1}'));
		Assert::same(['a' => 1], $MethodOverride::parse(['a' => 1]));
		Assert::same([], $MethodOverride::parse('not json'));
		Assert::same([], $MethodOverride::parse(null));
		Assert::same([], $MethodOverride::parse(7));
	},

	'language: the session language wins, then the store default' => static function (): void {
		$MethodOverride = \Dockercart\Checkout\MethodOverride::class;

		Assert::same('ru-ua', $MethodOverride::language(['language' => 'ru-ua'], 'en-gb'));
		Assert::same('en-gb', $MethodOverride::language([], 'en-gb'));
		Assert::same('en-gb', $MethodOverride::language(null, 'en-gb'));

		// The model hands the session object itself, not the data array.
		$session = new CheckoutOverrideTestSession();
		$session->data = ['language' => 'uk-ua'];

		Assert::same('uk-ua', $MethodOverride::language($session, 'en-gb'));

		// A store without a configured language still needs an answer.
		Assert::same('en-gb', $MethodOverride::language([], ''));
	},

	'keys: shipping is a sub-method, payment an extension' => static function (): void {
		$MethodOverride = \Dockercart\Checkout\MethodOverride::class;

		Assert::same(
			'dockercart_universal.dockercart_universal_4',
			$MethodOverride::shippingKey('dockercart_universal', 'dockercart_universal_4')
		);
		Assert::same('paypal_express', $MethodOverride::paymentKey('paypal_express'));
		Assert::same(
			'dockercart_universal',
			$MethodOverride::paymentKey('dockercart_universal.dockercart_universal_4')
		);
	},

	'shipping: only the enabled quote is renamed, in the visitor language' => static function (): void {
		[$model] = checkout_override_fixture(checkout_override_settings());

		$methods = $model->getShippingMethods(['country_id' => 220, 'zone_id' => 0]);

		Assert::same(
			['Standard Shipping (4–5 days)', 'Кур’єр-експрес'],
			array_column($methods['dockercart_universal']['quote'], 'title')
		);
		Assert::same(
			'Доставка наступного дня',
			$methods['dockercart_universal']['quote']['dockercart_universal_4']['description']
		);
		Assert::same(
			'Main warehouse — Kyiv',
			$methods['dockercart_warehouse_pickup']['quote']['pickup_1']['title'],
			'another module keeps its own quote names'
		);
	},

	'shipping: a language without a translation keeps the extension name' => static function (): void {
		[$model] = checkout_override_fixture(checkout_override_settings(), ['language' => 'en-gb']);

		$methods = $model->getShippingMethods(['country_id' => 220, 'zone_id' => 0]);

		Assert::same('Express courier', $methods['dockercart_universal']['quote']['dockercart_universal_4']['title']);
		Assert::same('Delivered next day', $methods['dockercart_universal']['quote']['dockercart_universal_4']['description']);

		[$model] = checkout_override_fixture(checkout_override_settings(), ['language' => 'uk-ua']);

		$methods = $model->getShippingMethods(['country_id' => 220, 'zone_id' => 0]);

		Assert::same(
			'Express Shipping (2-3 days)',
			$methods['dockercart_universal']['quote']['dockercart_universal_4']['title'],
			'a language the operator never translated keeps the raw name'
		);
		Assert::false(
			isset($methods['dockercart_universal']['quote']['dockercart_universal_4']['description']),
			'a missing translation must not invent a description'
		);
	},

	'payment: every method of a renamed extension shares the name' => static function (): void {
		[$model] = checkout_override_fixture(checkout_override_settings());

		$methods = $model->getPaymentMethods(['country_id' => 220, 'zone_id' => 0], 100.0);

		Assert::same([
			'dockercart_universal.dockercart_universal_4',
			'dockercart_universal.dockercart_universal_5',
			'paypal_express',
		], array_keys($methods));

		Assert::same([
			'Оплата при отриманні',
			'Оплата при отриманні',
			'PayPal (картки)',
		], array_column($methods, 'title'));
	},

	'payment: a full-code override wins over the extension rename' => static function (): void {
		$settings = checkout_override_settings();

		$overrides = json_decode($settings['module_dockercart_checkout_payment_override'], true);
		$overrides['dockercart_universal.dockercart_universal_4'] = [
			'enabled'     => 1,
			'title'       => ['ru-ua' => 'Наложений платіж'],
			'description' => ['ru-ua' => 'Оплата кур’єру'],
		];
		$settings['module_dockercart_checkout_payment_override'] = json_encode($overrides);

		[$model] = checkout_override_fixture($settings);

		$methods = $model->getPaymentMethods(['country_id' => 220, 'zone_id' => 0], 100.0);

		Assert::same([
			'Наложений платіж',
			'Оплата при отриманні',
			'PayPal (картки)',
		], array_column($methods, 'title'), 'one sub-method is renamed, its sibling keeps the extension rename');
		Assert::same(
			'Оплата кур’єру',
			$methods['dockercart_universal.dockercart_universal_4']['description'],
			'the full-code description wins as well'
		);
		Assert::same(
			'',
			$methods['dockercart_universal.dockercart_universal_5']['description'],
			'a sibling without a full-code entry must not inherit it'
		);
	},

	'library: the legacy plain-string format still works' => static function (): void {
		$MethodOverride = \Dockercart\Checkout\MethodOverride::class;

		$overrides = [
			'dockercart_universal.dockercart_universal_4' => [
				'enabled' => 1,
				'title'   => 'Old style title',
			],
			'paypal_express' => [
				'enabled' => '1',
				'title'   => 'Old style gateway',
			],
		];

		$shipping = $MethodOverride::shipping([
			'dockercart_universal' => [
				'quote' => ['dockercart_universal_4' => ['title' => 'Raw']],
			],
		], $overrides, 'de-de');

		Assert::same('Old style title', $shipping['dockercart_universal']['quote']['dockercart_universal_4']['title']);

		$payment = $MethodOverride::payment([
			'paypal_express' => ['title' => 'Raw'],
		], $overrides, 'de-de');

		Assert::same('Old style gateway', $payment['paypal_express']['title']);
	},

	'library: blank or disabled entries never erase the raw name' => static function (): void {
		$MethodOverride = \Dockercart\Checkout\MethodOverride::class;

		$overrides = [
			'flat.flat'  => ['enabled' => 1, 'title' => ['en-gb' => '   ']],
			'flat.flat2' => ['enabled' => 0, 'title' => ['en-gb' => 'Hidden behind the toggle']],
			'flat.flat3' => ['title' => ['en-gb' => 'Not enabled at all']],
		];

		$shipping = $MethodOverride::shipping([
			'flat' => [
				'quote' => [
					'flat'  => ['title' => 'Raw one'],
					'flat2' => ['title' => 'Raw two'],
					'flat3' => ['title' => 'Raw three'],
				],
			],
		], $overrides, 'en-gb');

		Assert::same(['Raw one', 'Raw two', 'Raw three'], array_column($shipping['flat']['quote'], 'title'));

		// An empty document is a no-op, not a rewrite.
		$untouched = $MethodOverride::shipping(
			['flat' => ['quote' => ['flat' => ['title' => 'Raw']]]],
			'',
			'en-gb'
		);

		Assert::same(['title' => 'Raw'], $untouched['flat']['quote']['flat']);
	},

	'product page: the product block prints the overridden names' => static function (): void {
		require_once DIR_CATALOG . 'model/catalog/product_method.php';

		[$checkout] = checkout_override_fixture(checkout_override_settings());

		$registry = checkout_override_registry([], ['language' => 'ru-ua']);
		// The product model loads `checkout/dockercart_checkout` through the
		// loader; the fixture model is pre-registered so nothing is included.
		$registry->set('model_checkout_dockercart_checkout', $checkout);

		$product_method = new ModelCatalogProductMethod($registry);

		$product = ['price' => 120.5, 'special' => null, 'digital' => 0, 'no_online_payment' => 0];

		$shipping = $product_method->getShippingMethods($product);
		$payments = $product_method->getPaymentMethods($product);

		Assert::same(
			['Standard Shipping (4–5 days)', 'Кур’єр-експрес', 'Main warehouse — Kyiv'],
			array_column($shipping, 'title'),
			'the product page must print the overridden quote names'
		);
		Assert::same(
			['Оплата при отриманні', 'Оплата при отриманні', 'PayPal (картки)'],
			array_column($payments, 'title'),
			'the product page must print the overridden payment names'
		);
	},

	'wiring: the model applies the overrides, the controller keeps no copy' => static function (): void {
		$model = repo_file('upload/catalog/model/checkout/dockercart_checkout.php');

		Assert::contains('MethodOverride::shipping(', $model);
		Assert::contains('MethodOverride::payment(', $model);
		Assert::contains('MethodOverride::SHIPPING', $model);
		Assert::contains('MethodOverride::PAYMENT', $model);

		$controller = repo_file('upload/catalog/controller/checkout/dockercart_checkout.php');

		Assert::contains('\Dockercart\Checkout\MethodOverride::shipping(', $controller);
		Assert::contains('\Dockercart\Checkout\MethodOverride::payment(', $controller);
		Assert::notContains('function applyShippingMethodOverrides', $controller, 'the controller must not carry a second implementation of the rules');
		Assert::notContains('function applyPaymentMethodOverrides', $controller, 'the controller must not carry a second implementation of the rules');

		// The admin form writes these two settings; the library owns the names.
		$admin = repo_file('upload/admin/controller/extension/module/dockercart_checkout.php');
		Assert::contains('module_dockercart_checkout_shipping_override', $admin);
		Assert::contains('module_dockercart_checkout_payment_override', $admin);

		$library = repo_file('upload/system/library/dockercart/checkout/method_override.php');
		Assert::contains("'module_dockercart_checkout_shipping_override'", $library);
		Assert::contains("'module_dockercart_checkout_payment_override'", $library);
	},

	'admin form: design panel sits at the bottom' => static function (): void {
		$template = repo_file('upload/admin/view/template/extension/module/dockercart_checkout.twig');

		$blocks = strpos($template, 'id="panel-blocks"');
		$overrides = strpos($template, 'id="panel-overrides"');
		$totals = strpos($template, 'id="panel-totals"');
		$design = strpos($template, 'id="panel-design"');

		Assert::true($blocks !== false && $overrides !== false && $totals !== false && $design !== false);
		Assert::true($blocks < $overrides && $overrides < $totals && $totals < $design, 'Design and Theme must be the last main panel');
	},

	'admin form: order totals buttons stay compact' => static function (): void {
		$template = repo_file('upload/admin/view/template/extension/module/dockercart_checkout.twig');

		Assert::contains(".dc-totals-list .dcx-dash-toggle,\n.dc-totals-list .total-uninstall-btn,\n.dc-totals-list .total-install-btn {", $template);
		Assert::contains('min-width:72px; min-height:22px; padding:2px 6px; font-size:10px; line-height:1.2;', $template);
		Assert::contains('.dc-totals-list .dcx-dash-editor-item { flex-wrap:wrap; padding:6px 10px; gap:8px; }', $template);
	},

	'admin form: blocks table and its buttons stay compact' => static function (): void {
		$template = repo_file('upload/admin/view/template/extension/module/dockercart_checkout.twig');

		Assert::contains('display:grid; grid-template-columns:2fr 1fr 1fr 1fr 1.5fr; gap:10px; padding:8px 12px;', $template);
		Assert::contains('.btn-block-settings { background:var(--dc-primary); color:#fff; border-color:var(--dc-primary); justify-content:center; padding:3px 8px; font-size:11px; line-height:1.3; min-height:24px; border-radius:4px; }', $template);
		Assert::contains('.dc-modal-buttons .btn { padding:3px 8px; font-size:11px; line-height:1.3; min-height:24px; }', $template);
		Assert::contains('.btn-remove-row { padding:2px 5px; font-size:11px; line-height:1; min-width:20px; height:20px; border-radius:4px; }', $template);
	},

	'admin form: override cards are collapsed accordion panels' => static function (): void {
		$template = repo_file('upload/admin/view/template/extension/module/dockercart_checkout.twig');

		Assert::contains('id="shipping-override-accordion"', $template);
		Assert::contains('id="payment-override-accordion"', $template);
		Assert::contains('class="dc-override-item panel" id="over-{{ code_safe }}"', $template);
		Assert::contains('class="dc-override-item panel" id="over-pay-{{ code_safe }}"', $template);
		Assert::contains('class="dc-override-item__toggle-link collapsed" data-toggle="collapse" data-parent="#shipping-override-accordion"', $template);
		Assert::contains('class="dc-override-item__toggle-link collapsed" data-toggle="collapse" data-parent="#payment-override-accordion"', $template);
		Assert::contains('class="dc-override-item__body collapse" id="{{ shipping_body_id }}"', $template);
		Assert::contains('class="dc-override-item__body collapse" id="{{ payment_body_id }}"', $template);

		// A larger arrow replaces the method icon and sits before the text.
		Assert::contains('<i data-lucide="chevron-right" width="22" height="22"></i>', $template);
		$chevron = strpos($template, 'class="dc-override-item__chevron"');
		$info = strpos($template, 'class="dc-override-item__info"');
		Assert::true($chevron !== false && $info !== false && $chevron < $info, 'the arrow must be left of the card text');
		Assert::contains('.dc-override-item__chevron svg, .dc-override-item__chevron i { width:22px; height:22px; stroke-width:2.5; }', $template);
		Assert::contains('.dc-override-item__toggle-link:not(.collapsed) .dc-override-item__chevron { transform:rotate(90deg); }', $template);

		// The readable name is the bold heading; the module code is the grey subtitle.
		Assert::contains('class="dc-override-item__title">{{ method_data.default_title|default(method_code) }}</div>', $template);
		Assert::contains("{{ method_data.module_code|default(method_code|split('.')|first) }}", $template);
		Assert::contains("{{ method_code|split('.')|first }}", $template);
		Assert::notContains('class="dc-override-item__module"', $template);

		// The switch stays in the header, outside the collapsed body, so it can open the panel.
		$toggle = strpos($template, 'class="method-override-toggle" data-target="over-{{ code_safe }}"');
		$body = strpos($template, 'id="{{ shipping_body_id }}"');
		Assert::true($toggle !== false && $body !== false && $toggle < $body);

		// Badge and slider share one centred flex row instead of relying on baseline alignment.
		Assert::contains('.dc-override-item__toggle { display:inline-flex; align-items:center; gap:8px; flex-shrink:0; }', $template);
		Assert::contains('.dc-override-status { display:inline-flex; align-items:center; height:16px; font-size:11px; font-weight:600; line-height:1; padding:0 8px; border-radius:10px; white-space:nowrap; }', $template);

		// The address grid needs room for the long Visible/Required headings.
		Assert::contains('.dc-addr-table { border:1px solid var(--dc-border-soft); border-radius:8px; overflow:hidden; background:#fff; max-width:100%; }', $template);
		Assert::contains('.dc-addr-table__row { display:grid; grid-template-columns:minmax(220px,1fr) 140px 140px; align-items:center; }', $template);

		// Bootstrap's .collapse would otherwise replace the flex column with display:block.
		Assert::contains('.dc-override-item__body.collapse:not(.in) { display:none; }', $template);
		Assert::contains('.dc-override-item__body.collapse.in { display:flex; }', $template);
		Assert::contains('.dc-override-item.panel { margin-bottom:0; box-shadow:none; }', $template);

		// Enabling an override opens its fields immediately instead of leaving them hidden.
		Assert::contains("if (trigger && trigger.classList.contains('collapsed')) trigger.click();", $template);
	},
];
