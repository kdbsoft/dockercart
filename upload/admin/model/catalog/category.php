<?php
class ModelCatalogCategory extends Model {
	public function addCategory($data) {
		// Advanced Description: flag + shared structure (resolveSave also
		// seeds the first-enable conversion from the classic copy).
		[$advanced_flag, $advanced_json, $advanced_content] = \Dockercart\Description\Sections::resolveSave($data, 'category_description');

		$this->db->query("INSERT INTO " . DB_PREFIX . "category SET parent_id = '" . (int)$data['parent_id'] . "', `top` = '" . (isset($data['top']) ? (int)$data['top'] : 0) . "', `column` = '" . (isset($data['column']) ? (int)$data['column'] : 0) . "', sort_order = '" . (int)$data['sort_order'] . "', status = '" . (int)$data['status'] . "', use_advanced_description = '" . (int)$advanced_flag . "', advanced_description = '" . $this->db->escape($advanced_json) . "', date_modified = NOW(), date_added = NOW()");

		$category_id = $this->db->getLastId();

		if (isset($data['image'])) {
			$this->db->query("UPDATE " . DB_PREFIX . "category SET image = '" . $this->db->escape($data['image']) . "' WHERE category_id = '" . (int)$category_id . "'");
		}

		if (isset($data['icon'])) {
			$this->db->query("UPDATE " . DB_PREFIX . "category SET icon = '" . $this->db->escape($data['icon']) . "' WHERE category_id = '" . (int)$category_id . "'");
		}

		if (isset($data['background_image'])) {
			$this->db->query("UPDATE " . DB_PREFIX . "category SET background_image = '" . $this->db->escape($data['background_image']) . "' WHERE category_id = '" . (int)$category_id . "'");
		}

		if (isset($data['review_criteria_group_id'])) {
			$this->db->query("UPDATE " . DB_PREFIX . "category SET review_criteria_group_id = '" . (int)$data['review_criteria_group_id'] . "' WHERE category_id = '" . (int)$category_id . "'");
		}

		$this->db->query("UPDATE " . DB_PREFIX . "category SET compare_block = '" . $this->db->escape(\Dockercart\Catalog\CompareVisibility::normalize($data['compare_block'] ?? '')) . "' WHERE category_id = '" . (int)$category_id . "'");

		$this->saveCategoryBanner($category_id, $data);

		foreach ($data['category_description'] as $language_id => $value) {
			$this->db->query("INSERT INTO " . DB_PREFIX . "category_description SET category_id = '" . (int)$category_id . "', language_id = '" . (int)$language_id . "', name = '" . $this->db->escape($value['name']) . "', description = '" . $this->db->escape($value['description']) . "', meta_title = '" . $this->db->escape($value['meta_title']) . "', meta_description = '" . $this->db->escape($value['meta_description']) . "', meta_keyword = '" . $this->db->escape($value['meta_keyword']) . "', advanced_content = '" . $this->db->escape($advanced_content[(int)$language_id] ?? '') . "'");
		}

		// MySQL Hierarchical Data Closure Table Pattern
		$level = 0;

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "category_path` WHERE category_id = '" . (int)$data['parent_id'] . "' ORDER BY `level` ASC");

		foreach ($query->rows as $result) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "category_path` SET `category_id` = '" . (int)$category_id . "', `path_id` = '" . (int)$result['path_id'] . "', `level` = '" . (int)$level . "'");

			$level++;
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "category_path` SET `category_id` = '" . (int)$category_id . "', `path_id` = '" . (int)$category_id . "', `level` = '" . (int)$level . "'");

		if (isset($data['category_store'])) {
			foreach ($data['category_store'] as $store_id) {
				$this->db->query("INSERT INTO " . DB_PREFIX . "category_to_store SET category_id = '" . (int)$category_id . "', store_id = '" . (int)$store_id . "'");
			}
		}
		
		if (isset($data['category_seo_url'])) {
			$seo_url_updated = false;
			foreach ($data['category_seo_url'] as $store_id => $language) {
				foreach ($language as $language_id => $keyword) {
					if (!empty($keyword)) {
						$this->db->query("INSERT INTO " . DB_PREFIX . "seo_url SET store_id = '" . (int)$store_id . "', language_id = '" . (int)$language_id . "', query = 'category_id=" . (int)$category_id . "', keyword = '" . $this->db->escape($keyword) . "'");
						$seo_url_updated = true;
					}
				}
			}

			if ($seo_url_updated) {
				$this->load->model('design/seo_url');
				$this->model_design_seo_url->invalidateSeoUrlCache();
			}
		}
		
		// Set which layout to use with this category
		if (isset($data['category_layout'])) {
			foreach ($data['category_layout'] as $store_id => $layout_id) {
				$this->db->query("INSERT INTO " . DB_PREFIX . "category_to_layout SET category_id = '" . (int)$category_id . "', store_id = '" . (int)$store_id . "', layout_id = '" . (int)$layout_id . "'");
			}
		}

		if (isset($data['category_related'])) {
			foreach ($data['category_related'] as $related_id) {
				$this->db->query("INSERT INTO " . DB_PREFIX . "category_related SET category_id = '" . (int)$category_id . "', related_id = '" . (int)$related_id . "'");
			}
		}

		// Clear all category cache
		$this->cache->delete('category');

		return $category_id;
	}

	public function editCategory($category_id, $data) {
		// Advanced Description: read the stored halves first - a classic-mode
		// save must keep them (they act as the fallback), a first switch-on
		// with nothing composed converts the classic copy of this save.
		$stored_row = $this->db->query("SELECT use_advanced_description, advanced_description FROM " . DB_PREFIX . "category WHERE category_id = '" . (int)$category_id . "'")->row;
		$stored_descriptions = $this->getCategoryDescriptions($category_id);

		[$advanced_flag, $advanced_json, $advanced_content] = \Dockercart\Description\Sections::resolveSave($data, 'category_description', (string)($stored_row['advanced_description'] ?? ''), $stored_descriptions, (int)($stored_row['use_advanced_description'] ?? 0));

		$this->db->query("UPDATE " . DB_PREFIX . "category SET parent_id = '" . (int)$data['parent_id'] . "', `top` = '" . (isset($data['top']) ? (int)$data['top'] : 0) . "', `column` = '" . (isset($data['column']) ? (int)$data['column'] : 0) . "', sort_order = '" . (int)$data['sort_order'] . "', status = '" . (int)$data['status'] . "', use_advanced_description = '" . (int)$advanced_flag . "', advanced_description = '" . $this->db->escape($advanced_json) . "', date_modified = NOW() WHERE category_id = '" . (int)$category_id . "'");

		if (isset($data['image'])) {
			$this->db->query("UPDATE " . DB_PREFIX . "category SET image = '" . $this->db->escape($data['image']) . "' WHERE category_id = '" . (int)$category_id . "'");
		}

		if (isset($data['icon'])) {
			$this->db->query("UPDATE " . DB_PREFIX . "category SET icon = '" . $this->db->escape($data['icon']) . "' WHERE category_id = '" . (int)$category_id . "'");
		}

	if (isset($data['background_image'])) {
		$this->db->query("UPDATE " . DB_PREFIX . "category SET background_image = '" . $this->db->escape($data['background_image']) . "' WHERE category_id = '" . (int)$category_id . "'");
	}

	if (isset($data['review_criteria_group_id'])) {
		$this->db->query("UPDATE " . DB_PREFIX . "category SET review_criteria_group_id = '" . (int)$data['review_criteria_group_id'] . "' WHERE category_id = '" . (int)$category_id . "'");
	}

	$compare_block = \Dockercart\Catalog\CompareVisibility::normalize($data['compare_block'] ?? '');

	$this->invalidateCompareOnSwitch($category_id, $compare_block);

	$this->db->query("UPDATE " . DB_PREFIX . "category SET compare_block = '" . $this->db->escape($compare_block) . "' WHERE category_id = '" . (int)$category_id . "'");

	$this->saveCategoryBanner($category_id, $data);

	$this->db->query("DELETE FROM " . DB_PREFIX . "category_description WHERE category_id = '" . (int)$category_id . "'");

		foreach ($data['category_description'] as $language_id => $value) {
			$this->db->query("INSERT INTO " . DB_PREFIX . "category_description SET category_id = '" . (int)$category_id . "', language_id = '" . (int)$language_id . "', name = '" . $this->db->escape($value['name']) . "', description = '" . $this->db->escape($value['description']) . "', meta_title = '" . $this->db->escape($value['meta_title']) . "', meta_description = '" . $this->db->escape($value['meta_description']) . "', meta_keyword = '" . $this->db->escape($value['meta_keyword']) . "', advanced_content = '" . $this->db->escape($advanced_content[(int)$language_id] ?? '') . "'");
		}

		// MySQL Hierarchical Data Closure Table Pattern
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "category_path` WHERE path_id = '" . (int)$category_id . "' ORDER BY level ASC");

		if ($query->rows) {
			foreach ($query->rows as $category_path) {
				// Delete the path below the current one
				$this->db->query("DELETE FROM `" . DB_PREFIX . "category_path` WHERE category_id = '" . (int)$category_path['category_id'] . "' AND level < '" . (int)$category_path['level'] . "'");

				$path = array();

				// Get the nodes new parents
				$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "category_path` WHERE category_id = '" . (int)$data['parent_id'] . "' ORDER BY level ASC");

				foreach ($query->rows as $result) {
					$path[] = $result['path_id'];
				}

				// Get whats left of the nodes current path
				$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "category_path` WHERE category_id = '" . (int)$category_path['category_id'] . "' ORDER BY level ASC");

				foreach ($query->rows as $result) {
					$path[] = $result['path_id'];
				}

				// Combine the paths with a new level
				$level = 0;

				foreach ($path as $path_id) {
					$this->db->query("REPLACE INTO `" . DB_PREFIX . "category_path` SET category_id = '" . (int)$category_path['category_id'] . "', `path_id` = '" . (int)$path_id . "', level = '" . (int)$level . "'");

					$level++;
				}
			}
		} else {
			// Delete the path below the current one
			$this->db->query("DELETE FROM `" . DB_PREFIX . "category_path` WHERE category_id = '" . (int)$category_id . "'");

			// Fix for records with no paths
			$level = 0;

			$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "category_path` WHERE category_id = '" . (int)$data['parent_id'] . "' ORDER BY level ASC");

			foreach ($query->rows as $result) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "category_path` SET category_id = '" . (int)$category_id . "', `path_id` = '" . (int)$result['path_id'] . "', level = '" . (int)$level . "'");

				$level++;
			}

			$this->db->query("REPLACE INTO `" . DB_PREFIX . "category_path` SET category_id = '" . (int)$category_id . "', `path_id` = '" . (int)$category_id . "', level = '" . (int)$level . "'");
		}

		$this->db->query("DELETE FROM " . DB_PREFIX . "category_to_store WHERE category_id = '" . (int)$category_id . "'");

		if (isset($data['category_store'])) {
			foreach ($data['category_store'] as $store_id) {
				$this->db->query("INSERT INTO " . DB_PREFIX . "category_to_store SET category_id = '" . (int)$category_id . "', store_id = '" . (int)$store_id . "'");
			}
		}

		// SEO URL
		$this->db->query("DELETE FROM `" . DB_PREFIX . "seo_url` WHERE query = 'category_id=" . (int)$category_id . "'");
		$seo_url_updated = true;

		if (isset($data['category_seo_url'])) {
			foreach ($data['category_seo_url'] as $store_id => $language) {
				foreach ($language as $language_id => $keyword) {
					if (!empty($keyword)) {
						$this->db->query("INSERT INTO " . DB_PREFIX . "seo_url SET store_id = '" . (int)$store_id . "', language_id = '" . (int)$language_id . "', query = 'category_id=" . (int)$category_id . "', keyword = '" . $this->db->escape($keyword) . "'");
					}
				}
			}
		}

		if ($seo_url_updated) {
			$this->load->model('design/seo_url');
			$this->model_design_seo_url->invalidateSeoUrlCache();
		}
		
		$this->db->query("DELETE FROM " . DB_PREFIX . "category_to_layout WHERE category_id = '" . (int)$category_id . "'");

		if (isset($data['category_layout'])) {
			foreach ($data['category_layout'] as $store_id => $layout_id) {
				$this->db->query("INSERT INTO " . DB_PREFIX . "category_to_layout SET category_id = '" . (int)$category_id . "', store_id = '" . (int)$store_id . "', layout_id = '" . (int)$layout_id . "'");
			}
		}

		$this->db->query("DELETE FROM " . DB_PREFIX . "category_related WHERE category_id = '" . (int)$category_id . "'");

		if (isset($data['category_related'])) {
			foreach ($data['category_related'] as $related_id) {
				$this->db->query("INSERT INTO " . DB_PREFIX . "category_related SET category_id = '" . (int)$category_id . "', related_id = '" . (int)$related_id . "'");
			}
		}

		// Clear all category cache
		$this->cache->delete('category');
		// Clear specific category caches for all language and store combinations
		$query = $this->db->query("SELECT DISTINCT language_id FROM " . DB_PREFIX . "language");
		$languages = $query->rows;
		$query = $this->db->query("SELECT DISTINCT store_id FROM " . DB_PREFIX . "store");
		$stores = $query->rows;
		
		foreach ($languages as $lang) {
			foreach ($stores as $store) {
				$this->cache->delete('category.' . (int)$category_id . '.' . (int)$lang['language_id'] . '.' . (int)$store['store_id']);
			}
		}
	}

	public function deleteCategory($category_id) {
		$this->db->query("DELETE FROM " . DB_PREFIX . "category_path WHERE category_id = '" . (int)$category_id . "'");

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "category_path WHERE path_id = '" . (int)$category_id . "'");

		foreach ($query->rows as $result) {
			$this->deleteCategory($result['category_id']);
		}

		$this->db->query("DELETE FROM " . DB_PREFIX . "category WHERE category_id = '" . (int)$category_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "category_description WHERE category_id = '" . (int)$category_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "category_to_store WHERE category_id = '" . (int)$category_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "category_to_layout WHERE category_id = '" . (int)$category_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "product_to_category WHERE category_id = '" . (int)$category_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "seo_url WHERE query = 'category_id=" . (int)$category_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "coupon_category WHERE category_id = '" . (int)$category_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "category_related WHERE category_id = '" . (int)$category_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "category_related WHERE related_id = '" . (int)$category_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "product_related_category WHERE category_id = '" . (int)$category_id . "'");

		$this->load->model('design/seo_url');
		$this->model_design_seo_url->invalidateSeoUrlCache();

		// Clear all category cache
		$this->cache->delete('category');
		// Clear specific category caches for all language and store combinations
		$query = $this->db->query("SELECT DISTINCT language_id FROM " . DB_PREFIX . "language");
		$languages = $query->rows;
		$query = $this->db->query("SELECT DISTINCT store_id FROM " . DB_PREFIX . "store");
		$stores = $query->rows;
		
		foreach ($languages as $lang) {
			foreach ($stores as $store) {
				$this->cache->delete('category.' . (int)$category_id . '.' . (int)$lang['language_id'] . '.' . (int)$store['store_id']);
			}
		}
	}

	public function copyCategory($category_id)
	{
		$query = $this->db->query(
			"SELECT * FROM " .
				DB_PREFIX .
				"category WHERE category_id = '" .
				(int) $category_id .
				"'",
		);

		if (!$query->num_rows) {
			return false;
		}

		$category = $query->row;

		$data = [];

		$data["parent_id"] = $category["parent_id"];
		$data["top"] = $category["top"];
		$data["column"] = $category["column"];
		$data["sort_order"] = $category["sort_order"];
		$data["status"] = $category["status"];
		$data["image"] = $category["image"];
		$data["background_image"] = $category["background_image"];
		$data["banner_id"] = $category["banner_id"];
		$data["compare_block"] =
			$category["compare_block"] ??
			\Dockercart\Catalog\CompareVisibility::INHERIT;
		$data["category_description"] = $this->getCategoryDescriptions(
			$category_id,
		);
		$data["use_advanced_description"] = $category["use_advanced_description"] ?? 0;
		$data["advanced_description"] = (string) ($category["advanced_description"] ?? "");
		$data["category_store"] = $this->getCategoryStores($category_id);
		$data["category_layout"] = $this->getCategoryLayouts($category_id);
		$data["category_related"] = $this->getCategoryRelated($category_id);

		$seo_urls = $this->getCategorySeoUrls($category_id);

		foreach ($seo_urls as $store_id => &$languages) {
			foreach ($languages as $language_id => &$keyword) {
				$keyword = $this->getUniqueCopyName(
					$keyword,
					DB_PREFIX . "seo_url",
					"keyword",
				);
			}
		}
		unset($languages, $keyword);

		$data["category_seo_url"] = $seo_urls;

		$new_category_id = $this->addCategory($data);

		// Recursively copy child categories
		$children_query = $this->db->query(
			"SELECT category_id FROM " .
				DB_PREFIX .
				"category WHERE parent_id = '" .
				(int) $category_id .
				"'",
		);

		foreach ($children_query->rows as $child) {
			$this->copyChildCategory(
				(int) $child["category_id"],
				$new_category_id,
			);
		}

		$this->cache->delete("category");

		return $new_category_id;
	}

	private function copyChildCategory($category_id, $new_parent_id)
	{
		$query = $this->db->query(
			"SELECT * FROM " .
				DB_PREFIX .
				"category WHERE category_id = '" .
				(int) $category_id .
				"'",
		);

		if (!$query->num_rows) {
			return;
		}

		$category = $query->row;

		$data = [];

		$data["parent_id"] = $new_parent_id;
		$data["top"] = 0;
		$data["column"] = $category["column"];
		$data["sort_order"] = $category["sort_order"];
		$data["status"] = $category["status"];
		$data["image"] = $category["image"];
		$data["background_image"] = $category["background_image"];
		$data["banner_id"] = $category["banner_id"];
		$data["compare_block"] =
			$category["compare_block"] ??
			\Dockercart\Catalog\CompareVisibility::INHERIT;
		$data["category_description"] = $this->getCategoryDescriptions(
			$category_id,
		);
		$data["use_advanced_description"] = $category["use_advanced_description"] ?? 0;
		$data["advanced_description"] = (string) ($category["advanced_description"] ?? "");
		$data["category_store"] = $this->getCategoryStores($category_id);
		$data["category_layout"] = $this->getCategoryLayouts($category_id);
		$data["category_related"] = $this->getCategoryRelated($category_id);

		$seo_urls = $this->getCategorySeoUrls($category_id);

		foreach ($seo_urls as $store_id => &$languages) {
			foreach ($languages as $language_id => &$keyword) {
				$keyword = $this->getUniqueCopyName(
					$keyword,
					DB_PREFIX . "seo_url",
					"keyword",
				);
			}
		}
		unset($languages, $keyword);

		$data["category_seo_url"] = $seo_urls;

		$new_child_id = $this->addCategory($data);

		$children_query = $this->db->query(
			"SELECT category_id FROM " .
				DB_PREFIX .
				"category WHERE parent_id = '" .
				(int) $category_id .
				"'",
		);

		foreach ($children_query->rows as $child) {
			$this->copyChildCategory(
				(int) $child["category_id"],
				$new_child_id,
			);
		}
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

	public function repairCategories($parent_id = 0) {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "category WHERE parent_id = '" . (int)$parent_id . "'");

		foreach ($query->rows as $category) {
			// Delete the path below the current one
			$this->db->query("DELETE FROM `" . DB_PREFIX . "category_path` WHERE category_id = '" . (int)$category['category_id'] . "'");

			// Fix for records with no paths
			$level = 0;

			$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "category_path` WHERE category_id = '" . (int)$parent_id . "' ORDER BY level ASC");

			foreach ($query->rows as $result) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "category_path` SET category_id = '" . (int)$category['category_id'] . "', `path_id` = '" . (int)$result['path_id'] . "', level = '" . (int)$level . "'");

				$level++;
			}

			$this->db->query("REPLACE INTO `" . DB_PREFIX . "category_path` SET category_id = '" . (int)$category['category_id'] . "', `path_id` = '" . (int)$category['category_id'] . "', level = '" . (int)$level . "'");

			$this->repairCategories($category['category_id']);
		}
	}

	public function getCategory($category_id) {
		$query = $this->db->query("SELECT DISTINCT *, (SELECT GROUP_CONCAT(cd1.name ORDER BY level SEPARATOR '&nbsp;&nbsp;&gt;&nbsp;&nbsp;') FROM " . DB_PREFIX . "category_path cp LEFT JOIN " . DB_PREFIX . "category_description cd1 ON (cp.path_id = cd1.category_id AND cp.category_id != cp.path_id) WHERE cp.category_id = c.category_id AND cd1.language_id = '" . (int)$this->config->get('config_language_id') . "' GROUP BY cp.category_id) AS path FROM " . DB_PREFIX . "category c LEFT JOIN " . DB_PREFIX . "category_description cd2 ON (c.category_id = cd2.category_id) WHERE c.category_id = '" . (int)$category_id . "' AND cd2.language_id = '" . (int)$this->config->get('config_language_id') . "'");
		
		return $query->row;
	}

	public function getCategories($data = array()) {
		$sql = "SELECT cp.category_id AS category_id, GROUP_CONCAT(cd1.name ORDER BY cp.level SEPARATOR '&nbsp;&nbsp;&gt;&nbsp;&nbsp;') AS name, c1.parent_id, c1.sort_order FROM " . DB_PREFIX . "category_path cp LEFT JOIN " . DB_PREFIX . "category c1 ON (cp.category_id = c1.category_id) LEFT JOIN " . DB_PREFIX . "category c2 ON (cp.path_id = c2.category_id) LEFT JOIN " . DB_PREFIX . "category_description cd1 ON (cp.path_id = cd1.category_id) LEFT JOIN " . DB_PREFIX . "category_description cd2 ON (cp.category_id = cd2.category_id) WHERE cd1.language_id = '" . (int)$this->config->get('config_language_id') . "' AND cd2.language_id = '" . (int)$this->config->get('config_language_id') . "'";

		if (!empty($data['filter_name'])) {
			$sql .= " AND cd2.name LIKE '%" . $this->db->escape($data['filter_name']) . "%'";
		}

		$sql .= " GROUP BY cp.category_id";

		$sort_data = array(
			'name',
			'sort_order'
		);

		if (isset($data['sort']) && in_array($data['sort'], $sort_data)) {
			$sql .= " ORDER BY " . $data['sort'];
		} else {
			$sql .= " ORDER BY sort_order";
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

	public function getParentCategories($data = array()) {
		$sql = "SELECT c.category_id, cd.name, c.sort_order, c.image, c.status FROM " . DB_PREFIX . "category c LEFT JOIN " . DB_PREFIX . "category_description cd ON (c.category_id = cd.category_id) WHERE c.parent_id = '0' AND cd.language_id = '" . (int)$this->config->get('config_language_id') . "'";

		$sort_data = array(
			'name',
			'sort_order'
		);

		if (isset($data['sort']) && in_array($data['sort'], $sort_data)) {
			if ($data['sort'] == 'name') {
				$sql .= " ORDER BY cd.name";
			} else {
				$sql .= " ORDER BY c.sort_order";
			}
		} else {
			$sql .= " ORDER BY c.sort_order";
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

	public function getCategoriesByTopParents($parent_ids = array(), $sort = 'name', $order = 'ASC') {
		if (!$parent_ids) {
			return array();
		}

		$parent_ids = array_map('intval', $parent_ids);
		$parent_ids_sql = implode(',', $parent_ids);

		$sql = "SELECT c.category_id, c.parent_id, c.sort_order, cd.name, c.image, c.status FROM " . DB_PREFIX . "category c LEFT JOIN " . DB_PREFIX . "category_description cd ON (c.category_id = cd.category_id) LEFT JOIN " . DB_PREFIX . "category_path cp ON (cp.category_id = c.category_id) WHERE cp.path_id IN (" . $parent_ids_sql . ") AND c.category_id NOT IN (" . $parent_ids_sql . ") AND cd.language_id = '" . (int)$this->config->get('config_language_id') . "' GROUP BY c.category_id";

		if ($sort == 'sort_order') {
			$sql .= " ORDER BY c.parent_id ASC, c.sort_order";
		} else {
			$sql .= " ORDER BY c.parent_id ASC, cd.name";
		}

		if ($order == 'DESC') {
			$sql .= " DESC";
		} else {
			$sql .= " ASC";
		}

		$query = $this->db->query($sql);

		return $query->rows;
	}

	public function getCategoryDescriptions($category_id) {
		$category_description_data = array();

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "category_description WHERE category_id = '" . (int)$category_id . "'");

		foreach ($query->rows as $result) {
			$category_description_data[$result['language_id']] = array(
				'name'             => $result['name'],
				'meta_title'       => $result['meta_title'],
				'meta_description' => $result['meta_description'],
				'meta_keyword'     => $result['meta_keyword'],
				'description'      => $result['description'],
				'advanced_content' => (string) ($result['advanced_content'] ?? '')
			);
		}

		return $category_description_data;
	}

	private function saveCategoryBanner($category_id, $data) {
		$banner_id = !empty($data['banner_id']) ? (int)$data['banner_id'] : 0;

		$this->db->query("UPDATE " . DB_PREFIX . "category SET banner_id = " . ($banner_id ? "'" . $banner_id . "'" : 'NULL') . " WHERE category_id = '" . (int)$category_id . "'");
	}
	
	public function getCategoryPath($category_id) {
		$query = $this->db->query("SELECT category_id, path_id, level FROM " . DB_PREFIX . "category_path WHERE category_id = '" . (int)$category_id . "'");

		return $query->rows;
	}
	
	public function getCategoryStores($category_id) {
		$category_store_data = array();

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "category_to_store WHERE category_id = '" . (int)$category_id . "'");

		foreach ($query->rows as $result) {
			$category_store_data[] = $result['store_id'];
		}

		return $category_store_data;
	}
	
	public function getCategorySeoUrls($category_id) {
		$category_seo_url_data = array();
		
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "seo_url WHERE query = 'category_id=" . (int)$category_id . "'");

		foreach ($query->rows as $result) {
			$category_seo_url_data[$result['store_id']][$result['language_id']] = $result['keyword'];
		}

		return $category_seo_url_data;
	}
	
	public function getCategoryLayouts($category_id) {
		$category_layout_data = array();

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "category_to_layout WHERE category_id = '" . (int)$category_id . "'");

		foreach ($query->rows as $result) {
			$category_layout_data[$result['store_id']] = $result['layout_id'];
		}

		return $category_layout_data;
	}

	public function getTreeCategories() {
		$language_id = (int)$this->config->get('config_language_id');

		$query = $this->db->query(
			"SELECT c.category_id, c.parent_id, c.sort_order, cd.name
			FROM " . DB_PREFIX . "category c
			LEFT JOIN " . DB_PREFIX . "category_description cd
				ON (c.category_id = cd.category_id AND cd.language_id = '" . $language_id . "')
			ORDER BY c.sort_order ASC, cd.name ASC"
		);

		$rows = $query->rows;

		$children_map = array();
		$by_id = array();

		foreach ($rows as $row) {
			$id = (int)$row['category_id'];
			$pid = (int)$row['parent_id'];
			$by_id[$id] = $row;
			$children_map[$pid][] = $row;
		}

		$result = array();

		foreach ($rows as $row) {
			if ((int)$row['parent_id'] === 0) {
				$this->walkTree($result, $children_map, $by_id, (int)$row['category_id'], 0, '');
			}
		}

		return $result;
	}

	private function walkTree(array &$result, array &$children_map, array &$by_id, $category_id, $level, $parent_path) {
		$cat = $by_id[$category_id];
		$path = $parent_path ? $parent_path . ' > ' . $cat['name'] : $cat['name'];

		$result[] = array(
			'category_id'  => $category_id,
			'parent_id'    => (int)$cat['parent_id'],
			'name'         => $cat['name'],
			'path'         => $path,
			'level'        => $level,
			'has_children' => !empty($children_map[$category_id]),
			'sort_order'   => $cat['sort_order'],
		);

		if (!empty($children_map[$category_id])) {
			foreach ($children_map[$category_id] as $child) {
				$this->walkTree($result, $children_map, $by_id, (int)$child['category_id'], $level + 1, $path);
			}
		}
	}

	public function getTotalCategories() {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM " . DB_PREFIX . "category");

		return $query->row['total'];
	}

	public function getTotalParentCategories() {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM " . DB_PREFIX . "category WHERE parent_id = '0'");

		return $query->row['total'];
	}
	
	public function getTotalCategoriesByLayoutId($layout_id) {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM " . DB_PREFIX . "category_to_layout WHERE layout_id = '" . (int)$layout_id . "'");

		return $query->row['total'];
	}

	public function updateCategoryImage($category_id, $image) {
		$this->db->query("UPDATE " . DB_PREFIX . "category SET image = '" . $this->db->escape($image) . "' WHERE category_id = '" . (int)$category_id . "'");
	}

	public function updateCategoryIcon($category_id, $icon) {
		$this->db->query("UPDATE " . DB_PREFIX . "category SET icon = '" . $this->db->escape($icon) . "' WHERE category_id = '" . (int)$category_id . "'");
	}

	public function updateCategoryField($category_id, $data) {
		$int_fields = array('sort_order', 'status');

		$sets = array();
		foreach ($int_fields as $field) {
			if (isset($data[$field])) {
				$sets[] = "`" . $field . "` = '" . (int)$data[$field] . "'";
			}
		}

		if (!empty($sets)) {
			$this->db->query("UPDATE " . DB_PREFIX . "category SET " . implode(', ', $sets) . " WHERE category_id = '" . (int)$category_id . "'");
		}
	}

	public function getCategoryRelated($category_id) {
		$category_related_data = array();

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "category_related WHERE category_id = '" . (int)$category_id . "'");

		foreach ($query->rows as $result) {
			$category_related_data[] = $result['related_id'];
		}

		return $category_related_data;
	}

	public function updateCategoryNames($category_id, $names) {
		foreach ($names as $language_id => $name) {
			$name = trim((string)$name);

			$this->db->query("UPDATE " . DB_PREFIX . "category_description SET name = '" . $this->db->escape($name) . "' WHERE category_id = '" . (int)$category_id . "' AND language_id = '" . (int)$language_id . "'");
		}
	}

	/**
	 * The "compare with similar" switch decides which products get a prepared
	 * comparison payload, so flipping it changes the block of a whole subtree —
	 * including products whose own `date_modified` did not move (an incremental
	 * run would never revisit them). Dropping the payloads makes the storefront
	 * fall back to a live build at once, and marks the next rebuild as a full one
	 * (see Similarity::invalidate()).
	 *
	 * @param int    $category_id
	 * @param string $new_value normalised `compare_block`
	 * @return void
	 */
	private function invalidateCompareOnSwitch(int $category_id, string $new_value): void {
		$current = $this->db->query("SELECT compare_block FROM " . DB_PREFIX . "category WHERE category_id = '" . (int)$category_id . "'");

		if (!$current->num_rows || (string)$current->row['compare_block'] === $new_value) {
			return;
		}

		$this->load->model('extension/module/dockercart_compare');

		$this->model_extension_module_dockercart_compare->invalidate();
	}
}