<?php
/**
 * OrderLocalizer: pseudo payment methods.
 *
 * A call-for-price request is written as a zero-priced order by the storefront
 * module, not by a payment extension: `oc_order.payment_code` is `cfp_request`
 * and `oc_order.payment_method` is the *customer's* language at request time
 * ("Price request" for an en-gb visitor). The panel re-renders method titles
 * through `OrderLocalizer::paymentMethodTitle()`, so this case pins that a
 * pseudo code resolves its title from the module's language pack instead of
 * leaving the untranslated snapshot in the latest-orders widget (and the order
 * list / order details / account pages that share the resolver).
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

require_once DIR_SYSTEM . 'library/order_localizer.php';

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
 * @return OrderLocalizer
 */
function order_localizer_fixture(int $language_id, string $language_code): OrderLocalizer {
	$registry = new \Registry();

	$config = new \Config();
	$config->set('config_language_id', $language_id);
	$config->set('config_language', $language_code);

	$db = new FakeDb();
	$db->pushResult([['code' => $language_code]]);

	$registry->set('config', $config);
	$registry->set('db', $db);
	$registry->set('language', new OrderLocalizerTestLanguage());
	$registry->set('load', new OrderLocalizerTestLoader());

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
];
