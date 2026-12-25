<?php
/**
 * @package		OpenCart
 * @author		Daniel Kerr
 * @copyright	Copyright (c) 2005 - 2017, OpenCart, Ltd. (https://www.opencart.com/)
 * @license		https://opensource.org/licenses/GPL-3.0
 * @link		https://www.opencart.com
*/

/**
* Model class
 *
 * @mixin Registry
*/
abstract class Model {
	protected $registry;

	public function __construct($registry) {
		$this->registry = $registry;
	}

	public function __get($key) {
		return $this->registry->get($key);
	}

	public function __set($key, $value) {
		$this->registry->set($key, $value);
	}

	/**
	 * Scheme-correct storefront base URL, ending with a slash.
	 *
	 * Same rule as `Controller::storefrontBaseUrl()`: follow
	 * `Request::isSecure()` (including `X-Forwarded-Proto`), pick the https
	 * configured base for a secure request and never emit http there.
	 *
	 * @return string
	 */
	protected function storefrontBaseUrl(): string {
		$request = $this->registry->get('request');
		$config = $this->registry->get('config');

		$secure = is_object($request) && method_exists($request, 'isSecure') && $request->isSecure();

		$config_url = '';
		$config_ssl = '';

		if (is_object($config) && method_exists($config, 'get')) {
			$config_url = (string)$config->get('config_url');
			$config_ssl = (string)$config->get('config_ssl');
		}

		$http_fallback = defined('HTTP_CATALOG') ? (string)HTTP_CATALOG : (defined('HTTP_SERVER') ? (string)HTTP_SERVER : '');
		$https_fallback = defined('HTTPS_CATALOG') ? (string)HTTPS_CATALOG : (defined('HTTPS_SERVER') ? (string)HTTPS_SERVER : '');

		return \Dockercart\Catalog\StorefrontUrl::base($secure, $config_url, $config_ssl, $http_fallback, $https_fallback);
	}

	/**
	 * Public storefront base preferring the configured https URL (emails,
	 * background jobs and links that outlive this request).
	 *
	 * @return string
	 */
	protected function publicStorefrontBaseUrl(): string {
		$config = $this->registry->get('config');

		$config_url = '';
		$config_ssl = '';

		if (is_object($config) && method_exists($config, 'get')) {
			$config_url = (string)$config->get('config_url');
			$config_ssl = (string)$config->get('config_ssl');
		}

		$http_fallback = defined('HTTP_CATALOG') ? (string)HTTP_CATALOG : (defined('HTTP_SERVER') ? (string)HTTP_SERVER : '');
		$https_fallback = defined('HTTPS_CATALOG') ? (string)HTTPS_CATALOG : (defined('HTTPS_SERVER') ? (string)HTTPS_SERVER : '');

		return \Dockercart\Seo\StoreUrl::base(
			$config_url !== '' ? $config_url : $http_fallback,
			$config_ssl !== '' ? $config_ssl : $https_fallback
		);
	}
}