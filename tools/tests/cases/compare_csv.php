<?php
/**
 * CSV round trip for the comparison panel (Dockercart\Catalog\CompareCsv).
 *
 * Two tables are editable in bulk from Extensions → Modules → *Compare with
 * similar products*: the per-attribute rules (`oc_attribute.compare_direction`)
 * and the unit catalogue (`oc_dockercart_compare_unit`). Both use the same
 * contract — export a file that already carries every row, edit it in a
 * spreadsheet, import it back — so the format is tested here as a pure value:
 * no database, no upload, no session.
 *
 * The tests pin the three things that would silently corrupt data:
 *   * a strict rule parser (`higerr` must not become `auto` and un-hide a row),
 *   * `unit_code` as the import key (update existing, create missing),
 *   * all-or-nothing application (an error anywhere saves nothing).
 *
 * The anchors at the bottom guard the wiring: controller actions with their
 * permission checks, the model method the import goes through, the panel
 * controls and the locale keys.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Catalog\AttributeRules;
use Dockercart\Catalog\CompareCsv;

/**
 * Parse CSV text the way the controller does: header map + per-row parser.
 *
 * @param string $csv
 * @return array{header:array<string,int>,rows:array<int,array<int,string>>}
 */
$read_csv = static function (string $csv): array {
	$handle = fopen('php://temp', 'r+');

	fwrite($handle, $csv);
	rewind($handle);

	$header = null;
	$rows = array();

	while (($cells = fgetcsv($handle, 0, ',', '"', '')) !== false) {
		if ($header === null) {
			$header = CompareCsv::headerMap($cells);

			continue;
		}

		if (!CompareCsv::isBlank($cells)) {
			$rows[] = $cells;
		}
	}

	fclose($handle);

	return array('header' => (array)$header, 'rows' => $rows);
};

return array(
	'a rule is parsed strictly, normalisation keeps the auto fallback' => static function (): void {
		foreach (array('auto', 'higher', 'lower', 'neutral', 'hide') as $value) {
			Assert::same($value, AttributeRules::parse($value), $value . ' parses to itself');
		}

		Assert::same('higher', AttributeRules::parse(' BIGGER '), 'aliases still parse');
		Assert::same('auto', AttributeRules::parse('default'), 'default is an alias of auto');

		// The whole reason parse() exists next to normalize(): a typo must not
		// silently become `auto` in an import (that would un-hide a hidden row).
		Assert::same(null, AttributeRules::parse('higerr'), 'a typo is not a rule');
		Assert::same(null, AttributeRules::parse(''), 'an empty cell is not a rule');
		Assert::same(null, AttributeRules::parse(null), 'null is not a rule');
		Assert::same(null, AttributeRules::parse(array('higher')), 'an array is not a rule');

		Assert::same('auto', AttributeRules::normalize('higerr'), 'the form still falls back to auto');
	},

	'the rules export carries every column the importer reads' => static function () use ($read_csv): void {
		$csv = CompareCsv::rulesCsv(array(
			array('attribute_id' => 12, 'name' => 'Місткість, ГБ', 'group' => 'Пам\'ять', 'direction' => 'higher'),
			array('attribute_id' => 13, 'name' => 'Вага', 'group' => '', 'direction' => 'auto'),
			array('attribute_id' => 14, 'name' => 'Екран "Pro"', 'group' => 'Корпус', 'direction' => 'hide'),
		));

		Assert::true(str_starts_with($csv, "\xEF\xBB\xBF"), 'UTF-8 BOM for Excel');
		Assert::contains('attribute_id,attribute,group,direction', $csv, 'header is the documented contract');
		Assert::contains('"Місткість, ГБ"', $csv, 'a comma inside a cell is quoted, not split');
		Assert::contains('"Екран ""Pro"""', $csv, 'quotes are doubled per RFC 4180');

		$parsed = $read_csv($csv);

		Assert::count(3, $parsed['rows'], 'every attribute is exported');
		Assert::same(12, CompareCsv::ruleRow($parsed['header'], $parsed['rows'][0])['attribute_id'], 'id survives the round trip');
		Assert::same('higher', CompareCsv::ruleRow($parsed['header'], $parsed['rows'][0])['direction'], 'rule survives the round trip');
		Assert::same('auto', CompareCsv::ruleRow($parsed['header'], $parsed['rows'][1])['direction'], 'auto is written, not omitted');
	},

	'a rule row is understood or reported, never guessed' => static function (): void {
		$header = CompareCsv::headerMap(array('attribute_id', 'attribute', 'group', 'direction'));

		$row = CompareCsv::ruleRow($header, array('12', 'Вага', 'Корпус', ' lower '));

		Assert::same(12, $row['attribute_id'], 'id is read');
		Assert::same('lower', $row['direction'], 'value is trimmed and normalised');
		Assert::same(null, $row['error'], 'a valid row has no error');

		$bad = CompareCsv::ruleRow($header, array('12', 'Вага', 'Корпус', 'higerr'));

		Assert::same('bad_direction', $bad['error'], 'a typo is an error, not auto');
		Assert::same('higerr', $bad['value'], 'the offending cell is reported back');

		Assert::same('missing_direction', CompareCsv::ruleRow($header, array('12', 'Вага', '', ''))['error'], 'an empty rule is an error');
		Assert::same('missing_id', CompareCsv::ruleRow($header, array('', 'Вага', '', 'higher'))['error'], 'a missing id is an error');
		Assert::same('missing_id', CompareCsv::ruleRow($header, array('abc', 'Вага', '', 'higher'))['error'], 'a non-numeric id is an error');
		Assert::same('missing_id', CompareCsv::ruleRow($header, array('-3', 'Вага', '', 'higher'))['error'], 'a negative id is an error');

		// The human-readable name column must never be read as the id.
		$name_only = CompareCsv::headerMap(array('attribute', 'direction'));

		Assert::false(CompareCsv::hasColumns($name_only, CompareCsv::RULE_REQUIRED), 'a file without attribute_id is rejected');
		Assert::same('missing_id', CompareCsv::ruleRow($name_only, array('12', 'higher'))['error'], 'name is not an id');
	},

	'headers are matched case-insensitively and with spreadsheet aliases' => static function (): void {
		$header = CompareCsv::headerMap(array("\xEF\xBB\xBFAttribute ID", 'Attribute', 'Group', 'Rule'));

		Assert::same(0, $header['attribute_id'], 'BOM + space + case are folded');
		Assert::same(1, $header['attribute'], 'the name column keeps its own name');
		Assert::same(3, $header['direction'], 'rule is an alias of direction');

		$localized = CompareCsv::headerMap(array('Код', 'Сімейство', 'Коефіцієнт', 'Синоніми', 'Статус', 'Порядок'));

		Assert::same(0, $localized['unit_code'], 'translated unit header');
		Assert::same(1, $localized['family_code'], 'translated family header');
		Assert::same(2, $localized['factor'], 'translated factor header');
		Assert::same(3, $localized['synonyms'], 'translated synonyms header');
		Assert::same(4, $localized['status'], 'translated status header');
		Assert::same(5, $localized['sort_order'], 'translated order header');

		$duplicated = CompareCsv::headerMap(array('direction', 'direction'));

		Assert::same(0, $duplicated['direction'], 'the first column wins');
		Assert::same(1, count($duplicated), 'a duplicated column is not counted twice');
	},

	'the units export round-trips through the importer' => static function () use ($read_csv): void {
		$csv = CompareCsv::unitsCsv(array(
			array('unit_code' => 'gb', 'family_code' => 'bytes', 'factor' => 1024.0, 'synonyms' => array('гб', 'gb'), 'status' => true, 'sort_order' => 2),
			array('unit_code' => 'kb', 'family_code' => 'bytes', 'factor' => 0.0009765625, 'synonyms' => array('кб'), 'status' => false, 'sort_order' => 3),
		));

		Assert::contains('unit_code,family_code,factor,synonyms,status,sort_order', $csv, 'header is the documented contract');
		Assert::contains('gb,bytes,1024,"гб, gb",1,2', $csv, 'no trailing zeros, synonyms comma-separated');
		Assert::contains('kb,bytes,0.00097656,кб,0,3', $csv, 'a disabled unit stays disabled');

		$parsed = $read_csv($csv);
		$gb = CompareCsv::unitRow($parsed['header'], $parsed['rows'][0]);
		$kb = CompareCsv::unitRow($parsed['header'], $parsed['rows'][1]);

		Assert::same(null, $gb['error'], 'exported row parses');
		Assert::same('gb', $gb['unit_code'], 'code round-trips');
		Assert::same('bytes', $gb['family_code'], 'family round-trips');
		Assert::same(1024.0, $gb['factor'], 'factor round-trips');
		Assert::same(array('гб', 'gb'), $gb['synonyms'], 'synonyms round-trip');
		Assert::same(1, $gb['status'], 'active round-trips');
		Assert::same(2, $gb['sort_order'], 'order round-trips');
		Assert::same(0, $kb['status'], 'a switched-off unit is not switched on by the import');
	},

	'a unit row accepts what a spreadsheet writes' => static function (): void {
		$header = CompareCsv::headerMap(array('unit_code', 'family_code', 'factor', 'synonyms', 'status', 'sort_order'));

		$row = CompareCsv::unitRow($header, array(' GB ', 'Bytes', '1 024', 'гб; GB, гигабайт', 'yes', '4'));

		Assert::same('gb', $row['unit_code'], 'code is lower-cased and cleaned');
		Assert::same('bytes', $row['family_code'], 'family is cleaned too');
		Assert::same(1024.0, $row['factor'], 'a grouped number is read');
		Assert::same(array('гб', 'GB', 'гигабайт'), $row['synonyms'], 'comma, semicolon and pipe all separate');
		Assert::same(1, $row['status'], 'yes means active');
		Assert::same(4, $row['sort_order'], 'order is an int');

		Assert::same(0.5, CompareCsv::unitRow($header, array('ml', 'volume', '0,5', 'мл', '1', ''))['factor'], 'a comma decimal separator is read');
		Assert::same(0, CompareCsv::unitRow($header, array('ml', 'volume', '1', 'мл', 'off', ''))['status'], 'off means disabled');

		// A three-column hand-written file must still import: no status column
		// means "active", no sort column means 0.
		$short = CompareCsv::unitRow(CompareCsv::headerMap(array('code', 'family', 'factor')), array('ml', 'volume', '1'));

		Assert::same(null, $short['error'], 'the optional columns may be absent');
		Assert::same(1, $short['status'], 'a missing status column means active');
		Assert::same(0, $short['sort_order'], 'a missing order column means 0');
	},

	'an unusable unit row is reported with its reason' => static function (): void {
		$header = CompareCsv::headerMap(array('unit_code', 'family_code', 'factor', 'synonyms', 'status', 'sort_order'));

		$cases = array(
			array('', 'bytes', '1', '', '1', 'missing_code'),
			array('gb', '', '1', '', '1', 'missing_family'),
			array('gb', 'bytes', '0', '', '1', 'bad_factor'),
			array('gb', 'bytes', 'abc', '', '1', 'bad_factor'),
			array('gb', 'bytes', '', '', '1', 'bad_factor'),
			array('gb', 'bytes', '1', '', 'maybe', 'bad_status'),
		);

		foreach ($cases as $case) {
			$expected = array_pop($case);
			$row = CompareCsv::unitRow($header, $case);

			Assert::same($expected, $row['error'], $expected . ' is detected');
		}

		Assert::same('abc', CompareCsv::unitRow($header, array('gb', 'bytes', 'abc', '', '1', ''))['value'], 'the offending factor is reported');
	},

	'numbers and toggles never invent a value' => static function (): void {
		Assert::same(0.5, CompareCsv::number('0,5'), 'comma decimal');
		Assert::same(1024.5, CompareCsv::number('1,024.5'), 'grouped number with a dot decimal');
		Assert::same(1024.0, CompareCsv::number("1\xC2\xA0024"), 'non-breaking space group separator');
		Assert::same(0.0, CompareCsv::number('abc'), 'unreadable is 0, which fails the factor check');

		Assert::same(1, CompareCsv::toggle(''), 'empty means on');
		Assert::same(1, CompareCsv::toggle('TRUE'), 'true means on');
		Assert::same(0, CompareCsv::toggle('ні'), 'a Ukrainian no means off');
		Assert::same(null, CompareCsv::toggle('maybe'), 'an unknown word is not guessed');

		Assert::same('1024', CompareCsv::formatFactor(1024.0), 'no trailing zeros');
		Assert::same('0.5', CompareCsv::formatFactor(0.5), 'no exponent');
		Assert::same('0', CompareCsv::formatFactor(0.0), 'zero stays a number');

		Assert::same(array('a', 'b'), CompareCsv::synonyms(' a ,, b ; a '), 'blank and duplicate synonyms are dropped');
		Assert::count(30, CompareCsv::synonyms(implode(',', range(1, 40))), 'the cap matches the form (30)');
	},

	'the import applies nothing unless every row is valid' => static function (): void {
		$controller = repo_file('upload/admin/controller/extension/module/dockercart_compare.php');

		Assert::contains('public function exportRules()', $controller, 'rules export action');
		Assert::contains('public function importRules()', $controller, 'rules import action');
		Assert::contains('public function exportUnits()', $controller, 'units export action');
		Assert::contains('public function importUnits()', $controller, 'units import action');

		Assert::contains("hasPermission('access', 'extension/module/dockercart_compare')", $controller, 'downloads need access');
		Assert::contains("hasPermission('modify', 'extension/module/dockercart_compare')", $controller, 'imports need modify');

		Assert::contains('CompareCsv::rulesCsv(', $controller, 'the export format lives in the library');
		Assert::contains('CompareCsv::unitsCsv(', $controller, 'the export format lives in the library');
		Assert::notContains('fputcsv(', $controller, 'the controller does not build CSV itself');

		// All-or-nothing: the save call must come after the error gate in both importers.
		foreach (array('saveAttributeRules($map)', 'importUnits($rows)') as $call) {
			$error_gate = strrpos(substr($controller, 0, (int)strpos($controller, $call)), 'if ($errors) {');

			Assert::true($error_gate !== false, $call . ' is guarded by the error gate');
		}

		Assert::contains("'error_rule_' . \$row['error']", $controller, 'rule errors are translated per code');
		Assert::contains("'error_unit_' . \$row['error']", $controller, 'unit errors are translated per code');
		Assert::contains('MAX_ROWS', $controller, 'the row ceiling is enforced');
		Assert::contains('MAX_BYTES', $controller, 'the byte ceiling is enforced');
		Assert::contains("fgetcsv(\$handle, 0, ',', '\"', '')", $controller, 'RFC 4180 parsing, no backslash escaping');

		$model = repo_file('upload/admin/model/extension/module/dockercart_compare.php');

		Assert::contains('public function importUnits(array $rows)', $model, 'the model owns the write');
		Assert::contains('$this->insertUnitRow($row)', $model, 'the import reuses the preset upsert (unit_code is the key)');
		Assert::contains('invalidate();', $model, 'a unit change drops the prepared payloads');

		$template = repo_file('upload/admin/view/template/extension/module/dockercart_compare.twig');

		Assert::contains('href="{{ export_rules_url }}"', $template, 'rules export link');
		Assert::contains('data-csv-import="{{ import_rules_url }}"', $template, 'rules import button');
		Assert::contains('href="{{ export_units_url }}"', $template, 'units export link');
		Assert::contains('data-csv-import="{{ import_units_url }}"', $template, 'units import button');
		Assert::contains('new FormData()', $template, 'the upload posts a file');
		Assert::contains('json.errors', $template, 'line errors reach the operator');
		Assert::contains('data-toggle="tooltip"', $template, 'the format hint is a real tooltip');

		// File controls above the units table, row actions below it: importing a file
		// and adding a row must not look like the same kind of button.
		$units_toolbar = strpos($template, 'dcx-compare-units__toolbar');
		$units_table = strpos($template, 'id="dc-units-body"');

		Assert::true($units_toolbar !== false && $units_table !== false && $units_toolbar < $units_table, 'the unit CSV controls sit above the table');

		foreach (array('export_rules_url', 'import_rules_url', 'export_units_url', 'import_units_url') as $key) {
			Assert::contains("\$data['" . $key . "']", $controller, $key . ' is passed to the template');
		}
	},

	'every locale carries the CSV strings' => static function (): void {
		$keys = array(
			'button_export_csv',
			'button_import_csv',
			'help_rules_csv',
			'help_units_csv',
			'text_import_running',
			'text_import_rules_done',
			'text_import_units_done',
			'error_import_upload',
			'error_import_size',
			'error_import_header',
			'error_import_too_many',
			'error_import_empty',
			'error_import_encoding',
			'error_import_line',
			'error_import_failed',
			'error_import_nothing_saved',
			'error_rule_missing_id',
			'error_rule_missing_direction',
			'error_rule_bad_direction',
			'error_rule_unknown',
			'error_unit_missing_code',
			'error_unit_missing_family',
			'error_unit_bad_factor',
			'error_unit_bad_status',
			'error_unit_duplicate',
		);

		$reference = array_keys(read_language_file(UPLOAD_DIR . '/admin/language/en-gb/extension/module/dockercart_compare.php'));

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$strings = read_language_file(UPLOAD_DIR . '/admin/language/' . $locale . '/extension/module/dockercart_compare.php');

			foreach ($keys as $key) {
				Assert::true(isset($strings[$key]) && $strings[$key] !== '', $key . ' missing in ' . $locale);
			}

			Assert::same(
				$reference,
				array_keys($strings),
				$locale . ' must carry exactly the same keys as en-gb'
			);
		}
	},
);
