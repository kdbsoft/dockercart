<?php
/**
 * Scheme-correct storefront base URL (Dockercart\Catalog\StorefrontUrl).
 *
 * Older generated configs kept `HTTP_SERVER` / `config_url` as the http base even
 * on an HTTPS store, so concatenating them into the listing load-more `data-url`
 * emitted `http://…` on HTTPS pages — mixed content, the browser blocked the
 * fetch. The helper follows the request scheme (Request::isSecure(), incl.
 * X-Forwarded-Proto) and never returns http for an HTTPS request.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Catalog\StorefrontUrl;

return array(
	'storefront url: selects the base matching the request scheme' => static function (): void {
		Assert::same(
			'https://store.example/',
			StorefrontUrl::base(true, 'http://store.example/', 'https://store.example/', 'http://fallback/', 'https://fallback/'),
			'an HTTPS request takes the ssl base'
		);
		Assert::same(
			'http://store.example/',
			StorefrontUrl::base(false, 'http://store.example/', 'https://store.example/', 'http://fallback/', 'https://fallback/'),
			'a plain HTTP request keeps the http base'
		);
	},

	'storefront url: falls back to the server constants when config is empty' => static function (): void {
		Assert::same(
			'https://fallback/',
			StorefrontUrl::base(true, '', '', 'http://fallback/', 'https://fallback/')
		);
		Assert::same(
			'http://fallback/',
			StorefrontUrl::base(false, '', '', 'http://fallback/', 'https://fallback/')
		);
	},

	'storefront url: a secure request never gets an http URL' => static function (): void {
		Assert::same(
			'https://store.example/',
			StorefrontUrl::base(true, '', 'http://store.example/'),
			'a stale http config_ssl is upgraded for the HTTPS request'
		);
	},

	'storefront url: normalises the trailing slash and keeps the base path' => static function (): void {
		Assert::same(
			'https://store.example/shop/',
			StorefrontUrl::base(true, '', 'https://store.example/shop//')
		);
		Assert::same('', StorefrontUrl::base(true, '', ''));
	},

	'storefront url: the base controller helper follows Request::isSecure' => static function (): void {
		if (!class_exists('Controller', false)) {
			require_once DIR_SYSTEM . 'engine/controller.php';
		}

		$request = new class {
			public bool $secure = true;

			public function isSecure(): bool {
				return $this->secure;
			}
		};

		$config = new \Config();
		$config->set('config_url', 'http://store.example/');
		$config->set('config_ssl', 'https://store.example/');

		$registry = new \Registry();
		$registry->set('request', $request);
		$registry->set('config', $config);

		$controller = new class($registry) extends \Controller {
			public function base(): string {
				return $this->storefrontBaseUrl();
			}

			public function publicBase(): string {
				return $this->publicStorefrontBaseUrl();
			}
		};

		Assert::same('https://store.example/', $controller->base(), 'secure request uses the ssl base');
		Assert::same('https://store.example/', $controller->publicBase(), 'public URLs prefer the configured ssl base');

		$request->secure = false;
		$config->set('config_ssl', 'http://store.example/');

		Assert::same('http://store.example/', $controller->base(), 'plain request uses the http base');
		Assert::same('http://store.example/', $controller->publicBase(), 'public URLs keep http when no https base exists');

		$model = new class($registry) extends \Model {
			public function base(): string {
				return $this->storefrontBaseUrl();
			}
		};

		Assert::same('http://store.example/', $model->base(), 'models share the request-aware storefront base');
	},

	'storefront url: no raw HTTP/HTTPS base concatenation remains in controllers or models' => static function (): void {
		$roots = array(
			'upload/catalog/controller',
			'upload/catalog/model',
			'upload/admin/controller',
			'upload/admin/model',
		);

		$offenders = array();

		foreach ($roots as $root) {
			$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(REPO_ROOT . '/' . $root));

			foreach ($iterator as $file) {
				if (!$file->isFile() || $file->getExtension() !== 'php') {
					continue;
				}

				$source = (string)file_get_contents($file->getPathname());

				if (preg_match('/(?:HTTP|HTTPS)_(?:SERVER|CATALOG)\s*\./', $source)) {
					$offenders[] = substr($file->getPathname(), strlen(REPO_ROOT) + 1);
				}
			}
		}

		Assert::same(array(), $offenders, 'core controllers/models must build URLs through the base-URL helpers, not raw http/https constants');
	},

	'storefront url: every listing load-more URL uses the request-aware base' => static function (): void {
		$controllers = array(
			'upload/catalog/controller/product/category.php',
			'upload/catalog/controller/product/search.php',
			'upload/catalog/controller/product/special.php',
			'upload/catalog/controller/product/new_arrivals.php',
			'upload/catalog/controller/product/manufacturer.php',
		);

		$helper = repo_file('upload/system/engine/controller.php');
		Assert::contains('protected function storefrontBaseUrl(): string', $helper, 'the base controller exposes the shared helper');
		Assert::contains("->isSecure()", $helper, 'the helper must follow the request scheme');
		Assert::contains('StorefrontUrl::base(', $helper, 'the helper delegates the decision to the tested library');

		foreach ($controllers as $file) {
			$source = repo_file($file);

			Assert::contains("\$this->storefrontBaseUrl() . 'index.php?route=product/", $source, $file . ' must build load-more URLs from the request-aware base');
			Assert::notContains("HTTP_SERVER . 'index.php?route=product/", $source, $file . ' must not build load-more URLs from the HTTP_SERVER constant');
		}
	},
);
