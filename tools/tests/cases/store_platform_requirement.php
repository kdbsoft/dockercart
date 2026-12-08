<?php
/**
 * Add-ons Store platform requirement — `min_docker_cart_version`.
 *
 * An add-on advertises the DockerCart version it needs twice: the store catalog
 * publishes it as the offer param `min_docker_cart_version` (that is the "Min
 * DockerCart Version" badge the admin reads on the add-on page) and the package
 * ships it as install.xml `<minDockerCartVersion>`. Only the second declaration
 * was enforced, and only from a case-sensitive DOM lookup — so an add-on could be
 * installed or updated on a platform older than the one its store page declared.
 *
 * This case guards the shared rule (empty never blocks, the package may raise
 * the catalog's bar but not lower it), the catalog/manifest parsing, and the
 * anchors that make install, update, the batch queue and the UI all use it.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

if (!defined('DIR_STORAGE')) {
	define('DIR_STORAGE', sys_get_temp_dir() . '/dockercart-store-tests/');
}

const STORE_REQUIREMENT_LOCALES = ['en-gb', 'ru-ua', 'uk-ua'];

if (!class_exists('DockercartExtensionStore')) {
	require_once DIR_SYSTEM . 'library/dockercart/extension_store.php';
}

/**
 * Catalog with one add-on that needs a much newer platform, one without any
 * declaration and one whose declaration is below every released version.
 */
function store_requirement_catalog(): string {
	return <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<yml_catalog>
	<shop>
		<offers>
			<offer id="alpha">
				<name>Alpha Add-on</name>
				<param code="version">1.10.0</param>
				<param name="Min DockerCart Version" code="min_docker_cart_version">9.0.0</param>
			</offer>
			<offer id="beta">
				<name>Beta Add-on</name>
				<param code="version">2.0.0</param>
			</offer>
			<offer id="gamma">
				<name>Gamma Add-on</name>
				<param code="version">1.1.0</param>
				<param code="min_docker_cart_version">3.1.0</param>
			</offer>
		</offers>
	</shop>
</yml_catalog>
XML;
}

function store_requirement_library(string $platform_version = '3.65.0'): DockercartExtensionStore {
	$registry = new Registry();
	$registry->set('db', new FakeDb());

	return new DockercartExtensionStore($registry, $platform_version);
}

/**
 * Builds the DOM the controller parses out of a downloaded install.xml.
 */
function store_requirement_manifest(string $inner): \DOMDocument {
	$xml = new \DOMDocument();
	$xml->loadXML('<?xml version="1.0" encoding="UTF-8"?><modification>' . $inner . '</modification>');

	return $xml;
}

return [
	'comparison: a missing requirement never blocks, a newer one always does' => static function (): void {
		Assert::false(DockercartExtensionStore::requiresNewerPlatform('', '3.65.0'), 'an offer without the param stays installable');
		Assert::false(DockercartExtensionStore::requiresNewerPlatform('3.64.0', '3.65.0'), 'an older requirement is satisfied');
		Assert::false(DockercartExtensionStore::requiresNewerPlatform('3.65.0', '3.65.0'), 'the exact version is satisfied');
		Assert::false(DockercartExtensionStore::requiresNewerPlatform('3.65', '3.65.0'), 'partial versions compare by value, not by string');
		Assert::true(DockercartExtensionStore::requiresNewerPlatform('3.66.0', '3.65.0'));
		Assert::true(DockercartExtensionStore::requiresNewerPlatform(' 3.70.0 ', ' 3.65.0 '), 'whitespace is trimmed');
		Assert::true(DockercartExtensionStore::requiresNewerPlatform('3.10.0', '3.9.0'), '3.10 is newer than 3.9, not the string maximum');
		Assert::false(DockercartExtensionStore::requiresNewerPlatform('9.0.0', ''), 'an unknown platform cannot be compared');
	},

	'comparison: the package may raise the catalog bar, never lower it' => static function (): void {
		Assert::same('3.70.0', DockercartExtensionStore::strictestRequirement('3.64.0', '3.70.0'));
		Assert::same('3.70.0', DockercartExtensionStore::strictestRequirement('3.70.0', '3.64.0'));
		Assert::same('3.64.0', DockercartExtensionStore::strictestRequirement('3.64.0', ''));
		Assert::same('3.64.0', DockercartExtensionStore::strictestRequirement('', '3.64.0'));
		Assert::same('', DockercartExtensionStore::strictestRequirement('', '  '), 'no declaration anywhere stays empty');
	},

	'manifest: minDockerCartVersion is found whatever the spelling' => static function (): void {
		Assert::same('3.70.0', DockercartExtensionStore::manifestMinVersion(store_requirement_manifest('<minDockerCartVersion>3.70.0</minDockerCartVersion>')));
		Assert::same('3.70.0', DockercartExtensionStore::manifestMinVersion(store_requirement_manifest('<minDockercartVersion>3.70.0</minDockercartVersion>')), 'a differently cased element must not read as "no requirement"');
		Assert::same('3.70.0', DockercartExtensionStore::manifestMinVersion(store_requirement_manifest('<min_docker_cart_version>3.70.0</min_docker_cart_version>')));
		Assert::same('3.70.0', DockercartExtensionStore::manifestMinVersion(store_requirement_manifest('<MIN_DOCKER_CART_VERSION> 3.70.0 </MIN_DOCKER_CART_VERSION>')), 'the value is trimmed');
		Assert::same('', DockercartExtensionStore::manifestMinVersion(store_requirement_manifest('<name>No requirement</name>')));
		Assert::same('3.70.0', DockercartExtensionStore::manifestMinVersion(store_requirement_manifest('<requires><minDockerCartVersion>3.70.0</minDockerCartVersion></requires>')), 'a nested declaration counts too');
	},

	'catalog: offers expose the requirement and a compatibility flag' => static function (): void {
		$store = store_requirement_library();
		$yml = simplexml_load_string(store_requirement_catalog());

		$offers = $store->getOffers($yml);
		$by_sku = [];

		foreach ($offers as $offer) {
			$by_sku[$offer['sku']] = $offer;
		}

		Assert::same('9.0.0', $by_sku['alpha']['min_version']);
		Assert::same('', $by_sku['beta']['min_version'], 'an offer without the param has no requirement');
		Assert::same('3.1.0', $by_sku['gamma']['min_version']);
		Assert::false($by_sku['alpha']['compatible'], 'the catalog declares alpha incompatible with any released platform');
		Assert::true($by_sku['beta']['compatible']);
		Assert::true($by_sku['gamma']['compatible']);
	},

	'catalog: getOfferMinVersion() answers per SKU from the catalog it is given' => static function (): void {
		$store = store_requirement_library();
		$yml = simplexml_load_string(store_requirement_catalog());

		Assert::same('9.0.0', $store->getOfferMinVersion('alpha', $yml));
		Assert::same('', $store->getOfferMinVersion('beta', $yml));
		Assert::same('', $store->getOfferMinVersion('missing', $yml), 'an add-on outside the catalog declares nothing');
		Assert::same('', $store->getOfferMinVersion('', $yml));
	},

	'queue: update rows carry the requirement so the batch can skip them' => static function (): void {
		$db = new FakeDb();
		$db->pushResult([
			['sku' => 'alpha', 'code' => 'dockercart_alpha', 'name' => 'Alpha', 'installed_version' => '1.9.0'],
			['sku' => 'gamma', 'code' => 'dockercart_gamma', 'name' => 'Gamma', 'installed_version' => '1.0.0'],
		]);

		$register = new Registry();
		$register->set('db', $db);

		$updates = (new DockercartExtensionStore($register, '3.65.0'))->getAvailableUpdates(simplexml_load_string(store_requirement_catalog()));

		Assert::count(2, $updates);
		Assert::same('9.0.0', $updates[0]['min_version']);
		Assert::false($updates[0]['compatible'], 'alpha requires a platform that does not exist yet');
		Assert::same('3.1.0', $updates[1]['min_version']);
		Assert::true($updates[1]['compatible']);
	},

	'controller: install and update both check the catalog before downloading' => static function (): void {
		$controller = repo_file('upload/admin/controller/extension/store.php');

		Assert::same(2, substr_count($controller, 'assertCatalogCompatible($store, $sku)'), 'install() and update() must both gate on the catalog');
		Assert::contains('$catalog_min_version = $this->assertCatalogCompatible($store, $sku);', $controller);
		Assert::contains('strictestRequirement($catalog_min_version', $controller, 'the manifest check must compare the strictest declaration');
		Assert::contains("'min_version' => DockercartExtensionStore::manifestMinVersion(\$xml),", $controller, 'the manifest reader must not depend on the element casing');
		Assert::notContains("version_compare(\$platform_version, \$manifest['min_version'], '<')", $controller, 'no second copy of the comparison rule');

		// Package validation receives the catalog requirement in both flows.
		Assert::same(2, substr_count($controller, 'assertPackageMatches($manifest, $code, $type, $tmp_file, '));
		Assert::same(1, substr_count($controller, 'assertPackageMatches($manifest, $code, $type, $tmp_file, true, $catalog_min_version);'));
		Assert::same(1, substr_count($controller, 'assertPackageMatches($manifest, $code, $type, $tmp_file, false, $catalog_min_version);'));

		// The browser-driven batch only walks rows this platform can install.
		Assert::contains("return !empty(\$update['compatible']);", $controller);
		Assert::contains("\$data['platform_version'] = \$store->platformVersion();", $controller, 'the page compares against the same platform version as the offers');
	},

	'template: cards, license rows and the modal show the requirement' => static function (): void {
		$template = repo_file('upload/admin/view/template/extension/store.twig');

		Assert::contains("{% if offer.state in ['install', 'update'] and not offer.compatible %}", $template, 'a card must not offer an install/update it cannot run');
		Assert::contains("{% elseif license.update_available %}", $template, 'the license row shows the requirement instead of the update button');
		Assert::contains('id="store-modal-requirement"', $template);
		Assert::contains('requiresPlatformText(data.min_version, data.platform_version)', $template);
		Assert::contains('$modalRequirement.html(\'\').hide();', $template, 'the notice must be reset between add-ons');
		Assert::contains('if (!blocked) {', $template, 'the modal buttons stay hidden for an incompatible add-on');
	},

	'locales: the requirement labels exist in every store locale' => static function (): void {
		foreach (STORE_REQUIREMENT_LOCALES as $locale) {
			$language = read_language_file(REPO_ROOT . '/upload/admin/language/' . $locale . '/extension/store.php');

			foreach (['text_requires_platform', 'text_requires_platform_short'] as $key) {
				Assert::true(isset($language[$key]) && trim((string)$language[$key]) !== '', $locale . ' misses ' . $key);
			}

			Assert::same(2, substr_count((string)$language['text_requires_platform'], '%s'), $locale . ' text_requires_platform needs the required and current slots');
			Assert::contains('%s', (string)$language['text_requires_platform_short'], $locale . ' text_requires_platform_short needs the required slot');
		}
	},
];
