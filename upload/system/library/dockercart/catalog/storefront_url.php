<?php
declare(strict_types=1);

namespace Dockercart\Catalog;

/**
 * Scheme-correct storefront base URL for in-page URLs and AJAX endpoints.
 *
 * `config_url` / `config_ssl` are the configured store bases: for the main
 * store both mirror the generated `config.php` effective URL
 * (`system/config/default.php`), while additional stores keep per-store rows.
 * Older generated configs kept `HTTP_SERVER` as the http base, so building an
 * AJAX URL from it emitted `http://…` on an HTTPS page — mixed content, so the
 * browser blocked the load-more fetch. The generated constants now mirror the
 * effective URL when TLS is enabled, but the configured values still need the
 * request-aware base.
 *
 * The scheme follows the *request* (`Request::isSecure()`, which also honours
 * `X-Forwarded-Proto` from the TLS-terminating proxy), not the store setting:
 * an HTTPS request must never get an http URL, even if the configured base
 * still carries http (e.g. an install behind an external TLS proxy).
 *
 * @package    DockerCart
 * @subpackage Library
 */
final class StorefrontUrl {
	/**
	 * Base URL for the current request, always ending with a slash ('' when
	 * neither the config nor the server constant provides a base).
	 *
	 * @param	bool	$secure		whether the current request arrived over HTTPS
	 * @param	string	$config_url	configured store base (`config_url`)
	 * @param	string	$config_ssl	configured SSL base (`config_ssl`)
	 * @param	string	$http_server	fallback `HTTP_SERVER` constant
	 * @param	string	$https_server	fallback `HTTPS_SERVER` constant
	 * @return	string
	 */
	public static function base(bool $secure, string $config_url, string $config_ssl, string $http_server = '', string $https_server = ''): string {
		$base = trim($secure ? $config_ssl : $config_url);

		if ($base === '') {
			$base = trim($secure ? $https_server : $http_server);
		}

		// A secure request must never be answered with an http URL, even when
		// the configured ssl base is stale or TLS is terminated upstream.
		if ($secure && stripos($base, 'http://') === 0) {
			$base = 'https://' . substr($base, 7);
		}

		if ($base === '') {
			return '';
		}

		return rtrim($base, '/') . '/';
	}
}
