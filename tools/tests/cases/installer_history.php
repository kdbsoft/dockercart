<?php
/**
 * Manual installer history excludes Add-ons Store installs.
 *
 * A store install downloads the same `.ocmod.zip` a manual upload carries and
 * deliberately registers it in the shared `oc_extension_install` table (with
 * its `oc_extension_path` / `oc_modification` rows) so the package can be
 * rolled back and uninstalled. That made every store module show up in the
 * manual installer's "Install History" — a list of zip uploads — even though
 * it is managed from the store page.
 *
 * The fix is presentational, not structural: the history queries exclude the
 * installs linked from `oc_dockercart_extension_meta` with `source = 'store'`,
 * while the registry row itself keeps being written. This case pins both
 * halves — the exclusion (list and total, so pagination cannot drift) and the
 * store still creating the row it needs for uninstall.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * Loads the admin setting/extension model over a fake DB.
 */
function installer_history_model(FakeDb $db): ModelSettingExtension {
	$expected_file = DIR_APPLICATION . 'model/setting/extension.php';

	if (!class_exists('ModelSettingExtension', false)) {
		require_once $expected_file;
	}

	$loaded_file = (new ReflectionClass('ModelSettingExtension'))->getFileName();

	if ($loaded_file === false || realpath($loaded_file) !== realpath($expected_file)) {
		throw new SkippedTest('ModelSettingExtension was already loaded from another tree: ' . (string)$loaded_file);
	}

	$registry = new Registry();
	$registry->set('db', $db);

	return new ModelSettingExtension($registry);
}

return [
	'history list excludes store-linked installs and keeps order/limit' => static function (): void {
		$db = new FakeDb();
		$db->pushResult([
			['extension_install_id' => 7, 'filename' => 'manual.ocmod.zip', 'date_added' => '2026-01-02 03:04:05'],
		]);

		$model = installer_history_model($db);

		Assert::same(
			[['extension_install_id' => 7, 'filename' => 'manual.ocmod.zip', 'date_added' => '2026-01-02 03:04:05']],
			$model->getExtensionInstalls(-5, 0),
			'rows from the query are returned unchanged'
		);
		Assert::count(1, $db->queries);

		$sql = $db->queries[0];

		Assert::contains("NOT EXISTS (SELECT 1 FROM `oc_dockercart_extension_meta` AS `meta` WHERE `meta`.`extension_install_id` = `ei`.`extension_install_id` AND `meta`.`source` = 'store')", $sql, 'only store-linked install ids are hidden');
		Assert::contains('ORDER BY `ei`.`date_added` DESC', $sql, 'history stays newest-first');
		Assert::contains('LIMIT 0,10', $sql, 'start/limit clamping is unchanged');
	},

	'history total uses the same exclusion as the list' => static function (): void {
		$db = new FakeDb();
		$db->pushResult([['total' => 3]]);

		$model = installer_history_model($db);

		Assert::same(3, $model->getTotalExtensionInstalls());
		Assert::count(1, $db->queries);

		// The pagination total must describe the same row set as the list —
		// filtering only one of them shows phantom pages in the history.
		Assert::contains("NOT EXISTS (SELECT 1 FROM `oc_dockercart_extension_meta` AS `meta` WHERE `meta`.`extension_install_id` = `ei`.`extension_install_id` AND `meta`.`source` = 'store')", $db->queries[0], 'the total counts the same filtered set the pagination renders');
	},

	'store installs keep registering their install row for uninstall/rollback' => static function (): void {
		$source = repo_file('upload/admin/controller/extension/store.php');

		Assert::contains("addExtensionInstall(\$sku . '_' . \$current_version['version'] . '.ocmod.zip')", $source, 'store install still creates the shared registry row');
		Assert::contains("'store', \$extension_install_id", $source, 'the meta row still links back to that install id as a store install');
	},
];
