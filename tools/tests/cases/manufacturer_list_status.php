<?php
/**
 * Brands list page store toggle (`config_manufacturer_status`,
 * Settings -> Store -> Option).
 *
 * The toggle hides only the A-Z brands list (`product/manufacturer`):
 *
 *  - it defaults ON (the 20261217 migration seeds `1`; a missing key is
 *    treated as on — existing stores must not lose the page);
 *  - the admin form exists in BOTH setting screens (main + per-store) with
 *    the hidden-0 pattern, because a posted form without the field would
 *    silently keep the old value;
 *  - the catalog controller redirects the list route to the home page when
 *    off — hiding links alone is not enough, a direct URL must not reach
 *    the page — while the single-brand page (`info()`/`loadmore()`) stays
 *    reachable (product-page brand block, search, sitemap);
 *  - every surface that links to the list is gated on the flag: both
 *    footer links and the "Brand" breadcrumb crumb on the brand page and
 *    on the product page. The brand crumb itself stays.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

return array(
	'the migration seeds the toggle on, idempotently' => static function (): void {
		$migration = repo_file('docker/mysql/migrations/20261217_manufacturer_status.sql');

		Assert::contains("'config_manufacturer_status', '1'", $migration, 'brands list seeded on');
		Assert::contains('WHERE NOT EXISTS', $migration, 'the seed is re-runnable');
		Assert::same(1, substr_count($migration, "`key` = 'config_manufacturer_status'"), 'one guarded insert');
	},

	'both admin setting screens carry the toggle with a default-on fallback' => static function (): void {
		foreach (array('setting', 'store') as $controller) {
			$source = repo_file('upload/admin/controller/setting/' . $controller . '.php');

			Assert::contains("\$this->request->post['config_manufacturer_status']", $source, $controller . ': reads POST for config_manufacturer_status');
			Assert::contains('$manufacturer_status === null ? 1', $source, $controller . ': defaults config_manufacturer_status to on before the migration');
		}

		foreach (array('setting/setting.twig', 'setting/store_form.twig') as $template) {
			$source = repo_file('upload/admin/view/template/' . $template);

			Assert::contains('<input type="hidden" name="config_manufacturer_status" value="0" />', $source, $template . ': hidden 0');
			Assert::contains('name="config_manufacturer_status" value="1"', $source, $template . ': checkbox');

			// Own section right after Wishlist & Comparison, before Vouchers.
			$own_at = strpos($source, '{{ text_wishlist_compare }}');
			$section_at = strpos($source, '{{ text_manufacturer }}');
			$field_at = strpos($source, 'name="config_manufacturer_status"');
			$voucher_at = strpos($source, '{{ text_voucher }}');

			Assert::true(
				$own_at !== false && $section_at !== false && $field_at !== false && $voucher_at !== false
				&& $own_at < $section_at && $section_at < $field_at && $field_at < $voucher_at,
				$template . ': toggle sits in its own section after Wishlist & Comparison, before Vouchers'
			);
		}

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			foreach (array('setting', 'store') as $screen) {
				$source = repo_file('upload/admin/language/' . $locale . '/setting/' . $screen . '.php');

				Assert::contains("\$_['entry_manufacturer']", $source, $locale . '/' . $screen . ': entry_manufacturer label');
				Assert::contains("\$_['text_manufacturer']", $source, $locale . '/' . $screen . ': text_manufacturer heading');
			}
		}
	},

	'the manufacturer controller blocks only the list route when switched off' => static function (): void {
		$source = repo_file('upload/catalog/controller/product/manufacturer.php');

		Assert::contains("\$this->config->get('config_manufacturer_status')", $source, 'reads the toggle');
		Assert::same(1, substr_count($source, 'if (!$this->brandsListEnabled())'), 'only index() is gated');
		Assert::contains("\$this->response->redirect(\$this->url->link('common/home'))", $source, 'the list redirects home when off');

		// The gate must sit before anything index() renders: direct URL and
		// SEO-keyword entry both land here first.
		$index_at = strpos($source, 'public function index()');
		$gate_at = strpos($source, 'if (!$this->brandsListEnabled())', $index_at);
		$language_at = strpos($source, "load->language('product/manufacturer')", $index_at);
		$view_at = strpos($source, "load->view('product/manufacturer_list'", $index_at);

		Assert::true(
			$gate_at !== false && $language_at !== false && $view_at !== false && $gate_at < $language_at && $gate_at < $view_at,
			'the index() gate precedes the language load and the view'
		);

		// info() and loadmore() are not gated: the single-brand page stays up.
		Assert::true(strpos($source, 'public function info()') !== false, 'info() still exists');
		Assert::true(strpos($source, 'public function loadmore()') !== false, 'loadmore() still exists');
	},

	'the Brand breadcrumb crumb follows the toggle, the brand crumb stays' => static function (): void {
		$manufacturer = repo_file('upload/catalog/controller/product/manufacturer.php');

		Assert::same(1, substr_count($manufacturer, 'if ($this->brandsListEnabled())'), 'info() adds the list crumb only when the list is on');

		$product = repo_file('upload/catalog/controller/product/product.php');

		Assert::contains("\$this->config->get('config_manufacturer_status')", $product, 'product page reads the toggle');
		Assert::contains('$manufacturer_status === null || (int)$manufacturer_status > 0', $product, 'product page adds the list crumb only when the list is on');
	},

	'every footer surface is gated on the flag' => static function (): void {
		$footer = repo_file('upload/catalog/controller/common/footer.php');

		Assert::contains("\$data['manufacturer_status']", $footer, 'footer controller exposes the flag');
		Assert::contains('$manufacturer_status === null ? 1', $footer, 'footer defaults the flag to on');

		$template = repo_file('upload/catalog/view/theme/dockercart/template/common/footer.twig');

		Assert::same(2, substr_count($template, 'manufacturer_status|default(1)'), 'both footer links are gated (Catalog column and Service column)');
	},

	'the single-brand surfaces are untouched by the toggle' => static function (): void {
		$brand_block = repo_file('upload/catalog/view/theme/dockercart/template/product/brand_block.twig');

		Assert::contains('href="{{ manufacturers }}"', $brand_block, 'product-page brand block still links to the brand page');

		$sitemap = repo_file('upload/bin/dockercart_sitemap_generate.php');

		Assert::contains("'product/manufacturer/info'", $sitemap, 'sitemap still advertises brand pages');
	},
);
