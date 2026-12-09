<?php
/**
 * Call-for-Price requests need a CSRF token and POST.
 *
 * `extension/module/dockercart_cfp_request/request` creates a real order
 * (status "Awaiting request") without touching the cart. It accepted any method
 * and had no CSRF check, so a third-party page could post a request in a
 * visitor's name — filling the order list and the call-for-price queue — from a
 * `GET` image tag or a hidden auto-submitting form.
 *
 * The fix is the same contract the checkout/cart endpoints use: POST only, and
 * `Controller::validateCsrf()` against the session token that
 * `common/header` publishes as `window.dcCsrfToken`.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * Body of a controller method ('' when missing).
 */
function cfp_csrf_method_source(string $file, string $method): string {
	$source = repo_file($file);
	$position = strpos($source, 'function ' . $method . '(');

	if ($position === false) {
		return '';
	}

	$start = strpos($source, '{', $position);

	if ($start === false) {
		return '';
	}

	$depth = 0;

	for ($i = $start, $length = strlen($source); $i < $length; $i++) {
		if ($source[$i] === '{') {
			$depth++;
		} elseif ($source[$i] === '}') {
			$depth--;

			if ($depth === 0) {
				return substr($source, $start, $i - $start + 1);
			}
		}
	}

	return '';
}

return [
	'cfp: the request action validates POST and the CSRF token' => static function (): void {
		$file = 'upload/catalog/controller/extension/module/dockercart_cfp_request.php';
		$request = cfp_csrf_method_source($file, 'request');

		Assert::true($request !== '', 'request() must exist');

		$method = strpos($request, "REQUEST_METHOD'] ?? '') !== 'POST'");
		$csrf = strpos($request, 'validateCsrf()');
		$order = strpos($request, 'createOrder(');

		Assert::true($method !== false, 'request() must reject non-POST requests');
		Assert::true($csrf !== false, 'request() must validate the CSRF token');
		Assert::true($order !== false, 'request() must still create the order');
		Assert::true($method < $order, 'the method check must run before the order is created');
		Assert::true($csrf < $order, 'the CSRF check must run before the order is created');

		// The checks live in the same if-chain as the existing validation, so a
		// rejection returns the JSON error block and never reaches the order.
		Assert::contains("isset(\$json['error'])", $request);

		// Throttle: a session may not create orders without bound.
		$throttle = cfp_csrf_method_source($file, 'isRateLimited');

		Assert::true($throttle !== '', 'the endpoint must keep a rate limit');
		Assert::contains('RATE_LIMIT', $throttle);
		Assert::contains('RATE_WINDOW', $throttle);
		Assert::contains('isRateLimited()', $request, 'request() must call the rate limiter');
	},

	'cfp: the browser sends the token the header publishes' => static function (): void {
		$js = repo_file('upload/catalog/view/theme/dockercart/javascript/cfp-request.js');

		Assert::contains('name="csrf_token"', $js, 'the modal form must carry a csrf_token field');
		Assert::contains('window.dcCsrfToken', $js, 'the token comes from the header');

		$header = repo_file('upload/catalog/view/theme/dockercart/template/common/header.twig');

		Assert::contains('window.dcCsrfToken', $header, 'common/header must publish the token');

		$header_controller = repo_file('upload/catalog/controller/common/header.php');

		Assert::contains("\$data['csrf_token'] = \$this->csrfToken();", $header_controller);
	},

	'cfp: the new errors are translated everywhere' => static function (): void {
		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$language = read_language_file(
				REPO_ROOT . '/upload/catalog/language/' . $locale . '/extension/module/dockercart_cfp_request.php'
			);

			foreach (array('error_csrf', 'error_method', 'error_rate_limit') as $key) {
				Assert::true(
					isset($language[$key]) && $language[$key] !== '',
					$locale . ' is missing ' . $key
				);
			}
		}
	},
];
