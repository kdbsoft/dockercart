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
	 * code => [language file, key]
	 */
	private const PSEUDO_PAYMENT_METHODS = [
		'cfp_request' => ['extension/module/dockercart_cfp_request', 'text_request_order'],
	];

	private $registry;
	private $tableExistsCache = null;
	/** @var array<string, string|null> pseudo payment code => resolved title */
	private array $pseudo_payment_titles = [];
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

			if (isset(self::PSEUDO_PAYMENT_METHODS[$code])) {
				if (!array_key_exists($code, $this->pseudo_payment_titles)) {
					[$file, $key] = self::PSEUDO_PAYMENT_METHODS[$code];

					$this->pseudo_payment_titles[$code] = $this->loadLanguageKey($file, $key);
				}

				$title = $this->pseudo_payment_titles[$code];

				if ($title !== null && $title !== '') {
					return $title;
				}
			}
		}

		return (string)($order['payment_method'] ?? '');
	}

	/**
	 * Localized shipping method title for an order row.
	 */
	public function shippingMethodTitle(array $order): string {
		if (!empty($order['shipping_code'])) {
			$row = $this->shippingMethods()->quote((string)$order['shipping_code'], $this->languageId());

			if ($row !== null && $row['title'] !== '') {
				$title = $row['title'];

				if ($row['delivery_time'] !== '') {
					$title .= ' (' . $row['delivery_time'] . ')';
				}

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
	 * Known total codes are re-rendered from their extension language file in
	 * the display language; coupon/reward/voucher keep the parenthesized token
	 * (coupon code / points) from the stored title; the shipping total mirrors
	 * the resolved shipping method title; tax titles fall back to the stored
	 * snapshot because the tax rate id is not kept in oc_order_total.
	 */
	public function totalTitle(array $total, string $shipping_method_title = ''): string {
		$code = (string)($total['code'] ?? '');
		$stored = (string)($total['title'] ?? '');

		if ($code === 'shipping') {
			return $shipping_method_title !== '' ? $shipping_method_title : $stored;
		}

		$key_map = [
			'sub_total'    => 'text_sub_total',
			'total'        => 'text_total',
			'handling'     => 'text_handling',
			'low_order_fee' => 'text_low_order_fee',
			'credit'       => 'text_credit',
			'coupon'       => 'text_coupon',
			'reward'       => 'text_reward',
			'voucher'      => 'text_voucher',
		];

		if (!isset($key_map[$code])) {
			return $stored;
		}

		$key = $key_map[$code];
		$title = $this->loadLanguageKey('extension/total/' . $code, $key);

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
	 * Load a language key from a language file, preferring the session language
	 * object and falling back to the storefront language directory (total
	 * extension files live in catalog/language, which is unreachable through
	 * the admin's own Language instance).
	 */
	private function loadLanguageKey(string $file, string $key): ?string {
		$this->language->load($file);

		$title = $this->language->get($key);

		if ($title !== $key && $title !== '') {
			return $title;
		}

		if (!defined('DIR_CATALOG') || !is_dir(DIR_CATALOG . 'language')) {
			return null;
		}

		$language_code = $this->languageCode();

		if ($language_code === '') {
			$language_code = (string)$this->config->get('config_language');
		}

		$path = DIR_CATALOG . 'language/' . $language_code . '/' . $file . '.php';

		if (!is_file($path)) {
			return null;
		}

		$_ = array();
		require($path);

		if (!isset($_[$key]) || $_[$key] === '') {
			return null;
		}

		return (string)$_[$key];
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
