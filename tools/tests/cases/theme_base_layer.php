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

/**
 * A PHP script that runs startup/theme the way the catalog app does: only the
 * catalog constants are defined — in particular no DIR_CATALOG, which exists for
 * upload/admin/config.php and above only.
 *
 * Arguments: catalog app root, system dir, JSON scenario list (one config map
 * per run), the controller file. Prints {dir_catalog_defined, scenarios[]}.
 */
function theme_startup_probe_source(): string {
	return <<<'PROBE'
<?php
declare(strict_types=1);

define('DIR_APPLICATION', rtrim($argv[1], '/') . '/');
define('DIR_SYSTEM', rtrim($argv[2], '/') . '/');

$scenarios = json_decode((string)$argv[3], true);

require DIR_SYSTEM . 'engine/registry.php';
require DIR_SYSTEM . 'library/config.php';
require DIR_SYSTEM . 'engine/controller.php';
require DIR_SYSTEM . 'library/dockercart/layout/route_config.php';
require DIR_SYSTEM . 'library/dockercart/theme/report.php';
require DIR_SYSTEM . 'library/dockercart/theme/scheme.php';
require $argv[4];

$out = array('dir_catalog_defined' => defined('DIR_CATALOG'), 'scenarios' => array());

foreach ($scenarios as $settings) {
	$config = new Config();

	foreach ($settings as $key => $value) {
		$config->set($key, $value);
	}

	$registry = new Registry();
	$registry->set('config', $config);

	(new ControllerStartupTheme($registry))->index();

	$out['scenarios'][] = array(
		'template_directory'      => $config->get('template_directory'),
		'template_base_directory' => $config->get('template_base_directory'),
	);
}

echo json_encode($out);
PROBE;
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

	/**
	 * `startup/theme` is registered by system/config/catalog.php only, so it runs
	 * in the catalog app — where DIR_CATALOG (defined for upload/admin/config.php
	 * and above) does not exist. Reading it there is an immediate 500 on every
	 * storefront route; in the 3.71.0 pre-action order it also ran before
	 * startup/error, so nothing reached storage/logs/error.log.
	 *
	 * In-process the bootstrap defines both constants (with DIR_APPLICATION being
	 * admin/), so this runs the controller in a subprocess that refuses to define
	 * DIR_CATALOG and points DIR_APPLICATION at a catalog-shaped tree.
	 */
	'theme base layer: startup/theme runs on catalog constants only' => static function (): void {
		$pre_actions = (string)file_get_contents(UPLOAD_DIR . '/system/config/catalog.php');
		$error_at = strpos($pre_actions, "'startup/error'");
		$theme_at = strpos($pre_actions, "'startup/theme'");

		Assert::notSame(false, $error_at, "catalog pre-actions register 'startup/error'");
		Assert::notSame(false, $theme_at, "catalog pre-actions register 'startup/theme'");
		Assert::true($error_at < $theme_at, 'startup/error installs the fatal logger before startup/theme can fail');

		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(UPLOAD_DIR . '/catalog', FilesystemIterator::SKIP_DOTS));

		foreach ($files as $file) {
			if (!$file->isFile() || $file->getExtension() !== 'php') {
				continue;
			}

			// Token-level: a comment may name the constant, only code may read it.
			foreach (token_get_all((string)file_get_contents($file->getPathname())) as $token) {
				if (is_array($token) && $token[0] === T_STRING && $token[1] === 'DIR_CATALOG') {
					Assert::true(false, str_replace(UPLOAD_DIR . '/', '', $file->getPathname()) . ':' . $token[2] . ' reads DIR_CATALOG, which the catalog app does not define');
				}
			}
		}

		$fixture = theme_base_layer_fixture(array(
			// A theme that overrides nothing and declares no base. The document
			// still has to be valid: Scheme::read refuses an incomplete one.
			'view/theme/dockercart/scheme.json' => '{"version":1,"theme":"dockercart","base":"","name":{"en-gb":"DockerCart"},"layout":[{"key":"home","name":{"en-gb":"Home"},"routes":["common/home"]}]}',
			// A thin theme copied without running its install().
			'view/theme/thin/scheme.json' => '{"version":1,"theme":"thin","base":"dockercart","name":{"en-gb":"Thin"},"layout":[{"key":"home","name":{"en-gb":"Home"},"routes":["common/home"]}]}',
			// A theme with no scheme file at all.
			'view/theme/noscheme/template/common/home.twig' => 'home',
		));

		$probe = sys_get_temp_dir() . '/dockercart-startup-theme-' . bin2hex(random_bytes(6)) . '.php';

		file_put_contents($probe, theme_startup_probe_source());

		$scenarios = array(
			// The exact crash path of 3.71.0: no theme_<code>_base row, so the
			// scheme file is read on every request.
			array('config_theme' => 'default', 'theme_default_directory' => 'dockercart'),
			// A thin theme that ships its base in scheme.json only.
			array('config_theme' => 'default', 'theme_default_directory' => 'thin'),
			// The setting written by the theme's install() wins, no file needed.
			array('config_theme' => 'default', 'theme_default_directory' => 'noscheme', 'theme_default_base' => 'dockercart'),
			// Neither a setting nor a scheme file.
			array('config_theme' => 'default', 'theme_default_directory' => 'noscheme'),
		);

		$output = array();
		$status = 0;

		exec(
			escapeshellarg(PHP_BINARY)
			. ' ' . escapeshellarg($probe)
			. ' ' . escapeshellarg($fixture['root'])
			. ' ' . escapeshellarg(UPLOAD_DIR . '/system')
			. ' ' . escapeshellarg((string)json_encode($scenarios))
			. ' ' . escapeshellarg(UPLOAD_DIR . '/catalog/controller/startup/theme.php')
			. ' 2>&1',
			$output,
			$status
		);

		$raw = implode("\n", $output);

		@unlink($probe);
		$fixture['cleanup']();

		Assert::same(0, $status, 'startup/theme ran under catalog constants: ' . $raw);

		$result = json_decode($raw, true);

		Assert::true(is_array($result), 'the probe printed its result: ' . $raw);
		Assert::false($result['dir_catalog_defined'] ?? true, 'the probe reproduced the catalog app, which has no DIR_CATALOG');
		Assert::count(4, $result['scenarios'], 'one result per scenario');

		Assert::same('dockercart/template/', $result['scenarios'][0]['template_directory'], 'the template directory is published');
		Assert::same(null, $result['scenarios'][0]['template_base_directory'], 'a scheme without a base keeps the single-directory path');

		Assert::same('dockercart', $result['scenarios'][1]['template_base_directory'], 'the scheme file is the fallback for a theme copied without install()');
		Assert::same('dockercart', $result['scenarios'][2]['template_base_directory'], 'the theme setting is honoured without a scheme file');
		Assert::same(null, $result['scenarios'][3]['template_base_directory'], 'no base anywhere publishes nothing');
	},
);
