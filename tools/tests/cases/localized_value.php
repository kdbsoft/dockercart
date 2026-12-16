<?php
/**
 * Localized module setting resolution (Dockercart\LocalizedValue).
 *
 * Settings may be keyed by numeric language ids or by language codes; the
 * storefront resolver must pick current -> default -> language-file default
 * and never fall back to the first array entry (an uninstalled `en-gb` in a
 * scheme must not leak into a Ukrainian/Russian page).
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\LocalizedValue;

return array(
	'localized value: numeric language ids resolve the current language' => static function (): void {
		$values = array(2 => 'Будьте в курсі', 3 => 'Оставайтесь на связи');

		Assert::same('Оставайтесь на связи', LocalizedValue::resolve($values, 3, 'ru-ua', 2, 'uk-ua', 'Default'));
		Assert::same('Будьте в курсі', LocalizedValue::resolve($values, 2, 'uk-ua', 2, 'uk-ua', 'Default'));
	},

	'localized value: language-code keys resolve the current language' => static function (): void {
		$values = array(
			'en-gb' => 'Stay in the Loop',
			'uk-ua' => 'Будьте в курсі',
			'ru-ua' => 'Оставайтесь на связи',
		);

		Assert::same('Будьте в курсі', LocalizedValue::resolve($values, 2, 'uk-ua', 2, 'uk-ua', 'Default'));
		Assert::same('Оставайтесь на связи', LocalizedValue::resolve($values, 3, 'ru-ua', 2, 'uk-ua', 'Default'));
	},

	'localized value: missing or empty translation uses default language, then default string' => static function (): void {
		Assert::same('Будьте в курсі', LocalizedValue::resolve(array(2 => 'Будьте в курсі'), 3, 'ru-ua', 2, 'uk-ua', 'Default'), 'default language');
		Assert::same('Будьте в курсі', LocalizedValue::resolve(array(2 => 'Будьте в курсі', 3 => ''), 3, 'ru-ua', 2, 'uk-ua', 'Default'), 'empty current falls back to default language');
		Assert::same('Default', LocalizedValue::resolve(array('en-gb' => 'Stay in the Loop'), 2, 'uk-ua', 2, 'uk-ua', 'Default'), 'never returns first arbitrary entry (en-gb)');
		Assert::same('Default', LocalizedValue::resolve(array(2 => '', 3 => ''), 3, 'ru-ua', 2, 'uk-ua', 'Default'), 'all empty falls back to default string');
	},

	'localized value: scalars are language-independent and empty values use the default' => static function (): void {
		Assert::same('Plain value', LocalizedValue::resolve('Plain value', 2, 'uk-ua', 2, 'uk-ua', 'Default'));
		Assert::same('Default', LocalizedValue::resolve('', 2, 'uk-ua', 2, 'uk-ua', 'Default'));
		Assert::same('Default', LocalizedValue::resolve(null, 2, 'uk-ua', 2, 'uk-ua', 'Default'));
	},

	'localized value: exact per-language lookup works for both key styles' => static function (): void {
		$codes = array('en-gb' => 'Stay', 'uk-ua' => 'Будьте', 'ru-ua' => 'Оставайтесь');
		$ids = array(1 => 'Stay', 2 => 'Будьте', 3 => 'Оставайтесь');

		Assert::same('Будьте', LocalizedValue::valueFor($codes, 2, 'uk-ua'));
		Assert::same('Оставайтесь', LocalizedValue::valueFor($codes, 3, 'ru-ua'));
		Assert::same('', LocalizedValue::valueFor($codes, 9, 'de-de'), 'unknown language returns empty, not a default');
		Assert::same('Будьте', LocalizedValue::valueFor($ids, 2, 'uk-ua'));
		Assert::same('Оставайтесь', LocalizedValue::valueFor($ids, 3, 'ru-ua'));
		Assert::same('Plain', LocalizedValue::valueFor('Plain', 2, 'uk-ua'));
	},

	'localized value: legacy module_settings records resolve by id or code' => static function (): void {
		$numeric = array(
			2 => array('title' => 'Будьте в курсі'),
			3 => array('title' => 'Оставайтесь на связи'),
		);
		$codes = array(
			'uk-ua' => array('title' => 'Будьте в курсі'),
			'ru-ua' => array('title' => 'Оставайтесь на связи'),
		);

		Assert::same('Будьте в курсі', LocalizedValue::recordValue($numeric, 'title', 2, 'uk-ua'));
		Assert::same('Оставайтесь на связи', LocalizedValue::recordValue($codes, 'title', 3, 'ru-ua'));
		Assert::same('Будьте в курсі', LocalizedValue::resolveRecord(array(2 => array('title' => 'Будьте в курсі')), 'title', 3, 'ru-ua', 2, 'uk-ua', 'Default'), 'falls back to default language');
	},

	'localized value: context falls back from session to language id and configured default' => static function (): void {
		$languages = array(
			'uk-ua' => array('language_id' => 2, 'code' => 'uk-ua'),
			'ru-ua' => array('language_id' => 3, 'code' => 'ru-ua'),
		);

		$context = LocalizedValue::context($languages, 3, 'ru-ua', 'uk-ua');

		Assert::same(3, $context['language_id']);
		Assert::same('ru-ua', $context['language_code'], 'session code wins');
		Assert::same(2, $context['default_language_id'], 'default code maps to id');
		Assert::same('uk-ua', $context['default_language_code']);

		$by_id = LocalizedValue::context($languages, 3, '', 'uk-ua');
		Assert::same('ru-ua', $by_id['language_code'], 'missing session code falls back to the language id lookup');

		$by_default = LocalizedValue::context($languages, 0, '', 'uk-ua');
		Assert::same(2, $by_default['language_id']);
		Assert::same('uk-ua', $by_default['language_code']);
	},
);
