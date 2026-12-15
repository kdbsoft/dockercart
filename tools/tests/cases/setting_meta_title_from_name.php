<?php
/**
 * "Same as store name" is one logical switch for every language, mirrored
 * under the Meta Title it controls in each language pane (a single copy in
 * the first pane would vanish on every other tab): a synced mirror drives
 * the per-language config_meta_title_from_name_i18n flags, posted as hidden
 * inputs emitted once.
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
	'a mirrored switch renders under the meta title in every pane' => static function (): void {
		foreach (META_TITLE_FROM_NAME_FORMS as $path) {
			$source = repo_file($path);
			$name = basename($path);

			// One class-based mirror in the Twig source, inside the per-language
			// pane loop, so every rendered pane shows it under its Meta Title.
			Assert::same(1, substr_count($source, 'class="input-meta-title-from-name"'), $name . ' renders one mirrored "same as store name" checkbox per pane');
			Assert::notContains($source, 'id="input-meta-title-from-name"', $name . ' gives the mirrors no duplicated id');
			Assert::notContains($source, 'type="checkbox" name="config_meta_title_from_name_i18n[', $name . ' posts the flags as hidden inputs, not checkboxes');
			Assert::contains('{% if meta_title_from_name_all %} checked="checked"{% endif %}', $source, $name . ' reflects the aggregate state');

			$panes = strpos($source, '<div class="tab-content dc-lang-tabs__panes">');
			$meta_title = strpos($source, 'name="config_meta_title_i18n[{{ language.language_id }}]"');
			$switch = strpos($source, 'class="input-meta-title-from-name"');
			$meta_description = strpos($source, '{{ entry_meta_description }}', $switch === false ? 0 : $switch);
			Assert::true($panes !== false && $meta_title !== false && $switch !== false && $meta_description !== false, $name . ' finds the panes, the meta title and the switch');
			Assert::true($panes < $switch && $meta_title < $switch && $switch < $meta_description, $name . ' keeps the switch inside the panes, under the meta title it controls');

			// The hidden flags are emitted once (first pane), not per pane.
			Assert::same(1, substr_count($source, 'name="config_meta_title_from_name_i18n[{{ flag_language.language_id }}]"'), $name . ' emits the flag inputs once');
			$flags = substr($source, $switch, $meta_description - $switch);
			Assert::contains('{% if loop.first %}', $flags, $name . ' emits the flags in the first pane only');
			Assert::contains('{% for flag_language in languages %}', $flags, $name . ' emits a flag per language');
		}
	},

	'the single switch drives every flag and title' => static function (): void {
		foreach (META_TITLE_FROM_NAME_FORMS as $path) {
			$source = repo_file($path);
			$name = basename($path);

			Assert::contains("var mirror = \$('.input-meta-title-from-name').first().prop('checked');", $source, $name . ' reads the mirrored checkboxes');
			Assert::contains("\$('.input-meta-title-from-name').prop('checked', mirror);", $source, $name . ' keeps every mirror in step');
			Assert::contains("\$('#input-meta-title-from-name-flag{{ language.language_id }}').val(mirror ? 1 : 0);", $source, $name . ' syncs every flag');
			Assert::contains("\$('#input-meta-title{{ language.language_id }}').prop('readonly', mirror);", $source, $name . ' locks every meta title');
			Assert::contains("\$('.input-meta-title-from-name').on('change', toggleMetaTitleFromName);", $source, $name . ' binds every mirror');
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
