<?php
/**
 * Similarity index + per-category visibility.
 *
 * Two things the product page depends on and neither of them can be verified
 * by looking at the storefront:
 *
 *  - Dockercart\Catalog\CompareVisibility — the tri-state category switch and
 *    its inheritance rules (one "off" on a root must silence the subtree, one
 *    "on" on a leaf must bring it back);
 *  - Dockercart\Catalog\Similarity — the scoring formula (weights, guards),
 *    the staleness decision and the cache-key stamp the storefront reads.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Catalog\CompareVisibility;
use Dockercart\Catalog\Similarity;

/**
 * Registry stand-in for Similarity (only config is read in the tested paths).
 *
 * @param array<string, mixed> $config
 */
function dc_similarity_registry(array $config = array()): \Registry {
	$registry = new \Registry();

	$config_object = new \Config();
	foreach ($config as $key => $value) {
		$config_object->set($key, $value);
	}

	$registry->set('config', $config_object);

	return $registry;
}

/**
 * Config stand-in for Similarity::payloadSettings().
 *
 * @param array<string, mixed> $values
 */
function dc_compare_config(array $values = array()): \Config {
	$config = new \Config();

	foreach ($values as $key => $value) {
		$config->set($key, $value);
	}

	return $config;
}

return array(
	'category switch defaults to inherit' => static function (): void {
		Assert::same('inherit', CompareVisibility::normalize(''), 'empty value means inherit');
		Assert::same('inherit', CompareVisibility::normalize(null), 'null means inherit');
		Assert::same('inherit', CompareVisibility::normalize('maybe'), 'a tampered option never silently enables the block');
		Assert::same('on', CompareVisibility::normalize('ON'), 'case is ignored');
		Assert::same('off', CompareVisibility::normalize('0'), 'legacy zero');
		Assert::same('on', CompareVisibility::normalize('1'), 'legacy one');
	},

	'an all-inherit chain is visible when the module is on' => static function (): void {
		$chain = array(
			array('category_id' => 101, 'level' => 0, 'compare_block' => 'inherit'),
			array('category_id' => 1101, 'level' => 1, 'compare_block' => 'inherit'),
		);

		Assert::true(CompareVisibility::resolve($chain), 'master switch is the global gate, so inherit resolves to visible');
	},

	'inheritance walks root to leaf and the deepest value wins' => static function (): void {
		Assert::false(CompareVisibility::resolve(array(
			array('level' => 0, 'compare_block' => 'off'),
			array('level' => 1, 'compare_block' => 'inherit'),
		)), 'a root "off" silences the subtree');

		Assert::true(CompareVisibility::resolve(array(
			array('level' => 0, 'compare_block' => 'off'),
			array('level' => 1, 'compare_block' => 'on'),
		)), 'a leaf "on" re-enables its own branch');

		Assert::false(CompareVisibility::resolve(array(
			array('level' => 0, 'compare_block' => 'on'),
			array('level' => 1, 'compare_block' => 'off'),
		)), 'a leaf "off" beats a root "on"');
	},

	'path rows are ordered by level regardless of input order' => static function (): void {
		$reversed = array(
			array('level' => 2, 'compare_block' => 'inherit'),
			array('level' => 1, 'compare_block' => 'on'),
			array('level' => 0, 'compare_block' => 'off'),
		);

		$chain = CompareVisibility::fromPathRows($reversed);

		Assert::same(0, (int)$chain[0]['level'], 'root first');
		Assert::true(CompareVisibility::resolve($chain), 'the "on" at level 1 is the deepest explicit value');
	},

	'a product without a category never shows the block' => static function (): void {
		Assert::false(CompareVisibility::resolve(array()), 'empty chain');
	},

	'jaccard and cosine are guarded' => static function (): void {
		Assert::same(0.0, Similarity::jaccard(0, 0, 0), 'no sets');
		Assert::true(abs(Similarity::jaccard(1, 1, 3) - 1 / 3) < 1e-9, 'shared / union (1 + 3 - 1)');
		Assert::same(1.0, Similarity::jaccard(4, 4, 4), 'identical sets');
		Assert::same(0.0, Similarity::cosine(0, 10, 10), 'no shared viewers');
		Assert::same(0.5, Similarity::cosine(5, 10, 10), 'shared / sqrt(product)');
		Assert::same(1.0, Similarity::cosine(5, 5, 5), 'identical populations');
	},

	'price proximity collapses beyond a threefold gap' => static function (): void {
		Assert::same(1.0, Similarity::priceScore(100.0, 100.0), 'same price');
		Assert::true(abs(Similarity::priceScore(100.0, 200.0) - (1 - log(2) / log(3))) < 1e-9, 'log distance');
		Assert::same(0.0, Similarity::priceScore(100.0, 1000.0), 'too far apart');
		Assert::same(0.0, Similarity::priceScore(0.0, 100.0), 'unknown price');
	},

	'score blends the weights and clamps to 0..1' => static function (): void {
		$best = Similarity::score(array(
			'spec' => 1.0, 'price' => 1.0, 'category' => 1.0,
			'brand' => 1.0, 'views' => 1.0, 'orders' => 1.0, 'in_stock' => true,
		));

		Assert::same(1.0, $best, 'everything matches and it is in stock — clamped at 1');

		$worst = Similarity::score(array('in_stock' => false));

		Assert::same(0.0, $worst, 'nothing matches and it is out of stock — clamped at 0');

		$spec_only = Similarity::score(array('spec' => 1.0, 'in_stock' => true));

		Assert::same(0.5, $spec_only, 'a perfect spec match plus the stock bonus');

		$manual = Similarity::score(array('in_stock' => false, 'manual' => true));

		Assert::same(0.15, $manual, 'manual pairs keep a floor: -0.15 stock, +0.30 manual');
	},

	'score ignores unknown and out-of-range components' => static function (): void {
		Assert::same(
			Similarity::score(array('spec' => 5.0, 'in_stock' => true)),
			Similarity::score(array('spec' => 1.0, 'in_stock' => true)),
			'a component above 1 is clamped'
		);

		Assert::same(
			Similarity::score(array('spec' => -3.0, 'in_stock' => true)),
			Similarity::score(array('spec' => 0.0, 'in_stock' => true)),
			'a negative component is clamped'
		);
	},

	'a missing or old payload is stale' => static function (): void {
		$now = 1_800_000_000;

		Assert::true(Similarity::isStale(array(), $now), 'no rows — rebuild');
		Assert::false(Similarity::isStale(array(array('date_modified' => date('Y-m-d H:i:s', $now - 86400))), $now), 'one day old is fine');
		Assert::true(Similarity::isStale(array(array('date_modified' => date('Y-m-d H:i:s', $now - (Similarity::STALE_DAYS + 1) * 86400))), $now), 'older than the stale window');
		Assert::true(Similarity::isStale(array(array('date_modified' => 'not a date')), $now), 'unparsable stamp — rebuild');
	},

	'the cache key stamp comes from the config' => static function (): void {
		$registry = dc_similarity_registry(array('dockercart_compare_index_stamp' => '1767225600'));

		// No DB is touched by stamp(); a FakeDb keeps any accidental query loud.
		$registry->set('db', new FakeDb());

		$similarity = new Similarity($registry);

		Assert::same(1767225600, $similarity->stamp(), 'the storefront invalidates its block cache when the worker bumps the stamp');
	},

	'the index tables are the documented schema' => static function (): void {
		$migration = (string)file_get_contents(REPO_ROOT . '/docker/mysql/migrations/20261203_product_compare_similar.sql');

		Assert::contains('oc_category', $migration, 'category switch');
		Assert::contains('`compare_block` VARCHAR(10) NOT NULL DEFAULT \'inherit\'', $migration, 'tri-state column');
		Assert::contains('oc_dockercart_product_similarity', $migration, 'pairs table');
		Assert::contains('oc_dockercart_product_compare', $migration, 'payload table');
		Assert::contains('dockercart_similar_index', $migration, 'scheduler task is seeded by the migration');
		Assert::contains("'module', 'dockercart_compare'", $migration, 'module row');
	},

	'an edited product falls back to a live build' => static function (): void {
		$controller = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/product.php');
		$similarity = (string)file_get_contents(UPLOAD_DIR . '/system/library/dockercart/catalog/similarity.php');

		Assert::contains("\$payload['owner_modified']", $similarity, 'the worker stamps the payload with the product date_modified it saw');
		// The raw datetime is the authority: comparing epochs computed on two sides
		// (SQL `UNIX_TIMESTAMP()` vs PHP `strtotime()`) silently fails whenever the
		// database and the web container disagree about the time zone, and the only
		// symptom would be a permanent fallback to the live build.
		Assert::contains("\$payload['owner_modified_raw']", $similarity, 'the worker also stamps the raw datetime');
		Assert::contains('payloadMatchesProduct(', $controller, 'the controller compares the stamp through one helper');
		Assert::contains("'owner_modified_raw'", $controller, 'the helper prefers the timezone-independent value');
		Assert::contains('$stored = null;', $controller, 'a mismatch discards the payload');

		// The block cache is read before those checks, and an admin product save
		// cannot clear it (`cache->delete('product')` does not match the
		// `compare.block.*` keys), so the product's own date_modified must be part
		// of the cache key — otherwise an edited product keeps serving the
		// previous specs for the whole cache TTL.
		Assert::contains("\$cache_key .= '.m'", $controller, 'the cache key carries the product date_modified');
	},

	'payload settings are normalised in one place' => static function (): void {
		$defaults = Similarity::payloadSettings(dc_compare_config());

		Assert::same(2, $defaults['columns'], 'two columns by default');
		Assert::same(8, $defaults['rows'], 'eight visible rows by default');
		Assert::same(0.35, $defaults['min_score'], 'default threshold');
		Assert::same(12, strlen($defaults['fingerprint']), 'short, stable fingerprint');

		$clamped = Similarity::payloadSettings(dc_compare_config(array(
			'module_dockercart_compare_columns'   => 9,
			'module_dockercart_compare_rows'      => 1,
			'module_dockercart_compare_min_score' => 4,
		)));

		Assert::same(Similarity::MAX_COLUMNS, $clamped['columns'], 'columns are capped — the table stays readable');
		Assert::same(Dockercart\Catalog\Comparison::MIN_SPEC_ROWS, $clamped['rows'], 'rows never drop below the minimum row count');
		Assert::same(1.0, $clamped['min_score'], 'threshold is clamped to 0..1');

		$broken = Similarity::payloadSettings(dc_compare_config(array(
			'module_dockercart_compare_columns' => 0,
			'module_dockercart_compare_rows'    => 0,
		)));

		Assert::same(2, $broken['columns'], 'zero falls back to the default');
		Assert::same(Dockercart\Catalog\Comparison::VISIBLE_DEFAULT, $broken['rows'], 'zero rows falls back to the default');
	},

	'the fingerprint changes when the shape changes' => static function (): void {
		$base = Similarity::payloadSettings(dc_compare_config(array(
			'module_dockercart_compare_columns'   => 3,
			'module_dockercart_compare_rows'      => 8,
			'module_dockercart_compare_min_score' => 0.35,
		)));

		foreach (array(
			'module_dockercart_compare_columns'   => 2,
		) as $key => $value) {
			$other = Similarity::payloadSettings(dc_compare_config(array(
				'module_dockercart_compare_columns'   => 3,
				'module_dockercart_compare_rows'      => 8,
				'module_dockercart_compare_min_score' => 0.35,
				$key                                  => $value,
			)));

			Assert::notSame($base['fingerprint'], $other['fingerprint'], $key . ' must change the fingerprint');
		}

		$same = Similarity::payloadSettings(dc_compare_config(array(
			'module_dockercart_compare_columns'   => '3',
			'module_dockercart_compare_rows'      => '8',
			'module_dockercart_compare_min_score' => '0.3500',
		)));

		Assert::same($base['fingerprint'], $same['fingerprint'], 'string/number and trailing zeros do not change it');
	},

	'install() registers the task through the shared scheduler' => static function (): void {
		$model = (string)file_get_contents(UPLOAD_DIR . '/admin/model/extension/module/dockercart_compare.php');

		Assert::contains('instanceof \\DockercartScheduler', $model, 'the registry instance is used, not hand-written SQL');
		Assert::contains('registerTask(', $model, 'task registered on install');
		Assert::contains('unregisterTask(', $model, 'task removed on uninstall');
		Assert::notContains('INSERT INTO `" . DB_PREFIX . "dockercart_scheduler_task`', $model, 'no duplicated scheduler SQL');
		Assert::notContains('isset($this->dockercart_scheduler)', $model, 'Model has no __isset — that check silently skips the registration');
	},

	'the module form never drops a setting it owns' => static function (): void {
		$controller = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/extension/module/dockercart_compare.php');

		Assert::contains('ModelExtensionModuleDockercartCompare::SETTING_KEYS', $controller, 'unposted keys are filled before editSetting()');
		Assert::contains('shapeChanged()', $controller, 'shape changes invalidate the prepared payloads');
		Assert::contains('->invalidate()', $controller, 'payloads and caches are dropped');
	},

	'a column without a price offers "цена по запросу"' => static function (): void {
		$controller = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/product.php');
		$table = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/partials/compare_similar.twig');
		$cfp = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/partials/compare_cfp.twig');

		// The rule must be the same one the product page and the cards use, or the
		// table disagrees with the page it sits on. It now lives in PricePresenter
		// (which also owns the `false`-instead-of-"0" answer), so the block asks for
		// it rather than re-deriving it — see tools/tests/cases/price_presenter.php
		// for the truth table.
		Assert::contains('PricePresenter', $controller, 'the block uses the shared price rules');
		Assert::contains('PricePresenter::callForPrice', $controller, 'the viewed column asks the shared rule');
		Assert::contains("'call_for_price' => \$call_for_price", $controller, 'each competitor column carries the flag');
		Assert::contains("'price'          => \$presented['price']", $controller, 'a cfp column takes the price the rule produced (false, never "0")');

		Assert::contains('compare_own_call_for_price', $controller, 'the viewed product gets the flag too');
		Assert::contains('text_compare_call_for_price', $controller, 'the price row label is loaded');

		Assert::contains('product.call_for_price', $table, 'competitor columns branch on the flag');
		Assert::contains('compare_own_call_for_price', $table, 'the pinned column branches on the flag');
		Assert::contains("partials/compare_cfp.twig", $table, 'one control is shared by both column kinds');
		Assert::notContains('0 &#8381;', $table, 'no hard-coded currency');

		// Three ways to ask, exactly like the product page: phone, write menu, request.
		Assert::contains('href="tel:', $cfp, 'phone variant');
		Assert::contains('call_for_price_channels', $cfp, 'the channels variant uses the shared channel list');
		Assert::notContains("include 'dockercart/template/common/partials/cfp_write.twig'", $cfp, 'no dropdown inside the scroll container — it would be clipped');
		Assert::contains('data-dc-cfp-request', $cfp, 'request variant (cfp-request.js)');
		Assert::contains('data-product-id="{{ cfp_product_id }}"', $cfp, 'the request carries the product');
	},

	'the comparison block follows the selected variant' => static function (): void {
		$controller = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/product.php');
		$table = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/partials/compare_similar.twig');
		$product = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/product.twig');
		$variants = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/product_variants.twig');

		Assert::contains("'.v' . (int)", $controller, 'the block cache is per variant');
		Assert::contains("'&variant_id=' . (int)", $controller, 'the CTA keeps the selected variant');
		Assert::contains('compare_own_variant_name', $controller, 'the option label reaches the view');
		Assert::contains('compare_own_key', $table, '«compare all» sends the viewed key with its variant');
		Assert::contains('data-dc-compare-own-thumb', $table, 'the pinned column can follow a variant image');

		Assert::contains('window.dcRefreshCompareVariant = function(variant)', $product, 'the product page mirrors the variant');
		Assert::contains("ids[0] = variantId > 0 ? productId + ':' + variantId : productId", $product, 'the first compared key follows the variant');
		Assert::contains('window.dcRefreshCompareVariant(variant)', $variants, 'the options matrix drives the refresh');
		Assert::contains('product/product/compareBlock', $product, 'a scored row change re-renders through the server');
		Assert::contains('public function compareBlock()', $controller, 'the server renders the fresh partial');
		$js = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/javascript/dockercart_compare_similar.js');

		Assert::contains('window.dcInitCompareSimilar', $js, 'the product page can ask the block to re-sync after a swap');

		// The swap must never leave the toggle bound twice: two quick option
		// changes used to re-bind the click handler on the fresh button, and one
		// click then flipped the state twice, so the button looked dead.
		Assert::contains("event.target.closest('#dc-compare-toggle')", $js, 'the toggle is handled by delegation');
		Assert::notContains('toggle.addEventListener', $js, 'the toggle is never bound per element');
		Assert::contains('var current = document.getElementById', $product, 'the swap replaces the block that is live, not the captured node');
		Assert::contains('requestId !== window.dcCompareRequest', $product, 'a stale variant response cannot touch the DOM');
		Assert::contains('expandedBefore', $product, 'an open table stays open across a variant switch');
	},

	'comparison images are a readable, shared size' => static function (): void {
		$table = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/partials/compare_similar.twig');
		$page = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/compare.twig');
		$product = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/product.php');
		$theme = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/extension/theme/dockercart.php');

		// A cropped 56×56 thumbnail made the block look like a spec sheet; both
		// surfaces now share one full-bleed tile (the shot reaches the rounded
		// edge — no inner padding, no letterbox bands).
		Assert::contains('h-24 w-24', $table, 'the viewed product gets a large tile');
		Assert::contains('h-20 w-20', $table, 'competitor tiles are large too');
		Assert::contains("sm:h-32 sm:w-32", $table, 'the viewed product stays the bigger of the two');
		Assert::contains('object-cover', $table, 'the shot fills the tile');
		Assert::contains('object-cover', $page, 'the comparison page uses the same treatment');
		Assert::notContains('object-contain', $table, 'no letterboxing inside the tile');
		Assert::notContains('object-contain', $page, 'no letterboxing on the comparison page');

		// The tile itself must not add padding: that was the white frame around
		// the product in the first version of the redesign.
		foreach (array($table, $page) as $template) {
			foreach (explode('overflow-hidden rounded-2xl', $template) as $chunk) {
				$class = substr($chunk, 0, 120);

				Assert::notContains(' p-2', $class, 'the tile does not pad the image');
			}
		}

		Assert::notContains('h-16 w-16', $page, 'the old 64 px thumbnail is gone');

		// One theme setting drives both surfaces, and its resolution must be part
		// of the cached block (the payload carries the resized URLs).
		Assert::contains('private function compareImageSize(): array', $product, 'one size helper');
		Assert::contains("'_image_compare_width'", $product, 'the block reads the comparison image setting');
		Assert::notContains("'_image_related_width'", substr($product, strpos($product, 'private function getCompareBlock'), 12000), 'the block no longer borrows the related-products size');
		Assert::contains("i' . \$compare_image_size[0] . 'x'", $product, 'the cached block is keyed by the image size');

		Assert::contains("'theme_dockercart_image_compare_width'        => 224", $theme, 'a fresh install gets a retina-sized default');

		$page_controller = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/compare.php');

		Assert::contains("'_image_compare_width') ?: 224", $page_controller, 'the comparison page falls back to the same size');
		Assert::contains('resize($image, $compare_image[0], $compare_image[1])', $page_controller, 'both surfaces resize through one pair');

		$migrations = glob(REPO_ROOT . '/docker/mysql/migrations/*compare_image_size.sql');

		Assert::true(is_array($migrations) && count($migrations) === 1, 'existing stores are upgraded once');
		Assert::contains("`value` = '224'", (string)file_get_contents($migrations[0]), 'the old 90 px default is bumped');
		Assert::contains("`value` IN ('90', '')", (string)file_get_contents($migrations[0]), 'an operator-chosen size is left alone');

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$file = (string)file_get_contents(UPLOAD_DIR . '/admin/language/' . $locale . '/extension/theme/dockercart.php');

			Assert::contains("\$_['help_image_compare']", $file, 'help_image_compare missing in ' . $locale);
		}
	},

	'only the dynamics numbers carry colour' => static function (): void {
		$table = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/partials/compare_similar.twig');

		Assert::contains("row.state == 'better' %}font-semibold text-gray-900", $table, 'the pinned value stays neutral');
		Assert::contains("cell.state == 'better' %}font-semibold text-gray-900", $table, 'rival values stay neutral');
		Assert::contains('row.delta|abs', $table, 'the percentage is shown on the pinned cell as well');
		Assert::contains("row.delta > 0 %}text-emerald-600", $table, 'our advantage is green');
		Assert::contains("cell.delta > 0 %}text-emerald-600", $table, 'a rival advantage is green too');
		Assert::notContains("own.best %}font-semibold text-emerald-700", $table, 'the pinned value is not green');
		Assert::notContains("cell.best %}font-semibold text-emerald-700", $table, 'a rival value is not green');
		Assert::notContains("cell.state == 'worse' %>font-semibold text-rose-500", $table, 'a weaker value is not red');
	},

	'the comparison block joins the sticky product tabs' => static function (): void {
		$product = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/product.twig');
		$table = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/partials/compare_similar.twig');
		$controller = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/product.php');

		// The tab lives in the scrollspy nav, so its `target` must be the id the
		// block actually renders — a renamed anchor would leave a tab that
		// scrolls nowhere.
		Assert::contains("key: 'compare', label: tab_compare, target: 'dc-compare'", $product, 'the compare tab points at the block');
		Assert::contains('{% if compare_block %}', $product, 'the tab exists only when the block was built');
		Assert::contains('id="dc-compare"', $table, 'the anchor the tab scrolls to');
		Assert::contains("\$data['tab_compare'] = \$this->language->get('tab_compare');", $controller, 'the label reaches the view');
		Assert::contains("\$data['tab_files'] = \$this->language->get('tab_files');", $controller, 'the files tab label is passed too');

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$file = (string)file_get_contents(UPLOAD_DIR . '/catalog/language/' . $locale . '/product/product.php');

			Assert::contains("\$_['tab_compare']", $file, 'tab_compare missing in ' . $locale);
		}

		// The block re-renders itself on a variant switch (`#dc-compare` is
		// replaced), so the scrollspy must resolve sections on demand: a cached
		// node is detached and measures 0, which scrolled the page to the top.
		Assert::contains('function sectionOf(tab)', $product, 'sections are resolved lazily');
		Assert::notContains('var sections = tabs.map', $product, 'no cached section list');
	},

	'README: the worker and the storefront share one engine' => static function (): void {
		$worker = (string)file_get_contents(UPLOAD_DIR . '/bin/dockercart_similar_index.php');
		$controller = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/product.php');

		Assert::contains('new Similarity($registry)', $worker, 'the worker rebuilds through the library');
		Assert::contains('Dockercart\\Catalog\\Comparison::buildPayload', $controller, 'the fallback uses the same comparison engine');
		Assert::contains('module_dockercart_compare_status', $controller, 'the master switch gates the block');
		Assert::notContains('getProductAttributes($product_id)', $controller === '' ? '' : substr($controller, (int)strpos($controller, 'private function getCompareBlock'), 2000), 'the hot path does not re-read attributes');
	},
);
