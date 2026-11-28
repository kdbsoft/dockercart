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

	public function refresh($force = false): bool {
		$this->force_flags[] = (bool)$force;

		return true;
	}
}

final class CurrencyRefreshTestLoader {
	public function __construct(private \Registry $registry, private object $engine) {
	}

	public function model(string $route): void {
		$this->registry->set('model_' . str_replace('/', '_', $route), $this->engine);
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
];
