<?php
/**
 * Add-ons Store "What's New" language — the versions API is called with `lang`.
 *
 * The store modal builds its changelog from the module endpoint
 * (`/api/v1/modules/{sku}` → `versions[].changelog`), which localizes release
 * notes only when the request carries `?lang=<code>`. The request used to omit
 * it, so the API answered in English and — because `detail()` only falls back to
 * the (localized) YML changelog when an API row is *empty* — a Russian admin saw
 * Russian descriptions next to English "What's New" blocks.
 *
 * This case pins the language resolution and the endpoint shape, and guards the
 * wiring: `detail()` resolves the language once (the same one used for the YML)
 * and passes it down to `getModuleVersions()`.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

if (!defined('DIR_STORAGE')) {
	define('DIR_STORAGE', sys_get_temp_dir() . '/dockercart-store-tests/');
}

if (!class_exists('DockercartExtensionStore')) {
	require_once DIR_SYSTEM . 'library/dockercart/extension_store.php';
}

/**
 * Registry with the admin language (settings) and an optional session override,
 * mirroring `$session->data['language'] ?? $config->get('config_admin_language')`.
 */
function store_language_store(string $admin_language, ?string $session_language = null): DockercartExtensionStore {
	$config = new Config();
	$config->set('config_admin_language', $admin_language);

	$session = new \stdClass();
	$session->data = $session_language === null ? [] : ['language' => $session_language];

	$registry = new Registry();
	$registry->set('db', new FakeDb());
	$registry->set('config', $config);
	$registry->set('session', $session);

	return new DockercartExtensionStore($registry, '3.65.0');
}

return [
	'admin locale maps to the two-letter API code' => static function (): void {
		Assert::same('ru', store_language_store('ru-ua')->resolveLanguage());
		Assert::same('uk', store_language_store('uk-ua')->resolveLanguage());
		Assert::same('en', store_language_store('en-gb')->resolveLanguage());
		Assert::same('en', store_language_store('de-de')->resolveLanguage(), 'an unknown admin locale falls back to English');
		Assert::same('ru', store_language_store('en-gb', 'ru-ua')->resolveLanguage(), 'the session language wins over the store setting');
	},

	'endpoint: the module request carries the admin language' => static function (): void {
		Assert::same(
			'https://developer.dockercart.net/api/v1/modules/dockercart_novapost?lang=ru',
			store_language_store('ru-ua')->getModuleInfoUrl('dockercart_novapost')
		);

		$store = store_language_store('en-gb');

		Assert::same(
			'https://developer.dockercart.net/api/v1/modules/dockercart_novapost?lang=uk',
			$store->getModuleInfoUrl('dockercart_novapost', 'uk')
		);
		Assert::same(
			'https://developer.dockercart.net/api/v1/modules/dockercart_novapost?lang=ru',
			$store->getModuleInfoUrl('dockercart_novapost', 'ru-ua'),
			'an admin locale is normalized to its two-letter code'
		);
		Assert::same(
			'https://developer.dockercart.net/api/v1/modules/a+b?lang=en',
			$store->getModuleInfoUrl('a b', ''),
			'an unknown language falls back to English and the SKU stays encoded'
		);
	},

	'library: the language reaches the request and the per-request memo' => static function (): void {
		$library = repo_file('upload/system/library/dockercart/extension_store.php');

		Assert::contains('public function getModuleInfo(string $sku, ?string $lang = null): ?array {', $library);
		Assert::contains('public function getModuleVersions(string $sku, ?string $lang = null): array {', $library);
		Assert::contains('$data = $this->getModuleInfo($sku, $lang);', $library, 'the version list must forward the language');
		Assert::contains('\'?lang=\' . urlencode($this->normalizeLanguage($lang));', $library, 'the API only localizes changelogs when the param is present');
		Assert::contains('$cache_key = $sku . \'|\' . $lang;', $library, 'the memo must not mix languages');
		Assert::contains('$this->module_info_cache[$cache_key] = $body[\'data\'];', $library);
	},

	'controller: the modal changelog and the feed are fetched in one language' => static function (): void {
		$controller = repo_file('upload/admin/controller/extension/store.php');

		Assert::contains("\$lang = \$store->resolveLanguage();\n\t\t\t\$yml = \$store->getYml(\$lang);", $controller, 'detail() must resolve the language once for both sources');
		Assert::contains('$store->getModuleVersions($sku, $lang)', $controller, 'the changelog must be requested in the admin language');
	},
];
