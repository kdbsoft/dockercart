<?php
/**
 * Price requests for «Buy Together Cheaper» sets.
 *
 * The CFP modal used to be hard-wired to one product: a bundle with several
 * unpriced members showed several identical buttons, every modal was labelled
 * with the viewed product, and the endpoint could only write one order line.
 * This case pins the new contract: the set is one request, only unpriced
 * members become lines, and the server re-resolves the bundle by id.
 */

use Dockercart\Catalog\CfpRequest;

return array(
	'only unpriced members become request lines' => static function (): void {
		$members = array(
			array('product_id' => 10, 'variant_id' => 0),
			array('product_id' => 11, 'variant_id' => 0),
			array('product_id' => 12, 'variant_id' => 21),
		);
		$products = array(
			10 => array('name' => 'Priced', 'minimum' => 1, 'quantity_step' => 1),
			11 => array('name' => 'Ask me', 'minimum' => 2, 'quantity_step' => 2),
			12 => array('name' => 'Variant set', 'model' => 'BASE', 'minimum' => 1, 'quantity_step' => 1),
		);
		$presented = array(
			'10:0' => array('call_for_price' => false),
			'11:0' => array('call_for_price' => true),
			'12:21' => array('call_for_price' => true),
		);
		$variants = array(
			'12:21' => array(
				'product_id' => 12,
				'status' => 1,
				'sku' => 'SKU-21',
				'model' => 'VAR-21',
				'values' => array(array('name' => '512 ГБ'), array('name' => 'Чёрный')),
			),
		);

		$result = CfpRequest::bundleLines($members, $products, $presented, $variants);

		Assert::same(null, $result['error'], 'a set with two unpriced members is a valid request');
		Assert::count(2, $result['lines'], 'the priced member is not part of the quote');
		Assert::same(11, $result['lines'][0]['product_id']);
		Assert::same(2.0, $result['lines'][0]['quantity'], 'the cart minimum of the member wins');
		Assert::same('Ask me', $result['lines'][0]['name']);
		Assert::same('Variant set — 512 ГБ / Чёрный', $result['lines'][1]['name'], 'variant values name the line');
		Assert::same(21, $result['lines'][1]['variant_id']);
		Assert::same('SKU-21', $result['lines'][1]['variant_sku']);
		Assert::same('VAR-21', $result['lines'][1]['model'], 'the variant model wins over the product model');
		Assert::same(0.0, $result['lines'][0]['price'], 'a request never invents a price');
	},

	'two variants of the same product stay separate lines' => static function (): void {
		$members = array(
			array('product_id' => 10, 'variant_id' => 21),
			array('product_id' => 10, 'variant_id' => 22),
		);
		$products = array(10 => array('name' => 'Configurable', 'minimum' => 1, 'quantity_step' => 1));
		$presented = array(
			'10:21' => array('call_for_price' => true),
			'10:22' => array('call_for_price' => true),
		);
		$variants = array(
			'10:21' => array('product_id' => 10, 'status' => 1, 'values' => array(array('name' => 'Малый'))),
			'10:22' => array('product_id' => 10, 'status' => 1, 'values' => array(array('name' => 'Большой'))),
		);

		$result = CfpRequest::bundleLines($members, $products, $presented, $variants);

		Assert::same(null, $result['error']);
		Assert::count(2, $result['lines'], 'do not deduplicate by product_id');
		Assert::same(21, $result['lines'][0]['variant_id']);
		Assert::same(22, $result['lines'][1]['variant_id']);
		Assert::contains('Малый', $result['lines'][0]['name']);
		Assert::contains('Большой', $result['lines'][1]['name']);
	},

	'a bad variant and an all-priced set are refused' => static function (): void {
		$product = array('name' => 'Ask me', 'minimum' => 1, 'quantity_step' => 1);
		$bad = CfpRequest::bundleLines(
			array(array('product_id' => 10, 'variant_id' => 21)),
			array(10 => $product),
			array('10:21' => array('call_for_price' => true)),
			array('10:21' => array('product_id' => 99, 'status' => 1))
		);
		Assert::same(CfpRequest::ERROR_MEMBER, $bad['error'], 'a variant must belong to its product');
		Assert::count(0, $bad['lines'], 'no order is written for a broken set');

		$empty = CfpRequest::bundleLines(
			array(array('product_id' => 10, 'variant_id' => 0)),
			array(10 => $product),
			array('10:0' => array('call_for_price' => false)),
			array()
		);
		Assert::same(CfpRequest::ERROR_EMPTY, $empty['error'], 'nothing to quote');
	},

	'controller: the bundle request is resolved on the server' => static function (): void {
		$controller = repo_file('upload/catalog/controller/extension/module/dockercart_cfp_request.php');

		Assert::contains("post['bundle_id']", $controller, 'the modal sends a bundle id');
		Assert::contains('getActiveBundle(', $controller, 'the bundle is re-read from the DB');
		Assert::contains('CfpRequest::bundleLines(', $controller, 'the mapping is shared, not reimplemented');
		Assert::contains('->present(', $controller, 'CFP detection uses PricePresenter');
		Assert::contains("'products' => \$lines", $controller, 'one order carries every requested line');
		Assert::contains("post['product_id']", $controller, 'the single-product path still works');

		$library = repo_file('upload/system/library/product_bundle.php');
		Assert::contains('function getActiveBundle(', $library, 'store/date/status filtering exists for a by-id lookup');
	},

	'storefront: one labelled set control instead of N identical buttons' => static function (): void {
		$twig = repo_file('upload/catalog/view/theme/dockercart/template/product/product_bundle.twig');

		Assert::contains("partials/cfp_bundle.twig'", $twig, 'the set control is a dedicated partial');
		Assert::notContains('{% for cfp in bundle.cfp_products %}', $twig, 'no row of identical buttons');
		Assert::contains('data-bundle-id', $twig, 'the bundle id stays on the block');

		$partial = repo_file('upload/catalog/view/theme/dockercart/template/product/partials/cfp_bundle.twig');
		Assert::contains('data-dc-cfp-bundle', $partial, 'the request trigger names the bundle');
		Assert::contains('data-dc-cfp-items', $partial, 'the modal receives a display-only item list');
		Assert::contains('{% for item in cfp_items %}', $partial, 'the unpriced members are named');

		$controller = repo_file('upload/catalog/controller/product/product.php');
		Assert::contains("'cfp_items_json'", $controller, 'the display payload is prepared once');
	},

	'modal: bundle mode and the hidden-field reset bug' => static function (): void {
		$js = repo_file('upload/catalog/view/theme/dockercart/javascript/cfp-request.js');

		Assert::contains('data-dc-cfp-bundle', $js, 'the JS reads the bundle trigger');
		Assert::contains('dc-cfp-items', $js, 'the modal renders the item list');
		Assert::contains('dc-cfp-quantity-wrap', $js, 'the quantity stepper can be hidden for a set');
		Assert::contains('bundle_id', $js, 'the form submits the bundle id');

		// form.reset() restores hidden inputs to value="0"; assigning the ids
		// before it silently submitted product_id=0 for every CFP request.
		$reset = (int)strpos($js, 'form.reset();');
		$assign = (int)strpos($js, "form.elements['bundle_id'].value");
		Assert::true($reset > 0 && $assign > $reset, 'reset the form before filling the hidden fields');
	},

	'locales: set request labels exist in all three languages' => static function (): void {
		$header_keys = array('text_cfp_request_bundle_title', 'text_cfp_request_items');
		$module_keys = array('error_bundle_invalid', 'error_bundle_empty', 'text_request_bundle');
		$product_keys = array('text_bundle_cfp_request', 'text_bundle_cfp_items');

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$files = array(
				array($header_keys, read_language_file(REPO_ROOT . '/upload/catalog/language/' . $locale . '/common/header.php')),
				array($module_keys, read_language_file(REPO_ROOT . '/upload/catalog/language/' . $locale . '/extension/module/dockercart_cfp_request.php')),
				array($product_keys, read_language_file(REPO_ROOT . '/upload/catalog/language/' . $locale . '/product/product.php')),
			);

			foreach ($files as $entry) {
				foreach ($entry[0] as $key) {
					Assert::true(isset($entry[1][$key]) && $entry[1][$key] !== '', $locale . ': missing ' . $key);
				}
			}
		}
	},
);
