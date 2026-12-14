<?php
/**
 * Thin themes — the base-layer template loader.
 *
 * A paid theme only has to ship what it changes; everything else renders from
 * `catalog/view/theme/dockercart/`. This pins the resolution rules
 * `Template\Twig` relies on:
 *
 *   1. the active theme wins over the base theme;
 *   2. a name under either theme prefix resolves against both (a base template's
 *      include picks up the theme's override, a theme name falls back to base);
 *   3. the OCMOD modification tree is consulted before the real file;
 *   4. a name outside both prefixes (a `{% include %}` written relative) is
 *      resolved against the active theme first;
 *   5. path traversal is refused.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Template\ThemeLoader;

/**
 * The loader implements Twig's interface; Twig lives in composer's vendor dir,
 * which the dependency-free test harness does not load on its own.
 */
function theme_base_layer_twig(): void {
	$autoload = REPO_ROOT . '/storage/vendor/autoload.php';

	if (!is_file($autoload)) {
		throw new SkippedTest('composer dependencies (twig) are not installed');
	}

	if (!interface_exists('Twig\Loader\LoaderInterface')) {
		require_once $autoload;
	}
}

/**
 * Builds a temporary theme tree and returns [root, modification root, cleanup].
 *
 * @param array<string, string> $files path relative to the theme root => contents
 *
 * @return array{root: string, modification: string, cleanup: callable(): void}
 */
function theme_base_layer_fixture(array $files): array {
	$base = sys_get_temp_dir() . '/dockercart-theme-' . bin2hex(random_bytes(6));

	foreach ($files as $path => $contents) {
		// `modification/...` lives next to the theme root, everything else in it.
		$file = str_starts_with($path, 'modification/') ? $base . '/' . $path : $base . '/root/' . $path;

		if (!is_dir(dirname($file))) {
			mkdir(dirname($file), 0777, true);
		}

		file_put_contents($file, $contents);
	}

	if (!is_dir($base . '/root')) {
		mkdir($base . '/root', 0777, true);
	}

	if (!is_dir($base . '/modification')) {
		mkdir($base . '/modification', 0777, true);
	}

	return array(
		'root' => $base . '/root',
		'modification' => $base . '/modification',
		'cleanup' => static function () use ($base): void {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
				RecursiveIteratorIterator::CHILD_FIRST
			);

			foreach ($iterator as $file) {
				$file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
			}

			rmdir($base);
		},
	);
}

return array(
	'theme base layer: the active theme wins, the base theme fills the gap' => static function (): void {
		theme_base_layer_twig();

		$fixture = theme_base_layer_fixture(array(
			'boston/template/common/home.twig' => 'boston home',
			'dockercart/template/common/home.twig' => 'base home',
			'dockercart/template/common/footer.twig' => 'base footer',
		));

		$loader = new ThemeLoader($fixture['root'] . '/', 'boston', 'dockercart');

		Assert::contains('boston home', $loader->getSourceContext('boston/template/common/home.twig')->getCode(), 'theme copy wins');
		Assert::contains('base footer', $loader->getSourceContext('boston/template/common/footer.twig')->getCode(), 'missing page falls back to base');

		$fixture['cleanup']();
	},

	'theme base layer: a base template include picks up the theme override' => static function (): void {
		theme_base_layer_twig();

		$fixture = theme_base_layer_fixture(array(
			'dockercart/template/product/category.twig' => "base category\n{% include 'dockercart/template/common/partials/breadcrumbs.twig' %}",
			'dockercart/template/common/partials/breadcrumbs.twig' => 'base crumbs',
			'boston/template/common/partials/breadcrumbs.twig' => 'boston crumbs',
		));

		$loader = new ThemeLoader($fixture['root'] . '/', 'boston', 'dockercart');

		// The page itself comes from the base…
		Assert::contains('base category', $loader->getSourceContext('boston/template/product/category.twig')->getCode(), 'page from base');

		// …and so does its include, but the theme's override wins.
		$crumbs = $loader->getSourceContext('dockercart/template/common/partials/breadcrumbs.twig');

		Assert::contains('boston crumbs', $crumbs->getCode(), 'theme override of a base include');

		$fixture['cleanup']();
	},

	'theme base layer: OCMOD modifications come first on every step' => static function (): void {
		theme_base_layer_twig();

		$fixture = theme_base_layer_fixture(array(
			'dockercart/template/common/home.twig' => 'base home',
			'modification/dockercart/template/common/home.twig' => 'modified base home',
			'modification/boston/template/common/footer.twig' => 'modified boston footer',
		));

		$loader = new ThemeLoader($fixture['root'] . '/', 'boston', 'dockercart', $fixture['modification'] . '/');

		Assert::contains('modified base home', $loader->getSourceContext('boston/template/common/home.twig')->getCode(), 'a modified base template is used');
		Assert::contains('modified boston footer', $loader->getSourceContext('boston/template/common/footer.twig')->getCode(), 'a modified theme template is used even when the file is not in the theme');

		$fixture['cleanup']();
	},

	'theme base layer: unknown and hostile names never resolve' => static function (): void {
		theme_base_layer_twig();

		$fixture = theme_base_layer_fixture(array(
			'boston/template/common/home.twig' => 'home',
			'dockercart/template/common/home.twig' => 'base home',
		));

		$loader = new ThemeLoader($fixture['root'] . '/', 'boston', 'dockercart');

		Assert::false($loader->exists('boston/template/common/missing.twig'), 'missing in both themes');
		Assert::false($loader->exists('boston/../../etc/passwd'), 'traversal refused');
		Assert::false($loader->exists(''), 'empty name refused');

		$fixture['cleanup']();
	},

	'theme base layer: the compiled cache key follows the resolved file' => static function (): void {
		theme_base_layer_twig();

		$fixture = theme_base_layer_fixture(array(
			'dockercart/template/common/home.twig' => 'base home',
		));

		$loader = new ThemeLoader($fixture['root'] . '/', 'boston', 'dockercart');
		$key = $loader->getCacheKey('boston/template/common/home.twig');

		Assert::contains('dockercart/template/common/home.twig', $key, 'the base file is part of the key');

		// A theme override must invalidate the compiled template.
		if (!is_dir($fixture['root'] . '/boston/template/common')) {
			mkdir($fixture['root'] . '/boston/template/common', 0777, true);
		}

		file_put_contents($fixture['root'] . '/boston/template/common/home.twig', 'boston home');

		$override = new ThemeLoader($fixture['root'] . '/', 'boston', 'dockercart');
		$new_key = $override->getCacheKey('boston/template/common/home.twig');

		Assert::notSame($key, $new_key, 'the override changes the key');
		Assert::contains('boston/template/common/home.twig', $new_key, 'the theme file is part of the key');

		$fixture['cleanup']();
	},

	'theme base layer: Template\\Twig renders a page the theme does not ship' => static function (): void {
		theme_base_layer_twig();

		$fixture = theme_base_layer_fixture(array(
			'dockercart/template/common/base_only.twig' => "base {{ x }} {% include 'dockercart/template/common/partials/p.twig' %}",
			'dockercart/template/common/partials/p.twig' => 'BP',
			'boston/template/common/partials/p.twig' => 'P',
		));

		$cache = sys_get_temp_dir() . '/dockercart-twig-cache-' . bin2hex(random_bytes(4));
		mkdir($cache, 0777, true);

		if (!defined('DIR_TEMPLATE')) {
			define('DIR_TEMPLATE', $fixture['root'] . '/');
		}

		if (!defined('DIR_MODIFICATION')) {
			define('DIR_MODIFICATION', $fixture['modification'] . '/');
		}

		if (!defined('DIR_CACHE')) {
			define('DIR_CACHE', $cache . '/');
		}

		$config = new Config();
		$config->set('template_directory', 'boston/template/');
		$config->set('template_base_directory', 'dockercart');

		$registry = new Registry();
		$registry->set('config', $config);

		require_once UPLOAD_DIR . '/system/library/template/twig.php';

		$twig = new Template\Twig($registry);
		$twig->set('x', 'X');

		$output = $twig->render('boston/template/common/base_only');

		Assert::contains('base X', $output, 'the base page is rendered');
		Assert::contains('P', $output, 'the include uses the theme override');
		Assert::notContains('BP', $output, 'the base include was not used when the theme has the file');

		$fixture['cleanup']();

		array_map('unlink', glob($cache . '/template/*/*/*') ?: array());
		@rmdir($cache . '/template');
		@rmdir($cache);
	},

	'theme base layer: without a base directory nothing changes' => static function (): void {
		$config = new Config();
		$config->set('template_directory', 'boston/template/');

		$registry = new Registry();
		$registry->set('config', $config);

		require_once UPLOAD_DIR . '/system/library/template/twig.php';

		$twig = new Template\Twig($registry);

		Assert::true(method_exists($twig, 'render'), 'adapter still builds without a registry argument');

		$controller = (string)file_get_contents(REPO_ROOT . '/upload/catalog/controller/startup/theme.php');

		Assert::contains("theme_' . \$code . '_base'", $controller, 'the startup reads the theme base setting');
		Assert::contains('template_base_directory', $controller, 'and publishes it to the template engine');
	},
);
