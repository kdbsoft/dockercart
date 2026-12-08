<?php
namespace Cache;
class Redis {
	private $expire;
	private $cache;

	/**
	 * @param int         $expire
	 * @param \Redis|null $connection Pre-connected client (tests only); when null the
	 *                                adaptor opens its own connection as before.
	 */
	public function __construct($expire, $connection = null) {
		$this->expire = $expire;

		if ($connection !== null) {
			$this->cache = $connection;

			return;
		}

		$hostname = defined('REDIS_HOSTNAME') ? REDIS_HOSTNAME : 'redis';
		$port = defined('REDIS_PORT') ? (int) REDIS_PORT : 6379;

		$this->cache = new \Redis();
		$this->cache->pconnect($hostname, $port);

		if (defined('REDIS_PASSWORD') && REDIS_PASSWORD) {
			$this->cache->auth(REDIS_PASSWORD);
		}
	}

	public function get($key) {
		$data = $this->cache->get(CACHE_PREFIX . $key);

		return json_decode($data, true);
	}

	public function set($key, $value, $expire = null) {
		$expire = ($expire === null || (int) $expire <= 0) ? (int) $this->expire : (int) $expire;

		// SETEX keeps the payload and its TTL in one atomic command: a SET
		// followed by a separate EXPIRE leaves a key that never expires if the
		// second round trip fails.
		return $this->cache->setex(CACHE_PREFIX . $key, $expire, json_encode($value));
	}

	public function delete($key) {
		$pattern = CACHE_PREFIX . $key . '*';

		$keys = array();
		$iterator = null;

		// SCAN finishes on the cursor, never on the batch size: phpredis returns the
		// (possibly empty) result of every call and only reports "done" with cursor 0.
		// `while ($batch = scan(...))` therefore stopped at the first empty batch —
		// on a 2 000-key database that silently left `oc_dockercart_redirects` (and
		// one prefix in N) in place for the whole TTL.
		do {
			$batch = $this->cache->scan($iterator, $pattern, 1000);

			if (is_array($batch)) {
				foreach ($batch as $scan_key) {
					// SCAN may return the same key more than once.
					$keys[$scan_key] = true;
				}
			}
		} while ((int) $iterator !== 0);

		$deleted = 0;

		foreach (array_chunk(array_keys($keys), 1000) as $chunk) {
			$deleted += (int) $this->cache->del($chunk);
		}

		return $deleted;
	}

	public function flush() {
		$this->cache->flushDb();
	}
}