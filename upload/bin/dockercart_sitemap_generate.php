#!/usr/bin/env php
<?php
/**
 * DockerCart Sitemap Generate — CLI Worker
 *
 * Bootstraps OpenCart and regenerates sitemap XML files directly
 * (no HTTP/curl bridge, no catalog controller dependency).
 * Called by the scheduler daemon or manually.
 *
 * Usage:
 *   php /var/www/html/bin/dockercart_sitemap_generate.php
 *
 * Exit codes:
 *   0 — success
 *   1 — failure (config missing, generation error, etc.)
 */

declare(strict_types=1);

use Dockercart\Seo\StoreUrl;

if (php_sapi_name() !== 'cli') {
	fwrite(STDERR, "This script must be run from CLI.\n");
	exit(1);
}

// Fake minimal HTTP environment so OpenCart internals don't choke.
$_SERVER['HTTP_HOST']      = 'localhost';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI']    = '/';

$config_path = __DIR__ . '/../config.php';

if (!is_file($config_path)) {
	fwrite(STDERR, "[dockercart-sitemap] ERROR: config.php not found at {$config_path}\n");
	exit(1);
}

require_once $config_path;

if (!defined('DIR_APPLICATION')) {
	fwrite(STDERR, "[dockercart-sitemap] ERROR: DIR_APPLICATION not defined\n");
	exit(1);
}

require_once DIR_SYSTEM . 'startup.php';

$lock_fp = null;

try {
	$registry = new Registry();

	// Config
	$config = new Config();
	$config->load('default');
	$config->load('catalog');
	$registry->set('config', $config);

	// Log
	$log = new Log($config->get('error_filename') ?: 'error.log');
	$registry->set('log', $log);

	// Event
	$event = new Event($registry);
	$registry->set('event', $event);

	// Loader
	$loader = new Loader($registry);
	$registry->set('load', $loader);

	// Database
	$db = new DB(
		$config->get('db_engine')    ?: 'mysqli',
		$config->get('db_hostname')  ?: 'mariadb',
		$config->get('db_username')  ?: 'dockercart',
		$config->get('db_password')  ?: 'dockercart_password',
		$config->get('db_database')  ?: 'dockercart',
		$config->get('db_port')      ?: '3306'
	);
	$registry->set('db', $db);

	// Cache
	$cache = new Cache($config->get('cache_engine') ?: 'file', (int)($config->get('cache_expire') ?: 3600));
	$registry->set('cache', $cache);

	// Defaults required by catalog
	$config->set('config_store_id',    0);
	$config->set('config_language_id', 1);

	// Load all settings from DB (same as catalog startup controller)
	$query = $db->query("SELECT * FROM `" . DB_PREFIX . "setting` WHERE store_id = '0'");
	foreach ($query->rows as $result) {
		if (!$result['serialized']) {
			$config->set($result['key'], $result['value']);
		} else {
			$config->set($result['key'], json_decode($result['value'], true));
		}
	}

	// Keep lastmod dates and index timestamps on the store clock, like the
	// catalog/admin bootstrappers do (they run SET time_zone = date('P')).
	$timezone = (string)$config->get('config_timezone');
	if ($timezone !== '') {
		date_default_timezone_set($timezone);
		$db->query("SET time_zone = '" . $db->escape(date('P')) . "'");
	}

	// URL Router — required by buildAlternateUrls()
	//
	// The sitemap advertises the URL the store is actually served on. For the
	// main store config_url/config_ssl are seeded from the generated config.php
	// constants (`system/config/default.php`); additional stores have their own
	// rows. StoreUrl::base still prefers an https base when one is configured,
	// because building <loc>/hreflang from an http base put http:// entries in
	// the sitemap of an HTTPS store.
	//
	// `Url` concatenates its base with `index.php?route=…`, so the base carries a
	// trailing slash (Dockercart\Seo\StoreUrl) — without it every <loc> came out
	// as `https://store.dockercart.netindex.php/…`.
	$store_base = static function () use ($config): string {
		return StoreUrl::base(
			(string)($config->get('config_url') ?: (defined('HTTP_SERVER') ? HTTP_SERVER : '')),
			(string)($config->get('config_ssl') ?: (defined('HTTPS_SERVER') ? HTTPS_SERVER : ''))
		);
	};

	$url = new Url($store_base(), $store_base());
	$registry->set('url', $url);

	// Register SEO URL rewriter so $url->link() returns clean SEO URLs
	$seo_url_enabled = !empty($config->get('config_seo_url'));
	if ($seo_url_enabled) {
		require_once DIR_APPLICATION . 'controller/startup/seo_url.php';
		$seoUrl = new ControllerStartupSeoUrl($registry);
		$seoUrl->initializeRequestState();
		$url->addRewrite($seoUrl);
	}

	// Session mock — buildAlternateUrls() writes to $this->session->data['language']
	// In CLI there is no real session; provide a minimal object.
	$session = new stdClass();
	$session->data = ['language' => $config->get('config_language') ?: 'en-gb'];
	$registry->set('session', $session);

	echo "[dockercart-sitemap] Starting sitemap generation...\n";

	// ── Helper: build alternate hreflang URLs for a route ──────────
	$buildAlternateUrls = function(string $route, string $args, array $languages) use ($config, $url, $session, $seo_url_enabled) {
		$old_config_language_id = $config->get('config_language_id');
		$old_language = $session->data['language'] ?? null;

		// Without SEO URLs every language shares the same address (the language
		// lives in the session/cookie), so there is no distinct hreflang target:
		// emit one canonical URL instead of N identical alternates.
		if (!$seo_url_enabled) {
			$default_code = (string)$config->get('config_language');
			$default_language = $languages[0] ?? null;

			foreach ($languages as $language) {
				if ($language['code'] === $default_code) {
					$default_language = $language;
					break;
				}
			}

			$languages = $default_language !== null ? [$default_language] : [];
		}

		$urls = [];
		foreach ($languages as $l) {
			$config->set('config_language_id', (int)$l['language_id']);
			$session->data['language'] = $l['code'];

			$u = $url->link($route, $args !== '' ? $args : '', false);

			// seo_url's common/home rewrite returns the language prefix with a
			// trailing slash (`/uk-ua/`), but the storefront 301-redirects every
			// non-root trailing slash to the canonical form. Keep `/` for the
			// root itself and strip it everywhere else.
			if ($u !== '' && substr($u, -1) === '/') {
				$path = parse_url($u, PHP_URL_PATH);

				if (is_string($path) && $path !== '/' && $path !== '') {
					$u = substr($u, 0, -1);
				}
			}

			$urls[] = [
				'loc' => $u,
				'hreflang' => $l['code']
			];
		}

		// Restore original state
		$config->set('config_language_id', $old_config_language_id);
		if ($old_language !== null) {
			$session->data['language'] = $old_language;
		}

		return $urls;
	};

	// ── Generate sitemap XML ───────────────────────────────────────

	$query = $db->query("SELECT language_id, code FROM " . DB_PREFIX . "language WHERE status = 1 ORDER BY language_id");
	$languages = $query->rows;

	if (empty($languages)) {
		$languages = [];
		$code = $config->get('config_language') ?: 'en-gb';
		$languages[] = [
			'language_id' => (int)$config->get('config_language_id'),
			'code' => $code
		];
	}

	$create_gzip = !empty($config->get('dockercart_sitemap_create_gzip'));

	// sitemaps.org limits: max 50,000 URLs and 50 MB (uncompressed) per file.
	$max_urls = (int)($config->get('dockercart_sitemap_max_urls') ?: 50000);
	$max_urls = max(1, min($max_urls, 50000));

	$max_file_size_mb = (int)($config->get('dockercart_sitemap_max_file_size_mb') ?: 50);
	$max_file_size_mb = max(1, min($max_file_size_mb, 50));
	$max_file_bytes = $max_file_size_mb * 1024 * 1024;

	// A configured 0.0 is a valid priority — `?:` would replace it with the default.
	$config_float = static function (string $key, float $default) use ($config): float {
		$value = $config->get($key);

		return ($value === null || $value === '') ? $default : (float)$value;
	};

	$priority_product = $config_float('dockercart_sitemap_product_priority', 0.8);
	$changefreq_product = $config->get('dockercart_sitemap_product_changefreq') ?: 'weekly';
	$priority_category = $config_float('dockercart_sitemap_category_priority', 0.9);
	$changefreq_category = $config->get('dockercart_sitemap_category_changefreq') ?: 'weekly';
	$priority_manufacturer = $config_float('dockercart_sitemap_manufacturer_priority', 0.7);
	$changefreq_manufacturer = $config->get('dockercart_sitemap_manufacturer_changefreq') ?: 'monthly';

	// Zero/invalid dates (0000-00-00…) must not leak `1970-01-01` or an empty
	// <lastmod> into the sitemap.
	$format_lastmod = static function ($value): string {
		$value = trim((string)$value);

		if ($value === '' || str_starts_with($value, '0000-00-00')) {
			return date('Y-m-d');
		}

		$timestamp = strtotime($value);

		return $timestamp === false ? date('Y-m-d') : date('Y-m-d', $timestamp);
	};

	$store_id = (int)$config->get('config_store_id');

	$sitemap_files = [];
	$file_index = 0;
	$url_count_in_file = 0;
	$current_writer = null;

	// File lock to prevent concurrent generation. The lock lives outside the
	// webroot and is never unlinked: removing a flock file lets another process
	// create a fresh inode and run concurrently with the holder.
	$lock_file = (defined('DIR_STORAGE') ? DIR_STORAGE : DIR_APPLICATION . '../') . 'sitemap.lock';
	$lock_fp = @fopen($lock_file, 'c');

	if ($lock_fp !== false) {
		// The scheduler worker runs as root while an admin-triggered run runs
		// as www-data; a lock created with the default 0644 would lock out the
		// other user on the next run. Keep it group/world writable (the storage
		// directory itself is not world accessible) and fall back to opening an
		// existing read-only lock for flock(), which needs no write access.
		@chmod($lock_file, 0666);
	} else {
		$lock_fp = @fopen($lock_file, 'r');
	}

	if ($lock_fp === false) {
		throw new \RuntimeException('Cannot create lock file: ' . $lock_file);
	}

	$lock_acquired = false;
	$lock_start = time();
	while (!$lock_acquired) {
		$lock_acquired = @flock($lock_fp, LOCK_EX | LOCK_NB);
		if ($lock_acquired) break;
		if ((time() - $lock_start) > 10) {
			fclose($lock_fp);
			$lock_fp = null;
			throw new \RuntimeException('Could not acquire lock within 10 seconds');
		}
		usleep(200000);
	}

	// Leftover temp files from a killed run are safe to drop under the lock.
	$stale_tmp = glob(DIR_APPLICATION . '../sitemap*.tmp');
	if ($stale_tmp) {
		array_map('unlink', $stale_tmp);
	}

	// Write via a temp file + rename: the scheduler (root) and an admin run
	// (www-data) both write these files, and a direct file_put_contents() onto
	// the other user's 0644 file fails with EACCES. The webroot directory is
	// group-writable, so an atomic rename always works.
	$write_atomic = static function(string $path, string $data): bool {
		$tmp = $path . '.' . getmypid() . '.tmp';

		if (@file_put_contents($tmp, $data, LOCK_EX) === false) {
			@unlink($tmp);
			return false;
		}

		if (!@rename($tmp, $path)) {
			@unlink($tmp);
			return false;
		}

		@chmod($path, 0644);

		return true;
	};

	$open_new_writer = function() use (&$file_index) {
		$file_index++;
		$final = DIR_APPLICATION . '../sitemap' . $file_index . '.xml';
		$tmp = $final . '.tmp';

		$w = new XMLWriter();
		$w->openURI($tmp);
		$w->startDocument('1.0', 'UTF-8');
		$w->startElement('urlset');
		$w->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
		$w->writeAttribute('xmlns:xhtml', 'http://www.w3.org/1999/xhtml');

		return [$w, $tmp, $final];
	};

	$close_writer = function($w, $tmp = null, $final = null) {
		if (!$w) return;
		$w->endElement();
		$w->endDocument();
		$w->flush();

		if ($tmp !== null && $final !== null) {
			if (!@rename($tmp, $final)) {
				throw new \RuntimeException('Cannot move sitemap fragment into place: ' . $tmp);
			}
			@chmod($final, 0644);
		}
	};

	$write_entry = function($urls, $lastmod, $changefreq, $priority) use (&$current_writer, &$url_count_in_file, &$sitemap_files, $open_new_writer, $close_writer, $max_urls, $max_file_bytes) {
		if ($current_writer === null || $url_count_in_file >= $max_urls) {
			if ($current_writer !== null) {
				$close_writer($current_writer['writer'], $current_writer['tmp'], $current_writer['final']);
				$sitemap_files[] = $current_writer['final'];
			}

			[$w, $tmp, $final] = $open_new_writer();
			$current_writer = ['writer' => $w, 'tmp' => $tmp, 'final' => $final];
			$url_count_in_file = 0;
		}

		$w = $current_writer['writer'];

		$w->startElement('url');
		$loc_value = html_entity_decode($urls[0]['loc'], ENT_QUOTES | ENT_XML1, 'UTF-8');
		$w->writeElement('loc', $loc_value);
		$w->writeElement('lastmod', $lastmod);
		$w->writeElement('changefreq', $changefreq);
		$w->writeElement('priority', number_format((float)$priority, 1, '.', ''));

		if (count($urls) > 1) {
			foreach ($urls as $url_entry) {
				$w->startElementNS('xhtml', 'link', null);
				$w->writeAttribute('rel', 'alternate');
				$w->writeAttribute('hreflang', $url_entry['hreflang']);
				$href_value = html_entity_decode($url_entry['loc'], ENT_QUOTES | ENT_XML1, 'UTF-8');
				$w->writeAttribute('href', $href_value);
				$w->endElement();
			}
		}

		$w->endElement();

		if (method_exists($w, 'flush')) {
			$w->flush();
		}

		$url_count_in_file++;

		$current_size = @filesize($current_writer['tmp']);
		if ($current_size !== false && $current_size >= $max_file_bytes) {
			$close_writer($current_writer['writer'], $current_writer['tmp'], $current_writer['final']);
			$sitemap_files[] = $current_writer['final'];
			$current_writer = null;
			$url_count_in_file = 0;
		}
	};

	// Home page
	$urls_home = $buildAlternateUrls('common/home', '', $languages);
	$write_entry($urls_home, date('Y-m-d'), 'daily', '1.0');

	// Products
	if ($config->get('dockercart_sitemap_products')) {
		$query = $db->query("SELECT p.product_id, p.date_modified FROM " . DB_PREFIX . "product p WHERE p.status = 1 AND p.date_available <= NOW() AND EXISTS (SELECT 1 FROM " . DB_PREFIX . "product_to_store p2s WHERE p2s.product_id = p.product_id AND p2s.store_id = '" . $store_id . "') ORDER BY p.product_id");
		$products = $query->rows;

		foreach ($products as $product) {
			$urls = $buildAlternateUrls('product/product', 'product_id=' . $product['product_id'], $languages);
			$lastmod = $format_lastmod($product['date_modified'] ?? date('Y-m-d'));

			$write_entry($urls, $lastmod, $changefreq_product, $priority_product);
		}
	}

	// Product review pages (SEO-indexable, one URL per product with approved reviews)
	if ($config->get('dockercart_sitemap_reviews')) {
		$query = $db->query("SELECT p.product_id, p.date_modified, pr.date_modified AS rating_modified FROM " . DB_PREFIX . "product p LEFT JOIN " . DB_PREFIX . "product_rating pr ON (pr.product_id = p.product_id) WHERE p.status = 1 AND p.date_available <= NOW() AND EXISTS (SELECT 1 FROM " . DB_PREFIX . "product_to_store p2s WHERE p2s.product_id = p.product_id AND p2s.store_id = '" . $store_id . "') AND EXISTS (SELECT 1 FROM " . DB_PREFIX . "review r WHERE r.product_id = p.product_id AND r.status = 1 AND r.parent_id IS NULL) ORDER BY p.product_id");
		$review_products = $query->rows;

		$review_priority = $config_float('dockercart_sitemap_review_priority', 0.6);
		$review_changefreq = $config->get('dockercart_sitemap_review_changefreq') ?: 'weekly';

		foreach ($review_products as $review_product) {
			$urls = $buildAlternateUrls('product/reviews', 'product_id=' . $review_product['product_id'], $languages);
			$lastmod = $format_lastmod(max((string)($review_product['date_modified'] ?? ''), (string)($review_product['rating_modified'] ?? '')));

			$write_entry($urls, $lastmod, $review_changefreq, $review_priority);
		}
	}

	// Categories
	if ($config->get('dockercart_sitemap_categories')) {
		$query = $db->query("SELECT c.category_id, c.date_modified, (SELECT GROUP_CONCAT(cp.path_id ORDER BY cp.level ASC SEPARATOR '_') FROM " . DB_PREFIX . "category_path cp WHERE cp.category_id = c.category_id) AS path FROM " . DB_PREFIX . "category c WHERE c.status = 1 AND EXISTS (SELECT 1 FROM " . DB_PREFIX . "category_to_store c2s WHERE c2s.category_id = c.category_id AND c2s.store_id = '" . $store_id . "') ORDER BY c.category_id");
		$categories = $query->rows;

		foreach ($categories as $category) {
			$path = trim((string)($category['path'] ?? ''));
			if ($path === '') {
				$path = (string)$category['category_id'];
			}

			$urls = $buildAlternateUrls('product/category', 'path=' . $path, $languages);
			$lastmod = $format_lastmod($category['date_modified'] ?? date('Y-m-d'));

			$write_entry($urls, $lastmod, $changefreq_category, $priority_category);
		}
	}

	// Manufacturers
	if ($config->get('dockercart_sitemap_manufacturers')) {
		$query = $db->query("SELECT m.manufacturer_id FROM " . DB_PREFIX . "manufacturer m WHERE m.status = 1 AND EXISTS (SELECT 1 FROM " . DB_PREFIX . "manufacturer_to_store m2s WHERE m2s.manufacturer_id = m.manufacturer_id AND m2s.store_id = '" . $store_id . "') ORDER BY m.manufacturer_id");
		$manufacturers = $query->rows;

		foreach ($manufacturers as $manufacturer) {
			$urls = $buildAlternateUrls('product/manufacturer/info', 'manufacturer_id=' . $manufacturer['manufacturer_id'], $languages);
			$write_entry($urls, date('Y-m-d'), $changefreq_manufacturer, $priority_manufacturer);
		}
	}

	// Information pages
	if ($config->get('dockercart_sitemap_information')) {
		$query = $db->query("SELECT i.information_id FROM " . DB_PREFIX . "information i WHERE i.status = 1 AND EXISTS (SELECT 1 FROM " . DB_PREFIX . "information_to_store i2s WHERE i2s.information_id = i.information_id AND i2s.store_id = '" . $store_id . "') ORDER BY i.information_id");
		$informations = $query->rows;

		$info_priority = $config_float('dockercart_sitemap_information_priority', 0.5);
		$info_changefreq = $config->get('dockercart_sitemap_information_changefreq') ?: 'monthly';

		foreach ($informations as $info) {
			$urls = $buildAlternateUrls('information/information', 'information_id=' . $info['information_id'], $languages);
			$write_entry($urls, date('Y-m-d'), $info_changefreq, $info_priority);
		}
	}

	// Close last writer
	if ($current_writer !== null) {
		$close_writer($current_writer['writer'], $current_writer['tmp'], $current_writer['final']);
		$sitemap_files[] = $current_writer['final'];
	}

	// Build sitemap index
	$sitemap_url = rtrim($store_base(), '/');
	$target = DIR_APPLICATION . '../sitemap.xml';
	$sitemap_gz_files = [];

	if (count($sitemap_files) === 1) {
		$single = $sitemap_files[0];

		if (!@rename($single, $target)) {
			throw new \RuntimeException('Cannot move sitemap.xml into place: ' . $single);
		}
		@chmod($target, 0644);

		$final_files = [$target];

		if ($create_gzip) {
			$gz = $target . '.gz';
			$content = @file_get_contents($target);
			$gzdata = $content !== false ? gzencode($content, 9) : false;
			$wrote_gz = $gzdata !== false && $write_atomic($gz, $gzdata);

			if ($wrote_gz) {
				$index_writer = new XMLWriter();
				$index_writer->openMemory();
				$index_writer->startDocument('1.0', 'UTF-8');
				$index_writer->startElement('sitemapindex');
				$index_writer->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');

				$index_writer->startElement('sitemap');
				$index_writer->writeElement('loc', $sitemap_url . '/sitemap.xml.gz');
				$index_writer->writeElement('lastmod', date('c', filemtime($gz) ?: time()));
				$index_writer->endElement();

				$index_writer->endElement();
				$index_writer->endDocument();

				if (!$write_atomic($target, $index_writer->outputMemory())) {
					throw new \RuntimeException('Cannot write sitemap index: ' . $target);
				}

				$final_files[] = $gz;
				$sitemap_gz_files[] = $gz;
			} else {
				// Compression failed: keep the valid urlset instead of replacing
				// it with an index pointing at a file that does not exist.
				@unlink($gz);
			}
		}

		$sitemap_files = $final_files;
	} elseif (count($sitemap_files) > 1) {
		if ($create_gzip) {
			foreach ($sitemap_files as $f) {
				$gz = $f . '.gz';
				@unlink($gz);
				$content = @file_get_contents($f);
				if ($content === false) continue;
				$gzdata = gzencode($content, 9);
				if ($gzdata === false) continue;
				if ($write_atomic($gz, $gzdata)) {
					$sitemap_gz_files[] = $gz;
				}
			}
		}

		$index_writer = new XMLWriter();
		$index_writer->openMemory();
		$index_writer->startDocument('1.0', 'UTF-8');
		$index_writer->startElement('sitemapindex');
		$index_writer->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');

		foreach ($sitemap_files as $f) {
			$index_writer->startElement('sitemap');
			$name = basename($f);
			if ($create_gzip && file_exists($f . '.gz')) {
				$index_writer->writeElement('loc', $sitemap_url . '/' . $name . '.gz');
				$index_writer->writeElement('lastmod', date('c', filemtime($f . '.gz')));
			} else {
				$index_writer->writeElement('loc', $sitemap_url . '/' . $name);
				$index_writer->writeElement('lastmod', date('c', filemtime($f)));
			}
			$index_writer->endElement();
		}

		$index_writer->endElement();
		$index_writer->endDocument();
		$xmlindex = $index_writer->outputMemory();

		if (!$write_atomic($target, $xmlindex)) {
			throw new \RuntimeException('Cannot write sitemap index: ' . $target);
		}

		$sitemap_files[] = $target;
	} else {
		@unlink($target);
		$sitemap_files = [];
	}

	// Delete files from previous runs only after the new set is in place: a
	// failed run must leave the previous sitemap intact.
	$keep = [];
	foreach (array_merge($sitemap_files, $sitemap_gz_files) as $file) {
		$real = realpath($file);
		if ($real !== false) {
			$keep[$real] = true;
		}
	}

	$candidates = array_merge(
		glob(DIR_APPLICATION . '../sitemap*.xml') ?: [],
		glob(DIR_APPLICATION . '../sitemap*.xml.gz') ?: [],
		glob(DIR_APPLICATION . '../sitemap*.tmp') ?: []
	);
	foreach (array_unique($candidates) as $candidate) {
		$real = realpath($candidate);
		if ($real === false || isset($keep[$real])) continue;
		@unlink($candidate);
	}

	// Release lock (the file stays on disk; see the lock comment above)
	if (is_resource($lock_fp)) {
		@flock($lock_fp, LOCK_UN);
		@fclose($lock_fp);
		$lock_fp = null;
	}

	echo "[dockercart-sitemap] Done.\n";
	exit(0);
} catch (\Throwable $e) {
	if (is_resource($lock_fp)) {
		@flock($lock_fp, LOCK_UN);
		@fclose($lock_fp);
	}
	fwrite(STDERR, "[dockercart-sitemap] ERROR: " . $e->getMessage() . "\n");
	exit(1);
}
