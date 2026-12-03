<?php
/**
 * Per-attribute comparison rules ("compare with similar products").
 *
 * The row engine (`Dockercart\Catalog\Comparison`) can tell that 30 Hz is worse
 * than 60 Hz, but only for names its multilingual dictionary recognises: a name
 * it does not know makes the row `neutral`, so no cell is ever marked best. In a
 * real catalogue that is most of the attributes (`Місткість` with 57 products in
 * the demo data), and no dictionary can be complete in three languages.
 *
 * The rule therefore lives with the attribute itself:
 * `oc_attribute.compare_direction` holds
 *
 *   auto     use the name dictionary (default, and what every install has)
 *   higher   больше — лучше   (capacity, warranty, battery life …)
 *   lower    меньше — лучше   (weight, noise, charging time …)
 *   neutral  show the row, never claim a winner
 *   hide     do not show the row at all
 *
 * The value is language independent (it is a property of the attribute, not of
 * its translation) and is read once per index run / page build, so the
 * storefront and the scheduler worker always agree. `hide` affects the table
 * only — similarity scoring keeps using every attribute.
 *
 * @package    DockerCart
 * @subpackage Library
 */

declare(strict_types=1);

namespace Dockercart\Catalog;

final class AttributeRules {
	/** Rule used when an attribute carries no explicit choice. */
	public const AUTO = 'auto';

	/** Rule that removes the row from the table. */
	public const HIDE = 'hide';

	/** Every value `oc_attribute.compare_direction` may hold. */
	public const VALID = array('auto', 'higher', 'lower', 'neutral', 'hide');

	/** Language keys (admin module) for the five choices. */
	public const LABELS = array(
		'auto'    => 'text_direction_auto',
		'higher'  => 'text_direction_higher',
		'lower'   => 'text_direction_lower',
		'neutral' => 'text_direction_neutral',
		'hide'    => 'text_direction_hide',
	);

	/** @var \Registry */
	private $registry;

	/** @var \DB */
	private $db;

	/**
	 * @param \Registry $registry
	 */
	public function __construct($registry) {
		$this->registry = $registry;
		$this->db = $registry->get('db');
	}

	/**
	 * Fold arbitrary input onto a valid rule. Unknown input becomes `auto`, so a
	 * tampered POST can never hide a column or invent a direction.
	 *
	 * @param mixed $value
	 * @return string
	 */
	public static function normalize($value): string {
		return self::parse($value) ?? self::AUTO;
	}

	/**
	 * Strict counterpart of normalize(): the canonical rule for a recognised
	 * spelling, `null` for anything else.
	 *
	 * A form POST may stay forgiving (an unknown value means "leave it as auto"),
	 * but a CSV import must not: `higerr` would silently un-hide a row the
	 * operator hid on purpose. The importer therefore rejects the row instead of
	 * writing `auto`, and both paths still read one vocabulary.
	 *
	 * @param mixed $value
	 * @return string|null
	 */
	public static function parse($value): ?string {
		$value = is_string($value) ? strtolower(trim($value)) : '';

		if ($value === '') {
			return null;
		}

		// Tolerate the checkboxes/aliases older forms may post.
		$aliases = array(
			'bigger'   => 'higher',
			'higher'   => 'higher',
			'lower'    => 'lower',
			'smaller'  => 'lower',
			'none'     => 'neutral',
			'neutral'  => 'neutral',
			'hide'     => 'hide',
			'hidden'   => 'hide',
			'off'      => 'hide',
			'auto'     => 'auto',
			'default'  => 'auto',
		);

		return $aliases[$value] ?? null;
	}

	/**
	 * @param mixed $value
	 * @return bool
	 */
	public static function isValid($value): bool {
		return is_string($value) && in_array($value, self::VALID, true);
	}

	/**
	 * Rules that differ from `auto`, keyed by attribute id.
	 *
	 * One cheap indexed-free scan of `oc_attribute` (a few dozen rows), called
	 * once per index run and once per live page build — never per product.
	 *
	 * @return array<int, string>
	 */
	public function all(): array {
		return self::load($this->db);
	}

	/**
	 * Same as all(), for callers that hold a `\DB` but no registry (Similarity
	 * keeps only the dependencies it needs).
	 *
	 * @param \DB $db
	 * @return array<int, string>
	 */
	public static function load($db): array {
		$query = $db->query(
			"SELECT attribute_id, compare_direction FROM `" . DB_PREFIX . "attribute`
			 WHERE compare_direction <> '" . self::AUTO . "'"
		);

		$rules = array();

		foreach ($query->rows as $row) {
			$direction = (string)$row['compare_direction'];

			if (self::isValid($direction) && $direction !== self::AUTO) {
				$rules[(int)$row['attribute_id']] = $direction;
			}
		}

		return $rules;
	}

	/**
	 * Rule for one attribute id (defaults to `auto`).
	 *
	 * @param array<int, string> $rules result of all()
	 * @param int                $attribute_id
	 * @return string
	 */
	public static function forAttribute(array $rules, int $attribute_id): string {
		$direction = $rules[$attribute_id] ?? self::AUTO;

		return self::isValid($direction) ? $direction : self::AUTO;
	}

	/**
	 * Store a map of attribute id => rule. Invalid ids/values are skipped, so a
	 * partially tampered payload still saves the good rows.
	 *
	 * @param array $map
	 * @return int number of rows actually updated
	 */
	public function save(array $map): int {
		$saved = 0;

		foreach ($map as $attribute_id => $direction) {
			$attribute_id = (int)$attribute_id;

			if ($attribute_id <= 0) {
				continue;
			}

			$normalized = self::normalize($direction);

			$this->db->query(
				"UPDATE `" . DB_PREFIX . "attribute` SET compare_direction = '" . $this->db->escape($normalized) . "'
				 WHERE attribute_id = '" . (int)$attribute_id . "'"
			);

			if ($this->db->countAffected() > 0) {
				$saved++;
			}
		}

		return $saved;
	}

	/**
	 * Rows for the admin panel: every attribute with its group and how many
	 * products actually use it.
	 *
	 * Sorted by usage (a setting the admin cares about first) and then by name,
	 * so the useful rows are on top without any client-side sorting.
	 *
	 * @param int  $language_id
	 * @param bool $only_used hide attributes no product uses
	 * @return array<int, array{attribute_id:int,name:string,group:string,products:int,direction:string}>
	 */
	public function rows(int $language_id, bool $only_used = true): array {
		$having = $only_used ? ' HAVING products > 0' : '';

		$query = $this->db->query(
			"SELECT a.attribute_id, ad.name,
			        COALESCE(agd.name, '') AS `group`,
			        COUNT(pa.product_id) AS products,
			        a.compare_direction
			 FROM `" . DB_PREFIX . "attribute` a
			 LEFT JOIN `" . DB_PREFIX . "attribute_description` ad
			        ON (ad.attribute_id = a.attribute_id AND ad.language_id = '" . (int)$language_id . "')
			 LEFT JOIN `" . DB_PREFIX . "attribute_group_description` agd
			        ON (agd.attribute_group_id = a.attribute_group_id AND agd.language_id = '" . (int)$language_id . "')
			 LEFT JOIN `" . DB_PREFIX . "product_attribute` pa
			        ON (pa.attribute_id = a.attribute_id AND pa.language_id = '" . (int)$language_id . "')
			 GROUP BY a.attribute_id, ad.name, agd.name, a.compare_direction" . $having . "
			 ORDER BY products DESC, ad.name ASC"
		);

		$rows = array();

		foreach ($query->rows as $row) {
			$rows[] = array(
				'attribute_id' => (int)$row['attribute_id'],
				'name'         => (string)($row['name'] ?? ''),
				'group'        => (string)($row['group'] ?? ''),
				'products'     => (int)$row['products'],
				'direction'    => self::normalize((string)$row['compare_direction']),
			);
		}

		return $rows;
	}

	/**
	 * Total number of attributes, used to word the "show unused" toggle.
	 *
	 * @return int
	 */
	public function total(): int {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "attribute`");

		return (int)$query->row['total'];
	}
}
