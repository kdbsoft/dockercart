<?php
/**
 * `Cache::set()` must honour its third argument.
 *
 * The signature has always been `set($key, $value, $expire = null)` in every
 * call site — the admin dashboard caches for 300 s, the menu counters for
 * 900 s, the auto-renew markers for 86400 s — but the adaptors accepted only
 * `($key, $value)` and silently dropped the TTL (PHP ignores extra arguments
 * on a userland function). Everything therefore lived exactly `cache_expire`
 * (3600 s):
 *
 *   - the dashboard showed numbers up to an hour old instead of 5 minutes;
 *   - the hourly `INSERT … SELECT` auto-renew pass ran every hour instead of
 *     once per day (its marker is `86400`).
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

return array(
	'Cache::set forwards the TTL to the adaptor' => static function (): void {
		$source = repo_file('upload/system/library/cache.php');

		Assert::contains('public function set($key, $value, $expire = null)', $source, 'the facade takes an optional TTL');
		Assert::contains('return $this->adaptor->set($key, $value, $expire);', $source, 'and passes it on instead of dropping it');
	},

	'every adaptor accepts and applies the TTL' => static function (): void {
		foreach (array('redis', 'file', 'apc') as $engine) {
			$source = repo_file('upload/system/library/cache/' . $engine . '.php');

			Assert::contains('public function set($key, $value, $expire = null)', $source, $engine . ': the adaptor signature');
			Assert::contains('(int) $expire <= 0', $source, $engine . ': an empty/zero TTL falls back to cache_expire');
		}

		$redis = repo_file('upload/system/library/cache/redis.php');
		Assert::contains('setex(', $redis, 'redis writes value + TTL atomically');
		Assert::true(!strpos($redis, '->expire('), 'redis must not use SET followed by a separate EXPIRE');
	},

	'the file engine writes the requested expiry into the file name' => static function (): void {
		if (!defined('DIR_CACHE')) {
			$dir = sys_get_temp_dir() . '/dc-cache-ttl-' . getmypid() . '/';

			if (!is_dir($dir)) {
				mkdir($dir, 0777, true);
			}

			define('DIR_CACHE', $dir);
		}

		require_once DIR_SYSTEM . 'library/cache/file.php';

		$file = new \Cache\File(3600);

		$file->set('ttl.probe.short', 'v', 5);
		$file->set('ttl.probe.default', 'v');

		$short = glob(DIR_CACHE . 'cache.ttl.probe.short.*');
		$default = glob(DIR_CACHE . 'cache.ttl.probe.default.*');

		Assert::true(!empty($short), 'the short-TTL entry was written');
		Assert::true(!empty($default), 'the default-TTL entry was written');

		$short_expiry = (int) substr((string) strrchr($short[0], '.'), 1);
		$default_expiry = (int) substr((string) strrchr($default[0], '.'), 1);
		$now = time();

		Assert::true($short_expiry > $now + 2 && $short_expiry <= $now + 5, 'a 5 s entry expires in ~5 s, not in an hour');
		Assert::true($default_expiry > $now + 3500, 'no TTL means cache_expire');

		// Read back through the same object: the value survives and the engine
		// still honours the filename-based expiry.
		Assert::same('v', $file->get('ttl.probe.short'));

		$file->delete('ttl.probe');
		Assert::same(false, $file->get('ttl.probe.short'), 'delete() takes the whole prefix, as before');
	},
);
