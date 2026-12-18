<?php
/**
 * Reference data is cached on the storefront and invalidated by every writer.
 *
 * `layout_route` / `layout_module`, `oc_module`, `oc_banner`, `oc_extension` and
 * `oc_event` change only when an admin saves something, yet the storefront read
 * them on every page: four layout columns ask for a route→layout mapping whose
 * SQL is `'route' LIKE route` (the column is the pattern — a full scan plus a
 * filesort, no index can help), the homepage asks for ~10 module settings, 3
 * banners and the extension list 2–4 times.
 *
 * Caching them is only safe if **every** writer drops the prefix. That is what
 * this file pins: the catalog model reads through `$this->cache`, and each admin
 * model that writes the table starts its write path with `cache->delete(...)`.
 * A new writer that forgets the delete would otherwise serve a stale layout or a
 * missing payment method for up to an hour.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * In-memory cache adaptor with the prefix-delete semantics of the real ones.
 */
final class ReferenceDataTestCache {
	/** @var array<string, mixed> */
	public array $data = [];

	public int $gets = 0;

	public int $sets = 0;

	public function get($key) {
		$this->gets++;

		return array_key_exists($key, $this->data) ? $this->data[$key] : false;
	}

	public function set($key, $value, $expire = null) {
		$this->sets++;
		$this->data[$key] = $value;

		return true;
	}

	public function delete($key) {
		foreach (array_keys($this->data) as $stored) {
			if (strpos((string) $stored, (string) $key) === 0) {
				unset($this->data[$stored]);
			}
		}

		return true;
	}
}

/**
 * Builds the catalog layout model on a fake DB/cache.
 *
 * @return array{0: object, 1: FakeDb, 2: ReferenceDataTestCache}
 */
function reference_layout_model(): array {
	static $model = null;
	static $db = null;
	static $cache = null;

	if ($model !== null) {
		return array($model, $db, $cache);
	}

	require_once UPLOAD_DIR . '/catalog/model/design/layout.php';

	$config = new Config();
	$config->set('config_store_id', 0);

	$db = new FakeDb();
	$cache = new ReferenceDataTestCache();

	$registry = new Registry();
	$registry->set('config', $config);
	$registry->set('db', $db);
	$registry->set('cache', $cache);

	$model = new ModelDesignLayout($registry);

	return array($model, $db, $cache);
}

return array(
	'a route→layout lookup matches the active theme only' => static function (): void {
		require_once UPLOAD_DIR . '/catalog/model/design/layout.php';

		$config = new Config();
		$config->set('config_store_id', 0);
		$config->set('template_directory', 'boston/template/');

		$db = new FakeDb();
		$cache = new ReferenceDataTestCache();

		$registry = new Registry();
		$registry->set('config', $config);
		$registry->set('db', $db);
		$registry->set('cache', $cache);

		$model = new ModelDesignLayout($registry);

		$db->pushResult(array(array('layout_id' => 7)));
		Assert::same(7, $model->getLayout('common/home'), 'the theme row is read');

		$sql = (string) $db->queries[count($db->queries) - 1];

		Assert::contains("AND l.theme = 'boston'", $sql, 'the theme directory scopes the lookup');
		Assert::notContains("l.theme = ''", $sql, 'there is no shared fallback');
		Assert::notContains('(l.theme <> \'\')', $sql, 'there is no theme-beats-shared precedence');
		Assert::contains('ORDER BY lr.route DESC LIMIT 1', $sql, 'the legacy tie-break is the only ordering');
		Assert::contains("lr.store_id = '0'", $sql, 'the store still scopes the binding');

		$keys = array_keys($cache->data);
		Assert::true(!empty($keys), 'the answer is cached');

		foreach ($keys as $key) {
			Assert::contains('.boston.', (string) $key, 'the cache key carries the theme: ' . $key);
			Assert::true((bool) preg_match('/^[A-Za-z0-9._-]+$/', (string) $key), 'cache key stays adapter-safe');
		}

		// A split app without startup/theme has no template_directory: it reads
		// the platform default theme — what the shared layouts used to cover.
		$config->set('template_directory', '');

		$db->pushResult(array(array('layout_id' => 4)));
		Assert::same(4, $model->getLayout('information/contact'), 'no resolved theme → the default theme');

		$sql = (string) $db->queries[count($db->queries) - 1];
		Assert::contains("AND l.theme = 'dockercart'", $sql, 'the platform default theme scopes the lookup');

		$keys = array_keys($cache->data);
		Assert::contains('.dockercart.', (string) $keys[count($keys) - 1], 'the default theme rides in the cache key');
	},

	'a route→layout lookup is served from cache on the second call' => static function (): void {
		[$model, $db, $cache] = reference_layout_model();

		$cache->delete('layout');
		$before = count($db->queries);

		$db->pushResult(array(array('layout_id' => 7)));

		Assert::same(7, $model->getLayout('product/category'), 'the first call reads the row');
		Assert::same($before + 1, count($db->queries), 'exactly one query');

		Assert::same(7, $model->getLayout('product/category'), 'the second call is a cache hit');
		Assert::same($before + 1, count($db->queries), 'no second query');

		// A different route is a different key.
		$db->pushResult(array(array('layout_id' => 9)));
		Assert::same(9, $model->getLayout('product/product'), 'another route is looked up separately');
		Assert::same($before + 2, count($db->queries), 'one query per distinct route');
	},

	'a route with no layout is cached as 0, not re-queried' => static function (): void {
		[$model, $db, $cache] = reference_layout_model();

		$cache->delete('layout');
		$before = count($db->queries);

		Assert::same(0, $model->getLayout('information/contact'), 'no layout_route row → 0');
		Assert::same(0, $model->getLayout('information/contact'), 'and the miss is cached too');
		Assert::same($before + 1, count($db->queries), 'a cached 0 must not fall back to a query');
	},

	'a layout theme lookup is cached per layout' => static function (): void {
		[$model, $db, $cache] = reference_layout_model();

		$cache->delete('layout');
		$before = count($db->queries);

		$db->pushResult(array(array('theme' => 'dockercart')));
		Assert::same('dockercart', $model->getLayoutTheme(7), 'the theme row is read');
		Assert::same($before + 1, count($db->queries), 'one query');
		Assert::same('dockercart', $model->getLayoutTheme(7), 'second call is a cache hit');
		Assert::same($before + 1, count($db->queries), 'no second query');

		$db->pushResult(array(array('theme' => 'boston')));
		Assert::same('boston', $model->getLayoutTheme(8), 'another layout is another row');
		Assert::same($before + 2, count($db->queries), 'a different layout is a new query');
	},

	'layout modules are cached per layout and position' => static function (): void {
		[$model, $db, $cache] = reference_layout_model();

		$cache->delete('layout');
		$before = count($db->queries);

		$db->pushResult(array(array('layout_id' => 7, 'code' => 'module.x', 'position' => 'column_left', 'sort_order' => 1)));

		$first = $model->getLayoutModules(7, 'column_left');
		Assert::same(1, count($first), 'the row set comes back');
		Assert::same($before + 1, count($db->queries), 'one query');

		Assert::same($first, $model->getLayoutModules(7, 'column_left'), 'second call is a hit');
		Assert::same($before + 1, count($db->queries), 'no second query');
	},

	'the cache key survives the file adaptor sanitizer' => static function (): void {
		[$model, $db, $cache] = reference_layout_model();

		$cache->delete('layout');
		$db->pushResult(array(array('layout_id' => 7)));
		$model->getLayout('product/category');

		$keys = array_keys($cache->data);

		Assert::true(!empty($keys), 'something was cached');

		// The file adaptor strips everything but [A-Z0-9._-], so a raw
		// `product/category` would collide with `productcategory`.
		foreach ($keys as $key) {
			Assert::true((bool) preg_match('/^[A-Za-z0-9._-]+$/', (string) $key), 'cache key is adapter-safe: ' . $key);
			Assert::true(strpos((string) $key, '/') === false, 'the route is hashed, not embedded');
		}
	},

	'every catalog reader goes through the cache' => static function (): void {
		$readers = array(
			'upload/catalog/model/design/layout.php' => array("'layout.route.'", "'layout.modules.'", "'layout.theme.'"),
			'upload/catalog/model/setting/module.php' => array("'module.'"),
			'upload/catalog/model/design/banner.php' => array("'banner.'"),
			'upload/catalog/model/setting/event.php' => array("'event.catalog'"),
			'upload/catalog/model/setting/extension.php' => array("'extension.'"),
			'upload/admin/model/setting/extension.php' => array("'extension.'"),
		);

		foreach ($readers as $file => $keys) {
			$source = repo_file($file);

			Assert::contains('$this->cache->get(', $source, $file . ' reads through the cache');
			Assert::contains('$this->cache->set(', $source, $file . ' fills the cache');

			foreach ($keys as $key) {
				Assert::contains($key, $source, $file . ' uses ' . $key);
			}
		}
	},

	/**
	 * Scans upload/ for SQL that writes one of the cached tables.
	 *
	 * Heuristic on purpose: it looks for a write keyword within the same
	 * statement string as the quoted table name, so `DB_PREFIX . "layout_module`
	 * and `` `extension` `` both match while `'module'` used as a *value* does
	 * not. A false positive only means "add the flush (or the exemption)", which
	 * is the safe direction.
	 *
	 * @return array<string, array<int, string>> file => tables
	 */
	$writers_of_cached_tables = static function (): array {
		$tables = array('layout_route', 'layout_module', 'module', 'banner', 'banner_image', 'extension', 'event');
		$skip = array('/upload/bin/', '/upload/image/', '/upload/javascript/', '/upload/stylesheet/');
		$found = array();

		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(REPO_ROOT . '/upload', FilesystemIterator::SKIP_DOTS));

		foreach ($iterator as $file) {
			if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php') {
				continue;
			}

			$path = str_replace('\\', '/', $file->getPathname());

			foreach ($skip as $fragment) {
				if (strpos($path, $fragment) !== false) {
					continue 2;
				}
			}

			$source = (string) file_get_contents($path);

			foreach ($tables as $table) {
				$pattern = '/\b(?:INSERT\s+(?:IGNORE\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\b[^;]{0,200}?["`]' . preg_quote($table, '/') . '["`\s]/is';

				if (preg_match($pattern, $source)) {
					$found[str_replace(REPO_ROOT . '/', '', $path)][] = $table;
				}
			}
		}

		return $found;
	},

	'every writer of a cached table drops the prefix it invalidates' => static function () use ($writers_of_cached_tables): void {
		$prefix_of = array(
			'layout_route' => 'layout',
			'layout_module' => 'layout',
			'module' => 'module',
			'banner' => 'banner',
			'banner_image' => 'banner',
			'extension' => 'extension',
			'event' => 'event',
		);

		$writers = $writers_of_cached_tables();

		Assert::true(!empty($writers), 'the scanner must find at least one writer');

		foreach ($writers as $file => $tables) {
			$source = repo_file($file);

			foreach (array_unique($tables) as $table) {
				$prefix = $prefix_of[$table];

				Assert::contains(
					"cache->delete('" . $prefix . "')",
					$source,
					$file . ' writes `' . $table . '` but never drops the `' . $prefix . '` cache — the storefront would serve a stale copy for an hour'
				);
			}
		}
	},

	'the known writers are exactly the ones the scanner finds' => static function () use ($writers_of_cached_tables): void {
		// If a new file starts writing one of these tables, the assertion above
		// fails until it invalidates. This list documents *what* is expected to
		// exist, so a silently-deleted writer does not go unnoticed either.
		$expected = array(
			'upload/admin/controller/extension/module/dockercart_checkout.php',
			'upload/admin/controller/extension/module/dockercart_search.php',
			'upload/admin/model/design/banner.php',
			'upload/admin/model/design/layout.php',
			'upload/admin/model/design/theme_scheme.php',
			'upload/admin/model/extension/module/dockercart_blog.php',
			'upload/admin/model/extension/module/dockercart_compare.php',
			'upload/admin/model/localisation/language.php',
			'upload/admin/model/setting/event.php',
			'upload/admin/model/setting/extension.php',
			'upload/admin/model/setting/module.php',
			'upload/admin/model/setting/store.php',
		);

		$found = array_keys($writers_of_cached_tables());
		sort($found);
		sort($expected);

		Assert::same($expected, $found, 'the set of code that writes a cached table changed — review its invalidation');
	},

	'the event/extension uninstall path clears both lists' => static function (): void {
		$source = repo_file('upload/admin/model/setting/event.php');

		Assert::contains("cache->delete('event')", $source, 'event list is invalidated');
		Assert::contains("cache->delete('extension')", $source, 'the uninstall also removes an extension row');
	},
);
