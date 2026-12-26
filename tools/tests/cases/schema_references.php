<?php
/**
 * Schema references: the code must not query tables that no longer exist in
 * the generated schema (docker/mysql/init.sql), and every inline/module
 * installer CREATE TABLE must carry the same columns as the schema.
 *
 * Regression: ModelLocalisationLanguage::addLanguage() still copied rows into
 * oc_filter_description / oc_filter_group_description after those tables were
 * dropped by 20260529_remove_core_filter_tables.sql, so adding a language
 * crashed with a 500 after partially inserting it. The dead report/activity
 * model likewise queried a never-existing oc_affiliate_activity table.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

return array(
	'schema references: every DB_PREFIX table literal exists in init.sql' => static function (): void {
		$init = repo_file('docker/mysql/init.sql');
		preg_match_all('/CREATE TABLE `oc_([a-z0-9_]+)`/', $init, $matches);
		$tables = array_flip($matches[1]);

		$references = 0;

		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(REPO_ROOT . '/upload', FilesystemIterator::SKIP_DOTS)) as $file) {
			if (!$file->isFile() || $file->getExtension() !== 'php') {
				continue;
			}

			$source = (string)file_get_contents($file->getPathname());
			preg_match_all('/DB_PREFIX\s*\.\s*["\']([a-z0-9_]+)/', $source, $found);

			foreach (array_unique($found[1]) as $table) {
				$references++;

				Assert::true(
					isset($tables[$table]),
					$file->getPathname() . ' references missing table oc_' . $table
				);
			}
		}

		Assert::true($references > 100, 'the table scan must find the application tables');
	},

	'schema references: inline installer schemas include every schema column' => static function (): void {
		$init = repo_file('docker/mysql/init.sql');
		$schema = array();

		preg_match_all('/CREATE TABLE `oc_([a-z0-9_]+)` \((.*?)\n\) ENGINE=/s', $init, $matches, PREG_SET_ORDER);

		foreach ($matches as $match) {
			$columns = array();

			foreach (explode("\n", $match[2]) as $line) {
				if (preg_match('/^\s*`([^`]+)`\s+/', $line, $column)) {
					$columns[] = $column[1];
				}
			}

			$schema[$match[1]] = $columns;
		}

		$definitions = 0;

		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(REPO_ROOT . '/upload', FilesystemIterator::SKIP_DOTS)) as $file) {
			if (!$file->isFile() || !in_array($file->getExtension(), array('php', 'sql'), true)) {
				continue;
			}

			$source = (string)file_get_contents($file->getPathname());
			preg_match_all(
				'/CREATE TABLE(?: IF NOT EXISTS)?\s+(?:`oc_|`"\s*\.\s*DB_PREFIX\s*\.\s*")([a-z0-9_]+)`\s*\((.*?)\)\s*ENGINE/s',
				$source,
				$creates,
				PREG_SET_ORDER
			);

			foreach ($creates as $create) {
				$table = $create[1];
				$definitions++;

				Assert::true(isset($schema[$table]), $file->getPathname() . ' defines unknown table oc_' . $table);

				$columns = array();

				foreach (explode("\n", $create[2]) as $line) {
					if (preg_match('/^\s*`([^`]+)`\s+/', $line, $column)) {
						$columns[] = $column[1];
					}
				}

				$missing = array_diff($schema[$table], $columns);

				Assert::same(
					array(),
					array_values($missing),
					$file->getPathname() . ' creates oc_' . $table . ' without current column(s)'
				);
			}
		}

		Assert::true($definitions > 5, 'the schema scan must find the installer CREATE TABLE statements');
	},
);
