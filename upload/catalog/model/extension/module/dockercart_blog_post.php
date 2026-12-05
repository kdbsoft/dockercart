<?php
/**
 * DockerCart Blog - Post Catalog Model
 *
 * @package    DockerCart Blog
 * @version    1.0.0
 * @author     DockerCart Official
 *
 * Description: Catalog model for blog posts (frontend).
 *              Provides methods for retrieving published posts with caching.
 */

class ModelExtensionModuleDockercartBlogPost extends Model {

	/**
	 * Get single post by ID
	 *
	 * @param int $post_id
	 * @return array|false
	 */
	public function getPost($post_id) {
		$cache_key = 'blog.post.' . (int)$post_id . '.' . (int)$this->config->get('config_language_id') . '.' . (int)$this->config->get('config_store_id');

		$post_data = $this->cache->get($cache_key);

		if (!$post_data) {
			$query = $this->db->query("SELECT DISTINCT bp.*, bpd.name, bpd.description, bpd.content,
					bpd.advanced_content, bpd.meta_title, bpd.meta_description, bpd.meta_keyword, ba.name as author_name
					FROM `" . DB_PREFIX . "blog_post` bp
					LEFT JOIN `" . DB_PREFIX . "blog_post_description` bpd ON (bp.post_id = bpd.post_id)
					LEFT JOIN `" . DB_PREFIX . "blog_post_to_store` bps ON (bp.post_id = bps.post_id)
					LEFT JOIN `" . DB_PREFIX . "blog_author` ba ON (bp.author_id = ba.author_id)
					WHERE bp.post_id = '" . (int)$post_id . "'
					AND bpd.language_id = '" . (int)$this->config->get('config_language_id') . "'
					AND bps.store_id = '" . (int)$this->config->get('config_store_id') . "'
					AND bp.status = '1'
					AND bp.date_published <= NOW()");

			if ($query->num_rows) {
				$post_data = $query->row;

				// Get tags
				$tag_query = $this->db->query("SELECT GROUP_CONCAT(tag SEPARATOR ', ') as tags
						FROM `" . DB_PREFIX . "blog_post_tag`
						WHERE post_id = '" . (int)$post_id . "'
						AND language_id = '" . (int)$this->config->get('config_language_id') . "'");

				$post_data['tags'] = $tag_query->row['tags'];

				$this->cache->set($cache_key, $post_data, 3600);
			}
		}

		return $post_data;
	}

	/**
	 * Get posts with filtering and pagination
	 *
	 * @param array $data Filters
	 * @return array
	 */
	public function getPosts($data = array()) {
		$sql = "SELECT DISTINCT bp.post_id, bp.author_id, bp.image, bp.background_image, bp.status,
				bp.featured, bp.allow_comments, bp.sort_order, bp.views, bp.date_published,
				bp.date_added, bp.date_modified, bpd.name, bpd.description, ba.name as author_name
				FROM `" . DB_PREFIX . "blog_post` bp
				LEFT JOIN `" . DB_PREFIX . "blog_post_description` bpd ON (bp.post_id = bpd.post_id)
				LEFT JOIN `" . DB_PREFIX . "blog_post_to_store` bps ON (bp.post_id = bps.post_id)
				LEFT JOIN `" . DB_PREFIX . "blog_author` ba ON (bp.author_id = ba.author_id)
				WHERE bpd.language_id = '" . (int)$this->config->get('config_language_id') . "'
				AND bps.store_id = '" . (int)$this->config->get('config_store_id') . "'
				AND bp.status = '1'
				AND bp.date_published <= NOW()";

		// Filter by category
		if (!empty($data['filter_category_id'])) {
			$sql .= " AND EXISTS (SELECT 1 FROM `" . DB_PREFIX . "blog_post_to_category` bpc
					WHERE bpc.post_id = bp.post_id
					AND bpc.category_id = '" . (int)$data['filter_category_id'] . "')";
		}

		// Filter by author
		if (!empty($data['filter_author_id'])) {
			$sql .= " AND bp.author_id = '" . (int)$data['filter_author_id'] . "'";
		}

		// Filter by featured
		if (isset($data['filter_featured'])) {
			$sql .= " AND bp.featured = '" . (int)$data['filter_featured'] . "'";
		}

		// Filter by tag
		if (!empty($data['filter_tag'])) {
			$sql .= " AND EXISTS (SELECT 1 FROM `" . DB_PREFIX . "blog_post_tag` bpt
					WHERE bpt.post_id = bp.post_id
					AND bpt.language_id = '" . (int)$this->config->get('config_language_id') . "'
					AND bpt.tag = '" . $this->db->escape($data['filter_tag']) . "')";
		}

		// Search
		if (!empty($data['filter_search'])) {
			$sql .= " AND (bpd.name LIKE '%" . $this->db->escape($data['filter_search']) . "%'
					OR bpd.description LIKE '%" . $this->db->escape($data['filter_search']) . "%'
					OR bpd.content LIKE '%" . $this->db->escape($data['filter_search']) . "%')";
		}

		$sql .= " GROUP BY bp.post_id";

		// Sorting
		$sort_data = array(
			'bpd.name',
			'bp.date_published',
			'bp.views',
			'bp.sort_order'
		);

		if (isset($data['sort']) && in_array($data['sort'], $sort_data)) {
			$sql .= " ORDER BY " . $data['sort'];
		} else {
			$sql .= " ORDER BY bp.date_published";
		}

		if (isset($data['order']) && ($data['order'] == 'ASC')) {
			$sql .= " ASC";
		} else {
			$sql .= " DESC";
		}

		// Pagination
		if (isset($data['start']) || isset($data['limit'])) {
			if ($data['start'] < 0) {
				$data['start'] = 0;
			}

			if ($data['limit'] < 1) {
				$data['limit'] = 10;
			}

			$sql .= " LIMIT " . (int)$data['start'] . "," . (int)$data['limit'];
		}

		$query = $this->db->query($sql);

		return $query->rows;
	}

	/**
	 * Get total posts count
	 *
	 * @param array $data Filters
	 * @return int
	 */
	public function getTotalPosts($data = array()) {
		$sql = "SELECT COUNT(DISTINCT bp.post_id) AS total
				FROM `" . DB_PREFIX . "blog_post` bp
				LEFT JOIN `" . DB_PREFIX . "blog_post_description` bpd ON (bp.post_id = bpd.post_id)
				LEFT JOIN `" . DB_PREFIX . "blog_post_to_store` bps ON (bp.post_id = bps.post_id)
				WHERE bpd.language_id = '" . (int)$this->config->get('config_language_id') . "'
				AND bps.store_id = '" . (int)$this->config->get('config_store_id') . "'
				AND bp.status = '1'
				AND bp.date_published <= NOW()";

		if (!empty($data['filter_category_id'])) {
			$sql .= " AND EXISTS (SELECT 1 FROM `" . DB_PREFIX . "blog_post_to_category` bpc
					WHERE bpc.post_id = bp.post_id
					AND bpc.category_id = '" . (int)$data['filter_category_id'] . "')";
		}

		if (!empty($data['filter_author_id'])) {
			$sql .= " AND bp.author_id = '" . (int)$data['filter_author_id'] . "'";
		}

		if (isset($data['filter_featured'])) {
			$sql .= " AND bp.featured = '" . (int)$data['filter_featured'] . "'";
		}

		if (!empty($data['filter_tag'])) {
			$sql .= " AND EXISTS (SELECT 1 FROM `" . DB_PREFIX . "blog_post_tag` bpt
					WHERE bpt.post_id = bp.post_id
					AND bpt.language_id = '" . (int)$this->config->get('config_language_id') . "'
					AND bpt.tag = '" . $this->db->escape($data['filter_tag']) . "')";
		}

		if (!empty($data['filter_search'])) {
			$sql .= " AND (bpd.name LIKE '%" . $this->db->escape($data['filter_search']) . "%'
					OR bpd.description LIKE '%" . $this->db->escape($data['filter_search']) . "%'
					OR bpd.content LIKE '%" . $this->db->escape($data['filter_search']) . "%')";
		}

		$query = $this->db->query($sql);

		return $query->row['total'];
	}

	/**
	 * Get post categories
	 *
	 * @param int $post_id
	 * @return array
	 */
	public function getPostCategories($post_id) {
		$query = $this->db->query("SELECT bpc.category_id, bcd.name
				FROM `" . DB_PREFIX . "blog_post_to_category` bpc
				LEFT JOIN `" . DB_PREFIX . "blog_category` bc ON (bpc.category_id = bc.category_id)
				LEFT JOIN `" . DB_PREFIX . "blog_category_description` bcd ON (bpc.category_id = bcd.category_id)
				WHERE bpc.post_id = '" . (int)$post_id . "'
				AND bcd.language_id = '" . (int)$this->config->get('config_language_id') . "'
				AND (
					EXISTS (
						SELECT 1 FROM `" . DB_PREFIX . "blog_category_to_store` bcs
						WHERE bcs.category_id = bc.category_id
						AND bcs.store_id = '" . (int)$this->config->get('config_store_id') . "'
					)
					OR NOT EXISTS (
						SELECT 1 FROM `" . DB_PREFIX . "blog_category_to_store` bcs_all
						WHERE bcs_all.category_id = bc.category_id
					)
				)
				AND bc.status = '1'
				ORDER BY bc.sort_order, bcd.name");

		return $query->rows;
	}

	/**
	 * Increment post view counter
	 *
	 * @param int $post_id
	 */
	public function incrementViews($post_id) {
		$this->db->query("UPDATE `" . DB_PREFIX . "blog_post`
				SET views = views + 1
				WHERE post_id = '" . (int)$post_id . "'");

		// Invalidate cache after incrementing views
		$cache_key = 'blog.post.' . (int)$post_id . '.' . (int)$this->config->get('config_language_id') . '.' . (int)$this->config->get('config_store_id');
		$this->cache->delete($cache_key);
	}

	/**
	 * Get related posts based on categories
	 *
	 * @param int $post_id
	 * @param int $limit
	 * @return array
	 */
	public function getRelatedPosts($post_id, $limit = 5) {
		$post_data = array();

		$query = $this->db->query("SELECT DISTINCT bp.post_id, bp.author_id, bp.image, bp.background_image, bp.status,
				bp.featured, bp.allow_comments, bp.sort_order, bp.views, bp.date_published,
				bp.date_added, bp.date_modified, bpd.name, bpd.description, ba.name as author_name
				FROM `" . DB_PREFIX . "blog_post` bp
				LEFT JOIN `" . DB_PREFIX . "blog_post_description` bpd ON (bp.post_id = bpd.post_id)
				LEFT JOIN `" . DB_PREFIX . "blog_post_to_store` bps ON (bp.post_id = bps.post_id)
				LEFT JOIN `" . DB_PREFIX . "blog_post_to_category` bpc ON (bp.post_id = bpc.post_id)
				LEFT JOIN `" . DB_PREFIX . "blog_author` ba ON (bp.author_id = ba.author_id)
				WHERE bpd.language_id = '" . (int)$this->config->get('config_language_id') . "'
				AND bps.store_id = '" . (int)$this->config->get('config_store_id') . "'
				AND bp.status = '1'
				AND bp.date_published <= NOW()
				AND bp.post_id != '" . (int)$post_id . "'
				AND bpc.category_id IN (SELECT category_id FROM `" . DB_PREFIX . "blog_post_to_category` WHERE post_id = '" . (int)$post_id . "')
				GROUP BY bp.post_id
				ORDER BY bp.date_published DESC
				LIMIT " . (int)$limit);

		return $query->rows;
	}

	/**
	 * Recommended products of a post, in the administrator's order.
	 *
	 * The rows come from ModelCatalogProduct::getProductsByIds() — the same path
	 * every storefront listing uses — so a blog card renders the price of the
	 * product page: ProductPricingCalculator (quantity tier, customer-group price,
	 * group discount/markup, special, default variant) normalises the row to the
	 * base currency and PricePresenter only presents it.
	 *
	 * This method used to price the post's own SELECT: a special subquery pinned
	 * to `config_customer_group_id`, no group price / group multiplier / tier, and
	 * one cache entry shared by every visitor — so the card could show another
	 * group's special and disagree with the product page (docs §29).
	 *
	 * @param int $post_id
	 * @return array<int, array<string, mixed>>
	 */
	public function getPostProducts($post_id) {
		// Cache the selection only. Prices are per-visitor (customer group) and
		// must not be served from a shared entry; the rows themselves are the
		// catalogue model's job. The key matches the one the blog admin model
		// deletes on save (`deleteRecommendationCache()`).
		$cache_key = 'blog.recommendations.products.' . (int)$post_id . '.' . (int)$this->config->get('config_language_id') . '.' . (int)$this->config->get('config_store_id');

		$product_ids = $this->cache->get($cache_key);

		if (!is_array($product_ids)) {
			$query = $this->db->query("SELECT p.product_id
					FROM `" . DB_PREFIX . "blog_post_to_product` bptp
					LEFT JOIN `" . DB_PREFIX . "product` p ON (bptp.product_id = p.product_id)
					LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (p.product_id = pd.product_id)
					LEFT JOIN `" . DB_PREFIX . "product_to_store` p2s ON (p.product_id = p2s.product_id)
					WHERE bptp.post_id = '" . (int)$post_id . "'
					AND pd.language_id = '" . (int)$this->config->get('config_language_id') . "'
					AND p.status = '1'
					AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "'
					ORDER BY (p.quantity <= 0 AND p.preorder = '0') ASC, p.sort_order, pd.name");

			$product_ids = array();

			foreach ($query->rows as $row) {
				$product_id = (int)$row['product_id'];

				if ($product_id > 0 && !in_array($product_id, $product_ids, true)) {
					$product_ids[] = $product_id;
				}
			}

			$this->cache->set($cache_key, $product_ids, 3600);
		}

		if (empty($product_ids)) {
			return array();
		}

		$this->load->model('catalog/product');

		$products_info = $this->model_catalog_product->getProductsByIds($product_ids);

		$products = array();

		foreach ($product_ids as $product_id) {
			if (isset($products_info[(int)$product_id])) {
				$products[] = $products_info[(int)$product_id];
			}
		}

		return $products;
	}

	public function getPostProductCategories($post_id) {
		$cache_key = 'blog.recommendations.categories.' . (int)$post_id . '.' . (int)$this->config->get('config_language_id') . '.' . (int)$this->config->get('config_store_id');

		$data = $this->cache->get($cache_key);

		if ($data !== false) {
			return $data;
		}

		$query = $this->db->query("SELECT c.category_id, cd.name, c.image, cd.description
				FROM `" . DB_PREFIX . "blog_post_to_product_category` bptpc
				LEFT JOIN `" . DB_PREFIX . "category` c ON (bptpc.category_id = c.category_id)
				LEFT JOIN `" . DB_PREFIX . "category_description` cd ON (c.category_id = cd.category_id)
				LEFT JOIN `" . DB_PREFIX . "category_to_store` c2s ON (c.category_id = c2s.category_id)
				WHERE bptpc.post_id = '" . (int)$post_id . "'
				AND cd.language_id = '" . (int)$this->config->get('config_language_id') . "'
				AND c.status = '1'
				AND c2s.store_id = '" . (int)$this->config->get('config_store_id') . "'
				ORDER BY c.sort_order, cd.name");

		$this->cache->set($cache_key, $query->rows, 3600);

		return $query->rows;
	}

	public function getPostManufacturers($post_id) {
		$cache_key = 'blog.recommendations.manufacturers.' . (int)$post_id . '.' . (int)$this->config->get('config_store_id');

		$data = $this->cache->get($cache_key);

		if ($data !== false) {
			return $data;
		}

		$query = $this->db->query("SELECT m.manufacturer_id, m.name, m.image, m.sort_order
				FROM `" . DB_PREFIX . "blog_post_to_manufacturer` bptm
				LEFT JOIN `" . DB_PREFIX . "manufacturer` m ON (bptm.manufacturer_id = m.manufacturer_id)
				LEFT JOIN `" . DB_PREFIX . "manufacturer_to_store` m2s ON (m.manufacturer_id = m2s.manufacturer_id)
				WHERE bptm.post_id = '" . (int)$post_id . "'
				AND m2s.store_id = '" . (int)$this->config->get('config_store_id') . "'
				ORDER BY m.sort_order, m.name");

		$this->cache->set($cache_key, $query->rows, 3600);

		return $query->rows;
	}
}
