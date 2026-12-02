<?php
class ModelCatalogAttribute extends Model {
	public function addAttribute($data) {
		// `compare_direction` is the comparison rule (see
		// Dockercart\Catalog\AttributeRules); the column default is 'auto', so a
		// caller that does not know about it keeps the current behaviour.
		$direction = \Dockercart\Catalog\AttributeRules::normalize($data['compare_direction'] ?? null);

		$this->db->query("INSERT INTO " . DB_PREFIX . "attribute SET attribute_group_id = '" . (int)$data['attribute_group_id'] . "', sort_order = '" . (int)$data['sort_order'] . "', status = '" . (isset($data['status']) ? (int)$data['status'] : 1) . "', compare_direction = '" . $this->db->escape($direction) . "'");

		$attribute_id = $this->db->getLastId();

		foreach ($data['attribute_description'] as $language_id => $value) {
			$this->db->query("INSERT INTO " . DB_PREFIX . "attribute_description SET attribute_id = '" . (int)$attribute_id . "', language_id = '" . (int)$language_id . "', name = '" . $this->db->escape($value['name']) . "'");
		}

		return $attribute_id;
	}

	public function editAttribute($attribute_id, $data) {
		$set = "attribute_group_id = '" . (int)$data['attribute_group_id'] . "', sort_order = '" . (int)$data['sort_order'] . "', status = '" . (isset($data['status']) ? (int)$data['status'] : 1) . "'";

		// The rule is only touched when the caller knows about it: an import,
		// a third-party form or an older OCMOD payload would otherwise silently
		// reset every rule it does not post back to `auto`.
		if (array_key_exists('compare_direction', $data)) {
			$set .= ", compare_direction = '" . $this->db->escape(\Dockercart\Catalog\AttributeRules::normalize($data['compare_direction'])) . "'";
		}

		$this->db->query("UPDATE " . DB_PREFIX . "attribute SET " . $set . " WHERE attribute_id = '" . (int)$attribute_id . "'");

		$this->db->query("DELETE FROM " . DB_PREFIX . "attribute_description WHERE attribute_id = '" . (int)$attribute_id . "'");

		foreach ($data['attribute_description'] as $language_id => $value) {
			$this->db->query("INSERT INTO " . DB_PREFIX . "attribute_description SET attribute_id = '" . (int)$attribute_id . "', language_id = '" . (int)$language_id . "', name = '" . $this->db->escape($value['name']) . "'");
		}
	}

	public function deleteAttribute($attribute_id) {
		$this->db->query("DELETE FROM " . DB_PREFIX . "attribute WHERE attribute_id = '" . (int)$attribute_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "attribute_description WHERE attribute_id = '" . (int)$attribute_id . "'");
	}

	public function copyAttribute($attribute_id)
	{
		$query = $this->db->query(
			"SELECT * FROM " .
				DB_PREFIX .
				"attribute WHERE attribute_id = '" .
				(int) $attribute_id .
				"'",
		);

		if (!$query->num_rows) {
			return false;
		}

		$attribute = $query->row;

		$data = [];

		$data["attribute_group_id"] = $attribute["attribute_group_id"];
		$data["sort_order"] = $attribute["sort_order"];
		$data["status"] = $attribute["status"];
		// A copy of "Вага: меньше — лучше" must stay a weight-like rule; copying
		// the name without the rule would silently reset it to the dictionary.
		$data["compare_direction"] = $attribute["compare_direction"] ?? "auto";
		$data["attribute_description"] = $this->getAttributeDescriptions(
			$attribute_id,
		);

		$default_language_id = (int) $this->config->get("config_language_id");

		if (
			isset(
				$data["attribute_description"][$default_language_id]["name"],
			)
		) {
			$data["attribute_description"][$default_language_id]["name"] = $this->getUniqueCopyName(
				$data["attribute_description"][$default_language_id]["name"],
				DB_PREFIX . "attribute_description",
				"name",
			);
		}

		return $this->addAttribute($data);
	}

	private function getUniqueCopyName($original, $table, $column)
	{
		$base = $original;

		if (preg_match('/^(.+)-copy(\d*)$/', $original, $matches)) {
			$base = $matches[1];
		}

		$counter = 0;

		do {
			$counter++;
			$suffix = $counter > 1 ? (string) $counter : "";
			$candidate = $base . "-copy" . $suffix;

			$query = $this->db->query(
				"SELECT COUNT(*) AS total FROM " .
					$table .
					" WHERE " .
					$column .
					" = '" .
					$this->db->escape($candidate) .
					"'",
			);
		} while ($query->row["total"] > 0);

		return $candidate;
	}

	public function getAttribute($attribute_id) {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "attribute a LEFT JOIN " . DB_PREFIX . "attribute_description ad ON (a.attribute_id = ad.attribute_id) WHERE a.attribute_id = '" . (int)$attribute_id . "' AND ad.language_id = '" . (int)$this->config->get('config_language_id') . "'");

		return $query->row;
	}

	/**
	 * Stored comparison rule for one attribute ('auto' when the column is absent
	 * or holds an unknown value).
	 *
	 * @param int $attribute_id
	 * @return string
	 */
	public function getCompareDirection($attribute_id) {
		$query = $this->db->query("SELECT compare_direction FROM " . DB_PREFIX . "attribute WHERE attribute_id = '" . (int)$attribute_id . "'");

		return $query->num_rows ? \Dockercart\Catalog\AttributeRules::normalize($query->row['compare_direction']) : \Dockercart\Catalog\AttributeRules::AUTO;
	}

	public function getAttributes($data = array()) {
		$sql = "SELECT *, (SELECT agd.name FROM " . DB_PREFIX . "attribute_group_description agd WHERE agd.attribute_group_id = a.attribute_group_id AND agd.language_id = '" . (int)$this->config->get('config_language_id') . "') AS attribute_group FROM " . DB_PREFIX . "attribute a LEFT JOIN " . DB_PREFIX . "attribute_description ad ON (a.attribute_id = ad.attribute_id) WHERE ad.language_id = '" . (int)$this->config->get('config_language_id') . "'";

		if (!empty($data['filter_name'])) {
			$sql .= " AND ad.name LIKE '" . $this->db->escape($data['filter_name']) . "%'";
		}

		if (!empty($data['filter_attribute_group_id'])) {
			$sql .= " AND a.attribute_group_id = '" . $this->db->escape($data['filter_attribute_group_id']) . "'";
		}

		$sort_data = array(
			'ad.name',
			'attribute_group',
			'a.sort_order'
		);

		if (isset($data['sort']) && in_array($data['sort'], $sort_data)) {
			$sql .= " ORDER BY " . $data['sort'];
		} else {
			$sql .= " ORDER BY attribute_group, ad.name";
		}

		if (isset($data['order']) && ($data['order'] == 'DESC')) {
			$sql .= " DESC";
		} else {
			$sql .= " ASC";
		}

		if (isset($data['start']) || isset($data['limit'])) {
			if ($data['start'] < 0) {
				$data['start'] = 0;
			}

			if ($data['limit'] < 1) {
				$data['limit'] = 20;
			}

			$sql .= " LIMIT " . (int)$data['start'] . "," . (int)$data['limit'];
		}

		$query = $this->db->query($sql);

		return $query->rows;
	}

	public function getAttributeDescriptions($attribute_id) {
		$attribute_data = array();

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "attribute_description WHERE attribute_id = '" . (int)$attribute_id . "'");

		foreach ($query->rows as $result) {
			$attribute_data[$result['language_id']] = array('name' => $result['name']);
		}

		return $attribute_data;
	}

	public function getTotalAttributes() {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM " . DB_PREFIX . "attribute");

		return $query->row['total'];
	}

	public function getTotalAttributesByAttributeGroupId($attribute_group_id) {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM " . DB_PREFIX . "attribute WHERE attribute_group_id = '" . (int)$attribute_group_id . "'");

		return $query->row['total'];
	}

	public function updateAttributeField($attribute_id, $data) {
		$int_fields = array('sort_order', 'attribute_group_id', 'status');

		$sets = array();
		foreach ($int_fields as $field) {
			if (isset($data[$field])) {
				$sets[] = "`" . $field . "` = '" . (int)$data[$field] . "'";
			}
		}

		if (!empty($sets)) {
			$this->db->query("UPDATE " . DB_PREFIX . "attribute SET " . implode(', ', $sets) . " WHERE attribute_id = '" . (int)$attribute_id . "'");
		}
	}

	public function updateAttributeNames($attribute_id, $names) {
		foreach ($names as $language_id => $name) {
			$name = trim((string)$name);

			$this->db->query("UPDATE " . DB_PREFIX . "attribute_description SET name = '" . $this->db->escape($name) . "' WHERE attribute_id = '" . (int)$attribute_id . "' AND language_id = '" . (int)$language_id . "'");
		}
	}
}
