<?php
/**
 * Product form: the warehouse help text and the "stock by warehouse" card
 * link must only be rendered for a product with warehouse_stock rows.
 *
 * An unlinked product has no card to show, so the old unconditional hint left
 * the merchant with a dead link (and a misleading explanation of the quantity
 * field). The card's CSS/JS follows the same flag as the link, so the click
 * handler exists whenever the link is visible — independently of the
 * storefront's config_warehouse_enabled flag.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

const WAREHOUSE_HINT_TEMPLATE = 'upload/admin/view/template/catalog/product_form.twig';
const WAREHOUSE_HINT_CONTROLLER = 'upload/admin/controller/catalog/product.php';

/**
 * Is every occurrence of $needle inside a warehouse_stock_linked Twig guard?
 */
function warehouse_hint_is_guarded(string $source, string $needle): bool {
	$offset = 0;
	$found = false;

	while (($pos = strpos($source, $needle, $offset)) !== false) {
		$found = true;
		$before = substr($source, max(0, $pos - 240), 240);

		if (strpos($before, '{% if warehouse_stock_linked %}') === false) {
			return false;
		}

		$offset = $pos + strlen($needle);
	}

	return $found;
}

return [
	'controller: the form derives the link flag from warehouse_stock rows' => static function (): void {
		$source = repo_file(WAREHOUSE_HINT_CONTROLLER);

		Assert::contains("\$data['warehouse_stock_linked'] = false;", $source, 'unlinked products must default to no warehouse hint');
		Assert::contains('SELECT 1 FROM `" . DB_PREFIX . "warehouse_stock` WHERE `product_id`', $source, 'any stock row (including variants) makes the product linked');
		Assert::notContains("\$data['warehouse_enabled']", $source, 'the modal is an admin feature, not the storefront warehouse flag');
	},

	'template: both help blocks and their links are guarded' => static function (): void {
		$source = repo_file(WAREHOUSE_HINT_TEMPLATE);

		foreach (['dc-wh-hint-simple', 'dc-note-warehouse-inventory'] as $id) {
			Assert::true(warehouse_hint_is_guarded($source, 'id="' . $id . '"'), $id . ' must only render for linked products');
		}

		Assert::same(3, substr_count($source, '{% if warehouse_stock_linked %}'), 'two hint blocks plus the card styles/JS');
		Assert::notContains('warehouse_enabled', $source, 'card JS must not depend on the storefront warehouse flag');
	},
];
