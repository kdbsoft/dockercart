<?php
namespace Cache;
class Redis {
	private $expire;
	private $cache;

	public function __construct($expire) {
		$this->expire = $expire;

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
		$prefix = CACHE_PREFIX . $key;
		$pattern = $prefix . '*';

		$iterator = null;
		$keys = array();

		while ($scan_keys = $this->cache->scan($iterator, $pattern, 1000)) {
			foreach ($scan_keys as $scan_key) {
				$keys[] = $scan_key;
			}
		}

		if ($keys) {
			$this->cache->del($keys);
		} else {
			$this->cache->del($prefix);
		}
	}

	public function flush() {
		$this->cache->flushDb();
	}
}