<?php
/**
 * @package		OpenCart
 * @author		Daniel Kerr
 * @copyright	Copyright (c) 2005 - 2017, OpenCart, Ltd. (https://www.opencart.com/)
 * @license		https://opensource.org/licenses/GPL-3.0
 * @link		https://www.opencart.com
*/

/**
* Cache class
*/
class Cache {
	private $adaptor;
	
	/**
	 * Constructor
	 *
	 * @param	string	$adaptor	The type of storage for the cache.
	 * @param	int		$expire		Optional parameters
	 *
 	*/
	public function __construct($adaptor, $expire = 3600) {
		$class = 'Cache\\' . $adaptor;

		if (class_exists($class)) {
			$this->adaptor = new $class($expire);
		} else {
			throw new \Exception('Error: Could not load cache adaptor ' . $adaptor . ' cache!');
		}
	}
	
    /**
     * Gets a cache by key name.
     *
     * @param	string $key	The cache key name
     *
     * @return	string
     */
	public function get($key) {
		$data = $this->adaptor->get($key);

		if ($data === null) {
			return false;
		}

		return $data;
	}
	
    /**
     * Sets a cache entry.
     *
     * @param	string	$key	The cache key
	 * @param	string	$value	The cache value
	 * @param	int		$expire	Optional TTL in seconds; defaults to the engine's
	 *							`cache_expire`. Before this argument was forwarded the
	 *							adaptors silently ignored it, so a 5-minute dashboard block
	 *							and a 1-day "run once" marker both lived exactly one hour.
     */
	public function set($key, $value, $expire = null) {
		return $this->adaptor->set($key, $value, $expire);
	}
   
    /**
     * Drops every entry stored under a prefix — the argument is a prefix, not a
     * single key: `delete('layout')` removes `layout.route.1.abc`,
     * `layout.modules.7.xyz` and so on, `delete('*')` clears the whole
     * `CACHE_PREFIX` namespace.
     *
     * @param	string	$key	The cache key prefix
     *
     * @return	int|null	Number of dropped entries where the adaptor can count them
     *					(redis); an adaptor that cannot report a count returns its own value.
     */
	public function delete($key) {
		return $this->adaptor->delete($key);
	}

	/**
	 * Clear all cache
	 */
	public function flush() {
		if (method_exists($this->adaptor, 'flush')) {
			return $this->adaptor->flush();
		}
	}
}
