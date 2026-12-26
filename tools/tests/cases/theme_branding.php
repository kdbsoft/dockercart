<?php
/**
 * Theme branding resolver (`Dockercart\Theme\Branding`).
 *
 * The theme settings are the single source of logos and favicon for the
 * storefront, emails, admin favicon and builders. The resolver must:
 *  - return a relative path only when the setting is set and the file exists;
 *  - never let the dark logo fall back to the light artwork;
 *  - use the legacy pre-module favicon key when the current master is empty;
 *  - build `<base>/image/<path>` with a normalised slash and '' when unset.
 *
 * The static guard rejects the removed per-store `config_logo` / `config_icon`
 * keys anywhere in upload/ PHP/Twig source.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Theme\Branding;

/**
 * @param array<string, mixed> $values
 */
function theme_branding_config(array $values): Config {
	$config = new Config();

	foreach ($values as $key => $value) {
		$config->set($key, $value);
	}

	return $config;
}

function theme_branding_image_dir(): string {
	return REPO_ROOT . '/upload/image';
}

/**
 * Upload files (.php/.twig) that still name the removed store logo/icon keys.
 *
 * @return array<int, string>
 */
function theme_branding_store_key_offenders(): array {
	$offenders = [];

	$directory = new RecursiveDirectoryIterator(UPLOAD_DIR, FilesystemIterator::SKIP_DOTS);
	$filter = new RecursiveCallbackFilterIterator($directory, static function (SplFileInfo $file): bool {
		return $file->getFilename() !== 'image';
	});
	$iterator = new RecursiveIteratorIterator($filter);

	foreach ($iterator as $file) {
		if (!($file instanceof SplFileInfo)) {
			continue;
		}

		if (!in_array($file->getExtension(), ['php', 'twig'], true)) {
			continue;
		}

		$source = (string)file_get_contents($file->getPathname());

		if (strpos($source, 'config_logo') !== false || strpos($source, 'config_icon') !== false) {
			$offenders[] = substr($file->getPathname(), strlen(REPO_ROOT) + 1);
		}
	}

	sort($offenders);

	return $offenders;
}

return [
	'branding: light logo resolves when the file exists and stays empty otherwise' => static function (): void {
		$image_dir = theme_branding_image_dir();

		$configured = theme_branding_config([Branding::LIGHT_LOGO_KEY => 'catalog/demo/dockercart_logo.png']);
		Assert::same('catalog/demo/dockercart_logo.png', Branding::lightLogo($configured, $image_dir));

		$missing = theme_branding_config([Branding::LIGHT_LOGO_KEY => 'catalog/demo/missing.png']);
		Assert::same('', Branding::lightLogo($missing, $image_dir), 'a missing file must degrade to empty');

		$unset = theme_branding_config([]);
		Assert::same('', Branding::lightLogo($unset, $image_dir), 'an empty setting must degrade to empty');
	},

	'branding: dark logo resolves independently and never falls back to the light logo' => static function (): void {
		$image_dir = theme_branding_image_dir();

		$configured = theme_branding_config([Branding::DARK_LOGO_KEY => 'catalog/demo/dockercart_logo_white.png']);
		Assert::same('catalog/demo/dockercart_logo_white.png', Branding::darkLogo($configured, $image_dir));

		$light_only = theme_branding_config([Branding::LIGHT_LOGO_KEY => 'catalog/demo/dockercart_logo.png']);
		Assert::same('', Branding::darkLogo($light_only, $image_dir), 'dark artwork must not fall back to the light logo');

		$missing = theme_branding_config([Branding::DARK_LOGO_KEY => 'catalog/demo/missing.png']);
		Assert::same('', Branding::darkLogo($missing, $image_dir));
	},

	'branding: favicon prefers the master setting and falls back to the legacy key when empty' => static function (): void {
		$image_dir = theme_branding_image_dir();

		$master = theme_branding_config([
			Branding::FAVICON_KEY        => 'catalog/demo/dockercart_favicon.png',
			Branding::LEGACY_FAVICON_KEY => 'catalog/demo/dockercart_logo_white.png',
		]);
		Assert::same('catalog/demo/dockercart_favicon.png', Branding::favicon($master, $image_dir));

		$legacy = theme_branding_config([
			Branding::FAVICON_KEY        => '',
			Branding::LEGACY_FAVICON_KEY => 'catalog/demo/dockercart_logo_white.png',
		]);
		Assert::same('catalog/demo/dockercart_logo_white.png', Branding::favicon($legacy, $image_dir));

		$none = theme_branding_config([]);
		Assert::same('', Branding::favicon($none, $image_dir));
	},

	'branding: url joins the base and image path with one slash' => static function (): void {
		Assert::same('', Branding::url('https://shop.example/', ''));
		Assert::same(
			'https://shop.example/image/catalog/logo.png',
			Branding::url('https://shop.example/', 'catalog/logo.png')
		);
		Assert::same(
			'https://shop.example/image/catalog/logo.png',
			Branding::url('https://shop.example', '/catalog/logo.png')
		);
	},

	'branding: every favicon consumer reads the theme branding resolver' => static function (): void {
		$consumers = [
			'upload/catalog/controller/common/header.php',
			'upload/catalog/controller/checkout/dockercart_checkout.php',
			'upload/admin/controller/common/header.php',
			'upload/admin/controller/common/login.php',
			'upload/admin/controller/common/forgotten.php',
			'upload/admin/controller/common/reset.php',
			'upload/admin/controller/design/landing.php',
			'upload/admin/controller/design/layout.php',
		];

		foreach ($consumers as $file) {
			Assert::contains('Branding::favicon($this->config)', repo_file($file), $file . ' must resolve the favicon through Dockercart\\Theme\\Branding');
		}

		foreach (['login', 'forgotten', 'reset'] as $page) {
			$twig = repo_file('upload/admin/view/template/common/' . $page . '.twig');

			Assert::contains('{{ favicon_url }}', $twig, 'the admin ' . $page . ' page must use the theme favicon URL');
			Assert::notContains('image/catalog/cart.png', $twig, 'the removed hard-coded store icon must not come back');
		}
	},

	'branding: the removed store logo/icon settings never return to upload code' => static function (): void {
		Assert::same(
			[],
			theme_branding_store_key_offenders(),
			'config_logo/config_icon were removed; theme branding (Dockercart\Theme\Branding) is the single source'
		);
	},
];
