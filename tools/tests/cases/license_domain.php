<?php
/**
 * License domain resolution for CLI workers.
 *
 * The scheduler's license_check worker boots with `HTTP_HOST=localhost`
 * (OpenCart needs a host to start). Licensing is bound to the store's public
 * domain, so validating from that fake host made the licensing server answer
 * `domain_mismatch` for every license: the worker then marked them invalid and
 * disabled the extensions. The domain must fall back to `config_url` in Config
 * while real web requests keep using their Host header.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

if (!class_exists('DockercartLogger', false)) {
	require_once DIR_SYSTEM . 'library/dockercart_logger.php';
}

if (!class_exists('DockercartLicensing', false)) {
	require_once DIR_SYSTEM . 'library/dockercart/licensing.php';
}

function license_domain_library(string $config_url): DockercartLicensing {
	$config = new Config();
	$config->set('config_url', $config_url);

	$registry = new \Registry();
	$registry->set('config', $config);
	$registry->set('db', new FakeDb());

	return new DockercartLicensing($registry);
}

return [
	'CLI worker: localhost HTTP_HOST falls back to the configured store domain' => static function (): void {
		$previous = $_SERVER['HTTP_HOST'] ?? null;
		$_SERVER['HTTP_HOST'] = 'localhost';

		try {
			$licensing = license_domain_library('https://www.shop.example.com:8443/');

			Assert::same('shop.example.com', $licensing->getDomain(), 'licensing must validate the store domain, not localhost');
		} finally {
			if ($previous === null) {
				unset($_SERVER['HTTP_HOST']);
			} else {
				$_SERVER['HTTP_HOST'] = $previous;
			}
		}
	},

	'CLI worker: a missing HTTP_HOST falls back to config_url too' => static function (): void {
		$previous = $_SERVER['HTTP_HOST'] ?? null;
		unset($_SERVER['HTTP_HOST']);

		try {
			$licensing = license_domain_library('http://store.example.net');

			Assert::same('store.example.net', $licensing->getDomain());
		} finally {
			if ($previous !== null) {
				$_SERVER['HTTP_HOST'] = $previous;
			}
		}
	},

	'web request: the actual Host still wins and is normalised as before' => static function (): void {
		$previous = $_SERVER['HTTP_HOST'] ?? null;
		$_SERVER['HTTP_HOST'] = 'WWW.Alias.Example.com:8080';

		try {
			$licensing = license_domain_library('https://canonical.example.com');

			Assert::same('alias.example.com', $licensing->getDomain(), 'web requests keep Host-based detection (www/port stripped)');
		} finally {
			if ($previous === null) {
				unset($_SERVER['HTTP_HOST']);
			} else {
				$_SERVER['HTTP_HOST'] = $previous;
			}
		}
	},
];
