<?php
/**
 * Product comparison row builder ("compare with similar products").
 *
 * Turns the attribute sets of the viewed product and of a handful of similar
 * products into the rows the storefront table renders:
 *
 *   label | group | cells[own, competitor…] with text, best flag, state, delta
 *
 * The rows are ordered so the viewed product's advantages come first (biggest
 * relative gain first), then the rows everybody agrees on, then the rows where
 * it is behind. That ordering is the whole point of the block — but it never
 * bends the numbers: the `best` flag is set only for the actually best cell and
 * may well belong to a competitor, and a row where the viewed product is worse
 * is still emitted (just moved to the bottom).
 *
 * Everything here is pure: no DB, no registry, no config. The scheduler worker
 * builds payloads with it, the storefront fallback reuses the exact same class,
 * and the test suite exercises the ordering/parsing rules without a database.
 *
 * @package    DockerCart
 * @subpackage Library
 */

declare(strict_types=1);

namespace Dockercart\Catalog;

final class Comparison {
	/** Rows visible before "show all differences" is expanded. */
	public const VISIBLE_DEFAULT = 8;

	/** Below this many comparable attribute rows the block is not worth showing. */
	public const MIN_SPEC_ROWS = 2;

	/** Row states. */
	public const STATE_BETTER = 'better';

	public const STATE_WORSE = 'worse';

	public const STATE_EQUAL = 'equal';

	public const STATE_DIFFERS = 'differs';

	public const STATE_MISSING = 'missing';

	/** Sort buckets: own advantages first, own losses last. */
	private const BUCKET_WIN = 0;

	private const BUCKET_EQUAL = 1;

	private const BUCKET_DIFFERS = 2;

	/** Every column holds the same value — no information, goes last but one. */
	private const BUCKET_SAME = 3;

	private const BUCKET_LOSE = 4;

	/**
	 * Direction rules, first match wins.
	 *
	 * Attribute names arrive in the page language, so the dictionary is
	 * multilingual (en / ru / uk) and matched case-insensitively against the
	 * name. Unknown names are `neutral`: the row is still shown, it just never
	 * claims a winner. The dictionary is only the default — the admin override
	 * (`oc_attribute.compare_direction`, see AttributeRules) wins over it.
	 *
	 * @var array<int, array{0:string,1:string}>
	 */
	private const DIRECTION_RULES = array(
		// "less is better" first: "charging time" must beat the "charging" hint.
		array('/(weight|вес\b|вага|масса|толщин|товщин|thickness|charging\s*time|charge\s*time|время\s*зарядк|час\s*заряджання|noise|шум|consumption|расход|витрат|latency|задержк|затримк|время\s*отклика)/u', 'lower'),
		array('/(battery|батаре|аккумулятор|акумулятор|capacity|ёмкост|емкост|ємніст|місткіст|вместим|вміст|обсяг|объ[её]м|об\'єм|ram\b|memory|памят|пам\'ят|storage|накопит|warranty|гарант|resolution|разрешен|роздільн|diagonal|диагонал|діагонал|power|мощност|потужніст|speed|скорост|швидкіст|cores\b|ядер|megapixel|мегапиксел|zoom|зум|brightness|яркост|яскравіст|\bрік\b|\bроків\b|\bгод\b|year|release|quantit|количеств|кількіст|pieces|life)/u', 'higher'),
	);

	/** Attribute names that are never worth a comparison row (identity data). */
	private const SKIP_NAMES = array(
		'brand', 'бренд', 'торговая марка', 'торгова марка',
		'manufacturer', 'производитель', 'виробник',
		'model', 'модель',
		'country of origin', 'страна происхождения', 'країна походження',
		'country', 'страна', 'країна', 'страна производитель', 'країна виробник',
		'color', 'цвет', 'колір',
	);

	/**
	 * Unit synonyms -> canonical unit, so "12 місяців" and "24 місяці" (or
	 * "256 ГБ" and "512 GB") stay numerically comparable. Matched by prefix,
	 * longest needle first, so plural forms and abbreviations collapse onto the
	 * same stem without a per-language inflection table.
	 *
	 * @var array<string, string>
	 */
	// Unit synonyms and family factors live in UnitCatalog::defaultRows() and
	// in oc_dockercart_compare_unit. The presets are identical to the old
	// constants; callers may pass a loaded catalogue to override them.

	/**
	 * Parse a scalar value with an optional unit.
	 *
	 * "3274 mAh" -> [3274.0, 'mah', '']; "~1.5 h" -> [1.5, 'h', '~'];
	 * '6.1"' -> [6.1, '"', '']; "1 000" -> [1000.0, '', '']; "IP68" -> null
	 * (a numeric core surrounded by letters is not a comparable magnitude).
	 *
	 * @param string           $text
	 * @param UnitCatalog|null $units optional admin-editable unit catalogue
	 * @return array{value:float, unit:string, prefix:string}|null
	 */
	public static function parseScalar(string $text, ?UnitCatalog $units = null) {
		$text = trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

		if ($text === '') {
			return null;
		}

		$text = (string)preg_replace('/\s+/u', ' ', $text);

		// Leading qualifier: "до 23 год", "up to 20 h", "~1.5 h", ">5". Kept out
		// of the numeric part but reported so callers can show the original.
		$prefix = '';

		if (preg_match('/^(до|от|від|около|близько|about|approx\.?|up to|max\.?|min\.?)\s+/iu', $text, $m)) {
			$prefix = $m[1];
			$text = substr($text, strlen($m[0]));
		} elseif (preg_match('/^([~≈<>≤≥])/u', $text, $m)) {
			$prefix = $m[1];
			$text = substr($text, strlen($m[0]));
		}

		// Thousands separators: "1 000", "1 000 000".
		$compact = str_replace(array("\xC2\xA0", ' '), '', $text);

		// "2556x1179" is a resolution: compare pixel count, keep the text.
		if (preg_match('/^(\d{2,5})\s*[x×]\s*(\d{2,5})$/u', $compact, $px)) {
			return array(
				'value'  => (float)$px[1] * (float)$px[2],
				'unit'   => 'px',
				'prefix' => $prefix,
			);
		}

		if (!preg_match('/^(-?\d+(?:[.,]\d+)?)\s*([a-zA-Zа-яА-ЯёЁіІїЇєЄґҐ%°"′″\/²³]*)$/u', $compact, $m)) {
			return null;
		}

		return array(
			'value'  => (float)str_replace(',', '.', $m[1]),
			'unit'   => self::normalizeUnit($m[2] ?? '', $units),
			'prefix' => $prefix,
		);
	}

	/**
	 * Normalize an attribute name for rule matching: decode entities, fold the
	 * typographic apostrophes Ukrainian/Russian data uses (ʼ ’ ‘)
	 * onto a plain one, collapse whitespace.
	 *
	 * @param string $name
	 * @return string
	 */
	private static function normalizeName(string $name): string {
		$name = html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$name = str_replace(array("\u{02BC}", "\u{2019}", "\u{2018}", '`', '\u{00B4}'), "'", $name);
		$name = preg_replace('/\s+/u', ' ', $name);

		return trim((string)$name);
	}

	/**
	 * Canonical unit for a raw unit string (see UNIT_SYNONYMS).
	 *
	 * @param string           $unit
	 * @param UnitCatalog|null $units
	 * @return string
	 */
	public static function normalizeUnit(string $unit, ?UnitCatalog $units = null): string {
		return ($units ?: UnitCatalog::defaults())->normalize($unit);
	}

	/**
	 * Value of a parsed scalar in its family's base unit.
	 *
	 * Returns `family` ("bytes", "mass", … or the unit itself when unknown) and
	 * `value` (the parsed number, scaled to the base unit of that family), which
	 * is what two cells must be compared on. "512 ГБ" -> bytes/512,
	 * "1 ТБ SSD" -> bytes/1048576.
	 *
	 * @param array{value:float, unit:string, prefix:string} $scalar
	 * @param UnitCatalog|null $units
	 * @return array{family:string, value:float}
	 */
	private static function magnitude(array $scalar, ?UnitCatalog $units = null): array {
		$unit = (string)$scalar['unit'];
		$value = (float)$scalar['value'];
		$family = ($units ?: UnitCatalog::defaults())->family($unit);

		if ($family === null) {
			return array('family' => $unit, 'value' => $value);
		}

		return array('family' => $family[0], 'value' => $value * $family[1]);
	}

	/**
	 * Split a list-like value ("5G, Wi-Fi 6E, Bluetooth 5.3") into normalized
	 * tokens so set relationships become comparable.
	 *
	 * @param string $text
	 * @return array<int, string>
	 */
	public static function tokens(string $text): array {
		$text = mb_strtolower(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'UTF-8');

		$parts = preg_split('/\s*[,;\/|]\s*/u', $text, -1, PREG_SPLIT_NO_EMPTY);

		if ($parts === false) {
			return array();
		}

		$tokens = array();

		foreach ($parts as $part) {
			$part = trim(preg_replace('/\s+/u', ' ', $part));

			if ($part !== '') {
				$tokens[] = $part;
			}
		}

		return array_values(array_unique($tokens));
	}

	/**
	 * "Which way is better" for an attribute name.
	 *
	 * @param string $name
	 * @return string higher|lower|neutral
	 */
	public static function direction(string $name): string {
		$name = mb_strtolower(self::normalizeName($name), 'UTF-8');

		if ($name === '') {
			return 'neutral';
		}

		foreach (self::DIRECTION_RULES as $rule) {
			if (preg_match($rule[0], $name)) {
				return $rule[1];
			}
		}

		return 'neutral';
	}

	/**
	 * Rate the cells of one attribute row across N comparison columns.
	 *
	 * `buildPayload()` is viewed-product shaped: its states and deltas are told
	 * from the product page's point of view, and its row is sorted around that
	 * product. The full comparison page has no viewed product — every column is
	 * equal — so it needs the same parsing/unit/direction engine with a different
	 * pivot. This method is that sibling: it reuses the dictionary, unit families
	 * and token rules above, and measures every worse cell against the best one.
	 *
	 * With `$baseline` set (the payload path would use 0) the delta keeps the
	 * original meaning: positive = better than that column, and ties go to it.
	 * Without a baseline the first best cell becomes the pivot, so the best value
	 * gets 0% and the rest report a negative percentage — which is what a reader
	 * of a side-by-side table expects.
	 *
	 * @param array<int, string> $texts
	 * @param string             $name
	 * @param string             $rule      auto|higher|lower|neutral|hide
	 * @param int|null           $baseline  column index, or null to pivot on the best cell
	 * @param UnitCatalog|null   $units     admin-editable unit catalogue
	 * @return array<int, array{text:string,best:bool,state:string,delta:float,direction:string}>
	 */
	public static function rateCells(array $texts, string $name, string $rule = 'auto', ?int $baseline = null, ?UnitCatalog $units = null): array {
		$texts = array_values(array_map(static function ($text): string {
			return trim((string)$text);
		}, $texts));

		$count = count($texts);

		if (!$count) {
			return array();
		}

		$direction = in_array($rule, array('higher', 'lower', 'neutral'), true) ? $rule : self::direction($name);

		$normalize = static function (string $text): string {
			$text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

			return mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $text)), 'UTF-8');
		};

		$normalized = array_map($normalize, $texts);
		$scalars = array();
		$magnitudes = array();

		foreach ($texts as $index => $text) {
			$scalars[$index] = $text === '' ? null : self::parseScalar($text, $units);
			$magnitudes[$index] = $scalars[$index] === null ? null : self::magnitude($scalars[$index], $units);
		}

		$bests = array_fill(0, $count, false);
		$states = array_fill(0, $count, 'equal');
		$deltas = array_fill(0, $count, 0.0);

		$family = '';

		foreach ($magnitudes as $magnitude) {
			if ($magnitude !== null) {
				$family = (string)$magnitude['family'];
				break;
			}
		}

		$values = array();

		foreach ($magnitudes as $index => $magnitude) {
			$values[$index] = ($magnitude !== null && (string)$magnitude['family'] === $family) ? (float)$magnitude['value'] : null;
		}

		$comparable = 0;

		foreach ($values as $value) {
			if ($value !== null) {
				$comparable++;
			}
		}

		// A unitless number is a magnitude too: a year of release, "cores: 8",
		// "ports: 3". `magnitude()` reports its family as '' and two unitless
		// values share it, so they belong on the numeric track — the family
		// check below only has to reject *mixed* families, which is already what
		// `$values` does (a cell of another family is set to null). Requiring a
		// non-empty family here sent every unitless row into the string/token
		// branch, and a page showing 2023 | 2023 | 2024 could never name a
		// winner although the product page's buildRow() compared it numerically.
		if ($direction !== 'neutral' && $comparable >= 2) {
			$extremum = null;

			foreach ($values as $value) {
				if ($value === null) {
					continue;
				}

				$extremum = $extremum === null ? $value : ($direction === 'higher' ? max($extremum, $value) : min($extremum, $value));
			}

			foreach ($values as $index => $value) {
				$bests[$index] = $value !== null && abs($value - (float)$extremum) < 1e-9;
			}

			$pivot = $baseline !== null && $baseline >= 0 && $baseline < $count && $values[$baseline] !== null
				? $baseline
				: (int)array_search(true, $bests, true);

			// A fixed baseline wins its own ties (the product page never wants a
			// rival to look better just because it repeats the same number).
			if ($baseline !== null && !empty($bests[$baseline])) {
				foreach ($bests as $index => $best) {
					if ($index !== $baseline && $values[$index] !== null && abs((float)$values[$index] - (float)$values[$baseline]) < 1e-9) {
						$bests[$index] = false;
					}
				}
			}

			$pivot_value = (float)$values[$pivot];

			foreach ($texts as $index => $text) {
				if ($text === '') {
					$states[$index] = 'missing';

					continue;
				}

				if ($values[$index] === null) {
					$states[$index] = $normalized[$index] === $normalized[$pivot] ? 'equal' : 'differs';

					continue;
				}

				$delta = abs($pivot_value) > 1e-9
					? ($direction === 'higher' ? ((float)$values[$index] - $pivot_value) / abs($pivot_value) : ($pivot_value - (float)$values[$index]) / abs($pivot_value))
					: 0.0;

				$deltas[$index] = round((float)$delta, 4);
				$states[$index] = abs((float)$values[$index] - $pivot_value) < 1e-9 ? 'equal' : ($delta > 0 ? 'better' : 'worse');
			}

			// Identical copy across every column carries no winner: no green star
			// on a row where nobody differs.
			if (count(array_unique($normalized)) === 1) {
				$bests = array_fill(0, $count, false);
				$states = array_fill(0, $count, 'equal');
				$deltas = array_fill(0, $count, 0.0);
			}
		} else {
			$tokens = array();
			$non_empty = array();

			foreach ($texts as $index => $text) {
				$tokens[$index] = $text === '' ? array() : self::tokens($text);

				if ($text !== '') {
					$non_empty[] = $index;
				}
			}

			if ($direction !== 'neutral') {
				if (count($non_empty) === 1) {
					$bests[$non_empty[0]] = true;
				} elseif (count($non_empty) > 1) {
					foreach ($non_empty as $index) {
						$dominates = true;
						$strict = false;

						foreach ($non_empty as $other) {
							if ($other === $index) {
								continue;
							}

							if (count(array_intersect($tokens[$index], $tokens[$other])) !== count($tokens[$other])) {
								$dominates = false;
								break;
							}

							if (count($tokens[$index]) > count($tokens[$other])) {
								$strict = true;
							}
						}

						$bests[$index] = $dominates && $strict;
					}
				}
			}

			if ($baseline !== null && !empty($bests[$baseline])) {
				foreach ($bests as $index => $best) {
					if ($index !== $baseline && $normalized[$index] === $normalized[$baseline]) {
						$bests[$index] = false;
					}
				}
			}

			$found_best = array_search(true, $bests, true);
			$pivot = $baseline !== null && $baseline >= 0 && $baseline < $count
				? $baseline
				: ($found_best !== false ? (int)$found_best : ($non_empty[0] ?? 0));

			foreach ($texts as $index => $text) {
				if ($text === '') {
					$states[$index] = 'missing';

					continue;
				}

				if ($normalized[$index] === $normalized[$pivot]) {
					$states[$index] = 'equal';

					continue;
				}

				$states[$index] = 'differs';

				if (count($tokens[$pivot]) > 1 && $tokens[$index]) {
					$shared = count(array_intersect($tokens[$pivot], $tokens[$index]));

					if ($shared === count($tokens[$index]) && $shared < count($tokens[$pivot])) {
						$states[$index] = 'worse';
					} elseif ($shared === count($tokens[$pivot]) && $shared < count($tokens[$index])) {
						$states[$index] = 'better';
					}
				}
			}
		}

		$out = array();

		foreach ($texts as $index => $text) {
			$out[] = array(
				'text'      => $text,
				'best'      => (bool)$bests[$index],
				'state'     => (string)$states[$index],
				'delta'     => (float)$deltas[$index],
				'direction' => $direction,
			);
		}

		return $out;
	}

	/**
	 * True for attribute names that never belong in the table.
	 *
	 * @param string $name
	 * @return bool
	 */
	public static function isSkippedName(string $name): bool {
		$name = mb_strtolower(self::normalizeName($name), 'UTF-8');

		foreach (self::SKIP_NAMES as $skip) {
			if ($name === $skip) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Admin rule for one attribute id, folded onto what this class understands.
	 *
	 * Kept here (instead of importing Dockercart\Catalog\AttributeRules) so the
	 * row engine stays a pure function: callers hand in the already-loaded map.
	 *
	 * @param array $rules
	 * @param int   $attribute_id
	 * @return string auto|higher|lower|neutral|hide
	 */
	private static function ruleFor(array $rules, int $attribute_id): string {
		$rule = $rules[$attribute_id] ?? 'auto';

		if (!is_string($rule)) {
			return 'auto';
		}

		$rule = strtolower(trim($rule));

		return in_array($rule, array('higher', 'lower', 'neutral', 'hide'), true) ? $rule : 'auto';
	}

	/**
	 * Build the comparison payload for one product.
	 *
	 * @param int   $own_id      viewed product
	 * @param array $column_ids  similar product ids, in display order
	 * @param array $attributes  [product_id => [['attribute_id'=>int,'name'=>string,'text'=>string], …]]
	 * @param int   $visible_rows rows shown before "show all"
	 * @param array $rules       [attribute_id => 'auto'|'higher'|'lower'|'neutral'|'hide']
	 *                           — the admin override (Dockercart\Catalog\AttributeRules),
	 *                           keyed by attribute id because that is what a row is
	 *                           identified by in every column
	 * @param UnitCatalog|null $units admin-editable unit catalogue
	 * @return array{columns:array<int,int>,rows:array<int,array<string,mixed>>,visible:int,hidden_count:int,counts:array<string,int>}
	 */
	public static function buildPayload(int $own_id, array $column_ids, array $attributes, int $visible_rows = self::VISIBLE_DEFAULT, array $rules = array(), ?UnitCatalog $units = null): array {
		$empty = array(
			'columns'      => array(),
			'rows'         => array(),
			'visible'      => 0,
			'hidden_count' => 0,
			'counts'       => array('better' => 0, 'equal' => 0, 'worse' => 0, 'differs' => 0),
		);

		$own_map = self::attributeMap($attributes[$own_id] ?? array());

		if (!$own_map || !$column_ids) {
			return $empty;
		}

		$columns = array();

		foreach ($column_ids as $column_id) {
			$column_id = (int)$column_id;

			if ($column_id > 0 && $column_id !== $own_id) {
				$columns[] = $column_id;
			}
		}

		if (!$columns) {
			return $empty;
		}

		$column_maps = array();

		foreach ($columns as $column_id) {
			$column_maps[$column_id] = self::attributeMap($attributes[$column_id] ?? array());
		}

		$rows = array();
		$own_covered = array();

		foreach ($own_map as $attribute_id => $own_attribute) {
			$own_text = trim((string)$own_attribute['text']);
			$rule = self::ruleFor($rules, (int)$attribute_id);

			// `hide` is the admin's way of removing a row entirely (an attribute
			// that is irrelevant to comparison, or one the table gets wrong).
			if ($rule === 'hide') {
				continue;
			}

			if ($own_text === '' || self::isSkippedName((string)$own_attribute['name'])) {
				continue;
			}

			$own_covered[(int)$attribute_id] = true;

			$row = self::buildRow((string)$own_attribute['name'], $own_text, $attribute_id, $column_maps, $columns, $rule, $units);

			if ($row !== null) {
				$rows[] = $row;
			}
		}

		// Attributes a competitor has and the viewed product does not. Building
		// rows from the viewed product's attribute set alone made the most
		// valuable kind of difference invisible: "they have NFC, we don't" never
		// reached the table, although the opposite ("we have it, they don't")
		// was already a win for us. Such a row carries an empty own cell
		// (`missing`) and sorts into the "behind" bucket, so it can never claim
		// a win for the viewed product.
		$extra = array();

		foreach ($columns as $column_id) {
			foreach ($column_maps[$column_id] as $attribute_id => $competitor_attribute) {
				if (isset($own_covered[(int)$attribute_id]) || isset($extra[(int)$attribute_id])) {
					continue;
				}

				if (trim((string)$competitor_attribute['text']) === '' || self::isSkippedName((string)$competitor_attribute['name'])) {
					continue;
				}

				if (self::ruleFor($rules, (int)$attribute_id) === 'hide') {
					continue;
				}

				$extra[(int)$attribute_id] = (string)$competitor_attribute['name'];
			}
		}

		foreach ($extra as $attribute_id => $name) {
			$row = self::buildMissingRow((int)$attribute_id, $name, $column_maps, $columns, self::ruleFor($rules, (int)$attribute_id), $units);

			if ($row !== null) {
				$rows[] = $row;
			}
		}

		if (count($rows) < self::MIN_SPEC_ROWS) {
			return $empty;
		}

		$counts = array('better' => 0, 'equal' => 0, 'worse' => 0, 'differs' => 0);

		foreach ($rows as $row) {
			$counts[$row['state']]++;
		}

		usort($rows, static function ($a, $b) {
			if ($a['bucket'] !== $b['bucket']) {
				return $a['bucket'] <=> $b['bucket'];
			}

			// Inside a bucket: largest absolute delta first (biggest story).
			return abs((float)$b['sort_delta']) <=> abs((float)$a['sort_delta']);
		});

		$visible_rows = max(self::MIN_SPEC_ROWS, $visible_rows);
		$visible = min(count($rows), $visible_rows);

		$out_rows = array();

		foreach ($rows as $row) {
			unset($row['bucket'], $row['sort_delta']);
			$out_rows[] = $row;
		}

		return array(
			'columns'      => $columns,
			// All rows are stored: the template shows the first `visible` ones
			// and reveals the rest behind "show all differences" without a
			// round trip. The ordering already keeps the viewed product's wins
			// on top.
			'rows'         => $out_rows,
			'visible'      => $visible,
			'hidden_count' => count($out_rows) - $visible,
			'counts'       => $counts,
		);
	}

	/**
	 * Grouped (model-shaped) attributes -> flat [attribute_id => ['name','text']]
	 * map. Accepts both a flat list and the `attribute` sub-arrays of
	 * ModelCatalogProduct::getProductAttributesByIds().
	 *
	 * @param array $attributes
	 * @return array<int, array{name:string,text:string}>
	 */
	public static function attributeMap(array $attributes): array {
		$map = array();

		foreach ($attributes as $entry) {
			if (!is_array($entry)) {
				continue;
			}

			if (isset($entry['attribute']) && is_array($entry['attribute'])) {
				foreach ($entry['attribute'] as $attribute) {
					if (is_array($attribute) && isset($attribute['attribute_id'])) {
						$map[(int)$attribute['attribute_id']] = array(
							'name' => (string)($attribute['name'] ?? ''),
							'text' => (string)($attribute['text'] ?? ''),
						);
					}
				}

				continue;
			}

			if (isset($entry['attribute_id'])) {
				$map[(int)$entry['attribute_id']] = array(
					'name' => (string)($entry['name'] ?? ''),
					'text' => (string)($entry['text'] ?? ''),
				);
			}
		}

		return $map;
	}

	/**
	 * Flatten the grouped output of getProductAttributes()/ByIds() into
	 * [product_id => flat attribute list], the shape buildPayload() wants.
	 *
	 * @param array $grouped [product_id => [group, group, …]]
	 * @return array<int, array<int, array{attribute_id:int,name:string,text:string}>>
	 */
	public static function flattenAttributes(array $grouped): array {
		$flat = array();

		foreach ($grouped as $product_id => $groups) {
			$flat[(int)$product_id] = array();

			foreach ((array)$groups as $group) {
				foreach ((array)($group['attribute'] ?? array()) as $attribute) {
					if (!is_array($attribute) || !isset($attribute['attribute_id'])) {
						continue;
					}

					$flat[(int)$product_id][] = array(
						'attribute_id' => (int)$attribute['attribute_id'],
						'name'         => (string)($attribute['name'] ?? ''),
						'text'         => (string)($attribute['text'] ?? ''),
					);
				}
			}
		}

		return $flat;
	}

	/**
	 * True when every column holds the same value.
	 *
	 * @param array<int, string> $texts
	 * @return bool
	 */
	private static function allEqual(array $texts): bool {
		if (count($texts) < 2) {
			return true;
		}

		$first = mb_strtolower(trim($texts[0]), 'UTF-8');

		foreach ($texts as $text) {
			if (mb_strtolower(trim($text), 'UTF-8') !== $first) {
				return false;
			}
		}

		return true;
	}

	/**
	 * A row the viewed product has nothing to say about.
	 *
	 * The viewed product simply does not carry this attribute, a competitor
	 * does. The row must still be honest: the own cell is `missing` (never
	 * `best`, never a delta), the competitors are rated against each other with
	 * the same engine so the row still tells the reader who is ahead, and the
	 * row itself is `worse` when a direction is known (we are missing a value
	 * that makes a product better) or `differs` when it is not — a neutral
	 * attribute ("Processor: A17 Pro") may not claim a winner either way.
	 *
	 * @param int    $attribute_id
	 * @param string $name          label, from the competitor that carries it
	 * @param array  $column_maps   [product_id => attribute map]
	 * @param array  $columns       column product ids
	 * @param string $rule          admin rule for this attribute
	 * @param UnitCatalog|null $units
	 * @return array<string, mixed>|null
	 */
	private static function buildMissingRow(int $attribute_id, string $name, array $column_maps, array $columns, string $rule = 'auto', ?UnitCatalog $units = null) {
		$texts = array();
		$filled = false;

		foreach ($columns as $column_id) {
			$text = isset($column_maps[$column_id][$attribute_id]) ? trim((string)$column_maps[$column_id][$attribute_id]['text']) : '';
			$texts[] = $text;

			if ($text !== '') {
				$filled = true;
			}
		}

		if (!$filled) {
			return null;
		}

		$direction = ($rule === 'higher' || $rule === 'lower' || $rule === 'neutral') ? $rule : self::direction($name);
		$rated = self::rateCells($texts, $name, $direction, null, $units);

		// Our cell has no value and therefore no standing of its own.
		$cells = array(
			array('text' => '', 'best' => false, 'state' => self::STATE_MISSING, 'delta' => 0.0),
		);

		foreach ($rated as $cell) {
			$cells[] = array(
				'text'  => (string)$cell['text'],
				'best'  => (bool)$cell['best'],
				'state' => (string)$cell['text'] === '' ? self::STATE_MISSING : (string)$cell['state'],
				// No own value means no comparable delta: a percentage here would
				// describe a gap that does not exist on our side.
				'delta' => 0.0,
			);
		}

		$row_state = $direction === 'neutral' ? self::STATE_DIFFERS : self::STATE_WORSE;

		return array(
			'attribute_id' => $attribute_id,
			'label'        => $name,
			'cells'        => $cells,
			'state'        => $row_state,
			'delta'        => 0.0,
			'bucket'       => $row_state === self::STATE_WORSE ? self::BUCKET_LOSE : self::BUCKET_DIFFERS,
			'sort_delta'   => 0.0,
		);
	}

	/**
	 * One comparison row, or null when nothing is comparable.
	 *
	 * Comparison is per cell, not per row: a competitor that simply has no value
	 * for this attribute (`missing`) or holds an incomparable one (`differs`, e.g.
	 * "220-240 V" next to "230 V") must not stop the other columns from being
	 * compared numerically. Every cell carries its own `delta` — "how much better
	 * than the viewed product this value is" — so the template renders one badge
	 * per column without re-deriving anything. The row delta is the viewed
	 * product's advantage over the *best* competitor (negative when it is behind).
	 *
	 * @param string $name      attribute name (already trimmed)
	 * @param string $own_text  own value
	 * @param int    $attribute_id
	 * @param array  $column_maps [product_id => attribute map]
	 * @param array  $columns   column product ids
	 * @param string $rule      admin rule for this attribute (auto/higher/lower/neutral)
	 * @return array<string, mixed>|null
	 */
	private static function buildRow(string $name, string $own_text, int $attribute_id, array $column_maps, array $columns, string $rule = 'auto', ?UnitCatalog $units = null) {
		// The admin override beats the name dictionary; `auto` and unknown values
		// keep the heuristic, so an untouched install behaves exactly as before.
		$direction = ($rule === 'higher' || $rule === 'lower' || $rule === 'neutral') ? $rule : self::direction($name);

		$texts = array($own_text);
		$scalars = array(self::parseScalar($own_text, $units));

		foreach ($columns as $column_id) {
			$value = isset($column_maps[$column_id][$attribute_id]) ? trim((string)$column_maps[$column_id][$attribute_id]['text']) : '';
			$texts[] = $value;
			$scalars[] = $value === '' ? null : self::parseScalar($value, $units);
		}

		$count = count($texts);
		$states = array_fill(0, $count, self::STATE_EQUAL);
		$bests = array_fill(0, $count, false);
		$deltas = array_fill(0, $count, 0.0);

		$own_magnitude = $scalars[0] === null ? null : self::magnitude($scalars[0], $units);
		$own_value = $own_magnitude === null ? null : $own_magnitude['value'];

		// Values that can be compared with ours: the same measurement family, so
		// "512 ГБ" and "1 ТБ SSD" are 512 and 1024 of one thing. Everything else
		// stays on the "differs"/"missing" track.
		$comparable = array();

		for ($i = 1; $i < $count; $i++) {
			if ($texts[$i] === '') {
				$states[$i] = self::STATE_MISSING;

				continue;
			}

			// Only rows where *our* value is a magnitude can go numeric; a
			// competitor's incomparable value is decided after the branch (it may
			// still be an identical string or a richer token set).
			if ($own_magnitude === null || $scalars[$i] === null) {
				continue;
			}

			$other = self::magnitude($scalars[$i], $units);

			if ($other['family'] === $own_magnitude['family']) {
				$comparable[$i] = $other['value'];
			}
		}

		if ($direction !== 'neutral' && $own_value !== null && $comparable) {
			// Two extrema, on purpose: the row's best cell is decided over ours
			// *and* the competitors (ties go to the viewed product so the first
			// column never looks beaten by an identical value), while our own
			// delta must express the advantage over the best *rival* — otherwise
			// it collapses to 0 whenever we happen to hold the best value and the
			// row stops sorting as a win.
			$rival_extremum = null;

			foreach ($comparable as $value) {
				if ($rival_extremum === null) {
					$rival_extremum = $value;
				} else {
					$rival_extremum = $direction === 'higher' ? max($rival_extremum, $value) : min($rival_extremum, $value);
				}
			}

			$extremum = $rival_extremum === null
				? $own_value
				: ($direction === 'higher' ? max($own_value, $rival_extremum) : min($own_value, $rival_extremum));

			$bests[0] = abs($own_value - (float)$extremum) < 1e-9;

			foreach ($comparable as $index => $value) {
				$bests[$index] = !$bests[0] && abs($value - (float)$extremum) < 1e-9;

				// Per-cell delta: how much better this column is than ours.
				if (abs($own_value) > 1e-9) {
					$deltas[$index] = $direction === 'higher'
						? ($value - $own_value) / abs($own_value)
						: ($own_value - $value) / abs($own_value);
				}

				if (abs($value - $own_value) < 1e-9) {
					$states[$index] = self::STATE_EQUAL;
				} else {
					$states[$index] = $deltas[$index] > 0 ? self::STATE_BETTER : self::STATE_WORSE;
				}
			}

			// Row delta: our advantage over the best rival.
			if ($rival_extremum !== null && abs((float)$rival_extremum) > 1e-9) {
				$deltas[0] = $direction === 'higher'
					? ($own_value - (float)$rival_extremum) / abs((float)$rival_extremum)
					: ((float)$rival_extremum - $own_value) / abs((float)$rival_extremum);
			}

			// A competitor whose value could not be compared (a range, a word)
			// still gets its own honesty marker instead of silently counting as
			// "equal".
			for ($i = 1; $i < $count; $i++) {
				if ($states[$i] === self::STATE_EQUAL && !isset($comparable[$i]) && $texts[$i] !== '') {
					$states[$i] = mb_strtolower($texts[$i], 'UTF-8') === mb_strtolower($own_text, 'UTF-8')
						? self::STATE_EQUAL
						: self::STATE_DIFFERS;
				}
			}
		} else {
			// Not numerically comparable: identical strings stay equal, a missing
			// value is a win for us, and a list-like value ("5G, Wi-Fi 6E") is
			// compared as a token set, so "more features" is still visible.
			$own_tokens = self::tokens($own_text);

			for ($i = 1; $i < $count; $i++) {
				if ($states[$i] !== self::STATE_EQUAL) {
					continue;
				}

				if (mb_strtolower($texts[$i], 'UTF-8') === mb_strtolower($own_text, 'UTF-8')) {
					continue;
				}

				$states[$i] = self::STATE_DIFFERS;

				if (count($own_tokens) > 1) {
					$other_tokens = self::tokens($texts[$i]);
					$shared = count(array_intersect($own_tokens, $other_tokens));

					// The cell state describes *that* column: fewer features than
					// ours is worse for it, more features is better.
					if ($shared === count($other_tokens) && $shared < count($own_tokens)) {
						$states[$i] = self::STATE_WORSE;
					} elseif ($shared === count($own_tokens) && $shared < count($other_tokens)) {
						$states[$i] = self::STATE_BETTER;
					}
				}
			}
		}

		// Aggregate from the competitors' cells: a competitor that beats us is a
		// loss, one that we beat (or that has no value at all) is a win.
		$others_states = array_slice($states, 1);

		$has_loss = in_array(self::STATE_BETTER, $others_states, true);
		$has_win = in_array(self::STATE_WORSE, $others_states, true) || in_array(self::STATE_MISSING, $others_states, true);

		if ($has_loss) {
			$row_state = self::STATE_WORSE;
		} elseif ($has_win) {
			$row_state = self::STATE_BETTER;
		} elseif (in_array(self::STATE_DIFFERS, $others_states, true)) {
			$row_state = self::STATE_DIFFERS;
		} else {
			$row_state = self::STATE_EQUAL;
		}

		// The viewed product's own cell mirrors the aggregate state. When it wins
		// a row that has no numeric competitor at all, it holds the only value.
		$states[0] = $row_state;

		if ($row_state === self::STATE_BETTER && !in_array(self::STATE_BETTER, $others_states, true)) {
			$bests[0] = true;

			foreach ($others_states as $index => $state) {
				$bests[$index + 1] = false;
			}
		}

		$cells = array();

		for ($i = 0; $i < $count; $i++) {
			$cells[] = array(
				'text'  => $texts[$i],
				'best'  => $bests[$i],
				'state' => $states[$i],
				'delta' => round($deltas[$i], 4),
			);
		}

		$bucket = self::BUCKET_EQUAL;

		if ($row_state === self::STATE_BETTER) {
			$bucket = self::BUCKET_WIN;
		} elseif ($row_state === self::STATE_DIFFERS) {
			$bucket = self::BUCKET_DIFFERS;
		} elseif ($row_state === self::STATE_WORSE) {
			$bucket = self::BUCKET_LOSE;
		} elseif (self::allEqual($texts)) {
			// "IP68 | IP68 | IP68" carries no information: keep it out of the
			// visible rows as long as there is anything else to show.
			$bucket = self::BUCKET_SAME;
		}

		return array(
			'attribute_id' => $attribute_id,
			'label'        => $name,
			'cells'        => $cells,
			'state'        => $row_state,
			'delta'        => $deltas[0],
			'bucket'       => $bucket,
			'sort_delta'   => $deltas[0],
		);
	}
}

