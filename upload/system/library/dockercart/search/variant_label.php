<?php
/**
 * Variant label matching.
 *
 * Search results deep-link to the variant the query describes: a query such as
 * `Adidas Ultraboost Light — Серебро / S` must open the Silver/S variant. The
 * storefront search model decodes the term into tokens and matches them against
 * the option-value names of every variant of the product; the rules live here so
 * they can be tested without a database.
 *
 * Two rules, both learned from real bugs:
 *
 *  1. **A single character is a whole word.** Sizes are one letter (`S`, `M`,
 *     `L`, `XL`) or one digit. Substring matching let `S` match `Silver` and `L`
 *     match `Light`, so every colour/size variant scored the same and the tie
 *     went to whichever variant was stored first. A single-character token
 *     therefore only matches an option-value word that equals it.
 *  2. **Longer tokens match infix and separator-insensitively**, because the
 *     index and the labels are written without the spaces a customer may omit:
 *     `128gb` has to match `128 GB`, `сереб` has to match `Серебро`.
 *
 * The *product title* is handled by the caller (a query token that is a title
 * word is satisfied for every variant and never scores) — it must be compared as
 * whole words too: `S` is not a word of `Adidas Ultraboost Light` just because
 * "adidas" contains an "s".
 *
 * @package    DockerCart
 * @subpackage Library
 * @author     DockerCart Official
 * @copyright  2026 DockerCart
 * @license    MIT
 * @link       https://github.com/dockercart
 */

declare(strict_types=1);

namespace Dockercart\Search;

class VariantLabel {
	/**
	 * Separators between label words: whitespace, underscore, slash and the two
	 * dash characters used in the generated labels ("Silver / S", "8 ГБ").
	 */
	private const WORD_SEPARATORS = '/[\s_\/\x{2014}\x{2013}]+/u';

	/**
	 * Lowercase words of a label: `"8 GB / S"` → `['8', 'gb', 's']`.
	 *
	 * @param string $label
	 * @return string[]
	 */
	public static function tokens($label): array {
		$parts = preg_split(self::WORD_SEPARATORS, self::lower($label), -1, PREG_SPLIT_NO_EMPTY);

		return $parts ? array_values($parts) : [];
	}

	/**
	 * Compact form with the separators removed: `"128 GB"` → `"128gb"`.
	 *
	 * @param string $label
	 * @return string
	 */
	public static function compact($label): string {
		return (string)preg_replace(self::WORD_SEPARATORS, '', self::lower($label));
	}

	/**
	 * Does a query token describe one of these option-value names?
	 *
	 * @param string   $token Query token (any case)
	 * @param string[] $names Option-value names of one variant, e.g. ['Silver', 'S']
	 * @return bool
	 */
	public static function matches($token, array $names): bool {
		$token = self::lower($token);

		if ($token === '') {
			return false;
		}

		$whole_word_only = mb_strlen($token, 'UTF-8') === 1;

		foreach ($names as $name) {
			$name = (string)$name;

			if ($name === '') {
				continue;
			}

			if ($whole_word_only) {
				// `S` is the size in "Silver / S", not the "s" inside "Silver".
				if (in_array($token, self::tokens($name), true)) {
					return true;
				}

				continue;
			}

			if (mb_strpos(self::lower($name), $token) !== false) {
				return true;
			}

			// "128gb" must find "128 GB", "12гб" must find "12 ГБ".
			$token_compact = self::compact($token);

			if ($token_compact !== '' && mb_strpos(self::compact($name), $token_compact) !== false) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Do the query's value tokens spell this variant's label, in order?
	 *
	 * The query `Apple iPhone 15 Pro — White / 512 GB / 12 GB / 12 months` and the
	 * generated label `White / 512 GB / 12 GB / 12 months` compact to the same
	 * string, while the 24-month variant does not — which is what resolves the
	 * `12 GB` vs `12 months` ambiguity when tokens are scored independently (both
	 * variants contain the token `12`, so counting matched tokens ties).
	 *
	 * Order matters; omitted values simply do not match (`Серебро` alone).
	 *
	 * @param string[] $query_tokens Non-title query tokens, in query order
	 * @param string[] $names        Option-value names of one variant, in axis order
	 * @return bool
	 */
	public static function matchesSequence(array $query_tokens, array $names): bool {
		if (empty($query_tokens) || empty($names)) {
			return false;
		}

		$query = self::compact(implode(' ', $query_tokens));

		return $query !== '' && $query === self::compact(implode(' ', $names));
	}

	/**
	 * @param string $value
	 * @return string
	 */
	private static function lower($value): string {
		return mb_strtolower((string)$value, 'UTF-8');
	}
}
