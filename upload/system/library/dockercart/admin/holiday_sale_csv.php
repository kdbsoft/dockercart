<?php
/**
 * CSV round trip for a holiday-sale campaign's manual product list.
 *
 * One format for three jobs — the downloadable template, the export of a
 * saved campaign's list and the import back into the campaign form.
 * Products are identified **by SKU only** (no internal ids in the file):
 *
 *   sku, name, variant_sku, variant_label, mode
 *
 * `sku` is the product article; `variant_sku` (optional) is the article
 * of one variant of a configurable product — empty means the whole
 * product. Either column alone can identify the row: a variant sku
 * resolves to its owning product. The controller resolves both against
 * the database and checks uniqueness, so this class stays pure like
 * `CompareCsv`. `name` and `variant_label` are context for the human
 * editing the file and are never read back. `mode` is `include`
 * (default) or `exclude`.
 *
 * Parsing never guesses: a row is either understood or reported with an
 * error code and the offending cell, and the controller applies nothing
 * until every row is valid (the all-or-nothing rule the compare/stock
 * imports use). The download itself goes through `Dockercart\Admin\Csv`
 * (formula-leading cells are apostrophe-prefixed) with a UTF-8 BOM so
 * Excel opens Cyrillic names correctly.
 *
 * @package    DockerCart
 * @subpackage Admin
 */

declare(strict_types=1);

namespace Dockercart\Admin;

final class HolidaySaleCsv {
	/** Column order of the template/export file. */
	public const HEADER = array('sku', 'name', 'variant_sku', 'variant_label', 'mode');

	/** Upload ceiling — a product list is kilobytes, never megabytes. */
	public const MAX_BYTES = 4194304;

	/** Row ceiling, so a mis-picked file cannot loop for minutes. */
	public const MAX_ROWS = 5000;

	public const MODE_INCLUDE = 1;
	public const MODE_EXCLUDE = 0;

	/**
	 * Accepted header spellings, normalised by `headerMap()`. The exported
	 * names are the contract; the aliases exist because the file is edited
	 * in a spreadsheet by a person.
	 *
	 * @var array<string,array<int,string>>
	 */
	private const HEADER_ALIASES = array(
		'sku'           => array('sku', 'артикул', 'код_товара', 'код'),
		'name'          => array('name', 'название', 'назва', 'товар_name'),
		'variant_sku'   => array('variant_sku', 'variantsku', 'sku_варианта', 'артикул_варианта', 'артикул_варіанта', 'variant_код'),
		'variant_label' => array('variant_label', 'вариант', 'варіант'),
		'mode'          => array('mode', 'type', 'режим', 'действие', 'дія', 'тип'),
	);

	/**
	 * The fill-in template: header plus two example rows (an include of a
	 * whole product and an exclude of one variant). The example SKUs are
	 * deliberately not real products — importing the template unchanged
	 * fails validation instead of silently pricing the wrong goods.
	 */
	public static function templateCsv(): string {
		return self::encode(array(
			self::HEADER,
			array('SKU-EXAMPLE', 'Example product name', '', '', 'include'),
			array('SKU-EXAMPLE', 'Example product name', 'SKU-EXAMPLE-VARIANT', 'Size / Colour', 'exclude'),
		));
	}

	/**
	 * A saved campaign's manual list in the same format (round trip).
	 *
	 * @param array<int,array<string,mixed>> $rows sku, name, variant_sku, variant_label, mode
	 */
	public static function productsCsv(array $rows): string {
		$out = array(self::HEADER);

		foreach ($rows as $row) {
			$out[] = array(
				(string)($row['sku'] ?? ''),
				(string)($row['name'] ?? ''),
				(string)($row['variant_sku'] ?? ''),
				(string)($row['variant_label'] ?? ''),
				(int)($row['mode'] ?? self::MODE_INCLUDE) === self::MODE_EXCLUDE ? 'exclude' : 'include',
			);
		}

		return self::encode($out);
	}

	/**
	 * Header cells => column index. First occurrence wins.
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
	 * A file is importable when it carries at least one article column.
	 *
	 * @param array<string,int> $header
	 */
	public static function hasSkuColumn(array $header): bool {
		return isset($header['sku']) || isset($header['variant_sku']);
	}

	/**
	 * @param array<int,string> $cells
	 */
	public static function isBlank(array $cells): bool {
		return trim(implode('', array_map('strval', $cells))) === '';
	}

	/**
	 * Parse one data row.
	 *
	 * Error codes: `missing_sku` (neither product nor variant article is
	 * filled), `bad_mode` (not a recognisable include/exclude word).
	 * Resolving the articles to products/variants (existence, uniqueness)
	 * is the controller's job.
	 *
	 * @param array<string,int> $header
	 * @param array<int,string> $cells
	 * @return array{sku:string,variant_sku:string,mode:int,error:string|null,value:string}
	 */
	public static function productRow(array $header, array $cells): array {
		$row = array(
			'sku'         => self::cell($header, $cells, 'sku'),
			'variant_sku' => self::cell($header, $cells, 'variant_sku'),
			'mode'        => self::MODE_INCLUDE,
			'error'       => null,
			'value'       => '',
		);

		if ($row['sku'] === '' && $row['variant_sku'] === '') {
			$row['error'] = 'missing_sku';

			return $row;
		}

		$raw_mode = self::cell($header, $cells, 'mode');
		$mode = self::modeWord($raw_mode);

		if ($mode === null) {
			$row['error'] = 'bad_mode';
			$row['value'] = $raw_mode;

			return $row;
		}

		$row['mode'] = $mode;

		return $row;
	}

	/**
	 * Include/exclude cell. Empty means include (the template default); an
	 * unrecognised word returns null so the row is reported, not guessed.
	 */
	public static function modeWord(string $raw): ?int {
		$raw = mb_strtolower(trim($raw), 'UTF-8');

		if ($raw === '') {
			return self::MODE_INCLUDE;
		}

		$include = array('1', 'include', 'incl', 'yes', 'y', 'on', 'включить', 'включити', 'добавить', 'додати');
		$exclude = array('0', 'exclude', 'excl', 'no', 'n', 'off', 'исключить', 'виключити', 'убрать', 'прибрати');

		if (in_array($raw, $include, true)) {
			return self::MODE_INCLUDE;
		}

		if (in_array($raw, $exclude, true)) {
			return self::MODE_EXCLUDE;
		}

		return null;
	}

	/**
	 * One cell of the row, trimmed. A column the file does not carry reads as ''.
	 *
	 * @param array<string,int> $header
	 * @param array<int,string> $cells
	 */
	public static function cell(array $header, array $cells, string $column): string {
		$index = $header[$column] ?? null;

		if ($index === null || !array_key_exists($index, $cells)) {
			return '';
		}

		return trim((string)$cells[$index]);
	}

	/**
	 * Header cell => canonical column name (BOM stripped, spaces/hyphens
	 * folded onto the underscore like `CompareCsv::normalizeHeader()`).
	 */
	public static function normalizeHeader(string $cell): string {
		$cell = str_replace("\xEF\xBB\xBF", '', $cell);
		// A BOM before the opening quote stops fgetcsv from recognising the
		// enclosure, so the first header cell arrives as `"sku"` (quotes
		// included) — strip them before alias matching.
		$cell = trim(trim($cell), '"');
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
	 * Rows => CSV text (BOM + RFC 4180 lines through `Dockercart\Admin\Csv`,
	 * so formula-leading names are neutralised like every other export).
	 *
	 * @param array<int,array<int,mixed>> $rows
	 */
	private static function encode(array $rows): string {
		$out = "\xEF\xBB\xBF";

		foreach ($rows as $cells) {
			$out .= Csv::line($cells);
		}

		return $out;
	}
}
