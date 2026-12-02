<?php
class ControllerAccountViewed extends Controller {
	public function index() {
		$this->load->language('account/viewed');

		$this->load->model('account/viewed');
		$this->load->model('catalog/product');
		$this->load->model('tool/image');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = array();

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/home')
		);

		if ($this->customer->isLogged()) {
			$data['breadcrumbs'][] = array(
				'text' => $this->language->get('text_account'),
				'href' => $this->url->link('account/account', '', true)
			);
		}

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('account/viewed', '', true)
		);

		$data['products'] = array();

		$viewed_products = $this->model_account_viewed->getViewedProducts();

		$products_info = $this->model_catalog_product->getProductsByIds(array_map('intval', array_column($viewed_products, 'product_id')));

		// Товары не в наличии — в конец списка
		$in_stock = array();
		$out_of_stock = array();

		foreach ($viewed_products as $viewed_product) {
			$product_info = isset($products_info[(int)$viewed_product['product_id']]) ? $products_info[(int)$viewed_product['product_id']] : array();

			if (ProductStockSorter::isOutOfStock($product_info)) {
				$out_of_stock[] = $viewed_product;
			} else {
				$in_stock[] = $viewed_product;
			}
		}

		$viewed_products = array_merge($in_stock, $out_of_stock);

		foreach ($viewed_products as $viewed_product) {
			$product_info = isset($products_info[(int)$viewed_product['product_id']]) ? $products_info[(int)$viewed_product['product_id']] : false;

			if (!$product_info) {
				continue;
			}

			if ($product_info['image']) {
				$image = $this->model_tool_image->resize(
					$product_info['image'],
					100,
					100
				);
			} else {
				$image = $this->model_tool_image->resize('placeholder.png', 100, 100);
			}

			// Price *and* availability rules live in PricePresenter (docs §29): the
			// out-of-stock / preorder / quantity label is the same decision the cards
			// make, so it must not be re-derived here.
			$pricing = (new \Dockercart\Catalog\PricePresenter($this->registry))->present($product_info);

			$stock = \Dockercart\Catalog\PricePresenter::stockLabel(
				(string)$pricing['stock_state'],
				array(
					'text_instock'     => $this->language->get('text_instock'),
					'text_preorder'    => $this->language->get('text_preorder'),
					'text_out_of_stock' => $this->language->get('text_out_of_stock'),
				),
				(float)$product_info['quantity']
			);

			$is_in_stock = ($product_info['quantity'] > 0) || !empty($product_info['preorder']);

			$price            = $pricing['price'];
			$special          = $pricing['special'];
			$discount_percent = $pricing['discount_percent'];

			$data['products'][] = array(
				'product_id'  => (int)$product_info['product_id'],
				'thumb'       => $image,
				'name'        => $product_info['name'],
				'model'       => $product_info['model'],
				'stock'       => $stock,
				'price'       => $price,
				'special'     => $special,
				'discount'    => $discount_percent,
				'rating'      => !empty($product_info['rating']) ? (float)$product_info['rating'] : 0,
				'reviews'     => !empty($product_info['reviews']) ? (int)$product_info['reviews'] : 0,
				'price_raw'   => (float)$product_info['price'],
				// The whole «цена по запросу» decision (flag + theme switch on a zero
				// price) comes from the presenter; the template must not re-derive it
				// from `price_raw` (docs §29).
				'call_for_price' => (bool)$pricing['call_for_price'],
				'is_in_stock' => $is_in_stock,
				'is_preorder' => !empty($product_info['preorder']),
				'minimum'     => ($product_info['minimum'] > 0 ? (float)$product_info['minimum'] : 1),
				'date_viewed' => date($this->language->get('date_format_short') . ' ' . $this->language->get('time_format'), strtotime($viewed_product['date_modified'])),
				'href'        => $this->url->link('product/product', 'product_id=' . (int)$product_info['product_id'])
			);
		}

		$data['continue'] = $this->customer->isLogged() ? $this->url->link('account/account', '', true) : $this->url->link('common/home');

		$data['text_call_for_price'] = $this->language->get('text_call_for_price');
		$data['text_call_for_price_request'] = $this->language->get('text_call_for_price_request');
		$data = array_merge($data, $this->callForPriceViewData());

		$data['account_menu'] = $this->load->controller('common/account_menu');

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('account/viewed', $data));
	}
}
