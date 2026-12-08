<?php
/**
 * Prefix invalidation must finish the SCAN walk.
 *
 * `Cache\Redis::delete()` used to collect keys with
 *
 *     while ($scan_keys = $this->cache->scan($iterator, $pattern, 1000)) { … }
 *
 * Treating a falsy batch as "done" is wrong: SCAN signals completion with the
 * **cursor** (`0`), and an empty batch in the middle of the keyspace is normal.
 * phpredis returns the (possibly empty) array of every call and — under the
 * default `SCAN_NORETRY` — never `false`, so the walk has to be driven by the
 * cursor alone:
 *
 *   - `while ($batch)` stopped at the first empty batch, so the fallback
 *     `del($prefix)` removed a key that never existed and the invalidation was a
 *     silent no-op. On a 2 000-key production database `oc_dockercart_redirects`
 *     stayed stale for the whole TTL, and one prefix in N was affected at random.
 *   - a `while ($batch !== false)` "fix" would hang forever on a prefix with no
 *     matching keys, because phpredis never returns `false` in that mode.
 *   - the server-side cursor walk over 25 keys with `count=5` produced 45 empty
 *     batches out of 46, which is why the bug only appears on a large keyspace.
 *
 * The adaptor takes a pre-connected client as its optional second argument, so
 * the walk can be replayed here against a scripted stand-in: no redis extension,
 * no server, no network — the suite stays dependency-free.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

if (!defined('CACHE_PREFIX')) {
	define('CACHE_PREFIX', 'oc_');
}

require_once DIR_SYSTEM . 'library/cache/redis.php';

/**
 * Scripted stand-in for the \Redis client.
 *
 * `scan()` replays `[keys, cursorAfter]` steps (and fails when the adaptor asks
 * for more steps than scripted, which is how an accidental infinite loop shows
 * up), `del()` records every batch it was asked to remove.
 */
final class RedisScanProbe {
	/** @var array<int, array{0: array<int, string>, 1: int}> */
	public array $scan_script = array();

	/** @var array<int, array{pattern: string, count: int}> */
	public array $scan_calls = array();

	/** @var array<int, array<int, string>> */
	public array $del_calls = array();

	public function scan(&$iterator, $pattern, $count = 0) {
		$this->scan_calls[] = array('pattern' => $pattern, 'count' => (int) $count);

		$index = count($this->scan_calls) - 1;

		if (!isset($this->scan_script[$index])) {
			throw new TestFailure('scan() was called ' . count($this->scan_calls) . ' times but the script has ' . count($this->scan_script) . ' steps — the walk does not end');
		}

		$iterator = $this->scan_script[$index][1];

		return $this->scan_script[$index][0];
	}

	public function del($keys) {
		$keys = is_array($keys) ? array_values($keys) : array($keys);

		$this->del_calls[] = $keys;

		return count($keys);
	}

	/**
	 * @return array<int, string>
	 */
	public function deleted(): array {
		$deleted = array();

		foreach ($this->del_calls as $batch) {
			foreach ($batch as $key) {
				$deleted[] = $key;
			}
		}

		return $deleted;
	}
}

/**
 * @param array<int, array{0: array<int, string>, 1: int}> $script
 *
 * @return array{0: \Cache\Redis, 1: RedisScanProbe}
 */
function redis_scan_cache(array $script): array {
	$probe = new RedisScanProbe();
	$probe->scan_script = $script;

	// The injected connection is used as-is: the constructor must not try to open
	// its own \Redis (that would need the extension and a running server).
	return array(new \Cache\Redis(3600, $probe), $probe);
}

return array(
	'an empty batch mid-walk does not end the invalidation' => static function (): void {
		[$cache, $probe] = redis_scan_cache(array(
			array(array(), 5000),
			array(array('oc_layout.route.0.abc'), 0),
		));

		Assert::same(1, $cache->delete('layout'), 'the key found after the empty batch is deleted');
		Assert::same(array('oc_layout.route.0.abc'), $probe->deleted(), 'and it is the key that was left behind before the fix');
		Assert::count(2, $probe->scan_calls, 'the walk continued past the empty batch');
		Assert::same('oc_layout*', $probe->scan_calls[0]['pattern'], 'the whole prefix is matched, not an exact key');
		Assert::same(1000, $probe->scan_calls[0]['count'], 'batches are requested in blocks of 1000');
	},

	'a prefix with no matching keys ends on the cursor and deletes nothing' => static function (): void {
		[$cache, $probe] = redis_scan_cache(array(
			array(array(), 208),
			array(array(), 424),
			array(array(), 0),
		));

		Assert::same(0, $cache->delete('dockercart_redirects'), 'no keys, no count');
		Assert::count(3, $probe->scan_calls, 'every empty batch was walked instead of ending the loop');
		Assert::count(0, $probe->del_calls, 'no DEL at all — the old code sent DEL for the exact key here');
	},

	'a walk that finishes in one batch still deletes its keys' => static function (): void {
		[$cache, $probe] = redis_scan_cache(array(
			array(array('oc_banner.1.en-gb', 'oc_banner.1.ru-ua'), 0),
		));

		Assert::same(2, $cache->delete('banner'), 'the batch that carries cursor 0 is processed');
		Assert::same(array(array('oc_banner.1.en-gb', 'oc_banner.1.ru-ua')), $probe->del_calls, 'one DEL with both keys');
		Assert::count(1, $probe->scan_calls, 'a single scan call ends the walk');
	},

	'keys are deleted in chunks so a big prefix does not build one huge argument list' => static function (): void {
		$batches = array();

		for ($batch = 0; $batch < 3; $batch++) {
			$size = ($batch === 2) ? 500 : 1000;
			$keys = array();

			for ($i = 0; $i < $size; $i++) {
				$keys[] = 'oc_product.' . ($batch * 1000 + $i);
			}

			$batches[] = array($keys, ($batch === 2) ? 0 : ($batch + 1) * 3000);
		}

		[$cache, $probe] = redis_scan_cache($batches);

		Assert::same(2500, $cache->delete('product'), 'the returned count is the number of removed keys');

		$sizes = array_map('count', $probe->del_calls);

		Assert::same(array(1000, 1000, 500), $sizes, 'DEL is sent per 1000 keys');
		Assert::count(2500, $probe->deleted(), 'every key reached DEL exactly once');
	},

	'a key returned twice by SCAN is deleted once' => static function (): void {
		[$cache, $probe] = redis_scan_cache(array(
			array(array('oc_blog.post.1', 'oc_blog.post.1'), 100),
			array(array('oc_blog.post.1', 'oc_blog.post.2'), 0),
		));

		Assert::same(2, $cache->delete('blog.'), 'duplicates do not inflate the count');
		Assert::same(array('oc_blog.post.1', 'oc_blog.post.2'), $probe->deleted(), 'each key is passed to DEL once');
	},

	'the wildcard key still drops the whole namespace prefix' => static function (): void {
		[$cache, $probe] = redis_scan_cache(array(
			array(array('oc_layout.route.0.abc', 'oc_product.1'), 0),
		));

		Assert::same(2, $cache->delete('*'), 'delete(\'*\') removes every entry under CACHE_PREFIX');

		// The adaptor always appends `*` to the prefix, so a `*` argument becomes `**`.
		// Redis glob treats `**` exactly like `*`, and the literal-key behaviour of the
		// old code depended on it (a trailing `*` is what makes a prefix a prefix).
		Assert::same('oc_**', $probe->scan_calls[0]['pattern'], 'the wildcard stays a SCAN pattern, not a literal key');
	},
);
