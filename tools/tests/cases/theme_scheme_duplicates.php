<?php
/**
 * Theme scheme — legacy rows are adopted, never duplicated.
 *
 * A row re-homed by `20261222_no_shared_layouts` has `scheme_key = ''`; the
 * first activation of its theme must claim it (layout route signature, instance
 * code/name/placement) instead of creating a duplicate scheme set. Databases
 * that already applied before adoption merged the duplicate set through the
 * `20261223_retire_legacy_scheme_duplicates` data migration.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

return array(
	'theme duplicates: the repository exposes unclaimed rows and claims them' => static function (): void {
		$repository = repo_file('upload/system/library/dockercart/theme/repository.php');

		foreach (array('public function unclaimedLayouts(string $theme): array', 'public function unclaimedModules(string $theme): array', 'public function claimLayout(int $layout_id, string $scheme_key): void', 'public function claimModule(int $module_id, string $scheme_key): void') as $method) {
			Assert::contains($method, $repository, 'repository contract: ' . $method);
		}

		$adapters = array(
			'upload/admin/model/design/theme_scheme.php' => array('unclaimedLayouts', 'unclaimedModules', 'claimLayout', 'claimModule'),
			'upload/admin/model/design/layout.php' => array('claimSchemeKey'),
			'upload/admin/model/setting/module.php' => array('claimSchemeKey'),
		);

		foreach ($adapters as $file => $methods) {
			$source = repo_file($file);

			foreach ($methods as $method) {
				Assert::contains('function ' . $method, $source, $file . ' implements ' . $method);
			}
		}

		Assert::contains("cache->delete('layout')", repo_file('upload/admin/model/design/layout.php'), 'claiming a layout invalidates the layout cache');
		Assert::contains("cache->delete('module')", repo_file('upload/admin/model/setting/module.php'), 'claiming an instance invalidates the module cache');
	},

	'theme duplicates: the importer matches and claims legacy rows before planning' => static function (): void {
		$importer = repo_file('upload/system/library/dockercart/theme/importer.php');

		Assert::contains('$legacy = $this->legacyClaims($theme, $document);', $importer, 'legacy claims are resolved before planning');
		Assert::contains('$universal[(int)$module_id] = (string)$key;', $importer, 'claimed instances map into the inverse snapshot state');
		Assert::contains("'legacy_layouts' => \$legacy['layouts']", $importer, 'layout claims reach the plan');
		Assert::contains("'legacy_instances' => \$legacy['instances']", $importer, 'instance claims reach the plan');
		Assert::contains('$this->repository->claimLayout((int)$entry[\'id\'], (string)$key);', $importer, 'the layout claim is written on execute');
		Assert::contains('$this->repository->claimModule((int)$entry[\'id\'], (string)$key);', $importer, 'the instance claim is written on execute');
		Assert::contains('$candidate_routes !== $routes', $importer, 'layout matching uses the route signature');
		Assert::contains('array_intersect_key($doc_names, self::moduleNameSet($module_candidates[$module_id]))', $importer, 'same-code instances discriminate by localized names');
	},

	'theme duplicates: the cleanup migration merges legacy pairs into the scheme rows' => static function (): void {
		$sql = REPO_ROOT . '/docker/mysql/migrations/20261223_retire_legacy_scheme_duplicates.sql';
		$php_path = REPO_ROOT . '/docker/mysql/migrations/20261223_retire_legacy_scheme_duplicates.php';

		Assert::true(is_file($sql), 'cleanup migration SQL exists');
		Assert::true(is_file($php_path), 'cleanup data migration exists');

		$php = (string)file_get_contents($php_path);

		Assert::contains('$scheme_by_theme_signature', $php, 'scheme rows are indexed by theme and route signature');
		Assert::contains("WHERE `layout_id` = ", $php, 'legacy layout module rows are collected');
		Assert::contains("foreach (array('product_to_layout', 'category_to_layout', 'information_to_layout') as \$table)", $php, 'all entity assignment tables are repointed');
		Assert::contains("UPDATE `{\$prefix}{\$table}` SET `layout_id` =", $php, 'entity assignments move to the scheme layout');
		Assert::contains("UPDATE `{\$prefix}setting` SET `value` =", $php, 'config_layout_id moves to the scheme layout');
		Assert::contains("DELETE FROM `{\$prefix}layout` WHERE `layout_id` =", $php, 'legacy duplicate layout rows are deleted');
		Assert::contains("AND `scheme_key` = '' AND `scheme_theme` <> ''", $php, 'only unclaimed unplaced module instances are deleted');
		Assert::contains('$db->begin_transaction();', $php, 'the merge runs in one transaction');
		Assert::contains('$db->rollback();', $php, 'failures roll back');
		Assert::contains("nothing to do", $php, 'a clean database is a no-op');
	},
);
