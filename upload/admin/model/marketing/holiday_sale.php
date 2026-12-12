<?php
class ModelMarketingHolidaySale extends Model {
	public function addHolidaySale($data) {
		$this->db->query("INSERT INTO " . DB_PREFIX . "dockercart_holiday_sale SET "
			. "`date_start` = '" . $this->db->escape($data['date_start']) . "', "
			. "`date_end` = '" . $this->db->escape($data['date_end']) . "', "
			. "`discount_type` = '" . $this->db->escape($data['discount_type']) . "', "
			. "`discount_value` = '" . (float)$data['discount_value'] . "', "
			. "`priority` = '" . (int)$data['priority'] . "', "
			. "`status` = '" . (int)$data['status'] . "', "
			. "`badge_style` = '" . $this->db->escape($data['badge_style']) . "', "
			. "`badge_icon` = '" . $this->db->escape($data['badge_icon']) . "', "
			. "`sort_order` = '" . (int)($data['sort_order'] ?? 0) . "', "
			. "`date_added` = NOW(), `date_modified` = NOW()");

		$holiday_sale_id = $this->db->getLastId();

		$this->saveDescriptions($holiday_sale_id, $data);
		$this->saveRules($holiday_sale_id, $data);

		return $holiday_sale_id;
	}

	public function editHolidaySale($holiday_sale_id, $data) {
		$this->db->query("UPDATE " . DB_PREFIX . "dockercart_holiday_sale SET "
			. "`date_start` = '" . $this->db->escape($data['date_start']) . "', "
			. "`date_end` = '" . $this->db->escape($data['date_end']) . "', "
			. "`discount_type` = '" . $this->db->escape($data['discount_type']) . "', "
			. "`discount_value` = '" . (float)$data['discount_value'] . "', "
			. "`priority` = '" . (int)$data['priority'] . "', "
			. "`status` = '" . (int)$data['status'] . "', "
			. "`badge_style` = '" . $this->db->escape($data['badge_style']) . "', "
			. "`badge_icon` = '" . $this->db->escape($data['badge_icon']) . "', "
			. "`sort_order` = '" . (int)($data['sort_order'] ?? 0) . "', "
			. "`date_modified` = NOW() "
			. "WHERE `holiday_sale_id` = '" . (int)$holiday_sale_id . "'");

		$this->db->query("DELETE FROM " . DB_PREFIX . "dockercart_holiday_sale_description WHERE `holiday_sale_id` = '" . (int)$holiday_sale_id . "'");
		$this->saveDescriptions($holiday_sale_id, $data);
		$this->saveRules($holiday_sale_id, $data);
	}

	public function deleteHolidaySale($holiday_sale_id) {
		$this->db->query("DELETE FROM " . DB_PREFIX . "dockercart_holiday_sale_product WHERE `holiday_sale_id` = '" . (int)$holiday_sale_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "dockercart_holiday_sale_manufacturer WHERE `holiday_sale_id` = '" . (int)$holiday_sale_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "dockercart_holiday_sale_category WHERE `holiday_sale_id` = '" . (int)$holiday_sale_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "dockercart_holiday_sale_description WHERE `holiday_sale_id` = '" . (int)$holiday_sale_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "dockercart_holiday_sale WHERE `holiday_sale_id` = '" . (int)$holiday_sale_id . "'");
	}

	/**
	 * Clone a campaign for next year's run: same discount, badge and rules,
	 * empty period (the operator fills the new dates in the form). No
	 * special rows are generated for the clone.
	 */
	public function copyHolidaySale($holiday_sale_id) {
		$source = $this->getHolidaySale($holiday_sale_id);

		if (!$source) {
			return 0;
		}

		$this->db->query("INSERT INTO " . DB_PREFIX . "dockercart_holiday_sale SET "
			. "`date_start` = '0000-00-00 00:00:00', `date_end` = '0000-00-00 00:00:00', "
			. "`discount_type` = '" . $this->db->escape($source['discount_type']) . "', "
			. "`discount_value` = '" . (float)$source['discount_value'] . "', "
			. "`priority` = '" . (int)$source['priority'] . "', "
			. "`status` = '" . (int)$source['status'] . "', "
			. "`badge_style` = '" . $this->db->escape($source['badge_style']) . "', "
			. "`badge_icon` = '" . $this->db->escape($source['badge_icon']) . "', "
			. "`sort_order` = '" . (int)$source['sort_order'] . "', "
			. "`date_added` = NOW(), `date_modified` = NOW()");

		$copy_id = $this->db->getLastId();

		foreach ($this->getDescriptions($holiday_sale_id) as $language_id => $value) {
			$this->db->query("INSERT INTO " . DB_PREFIX . "dockercart_holiday_sale_description SET "
				. "`holiday_sale_id` = '" . (int)$copy_id . "', "
				. "`language_id` = '" . (int)$language_id . "', "
				. "`name` = '" . $this->db->escape($value['name']) . "', "
				. "`description` = '" . $this->db->escape($value['description']) . "'");
		}

		foreach ($this->getCategoryIds($holiday_sale_id) as $category_id) {
			$this->db->query("INSERT INTO " . DB_PREFIX . "dockercart_holiday_sale_category SET `holiday_sale_id` = '" . (int)$copy_id . "', `category_id` = '" . (int)$category_id . "'");
		}

		foreach ($this->getManufacturerIds($holiday_sale_id) as $manufacturer_id) {
			$this->db->query("INSERT INTO " . DB_PREFIX . "dockercart_holiday_sale_manufacturer SET `holiday_sale_id` = '" . (int)$copy_id . "', `manufacturer_id` = '" . (int)$manufacturer_id . "'");
		}

		foreach ($this->getProductRules($holiday_sale_id) as $row) {
			$this->db->query("INSERT INTO " . DB_PREFIX . "dockercart_holiday_sale_product SET "
				. "`holiday_sale_id` = '" . (int)$copy_id . "', "
				. "`product_id` = '" . (int)$row['product_id'] . "', "
				. "`variant_id` = '" . (int)$row['variant_id'] . "', "
				. "`mode` = '" . (int)$row['mode'] . "'");
		}

		return $copy_id;
	}

	public function getHolidaySale($holiday_sale_id) {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "dockercart_holiday_sale WHERE `holiday_sale_id` = '" . (int)$holiday_sale_id . "' LIMIT 1");

		return $query->row ?: null;
	}

	public function getHolidaySales($data = array()) {
		$language_id = (int)$this->config->get('config_language_id');
		$sorts = array('hs.date_start', 'hs.date_end', 'hs.sort_order', 'hsd.name');

		$sql = "SELECT hs.*, hsd.`name` FROM " . DB_PREFIX . "dockercart_holiday_sale hs"
			. " LEFT JOIN " . DB_PREFIX . "dockercart_holiday_sale_description hsd ON (hsd.`holiday_sale_id` = hs.`holiday_sale_id` AND hsd.`language_id` = '" . $language_id . "')";

		$sort = isset($data['sort']) && in_array($data['sort'], $sorts, true) ? $data['sort'] : 'hs.date_start';
		$order = (isset($data['order']) && $data['order'] == 'DESC') ? 'DESC' : 'ASC';

		$sql .= " ORDER BY " . $sort . " " . $order;

		if (isset($data['start']) || isset($data['limit'])) {
			$start = isset($data['start']) ? max(0, (int)$data['start']) : 0;
			$limit = isset($data['limit']) ? max(1, (int)$data['limit']) : 20;
			$sql .= " LIMIT " . $start . "," . $limit;
		}

		$query = $this->db->query($sql);

		return $query->rows;
	}

	public function getTotalHolidaySales() {
		$query = $this->db->query("SELECT COUNT(*) AS `total` FROM " . DB_PREFIX . "dockercart_holiday_sale");

		return (int)$query->row['total'];
	}

	/**
	 * @return array<int, array{name: string, description: string}>
	 */
	public function getDescriptions($holiday_sale_id) {
		$result = array();
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "dockercart_holiday_sale_description WHERE `holiday_sale_id` = '" . (int)$holiday_sale_id . "'");

		foreach ($query->rows as $row) {
			$result[(int)$row['language_id']] = array(
				'name'        => $row['name'],
				'description' => (string)$row['description'],
			);
		}

		return $result;
	}

	/**
	 * @return array<int, int>
	 */
	public function getCategoryIds($holiday_sale_id) {
		$ids = array();
		$query = $this->db->query("SELECT `category_id` FROM " . DB_PREFIX . "dockercart_holiday_sale_category WHERE `holiday_sale_id` = '" . (int)$holiday_sale_id . "' ORDER BY `category_id` ASC");

		foreach ($query->rows as $row) {
			$ids[] = (int)$row['category_id'];
		}

		return $ids;
	}

	/**
	 * @return array<int, int>
	 */
	public function getManufacturerIds($holiday_sale_id) {
		$ids = array();
		$query = $this->db->query("SELECT `manufacturer_id` FROM " . DB_PREFIX . "dockercart_holiday_sale_manufacturer WHERE `holiday_sale_id` = '" . (int)$holiday_sale_id . "' ORDER BY `manufacturer_id` ASC");

		foreach ($query->rows as $row) {
			$ids[] = (int)$row['manufacturer_id'];
		}

		return $ids;
	}

	/**
	 * Manual include/exclude rows with the product name (admin language)
	 * for rendering the form wells.
	 *
	 * @return array<int, array{product_id: int, variant_id: int, mode: int, name: string}>
	 */
	public function getProductRules($holiday_sale_id) {
		$language_id = (int)$this->config->get('config_language_id');
		$result = array();

		$query = $this->db->query("SELECT hsp.*, pd.`name` FROM " . DB_PREFIX . "dockercart_holiday_sale_product hsp"
			. " LEFT JOIN " . DB_PREFIX . "product_description pd ON (pd.`product_id` = hsp.`product_id` AND pd.`language_id` = '" . $language_id . "')"
			. " WHERE hsp.`holiday_sale_id` = '" . (int)$holiday_sale_id . "'"
			. " ORDER BY hsp.`mode` DESC, hsp.`product_id` ASC, hsp.`variant_id` ASC");

		foreach ($query->rows as $row) {
			$result[] = array(
				'product_id' => (int)$row['product_id'],
				'variant_id' => (int)$row['variant_id'],
				'mode'       => (int)$row['mode'],
				'name'       => (string)($row['name'] ?? ('#' . (int)$row['product_id'])),
			);
		}

		return $result;
	}

	/**
	 * SKU per product id, for the CSV export of the manual list.
	 *
	 * @param array<int, int> $product_ids
	 * @return array<int, string>
	 */
	public function getProductSkus($product_ids) {
		$ids = array_values(array_unique(array_map('intval', (array)$product_ids)));
		$ids = array_filter($ids, static function ($id) {
			return $id > 0;
		});

		if (!$ids) {
			return array();
		}

		$result = array();
		$query = $this->db->query("SELECT `product_id`, `sku` FROM " . DB_PREFIX . "product WHERE `product_id` IN (" . implode(',', $ids) . ")");

		foreach ($query->rows as $row) {
			$result[(int)$row['product_id']] = (string)$row['sku'];
		}

		return $result;
	}

	/**
	 * Variant SKU per (product, variant), for the CSV export.
	 *
	 * @param array<int, int> $product_ids
	 * @return array<int, array<int, string>>
	 */
	public function getVariantSkus($product_ids) {
		$ids = array_values(array_unique(array_map('intval', (array)$product_ids)));
		$ids = array_filter($ids, static function ($id) {
			return $id > 0;
		});

		if (!$ids) {
			return array();
		}

		$result = array();
		$query = $this->db->query("SELECT `variant_id`, `product_id`, `sku` FROM " . DB_PREFIX . "product_variant WHERE `product_id` IN (" . implode(',', $ids) . ")");

		foreach ($query->rows as $row) {
			$result[(int)$row['product_id']][(int)$row['variant_id']] = (string)$row['sku'];
		}

		return $result;
	}

	/**
	 * All manufacturers for the form's multi-select (admin language names).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getManufacturers() {
		$language_id = (int)$this->config->get('config_language_id');

		$query = $this->db->query("SELECT m.`manufacturer_id`, md.`name` FROM " . DB_PREFIX . "manufacturer m"
			. " LEFT JOIN " . DB_PREFIX . "manufacturer_description md ON (md.`manufacturer_id` = m.`manufacturer_id` AND md.`language_id` = '" . $language_id . "')"
			. " ORDER BY md.`name` ASC");

		return $query->rows;
	}

	private function saveDescriptions($holiday_sale_id, $data) {
		foreach ((array)($data['holiday_sale'] ?? array()) as $language_id => $value) {
			$this->db->query("INSERT INTO " . DB_PREFIX . "dockercart_holiday_sale_description SET "
				. "`holiday_sale_id` = '" . (int)$holiday_sale_id . "', "
				. "`language_id` = '" . (int)$language_id . "', "
				. "`name` = '" . $this->db->escape(isset($value['name']) ? $value['name'] : '') . "', "
				. "`description` = '" . $this->db->escape(isset($value['description']) ? $value['description'] : '') . "'");
		}
	}

	private function saveRules($holiday_sale_id, $data) {
		$this->db->query("DELETE FROM " . DB_PREFIX . "dockercart_holiday_sale_category WHERE `holiday_sale_id` = '" . (int)$holiday_sale_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "dockercart_holiday_sale_manufacturer WHERE `holiday_sale_id` = '" . (int)$holiday_sale_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "dockercart_holiday_sale_product WHERE `holiday_sale_id` = '" . (int)$holiday_sale_id . "'");

		foreach ((array)($data['category_id'] ?? array()) as $category_id) {
			$this->db->query("INSERT INTO " . DB_PREFIX . "dockercart_holiday_sale_category SET `holiday_sale_id` = '" . (int)$holiday_sale_id . "', `category_id` = '" . (int)$category_id . "'");
		}

		foreach ((array)($data['manufacturer_id'] ?? array()) as $manufacturer_id) {
			$this->db->query("INSERT INTO " . DB_PREFIX . "dockercart_holiday_sale_manufacturer SET `holiday_sale_id` = '" . (int)$holiday_sale_id . "', `manufacturer_id` = '" . (int)$manufacturer_id . "'");
		}

		foreach ((array)($data['product_rules'] ?? array()) as $row) {
			$this->db->query("INSERT INTO " . DB_PREFIX . "dockercart_holiday_sale_product SET "
				. "`holiday_sale_id` = '" . (int)$holiday_sale_id . "', "
				. "`product_id` = '" . (int)$row['product_id'] . "', "
				. "`variant_id` = '" . (int)($row['variant_id'] ?? 0) . "', "
				. "`mode` = '" . (int)($row['mode'] ?? 1) . "'");
		}
	}
}
