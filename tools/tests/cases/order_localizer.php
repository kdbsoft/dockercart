<?php
/**
 * OrderLocalizer: order snapshots in the viewer's language.
 *
 * Orders snapshot strings in the customer's checkout language. The panel (and
 * the customer's account page after a language switch) re-renders them through
 * `OrderLocalizer`: grouped extension methods, pseudo codes written by the
 * storefront itself (call-for-price, 1-click checkout), product/option names,
 * totals, country/zone names and structured history notes. The stored snapshot
 * is the fallback whenever the referenced entity or translation is gone.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

require_once DIR_SYSTEM . 'library/order_localizer.php';
require_once DIR_SYSTEM . 'engine/proxy.php';

/**
 * Stand-in for the admin `Language` object: the panel language directory has no
 * pack for a storefront-only module, so `load()` is a no-op and `get()` misses —
 * exactly what sends `loadLanguageKey()` to the catalog language directory.
 */
final class OrderLocalizerTestLanguage {
	public array $data = [];

	public function load(string $filename, string $key = ''): void {
	}

	public function get(string $key) {
		return $this->data[$key] ?? $key;
	}
}

final class OrderLocalizerTestLoader {
	public function model(string $route) {
		throw new \Exception('Error: Could not load model ' . $route . '!');
	}
}

/**
 * @param array<string, string> $language_data keys the panel language object
 *                                              already holds (a missing pack
 *                                              must not be answered from them)
 * @return OrderLocalizer
 */
function order_localizer_fixture(int $language_id, string $language_code, array $language_data = [], ?FakeDb $db = null): OrderLocalizer {
	$registry = new \Registry();

	$config = new \Config();
	$config->set('config_language_id', $language_id);
	$config->set('config_language', $language_code);

	if ($db === null) {
		$db = new FakeDb();
		$db->pushResult([['code' => $language_code]]);
	}

	$language = new OrderLocalizerTestLanguage();
	$language->data = $language_data;

	$registry->set('config', $config);
	$registry->set('db', $db);
	$registry->set('language', $language);
	$registry->set('load', new OrderLocalizerTestLoader());

	return new OrderLocalizer($registry);
}

/**
 * Publishes one payment extension with the core's `getCheckoutMethods()` hook,
 * the way `Loader::model()` does it (methods become Proxy properties).
 */
final class OrderLocalizerMethodsLoader {
	private \Registry $registry;

	/** @var array<string, array<int, array<string, string>>> extension => rows */
	public array $methods = [];

	public function __construct(\Registry $registry) {
		$this->registry = $registry;
	}

	public function model(string $route): void {
		$prefix = 'extension/payment/';
		$extension = strpos($route, $prefix) === 0 ? substr($route, strlen($prefix)) : '';

		if ($extension === '' || !isset($this->methods[$extension])) {
			throw new \Exception('Error: Could not load model ' . $route . '!');
		}

		$rows = $this->methods[$extension];

		$proxy = new \Proxy();
		$proxy->getCheckoutMethods = static function (array $args = []) use ($rows): array {
			return $rows;
		};

		$this->registry->set('model_extension_payment_' . $extension, $proxy);
	}
}

/**
 * @param array<string, array<int, array<string, string>>> $methods
 */
function order_localizer_methods_fixture(string $language_code, array $methods): OrderLocalizer {
	$registry = new \Registry();

	$config = new \Config();
	$config->set('config_language_id', 1);
	$config->set('config_language', $language_code);

	$db = new FakeDb();
	$db->pushResult([['code' => $language_code]]);

	$loader = new OrderLocalizerMethodsLoader($registry);
	$loader->methods = $methods;

	$registry->set('config', $config);
	$registry->set('db', $db);
	$registry->set('language', new OrderLocalizerTestLanguage());
	$registry->set('load', $loader);

	return new OrderLocalizer($registry);
}

return [
	'pseudo payment: a cfp_request order is re-rendered in the panel language' => static function (): void {
		$expected = [
			1 => ['en-gb', 'Price request'],
			2 => ['ru-ua', 'Запрос цены'],
			3 => ['uk-ua', 'Запит ціни'],
		];

		foreach ($expected as $language_id => $row) {
			[$language_code, $title] = $row;

			$localizer = order_localizer_fixture($language_id, $language_code);

			// The snapshot came from an en-gb storefront visitor.
			Assert::same($title, $localizer->paymentMethodTitle([
				'payment_code'    => 'cfp_request',
				'payment_method'  => 'Price request',
			]), $language_code . ': the stored snapshot must not leak into the panel');
		}
	},

	'pseudo payment: an oc_order_payment entry resolves the same way' => static function (): void {
		$localizer = order_localizer_fixture(2, 'ru-ua');

		Assert::same('Запрос цены', $localizer->paymentEntryTitle([
			'payment_code'   => 'cfp_request',
			'payment_method' => 'Price request',
		]));
	},

	'pseudo payment: a missing pack/locale falls back to the stored snapshot' => static function (): void {
		// A store language without the module pack (or an unknown pseudo code)
		// must keep the snapshot, never print an empty cell or a raw key.
		$localizer = order_localizer_fixture(4, 'de-de');

		Assert::same('Price request', $localizer->paymentMethodTitle([
			'payment_code'   => 'cfp_request',
			'payment_method' => 'Price request',
		]));

		Assert::same('Bank transfer', $localizer->paymentMethodTitle([
			'payment_code'   => 'not_a_pseudo_method',
			'payment_method' => 'Bank transfer',
		]));

		Assert::same('', $localizer->paymentMethodTitle([
			'payment_code'   => '',
			'payment_method' => '',
		]));
	},

	'pseudo payment: the module code, the resolver map and the packs agree' => static function (): void {
		$controller = repo_file('upload/catalog/controller/extension/module/dockercart_cfp_request.php');
		Assert::contains("'payment_code' => 'cfp_request'", $controller, 'the request order must keep writing the pseudo code');

		// The quick view (and every other order surface) must keep going through
		// the resolver instead of printing the raw oc_order.payment_method.
		$widget = repo_file('upload/admin/controller/extension/dashboard/recent.php');
		Assert::contains('paymentMethodTitle($result)', $widget, 'the latest-orders widget must resolve the method title');
		Assert::contains('{{ order.payment_method }}', repo_file('upload/admin/view/template/extension/dashboard/recent_info.twig'));

		$library = repo_file('upload/system/library/order_localizer.php');
		Assert::contains("'cfp_request' => ['extension/module/dockercart_cfp_request', 'text_request_order']", $library, 'the resolver must map the code to the module pack');

		$expected = [
			'en-gb' => 'Price request',
			'ru-ua' => 'Запрос цены',
			'uk-ua' => 'Запит ціни',
		];

		foreach ($expected as $locale => $title) {
			$strings = read_language_file(REPO_ROOT . '/upload/catalog/language/' . $locale . '/extension/module/dockercart_cfp_request.php');

			Assert::true(isset($strings['text_request_order']), $locale . ': missing text_request_order');
			Assert::same($title, $strings['text_request_order'], $locale . ': the label must stay localized');
		}
	},

	'pseudo code: a storefront module code resolves its heading_title' => static function (): void {
		// Both spellings are tried: `extension/module/<code>` and the platform
		// prefix `extension/module/dockercart_<code>` (one-click checkout writes
		// `oneclickcheckout`, its pack is `dockercart_oneclickcheckout`).
		$localizer = order_localizer_fixture(1, 'en-gb');

		Assert::same('Recently Viewed', $localizer->paymentMethodTitle([
			'payment_code'   => 'viewed',
			'payment_method' => 'Stored',
		]));

		Assert::same('Latest Blog Posts', $localizer->shippingMethodTitle([
			'shipping_code'   => 'blog_latest',
			'shipping_method' => 'Stored',
		]));
	},

	'pseudo code: a dotted code is a real extension quote, not a module' => static function (): void {
		$localizer = order_localizer_fixture(1, 'en-gb');

		Assert::same('Bank transfer', $localizer->paymentMethodTitle([
			'payment_code'   => 'bank_transfer.bank',
			'payment_method' => 'Bank transfer',
		]));

		// A path-looking code never reaches the language file: it is sanitized
		// and finds no pack, so the snapshot stays.
		Assert::same('Stored', $localizer->paymentMethodTitle([
			'payment_code'   => 'etc/passwd',
			'payment_method' => 'Stored',
		]));
	},

	'pseudo code: the panel language object cannot leak its own heading_title' => static function (): void {
		// The admin `Language` object already holds `sale/order` (heading_title
		// "Orders", text_sub_total "Sub-Total"). A missing module/total pack must
		// not be answered from that data.
		$localizer = order_localizer_fixture(1, 'en-gb', [
			'heading_title'  => 'Orders',
			'text_sub_total' => 'STALE',
		]);

		Assert::same('Stored', $localizer->paymentMethodTitle([
			'payment_code'   => 'not_a_module',
			'payment_method' => 'Stored',
		]));

		Assert::same('Sub-Total', $localizer->totalTitle(['code' => 'sub_total', 'title' => 'Промежуточный итог']));
	},

	'total titles: the stored codes are re-rendered, the token is kept' => static function (): void {
		$en = order_localizer_fixture(1, 'en-gb');

		Assert::same('Sub-Total', $en->totalTitle(['code' => 'sub_total', 'title' => 'Промежуточный итог']));
		Assert::same('Total', $en->totalTitle(['code' => 'total', 'title' => 'Итого']));
		Assert::same('Handling Fee', $en->totalTitle(['code' => 'handling', 'title' => 'Обработка']));
		Assert::same('Low Order Fee', $en->totalTitle(['code' => 'low_order_fee', 'title' => 'Мин. сумма']));
		Assert::same('Store Credit', $en->totalTitle(['code' => 'credit', 'title' => 'Кредит магазина']));
		Assert::same('Coupon (SAVE10)', $en->totalTitle(['code' => 'coupon', 'title' => 'Промо-код (SAVE10)']));
		Assert::same('Reward Points (100)', $en->totalTitle(['code' => 'reward', 'title' => 'Бонусные баллы (100)']));
		Assert::same('Gift Certificate (GIFT-1)', $en->totalTitle(['code' => 'voucher', 'title' => 'Подарочный сертификат (GIFT-1)']));
		Assert::same('Bundle Discount', $en->totalTitle(['code' => 'product_bundle', 'title' => 'Скидка за комплект']));

		// A coupon title without the parenthesized token cannot be rebuilt.
		Assert::same('Скидка', $en->totalTitle(['code' => 'coupon', 'title' => 'Скидка']));

		$ru = order_localizer_fixture(2, 'ru-ua');

		Assert::same('Промо-код (SAVE10)', $ru->totalTitle(['code' => 'coupon', 'title' => 'Coupon (SAVE10)']));
		Assert::same('Бонусные баллы (100)', $ru->totalTitle(['code' => 'reward', 'title' => 'Reward Points (100)']));
		Assert::same('Подарочный сертификат (GIFT-1)', $ru->totalTitle(['code' => 'voucher', 'title' => 'Gift Certificate (GIFT-1)']));
		Assert::same('Скидка за комплект', $ru->totalTitle(['code' => 'product_bundle', 'title' => 'Bundle Discount']));
	},

	'total titles: shipping mirrors the resolved method, tax and unknown codes stay stored' => static function (): void {
		$localizer = order_localizer_fixture(1, 'en-gb');

		Assert::same('Standard (2 days)', $localizer->totalTitle(['code' => 'shipping', 'title' => 'Доставка'], 'Standard (2 days)'));
		Assert::same('Доставка', $localizer->totalTitle(['code' => 'shipping', 'title' => 'Доставка']));
		Assert::same('VAT (20%)', $localizer->totalTitle(['code' => 'tax', 'title' => 'VAT (20%)']), 'the tax rate id is not stored');
		Assert::same('Stored title', $localizer->totalTitle(['code' => 'unknown', 'title' => 'Stored title']));
	},

	'product and option names resolve by id, free text stays as stored' => static function (): void {
		$db = new FakeDb();
		$db->pushResult([['name' => 'Кружка']]);
		$db->pushResult([['name' => 'Цвет']]);
		$db->pushResult([['name' => 'Красный']]);
		$db->pushResult([]); // deleted product: keep the snapshot

		$localizer = order_localizer_fixture(2, 'ru-ua', [], $db);

		Assert::same('Кружка', $localizer->productName(['product_id' => 5, 'name' => 'Mug']));
		Assert::same('Цвет', $localizer->optionName(['product_option_id' => 7, 'name' => 'Color']));
		Assert::same('Красный', $localizer->optionValue(['type' => 'select', 'product_option_value_id' => 9, 'value' => 'Red']));
		Assert::same('Deleted mug', $localizer->productName(['product_id' => 6, 'name' => 'Deleted mug']));

		// Free text is the customer's own input: never translated.
		Assert::same('Подарок', $localizer->optionValue(['type' => 'text', 'product_option_value_id' => 0, 'value' => 'Подарок']));
	},

	'country and zone names use the description tables when present' => static function (): void {
		$db = new FakeDb();
		$db->pushResult([['total' => 1]]);
		$db->pushResult([['name' => 'Україна']]);
		$db->pushResult([['total' => 1]]);
		$db->pushResult([['name' => 'Київська область']]);
		$db->pushResult([['name' => 'Україна']]); // second country: hasTable() is cached

		$localizer = order_localizer_fixture(3, 'uk-ua', [], $db);

		Assert::same('Україна', $localizer->countryName(['payment_country_id' => 220, 'payment_country' => 'Ukraine'], 'payment'));
		Assert::same('Київська область', $localizer->zoneName(['payment_zone_id' => 3498, 'payment_zone' => 'Kyiv'], 'payment'));
		Assert::same('Україна', $localizer->countryName(['shipping_country_id' => 220, 'shipping_country' => 'Ukraine'], 'shipping'));
	},

	'country and zone names fall back to the snapshot without the tables' => static function (): void {
		// Neither description table exists: the resolver asks the plain table, and
		// an empty answer keeps the snapshot.
		$db = new FakeDb();
		$db->pushResult([['total' => 0]]);
		$db->pushResult([]);
		$db->pushResult([['total' => 0]]);
		$db->pushResult([]);

		$localizer = order_localizer_fixture(1, 'en-gb', [], $db);

		Assert::same('Ukraine', $localizer->countryName(['payment_country_id' => 220, 'payment_country' => 'Ukraine'], 'payment'));
		Assert::same('Kyiv', $localizer->zoneName(['payment_zone_id' => 1, 'payment_zone' => 'Kyiv'], 'payment'));

		// No id at all: no query, the snapshot is already the answer.
		Assert::same('Ukraine', $localizer->countryName(['payment_country_id' => 0, 'payment_country' => 'Ukraine'], 'payment'));
	},

	'history comment: a payment-method marker renders in the viewer language' => static function (): void {
		$localizer = order_localizer_methods_fixture('en-gb', [
			'gateway' => [
				['code' => 'gateway.card', 'title' => 'Card', 'description' => 'Visa / Mastercard'],
			],
		]);

		Assert::same("Card\n\nVisa / Mastercard", $localizer->historyComment([
			'comment_key'    => 'order_payment_method',
			'comment_params' => json_encode(['code' => 'gateway.card']),
			'comment'        => 'Картой',
		]));

		Assert::same(null, $localizer->historyComment([
			'comment_key' => 'text_payment_note_received',
			'comment'     => 'Payment received',
		]), 'only the payment-method marker is resolved here');

		Assert::same(null, $localizer->historyComment([
			'comment_key'    => 'order_payment_method',
			'comment_params' => json_encode(['code' => 'gateway.unknown']),
			'comment'        => 'Unknown',
		]));

		Assert::same(null, $localizer->historyComment([
			'comment_key'    => 'order_payment_method',
			'comment_params' => 'not json',
			'comment'        => 'Broken',
		]));
	},
];
