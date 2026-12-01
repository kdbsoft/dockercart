<?php
class ModelAccountOrder extends Model {
	/**
	 * Current (latest revision) invoice document of a customer's order, or one
	 * specific revision when `$revision` is given. The order join keeps the
	 * ownership check: another customer's order never resolves.
	 */
	public function getOrderDocument(int $order_id, string $document_type = 'invoice', ?int $revision = null): array {
		$sql = "SELECT d.* FROM `" . DB_PREFIX . "order_document` d INNER JOIN `" . DB_PREFIX . "order` o ON o.order_id = d.order_id WHERE d.order_id = '" . (int)$order_id . "' AND d.document_type = '" . $this->db->escape($document_type) . "' AND o.customer_id = '" . (int)$this->customer->getId() . "' AND o.customer_id != '0' AND o.order_status_id > '0'";

		if ($revision !== null) {
			$sql .= " AND d.revision = '" . (int)$revision . "'";
		}

		$query = $this->db->query($sql . " ORDER BY d.revision DESC, d.order_document_id DESC LIMIT 1");

		return $query->num_rows ? $query->row : [];
	}

	/**
	 * All invoice revisions of a customer's order, newest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getOrderDocuments(int $order_id, string $document_type = 'invoice'): array {
		$query = $this->db->query("SELECT d.* FROM `" . DB_PREFIX . "order_document` d INNER JOIN `" . DB_PREFIX . "order` o ON o.order_id = d.order_id WHERE d.order_id = '" . (int)$order_id . "' AND d.document_type = '" . $this->db->escape($document_type) . "' AND o.customer_id = '" . (int)$this->customer->getId() . "' AND o.customer_id != '0' AND o.order_status_id > '0' ORDER BY d.revision DESC, d.order_document_id DESC");

		return $query->rows;
	}

	public function getPublicInvoiceDocument(string $public_token): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "order_document` WHERE document_type = 'invoice' AND public_token = '" . $this->db->escape($public_token) . "' LIMIT 1");

		return $query->num_rows ? $query->row : [];
	}

	public function getOrder($order_id) {
		$order_query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "order` WHERE order_id = '" . (int)$order_id . "' AND customer_id = '" . (int)$this->customer->getId() . "' AND customer_id != '0' AND order_status_id > '0'");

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
				'telephone'               => $order_query->row['telephone'],
				'tax_number'              => $order_query->row['tax_number'],
				'tracking_number'         => $order_query->row['tracking_number'],
				'email'                   => $order_query->row['email'],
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
				'payment_method'          => $order_query->row['payment_method'],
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
				'shipping_method'         => $order_query->row['shipping_method'],
				'comment'                 => $order_query->row['comment'],
				'total'                   => $order_query->row['total'],
				'paid_amount'             => $order_query->row['paid_amount'],
				'order_status_id'         => $order_query->row['order_status_id'],
				'language_id'             => $order_query->row['language_id'],
				'currency_id'             => $order_query->row['currency_id'],
				'currency_code'           => $order_query->row['currency_code'],
				'currency_value'          => $order_query->row['currency_value'],
				'date_modified'           => $order_query->row['date_modified'],
				'date_added'              => $order_query->row['date_added'],
				'ip'                      => $order_query->row['ip']
			);
		} else {
			return false;
		}
	}

	public function getOrders($start = 0, $limit = 20) {
		if ($start < 0) {
			$start = 0;
		}

		if ($limit < 1) {
			$limit = 1;
		}

		$query = $this->db->query("SELECT o.order_id, o.order_status_id, o.firstname, o.lastname, os.name as status, o.date_added, o.tracking_number, o.total, o.paid_amount, o.currency_code, o.currency_value FROM `" . DB_PREFIX . "order` o LEFT JOIN " . DB_PREFIX . "order_status os ON (o.order_status_id = os.order_status_id) WHERE o.customer_id = '" . (int)$this->customer->getId() . "' AND o.order_status_id > '0' AND o.store_id = '" . (int)$this->config->get('config_store_id') . "' AND os.language_id = '" . (int)$this->config->get('config_language_id') . "' ORDER BY o.order_id DESC LIMIT " . (int)$start . "," . (int)$limit);

		return $query->rows;
	}

	public function getOrderPayments($order_id) {
		$query = $this->db->query("SELECT op.amount, op.payment_method, op.payment_code, op.date_added FROM " . DB_PREFIX . "order_payment op LEFT JOIN `" . DB_PREFIX . "order` o ON (op.order_id = o.order_id) WHERE op.order_id = '" . (int)$order_id . "' AND o.customer_id = '" . (int)$this->customer->getId() . "' AND o.customer_id != '0' ORDER BY op.date_added ASC, op.order_payment_id ASC");

		return $query->rows;
	}

	public function getPaymentStatus($total, $paid_amount, $decimal_place = 4, $currency_value = 1) {
		$total = (float)$total;
		$paid_amount = (float)$paid_amount;

		if ($total <= 0) {
			return 'paid';
		}

		if ($paid_amount <= 0) {
			return 'unpaid';
		}

		if (round(($paid_amount - $total) * (float)$currency_value, (int)$decimal_place) > 0) {
			return 'overpaid';
		}

		if ($paid_amount >= $total) {
			return 'paid';
		}

		return 'partial';
	}

	public function getOrderProduct($order_id, $order_product_id) {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "order_product WHERE order_id = '" . (int)$order_id . "' AND order_product_id = '" . (int)$order_product_id . "'");

		return $query->row;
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
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "order_voucher` WHERE order_id = '" . (int)$order_id . "'");

		return $query->rows;
	}

	public function getOrderTotals($order_id) {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "order_total WHERE order_id = '" . (int)$order_id . "' ORDER BY sort_order");

		return $query->rows;
	}

	public function getOrderHistories($order_id) {
		$query = $this->db->query("SELECT date_added, os.name AS status, oh.comment, oh.comment_key, oh.comment_params, oh.notify FROM " . DB_PREFIX . "order_history oh LEFT JOIN " . DB_PREFIX . "order_status os ON oh.order_status_id = os.order_status_id WHERE oh.order_id = '" . (int)$order_id . "' AND os.language_id = '" . (int)$this->config->get('config_language_id') . "' ORDER BY oh.date_added DESC");

		return $query->rows;
	}

	public function getTotalOrders() {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "order` o WHERE customer_id = '" . (int)$this->customer->getId() . "' AND o.order_status_id > '0' AND o.store_id = '" . (int)$this->config->get('config_store_id') . "'");

		return $query->row['total'];
	}

	public function getTotalOrderProductsByOrderId($order_id) {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM " . DB_PREFIX . "order_product WHERE order_id = '" . (int)$order_id . "'");

		return $query->row['total'];
	}

	/**
	 * Bulk product counts for many orders (N+1 killer).
	 * Returns [order_id => count].
	 */
	public function getTotalOrderProductsByOrderIds(array $order_ids) {
		if (empty($order_ids)) {
			return array();
		}

		$ids = array_values(array_unique(array_map('intval', $order_ids)));

		$query = $this->db->query("SELECT order_id, COUNT(*) AS total FROM " . DB_PREFIX . "order_product WHERE order_id IN (" . implode(',', $ids) . ") GROUP BY order_id");

		$result = array();

		foreach ($query->rows as $row) {
			$result[(int)$row['order_id']] = (int)$row['total'];
		}

		return $result;
	}

	public function getTotalOrderVouchersByOrderId($order_id) {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "order_voucher` WHERE order_id = '" . (int)$order_id . "'");

		return $query->row['total'];
	}

	/**
	 * Bulk voucher counts for many orders (N+1 killer).
	 * Returns [order_id => count].
	 */
	public function getTotalOrderVouchersByOrderIds(array $order_ids) {
		if (empty($order_ids)) {
			return array();
		}

		$ids = array_values(array_unique(array_map('intval', $order_ids)));

		$query = $this->db->query("SELECT order_id, COUNT(*) AS total FROM `" . DB_PREFIX . "order_voucher` WHERE order_id IN (" . implode(',', $ids) . ") GROUP BY order_id");

		$result = array();

		foreach ($query->rows as $row) {
			$result[(int)$row['order_id']] = (int)$row['total'];
		}

		return $result;
	}

	/**
	 * Bulk return lookup for many orders (N+1 killer).
	 * Returns [order_id => ['count' => int, 'status' => string]] using the
	 * most recent return's status name for that order.
	 *
	 * @param int[] $order_ids
	 * @return array<int, array{count: int, status: string}>
	 */
	public function getReturnStatusByOrderIds(array $order_ids) {
		if (empty($order_ids)) {
			return array();
		}

		$ids = array_values(array_unique(array_map('intval', $order_ids)));

		$query = $this->db->query("SELECT r.order_id, COUNT(*) AS total, (SELECT rs.name FROM `" . DB_PREFIX . "return` r2 LEFT JOIN `" . DB_PREFIX . "return_status` rs ON (rs.return_status_id = r2.return_status_id AND rs.language_id = '" . (int)$this->config->get('config_language_id') . "') WHERE r2.order_id = r.order_id ORDER BY r2.return_id DESC LIMIT 1) AS status FROM `" . DB_PREFIX . "return` r WHERE r.order_id IN (" . implode(',', $ids) . ") GROUP BY r.order_id");

		$result = array();

		foreach ($query->rows as $row) {
			$result[(int)$row['order_id']] = array(
				'count'  => (int)$row['total'],
				'status' => (string)$row['status'],
			);
		}

		return $result;
	}

	/**
	 * Bulk product images for order list (N+1 killer).
	 * Returns [order_id => [image filename, ...]] ordered by order_product_id.
	 * Prefers variant image when variant_id is set and variant has an image.
	 *
	 * @param int[] $order_ids
	 * @return array<int, string[]>
	 */
	public function getOrderProductsImagesByOrderIds(array $order_ids) {
		if (empty($order_ids)) {
			return array();
		}

		$ids = array_values(array_unique(array_map('intval', $order_ids)));

		$query = $this->db->query("SELECT op.order_id, COALESCE(NULLIF(pv.image, ''), p.image) AS image FROM `" . DB_PREFIX . "order_product` op LEFT JOIN `" . DB_PREFIX . "product` p ON p.product_id = op.product_id LEFT JOIN `" . DB_PREFIX . "product_variant` pv ON pv.variant_id = op.variant_id AND pv.product_id = op.product_id WHERE op.order_id IN (" . implode(',', $ids) . ") ORDER BY op.order_id ASC, op.order_product_id ASC");

		$result = array();

		foreach ($query->rows as $row) {
			$result[(int)$row['order_id']][] = (string)$row['image'];
		}

		return $result;
	}

	/**
	 * Bulk shipped/ordered quantity sums for many orders (N+1 killer).
	 * Returns [order_id => ['ordered' => float, 'shipped' => float]].
	 *
	 * @param int[] $order_ids
	 * @return array<int, array{ordered: float, shipped: float}>
	 */
	public function getShippingSumsByOrderIds(array $order_ids) {
		if (empty($order_ids)) {
			return array();
		}

		$ids = array_values(array_unique(array_map('intval', $order_ids)));

		$query = $this->db->query("SELECT op.order_id, SUM(op.quantity) AS ordered, SUM(LEAST(COALESCE(si.shipped, 0), op.quantity)) AS shipped FROM `" . DB_PREFIX . "order_product` op LEFT JOIN (SELECT order_product_id, SUM(quantity) AS shipped FROM `" . DB_PREFIX . "order_shipment_item` GROUP BY order_product_id) si ON si.order_product_id = op.order_product_id WHERE op.order_id IN (" . implode(',', $ids) . ") GROUP BY op.order_id");

		$result = array();

		foreach ($query->rows as $row) {
			$result[(int)$row['order_id']] = array(
				'ordered' => (float)$row['ordered'],
				'shipped' => (float)$row['shipped'],
			);
		}

		return $result;
	}
}
