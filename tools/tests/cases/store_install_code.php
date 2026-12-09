<?php
/**
 * Add-ons Store install — the extension code a package must declare.
 *
 * The installer used to derive the expected code from the SKU alone
 * (`'dockercart_' . $sku`), which is the add-on convention and the only one it
 * knew. A theme's code is its template directory and controller name, so it
 * equals the SKU (`boston` → `catalog/view/theme/boston/` +
 * `controller/extension/theme/boston.php`), and the first published theme could
 * not be installed at all: "The package declares extension code "boston" but the
 * store item expects "dockercart_boston"."
 *
 * This case guards both accepted forms, the refusal of a foreign package, and
 * the anchors that keep install() and the license rows on the same code.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

if (!class_exists('DockercartExtensionStore')) {
	require_once DIR_SYSTEM . 'library/dockercart/extension_store.php';
}

return [
	'add-on: the SKU keeps its dockercart_ prefix and the bare form is accepted too' => static function (): void {
		Assert::same(['dockercart_faq', 'faq'], DockercartExtensionStore::expectedCodes('dockercart_faq'));

		Assert::same('dockercart_faq', DockercartExtensionStore::resolvePackageCode('dockercart_faq', 'dockercart_faq'));

		// The bare form is the same SKU spelled without the prefix, not another item.
		Assert::same('faq', DockercartExtensionStore::resolvePackageCode('dockercart_faq', 'faq'));
	},

	'theme: the code is the template directory name and equals the SKU' => static function (): void {
		Assert::same(['dockercart_boston', 'boston'], DockercartExtensionStore::expectedCodes('boston'));

		Assert::same('boston', DockercartExtensionStore::resolvePackageCode('boston', 'boston'));

		// A theme may also be packaged with the prefixed code — the theme tree
		// check in module-packager.php decides which one is real.
		Assert::same('dockercart_boston', DockercartExtensionStore::resolvePackageCode('boston', 'dockercart_boston'));
	},

	'a package that belongs to another SKU is refused' => static function (): void {
		// The canonical code comes back instead of the package's, so
		// assertPackageMatches() reports the mismatch it expected.
		Assert::same('dockercart_faq', DockercartExtensionStore::resolvePackageCode('dockercart_faq', 'dockercart_gdpr'));
		Assert::same('dockercart_boston', DockercartExtensionStore::resolvePackageCode('boston', 'dockercart_gdpr'));
		Assert::same('dockercart_faq', DockercartExtensionStore::resolvePackageCode('dockercart_faq', ''));
	},

	'an unusable SKU resolves to nothing instead of a broken code' => static function (): void {
		Assert::same([], DockercartExtensionStore::expectedCodes(''));
		Assert::same([], DockercartExtensionStore::expectedCodes('bad sku!'));
		Assert::same('', DockercartExtensionStore::resolvePackageCode('bad sku!', 'bad sku!'));
	},

	'install() resolves the code from the manifest, then validates the package' => static function (): void {
		$source = repo_file('upload/admin/controller/extension/store.php');

		Assert::contains(
			'$code = DockercartExtensionStore::resolvePackageCode($sku, $manifest[\'code\']);',
			$source,
			'install() must derive the expected code from the downloaded manifest'
		);

		$expected_assert = '$this->assertPackageMatches($manifest, $code, $type, $tmp_file, true';

		Assert::contains($expected_assert, $source, 'the package must still be validated against the store item');

		Assert::true(
			strpos($source, 'resolvePackageCode($sku, $manifest') < strpos($source, $expected_assert),
			'assertPackageMatches() must run on the resolved code, not before it'
		);

		// The forced prefix may only survive as the not-installed fallback of
		// activateLicense(); install() must never build the code that way again.
		Assert::same(1, substr_count($source, "'dockercart_' . preg_replace('/^dockercart_/', '', \$sku)"), 'only the activateLicense() fallback may derive the code from the SKU');
	},

	'license rows use the code the install wrote' => static function (): void {
		$controller = repo_file('upload/admin/controller/extension/store.php');

		Assert::contains('// Prefer the code the install wrote', $controller, 'activateLicense() must not file a theme key under dockercart_<sku>');
		Assert::contains('$meta[\'code\'] ??', $controller, 'activateLicense() must fall back to the installed meta code');

		$library = repo_file('upload/system/library/dockercart/extension_store.php');

		Assert::contains('$module_code = $meta[\'code\'] ??', $library, 'the offers list must look up the local license by the installed code');
	},
];
