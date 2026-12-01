<?php
/**
 * Additional-store form parity: setting/store (Add New / Edit) must mirror
 * setting/setting (the default-store reference form).
 *
 * The Stores list edits the default store via setting/setting but every other
 * store via setting/store; when the reference form gains fields (i18n names,
 * timezone, warehouse, invoice/seller, captcha, mail, ...) and the
 * additional-store form does not, new stores silently lose those settings and
 * the two screens diverge. This case fails the build on any such drift.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

const STORE_PARITY_REFERENCE_TEMPLATE = 'upload/admin/view/template/setting/setting.twig';
const STORE_PARITY_STORE_TEMPLATE = 'upload/admin/view/template/setting/store_form.twig';
const STORE_PARITY_REFERENCE_CONTROLLER = 'upload/admin/controller/setting/setting.php';
const STORE_PARITY_STORE_CONTROLLER = 'upload/admin/controller/setting/store.php';
const STORE_PARITY_LOCALES = ['en-gb', 'ru-ua', 'uk-ua'];

/**
 * @return array<int, string> sorted unique config_* names posted by a template
 */
function store_parity_template_fields(string $relative): array {
	$source = repo_file($relative);

	preg_match_all('/name="(config_[a-z_0-9]+)(\[\])?"/', $source, $matches);

	$fields = array_unique($matches[1]);
	sort($fields);

	return $fields;
}

/**
 * @return array<int, string> sorted unique $data['config_*'] keys of a controller
 */
function store_parity_controller_keys(string $relative): array {
	$source = repo_file($relative);

	preg_match_all('/\$data\[\'(config_[a-z_0-9]+)\'\]/', $source, $matches);

	$keys = array_unique($matches[1]);
	sort($keys);

	return $keys;
}

/**
 * @return array<int, string> sorted unique tab-pane ids of a template
 */
function store_parity_tab_ids(string $relative): array {
	$source = repo_file($relative);

	preg_match_all('/<div class="tab-pane[^"]*" id="([^"]+)"/', $source, $matches);

	$ids = array_unique($matches[1]);
	sort($ids);

	return $ids;
}

/**
 * @return array<int, string> sorted language keys of a language file
 */
function store_parity_lang_keys(string $relative): array {
	$source = repo_file($relative);

	preg_match_all('/\$_\[\'([a-z_0-9]+)\'\]/', $source, $keys);

	$keys = array_unique($keys[1]);
	sort($keys);

	return $keys;
}

return [
	'template fields: every reference field exists in the store form' => function (): void {
		$reference = store_parity_template_fields(STORE_PARITY_REFERENCE_TEMPLATE);
		$store = store_parity_template_fields(STORE_PARITY_STORE_TEMPLATE);

		$missing = array_values(array_diff($reference, $store));

		Assert::same([], $missing, 'store_form.twig misses fields from setting.twig: ' . implode(', ', $missing));

		foreach (['config_url', 'config_ssl'] as $store_only) {
			Assert::true(in_array($store_only, $store, true), 'store_form.twig must keep its store-identity field ' . $store_only);
		}
	},

	'template tabs: reference panes exist in the store form' => function (): void {
		$reference = store_parity_tab_ids(STORE_PARITY_REFERENCE_TEMPLATE);
		$store = store_parity_tab_ids(STORE_PARITY_STORE_TEMPLATE);

		$missing = array_values(array_diff($reference, $store));

		Assert::same([], $missing, 'store_form.twig misses tab panes from setting.twig: ' . implode(', ', $missing));
	},

	'controller: every reference config key is provided by the store form' => function (): void {
		$reference = store_parity_controller_keys(STORE_PARITY_REFERENCE_CONTROLLER);
		$store = store_parity_controller_keys(STORE_PARITY_STORE_CONTROLLER);

		// The reference form targets the default store (store_id 0) and has no
		// store-identity fields; everything else must exist per store.
		$reference = array_values(array_diff($reference, ['store_url']));

		$missing = array_values(array_diff($reference, $store));

		Assert::same([], $missing, 'store.php misses config keys from setting.php: ' . implode(', ', $missing));
	},

	'controller: store identity keys survive the parity rewrite' => function (): void {
		$store = store_parity_controller_keys(STORE_PARITY_STORE_CONTROLLER);

		foreach (['config_url', 'config_ssl', 'config_name'] as $key) {
			Assert::true(in_array($key, $store, true), 'store.php must provide ' . $key . ' (oc_store row)');
		}
	},

	'language: every reference entry/help/error key exists per locale' => function (): void {
		foreach (STORE_PARITY_LOCALES as $locale) {
			$reference = store_parity_lang_keys('upload/admin/language/' . $locale . '/setting/setting.php');
			$store = store_parity_lang_keys('upload/admin/language/' . $locale . '/setting/store.php');

			$wanted = array_values(array_filter($reference, static function (string $key): bool {
				return strpos($key, 'entry_') === 0 || strpos($key, 'help_') === 0 || strpos($key, 'error_') === 0
					// Labels rendered by both seller-info forms (tax number types).
					|| strpos($key, 'text_seller_tax_type_') === 0;
			}));

			$missing = array_values(array_diff($wanted, $store));

			Assert::same([], $missing, $locale . '/setting/store.php misses keys: ' . implode(', ', $missing));
		}
	},

	'headings: store form keeps its own Add/Edit title, not the reference one' => function (): void {
		$source = repo_file(STORE_PARITY_STORE_TEMPLATE);

		Assert::contains('{{ text_form }}', $source, 'store_form.twig must render text_form (Add/Store Edit)');
		Assert::notContains('{{ text_configuration }}', $source, 'store_form.twig must not use the reference heading');
	},

	'sections: url block and language block have server-style headers' => function (): void {
		$source = repo_file(STORE_PARITY_STORE_TEMPLATE);

		foreach (['text_store_urls', 'text_store_details'] as $key) {
			Assert::contains('{{ ' . $key . ' }}', $source, 'store_form.twig must render ' . $key);
		}

		Assert::contains('<i data-lucide="link"', $source, 'store_form.twig url section needs an icon');
		Assert::contains('<i data-lucide="languages"', $source, 'store_form.twig details section needs an icon');

		// No bare strip directly under the SSL field: the section header must
		// separate the inputs from the language tabs.
		Assert::notContains('id="input-ssl" class="form-control" />' . "\n" . '                      </div>' . "\n" . '                    </div>' . "\n" . '                    <hr>', $source, 'store_form.twig must not put a bare <hr> under the SSL field');
	},

	'labels: seller tax types are translated in every locale, in both language files' => function (): void {
		$codes = ['VAT', 'EIN', 'TIN', 'ABN', 'GST', 'EDRPOU', 'IPN', 'CVR', 'Momsreg.nr', 'Orgnr', 'SIRET', 'CIF', 'P.IVA', 'Other'];
		$must_be_translated = ['EDRPOU', 'IPN', 'Other'];

		foreach (STORE_PARITY_LOCALES as $locale) {
			$setting = read_language_file(UPLOAD_DIR . '/admin/language/' . $locale . '/setting/setting.php');
			$store = read_language_file(UPLOAD_DIR . '/admin/language/' . $locale . '/setting/store.php');

			foreach ($codes as $code) {
				$key = 'text_seller_tax_type_' . $code;

				Assert::true(isset($setting[$key]), $locale . ': setting/setting.php misses ' . $key);
				Assert::true(isset($store[$key]), $locale . ': setting/store.php misses ' . $key);
				Assert::same($setting[$key], $store[$key], $locale . ': ' . $key . ' differs between setting and store forms');

				if ($locale !== 'en-gb' && in_array($code, $must_be_translated, true)) {
					Assert::notSame($code, $setting[$key], $locale . ': ' . $key . ' must be translated, not the raw code');
				}
			}
		}
	},

	'labels: the tax type select posts the code but renders the translated label' => function (): void {
		foreach ([STORE_PARITY_REFERENCE_TEMPLATE, STORE_PARITY_STORE_TEMPLATE] as $relative) {
			$source = repo_file($relative);

			Assert::contains('{% for type_code, type_label in seller_tax_types %}', $source, $relative . ' must iterate code/label pairs');
			Assert::notContains('<option value="{{ tax_type }}"', $source, $relative . ' must not print the raw tax type code');
		}
	},

	'labels: seller bank field is SWIFT / BIC in every locale' => function (): void {
		foreach (STORE_PARITY_LOCALES as $locale) {
			foreach (['setting/setting.php', 'setting/store.php'] as $file) {
				$strings = read_language_file(UPLOAD_DIR . '/admin/language/' . $locale . '/' . $file);

				Assert::same('SWIFT / BIC', $strings['entry_seller_bank_swift'] ?? null, $locale . '/' . $file . ': entry_seller_bank_swift');
			}
		}
	},

	'labels: the printed invoice localises the Ukrainian tax numbers too' => function (): void {
		$expected = [
			'ru-ua' => ['EDRPOU' => 'ЕДРПОУ', 'IPN' => 'ИПН', 'Other' => 'Другое'],
			'uk-ua' => ['EDRPOU' => 'ЄДРПОУ', 'IPN' => 'ІПН', 'Other' => 'Інше'],
		];

		foreach (STORE_PARITY_LOCALES as $locale) {
			$strings = read_language_file(UPLOAD_DIR . '/admin/language/' . $locale . '/sale/order.php');

			foreach (['VAT', 'EIN', 'TIN', 'ABN', 'GST', 'EDRPOU', 'IPN', 'CVR', 'Momsreg.nr', 'Orgnr', 'SIRET', 'CIF', 'P.IVA', 'Other'] as $code) {
				Assert::true(isset($strings['text_tax_type_' . $code]), $locale . '/sale/order.php misses text_tax_type_' . $code);
			}

			foreach ($expected[$locale] ?? [] as $code => $label) {
				Assert::same($label, $strings['text_tax_type_' . $code], $locale . ': invoice label for ' . $code);
			}
		}
	},
];
