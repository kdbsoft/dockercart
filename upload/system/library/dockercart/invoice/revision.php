<?php
/**
 * Invoice revisions.
 *
 * An invoice is a demand for payment: once it has been issued its printed
 * content must not change under the buyer. When the order is edited (products,
 * quantities, prices, discounts, shipping, addresses, currency, comment) the
 * next invoice open issues a **new revision** instead of overwriting the old
 * PDF, and the previous revisions stay available as an archive.
 *
 * Two pure helpers live here so both the admin model (resolver) and the tests
 * use the same rules:
 *
 *   * `number()`      — visible invoice number of a revision: the base number
 *                       (`DC-2`) for the first one, `DC-2/2`, `DC-2/3`, … after;
 *   * `fingerprint()` — stable hash of the content the invoice prints. The model
 *                       stores it on the document row; comparing it with the
 *                       current order is what triggers a new revision.
 *
 * `fingerprint()` must stay deterministic across PHP upgrades: scalars are
 * normalised to strings (floats with a fixed number of decimals, never the
 * `precision` ini setting), array keys are sorted, and lists keep their order.
 *
 * @package    DockerCart
 * @subpackage Library
 */

declare(strict_types=1);

namespace Dockercart\Invoice;

final class Revision {
	/**
	 * Visible number of a revision. The first invoice keeps the plain base
	 * number so existing documents/links look unchanged; every reissue gets a
	 * `/N` suffix.
	 */
	public static function number(string $base_number, int $revision): string {
		$base_number = trim($base_number);
		$revision = max(1, $revision);

		if ($revision === 1) {
			return $base_number;
		}

		if ($base_number === '') {
			return '';
		}

		return $base_number . '/' . $revision;
	}

	/**
	 * Fingerprint of the invoice content. The payload is the canonical subset of
	 * the order that ends up in the PDF (see
	 * ModelSaleOrder::getInvoiceFingerprint()); seller/branding settings are
	 * intentionally excluded so a settings change never reissues issued invoices.
	 *
	 * @param array<string, mixed> $payload
	 */
	public static function fingerprint(array $payload): string {
		$json = json_encode(self::normalize($payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

		if ($json === false) {
			$json = '';
		}

		return sha1($json);
	}

	/**
	 * Recursively normalise a payload: sorted map keys, preserved list order,
	 * scalars as strings (floats with fixed decimals).
	 *
	 * @param mixed $value
	 *
	 * @return mixed
	 */
	private static function normalize($value) {
		if (is_array($value)) {
			if (array_is_list($value)) {
				return array_map([self::class, 'normalize'], $value);
			}

			$normalized = [];

			foreach ($value as $key => $item) {
				$normalized[(string)$key] = self::normalize($item);
			}

			ksort($normalized, SORT_STRING);

			return $normalized;
		}

		if (is_object($value)) {
			return self::normalize((array)$value);
		}

		if ($value === null) {
			return null;
		}

		if (is_bool($value)) {
			return $value ? '1' : '0';
		}

		if (is_float($value)) {
			$text = rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');

			return $text === '-0' || $text === '' ? '0' : $text;
		}

		return (string)$value;
	}
}
