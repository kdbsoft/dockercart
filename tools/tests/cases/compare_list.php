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

		foreach (array('rounded-3xl', 'shadow-sm', 'bg-blue-50', 'sticky left-0', 'border-blue-500', 'data-lucide') as $anchor) {
			Assert::contains($anchor, $template, 'shared style anchor missing: ' . $anchor);
		}

		// The tinted first column must be opaque on both surfaces: the comparison
		// page pins it, so competitor cells scroll underneath it, and a translucent
		// background lets their text ghost through the row labels — users read that
		// as a rendering bug. `bg-emerald-50/40` was the same mistake on a
		// "better" row.
		$block = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/partials/compare_similar.twig');

		foreach (array('comparison page' => $template, 'product block' => $block) as $surface => $markup) {
			Assert::notContains('bg-blue-50/60', $markup, $surface . ': the first column background must be opaque');
			Assert::notContains('bg-emerald-50/40', $markup, $surface . ': a tinted row header must be opaque too');
		}

		// The product-page block scrolls as a whole: pinning the first column
		// made its labels ride over the competitor cells and covered most of the
		// table on a phone. Only the comparison page keeps a pinned label column.
		Assert::notContains('sticky', $block, 'the product block must scroll as a whole, with no pinned column');

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$file = (string)file_get_contents(UPLOAD_DIR . '/catalog/language/' . $locale . '/product/compare.php');

			foreach (array('text_compare_intro', 'text_in_comparison', 'text_category_count', 'text_compare_call_for_price', 'text_key_details', 'text_specifications', 'text_differs', 'text_no_products', 'text_best_short', 'text_behind') as $key) {
				Assert::contains('$_[' . "'" . $key . "']", $file, $key . ' missing in ' . $locale);
			}
		}
	},

	/*
	 * Counted labels on the page are declined: «3 товара в сравнении»,
	 * «2 категории сравнения». A bare number next to a plural label rendered
	 * «3 товаров в сравнении» — the «many» form for a count that needs «few».
	 * The noun is built by the shared plural helper, the phrase around it comes
	 * from the locale, so both languages stay in step.
	 */
	'counted labels on the page are declined' => static function (): void {
		require_once DIR_SYSTEM . 'helper/plural.php';

		Assert::same('1 товар', product_count_label(1, 'ru-ua'), 'ru one');
		Assert::same('3 товара', product_count_label(3, 'ru-ua'), 'ru few');
		Assert::same('5 товаров', product_count_label(5, 'ru-ua'), 'ru many');
		Assert::same('11 товаров', product_count_label(11, 'ru-ua'), 'ru teen edge case');
		Assert::same('21 товар', product_count_label(21, 'ru-ua'), 'ru one again');
		Assert::same('3 товари', product_count_label(3, 'uk-ua'), 'uk few');
		Assert::same('5 товарів', product_count_label(5, 'uk-ua'), 'uk many');
		Assert::same('2 products', product_count_label(2, 'en-gb'), 'en plural');

		Assert::same('1 категория', category_count_label(1, 'ru-ua'), 'ru category one');
		Assert::same('2 категории', category_count_label(2, 'ru-ua'), 'ru category few');
		Assert::same('5 категорий', category_count_label(5, 'ru-ua'), 'ru category many');
		Assert::same('2 категорії', category_count_label(2, 'uk-ua'), 'uk category few');
		Assert::same('5 категорій', category_count_label(5, 'uk-ua'), 'uk category many');
		Assert::same('1 category', category_count_label(1, 'en-gb'), 'en category one');
		Assert::same('2 categories', category_count_label(2, 'en-gb'), 'en category plural');

		$controller = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/compare.php');
		$template = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/compare.twig');

		Assert::contains("'compare_count_label'", $controller, 'the page declines the product count');
		Assert::contains("'compare_category_count_label'", $controller, 'and the category count');
		Assert::contains('text_in_comparison|format(compare_count_label)', $template, 'the product chip is a phrase, not a bare number');
		Assert::contains('text_category_count|format(compare_category_count_label)', $template, 'same for the category chip');
		Assert::notContains('products|length }} {{ text_in_comparison', $template, 'no bare count glued to a plural label');

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$strings = read_language_file(UPLOAD_DIR . '/catalog/language/' . $locale . '/product/compare.php');

			Assert::contains('%s', (string)($strings['text_in_comparison'] ?? ''), 'text_in_comparison carries the count placeholder in ' . $locale);
			Assert::contains('%s', (string)($strings['text_category_count'] ?? ''), 'text_category_count carries the count placeholder in ' . $locale);
			Assert::contains('$_[' . "'text_category_nav'", (string)file_get_contents(UPLOAD_DIR . '/catalog/language/' . $locale . '/product/compare.php'), 'the section heading label survives in ' . $locale);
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

	'the pinned corner is a control panel and the list can be cleared' => static function (): void {
		$controller = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/compare.php');
		$template = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/compare.twig');

		// The product cards set the header height, so a bare legend left a tall
		// void in the corner. The filter + clear + legend stack fills the top of
		// the cell instead, and the label column stays narrower than a product one.
		Assert::contains('data-compare-diff-only', $template, 'the corner filters to differing rows');
		Assert::contains('clear_compare', $template, 'the corner posts the clear action');
		Assert::contains('text_only_differences', $template, 'the filter is labelled');
		Assert::contains('text_clear_compare', $template, 'the clear button is labelled');
		Assert::contains('closest(\'[data-compare-diff-only]\')', $template, 'the toggle is delegated, not bound per element');
		Assert::contains('tr.hidden = toggle.checked', $template, 'equal rows hide through the property, keeping divide-y honest');
		Assert::contains('0.85 + section_products|length', $template, 'the label column is narrower than a product column');
		Assert::notContains('align-bottom', $template, 'nothing is pinned to the bottom of the tall corner cell');

		// One POST empties every section at once and lands back on the page.
		Assert::contains('clear_compare', $controller, 'the clear action exists');
		Assert::contains("\$this->session->data['compare'] = array();", $controller, 'clearing empties the list');
		$clear_at = strpos($controller, "isset(\$this->request->post['clear_compare']) ");
		Assert::true($clear_at !== false, 'the clear branch is found');
		$clear_branch = substr($controller, $clear_at, 400);
		Assert::contains('validateCsrf()', $clear_branch, 'clearing is CSRF protected');
		Assert::contains('redirect($this->url->link(\'product/compare\'))', $clear_branch, 'clearing lands back on the comparison page');

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$file = (string)file_get_contents(UPLOAD_DIR . '/catalog/language/' . $locale . '/product/compare.php');

			Assert::contains('$_[' . "'text_only_differences'" . ']', $file, 'text_only_differences missing in ' . $locale);
			Assert::contains('$_[' . "'text_clear_compare'" . ']', $file, 'text_clear_compare missing in ' . $locale);
		}
	},
);
