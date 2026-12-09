<?php
/**
 * One-page checkout: every state-changing endpoint is CSRF-protected.
 *
 * The checkout controller answers JSON from `php://input`, so the panel's
 * `Controller::validateCsrf()` (which reads `$request->post`) cannot see the
 * token. The endpoints had no check at all: a cross-site form could set the
 * shipping/payment address, apply a coupon or voucher, spend reward points and —
 * through `confirm` — place an order in a visitor's session. `confirm` also
 * answered GET, so a prefetch/link could do it.
 *
 * The contract pinned here:
 *   - every mutating action calls guardCsrf() before touching the session;
 *   - the token is read from the JSON body or the X-CSRF-Token header;
 *   - confirm() requires POST;
 *   - the checkout template publishes the session token and its ajax() helper
 *     sends it as a header on every non-GET call;
 *   - the error strings exist in all three locales.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * Body of a controller method ('' when missing).
 */
function checkout_csrf_method_source(string $file, string $method): string {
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
	'checkout csrf: every mutating endpoint validates the token first' => static function (): void {
		$file = 'upload/catalog/controller/checkout/dockercart_checkout.php';

		// action => the first mutation it performs (the read branch of
		// payment_method runs before the guard and is intentionally allowed)
		$actions = array(
			'updateCart'       => '$this->cart->',
			'customer'         => '$this->session->data',
			'shipping_address' => '$this->session->data',
			'payment_address'  => '$this->session->data',
			'shipping_method'  => '$this->session->data',
			'payment_method'   => '$this->session->data["payment_method"] =',
			'coupon'           => '$this->session->data',
			'voucher'          => '$this->session->data',
			'reward'           => '$this->session->data',
			'confirm'          => '$this->session->data',
			'abandoned'        => 'persistContactData(',
		);

		foreach ($actions as $action => $mutation) {
			$body = checkout_csrf_method_source($file, $action);

			Assert::true($body !== '', $action . '() must exist');

			$guard = strpos($body, 'guardCsrf(');
			$change = strpos($body, $mutation);

			Assert::true($guard !== false, $action . '() must call guardCsrf()');
			Assert::true($change !== false, $action . '(): expected mutation not found (' . $mutation . ')');
			Assert::true($guard < $change, $action . '() must check CSRF before mutating state');
		}
	},

	'checkout csrf: confirm is POST-only' => static function (): void {
		$body = checkout_csrf_method_source(
			'upload/catalog/controller/checkout/dockercart_checkout.php',
			'confirm'
		);

		Assert::contains('REQUEST_METHOD', $body, 'confirm() must inspect the request method');
		Assert::contains('!== "POST"', $body, 'confirm() must require POST');
		Assert::contains('error_method', $body, 'a non-POST call must be answered, not processed');

		$method_check = strpos($body, 'REQUEST_METHOD');
		$order = strpos($body, 'model_checkout_order');

		Assert::true($method_check < $order, 'the method check must run before the order is written');
	},

	'checkout csrf: the token comes from the body or the X-CSRF-Token header' => static function (): void {
		$file = 'upload/catalog/controller/checkout/dockercart_checkout.php';

		$has = checkout_csrf_method_source($file, 'hasValidCsrf');
		$guard = checkout_csrf_method_source($file, 'guardCsrf');

		Assert::true($has !== '', 'hasValidCsrf() must exist');
		Assert::true($guard !== '', 'guardCsrf() must exist');

		Assert::contains("isset(\$data[\"csrf_token\"])", $has, 'the JSON body must be accepted');
		Assert::contains('HTTP_X_CSRF_TOKEN', $has, 'the header must be accepted');
		Assert::contains('hash_equals(', $has, 'the comparison must be constant-time');
		Assert::contains('session->data["csrf_token"]', $has, 'the token must be the session token');

		// A rejection answers JSON and returns false, so the caller stops.
		Assert::contains("\$this->sendJsonResponse([\"error\"", $guard);
		Assert::contains('return false;', $guard);

		// The GET listing on payment_method is a read, not a state change, and
		// must keep working without a token.
		$payment = checkout_csrf_method_source($file, 'payment_method');
		$guard_at = strpos($payment, 'guardCsrf(');
		$set_branch = strpos($payment, '// Otherwise, set the selected payment method');

		Assert::true($guard_at !== false && $set_branch !== false);
		Assert::true($set_branch < $guard_at, 'only the set branch may require a token');
	},

	'checkout csrf: the template publishes and sends the token' => static function (): void {
		$template = repo_file('upload/catalog/view/theme/dockercart/template/checkout/dockercart_checkout.twig');

		Assert::contains('csrfToken:', $template, 'CONFIG must carry the session token');
		Assert::contains('X-CSRF-Token', $template, 'the ajax() helper must send the token');
		Assert::contains("method !== 'GET'", $template, 'GET reads must stay token-free');

		$controller = repo_file('upload/catalog/controller/checkout/dockercart_checkout.php');

		Assert::contains('$data["csrf_token"] = $this->csrfToken();', $controller, 'index() must publish the token');
	},

	'checkout csrf: the new errors are translated everywhere' => static function (): void {
		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$language = read_language_file(
				REPO_ROOT . '/upload/catalog/language/' . $locale . '/checkout/dockercart_checkout.php'
			);

			foreach (array('error_csrf', 'error_method') as $key) {
				Assert::true(isset($language[$key]) && $language[$key] !== '', $locale . ' is missing ' . $key);
			}
		}
	},
];
