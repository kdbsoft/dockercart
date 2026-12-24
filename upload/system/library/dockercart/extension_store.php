<?php

declare(strict_types=1);

class DockercartExtensionStore {
	const YML_ENDPOINT = 'https://developer.dockercart.net/api/v1/yml/';
	const STORE_DOMAIN = 'https://store.dockercart.net/';
	const CACHE_TTL = 1800;
	const LICENSING_CACHE_TTL = 1800;

	/**
	 * Catalog param carrying the platform version an add-on requires — the
	 * "Min DockerCart Version" badge the store page renders for an offer.
	 */
	const MIN_PLATFORM_PARAM = 'min_docker_cart_version';

	/**
	 * Markup the store catalog is allowed to use in descriptions and changelogs.
	 * Everything else is dropped (see sanitizeHtml()), so a vendor changelog can
	 * be rendered as formatted HTML without scripting the admin panel.
	 */
	const HTML_ALLOWED_TAGS = '<p><br><strong><em><b><i><u><s><ul><ol><li><a><code><pre><blockquote><h1><h2><h3><h4><h5><h6><hr><table><thead><tbody><tr><th><td><span><div><img><figure><figcaption>';

	private $registry;
	private $cache_dir;
	private $api_url;

	/**
	 * Platform version compatibility is decided against. Defaults to the version
	 * this request runs on; injectable so the comparison can be exercised without
	 * defining the DOCKERCART_VERSION constant of the whole process.
	 */
	private $platform_version;

	private $module_info_cache = array();

	public function __construct($registry, ?string $platform_version = null) {
		$this->registry = $registry;
		$this->cache_dir = DIR_STORAGE . 'dockercart/extension_store/';
		$this->api_url = 'https://developer.dockercart.net';
		$this->platform_version = $platform_version !== null ? trim($platform_version) : self::runningPlatformVersion();
	}

	/**
	 * Version of the platform this request runs on. Every entry point
	 * (index.php, admin/index.php, api/index.php, store-api/index.php) defines
	 * DOCKERCART_VERSION from upload/VERSION; VERSION is the legacy fallback.
	 */
	public static function runningPlatformVersion(): string {
		if (defined('DOCKERCART_VERSION')) {
			return trim((string)DOCKERCART_VERSION);
		}

		if (defined('VERSION')) {
			return trim((string)VERSION);
		}

		return '';
	}

	/**
	 * The platform version this store instance compares requirements against.
	 */
	public function platformVersion(): string {
		return $this->platform_version;
	}

	/**
	 * Whether `$required` names a newer platform than `$platform`. An empty
	 * requirement never blocks: catalog rows and packages that predate the
	 * declaration must stay installable, exactly as before it was enforced.
	 */
	public static function requiresNewerPlatform(string $required, string $platform): bool {
		$required = trim($required);
		$platform = trim($platform);

		if ($required === '' || $platform === '') {
			return false;
		}

		return version_compare($platform, $required, '<');
	}

	/**
	 * The stricter of several minimum-version declarations: install.xml may
	 * raise the bar published in the catalog, it may never lower it.
	 */
	public static function strictestRequirement(string ...$versions): string {
		$strictest = '';

		foreach ($versions as $version) {
			$version = trim($version);

			if ($version === '') {
				continue;
			}

			if ($strictest === '' || version_compare($version, $strictest, '>')) {
				$strictest = $version;
			}
		}

		return $strictest;
	}

	/**
	 * Reads `minDockerCartVersion` out of an install.xml manifest. DOM tag
	 * lookups are case-sensitive and the packaging has shipped the element in
	 * several spellings, so a differently cased name used to read as "no
	 * requirement" — a check that silently never ran.
	 */
	public static function manifestMinVersion(\DOMDocument $xml): string {
		foreach ($xml->getElementsByTagName('*') as $node) {
			$name = strtolower(str_replace('_', '', (string)$node->localName));

			if ($name === 'mindockercartversion') {
				return trim((string)$node->nodeValue);
			}
		}

		return '';
	}

	/**
	 * Extension codes a store item may ship, in both conventions the packages
	 * use. An add-on carries the `dockercart_` prefix (`dockercart_faq`); a
	 * theme's code is its template directory and controller name, so it equals
	 * the SKU (`boston` → catalog/view/theme/boston/ +
	 * controller/extension/theme/boston.php).
	 *
	 * @return array<int, string>
	 */
	public static function expectedCodes(string $sku): array {
		$bare = (string)preg_replace('/^dockercart_/i', '', trim($sku));

		$codes = array();

		if ($bare === '') {
			return $codes;
		}

		// Both candidates are non-empty here: an empty `$bare` returned above.
		foreach (array('dockercart_' . $bare, $bare) as $candidate) {
			if (preg_match('/^[a-zA-Z0-9_]+$/', $candidate)) {
				$codes[] = $candidate;
			}
		}

		return array_values(array_unique($codes));
	}

	/**
	 * Resolves the extension code a downloaded package must declare: the manifest
	 * decides between the two accepted forms (`<code>dockercart_faq</code>` for
	 * an add-on, `<code>boston</code>` for a theme). Anything else is a foreign
	 * package — the canonical code is returned so the caller's mismatch check
	 * names what the store item expected.
	 */
	public static function resolvePackageCode(string $sku, string $manifest_code): string {
		$codes = self::expectedCodes($sku);

		if (in_array($manifest_code, $codes, true)) {
			return $manifest_code;
		}

		return $codes[0] ?? '';
	}

	public function resolveLanguage(): string {
		$session = $this->registry->get('session');
		$config = $this->registry->get('config');

		$code = $session->data['language'] ?? $config->get('config_admin_language') ?? 'en-gb';

		$map = array(
			'en-gb' => 'en',
			'ru-ua' => 'ru',
			'uk-ua' => 'uk',
		);

		return $map[$code] ?? 'en';
	}

	public function getYml(string $lang): SimpleXMLElement {
		$lang = preg_replace('/[^a-z]/', '', $lang) ?: 'en';
		$cache_file = $this->cache_dir . 'yml_' . $lang . '.xml';

		if (is_file($cache_file) && (time() - filemtime($cache_file)) < self::CACHE_TTL) {
			$xml = simplexml_load_file($cache_file);

			if ($xml !== false) {
				return $xml;
			}
		}

		$url = self::YML_ENDPOINT . $lang;

		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_TIMEOUT, 30);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
		curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
		curl_setopt($ch, CURLOPT_ENCODING, '');

		$parsed = parse_url($url);
		$gateway_ip = @gethostbyname('host.docker.internal');

		if ($gateway_ip !== 'host.docker.internal' && str_contains($parsed['host'] ?? '', 'developer.dockercart.net')) {
			curl_setopt($ch, CURLOPT_RESOLVE, array(
				$parsed['host'] . ':' . ($parsed['port'] ?? 80) . ':' . $gateway_ip
			));
		}

		$response = curl_exec($ch);
		$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		if ($http_code !== 200 || empty($response)) {
			if ($lang !== 'en') {
				return $this->getYml('en');
			}

			throw new RuntimeException('Failed to fetch YML catalog. HTTP ' . $http_code);
		}

		$xml = simplexml_load_string($response);

		if ($xml === false) {
			throw new RuntimeException('Failed to parse YML catalog XML');
		}

		$this->writeCacheFile($cache_file, $response);

		return $xml;
	}

	/**
	 * Create the cache directory so both the root-run scheduler worker and the
	 * www-data admin request can write into it (inherited `staff` group write).
	 */
	private function ensureCacheDir(): void {
		if (!is_dir($this->cache_dir)) {
			$umask = umask(0);
			@mkdir($this->cache_dir, 0775, true);
			umask($umask);
		}

		// Also repair a directory created by an older build with 0750.
		@chmod($this->cache_dir, 0775);
	}

	/**
	 * Write a cache file atomically with a cross-user-safe mode. A root-run
	 * scheduler worker and a www-data web request both refresh these files, so
	 * writing directly over the other user's 0644 file fails with EACCES; the
	 * directory is group-writable, making temp + rename always succeed.
	 */
	private function writeCacheFile(string $file, string $content): bool {
		$this->ensureCacheDir();

		$tmp = $file . '.' . getmypid() . '.tmp';

		if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
			@unlink($tmp);

			return false;
		}

		@chmod($tmp, 0664);

		if (!@rename($tmp, $file)) {
			@unlink($tmp);

			return false;
		}

		return true;
	}

	public function clearCache(): void {
		if (!is_dir($this->cache_dir)) {
			return;
		}

		$files = glob($this->cache_dir . '{yml_*.xml,licensed_*.json}', GLOB_BRACE);

		if ($files === false) {
			return;
		}

		foreach ($files as $file) {
			unlink($file);
		}
	}

	/**
	 * Reads the YML catalog from the local file cache only — never hits the
	 * network. Used by the admin sidebar badge so every page load stays fast;
	 * the cache is warmed whenever the Add-ons Store page is visited.
	 */
	public function getCachedYml(?string $lang = null): ?SimpleXMLElement {
		if ($lang === null) {
			try {
				$lang = $this->resolveLanguage();
			} catch (\Throwable $e) {
				$lang = 'en';
			}
		}

		$lang = preg_replace('/[^a-z]/', '', (string)$lang) ?: 'en';

		$candidates = array($this->cache_dir . 'yml_' . $lang . '.xml');

		if ($lang !== 'en') {
			$candidates[] = $this->cache_dir . 'yml_en.xml';
		}

		foreach ($candidates as $cache_file) {
			if (!is_file($cache_file)) {
				continue;
			}

			$use_errors = libxml_use_internal_errors(true);
			$xml = simplexml_load_file($cache_file);
			libxml_clear_errors();
			libxml_use_internal_errors($use_errors);

			if ($xml !== false) {
				return $xml;
			}
		}

		// Last resort: newest parseable yml_*.xml cache in any language.
		$files = glob($this->cache_dir . 'yml_*.xml');

		if ($files === false) {
			return null;
		}

		usort($files, function ($a, $b) {
			return filemtime($b) - filemtime($a);
		});

		foreach ($files as $cache_file) {
			if (in_array($cache_file, $candidates, true)) {
				continue;
			}

			$use_errors = libxml_use_internal_errors(true);
			$xml = @simplexml_load_file($cache_file);
			libxml_clear_errors();
			libxml_use_internal_errors($use_errors);

			if ($xml !== false && $xml !== null) {
				return $xml;
			}
		}

		return null;
	}

	/**
	 * Lists the installed extensions whose catalog version is newer than the
	 * installed one. The caller may pass an already fetched catalog; otherwise
	 * the local YML cache is used (never the network), so this is safe to call
	 * from any admin page. Returns an empty list on any failure.
	 *
	 * Rows carry the minimum platform version the catalog declares for the SKU
	 * and a `compatible` flag: an add-on that requires a newer DockerCart is
	 * still listed (the badge shows there is something to install) but the
	 * batch queue and the cards refuse to install it.
	 *
	 * @return array<int, array{sku: string, code: string, name: string, installed_version: string, version: string, min_version: string, compatible: bool}>
	 */
	public function getAvailableUpdates(?SimpleXMLElement $yml = null): array {
		try {
			$db = $this->registry->get('db');

			$result = $db->query(
				"SELECT `sku`, `code`, `name`, `installed_version` FROM `" . DB_PREFIX . "dockercart_extension_meta`"
			);
		} catch (\Throwable $e) {
			return array();
		}

		if (empty($result->num_rows)) {
			return array();
		}

		if ($yml === null) {
			$yml = $this->getCachedYml();
		}

		if ($yml === null) {
			return array();
		}

		try {
			$latest = $this->catalogLatest($yml);
		} catch (\Throwable $e) {
			return array();
		}

		if (empty($latest)) {
			return array();
		}

		$updates = array();

		foreach ($result->rows as $row) {
			$sku = (string)($row['sku'] ?? '');
			$installed = (string)($row['installed_version'] ?? '');

			if ($sku === '' || $installed === '' || !isset($latest[$sku])) {
				continue;
			}

			if (!version_compare($latest[$sku]['version'], $installed, '>')) {
				continue;
			}

			$name = trim((string)($row['name'] ?? ''));

			if ($name === '') {
				$name = $latest[$sku]['name'] !== '' ? $latest[$sku]['name'] : $sku;
			}

			$min_version = $latest[$sku]['min_version'];

			$updates[] = array(
				'sku' => $sku,
				'code' => (string)($row['code'] ?? ''),
				'name' => $name,
				'installed_version' => $installed,
				'version' => $latest[$sku]['version'],
				'min_version' => $min_version,
				'compatible' => !self::requiresNewerPlatform($min_version, $this->platformVersion()),
			);
		}

		usort($updates, static function (array $a, array $b): int {
			return strcasecmp($a['name'], $b['name']);
		});

		return $updates;
	}

	/**
	 * Counts installed extensions with a newer version in the catalog.
	 */
	public function countAvailableUpdates(): int {
		return count($this->getAvailableUpdates());
	}

	/**
	 * The minimum platform version the catalog publishes for one SKU. Reads the
	 * local cache only (or the catalog the caller already fetched) — an install
	 * or update request must not wait for a network round-trip just to repeat a
	 * requirement the store page already displayed. install.xml is checked
	 * separately, from the package itself.
	 */
	public function getOfferMinVersion(string $sku, ?SimpleXMLElement $yml = null): string {
		if ($sku === '') {
			return '';
		}

		if ($yml === null) {
			$yml = $this->getCachedYml();
		}

		if ($yml === null || !isset($yml->shop->offers->offer)) {
			return '';
		}

		foreach ($yml->shop->offers->offer as $offer) {
			if ((string)$offer['id'] !== $sku) {
				continue;
			}

			foreach ($offer->param as $param) {
				if ((string)$param['code'] === self::MIN_PLATFORM_PARAM) {
					return trim((string)$param);
				}
			}
		}

		return '';
	}

	/**
	 * Highest catalog version (and display name) per SKU, together with the
	 * minimum platform version the offer declares.
	 *
	 * @return array<string, array{version: string, name: string, min_version: string}>
	 */
	private function catalogLatest(SimpleXMLElement $yml): array {
		$latest = array();

		if (!isset($yml->shop->offers->offer)) {
			return $latest;
		}

		foreach ($yml->shop->offers->offer as $offer) {
			$sku = (string)$offer['id'];

			if ($sku === '') {
				continue;
			}

			$version = '';
			$min_version = '';

			foreach ($offer->param as $param) {
				$code = (string)$param['code'];

				if ($code === 'version') {
					$version = trim((string)$param);
				} elseif ($code === self::MIN_PLATFORM_PARAM) {
					$min_version = trim((string)$param);
				}
			}

			if ($version === '') {
				continue;
			}

			$name = trim((string)$offer->name);

			if ($name === '') {
				$name = trim((string)$offer->model);
			}

			if (!isset($latest[$sku]) || version_compare($version, $latest[$sku]['version'], '>')) {
				$latest[$sku] = array('version' => $version, 'name' => $name, 'min_version' => $min_version);
			}
		}

		return $latest;
	}

	/**
	 * Sanitizes store-supplied rich text: keeps the formatting tags the catalog
	 * uses, drops anything else and scrubs event handlers / javascript: URLs
	 * that strip_tags() would let through.
	 */
	public static function sanitizeHtml(string $html): string {
		// Drop whole script/style blocks first — strip_tags() would leave their
		// contents behind as visible text.
		$html = (string)preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $html);

		$html = strip_tags($html, self::HTML_ALLOWED_TAGS);

		$replacements = array(
			'/\son[a-z]+\s*=\s*"[^"]*"/i' => '',
			'/\son[a-z]+\s*=\s*\'[^\']*\'/i' => '',
			'/\son[a-z]+\s*=\s*[^\s>]+/i' => '',
			'/\b(href|src)\s*=\s*"\s*javascript:[^"]*"/i' => '$1="#"',
			'/\b(href|src)\s*=\s*\'\s*javascript:[^\']*\'/i' => '$1="#"',
			'/\b(href|src)\s*=\s*javascript:[^\s>]*/i' => '$1="#"',
		);

		foreach ($replacements as $pattern => $replacement) {
			$html = (string)preg_replace($pattern, $replacement, $html);
		}

		return $html;
	}

	/**
	 * Renders a changelog body for the store card and the "what's new" block.
	 *
	 * The portal stores changelogs as plain text, one change per line, and older
	 * rows still carry a little block HTML (`<p>`, `<ul>`). Plain text dropped into
	 * a <div> loses its line breaks — a bulleted list used to run together into one
	 * paragraph — so it becomes real paragraphs and list items here. Text that
	 * already has block markup keeps the old path: sanitize it, do not re-wrap it.
	 *
	 * @param string $text changelog body from the catalog feed or the licensing API
	 *
	 * @return string HTML for `.store-changelog-content`
	 */
	public static function changelogHtml(string $text): string {
		$text = trim(str_replace(array("\r\n", "\r"), "\n", $text));

		if ($text === '') {
			return '';
		}

		// Legacy rows are markup already; wrapping them again would nest paragraphs.
		if (preg_match('#<(?:p|ul|ol|li|br|div|h[1-6])\b#i', $text)) {
			return self::sanitizeHtml($text);
		}

		$html = '';
		$items = array();

		foreach (explode("\n", $text) as $line) {
			$line = trim($line);

			if (preg_match('/^[-*\x{2022}]\s+(.*)$/u', $line, $match)) {
				$items[] = '<li>' . htmlspecialchars($match[1], ENT_QUOTES, 'UTF-8') . '</li>';

				continue;
			}

			if ($items) {
				$html .= '<ul>' . implode('', $items) . '</ul>';
				$items = array();
			}

			if ($line !== '') {
				$html .= '<p>' . htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . '</p>';
			}
		}

		if ($items) {
			$html .= '<ul>' . implode('', $items) . '</ul>';
		}

		return $html;
	}

	public function buildCategoriesTree(SimpleXMLElement $yml): array {
		$categories = array();
		$children = array();

		foreach ($yml->shop->categories->category as $cat) {
			$id = (string) $cat['id'];
			$name = (string) $cat;
			$parent = isset($cat['parentId']) ? (string) $cat['parentId'] : null;

			$categories[$id] = array(
				'id' => $id,
				'name' => $name,
				'parent_id' => $parent,
				'children' => array(),
			);

			if ($parent !== null) {
				$children[$parent][] = $id;
			}
		}

		$tree = array();

		foreach ($categories as $id => &$cat) {
			if ($cat['parent_id'] === null) {
				$tree[] = &$cat;
			} elseif (isset($categories[$cat['parent_id']])) {
				$categories[$cat['parent_id']]['children'][] = &$cat;
			} else {
				$tree[] = &$cat;
			}
		}
		unset($cat);

		return $tree;
	}

	public function getCategoryDescendants(SimpleXMLElement $yml, string $category_id): array {
		$ids = array($category_id);
		$all_categories = array();

		foreach ($yml->shop->categories->category as $cat) {
			$all_categories[(string) $cat['id']] = array(
				'id' => (string) $cat['id'],
				'parent_id' => isset($cat['parentId']) ? (string) $cat['parentId'] : null,
			);
		}

		$stack = array($category_id);

		while (!empty($stack)) {
			$current = array_pop($stack);

			foreach ($all_categories as $id => $cat) {
				if ($cat['parent_id'] === $current && !in_array($id, $ids, true)) {
					$ids[] = $id;
					$stack[] = $id;
				}
			}
		}

		return $ids;
	}

	public function getOffers(SimpleXMLElement $yml, ?array $category_ids = null): array {
		$offers = array();

		foreach ($yml->shop->offers->offer as $offer) {
			$offer_category = (string) $offer->categoryId;

			if ($category_ids !== null && !in_array($offer_category, $category_ids, true)) {
				continue;
			}

			$pictures = array();

			foreach ($offer->picture as $pic) {
				$pictures[] = (string) $pic;
			}

			$params = array();

			foreach ($offer->param as $param) {
				$params[(string) $param['code']] = array(
					'name' => (string) $param['name'],
					'value' => (string) $param,
				);
			}

			$buy_url = '';

			if (!empty((string) $offer->url)) {
				$raw_url = (string) $offer->url;

				if (preg_match('#^https?://#', $raw_url)) {
					$buy_url = $raw_url;
				} else {
					$buy_url = self::STORE_DOMAIN . '/' . ltrim($raw_url, '/');
				}
			}

			if (empty($buy_url)) {
				$buy_url = self::STORE_DOMAIN;
			}

			$name = (string) $offer->name;

			if (empty($name)) {
				$name = (string) $offer->model;
			}

			if (empty($name)) {
				$name = 'Extension #' . (string) $offer['id'];
			}

			$description = '';

			if (isset($offer->description)) {
				$description = (string) $offer->description;
			}

			$min_version = trim((string) ($params[self::MIN_PLATFORM_PARAM]['value'] ?? ''));

			$offers[] = array(
				'id' => (string) $offer['id'],
				'sku' => (string) $offer['id'],
				'name' => $name,
				'description' => $description,
				'price' => (float) $offer->price,
				'currency' => (string) $offer->currencyId,
				'category_id' => $offer_category,
				'pictures' => $pictures,
				'params' => $params,
				'buy_url' => $buy_url,
				'available' => ((string) $offer['available']) === 'true',
				'version' => $params['version']['value'] ?? '',
				'min_version' => $min_version,
				'compatible' => !self::requiresNewerPlatform($min_version, $this->platformVersion()),
				'price_type' => $params['price_type']['value'] ?? '',
			);
		}

		return $offers;
	}

	/**
	 * Merge YML catalog offers with licensed-module data from the licensing server.
	 * Returns offers enriched with state, license_key, and version/status info.
	 */
	public function getMergedOffers(SimpleXMLElement $yml, ?array $category_ids = null): array {
		$offers = $this->getOffers($yml, $category_ids);
		$licensed_modules = $this->getLicensedModules();
		$licensed_map = array();

		foreach ($licensed_modules as $mod) {
			if (!empty($mod['sku'])) {
				$licensed_map[$mod['sku']] = $mod;
			}
		}

		// Also check local licenses (for manual key entry in local dev)
		$db = $this->registry->get('db');
		$local_result = $db->query(
			"SELECT `module_code`, `sku`, `license_key`, `status`
			 FROM `" . DB_PREFIX . "dockercart_license`"
		);
		$local_licenses = array();
		foreach ($local_result->rows as $row) {
			$local_licenses[$row['module_code']] = $row;
		}

		foreach ($offers as &$offer) {
			$offer['state'] = 'buy';
			$offer['license_key'] = null;
			$offer['license_status'] = null;
			$offer['is_licensed'] = false;
			$offer['installed_version'] = null;
			$offer['update_available'] = false;

			$sku = $offer['sku'];

			if (isset($licensed_map[$sku])) {
				$offer['is_licensed'] = true;
				$offer['license_key'] = $licensed_map[$sku]['licenseKey'] ?? null;
				$offer['license_status'] = $licensed_map[$sku]['licenseStatus'] ?? null;
			}

			$meta = $this->getInstalledMeta($sku);

			// Fallback: check the local license by the code the install wrote —
			// a theme's code is its directory name, not `dockercart_<sku>`.
			if (!$offer['is_licensed']) {
				$module_code = $meta['code'] ?? ('dockercart_' . preg_replace('/^dockercart_/i', '', $sku));

				if (isset($local_licenses[$module_code])) {
					$lic = $local_licenses[$module_code];
					$offer['is_licensed'] = true;
					$offer['license_key'] = $lic['license_key'];
					$offer['license_status'] = $lic['status'];
				}
			}

			if ($meta) {
				$offer['installed_version'] = $meta['installed_version'];
			}

			if ($offer['installed_version'] && $offer['version']) {
				if (version_compare($offer['version'], $offer['installed_version'], '>')) {
					$offer['update_available'] = true;
				}
			}

			$offer['state'] = $this->resolveState($offer);

			if (!$offer['is_licensed'] && $offer['installed_version'] === null && (float)$offer['price'] > 0) {
				$offer['state'] = 'buy';
			}
		}
		unset($offer);

		return $offers;
	}

	public function resolveState(array $offer): string {
		$installed = $offer['installed_version'] !== null;
		$licensed = !empty($offer['is_licensed']) || (float)($offer['price'] ?? 0) == 0;
		$update_available = !empty($offer['update_available']);
		$license_status = $offer['license_status'] ?? null;

		if (in_array($license_status, ['REVOKED', 'EXPIRED'], true)) {
			return strtolower($license_status);
		}

		if ($licensed && !$installed) {
			return 'install';
		}

		if ($installed && $update_available && $licensed) {
			return 'update';
		}

		if ($installed) {
			return 'up_to_date';
		}

		return 'buy';
	}

	public function getDomain(): string {
		if (defined('LICENSING_DOMAIN') && LICENSING_DOMAIN !== '') {
			return LICENSING_DOMAIN;
		}

		$domain = $_SERVER['HTTP_HOST'] ?? 'localhost';
		$domain = strtolower($domain);
		$domain = preg_replace('/^www\./', '', $domain);
		$domain = preg_replace('/:.*$/', '', $domain);

		return $domain;
	}

	public function getLicensedModules(): array {
		$domain = $this->getDomain();
		$cache_file = $this->cache_dir . 'licensed_' . md5($domain) . '.json';

		if (is_file($cache_file) && (time() - filemtime($cache_file)) < self::LICENSING_CACHE_TTL) {
			$cached = json_decode(file_get_contents($cache_file), true);

			if (is_array($cached)) {
				return $cached;
			}
		}

		$url = $this->api_url . '/api/v1/modules/by-domain?domain=' . urlencode($domain);

		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_TIMEOUT, 15);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
		curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);

		$parsed = parse_url($url);
		$gateway_ip = @gethostbyname('host.docker.internal');

		if ($gateway_ip !== 'host.docker.internal' && str_contains($parsed['host'] ?? '', 'developer.dockercart.net')) {
			curl_setopt($ch, CURLOPT_RESOLVE, array(
				$parsed['host'] . ':' . ($parsed['port'] ?? 80) . ':' . $gateway_ip
			));
		}

		$response = curl_exec($ch);
		$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		if ($http_code !== 200 || $response === false) {
			return array();
		}

		$body = json_decode($response, true);

		if (!is_array($body) || empty($body['success']) || !isset($body['data'])) {
			return array();
		}

		$this->writeCacheFile($cache_file, (string)json_encode($body['data']));

		return $body['data'];
	}

	/**
	 * Normalizes a language for the developer API: it speaks two-letter codes
	 * (`en`, `ru`, `uk`) and answers in English for anything it does not know.
	 * Accepts an admin locale (`ru-ua`) or an already mapped code (`ru`).
	 */
	private function normalizeLanguage(?string $lang): string {
		if ($lang === null) {
			try {
				return $this->resolveLanguage();
			} catch (\Throwable $e) {
				return 'en';
			}
		}

		if (preg_match('/^[a-z]{2}/', strtolower(trim($lang)), $match)) {
			return $match[0];
		}

		return 'en';
	}

	/**
	 * URL of the module endpoint. The `lang` param localizes the version
	 * changelogs the store modal shows as "What's New"; without it the API
	 * answers in English even on a Russian admin, which is why the modal used
	 * to print English release notes next to a Russian description.
	 */
	public function getModuleInfoUrl(string $sku, ?string $lang = null): string {
		return $this->api_url . '/api/v1/modules/' . urlencode($sku)
			. '?lang=' . urlencode($this->normalizeLanguage($lang));
	}

	public function getModuleInfo(string $sku, ?string $lang = null): ?array {
		$lang = $this->normalizeLanguage($lang);
		$cache_key = $sku . '|' . $lang;

		if (isset($this->module_info_cache[$cache_key])) {
			return $this->module_info_cache[$cache_key];
		}

		$url = $this->getModuleInfoUrl($sku, $lang);

		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_TIMEOUT, 15);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
		curl_setopt($ch, CURLOPT_HTTPHEADER, array('Accept: application/json'));

		$parsed = parse_url($url);
		$gateway_ip = @gethostbyname('host.docker.internal');

		if ($gateway_ip !== 'host.docker.internal' && str_contains($parsed['host'] ?? '', 'developer.dockercart.net')) {
			curl_setopt($ch, CURLOPT_RESOLVE, array(
				$parsed['host'] . ':' . ($parsed['port'] ?? 80) . ':' . $gateway_ip,
			));
		}

		$response = curl_exec($ch);
		$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		if ($http_code !== 200 || $response === false) {
			return null;
		}

		$body = json_decode($response, true);

		if (!is_array($body) || empty($body['success']) || !isset($body['data'])) {
			return null;
		}

		$this->module_info_cache[$cache_key] = $body['data'];

		return $body['data'];
	}

	/**
	 * Version list for one module — the source of the "What's New" blocks. The
	 * language is passed through to the module endpoint so the changelogs match
	 * the admin language (the YML feed is localized the same way).
	 */
	public function getModuleVersions(string $sku, ?string $lang = null): array {
		$data = $this->getModuleInfo($sku, $lang);

		return $data['versions'] ?? array();
	}

	public function getDownloadUrl(string $sku, string $version_id, string $license_key): ?array {
		$domain = $this->getDomain();

		$url = $this->api_url . '/api/v1/modules/' . urlencode($sku)
			. '/versions/' . urlencode($version_id)
			. '/download?domain=' . urlencode($domain);

		if (!empty($license_key)) {
			$url .= '&key=' . urlencode($license_key);
		}

		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_TIMEOUT, 30);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
		curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);

		$parsed = parse_url($url);
		$gateway_ip = @gethostbyname('host.docker.internal');

		if ($gateway_ip !== 'host.docker.internal' && str_contains($parsed['host'] ?? '', 'developer.dockercart.net')) {
			curl_setopt($ch, CURLOPT_RESOLVE, array(
				$parsed['host'] . ':' . ($parsed['port'] ?? 80) . ':' . $gateway_ip
			));
		}

		$response = curl_exec($ch);
		$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		if ($http_code !== 200 || $response === false) {
			return null;
		}

		$body = json_decode($response, true);

		if (!is_array($body) || empty($body['success']) || !isset($body['data']['downloadUrl'])) {
			return null;
		}

		return $body['data'];
	}

	public function getInstalledMeta(string $sku): ?array {
		$db = $this->registry->get('db');

		$result = $db->query(
			"SELECT * FROM `" . DB_PREFIX . "dockercart_extension_meta`
			 WHERE `sku` = '" . $db->escape($sku) . "'"
		);

		return $result->num_rows ? $result->row : null;
	}

	public function getInstalledMetaByCode(string $code): ?array {
		$db = $this->registry->get('db');

		$result = $db->query(
			"SELECT * FROM `" . DB_PREFIX . "dockercart_extension_meta`
			 WHERE `code` = '" . $db->escape($code) . "'"
		);

		return $result->num_rows ? $result->row : null;
	}

	public function setInstalledMeta(
		string $code,
		string $sku,
		string $version,
		string $source = 'store',
		?int $extension_install_id = null,
		?string $name = null,
		?string $author = null,
		?string $author_email = null,
		?string $license_type = null,
		?string $link = null,
		string $extension_type = 'module'
	): void {
		$db = $this->registry->get('db');

		$column_sql = '';
		$update_sql = '';

		if ($name !== null) {
			$column_sql .= "`name` = '" . $db->escape($name) . "', ";
			$update_sql .= "`name` = VALUES(`name`), ";
		}
		if ($author !== null) {
			$column_sql .= "`author` = '" . $db->escape($author) . "', ";
			$update_sql .= "`author` = VALUES(`author`), ";
		}
		if ($author_email !== null) {
			$column_sql .= "`author_email` = '" . $db->escape($author_email) . "', ";
			$update_sql .= "`author_email` = VALUES(`author_email`), ";
		}
		if ($license_type !== null) {
			$column_sql .= "`license_type` = '" . $db->escape($license_type) . "', ";
			$update_sql .= "`license_type` = VALUES(`license_type`), ";
		}
		if ($link !== null) {
			$column_sql .= "`link` = '" . $db->escape($link) . "', ";
			$update_sql .= "`link` = VALUES(`link`), ";
		}

		$db->query(
			"INSERT INTO `" . DB_PREFIX . "dockercart_extension_meta`
			 SET `code` = '" . $db->escape($code) . "',
			     `sku` = '" . $db->escape($sku) . "',
			     `installed_version` = '" . $db->escape($version) . "',
			     `source` = '" . $db->escape($source) . "',
			     `extension_type` = '" . $db->escape($extension_type) . "',
			     `extension_install_id` = " . ($extension_install_id !== null ? (int)$extension_install_id : 'NULL') . ",
			     " . $column_sql . "
			     `date_added` = NOW(),
			     `date_modified` = NOW()
			 ON DUPLICATE KEY UPDATE
			     `installed_version` = VALUES(`installed_version`),
			     `extension_type` = VALUES(`extension_type`),
			     `sku` = VALUES(`sku`),
			     `extension_install_id` = VALUES(`extension_install_id`),
			     " . $update_sql . "
			     `date_modified` = NOW()"
		);
	}

	public function updateInstalledMetaVersion(string $code, string $version): void {
		$db = $this->registry->get('db');

		$db->query(
			"UPDATE `" . DB_PREFIX . "dockercart_extension_meta`
			 SET `installed_version` = '" . $db->escape($version) . "',
			     `date_modified` = NOW()
			 WHERE `code` = '" . $db->escape($code) . "'"
		);
	}

	public function updateInstalledMetaExtensionInstallId(string $code, int $extension_install_id): void {
		$db = $this->registry->get('db');

		$db->query(
			"UPDATE `" . DB_PREFIX . "dockercart_extension_meta`
			 SET `extension_install_id` = '" . (int)$extension_install_id . "',
			     `date_modified` = NOW()
			 WHERE `code` = '" . $db->escape($code) . "'"
		);
	}

	public function removeInstalledMeta(string $code): void {
		$db = $this->registry->get('db');

		$db->query(
			"DELETE FROM `" . DB_PREFIX . "dockercart_extension_meta`
			 WHERE `code` = '" . $db->escape($code) . "'"
		);
	}

	/**
	 * Renders the "what's new" list: the version being installed plus every
	 * intermediate release, newest first.
	 *
	 * The catalog returns versions newest-first, and the old implementation kept
	 * walking *past* the installed version after it found it — so an update to
	 * 1.9 while running 1.8 also listed 1.7 and older releases as "what's new".
	 * Bound both ends explicitly and sort, so neither the API order nor a gap in
	 * the release history can flip the list again.
	 *
	 * @param array<int, array<string, mixed>> $versions     versions from the store API
	 * @param string                           $from_version installed version ('' or '0.0.0' = fresh install)
	 * @param string                           $to_version   version being installed ('' = resolve the current one)
	 *
	 * @return string HTML for `.store-changelog-version` blocks
	 */
	public function getChangelogHtml(array $versions, string $from_version, string $to_version = ''): string {
		$from = trim($from_version);
		$to = trim($to_version);
		$fresh_install = $from === '' || $from === '0.0.0';

		if ($fresh_install && $to === '') {
			$to = $this->getCurrentVersion($versions);
		}

		$list = array();

		foreach ($versions as $ver) {
			$v = (string)($ver['version'] ?? '');

			if ($v === '' || trim((string)($ver['changelog'] ?? '')) === '') {
				continue;
			}

			if ($to !== '' && version_compare($v, $to, '>')) {
				continue;
			}

			if ($fresh_install) {
				// A fresh install has no "from" boundary — the target release is the story.
				if ($to !== '' && version_compare($v, $to, '!=')) {
					continue;
				}
			} elseif (version_compare($v, $from, '<=')) {
				continue;
			}

			$list[] = $ver;
		}

		usort($list, static function (array $a, array $b): int {
			return version_compare((string)$b['version'], (string)$a['version']);
		});

		$html = '';

		foreach ($list as $ver) {
			$v = (string)$ver['version'];

			$html .= '<div class="store-changelog-version">';
			$html .= '<strong>v' . htmlspecialchars($v, ENT_QUOTES, 'UTF-8') . '</strong>';
			$html .= '<div class="store-changelog-content">' . self::changelogHtml((string)$ver['changelog']) . '</div>';
			$html .= '</div>';
		}

		return $html;
	}

	/**
	 * The version an install/update would land on: the row the API marks as
	 * current, else the highest version in the list.
	 *
	 * @param array<int, array<string, mixed>> $versions
	 */
	public function getCurrentVersion(array $versions): string {
		$highest = '';

		foreach ($versions as $ver) {
			$v = (string)($ver['version'] ?? '');

			if (!empty($ver['isCurrent'])) {
				return $v;
			}

			if ($v !== '' && ($highest === '' || version_compare($v, $highest, '>'))) {
				$highest = $v;
			}
		}

		return $highest;
	}
}
