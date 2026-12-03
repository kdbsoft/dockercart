<?php
/**
 * CSV round trip for the comparison panel: attribute rules and the unit catalogue.
 *
 * The module page edits both tables row by row, which is fine for a dozen units
 * and hopeless for the 300+ attributes of a real catalogue: the owner already
 * keeps "which characteristics matter and which way" in a spreadsheet. This class
 * is the whole format — export text, header aliases and row parsing — so the
 * controller only moves rows between the DB and a file, and the format is
 * testable without a database, a browser or a session.
 *
 * Two files, two contracts:
 *
 *   attributes  attribute_id, attribute, group, direction
 *               `attribute_id` + `direction` are read back, `attribute`/`group`
 *               are context for the human editing the file. Nothing here creates
 *               an attribute: attributes belong to the catalogue, this file only
 *               carries their comparison rule.
 *
 *   units       unit_code, family_code, factor, synonyms, status, sort_order
 *               `unit_code` is the key (it is UNIQUE in the table), so an import
 *               updates an existing unit and creates a missing one — the same
 *               upsert the factory presets use.
 *
 * Parsing never guesses: a row is either understood or reported with an error
 * code and the offending cell, and the controller applies nothing until every
 * row of the file is valid (the "all or nothing" rule the stock import uses).
 * Messages stay out of this class — it returns codes, the controller translates
 * them, so a pure test can assert the contract instead of an English sentence.
 *
 * @package    DockerCart
 * @subpackage Library
 */

declare(strict_types=1);

namespace Dockercart\Catalog;

final class CompareCsv {
	/** Column order of the exported attribute-rules file. */
	public const RULE_HEADER = array('attribute_id', 'attribute', 'group', 'direction');

	/** Column order of the exported unit-catalogue file. */
	public const UNIT_HEADER = array('unit_code', 'family_code', 'factor', 'synonyms', 'status', 'sort_order');

	/** Columns an attribute-rules file must carry to be importable. */
	public const RULE_REQUIRED = array('attribute_id', 'direction');

	/** Columns a unit file must carry; `status`/`sort_order` fall back to 1/0. */
	public const UNIT_REQUIRED = array('unit_code', 'family_code', 'factor');

	/** Upload ceiling in bytes — both files are kilobytes, never megabytes. */
	public const MAX_BYTES = 4194304;

	/** Row ceiling, so a mis-picked file cannot loop for minutes. */
	public const MAX_ROWS = 20000;

	/**
	 * Accepted header spellings, normalised by `headerMap()`.
	 *
	 * The exported names are the contract; the aliases exist because the file is
	 * edited in a spreadsheet by a person: `id`, `code`, a translated header or
	 * `attribute id` (a space instead of the underscore) all mean the same
	 * column. Deliberately *not* aliased: `attribute` is the human-readable name
	 * column and must never be read as `attribute_id`.
	 *
	 * @var array<string,array<int,string>>
	 */
	private const HEADER_ALIASES = array(
		'attribute_id' => array('attribute_id', 'attributeid', 'attr_id', 'id', 'атрибут_id', 'id_атрибута'),
		'direction'    => array('direction', 'rule', 'compare_direction', 'in_comparison', 'напрямок', 'направление', 'правило'),
		'unit_code'    => array('unit_code', 'unitcode', 'unit', 'code', 'одиниця', 'единица', 'код'),
		'family_code'  => array('family_code', 'familycode', 'family', 'сімейство', 'семейство', 'група', 'группа'),
		'factor'       => array('factor', 'коефіцієнт', 'коэффициент', 'множитель'),
		'synonyms'     => array('synonyms', 'synonym', 'синоніми', 'синонимы'),
		'status'       => array('status', 'active', 'статус', 'активна', 'активен'),
		'sort_order'   => array('sort_order', 'sortorder', 'order', 'sort', 'порядок'),
	);

	/**
	 * Exported attribute-rules file (UTF-8 with BOM so Excel opens it correctly).
	 *
	 * @param array<int,array<string,mixed>> $rows AttributeRules::rows() output
	 * @return string
	 */
	public static function rulesCsv(array $rows): string {
		$out = array(self::RULE_HEADER);

		foreach ($rows as $row) {
			$out[] = array(
				(int)($row['attribute_id'] ?? 0),
				(string)($row['name'] ?? ''),
				(string)($row['group'] ?? ''),
				AttributeRules::normalize($row['direction'] ?? ''),
			);
		}

		return self::encode($out);
	}

	/**
	 * Exported unit-catalogue file.
	 *
	 * `synonyms` is a comma-separated list (the same separator the panel field
	 * uses, and it survives the CSV quoting); `factor` keeps up to 8 decimals
	 * without trailing zeros, because `1024.00000000` is noise in a spreadsheet.
	 *
	 * @param array<int,array<string,mixed>> $rows ModelExtensionModuleDockercartCompare::getUnits() output
	 * @return string
	 */
	public static function unitsCsv(array $rows): string {
		$out = array(self::UNIT_HEADER);

		foreach ($rows as $row) {
			$out[] = array(
				(string)($row['unit_code'] ?? ''),
				(string)($row['family_code'] ?? ''),
				self::formatFactor((float)($row['factor'] ?? 0)),
				implode(', ', array_map('strval', (array)($row['synonyms'] ?? array()))),
				empty($row['status']) ? 0 : 1,
				(int)($row['sort_order'] ?? 0),
			);
		}

		return self::encode($out);
	}

	/**
	 * Header cells => column index. The first occurrence wins, so a duplicated
	 * column cannot silently shadow the one the file starts with.
	 *
	 * @param array<int,string> $cells first CSV line
	 * @return array<string,int>
	 */
	public static function headerMap(array $cells): array {
		$map = array();

		foreach (array_values($cells) as $index => $cell) {
			$name = self::normalizeHeader((string)$cell);

			if ($name === '' || isset($map[$name])) {
				continue;
			}

			$map[$name] = $index;
		}

		return $map;
	}

	/**
	 * True when the header carries every column the file needs.
	 *
	 * @param array<string,int> $header
	 * @param array<int,string> $required
	 * @return bool
	 */
	public static function hasColumns(array $header, array $required): bool {
		foreach ($required as $column) {
			if (!isset($header[$column])) {
				return false;
			}
		}

		return true;
	}

	/**
	 * A line with no content at all (a trailing newline, a blank separator row).
	 *
	 * @param array<int,string> $cells
	 * @return bool
	 */
	public static function isBlank(array $cells): bool {
		return trim(implode('', array_map('strval', $cells))) === '';
	}

	/**
	 * Parse one attribute-rules row.
	 *
	 * Error codes: `missing_id` (no/!numeric id), `missing_direction` (empty
	 * cell), `bad_direction` (not a rule). Existence of the attribute is checked
	 * by the controller, which owns the database.
	 *
	 * @param array<string,int> $header
	 * @param array<int,string> $cells
	 * @return array{attribute_id:int,direction:string,error:string|null,value:string}
	 */
	public static function ruleRow(array $header, array $cells): array {
		$raw_id = self::cell($header, $cells, 'attribute_id');

		if ($raw_id === '' || !preg_match('/^\d+$/', $raw_id) || (int)$raw_id <= 0) {
			return array('attribute_id' => 0, 'direction' => '', 'error' => 'missing_id', 'value' => $raw_id);
		}

		$raw_direction = self::cell($header, $cells, 'direction');
		$direction = AttributeRules::parse($raw_direction);

		if ($direction === null) {
			return array(
				'attribute_id' => (int)$raw_id,
				'direction'    => '',
				'error'        => $raw_direction === '' ? 'missing_direction' : 'bad_direction',
				'value'        => $raw_direction,
			);
		}

		return array('attribute_id' => (int)$raw_id, 'direction' => $direction, 'error' => null, 'value' => '');
	}

	/**
	 * Parse one unit-catalogue row.
	 *
	 * Error codes: `missing_code`, `missing_family`, `bad_factor` (not a positive
	 * number; a comma decimal separator is accepted), `bad_status` (not a
	 * recognisable on/off word). A missing `status` column means "active", a
	 * missing `sort_order` column means 0, so a hand-written three-column file
	 * still imports.
	 *
	 * @param array<string,int> $header
	 * @param array<int,string> $cells
	 * @return array{unit_code:string,family_code:string,factor:float,synonyms:array<int,string>,status:int,sort_order:int,error:string|null,value:string}
	 */
	public static function unitRow(array $header, array $cells): array {
		$row = array(
			'unit_code'   => UnitCatalog::cleanCode(self::cell($header, $cells, 'unit_code')),
			'family_code' => UnitCatalog::cleanCode(self::cell($header, $cells, 'family_code')),
			'factor'      => 0.0,
			'synonyms'    => self::synonyms(self::cell($header, $cells, 'synonyms')),
			'status'      => 1,
			'sort_order'  => 0,
			'error'       => null,
			'value'       => '',
		);

		if ($row['unit_code'] === '') {
			$row['error'] = 'missing_code';
			$row['value'] = self::cell($header, $cells, 'unit_code');

			return $row;
		}

		if ($row['family_code'] === '') {
			$row['error'] = 'missing_family';
			$row['value'] = self::cell($header, $cells, 'family_code');

			return $row;
		}

		$raw_factor = self::cell($header, $cells, 'factor');
		$factor = self::number($raw_factor);

		if ($factor <= 0) {
			$row['error'] = 'bad_factor';
			$row['value'] = $raw_factor;

			return $row;
		}

		$row['factor'] = $factor;

		$raw_status = self::cell($header, $cells, 'status');
		$status = self::toggle($raw_status);

		if ($status === null) {
			$row['error'] = 'bad_status';
			$row['value'] = $raw_status;

			return $row;
		}

		$row['status'] = $status;
		$row['sort_order'] = (int)self::number(self::cell($header, $cells, 'sort_order'));

		return $row;
	}

	/**
	 * One cell of the row, trimmed. A column the file does not carry reads as ''.
	 *
	 * @param array<string,int> $header
	 * @param array<int,string> $cells
	 * @param string            $column
	 * @return string
	 */
	public static function cell(array $header, array $cells, string $column): string {
		$index = $header[$column] ?? null;

		if ($index === null || !array_key_exists($index, $cells)) {
			return '';
		}

		return trim((string)$cells[$index]);
	}

	/**
	 * Synonym list from one cell. The panel writes comma-separated lists, but a
	 * hand-edited file may use `;` or `|`; all three are accepted, the result is
	 * de-duplicated and capped like the form (30 spellings).
	 *
	 * @param string $raw
	 * @return array<int,string>
	 */
	public static function synonyms(string $raw): array {
		$synonyms = array();

		foreach ((array)preg_split('/[,;|]+/u', $raw) as $synonym) {
			$synonym = trim((string)$synonym);

			if ($synonym !== '' && count($synonyms) < 30) {
				$synonyms[] = $synonym;
			}
		}

		return array_values(array_unique($synonyms));
	}

	/**
	 * Number from a spreadsheet cell: `1 024`, `0,5` and `1,024.5` are all
	 * accepted, an unreadable cell is 0 (which fails the `factor > 0` check).
	 *
	 * @param string $raw
	 * @return float
	 */
	public static function number(string $raw): float {
		$raw = str_replace(array("\xC2\xA0", ' '), '', trim($raw));

		// A thousands separator only appears in a grouped number; a lone comma is
		// a decimal separator ("0,5"), which `(float)` would read as 0.
		if (strpos($raw, ',') !== false && strpos($raw, '.') !== false) {
			$raw = str_replace(',', '', $raw);
		} else {
			$raw = str_replace(',', '.', $raw);
		}

		return is_numeric($raw) ? (float)$raw : 0.0;
	}

	/**
	 * On/off cell. An empty cell means "yes" (a file that does not mention the
	 * column must not switch units off), an unrecognised word returns null so the
	 * row is reported instead of guessed.
	 *
	 * @param string $raw
	 * @return int|null
	 */
	public static function toggle(string $raw): ?int {
		$raw = strtolower(trim($raw));

		if ($raw === '') {
			return 1;
		}

		$on = array('1', 'yes', 'y', 'true', 'on', 'active', 'так', 'да');
		$off = array('0', 'no', 'n', 'false', 'off', 'inactive', 'ні', 'нет');

		if (in_array($raw, $on, true)) {
			return 1;
		}

		if (in_array($raw, $off, true)) {
			return 0;
		}

		return null;
	}

	/**
	 * Factor for the export: fixed point, no trailing zeros, no exponent.
	 *
	 * @param float $factor
	 * @return string
	 */
	public static function formatFactor(float $factor): string {
		$text = rtrim(rtrim(number_format($factor, 8, '.', ''), '0'), '.');

		return $text === '' ? '0' : $text;
	}

	/**
	 * Header cell => canonical column name. A BOM from Excel sits in the first
	 * cell only; spaces and hyphens are folded onto the underscore so
	 * `attribute id` reads as `attribute_id`.
	 *
	 * @param string $cell
	 * @return string
	 */
	public static function normalizeHeader(string $cell): string {
		$cell = str_replace("\xEF\xBB\xBF", '', $cell);
		$cell = mb_strtolower(trim($cell), 'UTF-8');
		$cell = (string)preg_replace('/[\s\-]+/u', '_', $cell);
		$cell = trim($cell, '_');

		foreach (self::HEADER_ALIASES as $column => $aliases) {
			if (in_array($cell, $aliases, true)) {
				return $column;
			}
		}

		return $cell;
	}

	/**
	 * Rows => CSV text with a UTF-8 BOM (without it Excel mangles Cyrillic).
	 *
	 * @param array<int,array<int,mixed>> $rows
	 * @return string
	 */
	private static function encode(array $rows): string {
		$handle = fopen('php://temp', 'r+');

		if ($handle === false) {
			return '';
		}

		fputs($handle, "\xEF\xBB\xBF");

		foreach ($rows as $cells) {
			// Escape '' = no proprietary backslash escaping, RFC 4180 quoting only.
			fputcsv($handle, array_map(static function ($cell): string {
				return (string)$cell;
			}, $cells), ',', '"', '');
		}

		rewind($handle);
		$csv = (string)stream_get_contents($handle);
		fclose($handle);

		return $csv;
	}
}
