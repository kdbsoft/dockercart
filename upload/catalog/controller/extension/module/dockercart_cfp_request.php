<?php
/**
 * Call for Price — "Request" mode (one-click order).
 *
 * AJAX endpoint for the storefront request modal. Creates a real order
 * with a dedicated status ("Awaiting request", id 135) without touching
 * the customer's cart. Two entry points are accepted:
 *
 *  - product_id (+ variant_id, quantity): the card/product-page request;
 *  - bundle_id: one request for every «цена по запросу» member of a
 *    «Buy Together Cheaper» set (the bundle is re-read from the DB).
 *
 * Only products that are actually priced on request (through PricePresenter)
 * are accepted, so the endpoint cannot be abused to place arbitrary orders.
 */
class ControllerExtensionModuleDockercartCfpRequest extends Controller {
	const REQUEST_ORDER_STATUS_ID = 135;

	/** Rate limit: at most RATE_LIMIT submissions per RATE_WINDOW seconds. */
	const RATE_LIMIT = 5;
	const RATE_WINDOW = 600;
	const RATE_SESSION_KEY = 'cfp_request_log';

	public function request() {
		$this->load->language('extension/module/dockercart_cfp_request');

		$json = array();

		// This endpoint creates a real order without a cart, so every state
		// change must be an explicit POST carrying this session's CSRF token.
		// A cross-site page cannot read the token (HttpOnly session + same-origin
		// policy) and a GET (image/prefetch) can never create an order.
		if (($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
			$json['error'] = $this->language->get('error_method');
		} elseif (!$this->validateCsrf()) {
			$json['error'] = $this->language->get('error_csrf');
		} elseif ($this->isRateLimited()) {
			$json['error'] = $this->language->get('error_rate_limit');
		}

		if (isset($json['error'])) {
			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode($json));

			return;
		}


		$this->load->model('catalog/product');

		$bundle_id = (int)($this->request->post['bundle_id'] ?? 0);
		$bundle = null;
		$product_info = null;
		$quantity = 1.0;

		if ($bundle_id > 0) {
			// The set is resolved server-side: the browser only supplies an id.
			$lines = $this->bundleRequestLines($bundle_id, $bundle, $json);
		} else {
			$product_id = (int)($this->request->post['product_id'] ?? 0);
			$product_info = $product_id ? $this->model_catalog_product->getProduct($product_id) : null;

			// Only call-for-price products may be ordered through this endpoint.
			$cfp_status = (int)$this->config->get('dockercart_theme_call_for_price_status');
			$cfp_phone = (string)$this->config->get('config_telephone');

			if (!$product_info) {
				$json['error'] = $this->language->get('error_product');
			} elseif (empty($product_info['call_for_price']) && !($cfp_status && $cfp_phone !== '' && (float)$product_info['price'] <= 0)) {
				$json['error'] = $this->language->get('error_product');
			}

			$quantity = max(1, (float)($this->request->post['quantity'] ?? 1));

			if (!isset($json['error'])) {
				// Same clamp as the cart and the API (docs §30): at least the minimum,
				// snapped to the step grid.
				$quantity = \Dockercart\Catalog\QuantityPolicy::clamp($quantity, $product_info);

				if (!$this->validateQuantity($product_info, $quantity)) {
					$json['error'] = $this->language->get('error_quantity');
				}
			}
		}

		$firstname = trim((string)($this->request->post['name'] ?? ''));
		$telephone = trim((string)($this->request->post['telephone'] ?? ''));
		$email = trim((string)($this->request->post['email'] ?? ''));
		$comment = trim((string)($this->request->post['comment'] ?? ''));

		if (!isset($json['error']) && mb_strlen($firstname) < 1) {
			$json['error'] = $this->language->get('error_name');
		}

		if (!isset($json['error']) && !$this->validatePhone($telephone)) {
			$json['error'] = $this->language->get('error_telephone');
		}

		if (!isset($json['error']) && $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			$json['error'] = $this->language->get('error_email');
		}

		if (!isset($json['error'])) {
			if ($bundle_id > 0) {
				$context = $bundle ? sprintf($this->language->get('text_request_bundle'), $bundle['name'], count($lines)) : '';
			} else {
				$lines = array($this->singleRequestLine($product_info, $quantity));
				$context = '';
			}

			try {
				$order_id = $this->createOrder($lines, $firstname, $telephone, $email, $comment, $context);

				$json['success'] = sprintf($this->language->get('text_success'), $order_id);
			} catch (\Exception $e) {
				$json['error'] = $this->language->get('error_order');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Session-scoped throttle for the order-creating endpoint.
	 *
	 * CSRF keeps other sites out; this bounds what a single browser session can
	 * create (a scripted visitor with a valid token could otherwise fill the
	 * order list). Deliberately cheap and local: no shared counter to operate.
	 */
	private function isRateLimited(): bool {
		$now = time();
		$log = isset($this->session->data[self::RATE_SESSION_KEY]) ? (array)$this->session->data[self::RATE_SESSION_KEY] : array();

		$log = array_values(array_filter($log, static function ($timestamp) use ($now) {
			return (int)$timestamp > $now - self::RATE_WINDOW;
		}));

		if (count($log) >= self::RATE_LIMIT) {
			$this->session->data[self::RATE_SESSION_KEY] = $log;

			return true;
		}

		$log[] = $now;
		$this->session->data[self::RATE_SESSION_KEY] = $log;

		return false;
	}

	/**
	 * Validate the telephone against the store's default-country phone
	 * mask (same source as the client-side mask). Without a mask, fall
	 * back to a plain 5+ digit count.
	 */
	private function validatePhone(string $telephone): bool {
		$this->load->model('localisation/country');
		$country_info = $this->model_localisation_country->getCountry($this->config->get('config_country_id'));
		$phone_format = $country_info ? (string)($country_info['phone_format'] ?? '') : '';

		if ($phone_format !== '') {
			$pattern = '/^';
			for ($i = 0; $i < strlen($phone_format); $i++) {
				$ch = $phone_format[$i];
				$pattern .= $ch === 'X' ? '\d' : preg_quote($ch, '/');
			}
			$pattern .= '$/';

			return (bool)preg_match($pattern, $telephone);
		}

		$digits = preg_replace('/\D/', '', $telephone);

		return strlen($digits) >= 5;
	}

	/**
	 * Validate the requested quantity against the product minimum and step
	 * (same rules as the cart). Accepts fractional quantities.
	 */
	private function validateQuantity($product_info, float $quantity): bool {
		// The rules themselves live in QuantityPolicy (docs §30).
		return \Dockercart\Catalog\QuantityPolicy::validate($quantity, $product_info)['ok'];
	}

	/**
	 * The old single-product line. Variant handling is unchanged: an explicit
	 * variant must belong to the product, otherwise the default one is used.
	 *
	 * @param array<string, mixed> $product_info
	 * @return array<string, mixed>
	 */
	private function singleRequestLine($product_info, float $quantity): array {
		$variant_id = (int)($this->request->post['variant_id'] ?? 0);
		$variant_sku = '';

		if ($variant_id > 0) {
			$variant_valid = false;

			if (!empty($product_info['is_configurable'])) {
				$pc = new \ProductConfigurable($this->registry);
				$variant_info = $pc->getVariant($variant_id);

				if ($variant_info && (int)$variant_info['product_id'] === (int)$product_info['product_id']) {
					$variant_valid = true;
					$variant_sku = isset($variant_info['sku']) ? (string)$variant_info['sku'] : '';
				}
			}

			if (!$variant_valid) {
				$variant_id = 0;
			}
		} elseif (!empty($product_info['is_configurable']) && !empty($product_info['default_variant_id'])) {
			$variant_id = (int)$product_info['default_variant_id'];

			$pc = new \ProductConfigurable($this->registry);
			$variant_info = $pc->getVariant($variant_id);
			$variant_sku = ($variant_info && isset($variant_info['sku'])) ? (string)$variant_info['sku'] : '';
		}

		return array(
			'product_id' => (int)$product_info['product_id'],
			'variant_id' => $variant_id,
			'variant_sku' => $variant_sku,
			'name' => $product_info['name'],
			'model' => $product_info['model'],
			'quantity' => $quantity,
			'price' => 0.0,
			'total' => 0.0,
			'tax' => 0,
			'reward' => 0,
			'option' => array(),
		);
	}

	/**
	 * Resolve a «Buy Together Cheaper» set into zero-priced request lines.
	 * Every member goes through PricePresenter, so the store's CFP rule (and
	 * the guest/hidden-price rule) is the same as on the bundle block.
	 *
	 * @param array<string, mixed>|null $bundle
	 * @param array<string, mixed> $json
	 * @return array<int, array<string, mixed>>
	 */
	private function bundleRequestLines(int $bundle_id, &$bundle, array &$json): array {
		$bundle_lib = new \ProductBundle($this->registry);

		$bundle = $bundle_lib->getActiveBundle($bundle_id, (int)$this->config->get('config_store_id'));

		if (!$bundle || !$bundle_lib->isBundleValid($bundle_id)) {
			$json['error'] = $this->language->get('error_bundle_invalid');

			return array();
		}

		$members = $bundle_lib->getBundleProducts($bundle_id);

		if (count($members) < 2) {
			$json['error'] = $this->language->get('error_bundle_invalid');

			return array();
		}

		$products = $this->model_catalog_product->getProductsByIds(array_map('intval', array_column($members, 'product_id')));
		$presenter = new \Dockercart\Catalog\PricePresenter($this->registry);
		$calculator = new \ProductPricingCalculator($this->registry);
		$pc = new \ProductConfigurable($this->registry);
		$presented = array();
		$variants = array();

		foreach ($members as $member) {
			$product_id = (int)$member['product_id'];
			$variant_id = (int)$member['variant_id'];
			$key = $product_id . ':' . $variant_id;
			$product = $products[$product_id] ?? null;

			if (!$product) {
				$json['error'] = $this->language->get('error_bundle_invalid');

				return array();
			}

			// Overrides are in the product's currency; present() normalises them.
			$amounts = array();

			if ($variant_id > 0) {
				$variant = $pc->getVariant($variant_id);

				if (!$variant || (int)($variant['product_id'] ?? 0) !== $product_id || empty($variant['status'])) {
					$json['error'] = $this->language->get('error_bundle_invalid');

					return array();
				}

				$variants[$key] = $variant;
				$pricing = $calculator->calculate($product_id, $variant_id, 1);

				if ($pricing['special'] !== null) {
					$amounts['base'] = (float)$pricing['base_price'];
					$amounts['special'] = (float)$pricing['special'];
				} else {
					$amounts['base'] = (float)$pricing['price'];
					$amounts['special'] = null;
				}

				$amounts['quantity'] = (float)($variant['quantity'] ?? 0);
			}

			$presented[$key] = $presenter->present($product, $amounts);
		}

		$result = \Dockercart\Catalog\CfpRequest::bundleLines($members, $products, $presented, $variants);

		if ($result['error'] === \Dockercart\Catalog\CfpRequest::ERROR_MEMBER) {
			$json['error'] = $this->language->get('error_bundle_invalid');

			return array();
		}

		if ($result['error'] === \Dockercart\Catalog\CfpRequest::ERROR_EMPTY) {
			$json['error'] = $this->language->get('error_bundle_empty');

			return array();
		}

		return $result['lines'];
	}

	/**
	 * Build the order data array (same shape as ModelCheckoutOrder::addOrder
	 * expects — mirrored from checkout/dockercart_checkout::prepareOrderData)
	 * and create the order with the "Awaiting request" status. One request may
	 * carry several lines (a bundle with several unpriced members).
	 *
	 * @param array<int, array<string, mixed>> $lines
	 */
	private function createOrder(array $lines, $firstname, $telephone, $email, $comment, string $context = '') {
		$this->load->model('checkout/order');

		$email = $email !== '' ? $email : 'localhost_' . time() . '@localhost';
		$comment = $context !== '' ? trim($comment . "\n\n" . $context) : $comment;

		// If the customer is logged in, prefer the account data for fields
		// the form does not collect (lastname, tax number).
		$lastname = '';
		$tax_number = '';

		if ($this->customer->isLogged()) {
			$lastname = $this->customer->getLastName();

			$this->load->model('account/customer');
			$customer_info = $this->model_account_customer->getCustomer($this->customer->getId());
			$tax_number = isset($customer_info['tax_number']) ? (string)$customer_info['tax_number'] : '';
		}

		$payment_method = $this->language->get('text_request_order');

		$order_data = array(
			// Store information
			'invoice_prefix' => $this->config->get('config_invoice_prefix'),
			'store_id' => $this->config->get('config_store_id'),
			'store_name' => $this->config->get('config_name'),
			'store_url' => $this->config->get('config_secure') ? $this->config->get('config_ssl') : $this->config->get('config_url'),

			// Customer information
			'customer_id' => $this->customer->isLogged() ? $this->customer->getId() : 0,
			'customer_group_id' => $this->customer->isLogged() ? $this->customer->getGroupId() : $this->config->get('config_customer_group_id'),
			'firstname' => $firstname,
			'lastname' => $lastname,
			'email' => $email,
			'telephone' => $telephone,
			'tax_number' => $tax_number,
			'custom_field' => array(),

			// Payment address (not collected — request order)
			'payment_firstname' => $firstname,
			'payment_lastname' => $lastname,
			'payment_company' => '',
			'payment_address_1' => '',
			'payment_address_2' => '',
			'payment_city' => '',
			'payment_postcode' => '',
			'payment_country' => '',
			'payment_country_id' => 0,
			'payment_zone' => '',
			'payment_zone_id' => 0,
			'payment_address_format' => '',
			'payment_custom_field' => array(),
			'payment_method' => $payment_method,
			'payment_code' => 'cfp_request',

			// Shipping address (not collected — request order)
			'shipping_firstname' => $firstname,
			'shipping_lastname' => $lastname,
			'shipping_company' => '',
			'shipping_address_1' => '',
			'shipping_address_2' => '',
			'shipping_city' => '',
			'shipping_postcode' => '',
			'shipping_country' => '',
			'shipping_country_id' => 0,
			'shipping_zone' => '',
			'shipping_zone_id' => 0,
			'shipping_address_format' => '',
			'shipping_custom_field' => array(),
			'shipping_method' => '',
			'shipping_code' => '',

			// Order details
			'comment' => $comment,
			'total' => 0.0,
			'affiliate_id' => 0,
			'commission' => 0,
			'marketing_id' => 0,
			'tracking' => '',
			'language_id' => $this->config->get('config_language_id'),
			'currency_id' => $this->config->get('config_currency_id'),
			'currency_code' => isset($this->session->data['currency']) ? $this->session->data['currency'] : $this->config->get('config_currency'),
			'currency_value' => isset($this->session->data['currency_value']) ? $this->session->data['currency_value'] : 1.0,

			// Environment
			'ip' => $this->request->server['REMOTE_ADDR'],
			'forwarded_ip' => isset($this->request->server['HTTP_X_FORWARDED_FOR']) ? $this->request->server['HTTP_X_FORWARDED_FOR'] : '',
			'user_agent' => isset($this->request->server['HTTP_USER_AGENT']) ? substr($this->request->server['HTTP_USER_AGENT'], 0, 255) : '',
			'accept_language' => isset($this->request->server['HTTP_ACCEPT_LANGUAGE']) ? substr($this->request->server['HTTP_ACCEPT_LANGUAGE'], 0, 255) : '',

			// Zero-priced lines, one per asked-about product — the whole order
			// is a price request, never a purchasable basket.
			'products' => $lines,
			'totals' => array(
				array(
					'code' => 'sub_total',
					'title' => $this->language->get('text_sub_total'),
					'value' => 0.0,
					'sort_order' => 1,
				),
			),
		);

		$order_id = $this->model_checkout_order->addOrder($order_data);

		// Apply the dedicated "Awaiting request" status (not in
		// processing/complete sets, so stock and coupons are untouched).
		$this->model_checkout_order->addOrderHistory($order_id, self::REQUEST_ORDER_STATUS_ID, $comment);

		// addOrder() binds an oc_order_claim to this session to guard against
		// double-submits. For one-click requests every submission must create
		// a new order, so release the claim right away (same as checkout/success).
		if (session_id() !== '') {
			$this->db->query("DELETE FROM " . DB_PREFIX . "order_claim WHERE session_id = '" . $this->db->escape(session_id()) . "'");
		}

		return $order_id;
	}
}
