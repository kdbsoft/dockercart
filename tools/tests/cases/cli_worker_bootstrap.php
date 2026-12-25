<?php
/**
 * CLI worker bootstrap and cross-user cache/lock guards.
 *
 * The scheduler container runs workers as root while admin/API requests run
 * as www-data. These cases pin the two failure modes that followed:
 *  - the license_check worker booted with classes that do not exist in the
 *    OpenCart 3 codebase (fatal exit 255 on every scheduled run);
 *  - sitemap and extension-store cache files written by root were 0644, so a
 *    later www-data admin run could not open/overwrite them.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

if (!defined('DIR_STORAGE')) {
	define('DIR_STORAGE', sys_get_temp_dir() . '/dockercart-cli-worker-tests/');
}

return [
	'license_check worker bootstraps the OpenCart engine instead of nonexistent Opencart\\... classes' => static function (): void {
		$source = repo_file('upload/bin/dockercart_license_check.php');

		Assert::notContains('\\Opencart\\', $source, 'OpenCart 3 classes are global, not namespaced');
		Assert::contains("require_once DIR_SYSTEM . 'startup.php';", $source, 'the worker must load the engine/autoloader');
		Assert::contains('new Registry()', $source, 'registry must be the global OpenCart Registry');
		Assert::contains('new Config()', $source, 'config must be the global OpenCart Config');
		Assert::contains('new DB(', $source, 'database must be the global OpenCart DB wrapper');
		Assert::contains("\$registry->set('config', \$config)", $source);
		Assert::contains("\$registry->set('db', \$db)", $source);

		$settings_at = strpos($source, 'SELECT * FROM `" . DB_PREFIX . "setting` WHERE store_id = \'0\'');
		$licensing_at = strpos($source, 'new DockercartLicensing($registry)');

		Assert::true($settings_at !== false && $licensing_at !== false && $settings_at < $licensing_at, 'store settings load into Config before DockercartLicensing is constructed');
	},

	'sitemap generator: shared lock accepts an inherited read-only file and index/gzip writes are atomic' => static function (): void {
		$source = repo_file('upload/bin/dockercart_sitemap_generate.php');

		Assert::contains('@chmod($lock_file, 0666)', $source, 'a lock created by root must stay writable for www-data');
		Assert::contains("\$lock_fp = @fopen(\$lock_file, 'r')", $source, 'flock() works on a read-only handle, so an existing 0644 lock must not fail');
		Assert::contains('$write_atomic = static function', $source, 'sitemap index/gzip must be written through a temp file + rename');
		Assert::notContains('@file_put_contents($gz', $source, 'gzip must not overwrite a root-owned file directly');
		Assert::notContains('@file_put_contents($target', $source, 'sitemap index must not overwrite a root-owned file directly');
		Assert::contains("glob(DIR_APPLICATION . '../sitemap*.tmp')", $source, 'stale gzip/index temp files are cleaned under the lock');
	},

	'extension_store: cache writes replace files atomically with a group-writable mode' => static function (): void {
		if (!class_exists('DockercartExtensionStore', false)) {
			require_once DIR_SYSTEM . 'library/dockercart/extension_store.php';
		}

		$base = sys_get_temp_dir() . '/dockercart-store-cache-test-' . bin2hex(random_bytes(4));
		$cache_dir = $base . '/cache/';

		$store = new DockercartExtensionStore(new Registry(), '1.0.0');
		$property = new ReflectionProperty(DockercartExtensionStore::class, 'cache_dir');
		$property->setAccessible(true);
		$property->setValue($store, $cache_dir);

		$method = new ReflectionMethod(DockercartExtensionStore::class, 'writeCacheFile');
		$method->setAccessible(true);

		try {
			$file = $cache_dir . 'yml_en.xml';

			// First write creates the missing directory.
			Assert::true($method->invoke($store, $file, 'first'), 'first cache write must succeed');
			Assert::true(is_dir($cache_dir), 'cache directory must be created');
			Assert::same('first', (string)file_get_contents($file));
			Assert::same(0664, fileperms($file) & 0777, 'cache files must stay group-writable for the other user');
			Assert::same(0775, fileperms($cache_dir) & 0777, 'cache directory must stay group-writable');
			Assert::same([], glob($cache_dir . '*.tmp') ?: [], 'no temp files left behind on success');

			// A later write replaces the previous file (even when it is read-only).
			chmod($file, 0444);
			Assert::true($method->invoke($store, $file, 'second'), 'replacement write must succeed');
			Assert::same('second', (string)file_get_contents($file));
			Assert::same(0664, fileperms($file) & 0777);
		} finally {
			foreach (glob($cache_dir . '*') ?: [] as $entry) {
				@chmod($entry, 0664);
				@unlink($entry);
			}

			@rmdir($cache_dir);
			@rmdir($base . '/cache');
			@rmdir($base);
		}
	},
];
