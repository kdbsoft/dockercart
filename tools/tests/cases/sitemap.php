<?php
/**
 * Sitemap module guards.
 *
 * The generator writes absolute URLs and visibility-filtered lists; the admin
 * form owns scheduler presets, validation and the module/feed duplicate
 * settings. These tests pin the failure modes that used to slip through:
 * leaf-only category paths (301), missing store/date filters, deleting old
 * files before locking, orphan `.gz` files, priority 0 turning into the default,
 * and the cart link in the HTML sitemap pointing at the order history.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * Return the `$_['key']` names of a language file.
 *
 * @return	array<int, string>
 */
function sitemap_lang_keys(string $path): array {
	if (!is_file($path)) {
		throw new TestFailure('missing language file: ' . $path);
	}

	$source = (string)file_get_contents($path);
	preg_match_all("/\\\$_\['([^']+)'\]/", $source, $matches);

	return $matches[1];
}

return [
	'sitemap: generator builds full category paths and matches storefront visibility' => static function (): void {
		$source = repo_file('upload/bin/dockercart_sitemap_generate.php');

		Assert::contains('category_path cp', $source, 'nested categories need the full category_path chain');
		Assert::contains("GROUP_CONCAT(cp.path_id ORDER BY cp.level ASC SEPARATOR '_')", $source, 'path must be root-to-leaf ids');
		Assert::contains("'path=' . \$path", $source, 'the full path must be sent to product/category');

		Assert::contains('p.date_available <= NOW()', $source, 'future-dated products are not live on the storefront');
		Assert::contains('product_to_store', $source, 'only products of the current store');
		Assert::contains('category_to_store', $source, 'only categories of the current store');
		Assert::contains('information_to_store', $source, 'only information pages of the current store');
		Assert::contains('manufacturer_to_store', $source, 'only manufacturers of the current store');
		Assert::contains('m.status = 1', $source, 'disabled manufacturers must be skipped');
		Assert::contains('review r', $source, 'reviews must be checked against approved rows');
		Assert::contains('r.parent_id IS NULL', $source, 'replies are not top-level reviews');

		Assert::contains('$config_float(', $source, 'priority 0.0 must not be replaced by the default');
		Assert::notContains('?: 0.8', $source, 'product priority 0 must survive');
		Assert::notContains('?: 0.9', $source, 'category priority 0 must survive');
		Assert::notContains('?: 0.7', $source, 'manufacturer priority 0 must survive');
		Assert::notContains('?: 0.5', $source, 'information priority 0 must survive');
		Assert::notContains('?: 0.6', $source, 'review priority 0 must survive');

		Assert::contains('$format_lastmod', $source, 'zero/invalid dates need a fallback');
		Assert::contains('SET time_zone', $source, 'CLI worker must use the store clock');
		Assert::contains('$seo_url_enabled', $source, 'hreflang must not duplicate URLs without SEO URLs');
	},

	'sitemap: lock is acquired before mutation and old files are kept until success' => static function (): void {
		$source = repo_file('upload/bin/dockercart_sitemap_generate.php');

		$lock = strpos($source, '$lock_acquired = @flock');
		$cleanup = strpos($source, "glob(DIR_APPLICATION . '../sitemap*.xml')");

		Assert::true($lock !== false, 'the generator must take a lock');
		Assert::true($cleanup !== false, 'the generator must clean up stale sitemap files');
		Assert::true($lock < $cleanup, 'old sitemap files must not be removed before the lock is held');
		Assert::notContains("@array_map('unlink', glob(DIR_APPLICATION . '../sitemap*.xml'));", $source, 'no eager delete of previous sitemaps');
		Assert::notContains("@unlink(DIR_APPLICATION . '../sitemap.lock')", $source, 'unlinking a flock file opens an inode race');

		Assert::contains('$stale_tmp', $source, 'temp files from a failed run are cleaned under the lock');
		Assert::contains('$sitemap_gz_files', $source, 'gzip files are tracked explicitly');
		Assert::contains('Cannot write sitemap index', $source, 'an index write failure must abort instead of silently serving broken XML');
	},

	'sitemap: admin controller uses presets, prefixed module defaults and StoreUrl' => static function (): void {
		$controller = repo_file('upload/admin/controller/extension/feed/dockercart_sitemap.php');

		Assert::contains('use Dockercart\\Seo\\StoreUrl;', $controller, 'shared store URL helper');
		Assert::contains('StoreUrl::base(', $controller, 'admin sitemap link must prefer https');
		Assert::contains('DockercartScheduler::SCHEDULES', $controller, 'schedule options come from the scheduler registry');
		Assert::contains('DockercartScheduler::SCHEDULE_LABELS', $controller, 'schedule labels come from the scheduler registry');
		Assert::contains("updateTaskSchedule('dockercart_sitemap_generate'", $controller, 'schedule save must normalise through the registry');
		Assert::contains('DockercartScheduler::DEFAULT_SCHEDULE', $controller, 'install must register a preset, not a raw cron');
		Assert::contains("'module_' . \$key", $controller, 'module_dockercart_sitemap rows need the module_ prefix');
		Assert::contains("array('feed_dockercart_sitemap_status' => \$feed_status)", $controller, 'feed status must insert when missing');
		Assert::contains("'dockercart_sitemap_reviews' => 1", $controller, 'install defaults include reviews');
		Assert::contains("'dockercart_sitemap_category_changefreq' => 'weekly'", $controller, 'install defaults include category changefreq');
		Assert::contains("glob(DIR_APPLICATION . '../sitemap*.xml.gz')", $controller, 'uninstall removes gzip files too');
		Assert::contains("'dockercart_sitemap_review_priority',", $controller, 'review priority is validated');
		Assert::contains('$max_urls > 50000', $controller, 'sitemaps.org URL limit');
		Assert::contains('$max_mb > 50', $controller, 'sitemaps.org size limit');
		Assert::contains('error_changefreq', $controller, 'changefreq values are validated');
	},

	'sitemap: storefront HTML sitemap links the cart correctly' => static function (): void {
		$twig = repo_file('upload/catalog/view/theme/dockercart/template/information/sitemap.twig');

		Assert::contains('href="{{ cart }}"', $twig, 'Shopping Cart must use the cart URL');
		Assert::notContains('href="{{ history }}" class="flex items-center gap-2 text-gray-700 hover:text-blue-600 transition"><i data-lucide="shopping-cart"', $twig, 'the cart link must not point at order history');
		Assert::notContains('{% if informations %}', $twig, 'the contact link must not disappear when there are no information pages');
		Assert::contains('{{ contact }}', $twig, 'contact link must always render');
	},

	'sitemap: admin language files keep key parity' => static function (): void {
		$base = sitemap_lang_keys(UPLOAD_DIR . '/admin/language/en-gb/extension/feed/dockercart_sitemap.php');
		sort($base);

		foreach (array('ru-ua', 'uk-ua') as $locale) {
			$keys = sitemap_lang_keys(UPLOAD_DIR . '/admin/language/' . $locale . '/extension/feed/dockercart_sitemap.php');
			sort($keys);
			Assert::same($base, $keys, 'sitemap admin language keys differ for ' . $locale);
		}

		foreach (array('text_every_3d', 'text_every_week', 'text_every_month', 'text_custom', 'error_changefreq') as $key) {
			Assert::true(in_array($key, $base, true), 'missing sitemap language key: ' . $key);
		}
	},
];
