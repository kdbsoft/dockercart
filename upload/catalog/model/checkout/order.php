<?php
class ModelCheckoutOrder extends Model {
	private function resolveOrderTaxNumber($data, $order_id = 0) {
		if (isset($data['tax_number'])) {
			return (string)$data['tax_number'];
		}

		if (!empty($data['customer_id'])) {
			$query = $this->db->query("SELECT tax_number FROM `" . DB_PREFIX . "customer` WHERE customer_id = '" . (int)$data['customer_id'] . "'");

			if ($query->num_rows) {
				return (string)$query->row['tax_number'];
			}
		}

		if ($order_id) {
			$query = $this->db->query("SELECT tax_number FROM `" . DB_PREFIX . "order` WHERE order_id = '" . (int)$order_id . "'");

			if ($query->num_rows) {
				return (string)$query->row['tax_number'];
			}
		}

		return '';
	}

	/**
	 * Resolve marketing attribution for a new order.
	 *
	 * A ?tracking=<code> click stores the code in a long-lived cookie (and
	 * in the session, see catalog startup); the campaign id is resolved from
	 * that code here so every order writer (one-page checkout, call-for-price
	 * request, store API) attributes consistently without passing the code
	 * through its order data. Explicit caller values win; an unknown code
	 * resolves to marketing_id 0 but is still stored verbatim in `tracking`.
	 *
	 * @param array $data Order data as passed to addOrder().
	 *
	 * @return array{marketing_id: int, tracking: string}
	 */
	private function resolveMarketingAttribution($data) {
		$marketing_id = (int)($data['marketing_id'] ?? 0);
		$tracking_code = (string)($data['tracking'] ?? '');

		if ($tracking_code === '') {
			$tracking_code = (string)($this->request->cookie['tracking'] ?? '');
		}

		if ($tracking_code === '' && isset($this->session->data['tracking'])) {
			$tracking_code = (string)$this->session->data['tracking'];
		}

		if ($marketing_id === 0 && $tracking_code !== '') {
			$query = $this->db->query("SELECT marketing_id FROM `" . DB_PREFIX . "marketing` WHERE code = '" . $this->db->escape($tracking_code) . "' LIMIT 1");

			if ($query->num_rows) {
				$marketing_id = (int)$query->row['marketing_id'];
			}
		}

		return array('marketing_id' => $marketing_id, 'tracking' => $tracking_code);
	}

	public function addOrder($data) {
		$this->db->query("START TRANSACTION");

		try {
			$session_id = (string)$this->session->getId();

			// Exactly-once guard against duplicate orders from double-submits or
			// concurrent checkout POSTs. The claim row is keyed by session_id;
			// the unique key serializes concurrent requesters (the loser blocks
			// here until the winner's transaction commits, then hits the
			// duplicate-key path and returns the winner's order).
			if ($session_id !== '') {
				$this->db->query("INSERT INTO " . DB_PREFIX . "order_claim SET session_id = '" . $this->db->escape($session_id) . "', order_id = '0', date_added = NOW() ON DUPLICATE KEY UPDATE session_id = session_id");

				$claim_query = $this->db->query("SELECT order_id FROM " . DB_PREFIX . "order_claim WHERE session_id = '" . $this->db->escape($session_id) . "'");

				if ($claim_query->num_rows && (int)$claim_query->row['order_id'] > 0) {
					// Only reuse a claim that still points at a fresh order; a
					// stale claim (abandoned checkout) must not block a new one.
					$existing_query = $this->db->query("SELECT order_id FROM `" . DB_PREFIX . "order` WHERE order_id = '" . (int)$claim_query->row['order_id'] . "' AND date_added > DATE_SUB(NOW(), INTERVAL 15 MINUTE)");

					if ($existing_query->num_rows) {
						$this->db->query("ROLLBACK");

						return (int)$claim_query->row['order_id'];
					}
				}
			}

			$tax_number = $this->resolveOrderTaxNumber($data);

			// Traffic attribution: copy the session's recorded traffic source
			// (UTM / click-id / referrer) onto the order for analytics reporting.
			$utm_source = '';
			$utm_medium = '';
			$utm_campaign = '';

			if ($session_id !== '') {
				$traffic_query = $this->db->query("SELECT `source`, `medium`, `campaign` FROM `" . DB_PREFIX . "dockercart_traffic_source` WHERE `session_id` = '" . $this->db->escape($session_id) . "' ORDER BY `id` DESC LIMIT 1");

				if ($traffic_query->num_rows) {
					$utm_source = $traffic_query->row['source'];
					$utm_medium = $traffic_query->row['medium'];
					$utm_campaign = $traffic_query->row['campaign'];
				}
			}

			$marketing = $this->resolveMarketingAttribution($data);

		$this->db->query("INSERT INTO `" . DB_PREFIX . "order` SET invoice_prefix = '" . $this->db->escape($data['invoice_prefix']) . "', store_id = '" . (int)$data['store_id'] . "', store_name = '" . $this->db->escape($data['store_name']) . "', store_url = '" . $this->db->escape($data['store_url']) . "', customer_id = '" . (int)$data['customer_id'] . "', customer_group_id = '" . (int)$data['customer_group_id'] . "', firstname = '" . $this->db->escape($data['firstname']) . "', lastname = '" . $this->db->escape($data['lastname']) . "', email = '" . $this->db->escape($data['email']) . "', telephone = '" . $this->db->escape($data['telephone']) . "', tax_number = '" . $this->db->escape($tax_number) . "', custom_field = '" . $this->db->escape(isset($data['custom_field']) ? json_encode($data['custom_field']) : '') . "', payment_firstname = '" . $this->db->escape($data['payment_firstname']) . "', payment_lastname = '" . $this->db->escape($data['payment_lastname']) . "', payment_company = '" . $this->db->escape($data['payment_company']) . "', payment_address_1 = '" . $this->db->escape($data['payment_address_1']) . "', payment_address_2 = '" . $this->db->escape($data['payment_address_2']) . "', payment_city = '" . $this->db->escape($data['payment_city']) . "', payment_postcode = '" . $this->db->escape($data['payment_postcode']) . "', payment_country = '" . $this->db->escape($data['payment_country']) . "', payment_country_id = '" . (int)$data['payment_country_id'] . "', payment_zone = '" . $this->db->escape($data['payment_zone']) . "', payment_zone_id = '" . (int)$data['payment_zone_id'] . "', payment_address_format = '" . $this->db->escape($data['payment_address_format']) . "', payment_custom_field = '" . $this->db->escape(isset($data['payment_custom_field']) ? json_encode($data['payment_custom_field']) : '') . "', payment_method = '" . $this->db->escape($data['payment_method']) . "', payment_code = '" . $this->db->escape($data['payment_code']) . "', shipping_firstname = '" . $this->db->escape($data['shipping_firstname']) . "', shipping_lastname = '" . $this->db->escape($data['shipping_lastname']) . "', shipping_company = '" . $this->db->escape($data['shipping_company']) . "', shipping_address_1 = '" . $this->db->escape($data['shipping_address_1']) . "', shipping_address_2 = '" . $this->db->escape($data['shipping_address_2']) . "', shipping_city = '" . $this->db->escape($data['shipping_city']) . "', shipping_postcode = '" . $this->db->escape($data['shipping_postcode']) . "', shipping_country = '" . $this->db->escape($data['shipping_country']) . "', shipping_country_id = '" . (int)$data['shipping_country_id'] . "', shipping_zone = '" . $this->db->escape($data['shipping_zone']) . "', shipping_zone_id = '" . (int)$data['shipping_zone_id'] . "', shipping_address_format = '" . $this->db->escape($data['shipping_address_format']) . "', shipping_custom_field = '" . $this->db->escape(isset($data['shipping_custom_field']) ? json_encode($data['shipping_custom_field']) : '') . "', shipping_method = '" . $this->db->escape($data['shipping_method']) . "', shipping_code = '" . $this->db->escape($data['shipping_code']) . "', utm_source = '" . $this->db->escape($utm_source) . "', utm_medium = '" . $this->db->escape($utm_medium) . "', utm_campaign = '" . $this->db->escape($utm_campaign) . "', session_id = '" . $this->db->escape($session_id) . "', comment = '" . $this->db->escape($data['comment']) . "', total = '" . (float)$data['total'] . "', affiliate_id = '" . (int)$data['affiliate_id'] . "', commission = '" . (float)$data['commission'] . "', marketing_id = '" . (int)$marketing['marketing_id'] . "', tracking = '" . $this->db->escape($marketing['tracking']) . "', language_id = '" . (int)$data['language_id'] . "', currency_id = '" . (int)$data['currency_id'] . "', currency_code = '" . $this->db->escape($data['currency_code']) . "', currency_value = '" . (float)$data['currency_value'] . "', ip = '" . $this->db->escape($data['ip']) . "', forwarded_ip = '" .  $this->db->escape($data['forwarded_ip']) . "', user_agent = '" . $this->db->escape($data['user_agent']) . "', accept_language = '" . $this->db->escape($data['accept_language']) . "', date_added = NOW(), date_modified = NOW()");

		$order_id = $this->db->getLastId();

		// Products
		if (isset($data['products'])) {
			foreach ($data['products'] as $product) {
				$this->db->query("INSERT INTO " . DB_PREFIX . "order_product SET order_id = '" . (int)$order_id . "', product_id = '" . (int)$product['product_id'] . "', variant_id = '" . (int)(isset($product['variant_id']) ? $product['variant_id'] : 0) . "', variant_sku = '" . $this->db->escape(isset($product['variant_sku']) ? $product['variant_sku'] : '') . "', name = '" . $this->db->escape($product['name']) . "', model = '" . $this->db->escape($product['model']) . "', quantity = '" . (float)$product['quantity'] . "', price = '" . (float)$product['price'] . "', total = '" . (float)$product['total'] . "', tax = '" . (float)$product['tax'] . "', reward = '" . (int)$product['reward'] . "', warehouse_id = '" . (int)(isset($product['warehouse_id']) ? $product['warehouse_id'] : 0) . "', warehouse_name = '" . $this->db->escape(isset($product['warehouse_name']) ? $product['warehouse_name'] : '') . "', estimate_date = " . (!empty($product['estimate_date']) ? "'" . $this->db->escape($product['estimate_date']) . "'" : 'NULL') . "");

				$order_product_id = $this->db->getLastId();

				foreach ($product['option'] as $option) {
					$this->db->query("INSERT INTO " . DB_PREFIX . "order_option SET order_id = '" . (int)$order_id . "', order_product_id = '" . (int)$order_product_id . "', product_option_id = '" . (int)$option['product_option_id'] . "', product_option_value_id = '" . (int)$option['product_option_value_id'] . "', name = '" . $this->db->escape($option['name']) . "', `value` = '" . $this->db->escape($option['value']) . "', `type` = '" . $this->db->escape($option['type']) . "'");
				}
			}
		}

		// Gift Voucher
		$this->load->model('extension/total/voucher');

		// Vouchers
		if (isset($data['vouchers'])) {
			foreach ($data['vouchers'] as $voucher) {
				$this->db->query("INSERT INTO " . DB_PREFIX . "order_voucher SET order_id = '" . (int)$order_id . "', description = '" . $this->db->escape($voucher['description']) . "', code = '" . $this->db->escape($voucher['code']) . "', from_name = '" . $this->db->escape($voucher['from_name']) . "', from_email = '" . $this->db->escape($voucher['from_email']) . "', to_name = '" . $this->db->escape($voucher['to_name']) . "', to_email = '" . $this->db->escape($voucher['to_email']) . "', voucher_theme_id = '" . (int)$voucher['voucher_theme_id'] . "', message = '" . $this->db->escape($voucher['message']) . "', amount = '" . (float)$voucher['amount'] . "'");

				$order_voucher_id = $this->db->getLastId();

				$voucher_id = $this->model_extension_total_voucher->addVoucher($order_id, $voucher);

				$this->db->query("UPDATE " . DB_PREFIX . "order_voucher SET voucher_id = '" . (int)$voucher_id . "' WHERE order_voucher_id = '" . (int)$order_voucher_id . "'");
			}
		}

		// Totals
		if (isset($data['totals'])) {
			foreach ($data['totals'] as $total) {
				$this->db->query("INSERT INTO " . DB_PREFIX . "order_total SET order_id = '" . (int)$order_id . "', code = '" . $this->db->escape($total['code']) . "', title = '" . $this->db->escape($total['title']) . "', `value` = '" . (float)$total['value'] . "', sort_order = '" . (int)$total['sort_order'] . "'");
			}
		}

			// Publish the order id in the claim so concurrent double-submits
			// reuse it instead of inserting a duplicate order.
			if ($session_id !== '') {
				$this->db->query("UPDATE " . DB_PREFIX . "order_claim SET order_id = '" . (int)$order_id . "', date_added = NOW() WHERE session_id = '" . $this->db->escape($session_id) . "'");
			}

			// Bind the session's checkout holds to the order so they persist
			// until stock is subtracted (processing/complete) or the order is
			// cancelled/refunded.
			if ($session_id !== '') {
				$stock_reservation = new \DockercartStockReservation($this->registry);
				$stock_reservation->bindToOrder($session_id, (int)$order_id);
			}

			// Webhook outbox: order.created is written in this transaction, so
			// it cannot be lost between COMMIT and the delivery worker.
			$initial_status_id = (int)(isset($data['order_status_id']) ? $data['order_status_id'] : 0);

			if ($initial_status_id <= 0) {
				$initial_status_id = (int)$this->config->get('config_order_status_id');
			}

			$warehouse_ids = array();
			$item_count = 0;

			if (!empty($data['products']) && is_array($data['products'])) {
				$item_count = count($data['products']);

				foreach ($data['products'] as $order_product) {
					$warehouse_id = (int)(isset($order_product['warehouse_id']) ? $order_product['warehouse_id'] : 0);

					if ($warehouse_id > 0 && !in_array($warehouse_id, $warehouse_ids, true)) {
						$warehouse_ids[] = $warehouse_id;
					}
				}
			}

			$webhook_dispatcher = new \Dockercart\Webhook\Dispatcher($this->registry);
			$webhook_dispatcher->emit('order.created', array(
				'order_id'        => (int)$order_id,
				'store_id'        => (int)(isset($data['store_id']) ? $data['store_id'] : 0),
				'customer_id'     => (int)(isset($data['customer_id']) ? $data['customer_id'] : 0),
				'order_status_id' => $initial_status_id,
				'total'           => (float)(isset($data['total']) ? $data['total'] : 0),
				'currency_code'   => (string)(isset($data['currency_code']) ? $data['currency_code'] : ''),
				'payment_code'    => (string)(isset($data['payment_code']) ? $data['payment_code'] : ''),
				'shipping_code'   => (string)(isset($data['shipping_code']) ? $data['shipping_code'] : ''),
				'item_count'      => $item_count,
				'warehouse_ids'   => $warehouse_ids,
				'version'         => date('Y-m-d H:i:s'),
			), array(
				'full' => function () use ($order_id) {
					$payload = new \Dockercart\Webhook\OrderPayload($this->registry);

					return $payload->full((int)$order_id);
				},
			));

			$this->db->query("COMMIT");
		} catch (\Exception $e) {
			$this->db->query("ROLLBACK");
			throw $e;
		}

		return $order_id;
	}

	public function editOrder($order_id, $data) {
		// Void the order first
		$this->addOrderHistory($order_id, 0, '', false, false, false);

		$tax_number = $this->resolveOrderTaxNumber($data, $order_id);

		$this->db->query("UPDATE `" . DB_PREFIX . "order` SET invoice_prefix = '" . $this->db->escape($data['invoice_prefix']) . "', store_id = '" . (int)$data['store_id'] . "', store_name = '" . $this->db->escape($data['store_name']) . "', store_url = '" . $this->db->escape($data['store_url']) . "', customer_id = '" . (int)$data['customer_id'] . "', customer_group_id = '" . (int)$data['customer_group_id'] . "', firstname = '" . $this->db->escape($data['firstname']) . "', lastname = '" . $this->db->escape($data['lastname']) . "', email = '" . $this->db->escape($data['email']) . "', telephone = '" . $this->db->escape($data['telephone']) . "', tax_number = '" . $this->db->escape($tax_number) . "', custom_field = '" . $this->db->escape(json_encode($data['custom_field'])) . "', payment_firstname = '" . $this->db->escape($data['payment_firstname']) . "', payment_lastname = '" . $this->db->escape($data['payment_lastname']) . "', payment_company = '" . $this->db->escape($data['payment_company']) . "', payment_address_1 = '" . $this->db->escape($data['payment_address_1']) . "', payment_address_2 = '" . $this->db->escape($data['payment_address_2']) . "', payment_city = '" . $this->db->escape($data['payment_city']) . "', payment_postcode = '" . $this->db->escape($data['payment_postcode']) . "', payment_country = '" . $this->db->escape($data['payment_country']) . "', payment_country_id = '" . (int)$data['payment_country_id'] . "', payment_zone = '" . $this->db->escape($data['payment_zone']) . "', payment_zone_id = '" . (int)$data['payment_zone_id'] . "', payment_address_format = '" . $this->db->escape($data['payment_address_format']) . "', payment_custom_field = '" . $this->db->escape(json_encode($data['payment_custom_field'])) . "', payment_method = '" . $this->db->escape($data['payment_method']) . "', payment_code = '" . $this->db->escape($data['payment_code']) . "', shipping_firstname = '" . $this->db->escape($data['shipping_firstname']) . "', shipping_lastname = '" . $this->db->escape($data['shipping_lastname']) . "', shipping_company = '" . $this->db->escape($data['shipping_company']) . "', shipping_address_1 = '" . $this->db->escape($data['shipping_address_1']) . "', shipping_address_2 = '" . $this->db->escape($data['shipping_address_2']) . "', shipping_city = '" . $this->db->escape($data['shipping_city']) . "', shipping_postcode = '" . $this->db->escape($data['shipping_postcode']) . "', shipping_country = '" . $this->db->escape($data['shipping_country']) . "', shipping_country_id = '" . (int)$data['shipping_country_id'] . "', shipping_zone = '" . $this->db->escape($data['shipping_zone']) . "', shipping_zone_id = '" . (int)$data['shipping_zone_id'] . "', shipping_address_format = '" . $this->db->escape($data['shipping_address_format']) . "', shipping_custom_field = '" . $this->db->escape(json_encode($data['shipping_custom_field'])) . "', shipping_method = '" . $this->db->escape($data['shipping_method']) . "', shipping_code = '" . $this->db->escape($data['shipping_code']) . "', comment = '" . $this->db->escape($data['comment']) . "', total = '" . (float)$data['total'] . "', affiliate_id = '" . (int)$data['affiliate_id'] . "', commission = '" . (float)$data['commission'] . "', date_modified = NOW() WHERE order_id = '" . (int)$order_id . "'");

		$this->db->query("DELETE FROM " . DB_PREFIX . "order_product WHERE order_id = '" . (int)$order_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "order_option WHERE order_id = '" . (int)$order_id . "'");

		// Products
		if (isset($data['products'])) {
			foreach ($data['products'] as $product) {
				$this->db->query("INSERT INTO " . DB_PREFIX . "order_product SET order_id = '" . (int)$order_id . "', product_id = '" . (int)$product['product_id'] . "', variant_id = '" . (int)(isset($product['variant_id']) ? $product['variant_id'] : 0) . "', variant_sku = '" . $this->db->escape(isset($product['variant_sku']) ? $product['variant_sku'] : '') . "', name = '" . $this->db->escape($product['name']) . "', model = '" . $this->db->escape($product['model']) . "', quantity = '" . (float)$product['quantity'] . "', price = '" . (float)$product['price'] . "', total = '" . (float)$product['total'] . "', tax = '" . (float)$product['tax'] . "', reward = '" . (int)$product['reward'] . "', warehouse_id = '" . (int)(isset($product['warehouse_id']) ? $product['warehouse_id'] : 0) . "', warehouse_name = '" . $this->db->escape(isset($product['warehouse_name']) ? $product['warehouse_name'] : '') . "', estimate_date = " . (!empty($product['estimate_date']) ? "'" . $this->db->escape($product['estimate_date']) . "'" : 'NULL') . "");

				$order_product_id = $this->db->getLastId();

				foreach ($product['option'] as $option) {
					$this->db->query("INSERT INTO " . DB_PREFIX . "order_option SET order_id = '" . (int)$order_id . "', order_product_id = '" . (int)$order_product_id . "', product_option_id = '" . (int)$option['product_option_id'] . "', product_option_value_id = '" . (int)$option['product_option_value_id'] . "', name = '" . $this->db->escape($option['name']) . "', `value` = '" . $this->db->escape($option['value']) . "', `type` = '" . $this->db->escape($option['type']) . "'");
				}
			}
		}

		// Gift Voucher
		$this->load->model('extension/total/voucher');

		$this->model_extension_total_voucher->disableVoucher($order_id);

		// Vouchers
		$this->db->query("DELETE FROM " . DB_PREFIX . "order_voucher WHERE order_id = '" . (int)$order_id . "'");

		if (isset($data['vouchers'])) {
			foreach ($data['vouchers'] as $voucher) {
				$this->db->query("INSERT INTO " . DB_PREFIX . "order_voucher SET order_id = '" . (int)$order_id . "', description = '" . $this->db->escape($voucher['description']) . "', code = '" . $this->db->escape($voucher['code']) . "', from_name = '" . $this->db->escape($voucher['from_name']) . "', from_email = '" . $this->db->escape($voucher['from_email']) . "', to_name = '" . $this->db->escape($voucher['to_name']) . "', to_email = '" . $this->db->escape($voucher['to_email']) . "', voucher_theme_id = '" . (int)$voucher['voucher_theme_id'] . "', message = '" . $this->db->escape($voucher['message']) . "', amount = '" . (float)$voucher['amount'] . "'");

				$order_voucher_id = $this->db->getLastId();

				$voucher_id = $this->model_extension_total_voucher->addVoucher($order_id, $voucher);

				$this->db->query("UPDATE " . DB_PREFIX . "order_voucher SET voucher_id = '" . (int)$voucher_id . "' WHERE order_voucher_id = '" . (int)$order_voucher_id . "'");
			}
		}

		// Totals
		$this->db->query("DELETE FROM " . DB_PREFIX . "order_total WHERE order_id = '" . (int)$order_id . "'");

		if (isset($data['totals'])) {
			foreach ($data['totals'] as $total) {
				$this->db->query("INSERT INTO " . DB_PREFIX . "order_total SET order_id = '" . (int)$order_id . "', code = '" . $this->db->escape($total['code']) . "', title = '" . $this->db->escape($total['title']) . "', `value` = '" . (float)$total['value'] . "', sort_order = '" . (int)$total['sort_order'] . "'");
			}
		}
	}

	public function deleteOrder($order_id) {
		// Void the order first
		$this->addOrderHistory($order_id, 0);

		$this->db->query("DELETE FROM `" . DB_PREFIX . "order` WHERE order_id = '" . (int)$order_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "order_product` WHERE order_id = '" . (int)$order_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "order_option` WHERE order_id = '" . (int)$order_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "order_voucher` WHERE order_id = '" . (int)$order_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "order_total` WHERE order_id = '" . (int)$order_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "order_history` WHERE order_id = '" . (int)$order_id . "'");
		$this->db->query("DELETE `or`, ort FROM `" . DB_PREFIX . "order_recurring` `or`, `" . DB_PREFIX . "order_recurring_transaction` `ort` WHERE order_id = '" . (int)$order_id . "' AND ort.order_recurring_id = `or`.order_recurring_id");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "customer_transaction` WHERE order_id = '" . (int)$order_id . "'");

		// Release any checkout holds bound to the deleted order so the stock
		// frees up for other buyers.
		$stock_reservation = new \DockercartStockReservation($this->registry);
		$stock_reservation->releaseOrder((int)$order_id);

		// Gift Voucher
		$this->load->model('extension/total/voucher');

		$this->model_extension_total_voucher->disableVoucher($order_id);
	}

	public function getOrder($order_id) {
		$order_query = $this->db->query("SELECT *, (SELECT os.name FROM `" . DB_PREFIX . "order_status` os WHERE os.order_status_id = o.order_status_id AND os.language_id = o.language_id) AS order_status FROM `" . DB_PREFIX . "order` o WHERE o.order_id = '" . (int)$order_id . "'");

		if ($order_query->num_rows) {
			$country_query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "country` WHERE country_id = '" . (int)$order_query->row['payment_country_id'] . "'");

			if ($country_query->num_rows) {
				$payment_iso_code_2 = $country_query->row['iso_code_2'];
				$payment_iso_code_3 = $country_query->row['iso_code_3'];
			} else {
				$payment_iso_code_2 = '';
				$payment_iso_code_3 = '';
			}

			$zone_query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "zone` WHERE zone_id = '" . (int)$order_query->row['payment_zone_id'] . "'");

			if ($zone_query->num_rows) {
				$payment_zone_code = $zone_query->row['code'];
			} else {
				$payment_zone_code = '';
			}

			$country_query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "country` WHERE country_id = '" . (int)$order_query->row['shipping_country_id'] . "'");

			if ($country_query->num_rows) {
				$shipping_iso_code_2 = $country_query->row['iso_code_2'];
				$shipping_iso_code_3 = $country_query->row['iso_code_3'];
			} else {
				$shipping_iso_code_2 = '';
				$shipping_iso_code_3 = '';
			}

			$zone_query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "zone` WHERE zone_id = '" . (int)$order_query->row['shipping_zone_id'] . "'");

			if ($zone_query->num_rows) {
				$shipping_zone_code = $zone_query->row['code'];
			} else {
				$shipping_zone_code = '';
			}

			$this->load->model('localisation/language');

			$language_info = $this->model_localisation_language->getLanguage($order_query->row['language_id']);

			if ($language_info) {
				$language_code = $language_info['code'];
			} else {
				$language_code = $this->config->get('config_language');
			}

			return array(
				'order_id'                => $order_query->row['order_id'],
				'invoice_no'              => $order_query->row['invoice_no'],
				'invoice_prefix'          => $order_query->row['invoice_prefix'],
				'store_id'                => $order_query->row['store_id'],
				'store_name'              => $order_query->row['store_name'],
				'store_url'               => $order_query->row['store_url'],
				'customer_id'             => $order_query->row['customer_id'],
				'firstname'               => $order_query->row['firstname'],
				'lastname'                => $order_query->row['lastname'],
				'email'                   => $order_query->row['email'],
				'telephone'               => $order_query->row['telephone'],
				'tax_number'              => $order_query->row['tax_number'],
				'custom_field'            => json_decode($order_query->row['custom_field'], true),
				'payment_firstname'       => $order_query->row['payment_firstname'],
				'payment_lastname'        => $order_query->row['payment_lastname'],
				'payment_company'         => $order_query->row['payment_company'],
				'payment_address_1'       => $order_query->row['payment_address_1'],
				'payment_address_2'       => $order_query->row['payment_address_2'],
				'payment_postcode'        => $order_query->row['payment_postcode'],
				'payment_city'            => $order_query->row['payment_city'],
				'payment_zone_id'         => $order_query->row['payment_zone_id'],
				'payment_zone'            => $order_query->row['payment_zone'],
				'payment_zone_code'       => $payment_zone_code,
				'payment_country_id'      => $order_query->row['payment_country_id'],
				'payment_country'         => $order_query->row['payment_country'],
				'payment_iso_code_2'      => $payment_iso_code_2,
				'payment_iso_code_3'      => $payment_iso_code_3,
				'payment_address_format'  => $order_query->row['payment_address_format'],
				'payment_custom_field'    => json_decode($order_query->row['payment_custom_field'], true),
				'payment_method'          => $order_query->row['payment_method'],
				'payment_code'            => $order_query->row['payment_code'],
				'shipping_firstname'      => $order_query->row['shipping_firstname'],
				'shipping_lastname'       => $order_query->row['shipping_lastname'],
				'shipping_company'        => $order_query->row['shipping_company'],
				'shipping_address_1'      => $order_query->row['shipping_address_1'],
				'shipping_address_2'      => $order_query->row['shipping_address_2'],
				'shipping_postcode'       => $order_query->row['shipping_postcode'],
				'shipping_city'           => $order_query->row['shipping_city'],
				'shipping_zone_id'        => $order_query->row['shipping_zone_id'],
				'shipping_zone'           => $order_query->row['shipping_zone'],
				'shipping_zone_code'      => $shipping_zone_code,
				'shipping_country_id'     => $order_query->row['shipping_country_id'],
				'shipping_country'        => $order_query->row['shipping_country'],
				'shipping_iso_code_2'     => $shipping_iso_code_2,
				'shipping_iso_code_3'     => $shipping_iso_code_3,
				'shipping_address_format' => $order_query->row['shipping_address_format'],
				'shipping_custom_field'   => json_decode($order_query->row['shipping_custom_field'], true),
				'shipping_method'         => $order_query->row['shipping_method'],
				'shipping_code'           => $order_query->row['shipping_code'],
				'comment'                 => $order_query->row['comment'],
				'total'                   => $order_query->row['total'],
				'order_status_id'         => $order_query->row['order_status_id'],
				'order_status'            => $order_query->row['order_status'],
				'affiliate_id'            => $order_query->row['affiliate_id'],
				'commission'              => $order_query->row['commission'],
				'language_id'             => $order_query->row['language_id'],
				'language_code'           => $language_code,
				'currency_id'             => $order_query->row['currency_id'],
				'currency_code'           => $order_query->row['currency_code'],
				'currency_value'          => $order_query->row['currency_value'],
				'ip'                      => $order_query->row['ip'],
				'forwarded_ip'            => $order_query->row['forwarded_ip'],
				'user_agent'              => $order_query->row['user_agent'],
				'accept_language'         => $order_query->row['accept_language'],
				'date_added'              => $order_query->row['date_added'],
				'date_modified'           => $order_query->row['date_modified']
			);
		} else {
			return false;
		}
	}
	
	public function getOrderProducts($order_id) {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "order_product WHERE order_id = '" . (int)$order_id . "'");
		
		return $query->rows;
	}
	
	public function getOrderOptions($order_id, $order_product_id) {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "order_option WHERE order_id = '" . (int)$order_id . "' AND order_product_id = '" . (int)$order_product_id . "'");
		
		return $query->rows;
	}

	/**
	 * Bulk order options for many order product lines (N+1 killer).
	 * Returns [order_product_id => [option rows]].
	 */
	public function getOrderOptionsByOrderProductIds($order_id, array $order_product_ids) {
		if (empty($order_product_ids)) {
			return array();
		}

		$ids = array_values(array_unique(array_map('intval', $order_product_ids)));

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "order_option WHERE order_id = '" . (int)$order_id . "' AND order_product_id IN (" . implode(',', $ids) . ")");

		$result = array();

		foreach ($query->rows as $row) {
			$result[(int)$row['order_product_id']][] = $row;
		}

		return $result;
	}
	
	public function getOrderVouchers($order_id) {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "order_voucher WHERE order_id = '" . (int)$order_id . "'");
	
		return $query->rows;
	}
	
	public function getOrderTotals($order_id) {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "order_total` WHERE order_id = '" . (int)$order_id . "' ORDER BY sort_order ASC");
		
		return $query->rows;
	}	
			
	public function addOrderHistory($order_id, $order_status_id, $comment = '', $notify = false, $override = false, $record_history = true, $comment_key = '', $comment_params = array()) {
		$this->db->query("START TRANSACTION");

		try {
			$order_lock = $this->db->query("SELECT order_id FROM `" . DB_PREFIX . "order` WHERE order_id = '" . (int)$order_id . "' FOR UPDATE");

			if (!$order_lock->num_rows) {
				$this->db->query("ROLLBACK");
				return;
			}

			$order_info = $this->getOrder($order_id);
		
			if ($order_info) {
			// Fraud Detection
			$this->load->model('account/customer');

			$customer_info = $this->model_account_customer->getCustomer($order_info['customer_id']);

			if ($customer_info && $customer_info['safe']) {
				$safe = true;
			} else {
				$safe = false;
			}

			$processing_statuses = (array)$this->config->get('config_processing_status');
			$complete_statuses = (array)$this->config->get('config_complete_status');

			$was_complete = in_array((int)$order_info['order_status_id'], $complete_statuses);
			$is_complete = in_array((int)$order_status_id, $complete_statuses);
			$was_processing = in_array((int)$order_info['order_status_id'], array_merge($processing_statuses, $complete_statuses));
			$is_processing = in_array((int)$order_status_id, array_merge($processing_statuses, $complete_statuses));

			// Only do the fraud check if the customer is not on the safe list and the order status is changing into the complete or process order status
			if (!$safe && !$override && in_array($order_status_id, array_merge($processing_statuses, $complete_statuses))) {
				// Anti-Fraud
				$this->load->model('setting/extension');

				$extensions = $this->model_setting_extension->getExtensions('fraud');

				foreach ($extensions as $extension) {
					if ($this->config->get('fraud_' . $extension['code'] . '_status')) {
						$this->load->model('extension/fraud/' . $extension['code']);

						if (property_exists($this->{'model_extension_fraud_' . $extension['code']}, 'check')) {
							$fraud_status_id = $this->{'model_extension_fraud_' . $extension['code']}->check($order_info);
	
							if ($fraud_status_id) {
								$order_status_id = $fraud_status_id;
							}
						}
					}
				}
			}

			// If current order status is not processing or complete but new status is processing or complete then commence completing the order
			if (!$was_processing && $is_processing) {
				// Redeem coupon, vouchers and reward points
				$order_totals = $this->getOrderTotals($order_id);

				foreach ($order_totals as $order_total) {
					$this->load->model('extension/total/' . $order_total['code']);

					if (property_exists($this->{'model_extension_total_' . $order_total['code']}, 'confirm')) {
						// Confirm coupon, vouchers and reward points
						$fraud_status_id = $this->{'model_extension_total_' . $order_total['code']}->confirm($order_info, $order_total);
						
						// If the balance on the coupon, vouchers and reward points is not enough to cover the transaction or has already been used then the fraud order status is returned.
						if ($fraud_status_id) {
							$order_status_id = $fraud_status_id;
						}
					}
				}

				// Stock subtraction: always routed through the warehouse source
				// of truth (single write path — legacy direct cache writes were
				// removed, the caches are SUMs rewritten by recomputeTotals).
				$order_products = $this->getOrderProducts($order_id);
				$warehouse = new \DockercartWarehouse($this->registry);
				$default_warehouse_id = $warehouse->getDefaultWarehouseId();

				foreach ($order_products as $order_product) {
					if (!$warehouse->tracksStock((int)$order_product['product_id'], (int)$order_product['variant_id'])) {
						continue;
					}

					$warehouse->adjustStockWithoutTransaction(
						(int)($order_product['warehouse_id'] ?: $default_warehouse_id),
						(int)$order_product['product_id'],
						(int)$order_product['variant_id'],
						-(float)$order_product['quantity'],
						'order_subtract',
						['order_id' => (int)$order_id, 'reference' => 'order-' . (int)$order_id]
					);
				}

				// Release checkout holds bound to this order: stock was just subtracted.
				$stock_reservation = new \DockercartStockReservation($this->registry);
				$stock_reservation->releaseOrder((int)$order_id);
				
				// Add commission if sale is linked to affiliate referral.
				if ($order_info['affiliate_id'] && $this->config->get('config_affiliate_auto')) {
					$this->load->model('account/customer');

					if (!$this->model_account_customer->getTotalTransactionsByOrderId($order_id)) {
						$this->model_account_customer->addTransaction($order_info['affiliate_id'], $this->language->get('text_order_id') . ' #' . $order_id, $order_info['commission'], $order_id);
					}
				}
			}

			// Entering a complete status → auto-award the order's reward points
			// (idempotent: oc_order.reward_awarded flips once, never resets).
			if (!$was_complete && $is_complete) {
				$dockercart_reward = new \DockercartReward($this->registry);
				$dockercart_reward->awardOrderReward((int)$order_id);
			}

			// Cancelled (or any non-fulfilled status) → release the checkout
			// holds bound to this order. This must run even when the order never
			// entered processing/complete, otherwise the holds stay attached
			// forever and the stock never frees up for other buyers.
			$cancelled_statuses = (array)$this->config->get('config_cancelled_status');
			$is_cancelled = $cancelled_statuses && in_array((int)$order_status_id, $cancelled_statuses, true);

			if ($is_cancelled) {
				$stock_reservation = new \DockercartStockReservation($this->registry);
				$stock_reservation->releaseOrder((int)$order_id);
			}

			// Update the DB with the new statuses
			$this->db->query("UPDATE `" . DB_PREFIX . "order` SET order_status_id = '" . (int)$order_status_id . "', date_modified = NOW() WHERE order_id = '" . (int)$order_id . "'");


			if ($record_history) {
				$this->db->query("INSERT INTO " . DB_PREFIX . "order_history SET order_id = '" . (int)$order_id . "', order_status_id = '" . (int)$order_status_id . "', notify = '" . (int)$notify . "', comment = '" . $this->db->escape($comment) . "', comment_key = '" . $this->db->escape($comment_key) . "', comment_params = '" . $this->db->escape(is_array($comment_params) ? json_encode($comment_params) : '') . "', date_added = NOW()");
			}

			// The history row id is the event version. Capture it now: later
			// inserts in this transaction change lastInsertId().
			$order_history_id = $record_history ? (int)$this->db->getLastId() : 0;

			// If old order status is the processing or complete status but new status is not then commence restock, and remove coupon, voucher and reward history
			if ($was_processing && !$is_processing) {
				// Restock: single write path through the warehouse source of truth.
				$order_products = $this->getOrderProducts($order_id);
				$warehouse = new \DockercartWarehouse($this->registry);
				$default_warehouse_id = $warehouse->getDefaultWarehouseId();

				foreach ($order_products as $order_product) {
					if (!$warehouse->tracksStock((int)$order_product['product_id'], (int)$order_product['variant_id'])) {
						continue;
					}

					$warehouse->adjustStockWithoutTransaction(
						(int)($order_product['warehouse_id'] ?: $default_warehouse_id),
						(int)$order_product['product_id'],
						(int)$order_product['variant_id'],
						(float)$order_product['quantity'],
						'order_restock',
						['order_id' => (int)$order_id, 'reference' => 'order-' . (int)$order_id]
					);
				}

				// Release any remaining checkout holds bound to this order (restock).
				$stock_reservation = new \DockercartStockReservation($this->registry);
				$stock_reservation->releaseOrder((int)$order_id);

				// Remove coupon, vouchers and reward points history
				$order_totals = $this->getOrderTotals($order_id);
				
				foreach ($order_totals as $order_total) {
					$this->load->model('extension/total/' . $order_total['code']);

					if (property_exists($this->{'model_extension_total_' . $order_total['code']}, 'unconfirm')) {
						$this->{'model_extension_total_' . $order_total['code']}->unconfirm($order_id);
					}
				}

				// Remove commission if sale is linked to affiliate referral.
				if ($order_info['affiliate_id']) {
					$this->load->model('account/customer');
					
					$this->model_account_customer->deleteTransactionByOrderId($order_id);
				}
			}

			// Leaving a complete status → revoke the awarded reward points.
			// Runs AFTER the unconfirm() cycle so our negative reversal rows are
			// not wiped by reward::unconfirm (it deletes points < 0 for the
			// order); our reversals must survive to keep the ledger consistent.
			if ($was_complete && !$is_complete) {
				$dockercart_reward = new \DockercartReward($this->registry);
				$dockercart_reward->revokeOrderReward((int)$order_id, 1.0);
			}

			// Webhook outbox: a real status transition only. 0 is the "not set"
			// placeholder used by editOrder() and the legacy confirm flow, so a
			// 0 → initial-status assignment is not a flow transition.
			$old_status_id = (int)$order_info['order_status_id'];

			if ($order_history_id > 0 && $old_status_id > 0 && $old_status_id !== (int)$order_status_id) {
				$order_flow = new \OrderFlow(array(
					'steps'       => (array)$this->config->get('config_order_flow_steps'),
					'transitions' => (array)$this->config->get('config_order_flow_transitions'),
				));

				$cancelled_statuses = (array)$this->config->get('config_cancelled_status');

				$webhook_dispatcher = new \Dockercart\Webhook\Dispatcher($this->registry);
				$webhook_dispatcher->emit('order.status_changed', array(
					'order_id'        => (int)$order_id,
					'store_id'        => (int)$order_info['store_id'],
					'from_status_id'  => $old_status_id,
					'to_status_id'    => (int)$order_status_id,
					'override'        => (bool)$override,
					'source'          => 'catalog',
					'is_cancelled'    => in_array((int)$order_status_id, $cancelled_statuses, true),
					'is_final'        => $order_flow->isFinalStep((int)$order_status_id),
					'is_terminal'     => $order_flow->isTerminal((int)$order_status_id),
					'version'         => $order_history_id,
				), array(
					'full' => function () use ($order_id) {
						$payload = new \Dockercart\Webhook\OrderPayload($this->registry);

						return $payload->full((int)$order_id);
					},
				));
			}

				$this->db->query("COMMIT");
			} else {
				$this->db->query("ROLLBACK");
			}
		} catch (\Exception $e) {
			$this->db->query("ROLLBACK");
			throw $e;
		}

		$this->cache->delete('product');
	}

	public function addOrderNote($order_id, $comment, $notify = false, $comment_key = '', $comment_params = array()) {
		$query = $this->db->query("SELECT order_status_id FROM `" . DB_PREFIX . "order` WHERE order_id = '" . (int)$order_id . "'");

		if (!$query->num_rows) {
			return false;
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "order_history` SET
			order_id = '" . (int)$order_id . "',
			order_status_id = '0',
			notify = '" . (int)$notify . "',
			comment = '" . $this->db->escape($comment) . "',
			comment_key = '" . $this->db->escape($comment_key) . "',
			comment_params = '" . $this->db->escape(is_array($comment_params) ? json_encode($comment_params) : '') . "',
			date_added = NOW()
		");

		return true;
	}
}