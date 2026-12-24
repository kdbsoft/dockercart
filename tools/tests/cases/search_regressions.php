<?php
/**
 * Regression guards for the search fixes:
 *  - query mappings are replaced in one literal pass (no cascade, no `$1` backrefs);
 *  - ManticoreClient generates range filters, ids-only selects and max_matches;
 *  - admin global search decodes its query and pagination URL;
 *  - search log endpoint is POST + CSRF and the autocomplete JS sends the token;
 *  - mapping templates escape stored values.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

require_once UPLOAD_DIR . '/catalog/model/extension/module/dockercart_search.php';

final class SearchRegressionResultStub {
	public function fetch_assoc() {
		return null;
	}
}

final class SearchRegressionClientStub extends \Dockercart\ManticoreClient {
	/** @var string[] */
	public array $queries = [];

	public function connect() {
		return false;
	}

	public function query($query) {
		$this->queries[] = (string)$query;

		return new SearchRegressionResultStub();
	}
}

return [
	'query mappings: replacement is one literal pass (no cascade or backrefs)' => static function (): void {
		$registry = new Registry();
		$registry->set('config', new Config());

		$model = new ModelExtensionModuleDockercartSearch($registry);

		$mapping_property = new ReflectionProperty(ModelExtensionModuleDockercartSearch::class, 'query_mappings');
		$mapping_property->setValue($model, [
			'smartphone' => 'phone',
			'phone'      => 'mobile',
			'gadget'     => '$1\\x'
		]);

		Assert::same('buy phone', $model->normalizeSearchQuery('buy smartphone'), 'a replacement must not be remapped by a shorter source in the same pass');
		Assert::same('buy $1\\x', $model->normalizeSearchQuery('buy gadget'), 'the replacement target must stay literal (no preg_replace backreference)');
		Assert::same('BUY phone', $model->normalizeSearchQuery('BUY SMARTPHONE'), 'mapping sources are case-insensitive');
	},

	'search client: range filters, ids_only and max_matches are in the SQL' => static function (): void {
		$client = new SearchRegressionClientStub();

		$client->search('products', 'iphone', [
			'filters'  => [
				'store_ids'      => [0],
				'date_available' => ['lte' => 1700000000],
			],
			'limit'    => 20,
			'offset'   => 1000,
			'ranker'   => 'proximity_bm25',
			'wildcard' => true,
			'ids_only' => true,
			'sort'     => 'sort_title',
			'order'    => 'ASC',
		]);

		Assert::count(1, $client->queries, 'one query expected');

		$sql = $client->queries[0];

		Assert::contains('SELECT id FROM `products`', $sql, 'ids_only must not select every field');
		Assert::contains('`store_ids` IN (0)', $sql, 'multi-store filter');
		Assert::contains('`date_available` <= 1700000000', $sql, 'availability range filter');
		Assert::contains('ORDER BY `sort_title` ASC', $sql, 'sortable attribute');
		Assert::contains('OPTION ranker=proximity_bm25, max_matches=1020', $sql, 'offset beyond the default max_matches needs max_matches');
	},

	'admin global search decodes the query in every searchIndex call path' => static function (): void {
		$source = repo_file('upload/admin/model/common/admin_search.php');
		$start = strpos($source, 'private function searchIndex(');
		Assert::true($start !== false, 'searchIndex() not found');

		$body = substr($source, $start, 1200);

		Assert::contains('\\Dockercart\\Request\\Query::decode($query)', $body, 'searchIndex() must decode the request-escaped term');

		$controller = repo_file('upload/admin/controller/common/admin_search.php');
		Assert::contains("urlencode(\\Dockercart\\Request\\Query::decode(\$search))", $controller, 'pagination URL must not encode the escaped term');
	},

	'search log endpoint requires POST + CSRF and JS sends the token' => static function (): void {
		$controller = repo_file('upload/catalog/controller/product/search.php');
		$body = substr($controller, strpos($controller, 'public function log()'), 1600);

		Assert::contains("REQUEST_METHOD'] === 'POST'", $body, 'log endpoint must be POST-only');
		Assert::contains('$this->validateCsrf()', $body, 'log endpoint must validate CSRF');
		Assert::contains("\$this->request->post['search']", $body, 'log endpoint reads the POST payload');
		Assert::notContains("\$this->request->get['search']", $body, 'GET search must not be accepted');

		$js = repo_file('upload/catalog/view/javascript/dockercart_search_autocomplete.js');
		Assert::contains("method: 'POST'", $js, 'autocomplete search log must POST');
		Assert::contains("window.dcCsrfToken", $js, 'autocomplete must send the CSRF token');
	},

	'mapping templates escape stored values' => static function (): void {
		$list = repo_file('upload/admin/view/template/extension/module/dockercart_search_mappings.twig');
		$form = repo_file('upload/admin/view/template/extension/module/dockercart_search_mapping_form.twig');

		Assert::contains('{{ mapping.source|e }}', $list);
		Assert::contains('{{ mapping.target|e }}', $list);
		Assert::contains('value="{{ source|e }}"', $form);
		Assert::contains('value="{{ target|e }}"', $form);
	},

	'product date_available never wraps a zero date into the future' => static function (): void {
		$model = repo_file('upload/admin/model/extension/module/dockercart_search.php');

		Assert::contains('$date_available_ts === false || $date_available_ts <= 0', $model, 'zero/invalid dates must be clamped to 0 (Manticore wraps negative timestamps into the future)');
		Assert::contains("'date_available'   => (int)\$date_available_ts", $model, 'date_available must use the guarded timestamp');
	},

	'variant delete reindexes through the product id returned by deleteVariant()' => static function (): void {
		$library = repo_file('upload/system/library/product_configurable.php');
		$model = repo_file('upload/admin/model/catalog/product_configurable.php');
		$controller = repo_file('upload/admin/controller/extension/module/dockercart_search.php');

		Assert::contains('return $product_id;', $library, 'deleteVariant() must return the deleted variant product id');
		Assert::contains('return $this->lib()->deleteVariant($variant_id)', $model, 'the admin model must pass the product id through as the event output');
		Assert::contains('eventVariantDelete($route, $args, $output = null)', $controller, 'eventVariantDelete() must consume the returned product id');
	},

	'refine cache key includes the tag filter' => static function (): void {
		$source = repo_file('upload/catalog/controller/product/search.php');

		Assert::contains("md5(\$search . '|' . \$tag . '|' . \$category_id", $source, 'tag searches must not share cached refine product ids');
	},

	'search events cover order/customer writes and recycle restore' => static function (): void {
		$migration = repo_file('docker/mysql/migrations/20261224_search_index_events.sql');

		foreach ([
			'admin/model/sale/order/addOrderHistory/after',
			'admin/model/sale/order/createOrder/after',
			'admin/model/sale/order/duplicateOrder/after',
			'admin/model/sale/order/updateOrderQuick/after',
			'admin/model/sale/order/updateOrderField/after',
			'admin/model/sale/order/attachCustomer/after',
			'admin/model/customer/customer/addCustomer/after',
			'catalog/model/checkout/order/addOrder/after',
			'catalog/model/account/customer/addCustomer/after',
			'admin/model/catalog/product_configurable/updateVariantQuantity/after',
		] as $trigger) {
			Assert::contains($trigger, $migration, 'event trigger missing: ' . $trigger);
		}

		$recycle = repo_file('upload/admin/model/tool/recycle_bin.php');
		Assert::contains('array(&$route, &$args, &$output)', $recycle, 'restore must trigger events with the (route, args, output) shape');
		Assert::contains('model/sale/order/addOrderHistory/after', $recycle, 'restored orders must be re-indexed');
		Assert::contains('model/extension/module/dockercart_blog_post/addPost/after', $recycle, 'restored blog posts must be re-indexed');
	},
];
