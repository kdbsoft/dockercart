<?php
/**
 * Request::isSecure() — one HTTPS test for every cookie we set.
 *
 * Cookie `Secure` flags were decided in four places (framework.php, the catalog
 * startup/session pre-action, Cart\Customer and Cart\User) with three slightly
 * different expressions. A disagreement here is not cosmetic: `Secure` on a
 * plain-HTTP development host makes the session cookie disappear, and a missing
 * `Secure` on an HTTPS store lets the browser send it over HTTP.
 *
 * The helper must follow the *request scheme* only. `config_ssl` /
 * `DOCKERCART_SSL_ENABLED` describe the configured store URL and are not an
 * input: a request that arrives over HTTP must not receive a `Secure` cookie
 * just because the store is configured for TLS.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

require_once UPLOAD_DIR . '/system/library/request.php';

/**
 * Builds a Request without touching the process-wide superglobals.
 */
function request_is_secure_probe(array $server): bool {
	static $request = null;

	if ($request === null) {
		// Request::__construct() reads the superglobals; the helper itself is
		// pure and takes the array it must inspect.
		foreach (array('_GET', '_POST', '_REQUEST', '_COOKIE', '_FILES', '_SERVER') as $global) {
			if (!isset($GLOBALS[$global]) || !is_array($GLOBALS[$global])) {
				$GLOBALS[$global] = array();
			}
		}

		$request = new Request();
	}

	return $request->isSecure($server);
}

return [
	'request isSecure: HTTPS server variable forms' => static function (): void {
		Assert::true(request_is_secure_probe(array('HTTPS' => 'on')));
		Assert::true(request_is_secure_probe(array('HTTPS' => '1')));
		Assert::true(request_is_secure_probe(array('HTTPS' => 'ON')), 'nginx/Apache casing differs');
		Assert::true(request_is_secure_probe(array('HTTPS' => true)), 'system/startup.php normalises the flag to a bool');

		Assert::false(request_is_secure_probe(array('HTTPS' => 'off')));
		Assert::false(request_is_secure_probe(array('HTTPS' => '0')));
		Assert::false(request_is_secure_probe(array('HTTPS' => false)));
		Assert::false(request_is_secure_probe(array()));
	},

	'request isSecure: X-Forwarded-Proto from the front-end proxy' => static function (): void {
		Assert::true(request_is_secure_probe(array('HTTP_X_FORWARDED_PROTO' => 'https')));
		Assert::true(request_is_secure_probe(array('HTTP_X_FORWARDED_PROTO' => 'HTTPS')));
		Assert::true(request_is_secure_probe(array('HTTP_X_FORWARDED_PROTO' => 'https,http')), 'the first value is the client protocol');

		Assert::false(request_is_secure_probe(array('HTTP_X_FORWARDED_PROTO' => 'http')));
		Assert::false(request_is_secure_probe(array('HTTP_X_FORWARDED_PROTO' => 'http,https')), 'a later https must not win');
		Assert::false(request_is_secure_probe(array('HTTP_X_FORWARDED_PROTO' => '')));
	},

	'request isSecure: local plain HTTP stays insecure' => static function (): void {
		// http://127.0.0.1:8080 — the development host. A `Secure` cookie here
		// would never come back, so the check must be false.
		Assert::false(request_is_secure_probe(array(
			'HTTP_HOST' => '127.0.0.1:8080',
			'HTTPS' => 'off',
			'SERVER_PORT' => '8080',
		)));
	},

	'request isSecure: an explicit true X-Forwarded-Proto wins over HTTPS=off' => static function (): void {
		// nginx inside the stack sets both; a TLS-terminating proxy may set only
		// the header while PHP still sees no HTTPS flag.
		Assert::true(request_is_secure_probe(array('HTTPS' => 'off', 'HTTP_X_FORWARDED_PROTO' => 'https')));
	},

	'cookies: every session cookie site uses the helper' => static function (): void {
		$sites = array(
			'upload/system/framework.php',
			'upload/catalog/controller/startup/session.php',
			'upload/system/library/cart/customer.php',
			'upload/system/library/cart/user.php',
		);

		foreach ($sites as $file) {
			$source = repo_file($file);

			Assert::true(
				strpos($source, 'isSecure(') !== false,
				$file . ' must derive the cookie Secure flag from Request::isSecure()'
			);

			Assert::true(
				strpos($source, 'HTTP_X_FORWARDED_PROTO') === false,
				$file . ' still duplicates the HTTPS detection — use Request::isSecure()'
			);
		}
	},
];
