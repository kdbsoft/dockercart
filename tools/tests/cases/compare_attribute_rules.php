<?php
/**
 * Per-attribute comparison rules (Dockercart\Catalog\AttributeRules).
 *
 * `oc_attribute.compare_direction` is the admin's answer to "the dictionary got
 * my attribute wrong": `higher`/`lower` override the name heuristic, `neutral`
 * keeps the row without a winner and `hide` removes it. The class is also the
 * only place that writes that column, so the module panel and the attribute form
 * cannot disagree.
 *
 * The pure part (normalisation, lookup, labels) is tested here without a
 * database; the anchors at the bottom guard the wiring (migration, panel, index
 * worker, live fallback) the way `compare_schedule.php` guards the schedule.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Catalog\AttributeRules;

return array(
	'a rule is normalised onto the stored vocabulary' => static function (): void {
		Assert::same('auto', AttributeRules::normalize(null), 'null is auto');
		Assert::same('auto', AttributeRules::normalize(''), 'empty is auto');
		Assert::same('auto', AttributeRules::normalize('auto'), 'auto');
		Assert::same('auto', AttributeRules::normalize('default'), 'default is an alias of auto');
		Assert::same('higher', AttributeRules::normalize('higher'), 'higher');
		Assert::same('higher', AttributeRules::normalize(' HIGHER '), 'case and whitespace are folded');
		Assert::same('higher', AttributeRules::normalize('bigger'), 'bigger is an alias');
		Assert::same('lower', AttributeRules::normalize('lower'), 'lower');
		Assert::same('lower', AttributeRules::normalize('smaller'), 'smaller is an alias');
		Assert::same('neutral', AttributeRules::normalize('none'), 'none is an alias of neutral');
		Assert::same('hide', AttributeRules::normalize('off'), 'an "off" checkbox means hide');
		Assert::same('auto', AttributeRules::normalize('garbage'), 'unknown input never hides a row');
		Assert::same('auto', AttributeRules::normalize(array('higher')), 'an array is not a rule');
		Assert::same('auto', AttributeRules::normalize('<script>alert(1)</script>'), 'tampered input falls back to auto');
	},

	'isValid only accepts the canonical values' => static function (): void {
		foreach (array('auto', 'higher', 'lower', 'neutral', 'hide') as $value) {
			Assert::true(AttributeRules::isValid($value), $value . ' is valid');
		}

		Assert::false(AttributeRules::isValid('Hide'), 'stored values are lower case');
		Assert::false(AttributeRules::isValid('bigger'), 'aliases are normalised before storing, not stored');
		Assert::false(AttributeRules::isValid(''), 'empty is not a stored value');
		Assert::false(AttributeRules::isValid(null), 'null is not a stored value');
	},

	'every rule has a label key' => static function (): void {
		foreach (AttributeRules::VALID as $value) {
			Assert::true(isset(AttributeRules::LABELS[$value]), $value . ' must have a label key');
		}

		Assert::same(count(AttributeRules::VALID), count(AttributeRules::LABELS), 'labels cover the vocabulary exactly');
	},

	'forAttribute defaults to auto' => static function (): void {
		$rules = array(20 => 'higher', 21 => 'hide');

		Assert::same('higher', AttributeRules::forAttribute($rules, 20), 'known attribute');
		Assert::same('hide', AttributeRules::forAttribute($rules, 21), 'hidden attribute');
		Assert::same('auto', AttributeRules::forAttribute($rules, 99), 'unknown attribute');
		Assert::same('auto', AttributeRules::forAttribute(array(99 => 'nonsense'), 99), 'a bad stored value is auto');
	},

	'the column is a migration, not a hand edit' => static function (): void {
		$files = glob(REPO_ROOT . '/docker/mysql/migrations/*compare_attribute_rules.sql');
		$migration = $files ? (string)file_get_contents($files[0]) : '';

		Assert::true($migration !== '', 'the migration exists');
		Assert::contains("ADD COLUMN IF NOT EXISTS `compare_direction`", $migration, 'idempotent column add');
		Assert::contains("DEFAULT 'auto'", $migration, 'existing attributes keep the dictionary behaviour');
		Assert::contains('`oc_attribute`', $migration, 'the rule is a property of the attribute');
		Assert::contains('auto|higher|lower|neutral|hide', $migration, 'the vocabulary is documented next to the column');
	},

	'the rules reach the payload in both paths' => static function (): void {
		$similarity = (string)file_get_contents(UPLOAD_DIR . '/system/library/dockercart/catalog/similarity.php');
		$product = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/product.php');

		Assert::contains('AttributeRules::load($this->db)', $similarity, 'the worker loads the rules once per run');
		Assert::true(
			(bool)preg_match('/Comparison::buildPayload\([^;]*\$rules(?:\s*,\s*\$units)?\s*\)/s', $similarity),
			'the worker passes the rules to the payload builder'
		);

		Assert::contains('new \\Dockercart\\Catalog\\AttributeRules($this->registry)', $product, 'the live fallback loads the rules too');
		Assert::true(
			(bool)preg_match('/Comparison::buildPayload\([^;]*\$rules(?:\s*,\s*\$units)?\s*\)/s', $product),
			'the live fallback passes the rules as well'
		);

		// One query per run/page, never per product: the load must be outside the
		// per-product loop in the worker.
		$load_pos = strpos($similarity, 'AttributeRules::load($this->db)');
		$loop_pos = strpos($similarity, 'foreach ($chunk as $product_id)');

		Assert::true($load_pos !== false && $loop_pos !== false && $load_pos < $loop_pos, 'loaded before the per-product loop');
	},

	'the module panel edits the same column' => static function (): void {
		$model = (string)file_get_contents(UPLOAD_DIR . '/admin/model/extension/module/dockercart_compare.php');
		$controller = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/extension/module/dockercart_compare.php');
		$template = (string)file_get_contents(UPLOAD_DIR . '/admin/view/template/extension/module/dockercart_compare.twig');

		Assert::contains('new \\Dockercart\\Catalog\\AttributeRules($this->registry)', $model, 'the model goes through the shared class');
		Assert::contains('public function saveAttributeRules(', $model, 'rules are saved by the model');
		Assert::true(substr_count($model, 'invalidate();') >= 1, 'saving rules drops the prepared payloads');

		Assert::contains("\$this->request->post['compare_rules']", $controller, 'the form field is handled');
		Assert::notContains('module_dockercart_compare_rules', $controller, 'rules must not become a module_* setting');
		Assert::contains('AttributeRules::VALID', $controller, 'the select options come from the class');

		Assert::contains('name="compare_rules[{{ rule.attribute_id }}]"', $template, 'one select per attribute');
		Assert::contains('dcx-compare-rules', $template, 'the panel renders');
		Assert::contains("data-toggle=\"tooltip\"", $template, 'hints use the admin tooltip convention');

		// The panel must not re-implement the direction dictionary.
		Assert::contains('Comparison::direction(', $controller, 'the "auto" hint comes from the engine');
	},

	'the attribute form writes the same column' => static function (): void {
		$model = (string)file_get_contents(UPLOAD_DIR . '/admin/model/catalog/attribute.php');
		$controller = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/catalog/attribute.php');
		$form = (string)file_get_contents(UPLOAD_DIR . '/admin/view/template/catalog/attribute_form.twig');

		Assert::contains('compare_direction = ', $model, 'insert/update carry the rule');
		Assert::contains('$direction = \\Dockercart\\Catalog\\AttributeRules::normalize(', $model, 'input is normalised before it is stored');
		Assert::contains('$data["compare_direction"] = $attribute["compare_direction"]', $model, 'a copy keeps the rule');
		Assert::contains('getCompareDirection(', $model, 'the current value is readable');

		Assert::contains('invalidateCompareBlock()', $controller, 'a rule change invalidates the payloads');
		Assert::contains('$previous_direction !== ', $controller, 'only an actual change invalidates');

		Assert::contains('name="compare_direction"', $form, 'the attribute form has the field');
		Assert::contains('compare_directions', $form, 'options come from the controller');
	},

	'every locale carries the rule strings' => static function (): void {
		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$module = (string)file_get_contents(UPLOAD_DIR . '/admin/language/' . $locale . '/extension/module/dockercart_compare.php');
			$form = (string)file_get_contents(UPLOAD_DIR . '/admin/language/' . $locale . '/catalog/attribute.php');

			foreach (AttributeRules::LABELS as $key) {
				Assert::contains('$_[\'' . $key . '\']', $module, $key . ' missing in ' . $locale);
				Assert::contains('$_[\'' . $key . '\']', $form, $key . ' missing on the attribute form in ' . $locale);
			}

			foreach (array('text_attributes_card', 'help_attributes_card', 'entry_compare_direction', 'text_auto_higher', 'text_auto_lower', 'text_auto_neutral', 'text_auto_skipped', 'column_attribute', 'button_apply_all') as $key) {
				Assert::contains('$_[\'' . $key . '\']', $module, $key . ' missing in ' . $locale);
			}

			Assert::contains('$_[' . "'help_compare_direction'" . ']', $form, 'form help missing in ' . $locale);
		}
	},
);
