<?php
/**
 * Theme page scheme — importer behaviour (idempotency, merge, revert).
 *
 * `Dockercart\Theme\Importer` owns no SQL: the store is behind
 * `Dockercart\Theme\Repository`, so an in-memory implementation exercises the
 * real flow — first apply, re-apply, operator edits, a second store, revert —
 * without a database.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Theme\Importer;

/**
 * In-memory store for the importer.
 */
final class ThemeSchemeMemoryRepository implements \Dockercart\Theme\Repository {
	/** @var array<string, int> */
	public array $languages = array('en-gb' => 1, 'uk-ua' => 2, 'ru-ua' => 3);

	/** @var array<int, string> */
	public array $modules = array('category', 'featured', 'slideshow', 'banner', 'latest');

	/** @var array<int, int> */
	public array $stores = array(0);

	/** @var array<int, array<string, mixed>> layout id => row */
	public array $layouts = [];

	/** @var array<int, array<string, mixed>> module id => row */
	public array $instances = [];

	/** @var array<int, array<string, mixed>> banner id => row */
	public array $banners = [];

	/** @var array<string, array<string, mixed>> */
	public array $applied = [];

	/** @var array<int, string> */
	public array $calls = [];

	public int $sequence = 100;

	private bool $transaction = false;

	public function languages(): array {
		return $this->languages;
	}

	public function installedModules(): array {
		return $this->modules;
	}

	public function stores(): array {
		return $this->stores;
	}

	public function layoutByScheme(string $theme, string $scheme_key): ?array {
		foreach ($this->layouts as $layout) {
			if ($layout['theme'] === $theme && $layout['scheme_key'] === $scheme_key) {
				return $layout;
			}
		}

		return null;
	}

	public function unclaimedLayouts(string $theme): array {
		$layouts = array();

		foreach ($this->layouts as $layout) {
			if ($layout['theme'] === $theme && $layout['scheme_key'] === '') {
				$layouts[] = $layout;
			}
		}

		return $layouts;
	}

	public function unclaimedModules(string $theme): array {
		$modules = array();

		foreach ($this->instances as $instance) {
			if ($instance['scheme_theme'] === $theme && $instance['scheme_key'] === '') {
				$modules[] = $instance;
			}
		}

		return $modules;
	}

	public function claimLayout(int $layout_id, string $scheme_key): void {
		$this->calls[] = 'claimLayout';

		$this->layouts[$layout_id]['scheme_key'] = $scheme_key;
	}

	public function claimModule(int $module_id, string $scheme_key): void {
		$this->calls[] = 'claimModule';

		$this->instances[$module_id]['scheme_key'] = $scheme_key;
	}

	public function layoutRoutes(int $layout_id): array {
		return $this->layouts[$layout_id]['routes'] ?? array();
	}

	public function layoutModules(int $layout_id): array {
		return $this->layouts[$layout_id]['modules'] ?? array();
	}

	public function layoutNames(int $layout_id): array {
		return $this->layouts[$layout_id]['names'] ?? array();
	}

	public function createLayout(array $data): int {
		$this->calls[] = 'createLayout';

		$layout_id = ++$this->sequence;

		$this->layouts[$layout_id] = array(
			'layout_id' => $layout_id,
			'name' => $data['name'],
			'theme' => $data['theme'],
			'scheme_key' => $data['scheme_key'],
			'names' => $data['names'],
			'routes' => $data['routes'],
			'modules' => $data['modules'],
		);

		return $layout_id;
	}

	public function updateLayout(int $layout_id, array $data): void {
		$this->calls[] = 'updateLayout';

		$this->layouts[$layout_id]['name'] = $data['name'];
		$this->layouts[$layout_id]['names'] = $data['names'];
		$this->layouts[$layout_id]['routes'] = $data['routes'];
		$this->layouts[$layout_id]['modules'] = $data['modules'];
	}

	public function deleteLayout(int $layout_id): void {
		$this->calls[] = 'deleteLayout';

		unset($this->layouts[$layout_id]);
	}

	public function saveRoutes(int $layout_id, int $store_id, array $routes): void {
		$this->calls[] = 'saveRoutes';

		$kept = array();

		foreach ($this->layouts[$layout_id]['routes'] as $row) {
			if ((int)$row['store_id'] !== $store_id) {
				$kept[] = $row;
			}
		}

		foreach ($routes as $route) {
			$kept[] = array('store_id' => $store_id, 'route' => (string)$route);
		}

		$this->layouts[$layout_id]['routes'] = $kept;
	}

	public function deleteRoutes(int $layout_id, int $store_id): void {
		$this->calls[] = 'deleteRoutes';

		$kept = array();

		foreach ($this->layouts[$layout_id]['routes'] ?? array() as $row) {
			if ((int)$row['store_id'] !== $store_id) {
				$kept[] = $row;
			}
		}

		$this->layouts[$layout_id]['routes'] = $kept;
	}

	public function routeStores(int $layout_id): array {
		$stores = array();

		foreach ($this->layouts[$layout_id]['routes'] ?? array() as $row) {
			$stores[(int)$row['store_id']] = (int)$row['store_id'];
		}

		ksort($stores);

		return array_values($stores);
	}

	public function moduleByScheme(string $theme, string $scheme_key): ?array {
		foreach ($this->instances as $instance) {
			if ($instance['scheme_theme'] === $theme && $instance['scheme_key'] === $scheme_key) {
				return $instance;
			}
		}

		return null;
	}

	public function schemeInstances(string $theme): array {
		$instances = array();

		foreach ($this->instances as $module_id => $instance) {
			if ($instance['scheme_theme'] === $theme && (string)$instance['scheme_key'] !== '') {
				$instances[(int)$module_id] = (string)$instance['scheme_key'];
			}
		}

		return $instances;
	}

	public function module(int $module_id): ?array {
		return $this->instances[$module_id] ?? null;
	}

	public function createModule(string $code, array $data, string $theme, string $scheme_key): int {
		$this->calls[] = 'createModule';

		$module_id = ++$this->sequence;

		$this->instances[$module_id] = array(
			'module_id' => $module_id,
			'name' => (string)$data['name'],
			'code' => $code,
			'scheme_theme' => $theme,
			'scheme_key' => $scheme_key,
			'setting' => $data,
		);

		return $module_id;
	}

	public function updateModule(int $module_id, array $data): void {
		$this->calls[] = 'updateModule';

		$this->instances[$module_id]['name'] = (string)$data['name'];
		$this->instances[$module_id]['setting'] = $data;
	}

	public function deleteModule(int $module_id): void {
		$this->calls[] = 'deleteModule';

		unset($this->instances[$module_id]);

		foreach ($this->layouts as $layout_id => $layout) {
			$modules = array();

			foreach ($layout['modules'] as $module) {
				if ($module['code'] !== $module['code'] . '.' . $module_id && !str_ends_with((string)$module['code'], '.' . $module_id)) {
					$modules[] = $module;
				}
			}

			$this->layouts[$layout_id]['modules'] = $modules;
		}
	}

	public function banner(int $banner_id): ?array {
		return $this->banners[$banner_id] ?? null;
	}

	public function bannersByName(array $names): array {
		$needles = array_map(static function ($name): string {
			return mb_strtolower(trim((string)$name));
		}, $names);

		$ids = array();

		foreach ($this->banners as $banner) {
			$haystack = array_merge(array((string)$banner['name']), array_map('strval', $banner['descriptions']));

			foreach ($haystack as $candidate) {
				if (in_array(mb_strtolower(trim($candidate)), $needles, true)) {
					$ids[] = (int)$banner['banner_id'];
					break;
				}
			}
		}

		sort($ids);

		return $ids;
	}

	public function applied(int $store_id, string $theme, string $scheme_key): ?array {
		return $this->applied[$store_id . ':' . $theme . ':' . $scheme_key] ?? null;
	}

	public function saveApplied(int $store_id, string $theme, string $scheme_key, string $version, array $snapshot): void {
		$this->calls[] = 'saveApplied';

		$this->applied[$store_id . ':' . $theme . ':' . $scheme_key] = array(
			'version' => $version,
			'applied_at' => '2026-01-01 00:00:00',
			'snapshot' => $snapshot,
		);
	}

	public function deleteApplied(int $store_id, string $theme, string $scheme_key): void {
		unset($this->applied[$store_id . ':' . $theme . ':' . $scheme_key]);
	}

	public function begin(): void {
		$this->calls[] = 'begin';
		$this->transaction = true;
	}

	public function commit(): void {
		$this->calls[] = 'commit';
		$this->transaction = false;
	}

	public function rollback(): void {
		$this->calls[] = 'rollback';
		$this->transaction = false;
	}

	public function inTransaction(): bool {
		return $this->transaction;
	}

	/**
	 * Convenience for assertions: the layout a key resolved to.
	 *
	 * @return array<string, mixed>|null
	 */
	public function layout(string $theme, string $key): ?array {
		return $this->layoutByScheme($theme, $key);
	}
}

/**
 * Writes a scheme file and returns its path.
 *
 * @param array<string, mixed> $document
 */
function theme_scheme_write(array $document): string {
	// The importer falls back to the containing directory as the theme name.
	$directory = sys_get_temp_dir() . '/dockercart-scheme-' . bin2hex(random_bytes(6)) . '/boston';

	if (!is_dir($directory)) {
		mkdir($directory, 0777, true);
	}

	$file = $directory . '/' . \Dockercart\Theme\Scheme::FILE;

	file_put_contents($file, (string)json_encode($document));

	return $file;
}

/**
 * A two-module home layout, one instance, plus a category layout that only
 * places a plain module.
 *
 * @return array<string, mixed>
 */
function theme_scheme_document(string $revision = 'one'): array {
	$modules = array(
		array(
			'position' => 'content_top',
			'sort' => 0,
			'code' => 'slideshow',
			'instance' => array(
				'key' => 'home-hero',
				'name' => array('en-gb' => 'Homepage hero', 'ru-ua' => 'Герой главной'),
				'setting' => array('banner_id' => '$banner:home-slideshow', 'status' => '1'),
			),
		),
		array(
			'position' => 'content_top',
			'sort' => 1,
			'code' => 'featured',
			'instance' => array(
				'key' => 'home-featured',
				'name' => array('en-gb' => 'Homepage featured'),
				'setting' => array('limit' => '8', 'category_filter' => 'latest'),
			),
		),
	);

	if ($revision === 'two') {
		$modules[] = array(
			'position' => 'content_top',
			'sort' => 2,
			'code' => 'latest',
			'instance' => array(
				'key' => 'home-latest',
				'name' => array('en-gb' => 'Homepage latest'),
			),
		);
	}

	return array(
		'version' => 1,
		'theme' => 'boston',
		'name' => array('en-gb' => 'Boston default'),
		'banners' => array(
			'home-slideshow' => array(
				'name' => array('en-gb' => 'Slideshow on the Homepage', 'ru-ua' => 'Слайд-шоу на головній сторінці'),
				'required' => true,
			),
		),
		'layout' => array(
			array(
				'key' => 'home',
				'name' => array('en-gb' => 'Homepage', 'ru-ua' => 'Головна'),
				'routes' => array('common/home'),
				'modules' => $modules,
			),
			array(
				'key' => 'category',
				'name' => array('en-gb' => 'Category list'),
				'routes' => array('product/category'),
				'modules' => array(
					array('position' => 'column_left', 'sort' => 0, 'code' => 'category'),
				),
			),
		),
	);
}

/**
 * Repository with the demo banner already in place.
 */
function theme_scheme_store(): ThemeSchemeMemoryRepository {
	$repository = new ThemeSchemeMemoryRepository();

	$repository->banners[7] = array(
		'banner_id' => 7,
		'name' => 'Slideshow on the Homepage',
		'descriptions' => array(1 => 'Slideshow on the Homepage', 3 => 'Слайд-шоу на главной странице'),
	);

	return $repository;
}

return array(
	'scheme apply: first run creates layouts, instances, routes and the snapshot' => static function (): void {
		$repository = theme_scheme_store();
		$importer = new Importer($repository);
		$file = theme_scheme_write(theme_scheme_document());

		$result = $importer->apply($file, 0, array('default_language_id' => 2));

		Assert::true($result['ok'], 'apply ok: ' . implode(', ', $result['errors']));
		Assert::same('create', $result['layouts']['home']['action'], 'home created');
		Assert::same('create', $result['layouts']['category']['action'], 'category created');
		Assert::same('create', $result['instances']['home-hero']['action'], 'hero instance created');
		Assert::same('create', $result['instances']['home-featured']['action'], 'second instance created too');

		$home = $repository->layout('boston', 'home');
		Assert::true($home !== null, 'layout stored under theme+key');

		$hero = $repository->instances[(int)substr((string)$home['modules'][0]['code'], -3)];
		Assert::same('slideshow', $hero['code'], 'instance code');
		Assert::same('7', $hero['setting']['banner_id'], '$banner reference resolved to the banner id');
		Assert::same('1', $hero['setting']['status'], 'status defaulted so the storefront renders it');

		$applied = $repository->applied(0, 'boston', 'default');
		Assert::true($applied !== null, 'snapshot stored');
		Assert::same('Головна', $applied['snapshot']['layouts']['home']['state']['names'][3] ?? null, 'ru-ua name mapped to language 3');
		Assert::same('Homepage', $applied['snapshot']['layouts']['home']['state']['names'][1] ?? null, 'en-gb name mapped to language 1');

		@unlink($file);
	},

	'scheme apply: the second run changes nothing and creates no duplicates' => static function (): void {
		$repository = theme_scheme_store();
		$importer = new Importer($repository);
		$file = theme_scheme_write(theme_scheme_document());

		$importer->apply($file, 0);
		$layouts = count($repository->layouts);
		$instances = count($repository->instances);

		$repository->calls = array();
		$result = $importer->apply($file, 0);

		Assert::true($result['ok'], 'second apply ok');
		Assert::same($layouts, count($repository->layouts), 'no duplicate layout');
		Assert::same($instances, count($repository->instances), 'no duplicate instance');

		foreach ($result['layouts'] as $entry) {
			Assert::same('unchanged', $entry['action'], 'layout unchanged');
		}

		foreach ($result['instances'] as $entry) {
			Assert::same('unchanged', $entry['action'], 'instance unchanged');
		}

		Assert::same(false, in_array('createLayout', $repository->calls, true), 'nothing re-created');
		Assert::same(false, in_array('createModule', $repository->calls, true), 'no instance re-created');

		@unlink($file);
	},

	'scheme apply: a local edit survives a re-apply, reset overwrites it' => static function (): void {
		$repository = theme_scheme_store();
		$importer = new Importer($repository);
		$file = theme_scheme_write(theme_scheme_document());

		$importer->apply($file, 0);
		$home = $repository->layout('boston', 'home');

		// The operator moves the module in the builder: same module, other sort.
		$repository->layouts[$home['layout_id']]['modules'][0]['sort_order'] = 9;

		$file2 = theme_scheme_write(theme_scheme_document('two'));
		$result = $importer->apply($file2, 0);

		Assert::true($result['ok'], 'apply ok');
		Assert::same('keep', $result['layouts']['home']['action'], 'edited layout kept');
		Assert::same(9, $repository->layouts[$home['layout_id']]['modules'][0]['sort_order'], 'operator order intact');

		$result = $importer->apply($file2, 0, array('reset' => true));

		Assert::true($result['ok'], 'reset ok');
		Assert::same('update', $result['layouts']['home']['action'], 'reset overwrites');
		Assert::same(0, $repository->layouts[$home['layout_id']]['modules'][0]['sort_order'], 'document order restored');

		@unlink($file);
		@unlink($file2);
	},

	'scheme apply: an edited instance is not overwritten' => static function (): void {
		$repository = theme_scheme_store();
		$importer = new Importer($repository);
		$file = theme_scheme_write(theme_scheme_document());

		$importer->apply($file, 0);

		$hero = $repository->moduleByScheme('boston', 'home-hero');
		$repository->instances[$hero['module_id']]['setting']['limit'] = '4';

		$file2 = theme_scheme_write(theme_scheme_document('two'));
		$result = $importer->apply($file2, 0);

		Assert::true($result['ok'], 'apply ok');
		Assert::same('keep', $result['instances']['home-hero']['action'], 'edited instance kept');
		Assert::same('4', $repository->instances[$hero['module_id']]['setting']['limit'], 'operator value kept');

		@unlink($file);
		@unlink($file2);
	},

	'scheme apply: an unresolved banner skips its module, the rest still applies' => static function (): void {
		$repository = new ThemeSchemeMemoryRepository();
		$importer = new Importer($repository);
		$file = theme_scheme_write(theme_scheme_document());

		$preview = $importer->preview($file, 0);

		Assert::true($preview['ok'], 'preview ok');
		Assert::same(true, $preview['unresolved']['home-slideshow']['required'], 'required banner reported');
		Assert::same('missing_banner', $preview['skipped'][0]['reason'], 'hero skipped');

		$result = $importer->apply($file, 0);
		$home = $repository->layout('boston', 'home');

		Assert::true($result['ok'], 'apply still succeeds');
		Assert::same(1, count($home['modules']), 'only the featured module was placed');

		@unlink($file);
	},

	'scheme apply: a banner renamed by the operator is found through the manual binding' => static function (): void {
		$repository = theme_scheme_store();
		$importer = new Importer($repository);
		$file = theme_scheme_write(theme_scheme_document());

		$importer->apply($file, 0);

		// Create a second document that references the same key, then rename the
		// banner so the name match fails.
		$banner = $repository->banners[7];
		$repository->banners[7]['name'] = 'Renamed by the operator';
		$repository->banners[7]['descriptions'] = array(1 => 'Renamed by the operator');

		$reapply = $importer->apply($file, 0, array('reset' => true));

		Assert::true($reapply['ok'], 'apply ok');
		Assert::same(7, $reapply['banners']['home-slideshow']['id'], 'previous binding is reused');
		Assert::same('7', $repository->moduleByScheme('boston', 'home-hero')['setting']['banner_id'], 'module keeps the banner');

		$repository->banners[$banner['banner_id']] = $banner;

		@unlink($file);
	},

	'scheme apply: a module that is not installed is skipped, not fatal' => static function (): void {
		$repository = theme_scheme_store();
		$repository->modules = array('featured', 'latest');

		$importer = new Importer($repository);
		$file = theme_scheme_write(theme_scheme_document());

		$result = $importer->apply($file, 0);

		Assert::true($result['ok'], 'apply ok without slideshow');
		Assert::same('module_not_installed', $result['skipped'][0]['reason'], 'skipped with a reason');
		Assert::same(false, isset($result['instances']['home-hero']), 'instance not created');

		@unlink($file);
	},

	'scheme apply: a second store reuses the rows and only adds its routes' => static function (): void {
		$repository = theme_scheme_store();
		$repository->stores = array(0, 1);

		$importer = new Importer($repository);
		$file = theme_scheme_write(theme_scheme_document());

		$importer->apply($file, 0);

		$layouts = count($repository->layouts);
		$instances = count($repository->instances);

		$result = $importer->apply($file, 1);

		Assert::true($result['ok'], 'store 1 apply ok');
		Assert::same('adopt', $result['layouts']['home']['action'], 'existing layout adopted');
		Assert::same('adopt', $result['instances']['home-hero']['action'], 'existing instance adopted');
		Assert::same($layouts, count($repository->layouts), 'no duplicate layout');
		Assert::same($instances, count($repository->instances), 'no duplicate instance');

		$home = $repository->layout('boston', 'home');

		Assert::same(array(0, 1), $repository->routeStores((int)$home['layout_id']), 'both stores bound');

		@unlink($file);
	},

	'scheme revert: store B loses its bindings, store A keeps the composition' => static function (): void {
		$repository = theme_scheme_store();
		$repository->stores = array(0, 1);

		$importer = new Importer($repository);
		$file = theme_scheme_write(theme_scheme_document());

		$importer->apply($file, 0);
		$importer->apply($file, 1);

		$home = $repository->layout('boston', 'home');

		$result = $importer->revert('boston', 1);

		Assert::true($result['ok'], 'revert ok');
		Assert::true(isset($repository->layouts[$home['layout_id']]), 'layout still used by store 0');
		Assert::same(array(0), $repository->routeStores((int)$home['layout_id']), 'only store 0 still bound');
		Assert::true($repository->moduleByScheme('boston', 'home-hero') !== null, 'instance still used by store 0');
		Assert::true($repository->applied(1, 'boston', 'default') === null, 'store 1 no longer applied');

		$result = $importer->revert('boston', 0);

		Assert::true($result['ok'], 'revert store 0 ok');
		Assert::true($repository->layout('boston', 'home') === null, 'layout deleted with its last binding');
		Assert::true($repository->moduleByScheme('boston', 'home-hero') === null, 'untouched instance deleted');

		@unlink($file);
	},

	'scheme revert: an edited instance is kept' => static function (): void {
		$repository = theme_scheme_store();
		$importer = new Importer($repository);
		$file = theme_scheme_write(theme_scheme_document());

		$importer->apply($file, 0);

		$hero = $repository->moduleByScheme('boston', 'home-hero');
		$repository->instances[$hero['module_id']]['setting']['limit'] = '4';

		$result = $importer->revert('boston', 0);

		Assert::true($result['ok'], 'revert ok');
		Assert::true($repository->module($hero['module_id']) !== null, 'edited instance kept');
		Assert::contains('has local changes and was kept', implode("\n", $result['warnings']));

		@unlink($file);
	},

	'scheme apply: a layout dropped from the document is deleted only when untouched' => static function (): void {
		$repository = theme_scheme_store();
		$importer = new Importer($repository);
		$file = theme_scheme_write(theme_scheme_document());

		$importer->apply($file, 0);

		$category = $repository->layout('boston', 'category');
		$document = theme_scheme_document();
		$document['layout'] = array($document['layout'][0]);

		$file2 = theme_scheme_write($document);
		$result = $importer->apply($file2, 0);

		Assert::true($result['ok'], 'apply ok');
		Assert::same('delete', $result['layouts']['category']['action'], 'untouched layout removed');
		Assert::true($repository->layout('boston', 'category') === null, 'deleted');

		// Same document again, but the operator edited the category layout.
		$repository = theme_scheme_store();
		$importer = new Importer($repository);
		$importer->apply($file, 0);
		$category = $repository->layout('boston', 'category');
		$repository->layouts[$category['layout_id']]['modules'] = array();

		$result = $importer->apply($file2, 0);

		Assert::true($result['ok'], 'apply ok');
		Assert::same('keep', $result['layouts']['category']['action'], 'edited layout kept');
		Assert::true($repository->layout('boston', 'category') !== null, 'not deleted');

		@unlink($file);
		@unlink($file2);
	},

	'scheme apply: a kept layout stays kept across two new revisions until reset' => static function (): void {
		$repository = theme_scheme_store();
		$importer = new Importer($repository);
		$file = theme_scheme_write(theme_scheme_document());

		$importer->apply($file, 0);
		$home = $repository->layout('boston', 'home');

		// Operator edit: changed sort order in the layout builder.
		$repository->layouts[$home['layout_id']]['modules'][0]['sort_order'] = 9;

		$v2 = theme_scheme_document('two');
		$v2['layout'][] = array(
			'key' => 'search',
			'name' => array('en-gb' => 'Search'),
			'routes' => array('product/search'),
			'modules' => array(
				array('position' => 'content_top', 'sort' => 0, 'code' => 'featured', 'instance' => array(
					'key' => 'search-featured',
					'name' => array('en-gb' => 'Search featured'),
					'setting' => array('limit' => '4'),
				)),
			),
		);
		$file2 = theme_scheme_write($v2);
		$result = $importer->apply($file2, 0);

		Assert::true($result['ok'], 'v2 apply ok');
		Assert::same('keep', $result['layouts']['home']['action'], 'edited layout kept on v2');
		Assert::same(9, $repository->layouts[$home['layout_id']]['modules'][0]['sort_order'], 'operator order intact after v2');
		Assert::same('create', $result['layouts']['search']['action'], 'new layout in v2 created');
		Assert::same('create', $result['instances']['search-featured']['action'], 'new instance in v2 created');
		Assert::same(2, count($repository->layouts[$home['layout_id']]['modules']), 'frozen layout got no new module row');

		$v3 = $v2;
		$v3['layout'][2]['name']['en-gb'] = 'Search results';
		$file3 = theme_scheme_write($v3);
		$result = $importer->apply($file3, 0);

		Assert::true($result['ok'], 'v3 apply ok');
		Assert::same('keep', $result['layouts']['home']['action'], 'edited layout still kept on v3');
		Assert::same(9, $repository->layouts[$home['layout_id']]['modules'][0]['sort_order'], 'operator order intact after v3');
		Assert::same('update', $result['layouts']['search']['action'], 'untouched layout follows the new revision');

		$result = $importer->apply($file3, 0, array('reset' => true));

		Assert::true($result['ok'], 'reset ok');
		Assert::same('update', $result['layouts']['home']['action'], 'reset overwrites the kept layout');
		Assert::same(0, $repository->layouts[$home['layout_id']]['modules'][0]['sort_order'], 'document order restored');

		@unlink($file);
		@unlink($file2);
		@unlink($file3);
	},

	'scheme apply: a kept instance stays kept across two new revisions until reset' => static function (): void {
		$repository = theme_scheme_store();
		$importer = new Importer($repository);
		$file = theme_scheme_write(theme_scheme_document());

		$importer->apply($file, 0);
		$hero = $repository->moduleByScheme('boston', 'home-hero');
		$repository->instances[$hero['module_id']]['setting']['limit'] = '4';

		$v2 = theme_scheme_document('two');
		$file2 = theme_scheme_write($v2);
		$result = $importer->apply($file2, 0);

		Assert::true($result['ok'], 'v2 apply ok');
		Assert::same('keep', $result['instances']['home-hero']['action'], 'edited instance kept on v2');
		Assert::same('4', $repository->instances[$hero['module_id']]['setting']['limit'], 'operator value kept after v2');

		$v3 = $v2;
		$v3['layout'][0]['name']['en-gb'] = 'Homepage v3';
		$file3 = theme_scheme_write($v3);
		$result = $importer->apply($file3, 0);

		Assert::true($result['ok'], 'v3 apply ok');
		Assert::same('keep', $result['instances']['home-hero']['action'], 'edited instance still kept on v3');
		Assert::same('4', $repository->instances[$hero['module_id']]['setting']['limit'], 'operator value kept after v3');

		$result = $importer->apply($file3, 0, array('reset' => true));

		Assert::true($result['ok'], 'reset ok');
		Assert::same('update', $result['instances']['home-hero']['action'], 'reset overwrites the instance');
		Assert::same(false, isset($repository->instances[$hero['module_id']]['setting']['limit']), 'operator value removed by reset');

		@unlink($file);
		@unlink($file2);
		@unlink($file3);
	},

	'scheme revert: an edited layout is kept with a warning' => static function (): void {
		$repository = theme_scheme_store();
		$importer = new Importer($repository);
		$file = theme_scheme_write(theme_scheme_document());

		$importer->apply($file, 0);
		$home = $repository->layout('boston', 'home');
		$repository->layouts[$home['layout_id']]['modules'][0]['sort_order'] = 9;

		$result = $importer->revert('boston', 0);

		Assert::true($result['ok'], 'revert ok');
		Assert::same('keep', $result['actions']['layout:home']['action'], 'edited layout kept');
		Assert::true($repository->layout('boston', 'home') !== null, 'edited layout still exists');
		Assert::same(9, $repository->layouts[$home['layout_id']]['modules'][0]['sort_order'], 'operator order survives revert');
		Assert::contains('has local changes and was kept', implode("\n", $result['warnings']), 'warning reported');

		@unlink($file);
	},

	'scheme preview: reports what an apply would do without writing' => static function (): void {
		$repository = theme_scheme_store();
		$importer = new Importer($repository);
		$file = theme_scheme_write(theme_scheme_document());

		$preview = $importer->preview($file, 0);

		Assert::true($preview['ok'], 'preview ok');
		Assert::same('create', $preview['layouts']['home']['action'], 'layout would be created');
		Assert::same(0, count($repository->layouts), 'preview wrote nothing');
		Assert::same(0, count($repository->instances), 'preview wrote no instance');
		Assert::same(array(), $repository->applied, 'preview wrote no snapshot');

		$state = $importer->state($file, 0);

		Assert::true($state['ok'], 'state ok');
		Assert::same(false, $state['up_to_date'], 'not applied yet');
		Assert::same(2, $state['layouts'], 'two layouts in the document');
		Assert::same(2, $state['instances'], 'two instances in the document');

		@unlink($file);
	},

	'scheme apply: localized settings map to installed language ids and keep arbitrary structures' => static function (): void {
		$repository = theme_scheme_store();
		$repository->languages = array('uk-ua' => 2, 'ru-ua' => 3);

		$features = array(
			array(
				'icon' => 'truck',
				'sort_order' => 0,
				'title' => array(1 => 'Free Shipping', 2 => 'Безкоштовна доставка', 3 => 'Бесплатная доставка'),
				'text' => array(1 => 'On all orders over $49.', 2 => 'Для всіх замовлень понад 49 доларів.', 3 => 'На все заказы свыше 49 долларов.'),
			),
		);
		$arbitrary = array('enabled' => true, 'nested' => array('mode' => 'grid', 'count' => 4));

		$document = theme_scheme_document();
		$document['layout'][0]['modules'][1]['instance']['setting'] = array(
			'status' => '1',
			'title' => array(
				'en-gb' => 'Stay in the Loop',
				'uk-ua' => 'Будьте в курсі',
				'ru-ua' => 'Оставайтесь на связи',
			),
			'subtitle' => array(
				'en-gb' => 'Get the latest deals',
				'uk-ua' => 'Отримуйте останні пропозиції',
				'ru-ua' => 'Получайте лучшие предложения',
			),
			'section_title' => array('en-gb' => '', 'uk-ua' => '', 'ru-ua' => ''),
			'features' => $features,
			'arbitrary' => $arbitrary,
		);

		$file = theme_scheme_write($document);
		$importer = new Importer($repository);
		$result = $importer->apply($file, 0, array('default_language_id' => 2));

		Assert::true($result['ok'], 'apply ok: ' . implode(', ', $result['errors']));

		$instance = $repository->moduleByScheme('boston', 'home-featured');
		$setting = $instance['setting'];

		Assert::same(array(2 => 'Будьте в курсі', 3 => 'Оставайтесь на связи'), $setting['title'], 'title mapped to installed ids, en-gb dropped, sorted');
		Assert::same(array(2 => 'Отримуйте останні пропозиції', 3 => 'Получайте лучшие предложения'), $setting['subtitle'], 'subtitle mapped too');
		Assert::same(array(2 => '', 3 => ''), $setting['section_title'], 'empty localized values are mapped as well');
		Assert::same(false, array_key_exists('en-gb', $setting['title']), 'uninstalled language is absent');
		Assert::same($features, $setting['features'], 'features repeater untouched');
		Assert::same($arbitrary, $setting['arbitrary'], 'arbitrary associative setting untouched');

		@unlink($file);
	},

	'scheme apply: code-keyed current state against a code-keyed snapshot is updated, not kept' => static function (): void {
		$repository = theme_scheme_store();
		$repository->languages = array('uk-ua' => 2, 'ru-ua' => 3);

		$document = theme_scheme_document();
		$document['layout'][0]['modules'][1]['instance']['setting'] = array(
			'status' => '1',
			'title' => array(
				'en-gb' => 'Stay in the Loop',
				'uk-ua' => 'Будьте в курсі',
				'ru-ua' => 'Оставайтесь на связи',
			),
		);

		$file = theme_scheme_write($document);
		$importer = new Importer($repository);
		$importer->apply($file, 0, array('default_language_id' => 2));

		$instance = $repository->moduleByScheme('boston', 'home-featured');
		$module_id = (int)$instance['module_id'];

		// Simulate a row written before the importer fix: both the stored setting
		// and the previous snapshot carry the code-keyed form.
		$old = $repository->instances[$module_id]['setting'];
		$old['title'] = array(
			'en-gb' => 'Stay in the Loop',
			'uk-ua' => 'Будьте в курсі',
			'ru-ua' => 'Оставайтесь на связи',
		);
		$repository->instances[$module_id]['setting'] = $old;
		$repository->applied['0:boston:default']['snapshot']['instances']['home-featured']['state'] = $old;

		$result = $importer->apply($file, 0, array('default_language_id' => 2));

		Assert::true($result['ok'], 're-apply ok');
		Assert::same('update', $result['instances']['home-featured']['action'], 'untouched code-keyed instance is updated, not kept');
		Assert::same(array(2 => 'Будьте в курсі', 3 => 'Оставайтесь на связи'), $repository->instances[$module_id]['setting']['title'], 'stored setting normalized on re-apply');

		@unlink($file);
	},

	'scheme apply: unclaimed legacy layouts and instances are adopted, not duplicated' => static function (): void {
		$repository = theme_scheme_store();
		$repository->layouts[200] = array(
			'layout_id' => 200,
			'name' => 'Homepage',
			'theme' => 'boston',
			'scheme_key' => '',
			'names' => array(1 => 'Homepage'),
			'routes' => array(array('store_id' => 0, 'route' => 'common/home')),
			'modules' => array(
				array('code' => 'slideshow.60', 'position' => 'content_top', 'sort_order' => 0),
				array('code' => 'featured.61', 'position' => 'content_top', 'sort_order' => 1),
			),
		);
		$repository->layouts[201] = array(
			'layout_id' => 201,
			'name' => 'Custom page',
			'theme' => 'boston',
			'scheme_key' => '',
			'names' => array(1 => 'Custom page'),
			'routes' => array(array('store_id' => 0, 'route' => 'custom/page')),
			'modules' => array(),
		);
		$repository->instances[60] = array(
			'module_id' => 60,
			'name' => 'Old hero',
			'code' => 'slideshow',
			'scheme_theme' => 'boston',
			'scheme_key' => '',
			'setting' => array('name' => 'Old hero', 'status' => '1', 'banner_id' => '7', 'limit' => '4'),
		);
		$repository->instances[61] = array(
			'module_id' => 61,
			'name' => 'Homepage featured',
			'code' => 'featured',
			'scheme_theme' => 'boston',
			'scheme_key' => '',
			'setting' => array('name' => 'Homepage featured', 'status' => '1', 'limit' => '3'),
		);

		$importer = new Importer($repository);
		$file = theme_scheme_write(theme_scheme_document());
		$result = $importer->apply($file, 0, array('default_language_id' => 2));

		Assert::true($result['ok'], 'apply ok: ' . implode(', ', $result['errors']));
		Assert::same('adopt', $result['layouts']['home']['action'], 'legacy home layout adopted');
		Assert::same(200, $result['layouts']['home']['id'], 'legacy home layout id reused');
		Assert::same('adopt', $result['instances']['home-hero']['action'], 'legacy hero instance adopted');
		Assert::same(60, $result['instances']['home-hero']['id'], 'legacy hero id reused');
		Assert::same('adopt', $result['instances']['home-featured']['action'], 'legacy featured instance adopted');
		Assert::same(61, $result['instances']['home-featured']['id'], 'legacy featured id reused');
		Assert::same('home', $repository->layouts[200]['scheme_key'], 'adopted layout claimed the scheme key');
		Assert::same('home-hero', $repository->instances[60]['scheme_key'], 'adopted hero claimed its scheme key');
		Assert::same('home-featured', $repository->instances[61]['scheme_key'], 'adopted featured claimed its scheme key');
		Assert::same('', $repository->layouts[201]['scheme_key'], 'an unrelated legacy layout is never claimed');
		Assert::same('4', $repository->instances[60]['setting']['limit'], 'existing instance setting is kept on adoption');
		Assert::same(false, in_array('createModule', $repository->calls, true), 'no duplicate instance was created');

		$layouts_after_first = count($repository->layouts);
		$instances_after_first = count($repository->instances);
		$repository->calls = array();
		$again = $importer->apply($file, 0);

		Assert::true($again['ok'], 'second apply ok');
		Assert::true(in_array($again['layouts']['home']['action'], array('unchanged', 'update'), true), 'adopted layout keeps its id');
		Assert::same(200, $again['layouts']['home']['id'], 'adopted layout id stable on re-apply');
		Assert::same($layouts_after_first, count($repository->layouts), 'no layout duplicated on re-apply');
		Assert::same($instances_after_first, count($repository->instances), 'no instance duplicated on re-apply');
		Assert::same(false, in_array('createLayout', $repository->calls, true), 'no layout duplicated on re-apply');
		Assert::same(false, in_array('createModule', $repository->calls, true), 'no instance duplicated on re-apply');

		@unlink($file);
	},

	'scheme apply: same-code legacy instances match by name, not row order' => static function (): void {
		$repository = theme_scheme_store();
		$document = theme_scheme_document();
		$document['layout'][0]['modules'] = array(
			array(
				'position' => 'content_top',
				'sort' => 0,
				'code' => 'banner',
				'instance' => array('key' => 'promo', 'name' => array('en-gb' => 'Promo'), 'setting' => array('status' => '1')),
			),
			array(
				'position' => 'content_top',
				'sort' => 1,
				'code' => 'banner',
				'instance' => array('key' => 'features', 'name' => array('en-gb' => 'Features'), 'setting' => array('status' => '1')),
			),
		);
		$document['layout'] = array($document['layout'][0]);

		$repository->layouts[200] = array(
			'layout_id' => 200,
			'name' => 'Homepage',
			'theme' => 'boston',
			'scheme_key' => '',
			'names' => array(1 => 'Homepage'),
			'routes' => array(array('store_id' => 0, 'route' => 'common/home')),
			'modules' => array(
				array('code' => 'banner.70', 'position' => 'content_top', 'sort_order' => 5),
				array('code' => 'banner.71', 'position' => 'content_top', 'sort_order' => 0),
			),
		);
		$repository->instances[70] = array(
			'module_id' => 70,
			'name' => 'Features',
			'code' => 'banner',
			'scheme_theme' => 'boston',
			'scheme_key' => '',
			'setting' => array('name' => 'Features', 'name_translation' => array(1 => 'Features'), 'status' => '1'),
		);
		$repository->instances[71] = array(
			'module_id' => 71,
			'name' => 'Promo',
			'code' => 'banner',
			'scheme_theme' => 'boston',
			'scheme_key' => '',
			'setting' => array('name' => 'Promo', 'name_translation' => array(1 => 'Promo'), 'status' => '1'),
		);

		$importer = new Importer($repository);
		$file = theme_scheme_write($document);
		$result = $importer->apply($file, 0);

		Assert::true($result['ok'], 'apply ok: ' . implode(', ', $result['errors']));
		Assert::same(71, $result['instances']['promo']['id'], 'promo matches the legacy instance with its name, not the lower id');
		Assert::same(70, $result['instances']['features']['id'], 'features matches its own legacy instance');
		Assert::same('promo', $repository->instances[71]['scheme_key'], 'promo claimed');
		Assert::same('features', $repository->instances[70]['scheme_key'], 'features claimed');

		@unlink($file);
	},

	'scheme apply: a broken document is refused before anything is written' => static function (): void {
		$repository = theme_scheme_store();
		$importer = new Importer($repository);

		$document = theme_scheme_document();
		$document['layout'][0]['routes'] = array();

		$file = theme_scheme_write($document);
		$result = $importer->apply($file, 0);

		Assert::false($result['ok'], 'not ok');
		Assert::same(0, count($repository->layouts), 'nothing written');
		Assert::same(false, $repository->inTransaction(), 'no transaction opened');

		@unlink($file);
	},
);
