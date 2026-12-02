<?php
/**
 * Storefront half of the "Compare with similar products" module.
 *
 * The page controller stays module-agnostic: it builds the plain columns and
 * sections, and the module enriches the view data through OpenCart's event
 * system (`catalog/view/product/compare/before`). With the module switched off
 * no handler output is produced and the page renders exactly as before; with
 * it on, every attribute row gets the same honest best/worse analysis the
 * product-page block shows, only pivoted on the best column instead of a
 * viewed product.
 *
 * @package    DockerCart
 * @subpackage Module
 */

declare(strict_types=1);

class ControllerExtensionModuleDockercartCompare extends Controller {
	/**
	 * Enrich `product/compare` view data before Twig renders it.
	 *
	 * @param string $route
	 * @param array  $data
	 * @param string $code
	 * @return void
	 */
	public function eventCompareView(&$route, &$data, &$code) {
		if ($route !== 'product/compare' || empty($data['compare_sections']) || (int)$this->config->get('module_dockercart_compare_status') !== 1) {
			return;
		}

		$this->load->language('product/compare');
		$this->load->language('product/product');

		$data['compare_enriched'] = true;

		// The language-to-view event only injects keys loaded before the page
		// controller ran; set the extra labels here so the view event can add
		// them without touching the template's data contract.
		$data['text_compare_best'] = $this->language->get('text_compare_best');
		$data['text_best_short'] = $this->language->get('text_best_short');
		$data['text_behind'] = $this->language->get('text_behind');
		$data['text_differs'] = $this->language->get('text_differs');

		// One read of the rule column for the whole page, never per row.
		$rules = (new \Dockercart\Catalog\AttributeRules($this->registry))->all();
		$units = \Dockercart\Catalog\UnitCatalog::load($this->db);

		foreach ($data['compare_sections'] as &$section) {
			if (empty($section['attributes'])) {
				continue;
			}

			foreach ($section['attributes'] as $index => $attribute) {
				$attribute_id = (int)($attribute['attribute_id'] ?? 0);
				$rule = \Dockercart\Catalog\AttributeRules::forAttribute($rules, $attribute_id);

				// An explicit "hide" rule removes the row here as well — the
				// module owns that vocabulary on every storefront surface.
				if ($rule === \Dockercart\Catalog\AttributeRules::HIDE) {
					unset($section['attributes'][$index]);

					continue;
				}

				$texts = array();
				$keys = array();

				foreach ($section['products'] as $key => $product) {
					$keys[] = $key;
					// `values` is keyed by the column key, not by product id: two
					// columns may be two variants of the same product (see
					// ControllerProductCompare::index()). Keying the rated cells the
					// same way is what makes them reachable from the template —
					// `cells[product_id]` never matched a `product_id:variant_id`
					// column, so a variant column lost all its best/delta badges.
					$texts[] = isset($attribute['values'][$key]) ? trim(strip_tags((string)$attribute['values'][$key])) : '';
				}

				$rated = \Dockercart\Catalog\Comparison::rateCells($texts, (string)$attribute['name'], $rule, null, $units);
				$cells = array();

				foreach ($rated as $position => $cell) {
					$cells[$keys[$position]] = $cell;
				}

				$section['attributes'][$index]['cells'] = $cells;
				$has_winner = false;

				foreach ($rated as $cell) {
					if (!empty($cell['best'])) {
						$has_winner = true;
						break;
					}
				}

				$section['attributes'][$index]['has_winner'] = $has_winner;
			}

			$section['attributes'] = array_values($section['attributes']);
		}

		unset($section);
	}
}
