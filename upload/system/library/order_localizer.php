<?php
declare(strict_types=1);

/**
 * OrderLocalizer
 *
 * Resolves localized order snapshots (payment/shipping method titles, product
 * and option names, totals) into the display language at render time, falling
 * back to the stored snapshot when the referenced entity or translation is
 * gone. The stored snapshot itself is never modified.
 *
 * Display language is the current session language (config_language_id) —
 * the admin UI language in admin, the customer's storefront language in
 * catalog.
 *
 * @property \DB       $db
 * @property \Config   $config
 * @property \Language $language
 */
class OrderLocalizer {
	/**
	 * Payment codes that do not belong to a payment extension: the storefront
	 * writes them itself (a call-for-price request is a zero-priced order, not
	 * a payment). Their title lives in the storefront module's language pack,
	 * so the stored snapshot (written in the customer's language) can be
	 * re-rendered in the panel's language like an extension title.
	 *
	 * Explicit entries win when the pack key is not the standard
	 * `heading_title`; other pseudo codes are resolved by convention — see
	 * pseudoMethodTitle() (`extension/module/<code>` → `heading_title`).
	 *
	 * code => [language file, key]
	 */
	private const PSEUDO_PAYMENT_METHODS = [
		'cfp_request' => ['extension/module/dockercart_cfp_request', 'text_request_order'],
	];

	private $registry;
	private $tableExistsCache = null;
	/** @var array<string, string|null> pseudo payment/shipping code => resolved title */
	private array $pseudo_method_titles = [];
	private ?string $language_code = null;
	private ?\Dockercart\PaymentMethods $payment_methods = null;
	private ?\Dockercart\ShippingMethods $shipping_methods = null;

	public function __construct($registry) {
		$this->registry = $registry;
	}

	public function __get($key) {
		return $this->registry->get($key);
	}

	/**
	 * Localized payment method title for an order row.
	 */
	public function paymentMethodTitle(array $order): string {
		$code = (string)($order['payment_code'] ?? '');

		if ($code !== '') {
			$row = $this->paymentMethods()->method($code, $this->languageId());

			if ($row !== null && $row['title'] !== '') {
				return $row['title'];
			}

			$title = $this->pseudoMethodTitle($code);

			if ($title !== null && $title !== '') {
				return $title;
			}
		}

		return (string)($order['payment_method'] ?? '');
	}

	/**
	 * Localized shipping method title for an order row.
	 */
	public function shippingMethodTitle(array $order): string {
		$code = (string)($order['shipping_code'] ?? '');

		if ($code !== '') {
			$row = $this->shippingMethods()->quote($code, $this->languageId());

			if ($row !== null && $row['title'] !== '') {
				$title = $row['title'];

				if ($row['delivery_time'] !== '') {
					$title .= ' (' . $row['delivery_time'] . ')';
				}

				return $title;
			}

			$title = $this->pseudoMethodTitle($code);

			if ($title !== null && $title !== '') {
				return $title;
			}
		}

		return (string)($order['shipping_method'] ?? '');
	}

	/**
	 * Localized payment method title for an oc_order_payment row
	 * (has payment_code / payment_method).
	 */
	public function paymentEntryTitle(array $payment): string {
		return $this->paymentMethodTitle($payment);
	}

	/**
	 * Localized product name, falling back to the stored order snapshot.
	 */
	public function productName(array $order_product): string {
		if (!empty($order_product['product_id'])) {
			$query = $this->db->query("SELECT name FROM " . DB_PREFIX . "product_description WHERE product_id = '" . (int)$order_product['product_id'] . "' AND language_id = '" . $this->languageId() . "'");

			if ($query->num_rows) {
				return (string)$query->row['name'];
			}
		}

		return (string)($order_product['name'] ?? '');
	}

	/**
	 * Localized option name, falling back to the stored order snapshot.
	 */
	public function optionName(array $option): string {
		if (!empty($option['product_option_id'])) {
			$query = $this->db->query("SELECT od.name FROM " . DB_PREFIX . "product_option po LEFT JOIN " . DB_PREFIX . "option_description od ON (po.option_id = od.option_id) WHERE po.product_option_id = '" . (int)$option['product_option_id'] . "' AND od.language_id = '" . $this->languageId() . "'");

			if ($query->num_rows) {
				return (string)$query->row['name'];
			}
		}

		return (string)($option['name'] ?? '');
	}

	/**
	 * Localized option value. Only select-like types carry a translatable
	 * product_option_value_id; free text (text, date, file, ...) is kept as
	 * stored in the order.
	 */
	public function optionValue(array $option): string {
		$type = (string)($option['type'] ?? '');

		if (in_array($type, ['select', 'radio', 'checkbox', 'color', 'image'], true) && !empty($option['product_option_value_id'])) {
			$query = $this->db->query("SELECT ovd.name FROM " . DB_PREFIX . "product_option_value pov LEFT JOIN " . DB_PREFIX . "option_value_description ovd ON (pov.option_value_id = ovd.option_value_id) WHERE pov.product_option_value_id = '" . (int)$option['product_option_value_id'] . "' AND ovd.language_id = '" . $this->languageId() . "'");

			if ($query->num_rows) {
				return (string)$query->row['name'];
			}
		}

		return (string)($option['value'] ?? '');
	}

	/**
	 * Localized order total title.
	 *
	 * Known total codes are re-rendered from their language file in the display
	 * language; coupon/reward/voucher keep the parenthesized token (coupon code /
	 * points) from the stored title; the shipping total mirrors the resolved
	 * shipping method title; tax titles fall back to the stored snapshot because
	 * the tax rate id is not kept in oc_order_total.
	 */
	public function totalTitle(array $total, string $shipping_method_title = ''): string {
		$code = (string)($total['code'] ?? '');
		$stored = (string)($total['title'] ?? '');

		if ($code === 'shipping') {
			return $shipping_method_title !== '' ? $shipping_method_title : $stored;
		}

		$key_map = [
			'sub_total'      => ['extension/total/sub_total', 'text_sub_total'],
			'total'          => ['extension/total/total', 'text_total'],
			'handling'       => ['extension/total/handling', 'text_handling'],
			'low_order_fee'  => ['extension/total/low_order_fee', 'text_low_order_fee'],
			'credit'         => ['extension/total/credit', 'text_credit'],
			'coupon'         => ['extension/total/coupon', 'text_coupon'],
			'reward'         => ['extension/total/reward', 'text_reward'],
			'voucher'        => ['extension/total/voucher', 'text_voucher'],
			// The bundle discount has no total extension pack of its own: its title
			// is written from the cart pack at checkout.
			'product_bundle' => ['checkout/cart', 'text_bundle_discount'],
		];

		if (!isset($key_map[$code])) {
			return $stored;
		}

		[$file, $key] = $key_map[$code];

		$title = $this->loadLanguageKey($file, $key);

		if ($title === null) {
			return $stored;
		}

		if (in_array($code, ['coupon', 'reward', 'voucher'], true)) {
			$token = $this->extractBracketToken($stored);

			if ($token === '') {
				return $stored;
			}

			$title = sprintf($title, $token);
		}

		return $title;
	}

	/**
	 * Localized payment/shipping country name, falling back to the stored
	 * order snapshot. Uses the multilingual oc_country_description table when
	 * present, otherwise the plain oc_country.name.
	 */
	public function countryName(array $order, string $type): string {
		$country_id = (int)($order[$type . '_country_id'] ?? 0);
		$stored = (string)($order[$type . '_country'] ?? '');

		if ($country_id > 0) {
			if ($this->hasTable('country_description')) {
				$query = $this->db->query("SELECT COALESCE(cd.name, c.name) AS name FROM " . DB_PREFIX . "country c LEFT JOIN " . DB_PREFIX . "country_description cd ON (c.country_id = cd.country_id AND cd.language_id = '" . $this->languageId() . "') WHERE c.country_id = '" . $country_id . "'");
			} else {
				$query = $this->db->query("SELECT name FROM " . DB_PREFIX . "country WHERE country_id = '" . $country_id . "'");
			}

			if ($query->num_rows && !empty($query->row['name'])) {
				return (string)$query->row['name'];
			}
		}

		return $stored;
	}

	/**
	 * Localized payment/shipping zone name, falling back to the stored order
	 * snapshot. Uses the multilingual oc_zone_description table when present,
	 * otherwise the plain oc_zone.name.
	 */
	public function zoneName(array $order, string $type): string {
		$zone_id = (int)($order[$type . '_zone_id'] ?? 0);
		$stored = (string)($order[$type . '_zone'] ?? '');

		if ($zone_id > 0) {
			if ($this->hasTable('zone_description')) {
				$query = $this->db->query("SELECT COALESCE(zd.name, z.name) AS name FROM " . DB_PREFIX . "zone z LEFT JOIN " . DB_PREFIX . "zone_description zd ON (z.zone_id = zd.zone_id AND zd.language_id = '" . $this->languageId() . "') WHERE z.zone_id = '" . $zone_id . "'");
			} else {
				$query = $this->db->query("SELECT name FROM " . DB_PREFIX . "zone WHERE zone_id = '" . $zone_id . "'");
			}

			if ($query->num_rows && !empty($query->row['name'])) {
				return (string)$query->row['name'];
			}
		}

		return $stored;
	}

	/**
	 * Resolve a checkout-time "payment method" history entry (written by a
	 * payment extension's confirm as comment_key 'order_payment_method') into the
	 * display language. Returns null when the entry is not such a marker or the
	 * method can no longer be resolved — the caller then falls back to the
	 * stored comment text.
	 */
	public function historyComment(array $entry): ?string {
		if ((string)($entry['comment_key'] ?? '') !== 'order_payment_method') {
			return null;
		}

		$params = json_decode((string)($entry['comment_params'] ?? ''), true);

		if (!is_array($params) || empty($params['code'])) {
			return null;
		}

		$data = $this->paymentMethods()->method((string)$params['code'], $this->languageId());

		if ($data === null || $data['title'] === '') {
			return null;
		}

		$comment = $data['title'];

		if ($data['description'] !== '') {
			$comment .= "\n\n" . $data['description'];
		}

		return $comment;
	}

	/**
	 * Title of a code the storefront wrote itself, in the display language.
	 *
	 * An explicit `PSEUDO_PAYMENT_METHODS` entry wins (its pack key is not the
	 * standard one). Any other code without a dot is treated as a storefront
	 * module with its own pack: `extension/module/<code>` → `heading_title`
	 * (e.g. `oneclickcheckout`). A dotted code is a real extension quote and is
	 * never resolved here. The code is sanitized before it reaches a path.
	 */
	private function pseudoMethodTitle(string $code): ?string {
		if (isset(self::PSEUDO_PAYMENT_METHODS[$code])) {
			[$file, $key] = self::PSEUDO_PAYMENT_METHODS[$code];

			if (!array_key_exists($code, $this->pseudo_method_titles)) {
				$this->pseudo_method_titles[$code] = $this->loadLanguageKey($file, $key);
			}

			return $this->pseudo_method_titles[$code];
		}

		if (strpos($code, '.') !== false) {
			return null;
		}

		$code = (string)preg_replace('/[^A-Za-z0-9_]/', '', $code);

		if ($code === '') {
			return null;
		}

		if (!array_key_exists($code, $this->pseudo_method_titles)) {
			$this->pseudo_method_titles[$code] = $this->modulePackTitle($code);
		}

		return $this->pseudo_method_titles[$code];
	}

	/**
	 * The core's grouped-payment-method resolver, memoized per instance.
	 */
	private function paymentMethods(): \Dockercart\PaymentMethods {
		if ($this->payment_methods === null) {
			$this->payment_methods = new \Dockercart\PaymentMethods($this->registry);
		}

		return $this->payment_methods;
	}

	/**
	 * The core's grouped-shipping-method resolver, memoized per instance.
	 */
	private function shippingMethods(): \Dockercart\ShippingMethods {
		if ($this->shipping_methods === null) {
			$this->shipping_methods = new \Dockercart\ShippingMethods($this->registry);
		}

		return $this->shipping_methods;
	}

	/**
	 * Extract the "token" between parentheses from a stored total title
	 * (coupon code, reward points, voucher code).
	 */
	private function extractBracketToken(string $title): string {
		if (preg_match('/\(([^)]+)\)/', $title, $matches)) {
			return trim($matches[1]);
		}

		return '';
	}

	/**
	 * Load a language key from a storefront language file in the display language.
	 *
	 * The file is always read directly: in admin the panel's language object
	 * already holds other packs, so `get()` cannot tell a missing pack from a
	 * loaded one (a missing total/module pack would return `sale/order`'s key);
	 * in catalog `Language::load()` would merge the pack into the shared object
	 * and could leak its keys into later controller code.
	 */
	private function loadLanguageKey(string $file, string $key): ?string {
		return $this->languageKeyFromDirectory($this->languageDirectory(), $this->displayLanguageCode(), $file, $key);
	}

	/**
	 * `heading_title` of a storefront module pack for the display language.
	 *
	 * A pseudo code is written by a storefront module whose route carries the
	 * platform prefix (`oneclickcheckout` → `extension/module/dockercart_oneclickcheckout`),
	 * so both spellings are tried. The file is read directly for the same reason
	 * as in loadLanguageKey().
	 */
	private function modulePackTitle(string $code): ?string {
		$language_code = $this->displayLanguageCode();
		$directory = $this->languageDirectory();

		foreach (['', 'dockercart_'] as $prefix) {
			$title = $this->languageKeyFromDirectory($directory, $language_code, 'extension/module/' . $prefix . $code, 'heading_title');

			if ($title !== null && $title !== '') {
				return $title;
			}
		}

		return null;
	}

	/**
	 * Storefront language directory reachable from this app (catalog's own in
	 * admin, DIR_LANGUAGE in catalog; '' when neither is available).
	 */
	private function languageDirectory(): string {
		if (defined('DIR_CATALOG') && is_dir(DIR_CATALOG . 'language')) {
			return DIR_CATALOG . 'language/';
		}

		return defined('DIR_LANGUAGE') ? DIR_LANGUAGE : '';
	}

	/**
	 * One key of a language file, read from the given directory for a language
	 * code. A missing file or key yields null.
	 */
	private function languageKeyFromDirectory(string $directory, string $language_code, string $file, string $key): ?string {
		if ($directory === '' || $language_code === '') {
			return null;
		}

		$path = rtrim($directory, '/') . '/' . $language_code . '/' . $file . '.php';

		if (!is_file($path)) {
			return null;
		}

		$_ = array();

		require $path;

		if (!isset($_[$key]) || (string)$_[$key] === '') {
			return null;
		}

		return (string)$_[$key];
	}

	/**
	 * Language code (e.g. 'en-gb') for the display language, or the configured
	 * default when the row is gone.
	 */
	private function displayLanguageCode(): string {
		$language_code = $this->languageCode();

		return $language_code !== '' ? $language_code : (string)$this->config->get('config_language');
	}

	/**
	 * Language code (e.g. 'en-gb') for the display language.
	 */
	private function languageCode(): string {
		if ($this->language_code === null) {
			$query = $this->db->query("SELECT code FROM " . DB_PREFIX . "language WHERE language_id = '" . $this->languageId() . "' AND status = '1'");

			$this->language_code = $query->num_rows ? (string)$query->row['code'] : '';
		}

		return $this->language_code;
	}

	/**
	 * Whether a localisation description table exists (oc_country_description,
	 * oc_zone_description, ...), cached per instance.
	 */
	private function hasTable(string $table): bool {
		if ($this->tableExistsCache === null) {
			$this->tableExistsCache = [];
		}

		if (!array_key_exists($table, $this->tableExistsCache)) {
			$query = $this->db->query("SELECT COUNT(*) AS total FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $this->db->escape(DB_PREFIX . $table) . "'");
			$this->tableExistsCache[$table] = (bool)$query->row['total'];
		}

		return $this->tableExistsCache[$table];
	}

	private function languageId(): int {
		return (int)$this->config->get('config_language_id');
	}
}
