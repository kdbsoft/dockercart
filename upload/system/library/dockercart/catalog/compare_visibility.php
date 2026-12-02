<?php
/**
 * "Compare with similar products" visibility.
 *
 * The block is switched per category. A category carries a tri-state value in
 * `oc_category.compare_block`:
 *
 *   inherit — ask the parent (default for every existing category)
 *   on      — show the block on product pages of this category and, unless a
 *             deeper category overrides it, of its subcategories
 *   off     — hide it for this category and its subtree
 *
 * Resolution walks the category chain from the root down and lets the deepest
 * explicit value win. A chain that is `inherit` all the way up resolves to
 * "shown": the module's master switch (`module_dockercart_compare_status`) is
 * the global gate, so "on" in the module must mean "on" here as well — one
 * root category set to `off` still silences the whole subtree.
 *
 * Pure static logic on purpose: the storefront model passes the rows it
 * already selected, and the test suite exercises the inheritance rules without
 * a database.
 *
 * @package    DockerCart
 * @subpackage Library
 */

declare(strict_types=1);

namespace Dockercart\Catalog;

final class CompareVisibility {
	public const INHERIT = 'inherit';

	public const ON = 'on';

	public const OFF = 'off';

	/**
	 * Normalise any stored value to one of the three states. Unknown/empty
	 * values (legacy rows, a form post with a tampered option) fall back to
	 * `inherit`, never to a silent "on".
	 *
	 * @param mixed $value
	 * @return string
	 */
	public static function normalize($value): string {
		$value = strtolower(trim((string)$value));

		if ($value === self::ON || $value === '1' || $value === 'true' || $value === 'yes') {
			return self::ON;
		}

		if ($value === self::OFF || $value === '0' || $value === 'false' || $value === 'no') {
			return self::OFF;
		}

		return self::INHERIT;
	}

	/**
	 * Resolve the block state for one product's category chain.
	 *
	 * @param array<int, array<string, mixed>> $chain rows ordered root → leaf,
	 *        each with at least `compare_block` (optionally `category_id`)
	 * @return bool true when the block should render
	 */
	public static function resolve(array $chain): bool {
		if (!$chain) {
			return false;
		}

		$state = self::INHERIT;

		// Root → leaf: the deepest explicit value is the last one written.
		foreach ($chain as $row) {
			$value = self::normalize(is_array($row) ? ($row['compare_block'] ?? '') : $row);

			if ($value !== self::INHERIT) {
				$state = $value;
			}
		}

		return $state !== self::OFF;
	}

	/**
	 * Build a chain array from `oc_category_path` joined rows.
	 *
	 * The query must expose `compare_block` and `level`; rows are sorted by
	 * level here so a caller cannot accidentally reverse the inheritance.
	 *
	 * @param array<int, array<string, mixed>> $rows
	 * @return array<int, array<string, mixed>>
	 */
	public static function fromPathRows(array $rows): array {
		$chain = array();

		foreach ($rows as $row) {
			if (!is_array($row)) {
				continue;
			}

			$chain[] = $row;
		}

		usort($chain, static function ($a, $b) {
			return (int)($a['level'] ?? 0) <=> (int)($b['level'] ?? 0);
		});

		return $chain;
	}

	/**
	 * Display label key for the admin select (`category.compare_block`).
	 *
	 * @param string $state
	 * @return string
	 */
	public static function labelKey(string $state): string {
		switch (self::normalize($state)) {
			case self::ON:
				return 'text_compare_block_on';
			case self::OFF:
				return 'text_compare_block_off';
			default:
				return 'text_compare_block_inherit';
		}
	}
}
