<?php
class ControllerProductProduct extends Controller {
	private $error = array();

	public function index() {
		$price_presenter = new \Dockercart\Catalog\PricePresenter($this->registry);
		$this->load->language('product/product');
		$this->load->language('product/reviews');

		$data['breadcrumbs'] = array();
		$data['current_category_id'] = 0;

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/home')
		);

		$this->load->model('catalog/category');

		if (isset($this->request->get['path'])) {
			$path = '';

			$parts = explode('_', (string)$this->request->get['path']);

			// For each part in path, add breadcrumb (bulk)
			$path_ids = array_map('intval', $parts);
			$categories_by_id = $this->model_catalog_category->getCategoriesByIds($path_ids);
			foreach ($path_ids as $path_id) {
				if (!$path) {
					$path = $path_id;
				} else {
					$path .= '_' . $path_id;
				}

				$category_info = isset($categories_by_id[$path_id]) ? $categories_by_id[$path_id] : null;

				if ($category_info) {
					$breadcrumb_text = $category_info['name'];
					$breadcrumb_href = $this->url->link('product/category', 'path=' . $path);

					// Check if this breadcrumb already exists to avoid duplicates
					$breadcrumb_exists = false;
					foreach ($data['breadcrumbs'] as $bc) {
						if ($bc['text'] === $breadcrumb_text && $bc['href'] === $breadcrumb_href) {
							$breadcrumb_exists = true;
							break;
						}
					}

					if (!$breadcrumb_exists) {
						$data['breadcrumbs'][] = array(
							'text' => $breadcrumb_text,
							'href' => $breadcrumb_href
						);
					}

					$data['current_category_id'] = $path_id;
				}
			}
		}

		$this->load->model('catalog/manufacturer');

		if (isset($this->request->get['manufacturer_id'])) {
			// The list crumb links to the A-Z page `config_manufacturer_status`
			// may have hidden (default on, missing key = on); the brand crumb
			// below it still describes the product's brand page.
			$manufacturer_status = $this->config->get('config_manufacturer_status');

			if ($manufacturer_status === null || (int)$manufacturer_status > 0) {
				$data['breadcrumbs'][] = array(
					'text' => $this->language->get('text_brand'),
					'href' => $this->url->link('product/manufacturer')
				);
			}

			$url = '';

			if (isset($this->request->get['sort'])) {
				$url .= '&sort=' . $this->request->get['sort'];
			}

			if (isset($this->request->get['order'])) {
				$url .= '&order=' . $this->request->get['order'];
			}

			if (isset($this->request->get['page'])) {
				$url .= '&page=' . $this->request->get['page'];
			}

			if (isset($this->request->get['limit'])) {
				$url .= '&limit=' . $this->request->get['limit'];
			}

			$manufacturer_info = $this->model_catalog_manufacturer->getManufacturer($this->request->get['manufacturer_id']);

			if ($manufacturer_info) {
				$data['breadcrumbs'][] = array(
					'text' => $manufacturer_info['name'],
					'href' => $this->url->link('product/manufacturer/info', 'manufacturer_id=' . $this->request->get['manufacturer_id'] . $url)
				);
			}
		}

		if (isset($this->request->get['search']) || isset($this->request->get['tag'])) {
			$url = '';

			if (isset($this->request->get['search'])) {
				$url .= '&search=' . $this->request->get['search'];
			}

			if (isset($this->request->get['tag'])) {
				$url .= '&tag=' . urlencode(html_entity_decode(trim($this->request->get['tag']), ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['description'])) {
				$url .= '&description=' . $this->request->get['description'];
			}

			if (isset($this->request->get['category_id'])) {
				$url .= '&category_id=' . $this->request->get['category_id'];
			}

			if (isset($this->request->get['sub_category'])) {
				$url .= '&sub_category=' . $this->request->get['sub_category'];
			}

			if (isset($this->request->get['sort'])) {
				$url .= '&sort=' . $this->request->get['sort'];
			}

			if (isset($this->request->get['order'])) {
				$url .= '&order=' . $this->request->get['order'];
			}

			if (isset($this->request->get['page'])) {
				$url .= '&page=' . $this->request->get['page'];
			}

			if (isset($this->request->get['limit'])) {
				$url .= '&limit=' . $this->request->get['limit'];
			}

			$data['breadcrumbs'][] = array(
				'text' => $this->language->get('text_search'),
				'href' => $this->url->link('product/search', $url)
			);
		}

		if (isset($this->request->get['product_id'])) {
			$product_id = (int)$this->request->get['product_id'];
		} else {
			$product_id = 0;
		}

		$this->load->model('catalog/product');

		$product_info = $this->model_catalog_product->getProduct($product_id);

		// If path is provided but the product does not belong to any of the
		// categories in the path, ignore the path instead of refusing to show
		// the product page. This allows direct links with irrelevant `path`
		// parameters to still open the product.
		if (isset($this->request->get['path'])) {
			$parts = explode('_', (string)$this->request->get['path']);

			if (empty($this->model_catalog_product->checkProductCategory($product_id, $parts))) {
				// Do not clear $product_info (which would cause a 404).
				// Remove the invalid path so breadcrumbs/url building won't use it.
				unset($this->request->get['path']);
				// Reset breadcrumbs to just the home link to avoid duplicates
				$data['breadcrumbs'] = array(
					array(
						'text' => $this->language->get('text_home'),
						'href' => $this->url->link('common/home')
					)
				);
			}
		}

		//check product page open from manufacturer page
		if (isset($this->request->get['manufacturer_id']) && !empty($product_info)) {
			if($product_info['manufacturer_id'] !=  $this->request->get['manufacturer_id']) {
				$product_info = array();
			}
		}

		if ($product_info) {
			// Wishlist store toggle (Settings -> Store -> Option, on by default):
			// skip the wishlist read entirely when it is switched off.
			$wishlist_status = $this->config->get('config_wishlist_status');
			$data['wishlist_status'] = $wishlist_status === null ? 1 : (int)$wishlist_status;

			$wishlist_ids = array();
			if (!empty($data['wishlist_status']) && $this->customer->isLogged()) {
				$this->load->model('account/wishlist');
				foreach ($this->model_account_wishlist->getWishlist() as $w) {
					$wishlist_ids[] = (int)$w['variant_id'] > 0 ? (int)$w['product_id'] . ':' . (int)$w['variant_id'] : (string)(int)$w['product_id'];
				}
			} elseif (!empty($data['wishlist_status']) && isset($this->session->data['wishlist'])) {
				$wishlist_ids = array_map('strval', $this->session->data['wishlist']);
			}

			$url = '';

			if (isset($this->request->get['path'])) {
				$url .= '&path=' . $this->request->get['path'];
			} else {
				// If no path provided, try main_category_id first, then first category
				$first_category_id = 0;

				if (!empty($product_info['main_category_id']) && (int)$product_info['main_category_id'] > 0) {
					$first_category_id = (int)$product_info['main_category_id'];
				} else {
					$product_categories = $this->model_catalog_product->getCategories($product_id);
					if (!empty($product_categories)) {
						$first_category_id = $product_categories[0]['category_id'];
					}
				}

				if ($first_category_id > 0) {
					$category_path = $this->getCategoryPath($first_category_id);

					if ($category_path) {
						$this->request->get['path'] = $category_path;
						$url .= '&path=' . $category_path;

						// Rebuild breadcrumbs with category path (bulk)
						$path = '';
						$path_parts = explode('_', $category_path);
						$path_ids = array_map('intval', $path_parts);
						$categories_by_id = $this->model_catalog_category->getCategoriesByIds($path_ids);

						foreach ($path_ids as $path_id) {
							if (!$path) {
								$path = $path_id;
							} else {
								$path .= '_' . $path_id;
							}

							$category_info = isset($categories_by_id[$path_id]) ? $categories_by_id[$path_id] : null;

							if ($category_info) {
								// Check if this breadcrumb already exists to avoid duplicates
								$breadcrumb_text = $category_info['name'];
								$breadcrumb_href = $this->url->link('product/category', 'path=' . $path);
								$breadcrumb_exists = false;

								foreach ($data['breadcrumbs'] as $bc) {
									if ($bc['text'] === $breadcrumb_text && $bc['href'] === $breadcrumb_href) {
										$breadcrumb_exists = true;
										break;
									}
								}

								if (!$breadcrumb_exists) {
									$data['breadcrumbs'][] = array(
										'text' => $breadcrumb_text,
										'href' => $breadcrumb_href
									);
								}

								$data['current_category_id'] = $path_id;
							}
						}
					}
				}
			}

			if (isset($this->request->get['filter'])) {
				$url .= '&filter=' . $this->request->get['filter'];
			}

			if (isset($this->request->get['manufacturer_id'])) {
				$url .= '&manufacturer_id=' . $this->request->get['manufacturer_id'];
			}

			if (isset($this->request->get['search'])) {
				$url .= '&search=' . $this->request->get['search'];
			}

			if (isset($this->request->get['tag'])) {
				$url .= '&tag=' . urlencode(html_entity_decode(trim($this->request->get['tag']), ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['description'])) {
				$url .= '&description=' . $this->request->get['description'];
			}

			if (isset($this->request->get['category_id'])) {
				$url .= '&category_id=' . $this->request->get['category_id'];
			}

			if (isset($this->request->get['sub_category'])) {
				$url .= '&sub_category=' . $this->request->get['sub_category'];
			}

			if (isset($this->request->get['sort'])) {
				$url .= '&sort=' . $this->request->get['sort'];
			}

			if (isset($this->request->get['order'])) {
				$url .= '&order=' . $this->request->get['order'];
			}

			if (isset($this->request->get['page'])) {
				$url .= '&page=' . $this->request->get['page'];
			}

			if (isset($this->request->get['limit'])) {
				$url .= '&limit=' . $this->request->get['limit'];
			}

			$data['breadcrumbs'][] = array(
				'text' => $product_info['name'],
				'href' => ''
			);

			$this->document->setTitle($product_info['meta_title']);
			$this->document->setDescription($product_info['meta_description']);
			$this->document->setKeywords($product_info['meta_keyword']);
			$this->document->addLink($this->url->link('product/product', 'product_id=' . $product_id), 'canonical');

			$data['heading_title'] = $product_info['name'];
			$data['base_product_name'] = $product_info['name'];
			$data['text_instock'] = $this->language->get('text_instock');
			$data['text_preorder'] = $this->language->get('text_preorder');
			$data['text_out_of_stock'] = $this->language->get('text_out_of_stock');
			$data['config_stock_display'] = $this->config->get('config_stock_display');
			$data['base_meta_title'] = $product_info['meta_title'];

			$minimum_quantity = \Dockercart\Catalog\QuantityPolicy::minimum($product_info);

			$data['minimum'] = $this->formatQuantityValue($minimum_quantity);
			$data['text_minimum'] = sprintf($this->language->get('text_minimum'), $data['minimum']);

			$quantity_step = \Dockercart\Catalog\QuantityPolicy::step($product_info);

			$data['quantity_step'] = $this->formatQuantityValue($quantity_step);
			$data['text_quantity_step'] = sprintf($this->language->get('text_quantity_step'), $data['quantity_step']);
			$data['text_login'] = sprintf($this->language->get('text_login'), $this->url->link('account/login', '', true), $this->url->link('account/register', '', true));
			$data['tab_description'] = $this->language->get('tab_description');
			$data['tab_attribute'] = $this->language->get('tab_attribute');
			$data['tab_compare'] = $this->language->get('tab_compare');
			$data['tab_files'] = $this->language->get('tab_files');
			$data['text_attributes_show_more'] = $this->language->get('text_attributes_show_more');
			$data['text_attributes_show_less'] = $this->language->get('text_attributes_show_less');
			// Localized label for the image zoom hint
			$data['text_zoom'] = $this->language->get('text_zoom');
			// Localized hint for the 360° viewer
			$data['text_360_hint'] = $this->language->get('text_360_hint');
			$this->load->model('catalog/review');

			$data['tab_review'] = $this->language->get('tab_review');

			$data['product_id'] = $product_id;
			$data['schema_product_url'] = $this->url->link('product/product', 'product_id=' . $product_id);
			// Wishlist/compare state for the currently open variant (base = 0)
			$current_variant_id = isset($this->request->get['variant_id']) ? (int)$this->request->get['variant_id'] : 0;
			$wishlist_key = $current_variant_id > 0 ? $product_id . ':' . $current_variant_id : (string)$product_id;

			$data['in_wishlist'] = in_array($wishlist_key, $wishlist_ids) ? 1 : 0;

			// Compare store toggle (Settings -> Store -> Option, on by default):
			// the button is hidden in the template and the endpoint is blocked.
			$compare_status = $this->config->get('config_compare_status');

			$data['compare_status'] = $compare_status === null ? 1 : (int)$compare_status;

			$compare_keys = ($data['compare_status'] && isset($this->session->data['compare'])) ? array_map('strval', $this->session->data['compare']) : array();
			$data['in_compare'] = in_array($wishlist_key, $compare_keys) ? 1 : 0;

			// Build schema category from main_category_id or first assigned category
			$schema_category = '';
			$schema_category_id = !empty($product_info['main_category_id']) ? (int)$product_info['main_category_id'] : 0;

			if (!$schema_category_id) {
				$product_cats = $this->model_catalog_product->getCategories($product_id);
				if (!empty($product_cats)) {
					$schema_category_id = (int)$product_cats[0]['category_id'];
				}
			}

			if ($schema_category_id) {
				$this->load->model('catalog/category');
				$cat_parts = array();
				$current_id = $schema_category_id;
				$visited = array();

				while ($current_id && !in_array($current_id, $visited)) {
					$visited[] = $current_id;
					$cat_info = $this->model_catalog_category->getCategory($current_id);

					if ($cat_info) {
						$cat_parts[] = $cat_info['name'];
						$current_id = (int)$cat_info['parent_id'];

						if (!$current_id || $current_id === (int)$cat_info['category_id']) {
							break;
						}
					} else {
						break;
					}
				}

				if ($cat_parts) {
					$schema_category = implode(' > ', array_reverse($cat_parts));
				}
			}

			$data['schema_category'] = $schema_category;

			// Currency symbols for client-side formatting
			$display_currency = isset($this->session->data['currency']) ? $this->session->data['currency'] : $this->config->get('config_currency');
			$data['currency_symbol_left'] = $this->currency->getSymbolLeft($display_currency);
			$data['currency_symbol_right'] = $this->currency->getSymbolRight($display_currency);
			$data['currency_code'] = $display_currency;
			$data['currency_decimal_place'] = $this->currency->getDecimalPlace($display_currency);
			$data['config_symbol_left_space'] = (int)$this->config->get('config_symbol_left_space');
			$data['config_symbol_right_space'] = (int)$this->config->get('config_symbol_right_space');
			$data['manufacturer'] = $product_info['manufacturer'];
			$data['manufacturers'] = $this->url->link('product/manufacturer/info', 'manufacturer_id=' . $product_info['manufacturer_id']);
			$data['model'] = $product_info['model'];
			$data['reward'] = $product_info['reward'];
			$data['points'] = $product_info['points'];
			$data['description'] = html_entity_decode($product_info['description'], ENT_QUOTES, 'UTF-8');

			// Payment and shipping methods a customer can use for this product —
			// asked from the checkout model, so the product page and the checkout
			// cannot disagree about which extensions are available or what they
			// are called (the model applies the admin's display overrides).
			$this->load->model('catalog/product_method');

			$data['payment_methods'] = $this->model_catalog_product_method->getPaymentMethods($product_info);
			$data['shipping_methods'] = $this->model_catalog_product_method->getShippingMethods($product_info);
			$data['text_payment_methods'] = $this->language->get('text_payment_methods');
			$data['text_shipping_methods'] = $this->language->get('text_shipping_methods');

			// Advanced Description sections replace the classic copy in the
			// description tab when the product's mode is switched on; the classic
			// copy stays the search/card snippet source.
			$data['description_sections'] = \Dockercart\Description\View::sections($this->registry, 'product', (int)$this->request->get['product_id'], $product_info);

			// Reservation-aware "in stock" figure: active checkout holds of
			// other buyers (their sessions) are subtracted, so the badge never
			// promises stock that is locked in a checkout flow.
			$display_quantity = (float)$product_info['quantity'];
			$stock_reservation = new \DockercartStockReservation($this->registry);

			if ($stock_reservation->isEnabled()) {
				$reserved_qty = 0.0;
				$reserved_map = $stock_reservation->getReservedByProductIds([(int)$product_info['product_id']]);

				if (!empty($product_info['is_configurable']) && !empty($product_info['default_variant_id'])) {
					// The page shows the default variant's stock: only its
					// own holds count.
					$reserved_qty = (float)($reserved_map[(int)$product_info['product_id'] . ':' . (int)$product_info['default_variant_id']] ?? 0);
				} else {
					foreach ($reserved_map as $key => $qty) {
						if ((int)strtok($key, ':') === (int)$product_info['product_id']) {
							$reserved_qty += (float)$qty;
						}
					}
				}

				$display_quantity = max(0.0, $display_quantity - $reserved_qty);
			}

			// Availability is the presenter's decision (docs §29) — only the quantity
			// is local, because the badge must not promise stock locked in other
			// buyers' checkouts (adjusted above).
			$stock_state = \Dockercart\Catalog\PricePresenter::stockState(
				$product_info,
				(float)$display_quantity,
				(bool)$this->config->get('config_stock_display')
			);

			$data['stock'] = \Dockercart\Catalog\PricePresenter::stockLabel($stock_state, array(
				'text_instock'      => $this->language->get('text_instock'),
				'text_preorder'     => $this->language->get('text_preorder'),
				'text_out_of_stock' => $this->language->get('text_out_of_stock'),
			), (float)$display_quantity);

			// "In stock" label for the JS variant switcher
			$data['stock_status_instock'] = $this->language->get('text_instock');

			$data['is_in_stock'] = \Dockercart\Catalog\PricePresenter::isBuyable($stock_state);
			$data['is_preorder'] = $stock_state === \Dockercart\Catalog\PricePresenter::STOCK_PREORDER;

			$data['is_discontinued'] = !empty($product_info['discontinued'])
				&& (float)$product_info['quantity'] <= 0
				&& (empty($product_info['is_configurable']) || (int)($product_info['variants_in_stock'] ?? 0) === 0);
			$data['text_discontinued'] = $this->language->get('text_discontinued');

			// Warehouse availability (multi-warehouse feature).
			$data['warehouse_enabled'] = (bool)$this->config->get('config_warehouse_enabled');

			if ($data['warehouse_enabled'] && ($this->config->get('config_warehouse_stock_display') || $this->config->get('config_warehouse_show_pickup'))) {
				$warehouse = new \DockercartWarehouse($this->registry);

				if (!empty($product_info['is_configurable']) && !empty($product_info['default_variant_id'])) {
					$warehouse_variant_id = (int)$product_info['default_variant_id'];
				} else {
					$warehouse_variant_id = 0;
				}

				$data['warehouse_stock'] = [];

				foreach ($warehouse->getWarehouses() as $wh) {
					$available = $warehouse->getAvailableForLine((int)$product_info['product_id'], $warehouse_variant_id, (int)$wh['warehouse_id']);

					$unlimited = $available >= PHP_FLOAT_MAX * 0.5;

					if ($wh['type'] === 'dropship') {
						// Advertise supplier sourcing only when the product
						// actually has an unlimited/stocked row here AND
						// dropship checkout is enabled — otherwise the line
						// can never be fulfilled from this warehouse.
						if ((!$unlimited && $available <= 0) || !$this->config->get('config_warehouse_dropship_checkout')) {
							continue;
						}

						$display_name = sprintf($this->language->get('text_warehouse_dropship'), (int)$wh['warehouse_id']);
					} else {
						$display_name = (string)$wh['name'];
					}

					$data['warehouse_stock'][] = [
						'warehouse_id' => (int)$wh['warehouse_id'],
						'name' => $display_name,
						'type' => (string)$wh['type'],
						'quantity' => $unlimited ? null : (float)$available,
						'unlimited' => $unlimited,
						'lead_time' => (int)$wh['supplier_lead_time'],
						'allow_pickup' => (bool)$wh['allow_pickup'],
					];
				}

				$data['text_in_stock'] = $this->language->get('text_instock');
				$data['text_out_of_stock'] = $this->language->get('text_out_of_stock');
				$data['text_warehouse_available'] = $this->language->get('text_warehouse_available');
				$data['text_warehouse_pickup'] = $this->language->get('text_warehouse_pickup');
				$data['text_warehouse_lead'] = $this->language->get('text_warehouse_lead');
			}

			$this->load->model('tool/image');

			// Brand logo for the "all brand products" block
			$data['manufacturer_image'] = '';

			if (!empty($product_info['manufacturer_id'])) {
				$manufacturer_info = $this->model_catalog_manufacturer->getManufacturer($product_info['manufacturer_id']);

				if ($manufacturer_info && $manufacturer_info['image']) {
					$data['manufacturer_image'] = $this->model_tool_image->resize($manufacturer_info['image'], 80, 80);
				}
			}

			if ($product_info['image']) {
				$data['popup'] = ($this->request->server['HTTPS'] ? $this->config->get('config_ssl') : $this->config->get('config_url')) . 'image/' . $product_info['image'];
			} else {
				$data['popup'] = '';
			}

			if ($product_info['image']) {
				$image_size = @getimagesize(DIR_IMAGE . $product_info['image']);
				if ($image_size && $image_size[0] > 0 && $image_size[1] > 0) {
					$ratio = $image_size[1] / $image_size[0];
					if ($ratio > 1.15) {
						$data['image_orientation'] = 'portrait';
					} elseif ($ratio < 0.85) {
						$data['image_orientation'] = 'landscape';
					} else {
						$data['image_orientation'] = 'square';
					}
				} else {
					$data['image_orientation'] = 'landscape';
				}

				$display_w = 640;
				$display_h = 480;
				if ($data['image_orientation'] === 'portrait') {
					$display_w = 480;
					$display_h = 640;
				} elseif ($data['image_orientation'] === 'square') {
					$display_w = 640;
					$display_h = 640;
				}

				$data['display'] = $this->model_tool_image->resize($product_info['image'], $display_w, $display_h);
				$data['thumb'] = $this->model_tool_image->resize($product_info['image'], $this->config->get('theme_' . $this->config->get('config_theme') . '_image_additional_width'), $this->config->get('theme_' . $this->config->get('config_theme') . '_image_additional_height'));
			} else {
				$data['display'] = '';
				$data['thumb'] = '';
				$data['image_orientation'] = 'landscape';
			}

			$data = array_merge($data, $this->buildMediaBlock($product_info, (int)$product_id));

			// The buy box takes its prices from PricePresenter: base currency, special,
			// tax, guest visibility and «цена по запросу» are decided there (docs §29).
			// The extra local values (`dc_base_price_value`, `you_save_amount`, the
			// sale timer) are derived from the numbers it exposes.
			$pricing = (new \Dockercart\Catalog\PricePresenter($this->registry))->present($product_info);
			$session_currency = $this->session->data['currency'];

			$data['price'] = $pricing['price'];
			$data['special'] = $pricing['special'];
			// Consumed by `common/partials/schema_product.twig`: structured data must
			// not advertise a price the storefront hides (docs §29).
			$data['schema_call_for_price'] = (bool)$pricing['call_for_price'];
			$data['you_save_amount'] = false;
			$data['discount_percent'] = 0;

			// The buy-box template wraps the whole price area in `{% if price %}` and
			// decides *inside* it whether to show the amount or the «цена по запросу»
			// control (`show_call_for_price`). So a request-only product still needs
			// the area to render — only a hidden price (guest, `config_customer_price`)
			// leaves it out.
			if ($data['price'] === false && !$pricing['price_hidden']) {
				$data['price'] = $this->currency->format($pricing['unit_price_taxed'], $session_currency);
			}

			// Amounts the theme reads as numbers (quantity stepper, payment scripts):
			// the charged amount and the original, both in the display currency.
			$data['dc_base_price_value'] = (float)$this->currency->format($pricing['unit_price_taxed'], $session_currency, '', false);
			$data['dc_full_price_value'] = (float)$this->currency->format($pricing['base_price_taxed'], $session_currency, '', false);

			if ($pricing['price'] !== false && $pricing['has_special'] && (float)$product_info['special'] < (float)$product_info['price']) {
				$data['you_save_amount'] = $this->currency->format(
					$pricing['base_price_taxed'] - $pricing['unit_price_taxed'],
					$session_currency
				);
				$data['discount_percent'] = $pricing['discount_percent'];
			}

			if ($data['price'] === false) {
				$data['dc_base_price_value'] = 0.0;
				$data['dc_full_price_value'] = 0.0;
			}

			// A visitor who may not see a price, and a «цена по запросу» product, must
			// not receive amounts in the page source either: variant/option price data
			// feeds JS datasets (`dc_variant_json`, `data-option-price`) and the tier
			// lists. The visible UI is gated by the template — this flag is the same
			// decision for the numbers behind it (docs §29).
			$prices_hidden = (bool)$pricing['price_hidden'] || (bool)$pricing['call_for_price'];

			// "Ex Tax" is only meaningful when the product actually has a tax
			// class; for tax-free products (tax_class_id = 0) the price already
			// has no tax, so the label would just echo the price back.
			// "Ex Tax" is only meaningful when the product actually has a tax
			// class; for tax-free products (tax_class_id = 0) the price already
			// has no tax, so the label would just echo the price back.
			if ($this->config->get('config_tax') && (int)$product_info['tax_class_id'] > 0) {
				$data['tax'] = $this->currency->format($pricing['unit_price'], $this->session->data['currency']);
			} else {
				$data['tax'] = false;
			}

			$discounts = array();

			// Configurable products price by variant — quantity discounts are
			// managed per variant, so product-level discounts must not apply.
			if (empty($product_info['is_configurable'])) {
				$discounts = $this->model_catalog_product->getProductDiscounts($product_id);
			}

			$data['discounts'] = array();

			// The customer pays the lower of the special price and the tiered
			// quantity discount. A discount tier that is not cheaper than the
			// price actually paid (the special beats it) is meaningless —
			// don't show it on the product page.
			$effective_unit_price = (float)$product_info['price'];

			foreach ($discounts as $discount) {
				$discount_price = $this->currency->convertProductPrice($discount['price'], isset($product_info['currency_id']) ? (int)$product_info['currency_id'] : 0);

				if ((float)$discount_price >= $effective_unit_price) {
					continue;
				}

				$data['discounts'][] = array(
					'quantity' => $discount['quantity'],
					'price'    => $this->currency->format($price_presenter->taxedAmount($discount_price, (int)$product_info['tax_class_id']), $this->session->data['currency'])
				);
			}

			$gifts_map = $this->model_catalog_product->getProductGiftsByIds(array((int)$product_id));
			$gifts = isset($gifts_map[(int)$product_id]) ? $gifts_map[(int)$product_id] : array();
			$gifts = $this->model_catalog_product->hydrateGiftVariants($gifts);

			$data['gifts'] = array();

			foreach ($gifts as $gift) {
				// Gift thumbnails are rendered at w-16 h-16 (64px, object-cover) by the
				// theme, so reuse the product-page additional-image size instead of the
				// thumb-size theme setting removed in dc4e2360 (no theme defines it now).
				$gift_image = $this->model_tool_image->resize(
					$gift['image'] ? $gift['image'] : 'placeholder.png',
					$this->config->get('theme_' . $this->config->get('config_theme') . '_image_additional_width'),
					$this->config->get('theme_' . $this->config->get('config_theme') . '_image_additional_height')
				);

				$data['gifts'][] = array(
					'gift_product_id'  => $gift['gift_product_id'],
					'name'             => $gift['name'],
					'image'            => $gift_image,
					'price'            => $this->currency->format($price_presenter->taxedAmount($this->currency->convertProductPrice($gift['price'], isset($gift['currency_id']) ? (int)$gift['currency_id'] : 0), (int)$product_info['tax_class_id']), $this->session->data['currency']),
					'price_zero'       => $this->currency->format(0, $this->session->data['currency']),
					'href'             => $this->url->link('product/product', 'product_id=' . $gift['gift_product_id']),
					'minimum_quantity' => (int)$gift['minimum_quantity']
				);
			}

			$data['text_gift'] = $this->language->get('text_gift');
			$data['text_gift_minimum'] = $this->language->get('text_gift_minimum');

			// BXGY rules for this product (as trigger)
			$bxgy_rules = $this->model_catalog_product->getProductBxgy($product_id);
			$data['bxgy_rules'] = array();

			$reward_ids = array();

			foreach ($bxgy_rules as $rule) {
				$reward_ids[] = (int)$rule['reward_product_id'];
			}

			$rewards_info = $reward_ids ? $this->model_catalog_product->getProductsByIds($reward_ids) : array();

			foreach ($bxgy_rules as $rule) {
				$reward_info = isset($rewards_info[(int)$rule['reward_product_id']]) ? $rewards_info[(int)$rule['reward_product_id']] : false;

				if (!$reward_info) {
					continue;
				}

				// BXGY reward thumbnails share the gift thumbnail treatment.
				$reward_image = $this->model_tool_image->resize(
					$reward_info['image'] ? $reward_info['image'] : 'placeholder.png',
					$this->config->get('theme_' . $this->config->get('config_theme') . '_image_additional_width'),
					$this->config->get('theme_' . $this->config->get('config_theme') . '_image_additional_height')
				);

				$original_price = (float)$reward_info['price'];

				if ($rule['discount_type'] === 'free') {
					$discounted_price = 0;
					$discount_text = $this->language->get('text_free');
				} else {
					$discounted_price = $original_price * (1 - (float)$rule['discount_value'] / 100);
					$discount_text = '-' . (int)$rule['discount_value'] . '%';
				}

				$data['bxgy_rules'][] = array(
					'reward_product_id' => $rule['reward_product_id'],
					'name'              => $reward_info['name'],
					'image'             => $reward_image,
					'original_price'    => $this->currency->format($price_presenter->taxedAmount($original_price, (int)$reward_info['tax_class_id']), $this->session->data['currency']),
					'discounted_price'  => $this->currency->format($price_presenter->taxedAmount($discounted_price, (int)$reward_info['tax_class_id']), $this->session->data['currency']),
					'discount_text'     => $discount_text,
					'trigger_quantity'  => (int)$rule['trigger_quantity'],
					'href'              => $this->url->link('product/product', 'product_id=' . $rule['reward_product_id']),
				);
			}

			$data['text_bxgy'] = $this->language->get('text_bxgy');
			$data['text_bxgy_discount'] = $this->language->get('text_bxgy_discount');
			$data['text_bxgy_trigger'] = $this->language->get('text_bxgy_trigger');
			$data['text_bxgy_trigger_pcs'] = $this->language->get('text_bxgy_trigger_pcs');
			$data['text_fbt'] = $this->language->get('text_fbt');

			$data['options'] = array();

			// The variant the page is showing, filled in by the configurable branch
			// below. Initialised here because the compare block at the end of the
			// action reads it for every product — a plain product has no variant,
			// and an undeclared variable there is a PHP warning on every page view.
			$selected_variant = array();

			// Map of option_id => product_option_value_id for every option value
			// that belongs to at least one ENABLED variant. Used to hide disabled
			// variant option values from the storefront entirely (mirrors how
			// disabled products are not shown).
			$enabled_variant_value_ids = array();

			if (!empty($product_info['is_configurable'])) {
				$enabled_variant_value_ids = $this->getEnabledVariantValueIds($product_id);
			}

			foreach ($this->model_catalog_product->getProductOptions($product_id) as $option) {
				$product_option_value_data = array();
				$is_configurable_axis = !empty($option['is_configurable_axis']);

				foreach ($option['product_option_value'] as $option_value) {
					if ($is_configurable_axis && !in_array((int)$option_value['product_option_value_id'], $enabled_variant_value_ids)) {
						// This option value is only used by disabled variants —
						// do not render it (same rule as disabled products).
						continue;
					}

					// An option adjustment is a **delta**, and it is taxed on percentage
					// rates only (`'P'`) — a fixed rate would be counted once per value.
					$option_amount = $price_presenter->taxedAmount(
						$this->currency->convertProductPrice($option_value['price'], isset($product_info['currency_id']) ? (int)$product_info['currency_id'] : 0),
						(int)$product_info['tax_class_id'],
						'P'
					);

					if (\Dockercart\Catalog\PricePresenter::isVisible($this->customer->isLogged(), $this->config->get('config_customer_price'))) {
						$price = $this->currency->format($option_amount, $this->session->data['currency']);
					} else {
						$price = false;
					}

				$product_option_value_data[] = array(
					'product_option_value_id' => $option_value['product_option_value_id'],
					'option_value_id'         => $option_value['option_value_id'],
					'name'                    => $option_value['name'],
					'color_code'              => $option_value['color_code'],
					'price'                   => $price,
					// A hidden amount stays 0 in the dataset too — `data-option-price` is
					// the JS's copy of this number.
					'price_value'             => $prices_hidden ? 0.0 : (float)$this->currency->format($option_amount, $this->session->data['currency'], '', false),
					'price_prefix'            => $option_value['price_prefix'],
				'is_hit'                  => !empty($option_value['is_hit']),
				);
		}

			if (empty($product_option_value_data)) {
				// All values of a configurable axis belong to disabled variants:
				// hide the whole axis block.
				continue;
			}

			$data['options'][] = array(
					'product_option_id'    => $option['product_option_id'],
					'product_option_value' => $product_option_value_data,
					'option_id'            => $option['option_id'],
					'name'                 => $option['name'],
					'type'                 => $option['type'],
					'value'                => $option['value'],
					'required'             => $option['required'],
					'show_option_price'    => $option['show_option_price'],
					'is_configurable_axis' => $is_configurable_axis
				);
			}

			if (!empty($product_info['is_configurable'])) {
				$pc = new ProductConfigurable($this->registry);

				$configurable = $pc->getConfigurable($product_id);
				$variants = $pc->getVariants($product_id);
				$axes = $pc->getConfigurableOptions($product_id);
				$default_variant = !empty($configurable['default_variant_id']) ? $pc->getVariant($configurable['default_variant_id']) : array();

				// Единый калькулятор цены вариантов (та же формула, что в
				// корзине и админке заказов): цена/спеццена варианта для каждого
				// варианта — одним bulk-расчётом. Цикл calculate() стоил ~8
				// запросов на вариант (спеццена, группа, тир, reward, сам
				// вариант); calculateVariants() читает те же данные картами на
				// весь товар и переиспользует строки из getVariants().
				$variant_calculator = new ProductPricingCalculator($this->registry);
				$variant_pricing = $variant_calculator->calculateVariants((int)$product_id, $variants);

				// Disabled variants are already excluded by getVariants()
				// (the library filters status = 1 at the source).

				if (!empty($default_variant) && empty($default_variant['status'])) {
					$default_variant = array();
				}

				// If ?variant_id matches the default variant, 301 redirect to clean product URL
				$variant_from_url = isset($this->request->get['variant_id']) ? (int)$this->request->get['variant_id'] : 0;
				if ($variant_from_url && !empty($configurable['default_variant_id']) && (int)$configurable['default_variant_id'] === $variant_from_url) {
					$clean_url = $this->url->link('product/product', 'product_id=' . $product_id);
					$this->response->redirect($clean_url, 301);
					exit();
				}

				$axis_option_ids = array_column($axes, 'option_id');
				$formatted_axes = array();

				if (!empty($axis_option_ids)) {
					$po_query = $this->db->query("SELECT product_option_id, option_id FROM " . DB_PREFIX . "product_option WHERE product_id = '" . (int)$product_id . "' AND option_id IN (" . implode(',', array_map('intval', $axis_option_ids)) . ")");
					$po_map = array();
					$po_ids = array();

					foreach ($po_query->rows as $row) {
						$po_map[(int)$row['option_id']] = (int)$row['product_option_id'];
						$po_ids[] = (int)$row['product_option_id'];
					}

					$pov_map = array();

					if (!empty($po_ids)) {
						$pov_query = $this->db->query("SELECT product_option_value_id, option_value_id, product_option_id FROM " . DB_PREFIX . "product_option_value WHERE product_option_id IN (" . implode(',', $po_ids) . ")");
						foreach ($pov_query->rows as $row) {
							$pid = (int)$row['product_option_id'];
							$ov_id = (int)$row['option_value_id'];
							$pov_id = (int)$row['product_option_value_id'];
							$pov_map[$pid][$ov_id] = $pov_id;
						}
					}

					foreach ($axes as $axe) {
						$oid = (int)$axe['option_id'];
						$pid = isset($po_map[$oid]) ? $po_map[$oid] : 0;

						$formatted_axes[] = array(
							'option_id' => $oid,
							'po_id'     => $pid,
							'name'      => $axe['name'],
							'type'      => $axe['type'],
							'pov_map'   => isset($pov_map[$pid]) ? $pov_map[$pid] : new stdClass(),
						);
					}
				}

			$tax_class_id = (int)$product_info['tax_class_id'];
			$tax = $this->config->get('config_tax');
			$currency_code = isset($this->session->data['currency']) ? $this->session->data['currency'] : $this->config->get('config_currency');
			$customer_group_id = (int)$this->config->get('config_customer_group_id');
			$product_currency_id = isset($product_info['currency_id']) ? (int)$product_info['currency_id'] : 0;

			// Global customer group discount/markup (percent). Applied to the raw
			// variant prices the same way normalizeProductRow() applies it to
			// plain products, so the product page and the cart agree.
			$cg_discount = (float)$this->config->get('config_customer_group_discount');
			$cg_markup = (float)$this->config->get('config_customer_group_markup');

			if ($cg_discount > 0) {
				$cg_multiplier = (100 - $cg_discount) / 100;
			} elseif ($cg_markup > 0) {
				$cg_multiplier = (100 + $cg_markup) / 100;
			} else {
				$cg_multiplier = 1.0;
			}

			$variant_discounts = $pc->getVariantsDiscounts($product_id);

			foreach ($variants as &$variant) {
				// Цена/спеццена варианта — из единого калькулятора (та же
				// формула, что в корзине и админке заказов).
				$vp = isset($variant_pricing[(int)$variant['variant_id']]) ? $variant_pricing[(int)$variant['variant_id']] : null;

				$variant['discounts'] = array();

				// The customer pays the lower of the special price and the
				// tiered quantity discount. A tier that is not cheaper than
				// the price actually paid is meaningless — don't show it.
				$variant_unit_price = ($vp !== null && (float)$vp['price'] > 0) ? (float)$vp['price'] : null;

				if (isset($variant_discounts[(int)$variant['variant_id']])) {
					foreach ($variant_discounts[(int)$variant['variant_id']] as $vd) {
						if ((int)$vd['customer_group_id'] !== $customer_group_id) {
							continue;
						}

						if (!(($vd['date_start'] === '0000-00-00' || $vd['date_start'] < date('Y-m-d H:i:s')) && ($vd['date_end'] === '0000-00-00' || $vd['date_end'] > date('Y-m-d H:i:s')))) {
							continue;
						}

						if ($variant_unit_price !== null && (float)$vd['price'] * $cg_multiplier >= $variant_unit_price) {
							continue;
						}

						$variant['discounts'][] = array(
							'quantity'    => (int)$vd['quantity'],
							'price'       => $this->currency->format($price_presenter->taxedAmount($this->currency->convertProductPrice((float)$vd['price'] * $cg_multiplier, $product_currency_id), $tax_class_id), $this->session->data['currency']),
							'price_value' => (float)$this->currency->format($price_presenter->taxedAmount($this->currency->convertProductPrice((float)$vd['price'] * $cg_multiplier, $product_currency_id), $tax_class_id), $this->session->data['currency'], '', false)
						);
					}
				}

				if ($vp !== null) {
					$variant['price'] = (float)$this->currency->convertProductPrice($vp['price'], $product_currency_id);
					$variant['special_from'] = (float)$this->currency->convertProductPrice($vp['base_price'], $product_currency_id);
					// End date of the active special for this variant (0 = none).
					// Drives the per-variant sale timer on the storefront.
					$variant['special_date_end'] = (int)($vp['special_date_end'] ?? 0);

					if ($vp['special'] !== null) {
						$variant['special'] = (float)$this->currency->convertProductPrice($vp['special'], $product_currency_id);
					} else {
						unset($variant['special']);
					}
				}

				// Variant tax (formatted string for display) — computed from the
				// raw (pre-tax) price/special, before the values below are
				// converted to tax-included display numbers. Only for products
				// that actually carry a tax class: for tax-free products the
				// "Ex Tax" label would just echo the price back.
				$variant['tax_text'] = '';
				if ($this->config->get('config_tax') && $tax_class_id > 0) {
					$tax_price_for_variant = isset($variant['special']) ? (float)$variant['special'] : (float)$variant['price'];
					$variant['tax_text'] = $this->currency->format(
						$tax_price_for_variant,
						$this->session->data['currency']
					);
				}

				if (isset($variant['price']) && $variant['price'] !== '') {
					$variant['price'] = (float)$this->currency->format(
						$price_presenter->taxedAmount((float)$variant['price'], $tax_class_id),
						$currency_code, '', false
					);
				}

				if (isset($variant['special'])) {
					$variant['special'] = (float)$this->currency->format(
						$price_presenter->taxedAmount((float)$variant['special'], $tax_class_id),
						$currency_code, '', false
					);
					$variant['special_from'] = (float)$this->currency->format(
						$price_presenter->taxedAmount((float)$variant['special_from'], $tax_class_id),
						$currency_code, '', false
					);
				}
			}
			unset($variant);

			if (!empty($default_variant)) {
				// Цена/спеццена дефолтного варианта — из единого калькулятора
				// (та же формула, что в корзине и админке заказов).
				$dvp = isset($variant_pricing[(int)$default_variant['variant_id']]) ? $variant_pricing[(int)$default_variant['variant_id']] : null;

				if ($dvp !== null) {
					$default_variant['price'] = (float)$this->currency->convertProductPrice($dvp['price'], $product_currency_id);
					$default_variant['special_from'] = (float)$this->currency->convertProductPrice($dvp['base_price'], $product_currency_id);

					if ($dvp['special'] !== null) {
						$default_variant['special'] = (float)$this->currency->convertProductPrice($dvp['special'], $product_currency_id);
					} else {
						unset($default_variant['special']);
					}
				} elseif (!is_null($product_info['special']) && (float)$product_info['special'] >= 0) {
					// The default variant carries the product's own price, so the
					// product-level special applies to it as well. The product
					// info from the model is already in the base currency.
					$default_variant['special'] = (float)$product_info['special'];
					$default_variant['price'] = (float)$this->currency->convertProductPrice($default_variant['price'], $product_currency_id);
					$default_variant['special_from'] = (float)$default_variant['price'];
				}

				$default_variant['discounts'] = array();

				// A tier not cheaper than the price the customer actually
				// pays for the default variant (special included) is
				// meaningless — don't show it.
				if ($dvp !== null && (float)$dvp['price'] > 0) {
					$default_unit_price = (float)$dvp['price'];
				} elseif (isset($default_variant['special']) && (float)$default_variant['special'] > 0) {
					$default_unit_price = (float)$default_variant['special'];
				} else {
					$default_unit_price = null;
				}

				if (isset($variant_discounts[(int)$default_variant['variant_id']])) {
					foreach ($variant_discounts[(int)$default_variant['variant_id']] as $vd) {
						if ((int)$vd['customer_group_id'] !== $customer_group_id) {
							continue;
						}

						if (!(($vd['date_start'] === '0000-00-00' || $vd['date_start'] < date('Y-m-d H:i:s')) && ($vd['date_end'] === '0000-00-00' || $vd['date_end'] > date('Y-m-d H:i:s')))) {
							continue;
						}

						if ($default_unit_price !== null && (float)$vd['price'] * $cg_multiplier >= $default_unit_price) {
							continue;
						}

						$default_variant['discounts'][] = array(
							'quantity'    => (int)$vd['quantity'],
							'price'       => $this->currency->format($price_presenter->taxedAmount($this->currency->convertProductPrice((float)$vd['price'] * $cg_multiplier, $product_currency_id), $tax_class_id), $this->session->data['currency']),
							'price_value' => (float)$this->currency->format($price_presenter->taxedAmount($this->currency->convertProductPrice((float)$vd['price'] * $cg_multiplier, $product_currency_id), $tax_class_id), $this->session->data['currency'], '', false)
						);
					}
				}

				if (isset($default_variant['price'])) {
					$default_variant['price'] = (float)$this->currency->format(
						$price_presenter->taxedAmount((float)$default_variant['price'], $tax_class_id),
						$currency_code, '', false
					);
				}

				if (isset($default_variant['special'])) {
					$default_variant['special'] = (float)$this->currency->format(
						$price_presenter->taxedAmount((float)$default_variant['special'], $tax_class_id),
						$currency_code, '', false
					);
					$default_variant['special_from'] = (float)$this->currency->format(
						$price_presenter->taxedAmount((float)$default_variant['special_from'], $tax_class_id),
						$currency_code, '', false
					);
				}

				// Keep the variants list in sync with the default variant (the
				// product-level special applies to it as well).
				foreach ($variants as &$variant) {
					if ((int)$variant['variant_id'] === (int)$default_variant['variant_id']) {
						if (isset($default_variant['special'])) {
							$variant['special'] = $default_variant['special'];
							$variant['special_from'] = $default_variant['special_from'];
						} else {
							unset($variant['special'], $variant['special_from']);
						}
						break;
					}
				}
				unset($variant);
			}

				$data['is_configurable'] = true;

				// Same decision for the numbers behind the UI: a visitor who may not see a
				// price (or a «цена по запросу» product) gets no amounts in the matrix that
				// the variant switcher reads (`dc_variant_json`). Keys keep their shape —
				// the JS treats 0/[] as "nothing to show" — so switching variants still
				// works where there is no price to switch.
				if ($prices_hidden) {
					foreach ($variants as &$variant) {
						$variant = $this->withoutVariantPrices($variant);
					}
					unset($variant);

					if (!empty($default_variant)) {
						$default_variant = $this->withoutVariantPrices($default_variant);
					}
				}

				$data['dc_variant_json'] = json_encode(array(
					'axes'               => $formatted_axes,
					'variants'           => $variants,
					'default_variant_id' => (int)($configurable['default_variant_id'] ?? 0),
					'default_variant'    => $default_variant,
					'preorder'           => !empty($product_info['preorder']),
				));

				// Schema.org variant data
				$base_url = $this->request->server['HTTPS'] ? $this->config->get('config_ssl') : $this->config->get('config_url');
				$base_price_fallback = !empty($data['dc_base_price_value']) ? (float)$data['dc_base_price_value'] : null;
				$prices = array();
				$schema_variants = array();

				foreach ($variants as $v) {
					if (!$v['status']) continue;

					$v_price = isset($v['price']) && $v['price'] !== '' ? (float)$v['price'] : $base_price_fallback;
					if ($v_price !== null) $prices[] = $v_price;

					// Build variant name from option values (e.g., "Red, XL")
					$v_name_parts = array();
					if (!empty($v['values'])) {
						foreach ($v['values'] as $vv) {
							$v_name_parts[] = $vv['name'];
						}
					}

					$schema_variants[] = array(
						'variant_id'  => (int)$v['variant_id'],
						'name'        => implode(', ', $v_name_parts),
						'sku'         => $v['sku'],
						'price'       => $v_price,
						'image'       => $v['image'] ? $base_url . 'image/' . $v['image'] : '',
						'url'         => $this->url->link('product/product', 'product_id=' . $product_id . '&variant_id=' . (int)$v['variant_id']),
						'is_in_stock' => (int)$v['quantity'] > 0,
					);
				}

				$data['schema_variants'] = $schema_variants;

				$price_range = $pc->getAggregatedPriceRange($product_id, $customer_group_id);

				if ($price_range['min'] > 0 || $price_range['max'] > 0) {
					$data['schema_variant_low_price'] = (float)$this->currency->format(
						$price_presenter->taxedAmount($this->currency->convertProductPrice($price_range['min'], $product_currency_id), $tax_class_id),
						$currency_code, '', false
					);
					$data['schema_variant_high_price'] = (float)$this->currency->format(
						$price_presenter->taxedAmount($this->currency->convertProductPrice($price_range['max'], $product_currency_id), $tax_class_id),
						$currency_code, '', false
					);
				} else {
					$data['schema_variant_low_price'] = $prices ? min($prices) : null;
					$data['schema_variant_high_price'] = $prices ? max($prices) : null;
				}
				$data['schema_any_in_stock'] = !empty(array_filter(array_column($schema_variants, 'is_in_stock')));
				$data['schema_any_preorder'] = !empty($product_info['preorder']);

				/* ── Server-side variant pre-selection from URL ?variant_id ── */
				$variant_id_from_url = isset($this->request->get['variant_id']) ? (int)$this->request->get['variant_id'] : 0;
				$selected_variant = array();
				$variant_selected_pov_ids = array();

				// Try URL variant first, fall back to default variant
				if ($variant_id_from_url) {
					foreach ($variants as $v) {
						if ((int)$v['variant_id'] === $variant_id_from_url) {
							$selected_variant = $v;
							break;
						}
					}
				}

				if (empty($selected_variant) && !empty($default_variant)) {
					$selected_variant = $default_variant;
				}

				if (!empty($selected_variant)) {
					$data['variant_model'] = !empty($selected_variant['model']) ? $selected_variant['model'] : ($selected_variant['sku'] ?? '');
					if (!empty($selected_variant['values'])) {
						foreach ($selected_variant['values'] as $vv) {
							$ov_id = (int)$vv['option_value_id'];
							$oid = (int)$vv['option_id'];
							foreach ($formatted_axes as $axe) {
								if ((int)$axe['option_id'] === $oid) {
									$pov_id = isset($axe['pov_map'][$ov_id]) ? (int)$axe['pov_map'][$ov_id] : 0;
									if ($pov_id) {
										$variant_selected_pov_ids[$pov_id] = true;
									}
									break;
								}
							}
						}
					}
				}

				$data['variant_selected'] = !empty($variant_selected_pov_ids) ? array_keys($variant_selected_pov_ids) : array();
				$data['variant_id'] = !empty($selected_variant) ? (int)$selected_variant['variant_id'] : 0;

				// Override stock status based on selected variant — same rule, the
				// variant's quantity. The label follows it too, so a store showing
				// numbers shows the selected variant's stock, not the product's.
				if (!empty($selected_variant)) {
					$variant_stock_state = \Dockercart\Catalog\PricePresenter::stockState(
						$product_info,
						(float)$selected_variant['quantity'],
						(bool)$this->config->get('config_stock_display')
					);

					$data['is_in_stock'] = \Dockercart\Catalog\PricePresenter::isBuyable($variant_stock_state);
					$data['is_preorder'] = $variant_stock_state === \Dockercart\Catalog\PricePresenter::STOCK_PREORDER;

					$data['stock'] = \Dockercart\Catalog\PricePresenter::stockLabel($variant_stock_state, array(
						'text_instock'      => $this->language->get('text_instock'),
						'text_preorder'     => $this->language->get('text_preorder'),
						'text_out_of_stock' => $this->language->get('text_out_of_stock'),
					), (float)$selected_variant['quantity']);

					// Override heading and meta title with variant suffix
					if (!empty($selected_variant['values'])) {
						$attr_names = array();
						foreach ($selected_variant['values'] as $vv) {
							$attr_names[] = $vv['name'];
						}
						$suffix = implode(' / ', $attr_names);
						$data['heading_title'] .= ' — ' . $suffix;
						$this->document->setTitle($product_info['meta_title'] . ' — ' . $suffix);
						$this->document->setDescription($product_info['meta_description'] . ' — ' . $suffix);
					}
				}

				// Override base product price/SKU/image with selected variant's data
				if (!empty($selected_variant) && $data['price'] !== false) {
					if (isset($selected_variant['price']) && $selected_variant['price'] !== '' && (float)$selected_variant['price'] > 0) {
						// The selected variant's price/special here are ALREADY
						// tax-included display values (they were converted in the
						// variants loop above), so the product-level price must be
						// set from them directly — applying tax again would
						// double-charge it (e.g. 862 ₴ → 1 036 ₴).
						$sv_price = (float)$selected_variant['price'];
						// Full price stays the base for option adjustments; the price the
						// customer actually pays (the sale price when the variant is on
						// sale) is what option adjustments are applied on top of.
						$sv_base_price = $sv_price;

						// 0 is a real special (a free variant), not "no special".
						if (isset($selected_variant['special']) && (float)$selected_variant['special'] < $sv_price) {
							$sv_base_price = (float)$selected_variant['special'];
						}

						// The variant price is already the price the customer pays
						// (it includes the variant's own special). The full price
						// shown as the strikethrough base lives in special_from.
						$sv_full_price = isset($selected_variant['special_from']) && (float)$selected_variant['special_from'] > $sv_base_price
							? (float)$selected_variant['special_from']
							: $sv_price;

						$data['dc_base_price_value'] = $sv_base_price;
						$data['dc_full_price_value'] = $sv_full_price;
						// Variant prices above are already tax-included display
						// values (converted by Currency::format(..., false) in
						// the variants loop), so format them with rate 1 —
						// passing no rate would apply the currency value a
						// second time (e.g. 0.20 USD → $0.00).
						$data['price'] = $this->currency->format($sv_full_price, $this->session->data['currency'], 1);

						if (isset($selected_variant['special'])) {
							$sv_special = (float)$selected_variant['special'];
							$data['special'] = $this->currency->format($sv_special, $this->session->data['currency'], 1);
							$data['you_save_amount'] = $this->currency->format(
								$sv_full_price - $sv_special,
								$this->session->data['currency'],
								1
							);

							// Скидка выбранного варианта (спеццена против полной
							// цены) — общее правило с клампом 0..100, как у карточек
							// (оба значения уже с налогом, соотношение совпадает).
							$data['discount_percent'] = \Dockercart\Catalog\PricePresenter::discountPercent($sv_full_price, $sv_special);
						} else {
							// Variant without its own special: keep the product-level
							// special only for the default variant (the product's own
							// price), otherwise show the full variant price.
							if ((int)$selected_variant['variant_id'] === (int)($configurable['default_variant_id'] ?? 0)
								&& !is_null($product_info['special']) && (float)$product_info['special'] >= 0
								&& (float)$product_info['special'] < $sv_price) {
								$data['dc_base_price_value'] = (float)$this->currency->format(
									$price_presenter->taxedAmount((float)$product_info['special'], $tax_class_id),
									$this->session->data['currency'], '', false
								);
							} else {
								$data['special'] = false;
								$data['you_save_amount'] = false;
							}
						}

						if ($this->config->get('config_tax') && !empty($selected_variant['tax_text'])) {
							$data['tax'] = $selected_variant['tax_text'];
						}
					}
					if (!empty($selected_variant['model'])) {
						$data['variant_model'] = $selected_variant['model'];
					} elseif (!empty($selected_variant['sku'])) {
						$data['variant_model'] = $selected_variant['sku'];
					}
				}
			}

				// «Цена по запросу» wins over everything the buy box derived above:
				// the selected-variant block re-sets price/special/you-save from the
				// variant's own amounts, so this reset has to run *after* it — a
				// request-only product must never advertise a discount or a «you save»
				// amount. `price` itself stays truthy (the template needs the area to
				// render the request control) and structured data is gated separately
				// (`schema_call_for_price`, docs §29).
				if ($pricing['call_for_price']) {
					$data['special'] = false;
					$data['you_save_amount'] = false;
					$data['discount_percent'] = 0;
				}

				// Prevent a "flash" of unavailable option values: the server pre-hides
				// (class="hidden") every axis value that the JS matrix will disable on
				// init under the currently selected variant. This mirrors exactly what
				// updateAvailableOptions() does client-side, so the rendered HTML
				// matches the post-JS state from the first paint.
				$data['dc_axis_hidden_pov_ids'] = array();
				$data['dc_axis_oos_pov_ids'] = array();

				if (!empty($product_info['is_configurable']) && !empty($selected_variant)) {
					$selection_map = array();

					if (!empty($selected_variant['values'])) {
						foreach ($selected_variant['values'] as $vv) {
							$selection_map[(int)$vv['option_id']] = (int)$vv['option_value_id'];
						}
					}

					// Mirror of the client-side matrix: for each axis value, the set
					// of (other option_id:option_value_id) pairs that appear together
					// with it in at least one ENABLED variant. The client checks each
					// pair independently (not that all pairs live in one variant), so
					// the server must do the same or the first paint diverges.
					$compat_map = array();

					foreach ($formatted_axes as $axe) {
						$oid = (int)$axe['option_id'];

						foreach ($axe['pov_map'] as $ov_id => $pov_id) {
							$compat_map[$oid][(int)$ov_id] = array();
						}
					}

					foreach ($variants as $v) {
						if (empty($v['values'])) {
							continue;
						}

						$vpairs = array();

						foreach ($v['values'] as $vv) {
							$vpairs[(int)$vv['option_id']] = (int)$vv['option_value_id'];
						}

						foreach ($vpairs as $v_oid => $v_ov_id) {
							foreach ($vpairs as $other_oid => $other_ov_id) {
								if ($other_oid === $v_oid && $other_ov_id === $v_ov_id) {
									continue;
								}

								$compat_map[$v_oid][$v_ov_id][$other_oid . ':' . $other_ov_id] = true;
							}
						}
					}

					foreach ($formatted_axes as $axe) {
						$oid = (int)$axe['option_id'];

						foreach ($axe['pov_map'] as $ov_id => $pov_id) {
							$ov_id = (int)$ov_id;
							$pov_id = (int)$pov_id;

							// The selected value of this axis stays visible.
							if (isset($selection_map[$oid]) && $selection_map[$oid] === $ov_id) {
								continue;
							}

							// available: every pair of the current selection exists
							// in the compat set of this value (client isValueAvailable).
							$available = true;

							foreach ($selection_map as $sel_oid => $sel_ov_id) {
								if ((int)$sel_oid !== $oid) {
									$pair = (int)$sel_oid . ':' . (int)$sel_ov_id;

									if (!isset($compat_map[$oid][$ov_id][$pair])) {
										$available = false;
										break;
									}
								}
							}

							// has_stock: at least one enabled, in-stock (or preorder)
							// variant combines this value with the current selection.
							$has_stock = false;

							if ($available) {
								$pairs = array($oid . ':' . $ov_id);

								foreach ($selection_map as $sel_oid => $sel_ov_id) {
									if ((int)$sel_oid !== $oid) {
										$pairs[] = (int)$sel_oid . ':' . (int)$sel_ov_id;
									}
								}

								foreach ($variants as $v) {
									if ((float)$v['quantity'] <= 0 && empty($product_info['preorder'])) {
										continue;
									}

									$vpairs = array();

									if (!empty($v['values'])) {
										foreach ($v['values'] as $vv) {
											$vpairs[(int)$vv['option_id']] = (int)$vv['option_value_id'];
										}
									}

									$match = true;

									foreach ($pairs as $pair) {
										$parts = explode(':', $pair);
										$p_oid = (int)$parts[0];
										$p_ov_id = (int)$parts[1];

										if (!isset($vpairs[$p_oid]) || $vpairs[$p_oid] !== $p_ov_id) {
											$match = false;
											break;
										}
									}

									if ($match) {
										$has_stock = true;
										break;
									}
								}
							}

							if (!$available) {
								// No enabled variant pairs this value with the current
								// selection — hide it entirely.
								$data['dc_axis_hidden_pov_ids'][] = $pov_id;
							} elseif (!$has_stock) {
								// The combination exists but is out of stock —
								// render it struck through from the first paint.
								$data['dc_axis_oos_pov_ids'][] = $pov_id;
							}
						}
					}
				}

			if (!isset($data['minimum'])) {
				$data['minimum'] = 1;
			}

			$data['review_status'] = $this->config->get('config_review_status');

			if ($this->config->get('config_review_guest') || $this->customer->isLogged()) {
				$data['review_guest'] = true;
			} else {
				$data['review_guest'] = false;
			}

			if ($this->customer->isLogged()) {
				$data['customer_name'] = $this->customer->getFirstName() . '&nbsp;' . $this->customer->getLastName();
			} else {
				$data['customer_name'] = '';
			}

			$this->load->helper('plural');

			if ((int)$product_info['reviews'] > 0) {
				$data['reviews'] = review_count_label((int)$product_info['reviews'], $this->language->get('code'));
			} else {
				$data['reviews'] = $this->language->get('text_write');
			}

			// Aggregate rating summary (fractional, from the rating cache)
			$review_summary = $this->model_catalog_review->getProductRatingSummary($product_id);

			$data['rating'] = $review_summary['rating'];
			$data['rating_value'] = ReviewRating::format($review_summary['rating']);
			$data['rating_stars'] = ReviewRating::starComponents($review_summary['rating']);
			$data['review_count'] = $review_summary['review_count'];
			$data['rating_distribution'] = $review_summary['distribution'];
			$data['show_distribution'] = $this->config->get('config_review_show_distribution');
			$data['reviews_url'] = $this->url->link('product/reviews', 'product_id=' . $product_id);
			$data['review_ajax_url'] = $this->url->link('product/product/review', 'product_id=' . $product_id);
			$data['review_write_url'] = $this->url->link('product/product/write', 'product_id=' . $product_id);
			$data['text_no_reviews'] = $this->language->get('text_no_reviews');
			$data['text_review_media'] = $this->language->get('text_review_media');
			$data['text_review_video'] = $this->language->get('text_review_video');
			$data['text_view_image'] = $this->language->get('text_view_image');
			$data['text_close'] = $this->language->get('text_close');
			$data['text_previous_image'] = $this->language->get('text_previous_image');
			$data['text_next_image'] = $this->language->get('text_next_image');

			// Real reviews for schema.org markup
			$data['schema_reviews'] = $this->model_catalog_review->getReviewsForSchema($product_id, 5);

			// Review form data (criteria group + media settings)
			$this->load->model('catalog/review_criteria');

			$criteria_group = $this->model_catalog_review_criteria->getProductCriteriaGroup($product_id);
			$criteria = $criteria_group['criteria'];

			$data['review_criteria'] = $criteria;
			$data['has_rating_criteria'] = ReviewCriteria::hasRatingCriteria($criteria);
			$data['customer_logged'] = $this->customer->isLogged();
			$data['review_images_enabled'] = $this->config->get('config_review_images_enabled');
			$data['review_max_images'] = (int)$this->config->get('config_review_max_images');
			$data['review_video_enabled'] = $this->config->get('config_review_video_enabled');

			// UI language strings
			$data['text_model'] = $this->language->get('text_model');
			$data['text_delivery'] = $this->language->get('text_delivery');
			$data['text_delivery_desc'] = $this->language->get('text_delivery_desc');
			$data['text_warranty'] = $this->language->get('text_warranty');
			$data['text_warranty_desc'] = $this->language->get('text_warranty_desc');
			$data['text_returns'] = $this->language->get('text_returns');
			$data['text_returns_desc'] = $this->language->get('text_returns_desc');

			$product_feature_defaults = array(
				array(
					'icon' => 'truck',
					'title' => $this->language->get('text_delivery'),
					'text' => $this->language->get('text_delivery_desc'),
					'sort_order' => 0
				),
				array(
					'icon' => 'shield-check',
					'title' => $this->language->get('text_warranty'),
					'text' => $this->language->get('text_warranty_desc'),
					'sort_order' => 1
				),
				array(
					'icon' => 'refresh-ccw',
					'title' => $this->language->get('text_returns'),
					'text' => $this->language->get('text_returns_desc'),
					'sort_order' => 2
				)
			);
			// The theme's product-page feature cards are rendered under the real
			// payment and shipping methods by product.twig. Resolve the setting
			// here (with defaults) so custom templates can use it too.
			$data['product_features'] = $this->resolveThemeFeatures('dockercart_theme_product_features', $product_feature_defaults);

			// Messenger contact links (for product page under features)
			$server = ($this->request->server['HTTPS'] ?? '') ? HTTPS_SERVER : HTTP_SERVER;
			$data['messenger_links'] = array();
			for ($i = 1; $i <= 10; $i++) {
				$image = (string)$this->config->get('dockercart_theme_messenger_' . $i . '_image');
				$link  = trim((string)$this->config->get('dockercart_theme_messenger_' . $i . '_link'));
				$name  = trim((string)$this->config->get('dockercart_theme_messenger_' . $i . '_name'));
				$image_path = ltrim($image, '/');
				if ($image_path !== '') {
					$data['messenger_links'][] = array(
						'image' => $server . 'image/' . $image_path,
						'link'  => $link,
						'name'  => $name,
					);
				}
			}
			$fab_raw = $this->config->get('dockercart_theme_messenger_fab_status');
			$data['messenger_fab_status'] = ($fab_raw !== null && (int)$fab_raw === 1);

			// Call for price
			$data = array_merge($data, $this->callForPriceViewData());
			$data['call_for_price'] = !empty($product_info['call_for_price']);

			// Sale timers
			$sale_timer_raw = $this->config->get('dockercart_theme_sale_timer_status');
			$data['sale_timer_status'] = ($sale_timer_raw === null) ? 1 : (int)$sale_timer_raw;

			// End date of the active special for the SERVER-SELECTED variant.
			// The sale timer must only show for the price that is actually
			// displayed: for configurable products the product-level special
			// applies only to the default variant, so a non-default variant
			// without its own special shows no timer from the first paint (the
			// JS reveals it on switching). Plain products keep the product
			// special's end date as before.
			if (!empty($product_info['is_configurable'])) {
				$data['special_date_end'] = 0;

				if (!empty($product_info['special_date_end'])) {
					$is_default_selected = !empty($selected_variant)
						&& (int)$selected_variant['variant_id'] === (int)($configurable['default_variant_id'] ?? 0);

					if ($is_default_selected) {
						$data['special_date_end'] = (int)$product_info['special_date_end'];
					}
				}

				if ($data['sale_timer_status'] && !empty($selected_variant) && !empty($selected_variant['special_date_end'])) {
					$data['special_date_end'] = (int)$selected_variant['special_date_end'];
				}
			} else {
				$data['special_date_end'] = !empty($product_info['special_date_end']) ? (int)$product_info['special_date_end'] : 0;
			}
			$data['text_sale_ends_in'] = $this->language->get('text_sale_ends_in');
			$data['text_timer_days'] = $this->language->get('text_timer_days');
			$data['text_timer_hours'] = $this->language->get('text_timer_hours');
			$data['text_timer_minutes'] = $this->language->get('text_timer_minutes');
			$data['text_timer_seconds'] = $this->language->get('text_timer_seconds');

			$data['text_write_in_messenger'] = $this->language->get('text_write_in_messenger');
			$data['text_we_are_in_messengers'] = $this->language->get('text_we_are_in_messengers');
			$data['text_you_may_also_like'] = $this->language->get('text_you_may_also_like');
			$data['text_you_may_also_need'] = $this->language->get('text_you_may_also_need');
			$data['text_you_may_need_with_product'] = $this->language->get('text_you_may_need_with_product');
			$data['text_you_may_upgrade'] = $this->language->get('text_you_may_upgrade');
			$data['text_view_all'] = $this->language->get('text_view_all');
			$data['text_quick_view'] = $this->language->get('text_quick_view');
			$data['text_total'] = $this->language->get('text_total');
			$data['text_sale'] = $this->language->get('text_sale');
			$data['holiday_sale'] = isset($product_info['holiday_sale']) && is_array($product_info['holiday_sale']) ? $product_info['holiday_sale'] : null;
			$data['text_call_for_price'] = $this->language->get('text_call_for_price');
			$data['text_call_for_price_request'] = $this->language->get('text_call_for_price_request');

			// Captcha
			if ($this->config->get('captcha_' . $this->config->get('config_captcha') . '_status') && in_array('review', (array)$this->config->get('config_captcha_page'))) {
				$data['captcha'] = $this->load->controller('extension/captcha/' . $this->config->get('config_captcha'));
			} else {
				$data['captcha'] = '';
			}

			$data['share'] = $this->url->link('product/product', 'product_id=' . $product_id);

			$data['attribute_groups'] = $this->model_catalog_product->getProductAttributes($product_id);

			$data['product_related_categories'] = array();

			$this->load->model('catalog/category');
			$this->load->model('tool/image');

			$product_related_categories = $this->model_catalog_category->getProductRelatedCategories($product_id);

			foreach ($product_related_categories as $category) {
				$data['product_related_categories'][] = array(
					'category_id' => $category['category_id'],
					'name'        => $category['name'],
					'href'        => $this->url->link('product/category', 'path=' . (int)$category['category_id']),
					'thumb'       => $category['image'] ? $this->model_tool_image->resize($category['image'], 140, 140) : ''
				);
			}

			$data = $this->buildRelatedRail($data, (int)$product_id, $wishlist_ids);

			$data = $this->buildUpsellRail($data, (int)$product_id, $wishlist_ids);

			$data = $this->buildAccessoryRail($data, (int)$product_id, $wishlist_ids);

			$data = $this->buildFbtRail($data, (int)$product_id, $wishlist_ids);

			$data = $this->buildSimilarRail($data, $product_info, (int)$product_id);

			$data = $this->buildCompareBlock($data, $product_info, (int)$product_id, $pricing, $selected_variant);

		$data['tags'] = array();

		if ($product_info['tag']) {
			$tags = explode(',', $product_info['tag']);

			foreach ($tags as $tag) {
				$data['tags'][] = array(
					'tag'  => trim($tag),
					'href' => $this->url->link('product/search', 'tag=' . urlencode(html_entity_decode(trim($tag), ENT_QUOTES, 'UTF-8')))
				);
			}
		}

		$data['bundles'] = array();

		$bundle_lib = new ProductBundle($this->registry);
		$bundle_results = $bundle_lib->getBundlesByProduct($product_id, (int)$this->config->get('config_store_id'));

		$bundles = array();

		foreach ($bundle_results as $bundle) {
			// A configurable product without a pinned variant makes the whole
			// bundle invalid — hide it until the admin fixes the bundle.
			if (!empty($bundle_lib->findConfigurableWithoutVariant($bundle['bundle_id']))) {
				continue;
			}

			$bundle_products = $bundle_lib->getBundleProducts($bundle['bundle_id']);

			$bundle_product_ids = array();

			foreach ($bundle_products as $bp) {
				$bundle_product_ids[] = (int)$bp['product_id'];
			}

			$bundle_products_info = $bundle_product_ids ? $this->model_catalog_product->getProductsByIds($bundle_product_ids) : array();

			$products_data = array();
			$unit_total = 0.0;
			$cfp_products = array();
			$bundle_valid = true;
			$pc_bundle = new ProductConfigurable($this->registry);
			$calculator_bundle = new ProductPricingCalculator($this->registry);

			// Prices of every pinned variant in one bulk pass: the loop below
			// used calculate() per member (~8 queries each) for what is a
			// read-only price display. Same formula, same priceForLine().
			// A member that appears twice is left to calculate(): the bulk path
			// accumulates quantity per line, and a bundle card always prices a
			// member at quantity 1.
			$bundle_line_keys = array();

			foreach ($bundle_products as $bp) {
				if (!empty($bp['variant_id'])) {
					$key = (int)$bp['product_id'] . ':' . (int)$bp['variant_id'];
					$bundle_line_keys[$key] = isset($bundle_line_keys[$key]) ? $bundle_line_keys[$key] + 1 : 1;
				}
			}

			$bundle_pricing_lines = array();

			foreach ($bundle_line_keys as $key => $count) {
				if ($count > 1) {
					continue;
				}

				[$bundle_line_product_id, $bundle_line_variant_id] = array_map('intval', explode(':', $key));

				$bundle_pricing_lines[] = array(
					'product_id' => $bundle_line_product_id,
					'variant_id' => $bundle_line_variant_id,
					'quantity'   => 1,
				);
			}

			$bundle_variant_pricing = $calculator_bundle->calculateLines($bundle_pricing_lines);

			foreach ($bundle_products as $bp) {
				$bp_product_id = (int)$bp['product_id'];
				$bp_variant_id = isset($bp['variant_id']) ? (int)$bp['variant_id'] : 0;
				$bp_info = isset($bundle_products_info[$bp_product_id]) ? $bundle_products_info[$bp_product_id] : false;

				if (!$bp_info) {
					$bundle_valid = false;
					break;
				}

				$variant_label = '';
				$variant_stock = null;
				// Overrides handed to PricePresenter::present() — empty means "use the
				// (already normalised) product row".
				$amounts = array();

				if ($bp_variant_id > 0) {
					$variant_info = $pc_bundle->getVariant($bp_variant_id);

					if (!$variant_info || (int)$variant_info['product_id'] !== $bp_product_id || empty($variant_info['status'])) {
						$bundle_valid = false;
						break;
					}

					$variant_names = array();

					if (!empty($variant_info['values'])) {
						foreach ($variant_info['values'] as $vv) {
							if (!empty($vv['name'])) {
								$variant_names[] = $vv['name'];
							}
						}
						}

					$variant_label = implode(' / ', $variant_names);
					$variant_stock = (float)$variant_info['quantity'];

					// Amounts the calculator hands back are in the product's own
					// currency; `present()` normalises them (its override contract).
					$pricing = isset($bundle_variant_pricing[$bp_product_id . ':' . $bp_variant_id])
						? $bundle_variant_pricing[$bp_product_id . ':' . $bp_variant_id]
						: $calculator_bundle->calculate($bp_product_id, $bp_variant_id, 1);

					if ($pricing['special'] !== null) {
						$amounts['base'] = (float)$pricing['base_price'];
						$amounts['special'] = (float)$pricing['special'];
					} else {
						$amounts['base'] = (float)$pricing['price'];
						// `null`, not 0: a zero would read as a real (100% off) special.
						$amounts['special'] = null;
					}

					$amounts['quantity'] = (float)$variant_info['quantity'];
				}

				// Every member goes through the shared price rules
				// (PricePresenter): a bundle must not advertise a number for a
				// «цена по запросу» product, nor prices to a guest when the store
				// hides them — `checkout/cart/addBundle` refuses such a bundle
				// anyway (`error_call_for_price`).
				$presented = $price_presenter->present($bp_info, $amounts);

				$member_call_for_price = (bool)$presented['call_for_price'];

				if ($member_call_for_price) {
					$cfp_products[] = array(
						'product_id' => (int)$bp_info['product_id'],
						'variant_id' => $bp_variant_id,
						'name'       => $bp_info['name'] . ($variant_label !== '' ? ' — ' . $variant_label : ''),
					);

					$member_price = false;
				} else {
					$member_price = ($presented['special'] !== false) ? $presented['special'] : $presented['price'];
					$unit_total += (float)$presented['unit_price_taxed'];
				}

				$bundle_href = $this->url->link('product/product', 'product_id=' . $bp_info['product_id'] . ($bp_variant_id > 0 ? '&variant_id=' . $bp_variant_id : ''));

				$products_data[] = array(
					'product_id'     => $bp_info['product_id'],
					'variant_id'     => $bp_variant_id,
					'name'           => $bp_info['name'] . ($variant_label !== '' ? ' — ' . $variant_label : ''),
					'variant_label'  => $variant_label,
					'thumb'          => $this->model_tool_image->resize($bp_info['image'], 100, 100),
					'price'          => $member_price,
					'call_for_price' => $member_call_for_price,
					'href'           => $bundle_href
				);
			}

			if (!$bundle_valid) {
				continue;
			}

			if (count($products_data) >= 2) {
				$discount_value = (float)$bundle['discount_value'];
				$has_call_for_price = !empty($cfp_products);

				// Totals are only meaningful when every member has a price. With a
				// «цена по запросу» member the sum, the discount and "you save"
				// would all be fiction (and the bundle cannot be added to the cart
				// at all), so the template renders the CFP control instead.
				$bundle_total = $unit_total;

				if ($bundle['discount_type'] == 'percentage') {
					$bundle_total = $unit_total * (1 - $discount_value / 100);
				} else {
					$bundle_total = max(0, $unit_total - $discount_value);
				}

				if ($bundle['discount_type'] == 'percentage') {
					$discount_text = (int)$discount_value . '%';
				} else {
					$discount_text = $this->currency->format($discount_value, $this->session->data['currency']);
				}

				$all_in_stock = true;
				foreach ($bundle_products as $bp) {
					$bp_product_id = (int)$bp['product_id'];
					$bp_variant_id = isset($bp['variant_id']) ? (int)$bp['variant_id'] : 0;
					$bp_stock_info = isset($bundle_products_info[$bp_product_id]) ? $bundle_products_info[$bp_product_id] : false;

					if ($bp_variant_id > 0) {
						$variant_info = $pc_bundle->getVariant($bp_variant_id);
						$variant_qty = $variant_info ? (float)$variant_info['quantity'] : 0;

						if ($variant_qty <= 0 && empty($bp_stock_info['preorder'])) {
							$all_in_stock = false;
							break;
							}
					} elseif ($bp_stock_info && (float)$bp_stock_info['quantity'] <= 0 && empty($bp_stock_info['preorder'])) {
						$all_in_stock = false;
						break;
					}
				}

				$bundles[] = array(
					'bundle_id'                 => $bundle['bundle_id'],
					'name'                      => $bundle['name'],
					'products'                  => $products_data,
					// Member amounts are already taxed and normalised to the base
					// currency, so the totals are formatted as they are — never taxed
					// twice, never summed across two currencies.
					'original_total'            => $has_call_for_price ? false : $unit_total,
					'total'                     => $has_call_for_price ? false : $bundle_total,
					'original_total_formatted'  => $has_call_for_price ? false : $this->currency->format($unit_total, $this->session->data['currency']),
					'total_formatted'           => $has_call_for_price ? false : $this->currency->format($bundle_total, $this->session->data['currency']),
					'you_save_formatted'        => $has_call_for_price ? false : $this->currency->format(max(0, $unit_total - $bundle_total), $this->session->data['currency']),
					'discount_type'             => $bundle['discount_type'],
					'discount_value'            => $discount_value,
					'discount_text'             => $has_call_for_price ? false : $discount_text,
					'call_for_price'            => $has_call_for_price,
					// One request for the whole set: the modal lists every unpriced
					// member by name, but the controller re-resolves the bundle by id
					// and never trusts this display-only payload for order lines.
					'cfp_products'              => $cfp_products,
					'cfp_items_json'            => (string)json_encode($cfp_products, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
					'all_in_stock'              => $all_in_stock,
				);
			}
		}

		$data['bundles'] = $bundles;

		$data['text_bundle_title'] = $this->language->get('text_bundle_title');
		$data['text_bundle_save'] = $this->language->get('text_bundle_save');
		$data['text_bundle_number'] = $this->language->get('text_bundle_number');
		$data['button_bundle_add'] = $this->language->get('button_bundle_add');

		$this->trackProductView($product_id);

		$data['product_files'] = $this->productFiles($product_id);

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('product/product', $data));
	} else {
		$url = '';

		if (isset($this->request->get['path'])) {
			$url .= '&path=' . $this->request->get['path'];
		}

		if (isset($this->request->get['filter'])) {
			$url .= '&filter=' . $this->request->get['filter'];
		}

		if (isset($this->request->get['manufacturer_id'])) {
			$url .= '&manufacturer_id=' . $this->request->get['manufacturer_id'];
		}

		if (isset($this->request->get['search'])) {
			$url .= '&search=' . $this->request->get['search'];
		}

		if (isset($this->request->get['tag'])) {
			$url .= '&tag=' . urlencode(html_entity_decode(trim($this->request->get['tag']), ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['description'])) {
			$url .= '&description=' . $this->request->get['description'];
		}

		if (isset($this->request->get['category_id'])) {
			$url .= '&category_id=' . $this->request->get['category_id'];
		}

		if (isset($this->request->get['sub_category'])) {
			$url .= '&sub_category=' . $this->request->get['sub_category'];
		}

		if (isset($this->request->get['sort'])) {
			$url .= '&sort=' . $this->request->get['sort'];
		}

		if (isset($this->request->get['order'])) {
			$url .= '&order=' . $this->request->get['order'];
		}

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . $this->request->get['page'];
		}

		if (isset($this->request->get['limit'])) {
			$url .= '&limit=' . $this->request->get['limit'];
		}

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_error'),
			'href' => $this->url->link('product/product', $url . '&product_id=' . $product_id)
		);

		$this->document->setTitle($this->language->get('text_error'));

		$data['continue'] = '/';

		$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 404 Not Found');

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('error/not_found', $data));
	}
}

	/**
	 * accessory products rail — same shape as `buildRelatedRail()` (docs §32).
	 *
	 * @param array<int, int> $wishlist_ids
	 * @return array<string, mixed>
	 */
	private function buildAccessoryRail(array $data, int $product_id, array $wishlist_ids): array {
		$data['accessory_products'] = array();

		$results = $this->model_catalog_product->getProductAccessory($product_id);

		$accessory_category_map = array();

		if ($results) {
			$accessory_category_map = $this->model_catalog_category->getProductCategoryNames(array_keys($results));
		}

		foreach ($results as $result) {
			if ($result['image']) {
				$image = $this->model_tool_image->resize($result['image'], $this->config->get('theme_' . $this->config->get('config_theme') . '_image_related_width'), $this->config->get('theme_' . $this->config->get('config_theme') . '_image_related_height'));
			} else {
				$image = $this->model_tool_image->resize('placeholder.png', $this->config->get('theme_' . $this->config->get('config_theme') . '_image_related_width'), $this->config->get('theme_' . $this->config->get('config_theme') . '_image_related_height'));
			}

			// Price rules live in PricePresenter (docs §29): base/special, tax,
			// guest visibility and «цена по запросу» are decided there — the rail only maps fields.
			$pricing = (new \Dockercart\Catalog\PricePresenter($this->registry))->present($result);

			$price   = $pricing['price'];
			$special = $pricing['special'];

			$tax = $pricing['tax_amount'];

			if ($this->config->get('config_review_status')) {
				$rating = (float)$result['rating'];
			} else {
				$rating = false;
			}

			$stock_quantity = (int)($result['quantity'] ?? 0);

			if ($stock_quantity <= 0) {
				$stock = !empty($result['preorder'])
					? $this->language->get('text_preorder')
					: $this->language->get('text_out_of_stock');
			} elseif ($this->config->get('config_stock_display')) {
				$stock = $stock_quantity;
			} else {
				$stock = $this->language->get('text_instock');
			}

			$discount_percent = $pricing['discount_percent'];

			$category_name = '';
			$rel_main_cat = !empty($result['main_category_id']) ? (int)$result['main_category_id'] : 0;
			if ($rel_main_cat > 0) {
				$category_info = $this->model_catalog_category->getCategory($rel_main_cat);
				if ($category_info && !empty($category_info['name'])) {
					$category_name = $category_info['name'];
				}
			}
			if (empty($category_name)) {
				if (isset($accessory_category_map[(int)$result['product_id']])) {
					$category_name = $accessory_category_map[(int)$result['product_id']]['name'];
				}
			}

			$data['accessory_products'][] = array(
				'product_id'  => $result['product_id'],
				'thumb'       => $image,
				'name'        => $result['name'],
				'model'       => $result['model'],
				'manufacturer'=> isset($result['manufacturer']) ? $result['manufacturer'] : '',
				'category'    => $category_name,
				'description' => utf8_substr(trim(strip_tags(html_entity_decode($result['description'], ENT_QUOTES, 'UTF-8'))), 0, $this->config->get('theme_' . $this->config->get('config_theme') . '_product_description_length')) . '..',
				'price'       => $price,
				'price_raw'   => (float)$result['price'],
				'special'     => $special,
				'discount'    => $discount_percent,
				'tax'         => $tax,
				'minimum'     => $this->formatQuantityValue(($result['minimum'] > 0 ? $result['minimum'] : 1)),
				'quantity_step' => (isset($result['quantity_step']) && (float)$result['quantity_step'] > 0) ? $result['quantity_step'] : 1,
				'stock'       => $stock,
				'is_in_stock' => ($stock_quantity > 0) || !empty($result['preorder']),
				'is_preorder' => empty($stock_quantity) && !empty($result['preorder']),
				'rating'      => $rating,
				'reviews'     => isset($result['reviews']) ? (int)$result['reviews'] : 0,
				'in_wishlist' => in_array((int)$result['product_id'], $wishlist_ids) ? 1 : 0,
				'call_for_price' => !empty($result['call_for_price']),
				'href'        => $this->url->link('product/product', 'product_id=' . $result['product_id'])
			);
		}


		return $data;
	}

	/**
	 * fbt products rail — same shape as `buildRelatedRail()` (docs §32).
	 *
	 * @param array<int, int> $wishlist_ids
	 * @return array<string, mixed>
	 */
	private function buildFbtRail(array $data, int $product_id, array $wishlist_ids): array {
		$data['fbt_products'] = array();

		$results = $this->model_catalog_product->getProductFbt($product_id);

		$fbt_category_map = array();

		if ($results) {
			$fbt_category_map = $this->model_catalog_category->getProductCategoryNames(array_keys($results));
		}

		foreach ($results as $result) {
			if ($result['image']) {
				$image = $this->model_tool_image->resize($result['image'], $this->config->get('theme_' . $this->config->get('config_theme') . '_image_related_width'), $this->config->get('theme_' . $this->config->get('config_theme') . '_image_related_height'));
			} else {
				$image = $this->model_tool_image->resize('placeholder.png', $this->config->get('theme_' . $this->config->get('config_theme') . '_image_related_width'), $this->config->get('theme_' . $this->config->get('config_theme') . '_image_related_height'));
			}

			// Price rules live in PricePresenter (docs §29): base/special, tax,
			// guest visibility and «цена по запросу» are decided there — the rail only maps fields.
			$pricing = (new \Dockercart\Catalog\PricePresenter($this->registry))->present($result);

			$price   = $pricing['price'];
			$special = $pricing['special'];

			$discount_percent = $pricing['discount_percent'];

			$stock_quantity = (int)($result['quantity'] ?? 0);

			if ($stock_quantity <= 0) {
				$stock = !empty($result['preorder'])
					? $this->language->get('text_preorder')
					: $this->language->get('text_out_of_stock');
			} elseif ($this->config->get('config_stock_display')) {
				$stock = $stock_quantity;
			} else {
				$stock = $this->language->get('text_instock');
			}

			$tax = $pricing['tax_amount'];

			$category_name = '';
			$fbt_main_cat = !empty($result['main_category_id']) ? (int)$result['main_category_id'] : 0;
			if ($fbt_main_cat > 0) {
				$category_info = $this->model_catalog_category->getCategory($fbt_main_cat);
				if ($category_info && !empty($category_info['name'])) {
					$category_name = $category_info['name'];
				}
			}
			if (empty($category_name)) {
				if (isset($fbt_category_map[(int)$result['product_id']])) {
					$category_name = $fbt_category_map[(int)$result['product_id']]['name'];
				}
			}

			if ($this->config->get('config_review_status')) {
				$rating = (float)$result['rating'];
			} else {
				$rating = false;
			}

			$data['fbt_products'][] = array(
				'product_id'    => $result['product_id'],
				'thumb'         => $image,
				'name'          => $result['name'],
				'model'         => $result['model'],
				'manufacturer'  => isset($result['manufacturer']) ? $result['manufacturer'] : '',
				'category'      => $category_name,
				'description'   => utf8_substr(trim(strip_tags(html_entity_decode($result['description'], ENT_QUOTES, 'UTF-8'))), 0, $this->config->get('theme_' . $this->config->get('config_theme') . '_product_description_length')) . '..',
				'price'         => $price,
				'price_raw'     => (float)$result['price'],
				'special'       => $special,
				'discount'      => $discount_percent,
				'tax'            => $tax,
				'minimum'       => $this->formatQuantityValue(($result['minimum'] > 0 ? $result['minimum'] : 1)),
				'quantity_step' => (isset($result['quantity_step']) && (float)$result['quantity_step'] > 0) ? $result['quantity_step'] : 1,
				'stock'         => $stock,
				'is_in_stock'   => ($stock_quantity > 0) || !empty($result['preorder']),
				'is_preorder'   => empty($stock_quantity) && !empty($result['preorder']),
				'rating'        => $rating,
				'reviews'       => isset($result['reviews']) ? (int)$result['reviews'] : 0,
				'in_wishlist'   => in_array((int)$result['product_id'], $wishlist_ids) ? 1 : 0,
				'call_for_price'=> !empty($result['call_for_price']),
				'href'          => $this->url->link('product/product', 'product_id=' . $result['product_id'])
			);
		}


		return $data;
	}
	/**
	 * Upsell rail — same shape as `buildRelatedRail()` (docs §32).
	 *
	 * @param array<int, int> $wishlist_ids
	 * @return array<string, mixed>
	 */
	private function buildUpsellRail(array $data, int $product_id, array $wishlist_ids): array {
		$data['upsell_products'] = array();

		$results = $this->model_catalog_product->getProductUpsell($product_id);

		$upsell_category_map = array();

		if ($results) {
			$upsell_category_map = $this->model_catalog_category->getProductCategoryNames(array_keys($results));
		}

		foreach ($results as $result) {
			if ($result['image']) {
				$image = $this->model_tool_image->resize($result['image'], $this->config->get('theme_' . $this->config->get('config_theme') . '_image_related_width'), $this->config->get('theme_' . $this->config->get('config_theme') . '_image_related_height'));
			} else {
				$image = $this->model_tool_image->resize('placeholder.png', $this->config->get('theme_' . $this->config->get('config_theme') . '_image_related_width'), $this->config->get('theme_' . $this->config->get('config_theme') . '_image_related_height'));
			}

			// Price rules live in PricePresenter (docs §29): base/special, tax,
			// guest visibility and «цена по запросу» are decided there — the rail only maps fields.
			$pricing = (new \Dockercart\Catalog\PricePresenter($this->registry))->present($result);

			$price   = $pricing['price'];
			$special = $pricing['special'];

			$tax = $pricing['tax_amount'];

			if ($this->config->get('config_review_status')) {
				$rating = (float)$result['rating'];
			} else {
				$rating = false;
			}

			$stock_quantity = (int)($result['quantity'] ?? 0);

			if ($stock_quantity <= 0) {
				$stock = !empty($result['preorder'])
					? $this->language->get('text_preorder')
					: $this->language->get('text_out_of_stock');
			} elseif ($this->config->get('config_stock_display')) {
				$stock = $stock_quantity;
			} else {
				$stock = $this->language->get('text_instock');
			}

			$discount_percent = $pricing['discount_percent'];

			$category_name = '';
			$rel_main_cat = !empty($result['main_category_id']) ? (int)$result['main_category_id'] : 0;
			if ($rel_main_cat > 0) {
				$category_info = $this->model_catalog_category->getCategory($rel_main_cat);
				if ($category_info && !empty($category_info['name'])) {
					$category_name = $category_info['name'];
				}
			}
			if (empty($category_name)) {
				if (isset($upsell_category_map[(int)$result['product_id']])) {
					$category_name = $upsell_category_map[(int)$result['product_id']]['name'];
				}
			}

			$data['upsell_products'][] = array(
				'product_id'  => $result['product_id'],
				'thumb'       => $image,
				'name'        => $result['name'],
				'model'       => $result['model'],
				'manufacturer'=> isset($result['manufacturer']) ? $result['manufacturer'] : '',
				'category'    => $category_name,
				'description' => utf8_substr(trim(strip_tags(html_entity_decode($result['description'], ENT_QUOTES, 'UTF-8'))), 0, $this->config->get('theme_' . $this->config->get('config_theme') . '_product_description_length')) . '..',
				'price'       => $price,
				'price_raw'   => (float)$result['price'],
				'special'     => $special,
				'discount'    => $discount_percent,
				'tax'         => $tax,
				'minimum'     => $this->formatQuantityValue(($result['minimum'] > 0 ? $result['minimum'] : 1)),
				'quantity_step' => (isset($result['quantity_step']) && (float)$result['quantity_step'] > 0) ? $result['quantity_step'] : 1,
				'stock'       => $stock,
				'is_in_stock' => ($stock_quantity > 0) || !empty($result['preorder']),
				'is_preorder' => empty($stock_quantity) && !empty($result['preorder']),
				'rating'      => $rating,
				'reviews'     => isset($result['reviews']) ? (int)$result['reviews'] : 0,
				'in_wishlist' => in_array((int)$result['product_id'], $wishlist_ids) ? 1 : 0,
				'call_for_price' => !empty($result['call_for_price']),
				'href'        => $this->url->link('product/product', 'product_id=' . $result['product_id'])
			);
		}


		return $data;
	}
	/**
	 * Related products rail.
	 *
	 * Extracted from `index()` (docs §32). The rail returns its own slice of
	 * `$data` instead of mutating it, so the caller cannot accidentally depend on
	 * loop-local state — the mistake that made the copy-pasted rails drift apart.
	 *
	 * @param array<int, int> $wishlist_ids
	 * @return array<string, mixed>
	 */
	private function buildRelatedRail(array $data, int $product_id, array $wishlist_ids): array {
		$data['products'] = array();

		$results = $this->model_catalog_product->getProductRelated($product_id);

		$related_category_map = array();

		if ($results) {
			$related_category_map = $this->model_catalog_category->getProductCategoryNames(array_keys($results));
		}

		foreach ($results as $result) {
			if ($result['image']) {
				$image = $this->model_tool_image->resize($result['image'], $this->config->get('theme_' . $this->config->get('config_theme') . '_image_related_width'), $this->config->get('theme_' . $this->config->get('config_theme') . '_image_related_height'));
			} else {
				$image = $this->model_tool_image->resize('placeholder.png', $this->config->get('theme_' . $this->config->get('config_theme') . '_image_related_width'), $this->config->get('theme_' . $this->config->get('config_theme') . '_image_related_height'));
			}

			// Price rules live in PricePresenter (docs §29): base/special, tax,
			// guest visibility and «цена по запросу» are decided there — the rail only maps fields.
			$pricing = (new \Dockercart\Catalog\PricePresenter($this->registry))->present($result);

			$price   = $pricing['price'];
			$special = $pricing['special'];

			$tax = $pricing['tax_amount'];

			if ($this->config->get('config_review_status')) {
				$rating = (float)$result['rating'];
			} else {
				$rating = false;
			}

			$stock_quantity = (int)($result['quantity'] ?? 0);

			if ($stock_quantity <= 0) {
				$stock = !empty($result['preorder'])
					? $this->language->get('text_preorder')
					: $this->language->get('text_out_of_stock');
			} elseif ($this->config->get('config_stock_display')) {
				$stock = $stock_quantity;
			} else {
				$stock = $this->language->get('text_instock');
			}

			$discount_percent = $pricing['discount_percent'];

			$category_name = '';
			$rel_main_cat = !empty($result['main_category_id']) ? (int)$result['main_category_id'] : 0;
			if ($rel_main_cat > 0) {
				$category_info = $this->model_catalog_category->getCategory($rel_main_cat);
				if ($category_info && !empty($category_info['name'])) {
					$category_name = $category_info['name'];
				}
			}
			if (empty($category_name)) {
				if (isset($related_category_map[(int)$result['product_id']])) {
					$category_name = $related_category_map[(int)$result['product_id']]['name'];
				}
			}

			$data['products'][] = array(
				'product_id'  => $result['product_id'],
				'thumb'       => $image,
				'name'        => $result['name'],
				'model'       => $result['model'],
				'manufacturer'=> isset($result['manufacturer']) ? $result['manufacturer'] : '',
				'category'    => $category_name,
				'description' => utf8_substr(trim(strip_tags(html_entity_decode($result['description'], ENT_QUOTES, 'UTF-8'))), 0, $this->config->get('theme_' . $this->config->get('config_theme') . '_product_description_length')) . '..',
				'price'       => $price,
				'price_raw'   => (float)$result['price'],
				'special'     => $special,
				'discount'    => $discount_percent,
				'tax'         => $tax,
				'minimum'     => $this->formatQuantityValue(($result['minimum'] > 0 ? $result['minimum'] : 1)),
				'quantity_step' => (isset($result['quantity_step']) && (float)$result['quantity_step'] > 0) ? $result['quantity_step'] : 1,
				'stock'       => $stock,
				'is_in_stock' => ($stock_quantity > 0) || !empty($result['preorder']),
				'is_preorder' => empty($stock_quantity) && !empty($result['preorder']),
				'rating'      => $rating,
				'reviews'     => isset($result['reviews']) ? (int)$result['reviews'] : 0,
				'in_wishlist' => in_array((int)$result['product_id'], $wishlist_ids) ? 1 : 0,
				'call_for_price' => !empty($result['call_for_price']),
				'href'        => $this->url->link('product/product', 'product_id=' . $result['product_id'])
			);
		}


		return $data;
	}
	/**
	 * Gallery, video, 360° spin and 3D model for the buy box.
	 *
	 * Extracted from `index()` (docs §32): it is the biggest purely presentational
	 * block left there, and the only one that parses three external URL formats
	 * (YouTube id, absolute mp4 URL, file under `image/`).
	 *
	 * @return array<string, mixed>
	 */
	private function buildMediaBlock(array $product_info, int $product_id): array {
		$data['images'] = array();

		$results = $this->model_catalog_product->getProductImages($product_id, $this->config->get('config_language_id'));

		foreach ($results as $result) {
			$orientation = 'landscape';
			$image_size = @getimagesize(DIR_IMAGE . $result['image']);
			if ($image_size && $image_size[0] > 0 && $image_size[1] > 0) {
				$ratio = $image_size[1] / $image_size[0];
				if ($ratio > 1.15) {
					$orientation = 'portrait';
				} elseif ($ratio < 0.85) {
					$orientation = 'landscape';
				} else {
					$orientation = 'square';
				}
			}

			$display_w = 600;
			$display_h = 450;
			if ($orientation === 'portrait') {
				$display_w = 450;
				$display_h = 600;
			} elseif ($orientation === 'square') {
				$display_w = 600;
				$display_h = 600;
			}

		$data['images'][] = array(
			'image'       => $result['image'],
			'popup' => ($this->request->server['HTTPS'] ? $this->config->get('config_ssl') : $this->config->get('config_url')) . 'image/' . $result['image'],
			'display' => $this->model_tool_image->resize($result['image'], $display_w, $display_h),
			'thumb' => $this->model_tool_image->resize($result['image'], $this->config->get('theme_' . $this->config->get('config_theme') . '_image_additional_width'), $this->config->get('theme_' . $this->config->get('config_theme') . '_image_additional_height')),
			'orientation' => $orientation
		);
		}

		// Video
		$video_data = $this->model_catalog_product->getProductVideos($product_id, $this->config->get('config_language_id'));
		$data['video_type'] = !empty($video_data) ? $video_data[0]['video_type'] : '';
		$data['video'] = !empty($video_data) ? $video_data[0]['video'] : '';
		$data['video_url'] = '';

		if ($data['video_type'] === 'youtube' && $data['video']) {
			$video_id = $data['video'];
			if (preg_match('/[A-Za-z0-9_-]{11}/', $video_id, $m)) {
				$video_id = $m[0];
			}
			// The player now lives in the gallery modal (a deliberate click), so it
			// keeps its controls instead of autoplaying muted as a decorative loop.
			$data['video_url'] = 'https://www.youtube.com/embed/' . urlencode($video_id) . '?autoplay=1&rel=0&playsinline=1';
		} elseif ($data['video_type'] === 'mp4' && $data['video']) {
			if (filter_var($data['video'], FILTER_VALIDATE_URL)) {
				$data['video_url'] = $data['video'];
			} elseif (is_file(DIR_IMAGE . $data['video'])) {
				$data['video_url'] = ($this->request->server['HTTPS'] ? $this->config->get('config_ssl') : $this->config->get('config_url')) . 'image/' . ltrim($data['video'], '/');
			}
		}

		// 3D Model
		$data['model_3d'] = !empty($product_info['model_3d']) ? $product_info['model_3d'] : '';
		$data['model_3d_url'] = '';

		if ($data['model_3d'] && is_file(DIR_IMAGE . $data['model_3d'])) {
			$data['model_3d_url'] = ($this->request->server['HTTPS'] ? $this->config->get('config_ssl') : $this->config->get('config_url')) . 'image/' . ltrim($data['model_3d'], '/');
		}

		// 360° Image
		$data['image_360'] = !empty($product_info['image_360']) ? $product_info['image_360'] : '';
		$data['image_360_url'] = '';

		if ($data['image_360'] && is_file(DIR_IMAGE . $data['image_360'])) {
			$data['image_360_url'] = ($this->request->server['HTTPS'] ? $this->config->get('config_ssl') : $this->config->get('config_url')) . 'image/' . ltrim($data['image_360'], '/');
		}

		$data['image_360_enabled'] = (bool)$this->config->get('config_product_image_360_enable');

		return $data;
	}
	/**
	 * Similar products rail (docs §32).
	 *
	 * Same shape as the other rails; `is_in_stock` comes from `stockLabel()` so
	 * the grid cannot disagree with the card.
	 *
	 * @param array<string, mixed> $product_info
	 * @param array<string, mixed> $pricing
	 * @return array<string, mixed>
	 * */
	private function buildSimilarRail(array $data, array $product_info, int $product_id): array {
		$data['similar_products'] = array();

	// Similar products are offered when the viewed product is out of stock
	if (!$data['is_in_stock']) {
		$results = $this->model_catalog_product->getProductSimilar($product_id);

		foreach ($results as $result) {
			if ($result['image']) {
				$image = $this->model_tool_image->resize($result['image'], $this->config->get('theme_' . $this->config->get('config_theme') . '_image_related_width'), $this->config->get('theme_' . $this->config->get('config_theme') . '_image_related_height'));
			} else {
				$image = $this->model_tool_image->resize('placeholder.png', $this->config->get('theme_' . $this->config->get('config_theme') . '_image_related_width'), $this->config->get('theme_' . $this->config->get('config_theme') . '_image_related_height'));
			}

			// Price rules live in PricePresenter (docs §29): base/special, tax,
			// guest visibility and «цена по запросу» are decided there — the rail only maps fields.
			$pricing = (new \Dockercart\Catalog\PricePresenter($this->registry))->present($result);

			$price   = $pricing['price'];
			$special = $pricing['special'];

			$discount_percent = $pricing['discount_percent'];

			$stock_quantity = (int)($result['quantity'] ?? 0);

			if ($stock_quantity <= 0) {
				$stock = !empty($result['preorder'])
					? $this->language->get('text_preorder')
					: $this->language->get('text_out_of_stock');
			} elseif ($this->config->get('config_stock_display')) {
				$stock = $stock_quantity;
			} else {
				$stock = $this->language->get('text_instock');
			}

			$tax = $pricing['tax_amount'];

			$data['similar_products'][] = array(
				'product_id'    => $result['product_id'],
				'thumb'         => $image,
				'name'          => $result['name'],
				'price'         => $price,
				'price_raw'     => (float)$result['price'],
				'special'       => $special,
				'discount'      => $discount_percent,
				'tax'           => $tax,
				'minimum'       => $this->formatQuantityValue(($result['minimum'] > 0 ? $result['minimum'] : 1)),
				'quantity_step' => (isset($result['quantity_step']) && (float)$result['quantity_step'] > 0) ? $result['quantity_step'] : 1,
				'stock'         => $stock,
				'is_in_stock'   => ($stock_quantity > 0) || !empty($result['preorder']),
				'is_preorder'   => empty($stock_quantity) && !empty($result['preorder']),
				'call_for_price'=> !empty($result['call_for_price']),
				'href'          => $this->url->link('product/product', 'product_id=' . $result['product_id'])
			);
		}
	}

	$data['text_similar_products'] = $this->language->get('text_similar_products');


		return $data;
	}
	/**
	 * "Compare with similar products" table (docs §28, §32).
	 *
	 * Reads the payload the scheduler worker prebuilt — one indexed SELECT plus one
	 * bulk product query — and falls back to a live build for a new product. It also
	 * exports `dc_base_price_value` for the buy-box scripts.
	 *
	 * @param array<string, mixed> $product_info
	 * @param array<string, mixed> $pricing
	 * @param array<string, mixed> $selected_variant
	 * @return array<string, mixed>
	 */
	private function buildCompareBlock(array $data, array $product_info, int $product_id, array $pricing, $selected_variant): array {
		// "Compare with similar products" table. Reads the payload the scheduler
		// worker prebuilt (one indexed SELECT) plus one bulk product query; the
		// attribute parsing/ordering never runs on a page hit. Falls back to a
		// live build for a brand-new product or an empty index.
		// Same expression as the price block in product.twig: a product is
		// "цена по запросу" when it is flagged, or when the theme switch treats a
		// zero/hidden price as "ask us".
		// Same rule as the price block in product.twig — asked once, in
		// PricePresenter, so the block and the buy box cannot disagree.
		$compare_own_call_for_price = \Dockercart\Catalog\PricePresenter::callForPrice(
			$product_info,
			$data['price'] === false,
			(float)($data['dc_base_price_value'] ?? 0),
			$this->config->get('dockercart_theme_call_for_price_status')
		);

		// The comparison block is keyed to the variant the customer is actually
		// looking at: thumbnail, price, CTA and «compare all» must not silently
		// fall back to the base product.
		$compare_variant = (array)$selected_variant;
		$compare_variant_id = (int)($compare_variant['variant_id'] ?? 0);
		$compare_options = $this->model_catalog_product->getProductOptions($product_id);
		$compare_option_names = array();

		foreach ($compare_options as $compare_option) {
			$compare_option_names[(int)$compare_option['option_id']] = (string)$compare_option['name'];
		}

		$data['compare_option_names'] = json_encode($compare_option_names, JSON_UNESCAPED_UNICODE);
		$compare_variant_image = ($compare_variant_id > 0 && !empty($compare_variant['image']))
			? (string)$compare_variant['image']
			: (string)$product_info['image'];
		$compare_variant_names = array();

		foreach (($compare_variant['values'] ?? array()) as $variant_value) {
			if (!empty($variant_value['name'])) {
				$compare_variant_names[] = (string)$variant_value['name'];
			}
		}

		$data = array_merge($data, $this->getCompareBlock(
			$product_id,
			(string)$product_info['date_modified'],
			$compare_variant_image,
			$compare_own_call_for_price,
			$compare_variant_id,
			implode(' / ', $compare_variant_names),
			(array)($compare_variant['values'] ?? array()),
			$compare_options
		));




		return $data;
	}
	/**
	 * Record a page view — unless the user agent looks like a crawler.
	 *
	 * Split out of `index()` (docs §32): the bot list comes from the store's
	 * `config_robots`, a customer can paste anything into it, and this is the only
	 * place in the product page that writes to the database on a GET.
	 */
	private function trackProductView(int $product_id): void {
		$user_agent = (string)($this->request->server['HTTP_USER_AGENT'] ?? '');

		if ($user_agent !== '' && $this->isBotUserAgent($user_agent)) {
			return;
		}

		$this->load->model('account/viewed');
		$this->model_account_viewed->addViewedProduct($product_id);
		$this->model_catalog_product->updateViewed($product_id);
	}

	/**
	 * Does the user agent match any line of `config_robots`? An empty agent counts
	 * as a bot (no browser sends one).
	 */
	private function isBotUserAgent(string $user_agent): bool {
		if ($user_agent === '') {
			return true;
		}

		$robots = explode("\n", str_replace(array("\r\n", "\r"), "\n", trim((string)$this->config->get('config_robots'))));

		foreach ($robots as $robot) {
			$robot = trim($robot);

			if ($robot !== '' && mb_stripos($user_agent, $robot) !== false) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Public downloads attached to the product (instructions, datasheets).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function productFiles(int $product_id): array {
		$this->load->model('catalog/product_file');

		$files = array();

		foreach ($this->model_catalog_product_file->getFiles($product_id) as $product_file) {
			$product_file['href'] = $this->url->link('product/product_file/download', 'product_file_id=' . $product_file['product_file_id'], true);

			$files[] = $product_file;
		}

		return $files;
	}

	private function formatQuantityValue($value) {
		// Formatting lives in QuantityPolicy (docs §30) — `format()` is the one
		// implementation of "2", "1.5", "0.25" for every quantity on the site.
		return \Dockercart\Catalog\QuantityPolicy::format((float)$value);
	}

	/**
	 * AJAX: re-render the comparison block for another selected variant.
	 *
	 * The options matrix already knows the variant; only the server has the
	 * comparison engine, so it renders the same partial the product page used
	 * and the client swaps the node. Read-only, no CSRF token needed.
	 *
	 * @return void
	 */
	public function compareBlock() {
		$this->load->language('product/product');
		$this->load->model('catalog/product');
		$this->load->model('tool/image');

		$product_id = (int)($this->request->get['product_id'] ?? 0);
		$variant_id = (int)($this->request->get['variant_id'] ?? 0);

		$product_info = $this->model_catalog_product->getProduct($product_id);

		if (!$product_info) {
			$this->response->addHeader('Content-Type: text/plain');
			$this->response->setOutput('');

			return;
		}

		$variant = array();

		if ($variant_id > 0) {
			$pc = new ProductConfigurable($this->registry);
			$variant = $pc->getVariant($variant_id);

			if (empty($variant) || (int)$variant['product_id'] !== $product_id) {
				$variant = array();
				$variant_id = 0;
			}
		}

		// Variant amounts come from the shared calculator (in the product's own
		// currency) and are normalised, taxed and gated by PricePresenter — the
		// same rules the buy box uses, so the block cannot drift from it.
		$amounts = array();

		if ($variant_id > 0 && !empty($variant['price']) && (float)$variant['price'] > 0) {
			$calculator = new ProductPricingCalculator($this->registry);
			$pricing = $calculator->calculate($product_id, $variant_id, 1);

			if ($pricing['special'] !== null) {
				$amounts['base'] = (float)$pricing['base_price'];
				$amounts['special'] = (float)$pricing['special'];
			} else {
				$amounts['base'] = (float)$pricing['price'];
				// `null`, not 0: a zero would read as a real (100% off) special.
				$amounts['special'] = null;
			}

			$amounts['quantity'] = (float)$variant['quantity'];
		}

		$presented = (new \Dockercart\Catalog\PricePresenter($this->registry))->present($product_info, $amounts);

		$price_raw = (float)$presented['base_price'];
		$price = $presented['price'];
		$special = $presented['special'];
		$call_for_price = (bool)$presented['call_for_price'];

		$quantity = (float)$presented['stock_quantity'];

		$variant_names = array();

		foreach (($variant['values'] ?? array()) as $value) {
			if (!empty($value['name'])) {
				$variant_names[] = (string)$value['name'];
			}
		}

		$image = !empty($variant['image']) ? (string)$variant['image'] : (string)$product_info['image'];

		$data = array_merge($this->callForPriceViewData(), $this->compareTexts(), array(
			'product_id'        => $product_id,
			'heading_title'     => $product_info['name'],
			'price'             => $price,
			'special'           => $special,
			'is_in_stock'       => (bool)$presented['buyable'],
			'is_preorder'       => (string)$presented['stock_state'] === \Dockercart\Catalog\PricePresenter::STOCK_PREORDER,
			'rating'            => (float)($product_info['rating'] ?? 0),
			'reviews'           => (int)($product_info['reviews'] ?? 0),
			'text_call_for_price'        => $this->language->get('text_call_for_price'),
			'text_call_for_price_request'=> $this->language->get('text_call_for_price_request'),
		));

		$data = array_merge($data, $this->getCompareBlock(
			$product_id,
			(string)$product_info['date_modified'],
			$image,
			$call_for_price,
			$variant_id,
			implode(' / ', $variant_names),
			(array)($variant['values'] ?? array()),
			$this->model_catalog_product->getProductOptions($product_id)
		));

		if (empty($data['compare_block'])) {
			$this->response->setOutput('');

			return;
		}

		$this->response->setOutput($this->load->view('product/partials/compare_similar', $data));
	}

	/**
	 * Thumbnail size shared by the comparison block and the comparison page.
	 *
	 * Both surfaces render the same padded tile, so they read the same theme
	 * pair (`theme_dockercart_image_compare_*`). The fallback only covers a store
	 * whose theme settings were never saved.
	 *
	 * @return array{0:int,1:int}
	 */
	private function compareImageSize(): array {
		$theme = (string)$this->config->get('config_theme');
		$width = (int)$this->config->get('theme_' . $theme . '_image_compare_width');
		$height = (int)$this->config->get('theme_' . $theme . '_image_compare_height');

		return array($width > 0 ? $width : 224, $height > 0 ? $height : 224);
	}

	/**
	 * "Compare with similar products" block data for the product page.
	 *
	 * Visibility: module master switch + the category tri-state
	 * (`oc_category.compare_block`, inherited). Payload: prebuilt by
	 * bin/dockercart_similar_index.php, cached here only when the admin product
	 * cache is on — the cache key carries the index stamp, so a rebuild
	 * invalidates every block without any key scanning.
	 *
	 * @param int    $product_id
	 * @param string $product_modified product's current `date_modified`
	 * @param string $product_image    viewed variant/product image (header thumbnail)
	 * @param bool   $own_call_for_price
	 * @param int    $variant_id       selected configurable variant, 0 for a plain product
	 * @param string $variant_name     selected variant's option values, joined
	 * @param array  $variant_values   selected variant's option values (option_id + name)
	 * @param array  $option_names    localised product options (id + name)
	 * @return array<string, mixed>
	 */
	private function getCompareBlock($product_id, $product_modified = '', $product_image = '', $own_call_for_price = false, $variant_id = 0, $variant_name = '', $variant_values = array(), $option_names = array()) {
		// Classic-compare store toggle (Settings -> Store -> Option, on by
		// default): the block itself stays on its module switch, but the
		// "Compare all" link to the classic page is hidden when it is off.
		$compare_status = $this->config->get('config_compare_status');
		$compare_enabled = $compare_status === null || (int)$compare_status > 0;

		$empty = array(
			'compare_block'    => false,
			'compare_own_call_for_price' => (bool)$own_call_for_price,
			'compare_all_url'  => $this->url->link('product/compare/replace'),
			'compare_page_url' => $this->url->link('product/compare'),
			'compare_status'   => $compare_enabled ? 1 : 0,
			'compare_products' => array(),
			'compare_rows'     => array(),
			'compare_visible'  => 0,
			'compare_counts'   => array('better' => 0, 'equal' => 0, 'worse' => 0, 'differs' => 0),
			'compare_hidden'   => 0,
			'compare_source'   => '',
			'compare_own_variant_id'   => 0,
			'compare_own_variant_name' => '',
			'compare_own_base_href'    => '',
			'compare_show_price'  => (bool)$this->config->get('module_dockercart_compare_show_price'),
			'compare_show_stock'  => (bool)$this->config->get('module_dockercart_compare_show_stock'),
			'compare_show_rating' => (bool)$this->config->get('module_dockercart_compare_show_rating'),
			'compare_own_thumb'   => '',
		);

		if (!(int)$this->config->get('module_dockercart_compare_status')) {
			return $empty;
		}

		$this->load->model('catalog/category');

		if (!$this->model_catalog_category->getProductCompareVisibility($product_id)) {
			return $empty;
		}

		// A variant can carry a concrete value for an attribute that otherwise
		// describes only the default variant (RAM: 16 GB vs 12 GB). Matching is
		// exact by localised name and needs no admin setup; when something
		// changed we let Comparison recompute best/worse instead of editing text
		// in an already-scored payload.
		$overlay = array('attributes' => array(), 'changed' => false);

		if ($variant_id > 0 && $variant_values) {
			$product_options = $option_names ?: $this->model_catalog_product->getProductOptions((int)$product_id);
			$own_groups = $this->model_catalog_product->getProductAttributesByIds(array((int)$product_id));
			$own_attributes = \Dockercart\Catalog\Comparison::flattenAttributes($own_groups);
			$own_attributes = $own_attributes[(int)$product_id] ?? array();
			$map = \Dockercart\Catalog\VariantAttributes::mapByName($product_options, $own_attributes);
			$overlay = \Dockercart\Catalog\VariantAttributes::overlay($own_attributes, $variant_values, $map);
		}

		$language_id = (int)$this->config->get('config_language_id');
		$cache_enabled = (int)$this->config->get('config_product_cache_status');

		$similarity = new \Dockercart\Catalog\Similarity($this->registry);

		// The variant is part of the identity of the viewed column (image, href
		// and «compare all» key), so it belongs in the cache key too.
		// The comparison thumbnail size is part of the cached payload (it carries the
		// resized URLs), so a theme change must not keep serving the old resolution.
		$compare_image_size = $this->compareImageSize();

		$cache_key = 'compare.block.v1.' . (int)$product_id . '.v' . (int)$variant_id . '.' . $language_id . '.' . (int)$this->config->get('config_store_id') . '.' . (int)$this->config->get('config_customer_group_id') . '.' . (string)($this->session->data['currency'] ?? '') . '.i' . $compare_image_size[0] . 'x' . $compare_image_size[1] . '.' . $similarity->stamp();

		// The product's own `date_modified` belongs in the key as well. The block
		// is read from the cache *before* the payload freshness checks below, so
		// without it an edited product kept serving the previous specs for the
		// full cache TTL — an admin product save cannot clear this key
		// (`cache->delete('product')` globs `cache.product.*`, not
		// `cache.compare.block.*`). A new key per edit makes the stale entry
		// unreachable, and the old one expires on its own.
		$cache_key .= '.m' . (int)strtotime((string)$product_modified);

		if ($cache_enabled && !$overlay['changed']) {
			$cached = $this->cache->get($cache_key);

			if (is_array($cached) && isset($cached['expires_at'], $cached['data']) && (int)$cached['expires_at'] > time()) {
				return $cached['data'];
			}
		}

		$stored = $similarity->payload((int)$product_id, $language_id);

		// A payload built before the product was edited is stale even when the
		// index itself is young: the worker stores the `date_modified` it saw, so
		// an edited product goes through the live build until the next rebuild.
		// The stamp is compared as a raw datetime when the payload carries one:
		// comparing epochs derived on two sides (SQL `UNIX_TIMESTAMP()` vs PHP
		// `strtotime()`) silently fails whenever the database and the web
		// container disagree about the time zone, and the only symptom would be a
		// permanent fallback to the live build.
		if ($stored && !self::payloadMatchesProduct($stored['payload'], (string)$product_modified)) {
			$stored = null;
		}

		// Same for the settings that shape the block: a payload built with a
		// different columns/rows/threshold set is not just cosmetic — its cells
		// are positional. Mismatch → live build with the current configuration.
		if ($stored && (string)($stored['payload']['settings'] ?? '') !== $this->compareSettingsFingerprint()) {
			$stored = null;
		}

		// An overlaid value invalidates the worker's verdicts: the row's best
		// cell and delta were computed from the default attribute value.
		if ($overlay['changed']) {
			$stored = null;
		}

		if ($stored) {
			$payload = $stored['payload'];
			$source = $stored['source'];
		} else {
			$payload = $this->buildComparePayloadLive((int)$product_id, $overlay['changed'] ? $overlay['attributes'] : array());
			$source = $overlay['changed'] ? 'variant' : 'fallback';
		}

		if (!$payload || empty($payload['rows']) || empty($payload['columns'])) {
			return $empty;
		}

		$column_ids = array_map('intval', (array)$payload['columns']);
		$products_info = $this->model_catalog_product->getProductsByIds($column_ids, array('use_cache' => true));

		$columns = array();
		$kept_indexes = array();

		$price_presenter = new \Dockercart\Catalog\PricePresenter($this->registry);

		foreach ($column_ids as $index => $column_id) {
			$result = $products_info[(int)$column_id] ?? null;

			// A column may have been deleted/unpublished since the worker built
			// the payload. Cells are positional, so the rows are re-mapped below
			// instead of shifting a competitor's values under another header.
			if (!$result) {
				continue;
			}

			$kept_indexes[] = $index;

			// One size for both comparison surfaces (theme → «Compare Image Size»):
			// the block and the comparison page must show the same tile, not a
			// related-products thumbnail on one of them.
			$image = $this->model_tool_image->resize(
				$result['image'] ?: 'placeholder.png',
				$compare_image_size[0],
				$compare_image_size[1]
			);

			// One presenter for every column: the rules for base currency, tax,
			// guest visibility and «цена по запросу» are the same ones the product
			// page and the cards use. `getProductsByIds()` already normalises
			// price/special to the base currency, so the amounts are passed with
			// `currency_id => 0` and must not be converted again.
			$presented = $price_presenter->present($result, array(
				'base'        => (float)$result['price'],
				'special'     => $result['special'] ?? null,
				'currency_id' => 0,
			));

			$call_for_price = (bool)$presented['call_for_price'];

			$columns[] = array(
				'product_id'     => (int)$result['product_id'],
				'thumb'          => $image,
				'name'           => $result['name'],
				'price'          => $presented['price'],
				'special'        => $presented['special'],
				'call_for_price' => $call_for_price,
				'price_raw'      => (float)$presented['base_price'],
				'is_in_stock'    => (bool)$presented['buyable'],
				'is_preorder'    => (string)$presented['stock_state'] === \Dockercart\Catalog\PricePresenter::STOCK_PREORDER,
				'rating'         => \Dockercart\Catalog\PricePresenter::showRating($this->config->get('config_review_status')) ? (float)($result['rating'] ?? 0) : false,
				'reviews'        => (int)($result['reviews'] ?? 0),
				'href'           => $this->url->link('product/product', 'product_id=' . (int)$result['product_id']),
			);
		}

		if (!$columns) {
			return $empty;
		}

		if (count($kept_indexes) !== count($column_ids)) {
			$rows = array();

			foreach ((array)$payload['rows'] as $row) {
				$cells = array($row['cells'][0]);

				foreach ($kept_indexes as $index) {
					$cells[] = $row['cells'][$index + 1] ?? array('text' => '', 'best' => false, 'state' => 'missing', 'delta' => 0);
				}

				$row['cells'] = $cells;
				$rows[] = $row;
			}

			$payload['rows'] = $rows;

			// Re-derive the row standing and the badges from the cells that
			// actually survived, so a vanished competitor cannot keep a "worse"
			// tint (or a "better" count) on a row it no longer competes in.
			$counts = array('better' => 0, 'equal' => 0, 'worse' => 0, 'differs' => 0);

			foreach ($payload['rows'] as &$row) {
				$other_states = array();

				foreach (array_slice($row['cells'], 1) as $cell) {
					$other_states[] = $cell['state'];
				}

				if (in_array('better', $other_states, true)) {
					$row['state'] = 'worse';
				} elseif (in_array('worse', $other_states, true) || in_array('missing', $other_states, true)) {
					$row['state'] = 'better';
				} elseif (in_array('differs', $other_states, true)) {
					$row['state'] = 'differs';
				} else {
					$row['state'] = 'equal';
				}

				$counts[$row['state']]++;
			}

			unset($row);

			$payload['counts'] = $counts;
		}

		// The merged first column carries the viewed product's identity, so the
		// thumbnail is sized like the competitor ones (same theme dimensions).
		$own_thumb = $this->model_tool_image->resize(
			$product_image !== '' ? $product_image : 'placeholder.png',
			$compare_image_size[0],
			$compare_image_size[1]
		);

		$block = array_merge($this->compareTexts(), array(
			'compare_block'    => true,
			'compare_own_call_for_price' => (bool)$own_call_for_price,
			// "Сравнить все" replaces the session list in one request (see
			// ControllerProductCompare::replace()) — the table's columns must be
			// exactly what the comparison page shows.
			'compare_all_url'  => $this->url->link('product/compare/replace'),
			'compare_page_url' => $this->url->link('product/compare'),
			'compare_status'   => $compare_enabled ? 1 : 0,
			'compare_own_thumb' => $own_thumb,
			'compare_own_variant_id'   => (int)$variant_id,
			'compare_own_variant_name' => (string)$variant_name,
			// The page has <base href="…/">, so a bare "#product" anchor resolves to
			// the home page. The CTA needs the product's own URL (SEO keyword when
			// enabled) with the selected variant and the fragment appended.
			'compare_own_href'  => $this->url->link('product/product', 'product_id=' . (int)$product_id . ((int)$variant_id > 0 ? '&variant_id=' . (int)$variant_id : '')) . '#product',
			'compare_own_base_href' => $this->url->link('product/product', 'product_id=' . (int)$product_id),
			'compare_products' => $columns,
			'compare_rows'     => $payload['rows'],
			'compare_visible'  => (int)($payload['visible'] ?? count($payload['rows'])),
			'compare_counts'   => $payload['counts'] ?? array('better' => 0, 'equal' => 0, 'worse' => 0, 'differs' => 0),
			'compare_hidden'   => (int)($payload['hidden_count'] ?? 0),
			'compare_source'   => $source,
			'compare_show_price'  => (bool)$this->config->get('module_dockercart_compare_show_price'),
			'compare_show_stock'  => (bool)$this->config->get('module_dockercart_compare_show_stock'),
			'compare_show_rating' => (bool)$this->config->get('module_dockercart_compare_show_rating'),
		));

		if ($cache_enabled && !$overlay['changed']) {
			$this->cache->set($cache_key, array(
				'expires_at' => time() + 1800,
				'data'       => $block,
			));
		}

		return $block;
	}

	/**
	 * Language strings the compare table needs (loaded only when it renders).
	 *
	 * @return array<string, string>
	 */
	private function compareTexts() {
		$keys = array(
			'text_compare_heading',
			'text_compare_better_label', 'text_compare_worse_label', 'text_compare_all',
			'text_compare_details', 'button_compare_buy', 'text_compare_price',
			'text_compare_stock', 'text_compare_rating', 'text_compare_in_stock',
			'text_compare_out_of_stock', 'text_compare_preorder', 'text_compare_best',
			'text_compare_show_all_start', 'text_compare_show_all_end', 'text_compare_hide_all',
			'text_compare_call_for_price',
		);

		$texts = array();

		foreach ($keys as $key) {
			$texts[$key] = $this->language->get($key);
		}

		return $texts;
	}

	/**
	 * Fingerprint of the payload-shaping settings (see Similarity::settingsFingerprint()).
	 *
	 * @return string
	 */
	private function compareSettingsFingerprint() {
		$settings = \Dockercart\Catalog\Similarity::payloadSettings($this->config);

		return (string)$settings['fingerprint'];
	}

	/**
	 * Does a prepared payload belong to the product's current state?
	 *
	 * `owner_modified_raw` (the `date_modified` string the worker saw) is the
	 * authority; `owner_modified` (its unix stamp) is the fallback for payloads
	 * written by an older build. Comparing the raw values keeps the check
	 * independent of the time zone the database and PHP happen to run in.
	 *
	 * @param array  $payload
	 * @param string $product_modified current `oc_product.date_modified`
	 * @return bool
	 */
	private static function payloadMatchesProduct(array $payload, string $product_modified): bool {
		$raw = $payload['owner_modified_raw'] ?? null;

		if (is_string($raw) && $raw !== '') {
			return $raw === $product_modified;
		}

		return (int)($payload['owner_modified'] ?? 0) === (int)strtotime($product_modified);
	}

	/**
	 * Live payload build (index cold / payload stale). Same engine the worker
	 * uses, so the cold path can never disagree with the prebuilt one.
	 *
	 * @param int   $product_id
	 * @param array $own_attributes optional variant-overlaid attributes for the viewed product
	 * @return array<string, mixed>|null
	 */
	private function buildComparePayloadLive($product_id, $own_attributes = array()) {
		$settings = \Dockercart\Catalog\Similarity::payloadSettings($this->config);

		$columns_limit = (int)$settings['columns'];
		$min_score = (float)$settings['min_score'];
		$visible_rows = (int)$settings['rows'];

		$similarity = new \Dockercart\Catalog\Similarity($this->registry);

		$column_ids = array();

		foreach ($similarity->forProduct((int)$product_id, $columns_limit, $min_score) as $similar) {
			$column_ids[] = (int)$similar['product_id'];
		}

		if (!$column_ids) {
			// No index at all: fall back to the manually pinned similar products
			// and the same-category top-up the product page already used.
			$fallback = $this->model_catalog_product->getProductSimilar((int)$product_id);

			$column_ids = array_slice(array_map('intval', array_keys($fallback)), 0, $columns_limit);
		}

		if (!$column_ids) {
			return null;
		}

		$attributes = $this->model_catalog_product->getProductAttributesByIds(array_merge(array((int)$product_id), $column_ids));
		$flat = \Dockercart\Catalog\Comparison::flattenAttributes($attributes);

		if ($own_attributes) {
			$flat[(int)$product_id] = $own_attributes;
		}

		// Admin rules for this catalogue (`oc_attribute.compare_direction`): the
		// worker passes the same map, so a hidden row or a forced direction looks
		// the same on the cold path as on the prebuilt one.
		$rules = (new \Dockercart\Catalog\AttributeRules($this->registry))->all();
		$units = \Dockercart\Catalog\UnitCatalog::load($this->db);

		$payload = \Dockercart\Catalog\Comparison::buildPayload(
			(int)$product_id,
			$column_ids,
			$flat,
			$visible_rows > 0 ? $visible_rows : \Dockercart\Catalog\Comparison::VISIBLE_DEFAULT,
			$rules,
			$units
		);

		return $payload['rows'] ? $payload : null;
	}

	/**
	 * Collect the product_option_value_id set that belongs to at least one
	 * ENABLED variant (status = 1) of a configurable product. Option values
	 * used only by disabled variants are hidden from the storefront.
	 *
	 * @param int $product_id
	 * @return array list of product_option_value_id ints
	 */
	private function getEnabledVariantValueIds($product_id) {
		$pc = new ProductConfigurable($this->registry);

		return $pc->getEnabledVariantValueIds($product_id);
	}

	/**
	 * Strip the monetary amounts from one variant row of `dc_variant_json`.
	 *
	 * `PricePresenter::present()` decides whether this visitor may see a price
	 * (guest + `config_customer_price`) and whether the product is «цена по
	 * запросу»; the template hides those numbers, but the variant matrix still
	 * shipped them to the browser. Zeroing the amounts keeps the switcher working
	 * (the JS skips 0 and treats an empty tier list as "no tiers") while the page
	 * source stops leaking what the buy box refuses to show (docs §29).
	 *
	 * @param array<string, mixed> $variant
	 * @return array<string, mixed>
	 */
	private function withoutVariantPrices(array $variant) {
		foreach (array('price', 'special', 'special_from') as $key) {
			if (array_key_exists($key, $variant)) {
				$variant[$key] = 0.0;
			}
		}

		// The tax line is a formatted amount as well.
		$variant['tax_text'] = '';

		// Tier prices are amounts too; an empty list hides the tier block in the JS.
		$variant['discounts'] = array();

		return $variant;
	}

	public function review() {
		$this->load->language('product/product');

		if (isset($this->request->get['product_id'])) {
			$product_id = (int)$this->request->get['product_id'];
		} else {
			$product_id = 0;
		}

		if (isset($this->request->get['page'])) {
			$page = (int)$this->request->get['page'];
		} else {
			$page = 1;
		}

		$sort = 'newest';

		if (isset($this->request->get['sort'])) {
			$sort = in_array($this->request->get['sort'], array('newest', 'highest', 'lowest'), true) ? $this->request->get['sort'] : 'newest';
		}
		$review_list = new ReviewList($this->registry);
		$fragment = $review_list->build($product_id, $page, $sort, 'product/reviews');

		$data['reviews'] = $fragment['reviews'];
		$data['has_more'] = $fragment['has_more'];
		$data['next_page'] = $fragment['next_page'];
		$data['show_more_label'] = $fragment['show_more_label'];
		$data['sort'] = $fragment['sort'];
		$data['sort_urls'] = $fragment['sort_urls'];
		$data['text_no_reviews'] = $fragment['text_no_reviews'];
		$data['text_be_first'] = $fragment['text_be_first'];
		$data['text_be_first_hint'] = $fragment['text_be_first_hint'];
		$data['text_leave_review'] = $fragment['text_leave_review'];
		$data['text_write'] = $fragment['text_write'];
		$data['text_review_media'] = $fragment['text_review_media'];
		$data['text_review_video'] = $fragment['text_review_video'];
		$data['text_view_image'] = $fragment['text_view_image'];
		$data['text_close'] = $fragment['text_close'];
		$data['text_previous_image'] = $fragment['text_previous_image'];
		$data['text_next_image'] = $fragment['text_next_image'];
		$data['text_reviews_section'] = $this->language->get('text_reviews_section');
		$data['total'] = $fragment['total'];
		$data['total_label'] = $fragment['total_label'];
		$data['reviews_url'] = $this->url->link('product/reviews', 'product_id=' . $product_id);
		$data['review_ajax_url'] = $this->url->link('product/product/review', 'product_id=' . $product_id);
		$data['vote_url'] = $fragment['vote_url'];
		$data['reply_url'] = $fragment['reply_url'];
		$data['reply_enabled'] = $fragment['reply_enabled'];
		$data['reply_min_length'] = $fragment['reply_min_length'];
		$data['reply_max_length'] = $fragment['reply_max_length'];
		$data['customer_logged'] = (bool)$this->customer->isLogged();
		$data['login_url'] = $this->url->link('account/login', '', true);

		$this->response->setOutput($this->load->view('product/review', $data));
	}

	public function write() {
		$this->load->language('product/product');

		$json = array();

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && !$this->validateCsrf()) {
			$json['error'] = $this->language->get('error_csrf');

			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode($json));
			return;
		}

		if (isset($this->request->get['product_id']) && $this->request->get['product_id']) {
			if ($this->request->server['REQUEST_METHOD'] == 'POST') {
				$product_id = (int)$this->request->get['product_id'];

				$this->load->model('catalog/review');
				$this->load->model('catalog/review_criteria');

				$post = $this->request->post;

				if (!isset($post['name']) || (utf8_strlen($post['name']) < 3) || (utf8_strlen($post['name']) > 25)) {
					$json['error'] = $this->language->get('error_name');
				}

				if (!isset($post['text']) || (utf8_strlen($post['text']) < 25) || (utf8_strlen($post['text']) > 1000)) {
					$json['error'] = $this->language->get('error_text');
				}

				// Honeypot (must be empty)
				if ($this->config->get('config_review_honeypot') && isset($post['website']) && ReviewSpam::honeypotFilled($post['website'])) {
					$json['error'] = $this->language->get('error_spam');
				}

				// Spam heuristics
				if (!isset($json['error']) && isset($post['text']) && ReviewSpam::containsSpamPatterns((string)$post['text'])) {
					$json['error'] = $this->language->get('error_spam');
				}

				// Rate limit
				if (!isset($json['error'])) {
					$ip = isset($this->request->server['REMOTE_ADDR']) ? (string)$this->request->server['REMOTE_ADDR'] : '';
					$limit_count = (int)$this->config->get('config_review_rate_limit_count');
					$limit_minutes = (int)$this->config->get('config_review_rate_limit_minutes');

					if ($limit_count > 0) {
						$recent = $this->model_catalog_review->getRecentReviewCount($ip, (int)$this->customer->getId(), $limit_minutes);

						if (ReviewSpam::isRateLimited($recent, $limit_count)) {
							$json['error'] = $this->language->get('error_rate_limit');
						}
					}
				}

				// Criteria group + values
				$criteria_group = $this->model_catalog_review_criteria->getProductCriteriaGroup($product_id);
				$criteria = $criteria_group['criteria'];
				$criteria_values = isset($post['criteria']) && is_array($post['criteria']) ? $post['criteria'] : array();

				if (!isset($json['error'])) {
					foreach ($criteria as $item) {
						$opts = array(
							'required'   => (int)$item['is_required'] === 1,
							'max_length' => 1000,
						);

						$value = isset($criteria_values[$item['criteria_id']]) ? $criteria_values[$item['criteria_id']] : '';

						if (ReviewCriteria::validateValue((string)$item['type'], $value, $opts) !== '') {
							$json['error'] = sprintf($this->language->get('error_criteria'), $item['name']);
							break;
						}
					}
				}

				// Overall rating: from rating criteria, or manual when none exist
				$rating = 0.0;

				if (ReviewCriteria::hasRatingCriteria($criteria)) {
					$rating = ReviewCriteria::computeOverallRating($criteria, $criteria_values);
				} else {
					// Ratings are whole numbers 1-5 only
					$rating_raw = isset($post['rating']) ? $post['rating'] : '';

					if ($rating_raw === '' || !is_numeric($rating_raw) || (float)$rating_raw < 1 || (float)$rating_raw > 5 || (float)$rating_raw != (int)$rating_raw) {
						$json['error'] = $this->language->get('error_rating');
					} else {
						$rating = (float)$post['rating'];
					}
				}

				// Images (max N, registered users only when enabled)
				$images = array();

				if (!isset($json['error']) && $this->customer->isLogged() && $this->config->get('config_review_images_enabled') && !empty($this->request->files['images'])) {
					$max_images = (int)$this->config->get('config_review_max_images');

					if ($max_images < 1) {
						$max_images = 3;
					}

					$files = $this->request->files['images'];

					$list = array();

					if (isset($files['name']) && is_array($files['name'])) {
						$count = count($files['name']);

						for ($i = 0; $i < $count; $i++) {
							$list[] = array(
								'name'     => $files['name'][$i],
								'tmp_name' => $files['tmp_name'][$i],
								'error'    => $files['error'][$i],
								'size'     => $files['size'][$i],
							);
						}
					} elseif (isset($files['name'])) {
						$list[] = $files;
					}

					if (count($list) > $max_images) {
						$json['error'] = sprintf($this->language->get('error_max_images'), $max_images);
					} else {
						$clean_list = array();

						foreach ($list as $file) {
							if (isset($file['error']) && (int)$file['error'] === UPLOAD_ERR_NO_FILE) {
								continue;
							}

							$clean_list[] = $file;

							$result = ReviewMedia::validateImage($file, array('max_size' => (int)$this->config->get('config_review_image_max_size')));

							if (!$result['ok']) {
								$json['error'] = $this->language->get('error_image_' . $result['error']);
								break;
							}
						}

						if (!isset($json['error'])) {
							$images = $clean_list;
						}
					}
				}

				// Video (registered users only when enabled): YouTube URL or mp4 upload
				$video = null;

				if (!isset($json['error']) && $this->customer->isLogged() && $this->config->get('config_review_video_enabled')) {
					$video_url = isset($post['video_url']) ? trim((string)$post['video_url']) : '';

					if ($video_url !== '') {
						$video_id = ReviewMedia::extractYouTubeId($video_url);

						if ($video_id === '') {
							$json['error'] = $this->language->get('error_video');
						} else {
							$video = array('type' => 'youtube', 'value' => $video_id);
						}
					} elseif (!empty($this->request->files['video_file']['name'])) {
						$file = $this->request->files['video_file'];
						$result = ReviewMedia::validateVideo($file, array('max_size' => (int)$this->config->get('config_review_video_max_size')));

						if (!$result['ok']) {
							$json['error'] = $this->language->get('error_video_' . $result['error']);
						} else {
							$video = array('type' => 'mp4', 'file' => $file);
						}
					}
				}

				// Captcha
				if (!isset($json['error']) && $this->config->get('captcha_' . $this->config->get('config_captcha') . '_status') && in_array('review', (array)$this->config->get('config_captcha_page'))) {
					$captcha = $this->load->controller('extension/captcha/' . $this->config->get('config_captcha') . '/validate');

					if ($captcha) {
						$json['error'] = $captcha;
					}
				}

				if (!isset($json['error'])) {
					$data = array(
						'name'              => $post['name'],
						'text'              => $post['text'],
						'rating'            => $rating,
						'criteria_values'   => $criteria_values,
						'criteria_group_id' => (int)$criteria_group['criteria_group_id'],
						'images'            => $images,
					);

					if ($video !== null) {
						if ($video['type'] === 'youtube') {
							$data['video'] = array('type' => 'youtube', 'value' => $video['value']);
						} elseif (isset($video['file'])) {
							$data['video_file'] = $video['file'];
						}
					}

					$this->model_catalog_review->addReview($product_id, $data);

					$json['success'] = $this->language->get('text_success');
				}
			}
		} else {
			$json['error'] = $this->language->get('error_product');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function vote() {
		$this->load->language('product/reviews');
		$this->load->language('product/product');

		$json = array();

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && !$this->validateCsrf()) {
			$json['error'] = $this->language->get('error_csrf');
		} elseif ($this->request->server['REQUEST_METHOD'] == 'POST') {
			$review_id = isset($this->request->post['review_id']) ? (int)$this->request->post['review_id'] : 0;
			$vote = isset($this->request->post['vote']) ? (string)$this->request->post['vote'] : '';

			if (!$this->customer->isLogged()) {
				$json['error'] = 'login';
				$json['login_url'] = $this->url->link('account/login');
			} elseif (!in_array($vote, array('like', 'dislike'), true)) {
				$json['error'] = $this->language->get('error_vote');
			} elseif ($review_id <= 0) {
				$json['error'] = $this->language->get('error_review');
			} else {
				$this->load->model('catalog/review');

				if (!$this->model_catalog_review->reviewExists($review_id)) {
					$json['error'] = $this->language->get('error_review');
				} else {
					$result = $this->model_catalog_review->voteReview($review_id, (int)$this->customer->getId(), $vote);

					$json['success'] = $this->language->get('text_vote_success');
					$json['likes'] = $result['likes'];
					$json['dislikes'] = $result['dislikes'];
					$json['my_vote'] = $result['my_vote'];
				}
			}
		} else {
			$json['error'] = $this->language->get('error_review');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Reply to a review (AJAX JSON endpoint). Registered customers only.
	 */
	public function reply() {
		$this->load->language('product/reviews');
		$this->load->language('product/product');

		$json = array();

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && !$this->validateCsrf()) {
			$json['error'] = $this->language->get('error_csrf');
		} elseif ($this->request->server['REQUEST_METHOD'] == 'POST') {
			if (!$this->config->get('config_review_replies_enabled')) {
				$json['error'] = $this->language->get('error_reply_disabled');
			} elseif (!$this->customer->isLogged()) {
				$json['error'] = 'login';
				$json['login_url'] = $this->url->link('account/login');
			} else {
				$product_id = isset($this->request->get['product_id']) ? (int)$this->request->get['product_id'] : 0;
				$review_id = isset($this->request->post['review_id']) ? (int)$this->request->post['review_id'] : 0;
				$text = isset($this->request->post['text']) ? (string)$this->request->post['text'] : '';

				$min_length = (int)$this->config->get('config_review_reply_min_length');
				$max_length = (int)$this->config->get('config_review_reply_max_length');

				if ($min_length < 1) {
					$min_length = 2;
				}

				if ($max_length < $min_length) {
					$max_length = 1000;
				}

				if ($product_id <= 0) {
					$json['error'] = $this->language->get('error_review');
				} elseif ($review_id <= 0) {
					$json['error'] = $this->language->get('error_reply_not_found');
				} elseif (utf8_strlen($text) < $min_length || utf8_strlen($text) > $max_length) {
					$json['error'] = $this->language->get('error_reply_text');
				} elseif ($this->config->get('config_review_honeypot') && isset($this->request->post['website']) && ReviewSpam::honeypotFilled($this->request->post['website'])) {
					$json['error'] = $this->language->get('error_spam');
				} elseif (ReviewSpam::containsSpamPatterns($text)) {
					$json['error'] = $this->language->get('error_spam');
				} else {
					$this->load->model('catalog/review');

					// Rate limit — shared budget with new reviews.
					$limit_count = (int)$this->config->get('config_review_rate_limit_count');
					$limit_minutes = (int)$this->config->get('config_review_rate_limit_minutes');

					if ($limit_count > 0) {
						$ip = isset($this->request->server['REMOTE_ADDR']) ? (string)$this->request->server['REMOTE_ADDR'] : '';
						$recent = $this->model_catalog_review->getRecentReviewCount($ip, (int)$this->customer->getId(), $limit_minutes);

						if (ReviewSpam::isRateLimited($recent, $limit_count)) {
							$json['error'] = $this->language->get('error_rate_limit');
						}
					}

					if (!isset($json['error'])) {
						$name = trim($this->customer->getFirstName() . ' ' . $this->customer->getLastName());

						if ($name === '') {
							$name = $this->customer->getEmail();
						}

						$reply_id = $this->model_catalog_review->addReply($product_id, $review_id, array(
							'name' => $name,
							'text' => $text,
						));

						if ($reply_id <= 0) {
							$json['error'] = $this->language->get('error_reply_not_found');
						} else {
							$approved = (int)$this->config->get('config_review_reply_auto_approve') ? 1 : 0;

							$json['success'] = $approved ? $this->language->get('text_reply_added') : $this->language->get('text_reply_awaiting_moderation');
							$json['approved'] = $approved;
							$json['reply_id'] = $reply_id;
						}
					}
				}
			}
		} else {
			$json['error'] = $this->language->get('error_review');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function getCategoryPath($category_id, $visited = array()) {
		$path = '';

		// Prevent infinite loops if there are circular parent relationships
		if (in_array($category_id, $visited)) {
			return $path;
		}

		$this->load->model('catalog/category');
		$visited[] = $category_id;

		$category_info = $this->model_catalog_category->getCategory($category_id);

		if ($category_info) {
			if ($category_info['parent_id'] && $category_info['parent_id'] != $category_id) {
				$parent_path = $this->getCategoryPath($category_info['parent_id'], $visited);
				$path = $parent_path ? $parent_path . '_' . $category_id : $category_id;
			} else {
				$path = $category_id;
			}
		}

		return $path;
	}

	private function resolveThemeFeatures($setting_key, $defaults = array()) {
		$raw_value = $this->config->get($setting_key);

		if (!is_string($raw_value) || $raw_value === '') {
			return $defaults;
		}

		$decoded = json_decode($raw_value, true);
		if (!is_array($decoded)) {
			return $defaults;
		}

		$language_id = (int)$this->config->get('config_language_id');
		$features = array();

		foreach ($decoded as $feature) {
			if (!is_array($feature)) {
				continue;
			}

			$icon = isset($feature['icon']) ? (string)$feature['icon'] : 'truck';
			if (!preg_match('/^[a-z0-9\-]+$/', $icon)) {
				$icon = 'truck';
			}

			$title = '';
			if (isset($feature['title']) && is_array($feature['title'])) {
				if (isset($feature['title'][$language_id]) && trim((string)$feature['title'][$language_id]) !== '') {
					$title = trim((string)$feature['title'][$language_id]);
				} else {
					foreach ($feature['title'] as $title_candidate) {
						$title_candidate = trim((string)$title_candidate);
						if ($title_candidate !== '') {
							$title = $title_candidate;
							break;
						}
					}
				}
			}

			$text = '';
			if (isset($feature['text']) && is_array($feature['text'])) {
				if (isset($feature['text'][$language_id]) && trim((string)$feature['text'][$language_id]) !== '') {
					$text = trim((string)$feature['text'][$language_id]);
				} else {
					foreach ($feature['text'] as $text_candidate) {
						$text_candidate = trim((string)$text_candidate);
						if ($text_candidate !== '') {
							$text = $text_candidate;
							break;
						}
					}
				}
			}

			if ($title === '' && $text === '') {
				continue;
			}

			$features[] = array(
				'icon' => $icon,
				'title' => $title,
				'text' => $text,
				'sort_order' => isset($feature['sort_order']) ? (int)$feature['sort_order'] : 0
			);
		}

		usort($features, function($a, $b) {
			return (int)$a['sort_order'] <=> (int)$b['sort_order'];
		});

		return $features ? $features : $defaults;
	}
}
