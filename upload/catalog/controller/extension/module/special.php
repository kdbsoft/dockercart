<?php
class ControllerExtensionModuleSpecial extends Controller {
	public function index($setting) {
		$this->load->language('extension/module/special');

		$this->load->model('catalog/product');
		$this->load->model('catalog/category');

		$this->load->model('tool/image');

		$data['products'] = array();

		// Prepare wishlist ids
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

		$filter_data = array(
			'sort'  => 'pd.name',
			'order' => 'ASC',
			'start' => 0,
			'limit' => $setting['limit']
		);

		$results = $this->model_catalog_product->getProductSpecials($filter_data);

		if ($results) {
			$product_categories_map = $this->model_catalog_category->getProductCategoryNames(array_keys($results));

			foreach ($results as $result) {
				$product_info = $result;
				if (!$product_info) {
					continue;
				}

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

				if (isset($product_categories_map[(int)$product_info['product_id']])) {
					$category_name = $product_categories_map[(int)$product_info['product_id']]['name'];
				}

				$data['products'][] = array(
					'product_id'  => $product_info['product_id'],
					'thumb'       => $image,
					'name'        => $product_info['name'],
					'model'       => $product_info['model'],
					'manufacturer'=> isset($product_info['manufacturer']) ? $product_info['manufacturer'] : '',
					'category'    => $category_name,
					'description' => utf8_substr(trim(strip_tags(html_entity_decode($product_info['description'], ENT_QUOTES, 'UTF-8'))), 0, $this->config->get('theme_' . $this->config->get('config_theme') . '_product_description_length')) . '..',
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

			// Link to all special offers page
			$data['section_href'] = $this->url->link('product/special');

			// Load product special language strings for common labels
			$this->load->language('product/special');

			// UI strings used in the template
			$data['heading_title'] = $this->language->get('heading_title');
			// small badge/caption shown above the title — use the short "sale" label to avoid duplicating the full heading
			$data['text_special'] = $this->language->get('text_sale');
			$data['text_quick_view'] = $this->language->get('text_quick_view');
			$data['text_sale'] = $this->language->get('text_sale');
			$data['text_special_tagline'] = $this->language->get('text_special_tagline');
			$data['text_products'] = $this->language->get('text_products');
			// Module-specific / common strings
			$data['text_view_all'] = $this->language->get('text_view_all');
			$data['button_cart'] = $this->language->get('button_cart');
			$data['text_reviews'] = $this->language->get('text_reviews');
			$data['show_distribution'] = (int)$this->config->get('config_review_show_distribution');
			$data['text_instock'] = $this->language->get('text_instock');
			$this->load->language('product/product');
			$data['text_gift_badge'] = $this->language->get('text_gift_badge');
			$data['text_call_for_price'] = $this->language->get('text_call_for_price');
			$data['text_call_for_price_request'] = $this->language->get('text_call_for_price_request');
			$data['text_all_reviews'] = $this->language->get('text_all_reviews');

			// Call for price
			$data = array_merge($data, $this->callForPriceViewData());

			return $this->load->view('extension/module/special', $data);
		}
	}
}
