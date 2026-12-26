<?php
/**
 * Admin rich-text descriptions resolve relative media paths against the
 * storefront root, not against /admin/.
 *
 * A product description imported from the catalogue stores
 * `src="image/data/.../logo.png"`. The storefront renders it correctly because
 * its `<base>` is the store root; the admin editor inherited `<base href="/admin/">`,
 * so TinyMCE requested `/admin/image/data/...` and showed broken images. The
 * server now publishes the storefront base to every admin page and each admin
 * TinyMCE configuration passes it as `document_base_url`. Stored URLs stay
 * relative (`convert_urls`/`relative_urls` remain off) so moving the domain
 * does not invalidate the content.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * Admin JavaScript files that initialize TinyMCE (vendored library excluded).
 *
 * @return array<string, string> repository-relative path => source
 */
function admin_tinymce_init_sources(): array {
	$sources = [];
	$root = UPLOAD_DIR . '/admin/view/javascript';
	$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));

	foreach ($iterator as $file) {
		if (!$file->isFile() || $file->getExtension() !== 'js') {
			continue;
		}

		$path = str_replace('\\', '/', $file->getPathname());

		if (strpos($path, '/admin/view/javascript/tinymce/') !== false && $file->getFilename() !== 'dc.js') {
			continue;
		}

		$source = (string)file_get_contents($path);

		if (strpos($source, 'tinymce.init(') !== false) {
			$sources[str_replace(REPO_ROOT . '/', '', $path)] = $source;
		}
	}

	ksort($sources);

	return $sources;
}

return [
	'admin pages publish the storefront base next to the panel base' => static function (): void {
		$controller = repo_file('upload/admin/controller/common/header.php');

		Assert::contains('$server = $this->storefrontBaseUrl();', $controller, 'the storefront base follows the request scheme');
		Assert::contains("\$data['storefront_base'] = \$server;", $controller, 'the header template receives the storefront base');

		$template = repo_file('upload/admin/view/template/common/header.twig');
		Assert::contains("data-storefront-base=\"{{ storefront_base|e('html_attr') }}\"", $template, 'the body carries the storefront base for admin scripts');
	},

	'every admin TinyMCE init resolves relative URLs against the storefront' => static function (): void {
		$sources = admin_tinymce_init_sources();

		Assert::same([
			'upload/admin/view/javascript/dockercart_description_editor.js',
			'upload/admin/view/javascript/dockercart_landing_builder.js',
			'upload/admin/view/javascript/tinymce/dc.js',
		], array_keys($sources), 'the three admin TinyMCE entry points are all covered');

		foreach ($sources as $path => $source) {
			Assert::contains('document_base_url', $source, $path . ' must set document_base_url');
			Assert::contains('convert_urls: false', $source, $path . ' must keep stored URLs untouched');
			Assert::contains('relative_urls: false', $source, $path . ' must keep stored URLs untouched');
		}

		$classic = $sources['upload/admin/view/javascript/tinymce/dc.js'];
		Assert::contains("getAttribute('data-storefront-base')", $classic);
		Assert::contains('config.document_base_url = storefrontBase;', $classic);

		$description = $sources['upload/admin/view/javascript/dockercart_description_editor.js'];
		Assert::contains("getAttribute('data-storefront-base')", $description);
		Assert::contains("imageBase.slice(0, -'image/'.length)", $description, 'advanced section editors can derive the base from image_base too');
		Assert::contains('options.document_base_url = richTextBase;', $description);

		$landing = $sources['upload/admin/view/javascript/dockercart_landing_builder.js'];
		Assert::contains("CFG.storefrontBase || ''", $landing, 'the standalone builder reads its config, not the admin header body');
		Assert::contains('options.document_base_url = storefrontBase;', $landing);
	},

	'landing builder config exposes the storefront base' => static function (): void {
		$controller = repo_file('upload/admin/controller/design/landing.php');
		Assert::contains("\$data['storefront_base'] = \$this->storefrontBaseUrl();", $controller);

		$template = repo_file('upload/admin/view/template/design/landing_builder.twig');
		Assert::contains('storefrontBase: {{ storefront_base|json_encode|raw }},', $template);
	},
];
