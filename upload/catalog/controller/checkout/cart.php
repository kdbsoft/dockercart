<?php
class ControllerCheckoutCart extends Controller {
	public function index() {
		$this->load->language('checkout/cart');

		$this->document->setTitle($this->language->get('heading_title'));

		// Breadcrumbs are built before the cart data: loading the checkout language
		// file (reward block strings) redefines `heading_title`, and the trail must
		// keep saying "Shopping Cart" (the H1 has always taken the last loaded one).
		$breadcrumbs = array();

		$breadcrumbs[] = array(
			'href' => $this->url->link('common/home'),
			'text' => $this->language->get('text_home')
		);

		$breadcrumbs[] = array(
			'href' => $this->url->link('checkout/cart'),
			'text' => $this->language->get('heading_title')
		);

		// One-shot session messages are consumed by the full page render only: an
		// AJAX fragment must never re-print a `success` banner on every update.
		$data = $this->buildCartData('', true);

		$data['breadcrumbs'] = $breadcrumbs;

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		// An empty cart renders the page's own empty state (checkout/partials/cart_body),
		// not error/not_found — so a full load and an AJAX swap show the same thing.
		$this->response->setOutput($this->load->view('checkout/cart', $data));
	}

	/**
	 * AJAX: the whole cart body as one HTML fragment plus the header cart widget.
	 *
	 * Every cart mutation answers with this envelope, so the storefront never reloads
	 * to show a new line price, a gift that appeared or the empty state — the
	 * fragment is rendered by the very same Twig partial the page uses.
	 */
	public function info() {
		$this->cartResponse($this->buildCartData());
	}

	/**
	 * AJAX: apply or clear the reward points spent on this cart.
	 *
	 * The cart page posts form data (unlike the one-page checkout, which posts JSON),
	 * so a dedicated action lives here instead of reusing `dockercart_checkout/reward`.
	 * "How many points may be spent" is `Dockercart\Checkout\Reward`, the same rule the
	 * checkout endpoint uses.
	 */
	public function reward() {
		$this->load->language('checkout/cart');
		$this->load->language('checkout/dockercart_checkout');

		$json = array();

		if (!$this->validateCsrf()) {
			$message = $this->language->get('error_csrf');

			$this->cartResponse($this->buildCartData($message), array('success' => false, 'error' => $message, 'error_message' => $message));
			return;
		}

		$points = isset($this->request->post['reward']) ? abs((int)$this->request->post['reward']) : 0;

		if ($points > 0) {
			$maximum = $this->customer->isLogged() && $this->config->get('total_reward_status')
				? \Dockercart\Checkout\Reward::maximum((int)$this->customer->getRewardPoints(), $this->cart->getProducts())
				: 0;

			if ($points > $maximum) {
				$message = sprintf($this->language->get('error_reward_max'), $maximum);

				$this->cartResponse($this->buildCartData($message), array('success' => false, 'error' => $message, 'error_message' => $message));
				return;
			}

			$this->session->data['reward'] = $points;

			$json['success'] = $this->language->get('text_reward_applied');
		} else {
			unset($this->session->data['reward']);

			$json['success'] = $this->language->get('text_reward_removed');
		}

		// Points only move the totals — the chosen shipping/payment methods stay valid.
		$this->cartResponse($this->buildCartData(), $json);
	}

	/**
	 * Everything the cart body needs.
	 *
	 * `$error_warning` overrides the computed warning (the AJAX actions pass their
	 * validation message here so it renders inside the fragment); `$consume_messages`
	 * reads and clears the one-shot session messages (full page render only).
	 */
	private function buildCartData($error_warning = '', $consume_messages = false) {
		$this->load->language('checkout/cart');

		$data = array();

		if ($error_warning === '' && !$this->cart->hasStock() && (!$this->config->get('config_stock_checkout') || $this->config->get('config_stock_warning'))) {
			$error_warning = $this->language->get('error_stock');
		}

		if ($consume_messages) {
			if ($error_warning === '' && isset($this->session->data['error'])) {
				$error_warning = $this->session->data['error'];
			}

			unset($this->session->data['error']);

			$data['success'] = isset($this->session->data['success']) ? $this->session->data['success'] : '';
			$data['abandoned_restored'] = isset($this->session->data['abandoned_restored']);

			unset($this->session->data['success']);
			unset($this->session->data['abandoned_restored']);
		} else {
			$data['success'] = '';
			$data['abandoned_restored'] = false;
		}

		$data['error_warning'] = $error_warning;
		$data['error_cart_update'] = $this->language->get('error_cart_update');

		if (!\Dockercart\Catalog\PricePresenter::isVisible($this->customer->isLogged(), $this->config->get('config_customer_price'))) {
			$data['attention'] = sprintf($this->language->get('text_login'), $this->url->link('account/login'), $this->url->link('account/register'));
		} else {
			$data['attention'] = '';
		}

		$data['action'] = $this->url->link('checkout/cart/edit', '', true);
		$data['csrf_token'] = $this->csrfToken();

		$this->load->model('tool/image');
		$this->load->model('tool/upload');

		$products = $this->cart->getProducts();

		$data['products'] = array();

		foreach ($products as $product) {
			$product_total = 0;

			foreach ($products as $product_2) {
				if ($product_2['product_id'] == $product['product_id']) {
					$product_total += $product_2['quantity'];
				}
			}

			if ($product['minimum'] > $product_total) {
				$data['error_warning'] = sprintf($this->language->get('error_minimum'), $product['name'], $this->formatQuantity($product['minimum']));
			}

			if ($product['image']) {
				$image = $this->model_tool_image->resize($product['image'], $this->config->get('theme_' . $this->config->get('config_theme') . '_image_cart_width'), $this->config->get('theme_' . $this->config->get('config_theme') . '_image_cart_height'));
			} else {
				$image = '';
			}

			$option_data = array();

			foreach ($product['option'] as $option) {
				if ($option['type'] != 'file') {
					$value = $option['value'];
				} else {
					$upload_info = $this->model_tool_upload->getUploadByCode($option['value']);

					if ($upload_info) {
						$value = $upload_info['name'];
					} else {
						$value = '';
					}
				}

				$option_data[] = array(
					'name'  => $option['name'],
					'value' => (utf8_strlen($value) > 20 ? utf8_substr($value, 0, 20) . '..' : $value)
				);
			}

			// Display prices
			if (\Dockercart\Catalog\PricePresenter::isVisible($this->customer->isLogged(), $this->config->get('config_customer_price'))) {
				// Tax + formatting only: a cart line is already final (options, quantity
				// discounts, BXGY) and already in the session currency (docs §29).
				$line_amounts = (new \Dockercart\Catalog\PricePresenter($this->registry))->lineAmounts($product, (float)$product['quantity']);
				$unit_price = $line_amounts['unit_taxed'];

				// BXGY already applied to the cart line price by Cart::getProducts();
				// here we only surface the original price / discount text.
				$original_price = $price = $unit_price;
				$original_total = $total = $unit_price * $product['quantity'];
				$bxgy_original_price_fmt = !empty($product['bxgy_applied']) ? $product['bxgy_original_price'] : false;
				$bxgy_discount_text = !empty($product['bxgy_applied']) ? $product['bxgy_text'] : '';

				$price = $this->currency->format($price, $this->session->data['currency']);
				$total = $this->currency->format($total, $this->session->data['currency']);
			} else {
				$price = false;
				$total = false;
				$bxgy_original_price_fmt = false;
				$bxgy_discount_text = '';
			}

			$product_data = array(
				'cart_id'   => $product['cart_id'],
				'thumb'     => $image,
				'name'      => $product['name'],
				'model'     => $product['model'],
				'option'    => $option_data,
				'quantity'  => $this->formatQuantity($product['quantity']),
				'minimum'   => $this->formatQuantity($product['minimum']),
				'quantity_step' => $this->formatQuantity(\Dockercart\Catalog\QuantityPolicy::step($product)),
				'stock'     => $product['stock'] ? true : !(!$this->config->get('config_stock_checkout') || $this->config->get('config_stock_warning')),
				'preorder'  => !empty($product['preorder']),
				'reward'    => ($product['reward'] ? sprintf($this->language->get('text_points'), $product['reward']) : ''),
				'price'     => $price,
				'total'     => $total,
				'href'      => $this->url->link('product/product', 'product_id=' . $product['product_id'])
			);

			if ($bxgy_original_price_fmt) {
				$product_data['bxgy_original_price'] = $bxgy_original_price_fmt;
				$product_data['bxgy_discount_text'] = $bxgy_discount_text;
			}

			$data['products'][] = $product_data;
		}

		// Gift Voucher
		$data['vouchers'] = array();

		if (!empty($this->session->data['vouchers'])) {
			foreach ($this->session->data['vouchers'] as $key => $voucher) {
				$data['vouchers'][] = array(
					'key'         => $key,
					'description' => $voucher['description'],
					'amount'      => $this->currency->format($voucher['amount'], $this->session->data['currency'])
				);
			}
		}

		// Weight badge in the hero — only meaningful while the cart has something in it.
		if ($this->config->get('config_cart_weight') && ($data['products'] || $data['vouchers'])) {
			$data['weight'] = $this->weight->format($this->cart->getWeight(), $this->config->get('config_weight_class_id'), $this->language->get('decimal_point'), $this->language->get('thousand_point'));
		} else {
			$data['weight'] = '';
		}

		// Product Gifts
		$this->load->model('catalog/product');
		$this->load->language('product/product');

		$data['gifts'] = array();

		$gifts_map = $this->model_catalog_product->getProductGiftsByIds(array_column($products, 'product_id'));
		$gifts_map = $this->model_catalog_product->hydrateGiftVariants($gifts_map ? array_merge(...array_values($gifts_map)) : array());
		$gifts_by_pid = array();

		foreach ($gifts_map as $gift) {
			$gifts_by_pid[(int)$gift['product_id']][] = $gift;
		}

		foreach ($products as $product) {
			$gifts = isset($gifts_by_pid[(int)$product['product_id']]) ? $gifts_by_pid[(int)$product['product_id']] : array();

			foreach ($gifts as $gift) {
				if ($product['quantity'] >= (int)$gift['minimum_quantity']) {
					if ($gift['image']) {
						$gift_image = $this->model_tool_image->resize($gift['image'], $this->config->get('theme_' . $this->config->get('config_theme') . '_image_cart_width'), $this->config->get('theme_' . $this->config->get('config_theme') . '_image_cart_height'));
					} else {
						$gift_image = $this->model_tool_image->resize('placeholder.png', $this->config->get('theme_' . $this->config->get('config_theme') . '_image_cart_width'), $this->config->get('theme_' . $this->config->get('config_theme') . '_image_cart_height'));
					}

					$data['gifts'][] = array(
						'name'  => $gift['name'],
						'image' => $gift_image,
						'price' => (new \Dockercart\Catalog\PricePresenter($this->registry))->lineAmounts(array('price' => $gift['price'], 'tax_class_id' => $product['tax_class_id']))['unit'],
						'href'  => $this->url->link('product/product', 'product_id=' . $gift['gift_product_id'])
					);
				}
			}
		}

		$data['text_gift'] = $this->language->get('text_gift');
		$data['text_free'] = $this->language->get('text_free');

		// Reward points block strings (defined in checkout language file)
		$this->load->language('checkout/dockercart_checkout');

		$data['text_reward_points'] = $this->language->get('text_reward_points');
		$data['button_apply_reward'] = $this->language->get('button_apply_reward');
		$data['text_reward_applied'] = $this->language->get('text_reward_applied');
		$data['button_remove'] = $this->language->get('button_remove');

		$totals = $this->calculateTotals();

		$data['totals'] = $totals['totals'];
		$data['total_text'] = $this->currency->format($totals['total'], $this->session->data['currency']);

		$data['continue'] = '/';

		// Total reward points the customer will earn for this order
		$total_reward = 0;

		foreach ($products as $product) {
			$total_reward += (int)$product['reward'];
		}

		$data['total_reward'] = $total_reward;

		// Reward points the customer can spend: only when the reward total is
		// enabled, otherwise points could be applied but never change the totals
		// (extension/total/reward/index() applies the same rule).
		if ($this->customer->isLogged() && $this->config->get('total_reward_status')) {
			$data['reward_max'] = \Dockercart\Checkout\Reward::maximum((int)$this->customer->getRewardPoints(), $products);
			$data['reward_applied'] = isset($this->session->data['reward']) ? (int)$this->session->data['reward'] : 0;
		} else {
			$data['reward_max'] = 0;
			$data['reward_applied'] = 0;
		}

		$data['checkout'] = $this->url->link('checkout/checkout', '', true);

		return $data;
	}

	/**
	 * The store's totals for the current cart, formatted for display.
	 *
	 * One implementation for the page, for `info()` and for every AJAX action — a
	 * second copy of this loop is how a cart page and its AJAX answer start to
	 * disagree about the grand total.
	 */
	private function calculateTotals() {
		$this->load->model('setting/extension');

		$totals = array();
		$taxes = $this->cart->getTaxes();
		$total = 0;

		// Because __call can not keep var references so we put them into an array.
		$total_data = array(
			'totals' => &$totals,
			'taxes'  => &$taxes,
			'total'  => &$total
		);

		// Display prices
		if (\Dockercart\Catalog\PricePresenter::isVisible($this->customer->isLogged(), $this->config->get('config_customer_price'))) {
			$sort_order = array();

			$results = $this->model_setting_extension->getExtensions('total');

			foreach ($results as $key => $value) {
				$sort_order[$key] = $this->config->get('total_' . $value['code'] . '_sort_order');
			}

			array_multisort($sort_order, SORT_ASC, $results);

			foreach ($results as $result) {
				if ($this->config->get('total_' . $result['code'] . '_status')) {
					$this->load->model('extension/total/' . $result['code']);

					// We have to put the totals in an array so that they pass by reference.
					$this->{'model_extension_total_' . $result['code']}->getTotal($total_data);
				}
			}

			$sort_order = array();

			foreach ($totals as $key => $value) {
				$sort_order[$key] = $value['sort_order'];
			}

			array_multisort($sort_order, SORT_ASC, $totals);
		}

		$formatted = array();

		foreach ($totals as $row) {
			$formatted[] = array(
				'title' => $row['title'],
				'text'  => $this->currency->format($row['value'], $this->session->data['currency'])
			);
		}

		return array(
			'totals' => $formatted,
			'total'  => (float)$total
		);
	}

	/**
	 * Answers with the current cart state as JSON: the rendered body fragment, the
	 * header cart widget (badge + drawer) and the few numbers the storefront mirrors
	 * outside the fragment (weight badge, item count). `$json` carries success/error.
	 */
	private function cartResponse(array $data, array $json = array()) {
		$items = $this->cart->countProducts() + (isset($this->session->data['vouchers']) ? count($this->session->data['vouchers']) : 0);

		$json['html'] = $this->load->view('checkout/partials/cart_body', $data);
		$json['cart_widget'] = (string)$this->load->controller('common/cart');
		$json['empty'] = empty($data['products']) && empty($data['vouchers']);
		$json['totals'] = isset($data['totals']) ? $data['totals'] : array();
		$json['items'] = $items;
		$json['weight'] = isset($data['weight']) ? $data['weight'] : '';
		$json['total'] = sprintf($this->language->get('text_items'), $items, isset($data['total_text']) ? $data['total_text'] : '');

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function normalizeQuantity($value, $default = 1.0) {
		$normalized = str_replace(',', '.', trim((string)$value));

		if (!is_numeric($normalized)) {
			return (float)$default;
		}

		return round((float)$normalized, 2);
	}

	private function getMinimumQuantity($product_info) {
		return \Dockercart\Catalog\QuantityPolicy::minimum($product_info);
	}

	private function getQuantityStep($product_info) {
		return \Dockercart\Catalog\QuantityPolicy::step($product_info);
	}

	private function isQuantityByStep($quantity, $step) {
		return \Dockercart\Catalog\QuantityPolicy::isByStep((float)$quantity, (float)$step);
	}

	private function formatQuantity($quantity) {
		return \Dockercart\Catalog\QuantityPolicy::format((float)$quantity);
	}

	private function validateRequestedQuantity($product_info, $quantity, &$json, $error_key = 'quantity') {
		$minimum = $this->getMinimumQuantity($product_info);
		$step = $this->getQuantityStep($product_info);

		if ($quantity < $minimum || !$this->isQuantityByStep($quantity, $step)) {
			$json['error'][$error_key] = sprintf(
				$this->language->get('error_quantity_step'),
				$product_info['name'],
				$this->formatQuantity($minimum),
				$this->formatQuantity($step)
			);

			return false;
		}

		return true;
	}

	public function add() {
		$this->load->language('checkout/cart');

		$json = array();

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && !$this->validateCsrf()) {
			$json['error']['csrf'] = $this->language->get('error_csrf');

			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (isset($this->request->post['product_id'])) {
			$product_id = (int)$this->request->post['product_id'];
		} else {
			$product_id = 0;
		}

		$this->load->model('catalog/product');

		$product_info = $this->model_catalog_product->getProduct($product_id);

		if ($product_info) {
			$cfp_by_theme = $this->config->get('dockercart_theme_call_for_price_status') && ((float)$product_info['price'] <= 0);

			if (!empty($product_info['call_for_price']) || $cfp_by_theme) {
				$json['error']['call_for_price'] = $this->language->get('error_call_for_price');
			}

			if ((float)$product_info['quantity'] <= 0 && empty($product_info['preorder']) && !$this->config->get('config_stock_checkout') && empty($product_info['is_configurable'])) {
				$json['error']['stock'] = $this->language->get('error_stock');
			}

			$default_quantity = $this->getMinimumQuantity($product_info);

			if (isset($this->request->post['quantity'])) {
				$quantity = $this->normalizeQuantity($this->request->post['quantity'], $default_quantity);
			} else {
				$quantity = $default_quantity;
			}

			if (isset($this->request->post['option'])) {
				$option = array_filter($this->request->post['option']);
			} else {
				$option = array();
			}

			$product_options = $this->model_catalog_product->getProductOptions($this->request->post['product_id']);

			foreach ($product_options as $product_option) {
				// Configurable-product axes are required only until a valid
				// variant_id is supplied — a variant already pins the exact
				// option combination, so the axis values are implied.
				$is_axis = !empty($product_option['is_configurable_axis']);

				if ($is_axis && !empty($option['variant_id'])) {
					continue;
				}

				if ($product_option['required'] && empty($option[$product_option['product_option_id']])) {
					$json['error']['option'][$product_option['product_option_id']] = sprintf($this->language->get('error_required'), $product_option['name']);
				}
			}

			if (!empty($product_info['is_configurable'])) {
				if (empty($option['variant_id'])) {
					$json['error']['variant'] = $this->language->get('error_variant_required');
				} else {
					$pc = new ProductConfigurable($this->registry);
					$variant_info = $pc->getVariant((int)$option['variant_id']);

					if (!$variant_info || empty($variant_info['status']) || (int)$variant_info['product_id'] !== (int)$product_id) {
						$json['error']['variant'] = $this->language->get('error_variant_invalid');
					} elseif ((float)$variant_info['quantity'] <= 0 && empty($product_info['preorder']) && !$this->config->get('config_stock_checkout')) {
						$json['error']['stock'] = $this->language->get('error_stock');
					}
				}
			}

			if (!$json && $this->validateRequestedQuantity($product_info, $quantity, $json)) {
				$this->cart->add($this->request->post['product_id'], $quantity, $option);

				$json['success'] = sprintf($this->language->get('text_success'), $this->url->link('product/product', 'product_id=' . $this->request->post['product_id']), $product_info['name'], $this->url->link('checkout/cart'));

				// Unset all shipping and payment methods
				unset($this->session->data['shipping_method']);
				unset($this->session->data['shipping_methods']);
				unset($this->session->data['payment_method']);
				unset($this->session->data['payment_methods']);

				// Totals
				$this->load->model('setting/extension');

				$totals = array();
				$taxes = $this->cart->getTaxes();
				$total = 0;

				// Because __call can not keep var references so we put them into an array.
				$total_data = array(
					'totals' => &$totals,
					'taxes'  => &$taxes,
					'total'  => &$total
				);

				// Display prices
				if (\Dockercart\Catalog\PricePresenter::isVisible($this->customer->isLogged(), $this->config->get('config_customer_price'))) {
					$sort_order = array();

					$results = $this->model_setting_extension->getExtensions('total');

					foreach ($results as $key => $value) {
						$sort_order[$key] = $this->config->get('total_' . $value['code'] . '_sort_order');
					}

					array_multisort($sort_order, SORT_ASC, $results);

					foreach ($results as $result) {
						if ($this->config->get('total_' . $result['code'] . '_status')) {
							$this->load->model('extension/total/' . $result['code']);

							// We have to put the totals in an array so that they pass by reference.
							$this->{'model_extension_total_' . $result['code']}->getTotal($total_data);
						}
					}

					$sort_order = array();

					foreach ($totals as $key => $value) {
						$sort_order[$key] = $value['sort_order'];
					}

					array_multisort($sort_order, SORT_ASC, $totals);
				}

				$json['total'] = sprintf($this->language->get('text_items'), $this->cart->countProducts() + (isset($this->session->data['vouchers']) ? count($this->session->data['vouchers']) : 0), $this->currency->format($total, $this->session->data['currency']));
			} else {
				if (isset($json['error']['option'])) {
					$json['redirect'] = str_replace('&amp;', '&', $this->url->link('product/product', 'product_id=' . $this->request->post['product_id']));
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function addBundle() {
		$this->load->language('checkout/cart');

		$json = array();

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && !$this->validateCsrf()) {
			$json['error']['csrf'] = $this->language->get('error_csrf');

			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode($json));

			return;
		}

		if (isset($this->request->post['bundle_id'])) {
			$bundle_id = (int)$this->request->post['bundle_id'];
		} else {
			$bundle_id = 0;
		}

		if ($bundle_id) {
			$bundle_lib = new ProductBundle($this->registry);

			if (!$bundle_lib->isBundleValid($bundle_id)) {
				$json['error'] = $this->language->get('error_bundle_invalid');

				$this->response->addHeader('Content-Type: application/json');
				$this->response->setOutput(json_encode($json));

				return;
			}

			$bundle_products = $bundle_lib->getBundleProducts($bundle_id);

			if (count($bundle_products) >= 2) {
				$this->load->model('catalog/product');

				$bundle_products_info = $this->model_catalog_product->getProductsByIds(array_map('intval', array_column($bundle_products, 'product_id')));

				$pc_bundle = new ProductConfigurable($this->registry);

				foreach ($bundle_products as $bp) {
					$bp_product_id = (int)$bp['product_id'];
					$bp_variant_id = isset($bp['variant_id']) ? (int)$bp['variant_id'] : 0;
					$product_info = isset($bundle_products_info[$bp_product_id]) ? $bundle_products_info[$bp_product_id] : false;

					if ($product_info) {
						if (!empty($product_info['call_for_price'])) {
							$json['error'] = $this->language->get('error_call_for_price');
							break;
						}

						$bundle_option = array();

						if ($bp_variant_id > 0) {
							$variant_info = $pc_bundle->getVariant($bp_variant_id);

							if (!$variant_info || (int)$variant_info['product_id'] !== $bp_product_id || empty($variant_info['status'])) {
								$json['error'] = $this->language->get('error_bundle_invalid');
								break;
							}

							if ((float)$variant_info['quantity'] <= 0 && empty($product_info['preorder']) && !$this->config->get('config_stock_checkout')) {
								$json['error'] = $this->language->get('error_stock');
								break;
							}

							$bundle_option = array('variant_id' => $bp_variant_id);
						} elseif ((float)$product_info['quantity'] <= 0 && empty($product_info['preorder']) && !$this->config->get('config_stock_checkout')) {
							$json['error'] = $this->language->get('error_stock');
							break;
						}

						$default_quantity = $this->getMinimumQuantity($product_info);
						$this->cart->add($bp_product_id, $default_quantity, $bundle_option);
					}
				}

				if (!isset($json['error'])) {
						$json['success'] = sprintf($this->language->get('text_success_bundle'), $this->url->link('checkout/cart'));

						unset($this->session->data['shipping_method']);
						unset($this->session->data['shipping_methods']);
						unset($this->session->data['payment_method']);
						unset($this->session->data['payment_methods']);

						$this->load->model('setting/extension');

						$totals = array();
						$taxes = $this->cart->getTaxes();
						$total = 0;

						$total_data = array(
							'totals' => &$totals,
							'taxes'  => &$taxes,
							'total'  => &$total
						);

						if (\Dockercart\Catalog\PricePresenter::isVisible($this->customer->isLogged(), $this->config->get('config_customer_price'))) {
							$sort_order = array();

							$results = $this->model_setting_extension->getExtensions('total');

							foreach ($results as $key => $value) {
								$sort_order[$key] = $this->config->get('total_' . $value['code'] . '_sort_order');
							}

							array_multisort($sort_order, SORT_ASC, $results);

							foreach ($results as $result) {
								if ($this->config->get('total_' . $result['code'] . '_status')) {
									$this->load->model('extension/total/' . $result['code']);

									$this->{'model_extension_total_' . $result['code']}->getTotal($total_data);
								}
							}

							$sort_order = array();

							foreach ($totals as $key => $value) {
								$sort_order[$key] = $value['sort_order'];
							}

							array_multisort($sort_order, SORT_ASC, $totals);
						}

					$json['total'] = sprintf($this->language->get('text_items'), $this->cart->countProducts() + (isset($this->session->data['vouchers']) ? count($this->session->data['vouchers']) : 0), $this->currency->format($total, $this->session->data['currency']));
				}
			} else {
				$json['error'] = $this->language->get('error_bundle_invalid');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function edit() {
		$this->load->language('checkout/cart');

		$json = array();

		$is_ajax = (isset($this->request->server['HTTP_X_REQUESTED_WITH'])
			&& strtolower($this->request->server['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && !$this->validateCsrf()) {
			if (!$is_ajax) {
				$this->session->data['error'] = $this->language->get('error_csrf');
				$this->response->redirect($this->url->link('checkout/cart'));
				return;
			}

			$message = $this->language->get('error_csrf');

			$this->cartResponse($this->buildCartData($message), array('success' => false, 'error' => $message, 'error_message' => $message));
			return;
		}

		// Support single-key AJAX call: key=<cart_id>&quantity=<qty>
		if (isset($this->request->post['key']) && isset($this->request->post['quantity'])) {
			$quantities = array((int)$this->request->post['key'] => $this->request->post['quantity']);
		} elseif (!empty($this->request->post['quantity']) && is_array($this->request->post['quantity'])) {
			// quantity[cart_id]=qty (array form from AJAX or full-page form)
			$quantities = $this->request->post['quantity'];
		} else {
			$quantities = array();
		}

		$cart_products = array();

		foreach ($this->cart->getProducts() as $cart_product) {
			$cart_products[$cart_product['cart_id']] = $cart_product;
		}

		if ($quantities) {
			$normalized_quantities = array();

			foreach ($quantities as $key => $value) {
				$cart_id = (int)$key;
				$quantity = $this->normalizeQuantity($value, 0);

				if ($quantity <= 0) {
					$normalized_quantities[$cart_id] = 0;
					continue;
				}

				if (isset($cart_products[$cart_id])) {
					$this->validateRequestedQuantity($cart_products[$cart_id], $quantity, $json, $cart_id);
				}

				$normalized_quantities[$cart_id] = $quantity;
			}

			if (isset($json['error'])) {
				$message = reset($json['error']);

				if (!$is_ajax) {
					$this->session->data['error'] = $message;
					$this->response->redirect($this->url->link('checkout/cart'));
					return;
				}

				$json['success'] = false;
				$json['error_message'] = $message;

				// The fragment carries the server's own line state, so the input snaps
				// back to the real quantity and the banner explains why.
				$this->cartResponse($this->buildCartData($message), $json);
				return;
			}

			foreach ($normalized_quantities as $cart_id => $quantity) {
				if ($quantity > 0) {
					$this->cart->update($cart_id, $quantity);
				} else {
					// Quantity 0 means "remove": an UPDATE would leave a ghost line in the cart.
					$this->cart->remove($cart_id);
				}
			}

			unset($this->session->data['shipping_method']);
			unset($this->session->data['shipping_methods']);
			unset($this->session->data['payment_method']);
			unset($this->session->data['payment_methods']);
			unset($this->session->data['reward']);

			if (!$is_ajax) {
				// Full-page form submit — redirect back as before
				$this->session->data['success'] = $this->language->get('text_remove');
				$this->response->redirect($this->url->link('checkout/cart'));
				return;
			}

			$this->cartResponse($this->buildCartData(), array('success' => true));
			return;
		}

		$message = $this->language->get('error_cart_update');

		$this->cartResponse($this->buildCartData($message), array('success' => false, 'error' => $message, 'error_message' => $message));
	}

	public function remove() {
		$this->load->language('checkout/cart');

		if (!$this->validateCsrf()) {
			$message = $this->language->get('error_csrf');

			$this->cartResponse($this->buildCartData($message), array('success' => false, 'error' => $message, 'error_message' => $message));
			return;
		}

		// Remove
		if (isset($this->request->post['key'])) {
			$this->cart->remove($this->request->post['key']);

			unset($this->session->data['vouchers'][$this->request->post['key']]);

			unset($this->session->data['shipping_method']);
			unset($this->session->data['shipping_methods']);
			unset($this->session->data['payment_method']);
			unset($this->session->data['payment_methods']);
			unset($this->session->data['reward']);

			$this->cartResponse($this->buildCartData(), array('success' => $this->language->get('text_remove')));
			return;
		}

		$message = $this->language->get('error_cart_update');

		$this->cartResponse($this->buildCartData($message), array('success' => false, 'error' => $message, 'error_message' => $message));
	}
}
