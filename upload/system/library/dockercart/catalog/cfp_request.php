<?php
/**
 * DockerCart — call-for-price requests for «Buy Together Cheaper» sets.
 *
 * A request is not a cart: every line is a question ("what is the price of
 * this?"), not an orderable amount. This library maps the members of a bundle
 * to the zero-priced lines of a request order. It is deliberately free of the
 * registry and the database so the mapping can be pinned by a test — the
 * controller resolves the bundle and presents every member, then hands the
 * resulting arrays here.
 *
 * Only members whose presentation says «цена по запросу» become lines: the
 * other members already have a visible price. Duplicate product ids are kept
 * when they are different variants (a bundle may sell two variants of the
 * same product), and each line uses the product's own cart minimum.
 */

declare(strict_types=1);

namespace Dockercart\Catalog;

final class CfpRequest {
	public const ERROR_EMPTY = 'empty';
	public const ERROR_MEMBER = 'member';

	/**
	 * @param array<int, array<string, mixed>> $members   ProductBundle::getBundleProducts() rows
	 * @param array<int, array<string, mixed>> $products  normalised product rows, keyed by product_id
	 * @param array<string, array<string, mixed>> $presented PricePresenter::present() results keyed "product_id:variant_id"
	 * @param array<string, array<string, mixed>> $variants  variant rows keyed "product_id:variant_id"
	 * @return array{lines: array<int, array<string, mixed>>, error: string|null}
	 */
	public static function bundleLines(array $members, array $products, array $presented, array $variants): array {
		$lines = array();

		foreach ($members as $member) {
			$product_id = (int)($member['product_id'] ?? 0);
			$variant_id = (int)($member['variant_id'] ?? 0);
			$key = $product_id . ':' . $variant_id;

			$product = $products[$product_id] ?? null;
			$pricing = $presented[$key] ?? null;

			if (!is_array($product) || !is_array($pricing) || empty($pricing['call_for_price'])) {
				continue;
			}

			$variant = $variants[$key] ?? array();

			if ($variant_id > 0 && (!is_array($variant)
				|| (int)($variant['product_id'] ?? 0) !== $product_id
				|| empty($variant['status']))
			) {
				return array('lines' => array(), 'error' => self::ERROR_MEMBER);
			}

			$variant_label = self::variantLabel($variant);
			$name = (string)($product['name'] ?? '');

			if ($variant_label !== '') {
				$name .= ' — ' . $variant_label;
			}

			$variant_model = (string)($variant['model'] ?? '');

			$lines[] = array(
				'product_id' => $product_id,
				'variant_id' => $variant_id,
				'variant_sku' => (string)($variant['sku'] ?? ''),
				'name' => $name,
				'model' => $variant_model !== '' ? $variant_model : (string)($product['model'] ?? ''),
				// One set; the member's own minimum still applies (docs §30).
				'quantity' => QuantityPolicy::clamp(1.0, $product),
				'price' => 0.0,
				'total' => 0.0,
				'tax' => 0,
				'reward' => 0,
				'option' => array(),
			);
		}

		if (!$lines) {
			return array('lines' => array(), 'error' => self::ERROR_EMPTY);
		}

		return array('lines' => $lines, 'error' => null);
	}

	/**
	 * The same variant label the product page uses: option values ordered by
	 * option id and joined with ' / '.
	 *
	 * @param array<string, mixed> $variant
	 */
	private static function variantLabel(array $variant): string {
		$names = array();

		foreach (($variant['values'] ?? array()) as $value) {
			if (is_array($value) && !empty($value['name'])) {
				$names[] = (string)$value['name'];
			}
		}

		return implode(' / ', $names);
	}
}
