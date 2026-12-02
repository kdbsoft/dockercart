<?php
/**
 * "Сравнить все" — the comparison block must feed the comparison page exactly.
 *
 * The block renders the viewed product plus up to three similar columns; the
 * button used to add them one by one through `product/compare/add`, which keeps
 * at most four entries and evicts the oldest. A list that already held anything
 * therefore lost the first posted product — the viewed one — and the comparison
 * page showed a set the table never displayed.
 *
 * The fix is one atomic request that *replaces* the session list
 * (`product/compare/replace`, `ControllerProductCompare::replace()`). These
 * anchors keep the two halves in step: the table posts its columns once, and the
 * comparison page is free to group products of different categories into
 * sections, because the list is no longer padded with unrelated products.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

return array(
	'the comparison page list can be replaced in one request' => static function (): void {
		$controller = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/compare.php');

		Assert::contains('public function replace()', $controller, 'the atomic endpoint exists');
		Assert::contains('$this->session->data[\'compare\'] = $keys', $controller, 'the list is assigned once, not appended');
		Assert::contains('MAX_COMPARE', $controller, 'the one-shot list has its own ceiling');
		Assert::contains('validateCsrf()', $controller, 'the endpoint is CSRF protected');
		Assert::contains('error_not_found', $controller, 'an unusable payload reports an error');

		// The interactive add keeps its classic behaviour and its own limit.
		Assert::contains('MAX_ADD', $controller, 'the interactive limit is named');
		Assert::contains('array_shift(', $controller, 'add() still evicts the oldest entry when the list is full');
	},

	'replace() rejects nothing silently and never evicts' => static function (): void {
		$controller = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/compare.php');

		$start = strpos($controller, 'public function replace()');
		Assert::true($start !== false, 'replace() found');

		$end = strpos($controller, 'public function remove()', $start);
		$body = $end === false ? '' : substr($controller, $start, $end - $start);

		Assert::true($body !== '', 'replace() body extracted');
		Assert::notContains('array_shift(', $body, 'a replacement list never drops the first product');
		Assert::contains('getProduct(', $body, 'each id is validated before it enters the list');
		Assert::contains('buildCompareKey(', $body, 'the stored key uses the same format as add()');
		Assert::contains('parseCompareKey((string)$value)', $body, 'the posted ids may carry a variant suffix');
		Assert::contains('isValidVariant(', $body, 'a stale variant cannot enter the list');
	},

	'the table posts its own columns once, viewed product first' => static function (): void {
		$table = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/partials/compare_similar.twig');
		$js = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/javascript/dockercart_compare_similar.js');
		$product = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/product.php');

		Assert::contains('[compare_own_key]|merge(compare_products', $table, 'the viewed product/variant leads the list');
		Assert::contains('data-compare-all-url', $table, 'the endpoint comes from the controller (SEO-aware)');
		Assert::contains('data-compare-page-url', $table, 'the comparison page URL too');
		Assert::contains("'product/compare/replace'", $product, 'the controller builds the replace URL');
		Assert::contains("'product/compare'", $product, 'and the page URL');

		Assert::contains('product_ids[]=', $js, 'all columns go in one request');
		Assert::notContains('product/compare/add', $js, 'no per-product add loop that hits the four-item cap');
		Assert::contains('json.success', $js, 'the response is checked before redirecting');
	},

	'columns of different categories are grouped, not rejected' => static function (): void {
		$controller = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/compare.php');
		$template = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/compare.twig');

		Assert::contains("'compare_sections'", $controller, 'the page groups columns by category');
		Assert::contains('category_id', $controller, 'grouping key');
		Assert::contains('compare_sections', $template, 'the template renders the sections');
		Assert::contains('dc-compare-tab', $template, 'one tab per category');
	},

	'call-for-price columns are honest on the comparison page' => static function (): void {
		$controller = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/compare.php');
		$template = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/compare.twig');

		Assert::contains("\$this->load->language('product/product')", $controller, 'the page loads the CFP labels');
		Assert::contains('callForPriceViewData()', $controller, 'the shared phone/channel data is used');
		Assert::contains("'call_for_price'=> \$call_for_price", $controller, 'each column carries the flag');
		Assert::contains('partials/compare_cfp.twig', $template, 'the shared CFP control is rendered');

		$start = strpos($template, '{% if product.call_for_price %}');
		$end = strpos($template, '{% elseif product.is_in_stock %}', $start === false ? 0 : $start);
		$branch = $start === false || $end === false ? '' : substr($template, $start, $end - $start);

		Assert::true($branch !== '', 'the CFP branch is present');
		Assert::notContains('cart.add(', $branch, 'a price-on-request column never offers the cart');

		// The details link is a sibling of the if/else chain, not a branch of it:
		// every column — in stock, out of stock or price-on-request — must offer
		// a way into the product page, otherwise a buyable product has no
		// "details" action at all.
		$stack = strpos($template, '<div class="mt-2 space-y-2">');
		$endif = strpos($template, '{% endif %}', $stack === false ? 0 : $stack);
		$details = strpos($template, 'text_compare_details', $stack === false ? 0 : $stack);

		Assert::true($stack !== false, 'one action stack wraps the column actions');
		Assert::true($details !== false && $endif !== false && $details > $endif, 'the details link is rendered for every column, outside the buy branch');
	},

	'the page keeps the block design vocabulary and its locale keys' => static function (): void {
		$controller = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/compare.php');
		$template = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/compare.twig');

		Assert::contains("\$attr_map[\$attr_id]['differs']", $controller, 'the page marks differing rows');
		Assert::contains('attribute.differs', $template, 'and renders the marker');

		foreach (array('rounded-3xl', 'shadow-sm', 'bg-blue-50/60', 'sticky left-0', 'border-blue-500', 'data-lucide') as $anchor) {
			Assert::contains($anchor, $template, 'shared style anchor missing: ' . $anchor);
		}

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$file = (string)file_get_contents(UPLOAD_DIR . '/catalog/language/' . $locale . '/product/compare.php');

			foreach (array('text_compare_intro', 'text_in_comparison', 'text_compare_call_for_price', 'text_key_details', 'text_specifications', 'text_differs', 'text_no_products', 'text_best_short', 'text_behind') as $key) {
				Assert::contains('$_[' . "'" . $key . "']", $file, $key . ' missing in ' . $locale);
			}
		}
	},

	'variant attributes override identical product attributes automatically' => static function (): void {
		$product = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/product.php');
		$controller = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/compare.php');

		Assert::contains('VariantAttributes::mapByName', $product, 'the widget maps option names to attributes');
		Assert::contains('VariantAttributes::overlay', $product, 'the widget builds effective attributes');
		Assert::contains("'variant'", $product, 'a changed overlay is visible in the source label');
		Assert::contains('$stored = null', $product, 'an overlay invalidates the pre-scored payload');

		Assert::contains('VariantAttributes::mapByName', $controller, 'the page maps option names too');
		Assert::contains('VariantAttributes::overlay', $controller, 'the page feeds effective values into the rows');
		Assert::contains('flattenAttributes(array((int)$product_id => $attribute_groups))', $controller, 'the single product is wrapped in the map flattenAttributes expects');
	},

	'the module enriches the page through a view event' => static function (): void {
		$migrations = glob(REPO_ROOT . '/docker/mysql/migrations/*compare_page_event.sql');
		Assert::true(is_array($migrations) && count($migrations) === 1, 'one idempotent event migration');

		$migration = (string)file_get_contents($migrations[0]);
		Assert::contains('dockercart_compare_page', $migration, 'stable event code');
		Assert::contains('catalog/view/product/compare/before', $migration, 'the page view is the hook');
		Assert::contains('extension/module/dockercart_compare/eventCompareView', $migration, 'the module owns the handler');
		Assert::contains('WHERE NOT EXISTS', $migration, 'installs are repeatable');

		$model = (string)file_get_contents(UPLOAD_DIR . '/admin/model/extension/module/dockercart_compare.php');
		Assert::contains('EVENT_CODE', $model, 'the model owns the event code');
		Assert::contains('registerEvent()', $model, 'install registers it');
		Assert::contains('deleteEventByCode(self::EVENT_CODE)', $model, 'uninstall removes it');

		$handler = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/extension/module/dockercart_compare.php');
		Assert::contains('eventCompareView(&$route, &$data, &$code)', $handler, 'the view event handler exists');
		Assert::contains("module_dockercart_compare_status", $handler, 'a disabled module changes nothing');
		Assert::contains('AttributeRules::forAttribute', $handler, 'admin rules decide the direction');
		Assert::contains('Comparison::rateCells', $handler, 'the shared rating engine is used');

		$template = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/compare.twig');
		Assert::contains('compare_enriched', $template, 'the plain/enriched switch is wired');
		Assert::contains('attribute.cells', $template, 'rated cells are rendered');
		Assert::contains('rated.best', $template, 'the best value is marked');
		Assert::notContains('uppercase tracking-wider text-gray-500" style="width: {{ compare_label_width }}%', $template, 'no «Product» caption in the corner cell');

		// One key for both sides of the contract. The page used to key `values` and
		// `cells` by product id while the columns are identified by compare key
		// (`product_id:variant_id` for a configured variant): a variant column then
		// looked up a key that never existed and silently lost every badge.
		Assert::contains("['values'][\$key]", $handler, 'the handler reads values by column key');
		Assert::contains('cells[$keys[$position]]', $handler, 'and writes verdicts by column key');

		$page = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/compare.php');
		Assert::contains("['values'][\$key]", $page, 'the page keys values by column key');
		Assert::contains('foreach ($section[\'products\'] as $key => $product)', $page, 'and iterates columns with their keys');
		Assert::contains('for section_key, product in section_products', $template, 'the template iterates with the key');
		Assert::contains('attribute.cells[section_key]', $template, 'and looks the verdict up by it');
		Assert::contains('attribute.values[section_key]', $template, 'the plain value too');
		Assert::notContains('attribute.cells[product.product_id]', $template, 'no product-id lookup for a column');

		foreach (array('text_key_details', 'text_specifications', 'text_summary') as $divider) {
			Assert::notContains('{{ ' . $divider . ' }}', $template, 'no group divider: ' . $divider);
		}
	},

	'both compare errors are translated' => static function (): void {
		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$file = (string)file_get_contents(UPLOAD_DIR . '/catalog/language/' . $locale . '/product/compare.php');

			Assert::contains('$_[' . "'error_csrf'" . ']', $file, 'error_csrf missing in ' . $locale);
			Assert::contains('$_[' . "'error_not_found'" . ']', $file, 'error_not_found missing in ' . $locale);
		}
	},
);
