<?php
/**
 * Manual currency refresh must recalculate rates even when the base currency
 * row was just saved (which stamps date_modified and used to hit the automatic
 * refresh cooldown). Only the automatic/scheduled refresh keeps that cooldown.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

final class CurrencyRefreshTestEngine {
	/** @var array<int, bool> */
	public array $force_flags = [];

	/** @var array<int, string> */
	public array $events = [];

	public bool $result = true;

	public function refresh($force = false): bool {
		$this->force_flags[] = (bool)$force;
		$this->events[] = 'refresh';

		return $this->result;
	}
}

final class CurrencyRefreshTestSettings {
	/** @var array<int, array<int, string>> */
	public array $writes = [];

	public ?CurrencyRefreshTestEngine $engine = null;

	public function editSettingValue($code = '', $key = '', $value = '', $store_id = 0): void {
		$this->writes[] = [$code, $key, $value, $store_id];

		if ($this->engine !== null) {
			$this->engine->events[] = 'setting';
		}
	}
}

final class CurrencyRefreshTestLoader {
	public function __construct(private \Registry $registry, private object $engine, private ?object $settings = null) {
	}

	public function model(string $route): void {
		$model = ($route === 'setting/setting' && $this->settings !== null) ? $this->settings : $this->engine;

		$this->registry->set('model_' . str_replace('/', '_', $route), $model);
	}
}

/**
 * @param array<int, array<int, array<string, mixed>>> $date_rows
 */
function currency_refresh_test_ecb(array $date_rows = []): \ModelExtensionCurrencyEcb {
	if (!class_exists('ModelExtensionCurrencyEcb', false)) {
		require_once DIR_APPLICATION . 'model/extension/currency/ecb.php';
	}

	$config = new \Config();
	$config->set('currency_ecb_status', 1);
	$config->set('config_currency_engine', 'ecb');
	$config->set('config_currency', 'USD');

	$db = new FakeDb();

	foreach ($date_rows as $rows) {
		$db->pushResult($rows);
	}

	$registry = new \Registry();
	$registry->set('config', $config);
	$registry->set('db', $db);

	return new \ModelExtensionCurrencyEcb($registry);
}

function currency_refresh_test_localisation(CurrencyRefreshTestEngine $engine): \ModelLocalisationCurrency {
	if (!class_exists('ModelLocalisationCurrency', false)) {
		require_once DIR_APPLICATION . 'model/localisation/currency.php';
	}

	$config = new \Config();
	$config->set('config_currency_engine', 'ecb');

	$registry = new \Registry();
	$registry->set('config', $config);
	$registry->set('load', new CurrencyRefreshTestLoader($registry, $engine));

	return new \ModelLocalisationCurrency($registry);
}

final class CurrencyRefreshTestHarness {
	public \Config $config;

	public \ModelLocalisationCurrency $model;

	public function __construct(
		public CurrencyRefreshTestEngine $engine,
		public CurrencyRefreshTestSettings $settings,
		bool $auto,
		bool $refresh_result = true
	) {
		if (!class_exists('ModelLocalisationCurrency', false)) {
			require_once DIR_APPLICATION . 'model/localisation/currency.php';
		}

		$this->engine->result = $refresh_result;
		$this->settings->engine = $engine;

		$this->config = new \Config();
		$this->config->set('config_currency_engine', 'ecb');
		$this->config->set('config_currency', 'USD');
		$this->config->set('config_currency_auto', $auto ? 1 : 0);

		$registry = new \Registry();
		$registry->set('config', $this->config);
		$registry->set('db', new FakeDb());
		$registry->set('cache', new class {
			public function delete($key): void {
			}
		});
		$registry->set('load', new CurrencyRefreshTestLoader($registry, $engine, $settings));

		$this->model = new \ModelLocalisationCurrency($registry);
	}
}

/**
 * @return array<string, string>
 */
function currency_refresh_test_currency(string $code = 'USD', string $value = '1.00000'): array {
	return [
		'title'         => 'Test Currency',
		'code'          => $code,
		'symbol_left'   => '',
		'symbol_right'  => '',
		'decimal_place' => '2',
		'value'         => $value,
		'status'        => '1',
	];
}

return [
	'cooldown: a base currency edited a minute ago is considered fresh' => static function (): void {
		$model = currency_refresh_test_ecb([[['date_modified' => date('Y-m-d H:i:s', time() - 60)]]]);

		Assert::true($model->isRecentlyModified('USD'));
	},

	'cooldown: an old or missing base currency row does not block a refresh' => static function (): void {
		$old = currency_refresh_test_ecb([[['date_modified' => date('Y-m-d H:i:s', time() - 7200)]]]);

		Assert::false($old->isRecentlyModified('USD'));
		Assert::false(currency_refresh_test_ecb([[]])->isRecentlyModified('USD'));

		// The query must be scoped to the requested currency.
		$db = new FakeDb();
		$db->pushResult([]);
		$config = new \Config();
		$registry = new \Registry();
		$registry->set('db', $db);
		$registry->set('config', $config);
		$model = new \ModelExtensionCurrencyEcb($registry);
		$model->isRecentlyModified('USD');
		Assert::contains("`code` = 'USD'", $db->queries[0]);
	},

	'cooldown: only an automatic refresh may be skipped' => static function (): void {
		$ecb = repo_file('upload/admin/model/extension/currency/ecb.php');

		Assert::contains('public function refresh($force = false)', $ecb, 'the engine must accept an explicit force flag');
		Assert::contains('!$force && $this->isRecentlyModified(', $ecb, 'the cooldown must not apply to a forced refresh');
	},

	'manual refresh: the localisation model forwards the force flag to the engine' => static function (): void {
		$engine = new CurrencyRefreshTestEngine();
		$model = currency_refresh_test_localisation($engine);

		Assert::true($model->refresh(true));
		Assert::same([true], $engine->force_flags, 'the button on the Currencies page must bypass the cooldown');

		// Scheduled/dashboard callers keep the default behaviour.
		Assert::true($model->refresh());
		Assert::same([true, false], $engine->force_flags);
	},

	'manual refresh: the admin controller forces the update and reports failures' => static function (): void {
		$source = repo_file('upload/admin/controller/localisation/currency.php');

		Assert::true(
			preg_match('/public function refresh\(\)\s*\{(.*?)\n\t\}/s', $source, $match) === 1,
			'could not find the manual refresh action'
		);
		Assert::contains('->refresh(true)', $match[1], 'the manual action must ignore the automatic cooldown');
		Assert::contains("error_currency_refresh", $match[1], 'a failed refresh must not be reported as success');

		foreach (['en-gb', 'ru-ua', 'uk-ua'] as $locale) {
			$language = repo_file('upload/admin/language/' . $locale . '/localisation/currency.php');

			Assert::contains("\$_['error_currency_refresh']", $language, $locale . ' is missing the refresh error string');
		}
	},

	'save: adding and editing a currency recalculates all rates when auto update is on' => static function (): void {
		$harness = new CurrencyRefreshTestHarness(new CurrencyRefreshTestEngine(), new CurrencyRefreshTestSettings(), true);

		$currency = currency_refresh_test_currency();

		$harness->model->addCurrency($currency);
		$harness->model->editCurrency(1, $currency);

		Assert::same([true, true], $harness->engine->force_flags, 'both saves must bypass the cooldown and recalculate every rate');
		Assert::same([], $harness->settings->writes, 'saving the current base currency must not rewrite config_currency');
	},

	'save: no refresh or base change is triggered when auto update is off' => static function (): void {
		$harness = new CurrencyRefreshTestHarness(new CurrencyRefreshTestEngine(), new CurrencyRefreshTestSettings(), false);

		$currency = currency_refresh_test_currency('EUR', '1.00000');

		$harness->model->addCurrency($currency);
		$harness->model->editCurrency(3, $currency);

		Assert::same([], $harness->engine->force_flags, 'a manually entered rate must survive when automatic updates are disabled');
		Assert::same([], $harness->settings->writes);
		Assert::same('USD', $harness->config->get('config_currency'));
	},

	'save: rate 1 switches the base currency before recalculating every rate' => static function (): void {
		$harness = new CurrencyRefreshTestHarness(new CurrencyRefreshTestEngine(), new CurrencyRefreshTestSettings(), true);

		$harness->model->editCurrency(3, currency_refresh_test_currency('EUR', '1.00000'));

		Assert::same([['config', 'config_currency', 'EUR', 0]], $harness->settings->writes);
		Assert::same(['setting', 'refresh'], $harness->engine->events, 'the engine must see the new base');
		Assert::same('EUR', $harness->config->get('config_currency'));
		Assert::same([true], $harness->engine->force_flags);
	},

	'save: a non-base rate leaves the base currency untouched' => static function (): void {
		$harness = new CurrencyRefreshTestHarness(new CurrencyRefreshTestEngine(), new CurrencyRefreshTestSettings(), true);

		$harness->model->editCurrency(3, currency_refresh_test_currency('EUR', '0.91265857'));

		Assert::same([], $harness->settings->writes);
		Assert::same('USD', $harness->config->get('config_currency'));
		Assert::same([true], $harness->engine->force_flags);
	},

	'save: a failed refresh restores the previous base currency' => static function (): void {
		$harness = new CurrencyRefreshTestHarness(new CurrencyRefreshTestEngine(), new CurrencyRefreshTestSettings(), true, false);

		$harness->model->editCurrency(3, currency_refresh_test_currency('EUR', '1.00000'));

		Assert::same([
			['config', 'config_currency', 'EUR', 0],
			['config', 'config_currency', 'USD', 0],
		], $harness->settings->writes, 'a store with unrecalculated rates must stay on the old base');
		Assert::same('USD', $harness->config->get('config_currency'));
	},

	'form: the Rate hint documents the default rate and save-time recalculation' => static function (): void {
		$form = repo_file('upload/admin/view/template/localisation/currency_form.twig');

		Assert::true(
			preg_match('/id="input-value"[^>]*>\s*<div class="help-block[^"]*">\{\{ help_value_hint \}\}<\/div>/', $form) === 1,
			'the hint must be rendered directly below the Rate input'
		);

		$phrases = [
			'en-gb' => 'makes this currency the default',
			'ru-ua' => 'курс 1 делает эту валюту валютой по умолчанию',
			'uk-ua' => 'курс 1 робить цю валюту валютою за замовчуванням',
		];

		foreach ($phrases as $locale => $phrase) {
			$_ = [];

			require DIR_APPLICATION . 'language/' . $locale . '/localisation/currency.php';

			$hint = $_['help_value_hint'] ?? '';

			Assert::contains('1', $hint, $locale . ' hint must mention the default currency rate');
			Assert::contains($phrase, $hint, $locale . ' hint must mention the save-time recalculation');
		}
	},
];
