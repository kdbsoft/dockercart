<?php
/**
 * Every layout (and module instance) belongs to exactly one theme.
 *
 * `oc_layout.theme = ''` used to mean "shared by every theme": the storefront
 * fell back to those rows, admin selectors merged them in by name and the
 * Add-layout dialog offered a `Shared (all themes)` option. The concept was
 * removed: the platform default theme (`dockercart`, Resolver::DEFAULT_THEME)
 * owns what the shared set used to cover, the 20261222 migration re-homes the
 * legacy rows and this case fails the build when a shared-layout code path
 * creeps back in.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

return array(
	'the storefront resolves one theme only' => static function (): void {
		$source = repo_file('upload/catalog/model/design/layout.php');

		Assert::contains("AND l.theme = '", $source, 'the route lookup matches the active theme');
		Assert::contains('ORDER BY lr.route DESC LIMIT 1', $source, 'the legacy tie-break is the only ordering');
		Assert::notContains("l.theme = ''", $source, 'no shared fallback in the route lookup');
		Assert::notContains('(l.theme <> \'\')', $source, 'no theme-beats-shared precedence in the route lookup');
	},

	'the resolver defaults to the platform theme and matches themes strictly' => static function (): void {
		$source = repo_file('upload/system/library/dockercart/layout/resolver.php');

		Assert::contains("public const DEFAULT_THEME = 'dockercart';", $source, 'the default theme is a named constant');
		Assert::contains('return $directory !== \'\' ? $directory : self::DEFAULT_THEME;', $source, 'an unresolved theme reads the platform default');
		Assert::contains('return $layout_theme === $theme;', $source, 'layout ownership is a strict theme match');
	},

	'the admin model never stores an unowned layout' => static function (): void {
		$source = repo_file('upload/admin/model/design/layout.php');

		Assert::contains('return \\Dockercart\\Layout\\Resolver::DEFAULT_THEME;', $source, 'themeDirectoryForStore defaults to the platform theme');
		Assert::contains('$theme = $this->themeDirectoryForStore(0);', $source, 'addLayout re-homes an unset theme into the active composition');
	},

	'the options offer one theme and keep a foreign selection' => static function (): void {
		$source = repo_file('upload/system/library/dockercart/layout/options.php');

		Assert::contains('if ($layout_theme !== $theme) {', $source, 'another theme\'s layout is hidden');
		Assert::notContains('nameKey', $source, 'the shared-name dedupe is gone');
	},

	'the store copier binds the new store\'s theme, not the shared set' => static function (): void {
		$source = repo_file('upload/admin/model/setting/store.php');

		Assert::contains('themeDirectoryForStore(0, $theme_code)', $source, 'the copy resolves the posted theme');
		Assert::contains("AND l.theme = '", $source, 'the copy is scoped to that theme');
		Assert::notContains("l.theme = ''", $source, 'no shared rows are copied');
		Assert::notContains('theme IS NULL', $source, 'no untagged rows are copied');
	},

	'the migration re-homes the legacy rows and stops offering \'\' as a theme' => static function (): void {
		$sql = (string) file_get_contents(REPO_ROOT . '/docker/mysql/migrations/20261222_no_shared_layouts.sql');
		$php_path = REPO_ROOT . '/docker/mysql/migrations/20261222_no_shared_layouts.php';

		Assert::contains('ALTER COLUMN `theme` SET DEFAULT \'dockercart\'', $sql, 'oc_layout.theme defaults to the platform theme');
		Assert::contains('ALTER COLUMN `scheme_theme` SET DEFAULT \'dockercart\'', $sql, 'oc_module.scheme_theme defaults to the platform theme');
		Assert::true(is_file($php_path), 'the data migration exists');

		$php = (string) file_get_contents($php_path);

		Assert::contains("WHERE `theme` = ''", $php, 'it finds the shared layouts');
		Assert::contains("WHERE `scheme_theme` = ''", $php, 'it finds the untagged instances');
	},

	'no layout or instance SQL in upload/ treats \'\' as a theme' => static function (): void {
		$forbidden = array(
			'/l\.theme = \'\'/',
			'/l\.theme <> \'\'/',
			'/l\.theme IS NULL/',
			'/scheme_theme = \'\'/',
		);

		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(UPLOAD_DIR, FilesystemIterator::SKIP_DOTS));
		$offenders = array();

		foreach ($iterator as $file) {
			if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php') {
				continue;
			}

			$source = (string) file_get_contents($file->getPathname());

			foreach ($forbidden as $pattern) {
				if (preg_match($pattern, $source)) {
					$offenders[] = str_replace(REPO_ROOT . '/', '', $file->getPathname()) . ' matches ' . $pattern;
				}
			}
		}

		Assert::same(array(), $offenders, 'the shared-layout SQL vocabulary must not come back: ' . implode('; ', $offenders));
	},
);
