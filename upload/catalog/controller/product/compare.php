<?php
class ControllerProductCompare extends Controller {
	/** Interactive "add to compare" keeps the classic four-column list. */
	private const MAX_ADD = 4;

	/**
	 * Hard ceiling for a list built in one step. "Сравнить все" on a product page
	 * posts the viewed product plus the compared columns, and that set must
	 * arrive whole — see replace(). Eight is well above what the table can show
	 * (1 + 3 columns) and still protects the session from a hostile payload.
	 */
	private const MAX_COMPARE = 8;

	private function parseCompareKey($key) {
		$parts = explode(':', (string)$key);

		return array(
			'product_id' => (int)($parts[0] ?? 0),
			'variant_id' => isset($parts[1]) ? (int)$parts[1] : 0
		);
	}

	private function buildCompareKey($product_id, $variant_id) {
		$variant_id = (int)$variant_id;

		return $variant_id > 0 ? (int)$product_id . ':' . $variant_id : (string)(int)$product_id;
	}

	/**
	 * The classic-compare store toggle (`config_compare_status`, default
	 * on). A missing key means the store predates the 20261216 migration —
	 * the feature stays on until the operator switches it off in Settings →
	 * Store → Option. This gates only the classic session comparison; the
	 * "compare with similar" product-page block has its own module switch
	 * (`module_dockercart_compare_status`) and is untouched.
	 */
	private function compareEnabled() {
		$status = $this->config->get('config_compare_status');

		return $status === null || (int)$status > 0;
	}

	public function index() {
		if (!$this->compareEnabled()) {
			$this->response->redirect($this->url->link('common/home'));

			return;
		}

		$this->load->language('product/compare');
		// The call-for-price control in the table reuses the product page strings
		// and the shared presentation data (phone, channels, button labels).
		$this->load->language('product/product');
		$this->load->helper('plural');

		$this->load->model('catalog/product');

		$this->load->model('catalog/category');

		$this->load->model('tool/image');

		// One comparison thumbnail size for the page and the product-page block.
		$compare_image = array(
			(int)$this->config->get('theme_' . $this->config->get('config_theme') . '_image_compare_width') ?: 224,
			(int)$this->config->get('theme_' . $this->config->get('config_theme') . '_image_compare_height') ?: 224,
		);

		$data = $this->callForPriceViewData();

		if (!isset($this->session->data['compare'])) {
			$this->session->data['compare'] = array();
		}

		// The corner panel of every compare section posts here: one click empties
		// the whole list (all sections at once) and lands back on the empty state.
		// Rebuilding the list is one click per product, so no confirm step.
		if (($this->request->server['REQUEST_METHOD'] == 'POST') && isset($this->request->post['clear_compare']) && $this->validateCsrf()) {
			$this->session->data['compare'] = array();

			$this->response->redirect($this->url->link('product/compare'));
		}

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && isset($this->request->post['remove']) && $this->validateCsrf()) {
			$remove = $this->parseCompareKey($this->request->post['remove']);

			$key = array_search($this->buildCompareKey($remove['product_id'], $remove['variant_id']), $this->session->data['compare']);

			if ($key !== false) {
				unset($this->session->data['compare'][$key]);

				$product_info = $this->model_catalog_product->getProduct($remove['product_id']);

				if ($product_info) {
					$this->session->data['success'] = sprintf($this->language->get('text_remove'), $this->url->link('product/product', 'product_id=' . $remove['product_id']), $product_info['name'], $this->url->link('product/compare'));
				}
			}

			$this->response->redirect($this->url->link('product/compare'));
		}

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = array();

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/home')
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('product/compare')
		);

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		$data['review_status'] = $this->config->get('config_review_status');

		$data['products'] = array();

		$data['attribute_groups'] = array();

		$compare_keys = array_values($this->session->data['compare']);

		// One presenter for every price on this page: base-currency normalisation,
		// tax, guest visibility, «цена по запросу» and availability are decided in
		// `Dockercart\Catalog\PricePresenter`, never re-implemented here.
		$price_presenter = new \Dockercart\Catalog\PricePresenter($this->registry);

		$stock_texts = array(
			'text_instock'     => $this->language->get('text_instock'),
			'text_out_of_stock' => $this->language->get('text_out_of_stock'),
			'text_preorder'    => $this->language->get('text_preorder'),
		);

		$product_ids = array();

		foreach ($compare_keys as $key) {
			$parsed = $this->parseCompareKey($key);
			$product_ids[] = $parsed['product_id'];
		}

		$products_info = $this->model_catalog_product->getProductsByIds(array_map('intval', $product_ids));

		$attributes_by_product = array();
		if ($products_info) {
			$attributes_by_product = $this->model_catalog_product->getProductAttributesByIds(array_keys($products_info));
		}

		// Iterate the session array with its own indexes: a ghost column is
		// dropped by unsetting the entry it came from (see below), and the list
		// keeps numeric holes after a removal, so a value-only loop cannot.
		foreach ($this->session->data['compare'] as $index => $key) {
			$parsed = $this->parseCompareKey($key);
			$product_id = $parsed['product_id'];
			$variant_id = $parsed['variant_id'];

			$product_info = isset($products_info[$product_id]) ? $products_info[$product_id] : false;

			if ($product_info) {
				// Resolve the concrete variant for this compare column
				$variant = array();

				if ($variant_id > 0) {
					foreach (($product_info['variants'] ?? array()) as $v) {
						if ((int)$v['variant_id'] === $variant_id) {
							$variant = $v;
							break;
						}
					}
				}

				// A stored variant that no longer exists is a ghost column — drop it
				if ($variant_id > 0 && empty($variant)) {
					unset($this->session->data['compare'][$index]);
					continue;
				}

				$image = $product_info['image'];
				if (!empty($variant['image'])) {
					$image = $variant['image'];
				}

				if ($image) {
					// Same pair the product-page block reads (`compareImageSize()`):
					// one «Comparison Image Size» setting, two surfaces. The fallback
					// covers a store whose theme settings were never saved.
					$image = $this->model_tool_image->resize($image, $compare_image[0], $compare_image[1]);
				} else {
					$image = false;
				}

				// A concrete variant carries its own price/special: the calculator
				// resolves them, the presenter applies the store-wide rules (base
				// currency, tax, guest visibility, «цена по запросу»). Passing the
				// amounts as `base`/`special` means they are already in the base
				// currency, exactly as the calculator returns them.
				$amounts = array();

				if (!empty($variant['price']) && (float)$variant['price'] > 0) {
					$calculator = new ProductPricingCalculator($this->registry);
					$variant_pricing = $calculator->calculate($product_id, $variant_id, 1);

					if ($variant_pricing['special'] !== null) {
						$amounts['base'] = (float)$variant_pricing['base_price'];
						$amounts['special'] = (float)$variant_pricing['special'];
					} else {
						$amounts['base'] = (float)$variant_pricing['price'];
						// `null`, not 0: a zero would read as a real (100% off) special.
						$amounts['special'] = null;
					}

					$amounts['quantity'] = (float)$variant['quantity'];
				}

				$presented = $price_presenter->present($product_info, $amounts);

				$price = $presented['price'];
				$special = $presented['special'];
				// The comparison table must never render a «0» price or an
				// add-to-cart button for a call-for-price product — same rule as
				// the card and the comparison block on the product page.
				$call_for_price = (bool)$presented['call_for_price'];

				$quantity = (float)$presented['stock_quantity'];
				$availability = \Dockercart\Catalog\PricePresenter::stockLabel((string)$presented['stock_state'], $stock_texts, $quantity);

				// A configurable product with live variants counts as available even
				// when the default variant has no quantity (`ProductStockSorter`),
				// so only a concrete variant is decided by its own state here.
				$is_in_stock = $variant_id > 0
					? (bool)$presented['buyable']
					: !ProductStockSorter::isOutOfStock($product_info);

				// Variant label: "Value1 / Value2" from the variant's option values
				$variant_name = '';
				if (!empty($variant['values'])) {
					$names = array();
					foreach ($variant['values'] as $vv) {
						if (!empty($vv['name'])) {
							$names[] = $vv['name'];
						}
					}
					$variant_name = implode(' / ', $names);
				}

				$attribute_groups = isset($attributes_by_product[$product_id]) ? $attributes_by_product[$product_id] : array();
				// flattenAttributes() expects the [product_id => groups] map; here
				// the groups were already fetched for one product.
				$flat_attributes = \Dockercart\Catalog\Comparison::flattenAttributes(array((int)$product_id => $attribute_groups));
				$flat_attributes = $flat_attributes[(int)$product_id] ?? array();

				// The concrete variant wins where its option has the same localised
				// name as a product attribute (RAM: 16 GB over a stored 12 GB).
				// No admin mapping: an exact name match is the whole contract.
				if ($variant_id > 0 && !empty($variant['values'])) {
					$option_names = $this->model_catalog_product->getProductOptions($product_id);
					$map = \Dockercart\Catalog\VariantAttributes::mapByName($option_names, $flat_attributes);
					$overlay = \Dockercart\Catalog\VariantAttributes::overlay($flat_attributes, $variant['values'], $map);
					$flat_attributes = $overlay['attributes'];
				}

				$attribute_data = array();

				foreach ($flat_attributes as $attribute) {
					$attribute_data[(int)$attribute['attribute_id']] = (string)$attribute['text'];
				}

				$product_url = 'product_id=' . $product_id;

				if ($variant_id > 0) {
					$product_url .= '&variant_id=' . $variant_id;
				}

				// Main category for grouping compare sections
				$category_id = !empty($product_info['main_category_id']) ? (int)$product_info['main_category_id'] : 0;
				$category_name = '';

				if ($category_id > 0) {
					$category_info = $this->model_catalog_category->getCategory($category_id);

					if ($category_info) {
						$category_name = $category_info['name'];
					}
				}

				$data['products'][$key] = array(
					'product_id'    => $product_id,
					'variant_id'    => $variant_id,
					'variant_name'  => $variant_name,
					'name'          => $product_info['name'],
					'thumb'         => $image,
					'price'         => $price,
					'special'       => $special,
					'call_for_price'=> $call_for_price,
					'description'   => utf8_substr(strip_tags(html_entity_decode($product_info['description'], ENT_QUOTES, 'UTF-8')), 0, 200) . '..',
					'model'         => !empty($variant['model']) ? $variant['model'] : $product_info['model'],
					'manufacturer'  => $product_info['manufacturer'],
					'availability'  => $availability,
					'is_in_stock'   => $is_in_stock,
					'minimum'       => $product_info['minimum'] > 0 ? $product_info['minimum'] : 1,
					'rating'        => (float)$product_info['rating'],
					'reviews'       => review_count_label((int)$product_info['reviews'], $this->language->get('code')),
					'weight'        => !empty($variant['weight']) && (float)$variant['weight'] > 0 ? $this->weight->format($variant['weight'], !empty($variant['weight_class_id']) ? $variant['weight_class_id'] : $product_info['weight_class_id']) : $this->weight->format($product_info['weight'], $product_info['weight_class_id']),
					'length'        => $this->length->format($product_info['length'], $product_info['length_class_id']),
					'width'         => $this->length->format($product_info['width'], $product_info['length_class_id']),
					'height'        => $this->length->format($product_info['height'], $product_info['length_class_id']),
					'attribute'     => $attribute_data,
					'category_id'   => $category_id,
					'category_name' => $category_name,
					'href'          => $this->url->link('product/product', $product_url),
					'remove'        => $this->url->link('product/compare', ''),
					'remove_key'    => $key
				);

				foreach ($attribute_groups as $attribute_group) {
					$data['attribute_groups'][$attribute_group['attribute_group_id']]['name'] = $attribute_group['name'];

					foreach ($attribute_group['attribute'] as $attribute) {
						$data['attribute_groups'][$attribute_group['attribute_group_id']]['attribute'][$attribute['attribute_id']]['name'] = $attribute['name'];
					}
				}
			} else {
				unset($this->session->data['compare'][$index]);
			}
		}

		$data['compare_stock_count'] = 0;
		$data['compare_cfp_count'] = 0;

		foreach ($data['products'] as $product) {
			if (!empty($product['is_in_stock'])) {
				$data['compare_stock_count']++;
			}

			if (!empty($product['call_for_price'])) {
				$data['compare_cfp_count']++;
			}
		}

		// Group compare columns by the product's main category so attributes
		// are only rendered for products that actually share a category.
		$data['compare_sections'] = array();

		foreach ($data['products'] as $key => $product) {
			$cat_id = $product['category_id'];

			if (!isset($data['compare_sections'][$cat_id])) {
				$data['compare_sections'][$cat_id] = array(
					'category_id'   => $cat_id,
					'category_name' => $product['category_name'],
					'products'      => array()
				);
			}

			$data['compare_sections'][$cat_id]['products'][$key] = $product;
		}

		// The hero badge is a fixed «Products in comparison: N» phrase. The
		// summary chips below decline their counts instead: «3 товара в сравнении»,
		// «2 категории сравнения». The declined noun comes from the shared plural
		// helper (the same one the product lists use), the phrase around it
		// (`%s в сравнении`) from the locale.
		$language_code = $this->language->get('code');
		$compare_total = count($data['products']);

		$data['compare_total'] = $compare_total;
		$data['compare_count_label'] = product_count_label($compare_total, $language_code);
		$data['compare_category_count_label'] = category_count_label(count($data['compare_sections']), $language_code);

		// Flatten attribute name map (attribute_id => name) for the template
		$data['attribute_names'] = array();

		foreach ($data['attribute_groups'] as $attribute_group) {
			foreach ($attribute_group['attribute'] as $attribute_id => $attribute) {
				$data['attribute_names'][$attribute_id] = $attribute['name'];
			}
		}

		// Base-column labels that must not repeat as attribute rows
		// (brand/model/weight, in all supported languages). The identity names
		// (colour, country of origin, …) are decided by
		// `Comparison::isSkippedName()` below — the same vocabulary the
		// product-page block uses, so both surfaces hide the same rows. A local
		// list here drifted once already (the block hid «Color», this page did
		// not), so only the base rows this page renders itself live here.
		$base_labels = array(
			'product code', 'weight',
			'код товара', 'артикул', 'вес',
			'код товару', 'артикул', 'вага'
		);

		$base_labels[] = strtolower($this->language->get('text_manufacturer'));
		$base_labels[] = strtolower($this->language->get('text_model'));
		$base_labels[] = strtolower($this->language->get('text_weight'));

		// Build per-section attribute rows: attribute_id, name and per-column
		// values. Only attributes present (non-empty) in at least one product
		// of the section are included.
		//
		// Values are keyed by the **column key** (`product_id` or
		// `product_id:variant_id`), never by product id: two columns may be two
		// variants of the same product, and the module's view event keys its
		// best/worse verdicts the same way. Keying by product id here made the
		// verdicts of a variant column unreachable from the template (the lookup
		// missed, so the column silently lost every badge).
		foreach ($data['compare_sections'] as &$section) {
			$attr_map = array();

			foreach ($section['products'] as $key => $product) {
				foreach ($product['attribute'] as $attr_id => $text) {
					$label = isset($data['attribute_names'][$attr_id]) ? $data['attribute_names'][$attr_id] : (string)$attr_id;

					if (in_array(strtolower($label), $base_labels, true) || \Dockercart\Catalog\Comparison::isSkippedName($label)) {
						continue;
					}

					if (!isset($attr_map[$attr_id])) {
						$attr_map[$attr_id] = array(
							'attribute_id' => $attr_id,
							'name'         => $label,
							'values'       => array()
						);
					}

					$attr_map[$attr_id]['values'][$key] = $text;
				}
			}

			// Drop attributes that are empty for every product in the section.
			// `differs` is presentation-only: the page tints a row whose columns
			// hold more than one distinct value, without claiming a winner.
			foreach ($attr_map as $attr_id => $attr) {
				$values = array();

				foreach ($section['products'] as $key => $product) {
					$value = isset($attr['values'][$key]) ? trim((string)$attr['values'][$key]) : '';

					if ($value !== '') {
						$values[mb_strtolower($value)] = true;
					}
				}

				if (!$values) {
					unset($attr_map[$attr_id]);

					continue;
				}

				$attr_map[$attr_id]['differs'] = count($values) > 1;
			}

			$section['attributes'] = array_values($attr_map);
		}
		unset($section);

		$data['continue'] = '/';

		$data['csrf_token'] = $this->csrfToken();

		$data['compare_url'] = $this->url->link('product/compare');

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('product/compare', $data));
	}

	public function add() {
		$this->load->language('product/compare');
		$this->load->helper('plural');

		$json = array();

		if (!$this->compareEnabled()) {
			$json['error'] = $this->language->get('error_disabled');

			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (!$this->validateCsrf()) {
			$json['error'] = $this->language->get('error_csrf');

			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (!isset($this->session->data['compare'])) {
			$this->session->data['compare'] = array();
		}

		if (isset($this->request->post['product_id'])) {
			$product_id = (int)$this->request->post['product_id'];
		} else {
			$product_id = 0;
		}

		if (isset($this->request->post['variant_id'])) {
			$variant_id = (int)$this->request->post['variant_id'];
		} else {
			$variant_id = 0;
		}

		$this->load->model('catalog/product');

		$product_info = $this->model_catalog_product->getProduct($product_id);

		if ($product_info && $this->isValidVariant($product_id, $variant_id)) {
			$key = $this->buildCompareKey($product_id, $variant_id);

			if (!in_array($key, $this->session->data['compare'])) {
				if (count($this->session->data['compare']) >= self::MAX_ADD) {
					array_shift($this->session->data['compare']);
				}

				$this->session->data['compare'][] = $key;
			}

			$json['success'] = sprintf($this->language->get('text_success'), $this->url->link('product/product', 'product_id=' . $product_id), $product_info['name'], $this->url->link('product/compare'));

			$json['total'] = count($this->session->data['compare']);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Replace the session comparison list with exactly the posted products.
	 *
	 * "Сравнить все" in the comparison block means "compare the columns I am
	 * looking at". Doing that with N calls to add() was wrong twice:
	 *
	 *  - add() keeps at most MAX_ADD entries and evicts the oldest
	 *    (`array_shift`), so a list that already held anything silently lost the
	 *    first posted product — the viewed one — and the comparison page showed
	 *    a set the table never displayed;
	 *  - a loop that fails halfway leaves a random combination behind.
	 *
	 * One atomic request makes the result deterministic: the viewed product
	 * first, then every compared column, in order. Products from different
	 * categories are fine — the comparison page groups columns into per-category
	 * sections (`compare_sections`) anyway.
	 *
	 * @return void
	 */
	public function replace() {
		$this->load->language('product/compare');

		$json = array('success' => false);

		if (!$this->compareEnabled()) {
			$json['error'] = $this->language->get('error_disabled');

			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));

			return;
		}

		if (!$this->validateCsrf()) {
			$json['error'] = $this->language->get('error_csrf');

			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode($json));

			return;
		}

		$this->load->model('catalog/product');

		$posted = $this->request->post['product_ids'] ?? array();

		if (!is_array($posted)) {
			$posted = explode(',', (string)$posted);
		}

		$keys = array();

		foreach ($posted as $value) {
			// The comparison block sends the viewed column as `product_id:variant_id`
			// (the same key format add() has always used), so the whole list can be
			// replaced without losing the selected variant.
			$parsed = $this->parseCompareKey((string)$value);
			$product_id = $parsed['product_id'];
			$variant_id = $parsed['variant_id'];

			if ($product_id <= 0) {
				continue;
			}

			$key = $this->buildCompareKey($product_id, $variant_id);

			if (in_array($key, $keys, true)) {
				continue;
			}

			// Only products that are actually purchasable/visible may enter the
			// list; a stale id in the table must not break the whole action.
			if (!$this->model_catalog_product->getProduct($product_id)) {
				continue;
			}

			if ($variant_id > 0 && !$this->isValidVariant($product_id, $variant_id)) {
				continue;
			}

			$keys[] = $key;

			if (count($keys) >= self::MAX_COMPARE) {
				break;
			}
		}

		if (!$keys) {
			$json['error'] = $this->language->get('error_not_found');

			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));

			return;
		}

		$this->session->data['compare'] = $keys;

		$json['success'] = true;
		$json['total'] = count($keys);
		$json['ids'] = $keys;

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
	}

	public function remove() {
		$this->load->language('product/compare');
		$this->load->helper('plural');

		$json = array();

		if (!$this->compareEnabled()) {
			$json['error'] = $this->language->get('error_disabled');

			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (!$this->validateCsrf()) {
			$json['error'] = $this->language->get('error_csrf');

			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (isset($this->request->post['product_id'])) {
			$product_id = (int)$this->request->post['product_id'];
		} else {
			$product_id = 0;
		}

		if (isset($this->request->post['variant_id'])) {
			$variant_id = (int)$this->request->post['variant_id'];
		} else {
			$variant_id = 0;
		}

		if (!isset($this->session->data['compare'])) {
			$this->session->data['compare'] = array();
		}

		$key = $this->buildCompareKey($product_id, $variant_id);

		$found_key = array_search($key, $this->session->data['compare']);

		if ($found_key !== false) {
			unset($this->session->data['compare'][$found_key]);

			$this->load->model('catalog/product');
			$product_info = $this->model_catalog_product->getProduct($product_id);

			if ($product_info) {
				$json['success'] = sprintf($this->language->get('text_remove'), $this->url->link('product/product', 'product_id=' . $product_id), $product_info['name'], $this->url->link('product/compare'));
			}
		}

		$json['total'] = count($this->session->data['compare']);

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function isValidVariant($product_id, $variant_id) {
		$variant_id = (int)$variant_id;

		if ($variant_id <= 0) {
			return true;
		}

		$pc = new ProductConfigurable($this->registry);
		$variant = $pc->getVariant($variant_id);

		if (empty($variant) || (int)$variant['status'] !== 1) {
			return false;
		}

		return (int)$variant['product_id'] === (int)$product_id;
	}
}
