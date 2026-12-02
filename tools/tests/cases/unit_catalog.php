<?php
/**
 * Admin-editable unit catalogue for product comparison.
 *
 * Factory presets must preserve the old hard-coded behaviour; custom rows must
 * be able to change spelling and factors without touching the comparison
 * engine. The catalogue is passed explicitly so the worker and the storefront
 * can load it once and stay in step.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Catalog\Comparison;
use Dockercart\Catalog\UnitCatalog;

return array(
	'presets keep the previous conversions' => static function (): void {
		$units = UnitCatalog::defaults();

		Assert::same('gb', $units->normalize('ГБ'), 'russian spelling folds to gb');
		Assert::same('tb', $units->normalize('ТБ'), 'russian terabyte folds to tb');
		Assert::same('gb', $units->normalize('гб'), 'a short synonym is not swallowed by a shorter one');
		Assert::same('month', $units->normalize('місяців'), 'ukrainian plural folds to month');
		Assert::same('mah', $units->normalize('mAh'), 'mAh keeps its own family');
		Assert::same('flash', $units->normalize('flash'), 'an unknown unit is left alone');
		Assert::same(array('bytes', 1024.0), $units->family('gb'), 'gb -> bytes with the base factor');
		Assert::same(array('bytes', 1048576.0), $units->family('tb'), 'tb -> bytes');
		Assert::same(array('warranty', 12.0), $units->family('year'), 'year -> 12 months');
	},

	'custom rows override spelling and factors' => static function (): void {
		$units = new UnitCatalog(array(
			array('unit_code' => 'box', 'family_code' => 'pieces', 'factor' => 12, 'synonyms' => array('коробка', 'box')),
			array('unit_code' => 'pcs', 'family_code' => 'pieces', 'factor' => 1, 'synonyms' => array('шт', 'pcs')),
		));

		Assert::same('box', $units->normalize('коробка'), 'a custom synonym is honoured');
		Assert::same(array('pieces', 12.0), $units->family('box'), 'a custom factor is honoured');
		Assert::same(array('pieces', 1.0), $units->family('pcs'), 'same family, base factor');

		$rows = Comparison::rateCells(array('1 коробка', '6 шт'), 'Quantity', 'higher', null, $units);

		Assert::true($rows[0]['best'], 'one box beats six pieces');
		Assert::same('worse', $rows[1]['state'], 'the smaller magnitude is behind');
		Assert::same(-0.5, (float)$rows[1]['delta'], '12 vs 6 is a 50% difference');
	},

	'the unit catalogue is editable in the module panel' => static function (): void {
		$sqls = glob(REPO_ROOT . '/docker/mysql/migrations/*compare_unit_catalog.sql');
		$php = glob(REPO_ROOT . '/docker/mysql/migrations/*compare_unit_catalog.php');

		Assert::true(is_array($sqls) && count($sqls) === 1, 'one schema migration');
		Assert::true(is_array($php) && count($php) === 1, 'one data migration');

		$sql = (string)file_get_contents($sqls[0]);

		Assert::contains('CREATE TABLE IF NOT EXISTS', $sql, 'idempotent table');
		Assert::contains('dockercart_compare_unit', $sql, 'dedicated table');
		Assert::contains('INSERT IGNORE', (string)file_get_contents($php[0]), 'seeding preserves operator edits');

		$model = (string)file_get_contents(UPLOAD_DIR . '/admin/model/extension/module/dockercart_compare.php');

		Assert::contains('function getUnits()', $model, 'the panel reads the catalogue');
		Assert::contains('function saveUnits(array $rows)', $model, 'the panel saves rows');
		Assert::contains('function resetUnits()', $model, 'presets can be restored');
		Assert::contains('ON DUPLICATE KEY UPDATE', $model, 'saves are idempotent');
		Assert::contains('$this->invalidate()', $model, 'a unit change invalidates scored payloads');

		$controller = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/extension/module/dockercart_compare.php');

		Assert::contains("'compare_units_reset'", $controller, 'the reset button is handled');
		Assert::contains("'compare_units'", $controller, 'the table posts through the normal form');

		$template = (string)file_get_contents(UPLOAD_DIR . '/admin/view/template/extension/module/dockercart_compare.twig');

		Assert::contains('text_units_card', $template, 'the panel is rendered');
		Assert::contains('compare_units[', $template, 'editable rows post back');
		Assert::contains('dc-units-reset', $template, 'a reset control exists');

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$file = (string)file_get_contents(UPLOAD_DIR . '/admin/language/' . $locale . '/extension/module/dockercart_compare.php');

			foreach (array('text_units_card', 'help_units_card', 'text_units_hint', 'column_unit', 'column_family', 'column_factor', 'column_synonyms', 'column_unit_status', 'button_reset_units', 'text_units_reset_confirm', 'text_no_units') as $key) {
				Assert::contains('$_[' . "'" . $key . "']", $file, $key . ' missing in ' . $locale);
			}
		}
	},

	'every comparison surface loads the same catalogue' => static function (): void {
		$worker = (string)file_get_contents(UPLOAD_DIR . '/system/library/dockercart/catalog/similarity.php');
		$product = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/product.php');
		$event = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/extension/module/dockercart_compare.php');

		Assert::contains('UnitCatalog::load($this->db)', $worker, 'the worker reads it once');
		Assert::contains('$rules, $units)', $worker, 'the worker passes it to buildPayload');
		Assert::contains('UnitCatalog::load($this->db)', $product, 'the live fallback reads it');
		Assert::contains('\Dockercart\Catalog\UnitCatalog::load($this->db)', $event, 'the page enrichment reads it');
		Assert::contains('null, $units', $event, 'rateCells receives it');
	},

	'every preset family is in the vocabulary' => static function (): void {
		foreach (UnitCatalog::defaultRows() as $row) {
			Assert::true(in_array($row['family_code'], UnitCatalog::FAMILIES, true), 'unknown preset family: ' . $row['family_code']);
		}
	},

	'family labels are translated, the code is not shown as a label' => static function (): void {
		$controller = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/extension/module/dockercart_compare.php');

		Assert::contains("text_unit_family_' . \$family_code", $controller, 'the panel asks the language file for a label');
		Assert::contains('compare_unit_families', $controller, 'the labelled options reach the template');

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$file = (string)file_get_contents(UPLOAD_DIR . '/admin/language/' . $locale . '/extension/module/dockercart_compare.php');

			foreach (UnitCatalog::FAMILIES as $family) {
				Assert::contains("\$_['text_unit_family_" . $family . "']", $file, 'text_unit_family_' . $family . ' missing in ' . $locale);
			}

			Assert::contains("\$_['text_unit_family_custom']", $file, 'text_unit_family_custom missing in ' . $locale);
		}
	},

	'the panel can add, rename and delete units' => static function (): void {
		$model = (string)file_get_contents(UPLOAD_DIR . '/admin/model/extension/module/dockercart_compare.php');
		$template = (string)file_get_contents(UPLOAD_DIR . '/admin/view/template/extension/module/dockercart_compare.twig');

		Assert::contains('UnitCatalog::allRows($this->db)', $model, 'disabled rows stay editable');
		Assert::contains("UPDATE `", $model, 'an existing row is updated in place');
		Assert::contains("WHERE `unit_id` = '", $model, 'rows are addressed by id, so a rename keeps the row');
		Assert::contains("DELETE FROM `", $model, 'a removed row is deleted');
		Assert::contains('family_code_custom', $model, 'a custom family code is accepted');
		Assert::contains('function unitFactor($raw): float', $model, 'a comma decimal separator is normalised');

		Assert::contains('id="dc-units-add"', $template, 'new rows can be added');
		Assert::contains('dc-unit-remove', $template, 'rows can be removed');
		Assert::contains('compare_units[' , $template, 'rows post back');
		Assert::contains('[delete]', $template, 'a removed stored row posts delete=1');
		Assert::contains('dc-unit-family-custom', $template, 'the custom family field exists');
	},

	'a table with only disabled rows does not resurrect the presets' => static function (): void {
		$db = new class {
			public function query($sql) {
				return (object)array('rows' => array(
					array('unit_id' => 7, 'unit_code' => 'gb', 'family_code' => 'bytes', 'factor' => 1024, 'synonyms' => '["гб"]', 'status' => 0, 'sort_order' => 0),
				));
			}
		};

		$units = UnitCatalog::load($db);

		Assert::count(0, $units->rows(), 'a switched-off unit is not active');
		Assert::same('гб', $units->normalize('гб'), 'with nothing active a raw spelling stays raw');
	},

	'an empty table still falls back to the presets' => static function (): void {
		$db = new class {
			public function query($sql) {
				return (object)array('rows' => array());
			}
		};

		$units = UnitCatalog::load($db);

		Assert::true(count($units->rows()) > 0, 'a never-seeded table gets the factory catalogue');
		Assert::same('gb', $units->normalize('гб'), 'presets are active');
	},

	'load() reads the database rows' => static function (): void {
		$db = new class {
			public function query($sql) {
				return (object)array('rows' => array(
					array('unit_id' => 3, 'unit_code' => 'gb', 'family_code' => 'bytes', 'factor' => 1024, 'synonyms' => '["gig"]', 'status' => 1, 'sort_order' => 0),
					array('unit_code' => 'off', 'family_code' => 'bytes', 'factor' => 1, 'synonyms' => '["disabled"]', 'status' => 0, 'sort_order' => 1),
				));
			}
		};

		$units = UnitCatalog::load($db);

		Assert::same('gb', $units->normalize('gig'), 'a synonym saved in the DB is used');
		Assert::count(1, $units->rows(), 'disabled rows are not loaded');
		Assert::same(3, $units->rows()[0]['unit_id'], 'the admin form gets the row id back');
		Assert::same(array('bytes', 1024.0), $units->family('gb'), 'the factor comes from the DB');
	},

	'bad rows never break the catalogue' => static function (): void {
		$units = new UnitCatalog(array(
			array('unit_code' => '', 'family_code' => 'mass', 'factor' => 1),
			array('unit_code' => 'kg', 'family_code' => 'mass', 'factor' => 0),
			array('unit_code' => 'g', 'family_code' => 'mass', 'factor' => 1, 'synonyms' => '["gram"]'),
		));

		Assert::count(1, $units->rows(), 'invalid rows are dropped');
		Assert::same('g', $units->normalize('GRAM'), 'JSON synonyms from the DB are decoded');
		Assert::same('kg', $units->normalize('kg'), 'a dropped code is not a synonym');
	},
);
