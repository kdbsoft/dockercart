<?php
class ControllerExtensionModuleFeatured extends Controller {
	public function index($setting) {
		$this->load->language('extension/module/featured');

		$this->load->model('catalog/product');
		$this->load->model('catalog/category');

		$this->load->model('tool/image');

		$data['products'] = array();

		if (!$setting['limit']) {
			$setting['limit'] = 4;
		}

		if (!empty($setting['product'])) {
			$products = array_slice($setting['product'], 0, (int)$setting['limit']);

			// Build wishlist IDs set once before the product loop
			// Wishlist store toggle (Settings -> Store -> Option, on by default):
			// skip the wishlist read entirely when it is switched off.
			$wishlist_status = $this->config->get('config_wishlist_status');
			$data['wishlist_status'] = $wishlist_status === null ? 1 : (int)$wishlist_status;

			$wishlist_ids = array();
			if (!empty($data['wishlist_status']) && $this->customer->isLogged()) {
				$this->load->model('account/wishlist');
				foreach ($this->model_account_wishlist->getWishlist() as $w) {
					$wishlist_ids[] = (int)$w['product_id'];
				}
			} elseif (!empty($data['wishlist_status']) && isset($this->session->data['wishlist'])) {
				$wishlist_ids = array_map('intval', $this->session->data['wishlist']);
			}

			$products_info = $this->model_catalog_product->getProductsByIds(array_map('intval', $products));

			$product_categories_map = array();
			if ($products_info) {
				$product_categories_map = $this->model_catalog_category->getProductCategoryNames(array_keys($products_info));
			}

			foreach ($products as $product_id) {
				$product_info = isset($products_info[(int)$product_id]) ? $products_info[(int)$product_id] : false;

				if ($product_info) {
					if ($product_info['image']) {
						$image = $this->model_tool_image->resize($product_info['image'], $setting['width'], $setting['height']);
					} else {
						$image = $this->model_tool_image->resize('placeholder.png', $setting['width'], $setting['height']);
					}

					// Every price rule (base-currency normalisation, special, tax, guest
					// visibility, «цена по запросу», availability) lives in PricePresenter —
					// this module used to keep its own copy and ignored
					// `dockercart_theme_call_for_price_status`, so a card could advertise «0»
					// and a cart button for a request-only product.
					$pricing = (new \Dockercart\Catalog\PricePresenter($this->registry))->present($product_info);

					$price = $pricing['price'];
					$special = $pricing['special'];
					$discount_percent = (int)$pricing['discount_percent'];
					$tax = $pricing['tax_amount'];

					$rating = \Dockercart\Catalog\PricePresenter::showRating($this->config->get('config_review_status'))
						? $product_info['rating']
						: false;


					$stock_quantity = (int)$product_info['quantity'];

					$stock = \Dockercart\Catalog\PricePresenter::stockLabel((string)$pricing['stock_state'], array(
						'text_instock'      => $this->language->get('text_instock'),
						'text_out_of_stock' => $this->language->get('text_out_of_stock'),
						'text_preorder'     => $this->language->get('text_preorder'),
					), (float)$stock_quantity);

					$category_name = '';
					$category_id = 0;

					if (isset($product_categories_map[(int)$product_info['product_id']])) {
						$category_id = (int)$product_categories_map[(int)$product_info['product_id']]['category_id'];
						$category_name = $product_categories_map[(int)$product_info['product_id']]['name'];
					}

					$data['products'][] = array(
						'product_id'  => $product_info['product_id'],
						'thumb'       => $image,
						'name'        => $product_info['name'],
						'model'       => $product_info['model'],
						'manufacturer'=> isset($product_info['manufacturer']) ? $product_info['manufacturer'] : '',
						'category'    => $category_name,
						'category_id' => $category_id,
						'description' => utf8_substr(strip_tags(html_entity_decode($product_info['description'], ENT_QUOTES, 'UTF-8')), 0, $this->config->get('theme_' . $this->config->get('config_theme') . '_product_description_length')) . '..',
						'price'       => $price,
						'price_raw'   => (float)$product_info['price'],
						'special'     => $special,
						'discount'    => $discount_percent,
						'tax'         => $tax,
						'stock'       => $stock,
						'is_in_stock' => (bool)$pricing['buyable'],
						'is_preorder' => (string)$pricing['stock_state'] === \Dockercart\Catalog\PricePresenter::STOCK_PREORDER,
						'rating'      => $rating,
						'reviews'     => $product_info['reviews'],
						'rating_distribution' => isset($product_info['rating_distribution']) ? $product_info['rating_distribution'] : array(),
					'in_wishlist' => in_array((int)$product_info['product_id'], $wishlist_ids) ? 1 : 0,
					'has_gift'    => !empty($product_info['has_gift']),
					'holiday_sale'    => isset($product_info['holiday_sale']) && is_array($product_info['holiday_sale']) ? $product_info['holiday_sale'] : null,
					'call_for_price' => (bool)$pricing['call_for_price'],
						'href'        => $this->url->link('product/product', 'product_id=' . $product_info['product_id']),
						'reviews_url' => $this->url->link('product/reviews', 'product_id=' . $product_info['product_id'])
					);
				}
			}

			$categories_map = array();
			foreach ($data['products'] as $p) {
				if ($p['category_id'] > 0 && $p['category'] !== '') {
					$categories_map[$p['category_id']] = $p['category'];
				}
			}
			$categories = array();
			foreach ($categories_map as $cid => $cname) {
				$categories[] = array('category_id' => $cid, 'name' => $cname);
			}
			$data['categories'] = $categories;
			$data['category_filter'] = !empty($setting['category_filter']) ? (int)$setting['category_filter'] : 0;
			$data['text_all_categories'] = $this->language->get('text_all_categories');
			$data['text_other'] = $this->language->get('text_other');
		}

		if ($data['products']) {
			// Language strings for template
			$data['text_reviews'] = $this->language->get('text_reviews');
			$data['show_distribution'] = (int)$this->config->get('config_review_show_distribution');
			$data['text_section_small'] = $this->language->get('text_section_small');
			$data['text_quick_view'] = $this->language->get('text_quick_view');
			$data['text_instock'] = $this->language->get('text_instock');
			$data['button_cart'] = $this->language->get('button_cart');
			$data['heading_title'] = $this->language->get('heading_title');
			$this->load->language('product/product');
			$data['text_gift_badge'] = $this->language->get('text_gift_badge');
			$data['text_call_for_price'] = $this->language->get('text_call_for_price');
			$data['text_call_for_price_request'] = $this->language->get('text_call_for_price_request');
			$data['text_all_reviews'] = $this->language->get('text_all_reviews');

			// Call for price
			$data = array_merge($data, $this->callForPriceViewData());

			return $this->load->view('extension/module/featured', $data);
		}
	}
}
