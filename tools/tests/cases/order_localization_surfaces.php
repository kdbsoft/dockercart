<?php
/**
 * Order localisation surfaces: every place that prints an order snapshot goes
 * through OrderLocalizer (or, for structured history notes, the language pack).
 *
 * The resolver can only help when the display layer uses it: this case pins the
 * surfaces added after the initial rollout — the quick-edit address, the bulk
 * print language, returns, the dropship list, the top-products widget and the
 * customer's order history notes — plus the guide that documents them.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * One method body between two anchors (both must exist).
 */
function order_surface_block(string $source, string $start, string $end): string {
	$from = strpos($source, $start);

	if ($from === false) {
		throw new TestFailure('missing start anchor: ' . $start);
	}

	$to = strpos($source, $end, $from);

	if ($to === false) {
		throw new TestFailure('missing end anchor: ' . $end);
	}

	return substr($source, $from, $to - $from);
}

return [
	'admin order list: the quick-edit address resolves country and zone' => static function (): void {
		$controller = repo_file('upload/admin/controller/sale/order.php');
		$block = order_surface_block($controller, 'protected function formatOrderAddress', 'protected function countAbandonedCarts');

		Assert::contains('new OrderLocalizer($this->registry)', $block);
		Assert::contains('zoneName($order_info, $type)', $block, 'the stored zone snapshot is not the viewer language');
		Assert::contains('countryName($order_info, $type)', $block);
	},

	'bulk print: the invoice language is switched before the data is assembled' => static function (): void {
		$controller = repo_file('upload/admin/controller/sale/order_detail.php');
		$block = order_surface_block($controller, 'public function printSelected', 'private function buildPrintData');

		$switch = strpos($block, 'switchToInvoiceLanguage');
		$build = strpos($block, '$orders[] = $this->buildPrintData($order_id);');

		Assert::true($switch !== false && $build !== false, 'printSelected must switch and build');
		Assert::true($switch < $build, 'buildPrintData() resolves names/totals — it must run after the language switch');
	},

	'returns: the list, the export and the form resolve product names' => static function (): void {
		$controller = repo_file('upload/admin/controller/sale/return.php');

		Assert::contains('$order_localizer->productName(', $controller);
		Assert::contains("'product'       => \$order_localizer->productName(", $controller, 'the return list column');
		Assert::contains("'display_name'     => \$order_localizer->productName(", $controller, 'the form label is localized, the posted name stays the snapshot');
		Assert::contains('rp.display_name|default(rp.name)', repo_file('upload/admin/view/template/sale/return_form.twig'));

		$catalog = repo_file('upload/catalog/controller/account/return.php');
		Assert::contains('new OrderLocalizer($this->registry)', $catalog);
		Assert::contains('r.product_id', repo_file('upload/catalog/model/account/return.php'), 'the storefront needs the id to resolve the name');
	},

	'dropship list and top-products widget resolve the order line names' => static function (): void {
		$supplier = repo_file('upload/admin/controller/warehouse/supplier_orders.php');
		Assert::contains("'name' => \$order_localizer->productName(\$result)", $supplier);

		$top = repo_file('upload/admin/controller/extension/dashboard/dockercart_top_products.php');
		Assert::contains('$order_localizer->productName($result)', $top);
		Assert::contains("'dash_dc_top_products_' . (int)\$this->config->get('config_language_id')", $top, 'the cached names follow the resolved viewer language');
	},

	'storefront history: structured panel notes render in the customer language' => static function (): void {
		$controller = repo_file('upload/catalog/controller/account/order.php');

		Assert::contains("\$result['comment_key']", $controller);
		Assert::contains('sprintf($translated, ...array_values($params))', $controller);

		$keys = [
			'text_payment_note_received',
			'text_payment_note_reversed',
			'text_payment_note_overpaid',
			'text_payment_note_total_changed',
			'text_payment_note_total_changed_overpaid',
			'text_payment_note_overpaid_removed',
		];

		foreach (['en-gb', 'ru-ua', 'uk-ua'] as $locale) {
			$admin = read_language_file(REPO_ROOT . '/upload/admin/language/' . $locale . '/sale/order.php');
			$catalog = read_language_file(REPO_ROOT . '/upload/catalog/language/' . $locale . '/account/order.php');

			foreach ($keys as $key) {
				Assert::true(isset($catalog[$key]), $locale . ': missing ' . $key . ' in the customer pack');
				Assert::same(
					substr_count((string)$admin[$key], '%s'),
					substr_count((string)$catalog[$key], '%s'),
					$locale . ': placeholder parity of ' . $key
				);
			}
		}
	},

	'the guide documents the new resolver rules and surfaces' => static function (): void {
		$guide = repo_file('docs/guide.md');

		Assert::contains('product_bundle', $guide, 'the bundle total is part of the totalTitle map');
		Assert::contains('oneclickcheckout', $guide, 'the generic pseudo-code rule needs an example');
		Assert::contains('sale/return', $guide);
		Assert::contains('warehouse/supplier_orders', $guide);
		Assert::contains('text_payment_note_', $guide);
	},
];
