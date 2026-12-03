<?php
declare(strict_types=1);

namespace Dockercart\Checkout;

/**
 * The checkout's method-name overrides, in one place.
 *
 * Extensions → Modules → DockerCart Checkout → *Method Overrides* lets the
 * operator rename what the store offers (a courier's quote, a gateway) without
 * touching the extension or its translation files. Two settings hold the data:
 *
 *  - `module_dockercart_checkout_shipping_override` — one entry per **quote**,
 *    keyed by the full sub-method code (`dockercart_universal.dockercart_universal_3`),
 *    because one shipping module can offer several quotes;
 *  - `module_dockercart_checkout_payment_override` — one entry per **extension**
 *    (`paypal_express`, `dockercart_universal`), because the payment list is
 *    grouped by extension.
 *
 * Both documents look like
 *
 *   {"<key>": {"enabled": 1,
 *              "title":       {"en-gb": "…", "ru-ua": "…"},
 *              "description": {"en-gb": "…"}}}
 *
 * and a pre-multilingual store may still carry the plain-string form
 * (`"title": "…"`), which is the fallback for every language.
 *
 * The one-page checkout and the checkout model both render method names, and
 * the product page asks the model — so the rules live here and nowhere else: a
 * custom name on the product page is the name the checkout shows, in the
 * visitor's language. Pure static functions, so the test suite pins the whole
 * behaviour without a database, a session or a registry.
 */
final class MethodOverride {
	/** `oc_setting` code of the shipping (sub-method level) overrides. */
	public const SHIPPING = 'module_dockercart_checkout_shipping_override';

	/** `oc_setting` code of the payment (extension level) overrides. */
	public const PAYMENT = 'module_dockercart_checkout_payment_override';

	/**
	 * The stored setting is a JSON document; an already decoded array is
	 * accepted too (the admin controller keeps it decoded in memory).
	 *
	 * @param mixed $stored
	 * @return array<string, mixed>
	 */
	public static function parse($stored): array {
		if (is_string($stored)) {
			$stored = json_decode($stored, true);
		}

		return is_array($stored) ? $stored : array();
	}

	/**
	 * The language the operator wrote the override in: the visitor's session
	 * language, then the store default. A session may arrive as the session
	 * object (it carries the data in `->data`) or as that data array itself.
	 *
	 * @param array<string, mixed>|object|null $session
	 * @param mixed $fallback
	 */
	public static function language($session, $fallback = ''): string {
		if (is_object($session)) {
			$session = isset($session->data) && is_array($session->data) ? $session->data : array();
		}

		$language = is_array($session) ? trim((string)($session['language'] ?? '')) : '';

		if ($language === '') {
			$language = trim((string)$fallback);
		}

		return $language !== '' ? $language : 'en-gb';
	}

	/**
	 * Shipping override key: one quote of one shipping module.
	 */
	public static function shippingKey(string $module_code, string $quote_code): string {
		return $module_code . '.' . $quote_code;
	}

	/**
	 * Payment override key: the extension, not the sub-method — a gateway's
	 * grouped methods (`paypal_express`, `dockercart_universal.…`) share one
	 * rename, exactly like the admin form which lists extensions only.
	 */
	public static function paymentKey(string $code): string {
		$dot = strpos($code, '.');

		return $dot === false ? $code : substr($code, 0, $dot);
	}

	/**
	 * Whether the operator switched the override on for a key.
	 *
	 * @param array<string, mixed> $overrides
	 */
	public static function enabled(array $overrides, string $key): bool {
		return !empty($overrides[$key]['enabled']);
	}

	/**
	 * The custom title for a key and language, or `null` when the override is
	 * off, absent or blank (an empty field means "keep the extension's name").
	 *
	 * @param array<string, mixed> $overrides
	 */
	public static function title(array $overrides, string $key, string $language): ?string {
		return self::text($overrides, $key, 'title', $language);
	}

	/**
	 * The custom description for a key and language, with the same fallbacks
	 * as `title()`.
	 *
	 * @param array<string, mixed> $overrides
	 */
	public static function description(array $overrides, string $key, string $language): ?string {
		return self::text($overrides, $key, 'description', $language);
	}

	/**
	 * Apply the shipping overrides to the checkout's method list.
	 *
	 * The list is keyed by extension (`dockercart_universal`, `flat`) and each
	 * entry carries its quotes — the override renames a quote, not the module.
	 *
	 * @param array<string, mixed> $methods
	 * @param mixed $overrides
	 * @return array<string, mixed>
	 */
	public static function shipping(array $methods, $overrides, string $language): array {
		$overrides = self::parse($overrides);

		if (empty($overrides)) {
			return $methods;
		}

		foreach ($methods as $module_code => &$method) {
			if (!isset($method['quote']) || !is_array($method['quote'])) {
				continue;
			}

			foreach ($method['quote'] as $quote_code => &$quote) {
				if (!is_array($quote)) {
					continue;
				}

				$key = self::shippingKey((string)$module_code, (string)$quote_code);

				$title = self::title($overrides, $key, $language);

				if ($title !== null) {
					$quote['title'] = $title;
				}

				$description = self::description($overrides, $key, $language);

				if ($description !== null) {
					$quote['description'] = $description;
				}
			}

			unset($quote);
		}

		unset($method);

		return $methods;
	}

	/**
	 * Apply the payment overrides to the checkout's method list.
	 *
	 * The list is already flattened and keyed by full method code
	 * (`paypal_express`, `dockercart_universal.dockercart_universal_4`); the
	 * override is looked up by the extension part.
	 *
	 * @param array<string, mixed> $methods
	 * @param mixed $overrides
	 * @return array<string, mixed>
	 */
	public static function payment(array $methods, $overrides, string $language): array {
		$overrides = self::parse($overrides);

		if (empty($overrides)) {
			return $methods;
		}

		foreach ($methods as $code => &$method) {
			if (!is_array($method)) {
				continue;
			}

			$key = self::paymentKey((string)$code);

			$title = self::title($overrides, $key, $language);

			if ($title !== null) {
				$method['title'] = $title;
			}

			// A description is an extra field: some gateways fill `text` with a
			// fee line, so only `description` is replaced.
			$description = self::description($overrides, $key, $language);

			if ($description !== null) {
				$method['description'] = $description;
			}
		}

		unset($method);

		return $methods;
	}

	/**
	 * Language-specific value first, then the legacy plain-string form.
	 *
	 * @param array<string, mixed> $overrides
	 */
	private static function text(array $overrides, string $key, string $field, string $language): ?string {
		if (!self::enabled($overrides, $key)) {
			return null;
		}

		$value = $overrides[$key][$field] ?? null;

		if (is_array($value)) {
			$value = $value[$language] ?? null;
		}

		if (!is_string($value)) {
			return null;
		}

		$value = trim($value);

		return $value !== '' ? $value : null;
	}
}
