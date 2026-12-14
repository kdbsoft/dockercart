<?php
/**
 * Product page: the payment and shipping methods that are valid for a product.
 *
 * The block must never promise a method the product cannot use:
 *
 *  - a digital product (`digital = 1`) has no delivery methods at all, and
 *    the shipping extensions are not even asked;
 *  - an offline-only product (`no_online_payment = 1`) hides every method that
 *    takes the money online — a method that declares `is_online` decides for
 *    itself, anything else is a gateway and is always online;
 *  - everything else comes from the checkout model, so the product page cannot
 *    disagree with the checkout about which extensions exist.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * Checkout-model stand-in: records what the product model asked for and returns
 * a canned answer.
 */
final class ProductMethodTestCheckout {
	/** @var array<int, array<string, mixed>> */
	public array $payment_calls = [];

	/** @var array<int, array<string, mixed>> */
	public array $shipping_calls = [];

	/** @var array<string, mixed> */
	public array $payment_methods = [];

	/** @var array<string, mixed> */
	public array $shipping_methods = [];

	public function getPaymentMethods($address = [], $total = 0) {
		$this->payment_calls[] = ['address' => $address, 'total' => $total];

		return $this->payment_methods;
	}

	public function getShippingMethods($address = []) {
		$this->shipping_calls[] = ['address' => $address];

		return $this->shipping_methods;
	}
}

final class ProductMethodTestSession {
	/** @var array<string, mixed> */
	public array $data = [];
}

/**
 * @param array<string, mixed> $settings
 * @param array<string, mixed> $session
 */
function product_method_registry(ProductMethodTestCheckout $checkout, array $settings = [], array $session = []): Registry {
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

	$session_object = new ProductMethodTestSession();
	$session_object->data = $session;

	$registry = new Registry();
	$registry->set('db', new FakeDb());
	$registry->set('config', $config);
	$registry->set('session', $session_object);
	$registry->set('event', new Event($registry));
	$registry->set('load', new Loader($registry));
	// Pre-registering the checkout model keeps Loader from including the real
	// file: the model under test only has to pass through and filter.
	$registry->set('model_checkout_dockercart_checkout', $checkout);

	return $registry;
}

function product_method_model(ProductMethodTestCheckout $checkout, array $settings = [], array $session = []): ModelCatalogProductMethod {
	require_once DIR_CATALOG . 'model/catalog/product_method.php';

	return new ModelCatalogProductMethod(product_method_registry($checkout, $settings, $session));
}

/**
 * Checkout-shaped payment entries: a grouped method carries its own online
 * flag, any other extension is a gateway.
 *
 * @return array<string, array<string, mixed>>
 */
function product_method_payments_fixture(): array {
	return [
		'dockercart_universal.dockercart_universal_4' => [
			'code' => 'dockercart_universal.dockercart_universal_4',
			'title' => 'Cash on Delivery',
			'sort_order' => 0,
			'is_online' => 0,
		],
		'dockercart_universal.dockercart_universal_5' => [
			'code' => 'dockercart_universal.dockercart_universal_5',
			'title' => 'Card payment',
			'sort_order' => 1,
			'is_online' => 1,
		],
		'paypal_express' => [
			'code' => 'paypal_express',
			'title' => 'PayPal',
			'sort_order' => 2,
		],
	];
}

return [
	'shipping: a digital product asks no extension at all' => static function (): void {
		$checkout = new ProductMethodTestCheckout();
		$checkout->shipping_methods = ['dockercart_universal' => ['title' => 'Shipping', 'quote' => []]];

		$methods = product_method_model($checkout)->getShippingMethods(['digital' => 1]);

		Assert::same([], $methods);
		Assert::same([], $checkout->shipping_calls, 'shipping extensions must not be queried for a digital product');
	},

	'shipping: quote titles are flattened in checkout order' => static function (): void {
		$checkout = new ProductMethodTestCheckout();
		$checkout->shipping_methods = [
			'dockercart_universal' => [
				'title' => 'Shipping',
				'quote' => [
					'dockercart_universal_3' => ['code' => 'dockercart_universal_3', 'title' => 'Standard Shipping (4–5 days)'],
					'dockercart_universal_4' => ['code' => 'dockercart_universal_4', 'title' => 'Express Shipping (2-3 days)'],
				],
			],
			'dockercart_warehouse_pickup' => [
				'title' => 'Self-pickup',
				'quote' => [
					'pickup_1' => ['code' => 'pickup_1', 'title' => 'Main warehouse — Kyiv'],
				],
			],
		];

		$methods = product_method_model($checkout)->getShippingMethods(['digital' => 0]);

		Assert::same([
			'Standard Shipping (4–5 days)',
			'Express Shipping (2-3 days)',
			'Main warehouse — Kyiv',
		], array_column($methods, 'title'));
	},

	'shipping: an empty extension list yields no methods' => static function (): void {
		$checkout = new ProductMethodTestCheckout();

		Assert::same([], product_method_model($checkout)->getShippingMethods(['digital' => 0]));
	},

	'payments: a physical product lists every method the checkout offers' => static function (): void {
		$checkout = new ProductMethodTestCheckout();
		$checkout->payment_methods = product_method_payments_fixture();

		$methods = product_method_model($checkout)->getPaymentMethods(['price' => 100.0, 'no_online_payment' => 0]);

		Assert::same(['Cash on Delivery', 'Card payment', 'PayPal'], array_column($methods, 'title'));
		Assert::same([
			'dockercart_universal.dockercart_universal_4',
			'dockercart_universal.dockercart_universal_5',
			'paypal_express',
		], array_column($methods, 'code'));
	},

	'payments: an offline-only product hides online methods and gateways' => static function (): void {
		$checkout = new ProductMethodTestCheckout();
		$checkout->payment_methods = product_method_payments_fixture();

		$methods = product_method_model($checkout)->getPaymentMethods(['price' => 100.0, 'no_online_payment' => 1]);

		Assert::same(['Cash on Delivery'], array_column($methods, 'title'));
	},

	'payments: is_online alone decides, regardless of the method code' => static function (): void {
		$checkout = new ProductMethodTestCheckout();
		$checkout->payment_methods = [
			'gateway.card'         => ['code' => 'gateway.card', 'title' => 'Card', 'is_online' => 1],
			'gateway.installments' => ['code' => 'gateway.installments', 'title' => 'Installments', 'is_online' => 0],
			'gateway.cod'          => ['code' => 'gateway.cod', 'title' => 'Pay on delivery', 'is_online' => 0],
			'plain_gateway'        => ['code' => 'plain_gateway', 'title' => 'Plain gateway'],
		];

		$offline = product_method_model($checkout)->getPaymentMethods(['price' => 100.0, 'no_online_payment' => 1]);
		$online = product_method_model($checkout)->getPaymentMethods(['price' => 100.0, 'no_online_payment' => 0]);

		Assert::same(
			['Installments', 'Pay on delivery'],
			array_column($offline, 'title'),
			'a method without is_online is a gateway and disappears on an offline-only product'
		);
		Assert::same(['Card', 'Installments', 'Pay on delivery', 'Plain gateway'], array_column($online, 'title'));
	},

	'payments: the product price is the order total, the special one wins' => static function (): void {
		$checkout = new ProductMethodTestCheckout();
		product_method_model($checkout)->getPaymentMethods(['price' => 120.5, 'special' => 99.9]);
		product_method_model($checkout)->getPaymentMethods(['price' => 120.5, 'special' => null]);

		Assert::same(99.9, $checkout->payment_calls[0]['total']);
		Assert::same(120.5, $checkout->payment_calls[1]['total']);
	},

	'payments: a free product never triggers the cart-total pipeline' => static function (): void {
		$checkout = new ProductMethodTestCheckout();

		product_method_model($checkout)->getPaymentMethods(['price' => 0.0, 'special' => null]);

		// 0 makes the checkout model recompute every total extension; the
		// smallest billable amount keeps that off the product page.
		Assert::same(0.01, $checkout->payment_calls[0]['total']);
	},

	'address: the session address wins, the store country is the fallback' => static function (): void {
		$checkout = new ProductMethodTestCheckout();
		$session = ['shipping_address' => ['country_id' => 220, 'zone_id' => 3490]];

		product_method_model($checkout, ['config_country_id' => 220], $session)->getShippingMethods(['digital' => 0]);
		Assert::same(['country_id' => 220, 'zone_id' => 3490], $checkout->shipping_calls[0]['address']);

		$checkout = new ProductMethodTestCheckout();
		product_method_model($checkout, ['config_country_id' => 220])->getShippingMethods(['digital' => 0]);
		Assert::same(['country_id' => 220, 'zone_id' => 0], $checkout->shipping_calls[0]['address']);
	},

	'mvc: the product page delegates to the model, the model to the checkout' => static function (): void {
		$controller = repo_file('upload/catalog/controller/product/product.php');

		Assert::contains("load->model('catalog/product_method')", $controller);
		Assert::contains('model_catalog_product_method->getPaymentMethods($product_info)', $controller);
		Assert::contains('model_catalog_product_method->getShippingMethods($product_info)', $controller);

		$model = repo_file('upload/catalog/model/catalog/product_method.php');

		Assert::contains("load->model('checkout/dockercart_checkout')", $model);
		Assert::contains('model_checkout_dockercart_checkout->getPaymentMethods(', $model);
		Assert::contains('model_checkout_dockercart_checkout->getShippingMethods(', $model);

		// No hard-coded extension tables or extension codes in the query path.
		foreach (['oc_dockercart_universal_payment', 'oc_dockercart_universal_shipping', 'DB_PREFIX'] as $forbidden) {
			Assert::notContains($forbidden, $model, 'the product model must not read extension tables directly');
		}
	},

	'template: methods render as the theme list card, never as chips' => static function (): void {
		$template = repo_file('upload/catalog/view/theme/dockercart/template/product/product.twig');

		Assert::notContains('text_no_shipping_required', $template, 'a non-shipped product simply has no shipping block');

		Assert::contains('id="dc-product-methods"', $template);
		Assert::contains('data-lucide="wallet"', $template);
		Assert::contains('data-lucide="truck"', $template);
		Assert::contains('text_payment_methods', $template);
		Assert::contains('text_shipping_methods', $template);

		// The methods are information, not controls. They render as the theme's
		// list card (the same rows as the product files section): an icon tile,
		// a bold label and one line of methods — never a clickable-looking chip
		// and never a micro all-caps eyebrow, which this theme does not use.
		$start = (int)strpos($template, 'id="dc-product-methods"');
		$end = strpos($template, '{% if messenger_links and messenger_fab_status %}', $start);
		$block = substr($template, $start, ($end === false ? $start + 2400 : $end) - $start);

		Assert::contains('divide-y divide-gray-100', $block, 'the two rows are separated by the theme hairline');
		Assert::same(2, substr_count($block, 'h-10 w-10 flex-shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-600'), 'one blue icon tile per row, like the files card');
		Assert::same(2, substr_count($block, '<dt class="text-sm font-semibold text-gray-900">'), 'the label is the bold first line of each row');
		Assert::same(2, substr_count($block, '<dd class="text-sm leading-6 text-gray-600">'), 'the methods are one quiet line under it');
		Assert::same(2, substr_count($block, '{% if not loop.first %}, {% endif %}'), 'methods are joined, not repeated with a trailing comma');

		Assert::notContains('option-btn', $block, 'the read-only method rows must not reuse the option hover style');
		Assert::notContains('circle-check', $block, 'a check mark per method reads as a promise, not as information');
		Assert::notContains('uppercase', $block, 'this theme has no all-caps micro labels');
		Assert::notContains('inline-flex items-center px-3 py-1.5', $block, 'the methods must never render as chips/pills again');
	},

	'theme: the product feature cards are gone from settings and storefront' => static function (): void {
		// The *Features* tab of the theme settings was removed completely: no
		// admin field, no storefront block, no quick-view list and no settings
		// key left behind. The old keys are `dockercart_theme_product_features` /
		// `_category_features` / `_quickview_features`; a migration deletes the
		// rows from oc_setting.
		$template = repo_file('upload/catalog/view/theme/dockercart/template/product/product.twig');
		$category = repo_file('upload/catalog/view/theme/dockercart/template/product/category.twig');
		$header = repo_file('upload/catalog/view/theme/dockercart/template/common/header.twig');
		$quickview = repo_file('upload/catalog/view/theme/dockercart/javascript/quick-view.js');
		$product_controller = repo_file('upload/catalog/controller/product/product.php');
		$category_controller = repo_file('upload/catalog/controller/product/category.php');
		$header_controller = repo_file('upload/catalog/controller/common/header.php');
		$admin_controller = repo_file('upload/admin/controller/extension/module/dockercart_theme.php');
		$admin_template = repo_file('upload/admin/view/template/extension/module/dockercart_theme.twig');

		foreach (['product_features' => $template, 'category_features' => $category] as $needle => $source) {
			Assert::notContains($needle, $source, 'the storefront no longer renders ' . $needle);
		}
		foreach (['quickview_features', 'text_qv_feature', 'qv-features'] as $needle) {
			Assert::notContains($needle, $header . $quickview, 'quick view no longer ships feature rows');
		}
		foreach ([$product_controller, $category_controller, $header_controller] as $source) {
			Assert::notContains('resolveThemeFeatures', $source, 'the controllers no longer resolve feature settings');
		}
		Assert::notContains('dockercart_theme_product_features', $admin_controller . $admin_template);
		Assert::notContains('text_tab_features', $admin_template, 'the Features tab is gone from the theme settings');
		Assert::notContains('js-add-theme-feature', $admin_template);
		Assert::notContains('dc-icon-picker', $admin_template, 'the icon picker belonged to the feature rows');

		foreach (['en-gb', 'ru-ua', 'uk-ua'] as $locale) {
			$strings = read_language_file(UPLOAD_DIR . '/admin/language/' . $locale . '/extension/module/dockercart_theme.php');

			foreach (['text_tab_features', 'entry_features_product', 'text_default_product_feature_1_title', 'button_add_feature'] as $key) {
				Assert::false(isset($strings[$key]), $locale . ': stale feature setting ' . $key);
			}

			$catalog = read_language_file(UPLOAD_DIR . '/catalog/language/' . $locale . '/product/product.php');
			Assert::false(isset($catalog['text_delivery']), $locale . ': the product feature defaults are unused');
			$catalog = read_language_file(UPLOAD_DIR . '/catalog/language/' . $locale . '/product/category.php');
			Assert::false(isset($catalog['text_catalog_depth']), $locale . ': the category feature defaults are unused');
			$catalog = read_language_file(UPLOAD_DIR . '/catalog/language/' . $locale . '/common/header.php');
			Assert::false(isset($catalog['text_qv_feature_delivery']), $locale . ': the quick-view feature default is unused');
		}
	},

	'locales: the block labels exist in en-gb, ru-ua and uk-ua' => static function (): void {
		$keys = ['text_payment_methods', 'text_shipping_methods'];

		foreach (['en-gb', 'ru-ua', 'uk-ua'] as $locale) {
			$strings = read_language_file(UPLOAD_DIR . '/catalog/language/' . $locale . '/product/product.php');

			foreach ($keys as $key) {
				Assert::true(isset($strings[$key]) && trim((string)$strings[$key]) !== '', $locale . ': missing ' . $key);
			}

			Assert::false(isset($strings['text_no_shipping_required']), $locale . ': the placeholder text is no longer used');
		}
	},

	'admin: the online flag is stored and editable' => static function (): void {
		$model = repo_file('upload/admin/model/extension/payment/dockercart_universal.php');
		Assert::contains('`is_online`', $model);
		Assert::contains('ensureOnlineColumn', $model);

		$form = repo_file('upload/admin/view/template/extension/payment/dockercart_universal_form.twig');
		Assert::contains('name="is_online"', $form);

		$controller = repo_file('upload/admin/controller/extension/payment/dockercart_universal.php');
		Assert::contains("request->post['is_online']", $controller);

		$migration = repo_file('docker/mysql/migrations/20261202_universal_payment_online_flag.sql');
		Assert::contains('ADD COLUMN IF NOT EXISTS `is_online`', $migration);

		foreach (['en-gb', 'ru-ua', 'uk-ua'] as $locale) {
			$strings = read_language_file(UPLOAD_DIR . '/admin/language/' . $locale . '/extension/payment/dockercart_universal.php');

			Assert::true(isset($strings['entry_is_online']), $locale . ': missing entry_is_online');
			Assert::true(isset($strings['help_is_online']), $locale . ': missing help_is_online');
		}
	},

	'admin: saving a method persists the online flag' => static function (): void {
		require_once DIR_APPLICATION . 'model/extension/payment/dockercart_universal.php';

		$db = new FakeDb();

		// The model self-heals its schema in the constructor: table + three
		// columns are reported as present so no ALTER is emitted.
		for ($i = 0; $i < 6; $i++) {
			$db->pushResult([['Field' => 'x']]);
		}

		$config = new Config();
		$registry = new Registry();
		$registry->set('db', $db);
		$registry->set('config', $config);

		$model = new ModelExtensionPaymentDockercartUniversal($registry);

		$method = [
			'geo_zone_id' => 0,
			'min_total' => '',
			'max_total' => '',
			'status' => 1,
			'sort_order' => 0,
			'method_description' => [],
		];

		$model->addMethod($method + ['is_online' => 1]);
		$model->editMethod(7, $method + ['is_online' => 0]);

		$writes = implode("\n", $db->queries);

		Assert::contains("`is_online` = '1'", $writes, 'a new online method must be stored as online');
		Assert::contains("`is_online` = '0'", $writes, 'unticking the box must clear the flag');
		Assert::notContains('ALTER TABLE', $writes, 'a migrated store must not be altered again');
	},

	'universal payment model: the online flag reaches the checkout data' => static function (): void {
		$source = repo_file('upload/catalog/model/extension/payment/dockercart_universal.php');

		Assert::contains("'is_online'", $source, 'the method list must publish the flag for the product page filter');
	},
];
