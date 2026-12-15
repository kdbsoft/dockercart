<?php
/**
 * Blog recommendations must show the price of the product page.
 *
 * `getPostProducts()` used to run its own SELECT with a special subquery pinned
 * to `config_customer_group_id`, no customer-group price/multiplier, no
 * quantity tier and no default-variant price — and cached those rows for an
 * hour under a key without the customer group, so a logged-in visitor could be
 * served another group's special. It now resolves the pick and renders rows
 * from `ModelCatalogProduct::getProductsByIds()`, the one path that runs
 * `ProductPricingCalculator` (docs §29).
 *
 * The catalogue model cannot be instantiated here: this process already holds
 * the *admin* `ModelExtensionModuleDockercartBlogPost` (blog_post_landing.php),
 * and PHP has one class table per process. The anchors below are what keeps the
 * two paths from drifting apart again.
 *
 * The controller no longer presents rows itself: it hands the picked ids to
 * `Dockercart\Catalog\ProductCards` (the builder behind the featured/latest
 * modules and the landing product blocks), which runs `PricePresenter`
 * inside `cards()`. That is what gives the widget card its stock/minimum/
 * reviews/category fields — the old hand-rolled array lacked them and forced
 * every theme into a simplified rec card.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * The body of one method, up to the next `public function` (source anchor).
 */
function blog_recommendations_method(string $source, string $signature): string {
	$start = strpos($source, $signature);

	if ($start === false) {
		throw new TestFailure('missing method: ' . $signature);
	}

	$next = strpos($source, "\n\tpublic function ", $start + strlen($signature));

	return $next === false ? substr($source, $start) : substr($source, $start, $next - $start);
}

return [
	'blog recommendations are built from the catalogue product rows' => static function (): void {
		$model = repo_file('upload/catalog/model/extension/module/dockercart_blog_post.php');
		$method = blog_recommendations_method($model, 'public function getPostProducts($post_id) {');

		Assert::contains("\$this->load->model('catalog/product');", $method, 'the catalogue model owns the product rows');
		Assert::contains('->getProductsByIds($product_ids);', $method, 'one bulk call, not a blog-only copy of the price formula');

		$query = strpos($method, '->db->query(');
		$hydrate = strpos($method, '->getProductsByIds(');

		Assert::true($query !== false && $hydrate !== false && $query < $hydrate, 'the selection is resolved before the rows are hydrated');

		// The administrator's order must survive: getProductsByIds() returns a
		// map keyed by product_id, so the method has to walk the selection.
		Assert::contains('foreach ($product_ids as $product_id) {', $method, 'the pick order is restored');
		Assert::contains('$products[] = $products_info[(int)$product_id];', $method, 'rows are appended in the picked order');
	},

	'the post selection carries no price or rating rule of its own' => static function (): void {
		$source = repo_file('upload/catalog/model/extension/module/dockercart_blog_post.php');
		$method = blog_recommendations_method($source, 'public function getPostProducts($post_id) {');

		// Everything below is what made the card disagree with the product page.
		// Each one lives in ProductPricingCalculator / ModelCatalogProduct now.
		Assert::notContains('convertProductPrice', $method, 'currency normalisation happens in normalizeProductRow()');
		Assert::notContains('p.price', $method, 'the price is not read from the blog SELECT any more');
		Assert::notContains('product_special', $method, 'specials come from the calculator (priority + group + dates)');
		Assert::notContains('AS rating', $method, 'ratings come from the catalogue model aggregate');
		Assert::notContains('config_customer_group_id', $method, 'the visitor group must not be baked into a cached row');

		Assert::contains('SELECT p.product_id', $method, 'the SELECT resolves ids only');
		Assert::contains("\$this->cache->set(\$cache_key, \$product_ids, 3600);", $method, 'only the selection is cached');
	},

	'recommendation cache key matches what the admin invalidation deletes' => static function (): void {
		$model = repo_file('upload/catalog/model/extension/module/dockercart_blog_post.php');
		$admin = repo_file('upload/admin/model/extension/module/dockercart_blog_post.php');

		Assert::contains("\$cache_key = 'blog.recommendations.products.' . (int)\$post_id . '.' . (int)\$this->config->get('config_language_id') . '.' . (int)\$this->config->get('config_store_id');", $model);
		Assert::contains("\$this->cache->delete('blog.recommendations.products.' . (int)\$post_id . '.' . (int)\$language['language_id'] . '.' . (int)\$store_id);", $admin, 'saving a post drops the cached pick');

		// A versioned key on one side and an unversioned delete on the other is
		// exactly how recommendations stayed stale: the model wrote
		// `…products.v2.<id>…` while the admin deleted `…products.<id>…`.
		Assert::notContains('products.v', $model);
		Assert::notContains('products.v', $admin);
	},

	'the blog card presents an already-priced row' => static function (): void {
		$controller = repo_file('upload/catalog/controller/blog/post.php');

		Assert::contains('new \\Dockercart\\Catalog\\ProductCards($this->registry)', $controller, 'the shared card builder owns presentation');
		Assert::contains('->cards($recommended_ids)', $controller, 'rows come from the builder, priced by PricePresenter inside');
		Assert::notContains('->present($product);', $controller, 'no per-row presentation copy in the controller');
		Assert::notContains('convertProductPrice', $controller, 'the controller never converts a product amount');
		Assert::notContains('tax->calculate', $controller, 'tax is a PricePresenter decision');
	},
];
