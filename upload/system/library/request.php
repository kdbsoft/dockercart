<?php
/**
 * @package		OpenCart
 * @author		Daniel Kerr
 * @copyright	Copyright (c) 2005 - 2017, OpenCart, Ltd. (https://www.opencart.com/)
 * @license		https://opensource.org/licenses/GPL-3.0
 * @link		https://www.opencart.com
*/

/**
* Request class
*/
class Request {
	public $get = array();
	public $post = array();
	public $request = array();
	public $cookie = array();
	public $files = array();
	public $server = array();
	
	/**
	 * Constructor
 	*/
	public function __construct() {
		$this->get = $this->clean($_GET);
		$this->post = $this->clean($_POST);
		$this->request = $this->clean($_REQUEST);
		$this->cookie = $this->clean($_COOKIE);
		$this->files = $this->clean($_FILES);
		$this->server = $this->clean($_SERVER);
	}
	
	/**
	 * Whether the current request arrived over HTTPS.
	 *
	 * This is the *actual* scheme of the request, never the configured store
	 * URL: `config_ssl` / `DOCKERCART_SSL_ENABLED` describe where the store is
	 * reachable, and may be enabled while a request still arrives over plain
	 * HTTP (TLS terminated by an external proxy, misconfigured port, a health
	 * probe on :80). Cookie flags must follow the request, not the setting.
	 *
	 * `X-Forwarded-Proto` is set by the nginx front end (which is the only path
	 * to Apache in this stack); the first value wins because some proxies append
	 * to the list. Trusting it cannot escalate a plain-HTTP request: at worst it
	 * yields a `Secure` cookie the browser will not send back over HTTP.
	 *
	 * @param	array|null	$server	override for tests, defaults to the cleaned $_SERVER
	 *
	 * @return	bool
	 */
	public function isSecure(?array $server = null): bool {
		$server = $server === null ? $this->server : $server;

		if (isset($server['HTTPS']) && is_scalar($server['HTTPS'])) {
			$https = strtolower(trim((string)$server['HTTPS']));

			if ($https === 'on' || $https === '1') {
				return true;
			}
		}

		if (isset($server['HTTP_X_FORWARDED_PROTO']) && is_scalar($server['HTTP_X_FORWARDED_PROTO'])) {
			$proto = strtolower(trim(explode(',', (string)$server['HTTP_X_FORWARDED_PROTO'])[0]));

			if ($proto === 'https') {
				return true;
			}
		}

		return false;
	}

	/**
     * 
	 * @param	mixed	$data
	 *
     * @return	array
     */
	public function clean($data) {
		if (is_array($data)) {
			foreach ($data as $key => $value) {
				unset($data[$key]);
				$data[$this->clean($key)] = $this->clean($value);
			}
		} else {
			$data = trim(htmlspecialchars($data ?? '', ENT_COMPAT, 'UTF-8'));
		}

		return $data;
	}
}
