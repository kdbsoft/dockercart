<?php
/**
 * DockercartLogger reads its debug flag from Config only.
 *
 * Older code fell back to `SELECT value FROM oc_setting` whenever the key was
 * absent/falsy; every logger instance repeated the full-table scan (the table
 * has no index on `key`). Settings are already loaded into Config during
 * startup, so a missing key means the module has no debug switch — never a
 * reason to query the database.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

if (!class_exists('DockercartLogger', false)) {
	require_once DIR_SYSTEM . 'library/dockercart_logger.php';
}

function dockercart_logger_registry(Config $config, FakeDb $db): \Registry {
	$registry = new \Registry();
	$registry->set('config', $config);
	$registry->set('db', $db);

	return $registry;
}

return array(
	'a missing debug key is disabled without a database query' => static function (): void {
		$config = new Config();
		$config->set('module_dockercart_filter_status', '1');
		$config->set('module_dockercart_filter_mode', 'all');

		$db = new FakeDb();
		$logger = new DockercartLogger(dockercart_logger_registry($config, $db), 'filter');

		Assert::false($logger->isDebugEnabled(), 'missing debug key defaults to off');
		Assert::same(array(), $db->queries, 'no database lookup for a missing key');
	},

	'debug values 0 and 1 come from Config and never reach the database' => static function (): void {
		foreach (array('0' => false, '1' => true, 'true' => true) as $value => $expected) {
			$config = new Config();
			$config->set('module_dockercart_filter_debug', $value);

			$db = new FakeDb();
			$logger = new DockercartLogger(dockercart_logger_registry($config, $db), 'filter');

			Assert::same($expected, $logger->isDebugEnabled(), 'debug=' . $value);
			Assert::same(array(), $db->queries, 'debug=' . $value . ' must not query the database');
		}
	},

	'the per-instance cache refreshes via refreshDebugSetting' => static function (): void {
		$config = new Config();
		$db = new FakeDb();
		$logger = new DockercartLogger(dockercart_logger_registry($config, $db), 'filter');

		Assert::false($logger->isDebugEnabled(), 'initially off');

		$config->set('module_dockercart_filter_debug', '1');

		Assert::false($logger->isDebugEnabled(), 'cached value stays until refresh');
		Assert::same(array(), $db->queries, 'cache check must not query');

		$logger->refreshDebugSetting();

		Assert::true($logger->isDebugEnabled(), 'refresh picks up the new Config value');
		Assert::same(array(), $db->queries, 'refresh still reads Config only');
	},

	'license maps to config_error_log and licensing uses its module key, both without a database fallback' => static function (): void {
		$config = new Config();
		$config->set('config_error_log', '1');
		$config->set('module_dockercart_licensing_debug', '1');

		$db = new FakeDb();

		$license_logger = new DockercartLogger(dockercart_logger_registry($config, $db), 'license');
		Assert::true($license_logger->isDebugEnabled());

		$licensing_logger = new DockercartLogger(dockercart_logger_registry($config, $db), 'licensing');
		Assert::true($licensing_logger->isDebugEnabled());

		Assert::same(array(), $db->queries);
	},

	'the logger source contains no oc_setting fallback query' => static function (): void {
		$source = repo_file('upload/system/library/dockercart_logger.php');

		Assert::notContains('$db->query', $source, 'logger must not query the database');
		Assert::contains("config->has(\$this->debug_config_key)", $source, 'missing key is checked with Config::has()');
	},

	'framework timezone lookup selects only value and is not a SELECT *' => static function (): void {
		$source = repo_file('upload/system/framework.php');

		Assert::contains('SELECT `value` FROM " . DB_PREFIX . "setting WHERE `key` = \'config_timezone\' AND store_id = \'0\' LIMIT 1', $source);
		Assert::notContains('SELECT * FROM " . DB_PREFIX . "setting WHERE `key` = \'config_timezone\'', $source);
	},

	'the setting key index migration is idempotent' => static function (): void {
		$sql = repo_file('docker/mysql/migrations/20261225_setting_key_index.sql');

		Assert::contains('ADD INDEX IF NOT EXISTS `idx_setting_key` (`key`)', $sql, 'index on oc_setting(key), re-runnable');
		Assert::contains('ALTER TABLE `oc_setting`', $sql);
	},
);
