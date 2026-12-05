<?php
/**
 * "Same as store name" is one switch for every language, not one checkbox per
 * language pane: a single checkbox drives the per-language
 * config_meta_title_from_name_i18n flags that are posted as hidden inputs.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/** Store settings and the per-store form must stay in step. */
const META_TITLE_FROM_NAME_FORMS = [
	'upload/admin/view/template/setting/setting.twig',
	'upload/admin/view/template/setting/store_form.twig',
];

const META_TITLE_FROM_NAME_CONTROLLERS = [
	'upload/admin/controller/setting/setting.php',
	'upload/admin/controller/setting/store.php',
];

return [
	'one checkbox renders for every language' => static function (): void {
		foreach (META_TITLE_FROM_NAME_FORMS as $path) {
			$source = repo_file($path);
			$name = basename($path);

			Assert::same(1, substr_count($source, 'id="input-meta-title-from-name"'), $name . ' renders one "same as store name" checkbox');
			Assert::notContains($source, 'id="input-meta-title-from-name{{ language.language_id }}"', $name . ' has no per-language checkbox');
			Assert::notContains($source, 'type="checkbox" name="config_meta_title_from_name_i18n[', $name . ' posts the flags as hidden inputs, not checkboxes');
			Assert::contains('{% if meta_title_from_name_all %} checked="checked"{% endif %}', $source, $name . ' reflects the aggregate state');

			// The switch lives in the first pane only; the pane grouping script
			// dissolves the panes, so it still renders once and in place.
			Assert::contains('{% if loop.first %}', $source, $name . ' renders the switch once, not per pane');
			Assert::contains('{% for flag_language in languages %}', $source, $name . ' emits a flag per language');
			Assert::contains('name="config_meta_title_from_name_i18n[{{ flag_language.language_id }}]"', $source, $name . ' keeps the per-language POST keys');
		}
	},

	'the single switch drives every flag and title' => static function (): void {
		foreach (META_TITLE_FROM_NAME_FORMS as $path) {
			$source = repo_file($path);
			$name = basename($path);

			Assert::contains("var mirror = \$('#input-meta-title-from-name').prop('checked');", $source, $name . ' reads the one checkbox');
			Assert::contains("\$('#input-meta-title-from-name-flag{{ language.language_id }}').val(mirror ? 1 : 0);", $source, $name . ' syncs every flag');
			Assert::contains("\$('#input-meta-title{{ language.language_id }}').prop('readonly', mirror);", $source, $name . ' locks every meta title');
			Assert::contains('toggleMetaTitleFromName();', substr($source, 0, strpos($source, "{% for language in languages %}\n\$('#input-name")), $name . ' normalises the flags on load');
			Assert::notContains("toggleMetaTitleFromName({{ language.language_id }})", $source, $name . ' no longer binds one handler per language');
		}
	},

	'the controllers pass the aggregate state' => static function (): void {
		foreach (META_TITLE_FROM_NAME_CONTROLLERS as $path) {
			$source = repo_file($path);

			Assert::contains("\$data['meta_title_from_name_all'] = \$data['config_meta_title_from_name_i18n'] && !in_array(0, \$data['config_meta_title_from_name_i18n'], true);", $source, basename($path) . ' derives the switch from the per-language flags');
		}
	},
];
