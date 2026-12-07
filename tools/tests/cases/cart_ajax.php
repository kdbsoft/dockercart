<?php
/**
 * The cart page is AJAX-only: every action swaps a server-rendered fragment.
 *
 * The page used to answer `{totals, total}` and then call `location.reload()` to
 * make the line prices, the BXGY badge, the gift rows, the reward block and the
 * empty state correct. That reload is the contract this file pins: the server
 * renders `checkout/partials/cart_body.twig` (one source of truth, prices still go
 * through `PricePresenter`), the browser swaps `[data-cart-root].innerHTML` and
 * `cart-auto-update.js` never reloads.
 *
 * Everything here is static source checking (the harness has no HTTP and no DB)
 * plus the pure `Dockercart\Checkout\Reward` truth table. The anchors asserted
 * below are exactly the selectors and routes the JavaScript relies on, so a
 * rename on either side fails the build instead of silently doing nothing.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Checkout\Reward;

return array(
	'the cart script never reloads the page' => static function (): void {
		$js = repo_file('upload/catalog/view/javascript/cart-auto-update.js');

		Assert::notContains('location.reload', $js, 'a cart action must swap the fragment, not reload');
		Assert::notContains('window.location', $js, 'no navigation from a cart action');
		Assert::notContains('location.href', $js, 'no navigation from a cart action');
	},

	'the cart script carries no hard-coded copy' => static function (): void {
		$js = repo_file('upload/catalog/view/javascript/cart-auto-update.js');

		// Three locales ship (en-gb/ru-ua/uk-ua): user-facing text belongs in the
		// language files, not in a JS literal (the old file hard-coded Russian).
		Assert::same(0, preg_match('/[\x{0400}-\x{04FF}]/u', $js), 'no Cyrillic literals in the cart script');
		Assert::same(0, preg_match('/[\x{4E00}-\x{9FFF}]/u', $js), 'no CJK literals in the cart script');
	},

	'the cart script talks to the endpoints the controller exposes' => static function (): void {
		$js = repo_file('upload/catalog/view/javascript/cart-auto-update.js');
		$controller = repo_file('upload/catalog/controller/checkout/cart.php');

		$routes = array(
			'checkout/cart/edit'   => 'edit',
			'checkout/cart/remove' => 'remove',
			'checkout/cart/reward' => 'reward',
		);

		foreach ($routes as $route => $action) {
			Assert::contains("'" . $route . "'", $js, $route . ' is called by the cart script');
			Assert::contains('public function ' . $action . '()', $controller, $route . ' exists as a controller action');
		}

		Assert::contains('public function info()', $controller, 'checkout/cart/info exists as a controller action');
	},

	'every cart POST carries the CSRF token' => static function (): void {
		$js = repo_file('upload/catalog/view/javascript/cart-auto-update.js');
		$cart_widget = repo_file('upload/catalog/view/theme/dockercart/template/common/cart.twig');
		$controller = repo_file('upload/catalog/controller/checkout/cart.php');

		Assert::contains("body.append('csrf_token'", $js, 'the cart script appends csrf_token to every request');
		Assert::contains("\$this->validateCsrf()", $controller, 'the controller validates the token');

		// One central guard in the script is enough, but `edit()` used to accept an
		// unauthenticated form post — keep the validation inside that action too.
		$edit_start = strpos($controller, 'public function edit()');
		$edit_end = strpos($controller, 'public function remove()', $edit_start === false ? 0 : $edit_start);
		$edit = substr($controller, $edit_start === false ? 0 : $edit_start, ($edit_end === false ? 0 : $edit_end) - ($edit_start === false ? 0 : $edit_start));

		Assert::contains('validateCsrf()', $edit, 'edit() validates the CSRF token');

		// The header drawer posts to the same endpoints.
		foreach (array('checkout/cart/edit', 'checkout/cart/remove') as $route) {
			$offset = 0;

			while (($position = strpos($cart_widget, $route, $offset)) !== false) {
				$nearby = substr($cart_widget, max(0, $position - 400), 800);

				Assert::contains('csrf_token', $nearby, 'the drawer posts to ' . $route . ' without csrf_token');

				$offset = $position + 1;
			}
		}
	},

	'the cart page renders the shared body partial' => static function (): void {
		$page = repo_file('upload/catalog/view/theme/dockercart/template/checkout/cart.twig');

		Assert::contains("{% include 'dockercart/template/checkout/partials/cart_body.twig' %}", $page, 'the page includes the AJAX fragment');
		Assert::contains('data-cart-root', $page, 'the swap container exists');
		Assert::contains('data-cart-error-generic', $page, 'a localized fallback message is exposed to the script');
		Assert::contains('data-cart-weight', $page, 'the weight badge is updatable in place');

		// The hero, breadcrumbs and footer stay outside the swapped region.
		Assert::contains('{{ heading_title }}', $page, 'the hero title is part of the shell');
		Assert::contains('{{ footer }}', $page, 'the footer is not part of the fragment');
		Assert::notContains('error/not_found', $page, 'the empty cart is not a not-found page');
	},

	'the controller renders the fragment and the header widget' => static function (): void {
		$controller = repo_file('upload/catalog/controller/checkout/cart.php');

		Assert::contains("\$this->load->view('checkout/partials/cart_body'", $controller, 'cartResponse renders the shared partial');
		Assert::contains("load->controller('common/cart')", $controller, 'the header widget comes from common/cart');
		Assert::contains("['cart_widget']", $controller, 'the widget travels in the same answer');
		Assert::contains("['html']", $controller, 'the answer carries the fragment');
		Assert::contains("['empty']", $controller, 'the answer says whether the cart became empty');

		// One empty state for a full load and for a swap.
		Assert::notContains("view('error/not_found'", $controller, 'an empty cart renders the cart page empty state');

		// Prices on the fragment still go through PricePresenter (docs §29).
		Assert::contains('PricePresenter', $controller, 'line prices keep going through PricePresenter');

		// The unused `$data['modules']` block used to render every total extension
		// on each page view; it must not come back through the extraction.
		Assert::notContains("glob(DIR_APPLICATION . '/controller/extension/total/*.php')", $controller, 'no dead per-request extension rendering');
	},

	'the fragment exposes every anchor the script needs' => static function (): void {
		$partial = repo_file('upload/catalog/view/theme/dockercart/template/checkout/partials/cart_body.twig');

		$anchors = array(
			'data-cart-id="{{ product.cart_id }}"',
			'data-cart-quantity="{{ product.cart_id }}"',
			'data-cart-adjust="-1"',
			'data-cart-adjust="1"',
			'data-cart-remove="{{ product.cart_id }}"',
			'data-voucher-remove="{{ voucher.key }}"',
			'data-cart-totals',
			'data-total-row',
			'data-reward-panel',
			'id="reward-input"',
			'id="apply-reward"',
			'id="remove-reward"',
		);

		foreach ($anchors as $anchor) {
			Assert::contains($anchor, $partial, 'the fragment keeps ' . $anchor);
		}

		// No inline handlers: the script delegates from document, which survives the swap.
		Assert::notContains('onclick="removeCartItem', $partial, 'remove buttons are wired by delegation, not onclick');
		Assert::notContains('onclick="removeVoucher', $partial, 'voucher buttons are wired by delegation, not onclick');

		// The no-JS path still needs the token and a submit button.
		Assert::contains('name="csrf_token"', $partial, 'the form carries the CSRF token');
		Assert::contains('<noscript>', $partial, 'a no-JS customer still gets a submit control');
		Assert::contains('{{ text_empty }}', $partial, 'the fragment renders the empty state itself');
	},

	'the stepper reflects the minimum quantity' => static function (): void {
		$js = repo_file('upload/catalog/view/javascript/cart-auto-update.js');

		Assert::contains('minus.disabled = parseQuantity(input.value, minimum) <= minimum;', $js, 'the «−» button is disabled on the minimum');
		Assert::contains('function syncSteppers()', $js, 'syncSteppers walks the whole document');

		// A row scope silently matches nothing after a swap (the row *is* the
		// `[data-cart-id]` element), which leaves «−» clickable below the minimum.
		Assert::notContains('syncSteppers(row)', $js, 'never scope syncSteppers to a row');
		Assert::notContains('syncSteppers(root', $js, 'never scope syncSteppers to the swapped fragment');
	},

	'the header drawer exposes the widget swapper' => static function (): void {
		$widget = repo_file('upload/catalog/view/theme/dockercart/template/common/cart.twig');
		$js = repo_file('upload/catalog/view/javascript/cart-auto-update.js');

		Assert::contains('function dcApplyCartWidget(html, openAfter)', $widget, 'the swapper exists');
		Assert::contains('function dcRefreshCart(openAfter)', $widget, 'the fetch wrapper keeps its public signature');
		Assert::contains('dcApplyCartWidget(html, openAfter)', $widget, 'dcRefreshCart delegates the DOM work');
		Assert::contains("dcApplyCartWidget(json.cart_widget", $js, 'the cart page reuses it for the widget');

		// product.twig calls dcRefreshCart(true) — the signature must not change.
		$product = repo_file('upload/catalog/view/theme/dockercart/template/product/product.twig');
		Assert::contains('dcRefreshCart(true)', $product, 'the add-to-cart path still opens the drawer');
	},

	'the reward strings exist in all three locales' => static function (): void {
		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$strings = read_language_file(UPLOAD_DIR . '/catalog/language/' . $locale . '/checkout/cart.php');

			$message = (string)($strings['error_cart_update'] ?? '');

			Assert::true($message !== '', 'error_cart_update is translated in ' . $locale);
			Assert::true($message !== 'error_cart_update', 'error_cart_update is not left as its key in ' . $locale);
		}
	},

	'Reward::pointsTotal() sums the cart lines' => static function (): void {
		Assert::same(0, Reward::pointsTotal(array()), 'an empty cart is worth no points');
		Assert::same(0, Reward::pointsTotal(array(array('points' => '')), 'a line without points adds nothing'));
		Assert::same(350, Reward::pointsTotal(array(array('points' => '100'), array('points' => 250))), 'string and int points both count');
		Assert::same(30, Reward::pointsTotal(array(array('points' => '10'), array(), array('points' => 20))), 'a line without the key is skipped');
	},

	'Reward::maximum() is min(balance, cart)' => static function (): void {
		$cart = array(array('points' => '200'), array('points' => '150'));

		Assert::same(350, Reward::maximum(500, $cart), 'a rich balance is capped by the cart');
		Assert::same(350, Reward::maximum(350, $cart), 'an exact balance is allowed');
		Assert::same(120, Reward::maximum(120, $cart), 'a smaller balance is the limit');
		Assert::same(0, Reward::maximum(0, $cart), 'no balance means no points');
		Assert::same(0, Reward::maximum(-40, $cart), 'a negative balance is not a budget');
		Assert::same(0, Reward::maximum(500, array()), 'an empty cart absorbs nothing');
		Assert::same(0, Reward::maximum(500, array(array('points' => '0'))), 'a cart without points absorbs nothing');
	},

	'the reward rule is not duplicated outside Dockercart\\Checkout\\Reward' => static function (): void {
		$reward_library = repo_file('upload/system/library/dockercart/checkout/reward.php');

		Assert::contains('public static function pointsTotal(', $reward_library, 'pointsTotal lives in the library');
		Assert::contains('public static function maximum(', $reward_library, 'maximum lives in the library');

		// Both endpoints must use the shared rule instead of their own loop.
		foreach (array(
			'upload/catalog/controller/checkout/cart.php',
			'upload/catalog/controller/checkout/dockercart_checkout.php',
		) as $path) {
			$source = repo_file($path);

			Assert::contains('\\Dockercart\\Checkout\\Reward::maximum(', $source, $path . ' uses the shared reward limit');
		}
	},
);
