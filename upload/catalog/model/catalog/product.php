<?php
class ModelCatalogProduct extends Model {
	public function updateViewed($product_id) {
		$this->db->query("UPDATE " . DB_PREFIX . "product SET viewed = (viewed + 1) WHERE product_id = '" . (int)$product_id . "'");
	}

	public function getProduct($product_id) {
		$this->autoRenewProductEntities();

		$cache_enabled = (int)$this->config->get('config_product_cache_status');
		$version_query = $this->db->query("SELECT date_modified FROM " . DB_PREFIX . "product WHERE product_id = '" . (int)$product_id . "'");
		$cache_stamp = 0;

		if ($version_query->num_rows && !empty($version_query->row['date_modified'])) {
			$cache_stamp = (int)strtotime($version_query->row['date_modified']);
		}

		$cache_key = 'product.get.v7.' . (int)$product_id . '.' . (int)$this->config->get('config_language_id') . '.' . (int)$this->config->get('config_store_id') . '.' . (int)$this->config->get('config_customer_group_id') . '.' . $cache_stamp;

		if ($cache_enabled) {
			$cached = $this->cache->get($cache_key);

			if (is_array($cached) && isset($cached['expires_at']) && array_key_exists('data', $cached)) {
				if ((int)$cached['expires_at'] > time()) {
					// The cached row predates any holiday-sale materialisation and
				// its badge would expire/start with the campaign, not with the
				// product stamp — refresh just that field live.
				if (is_array($cached['data'])) {
					$badges = $this->holidayBadges(array((int)$product_id));
					$cached['data']['holiday_sale'] = $badges[(int)$product_id] ?? null;
				}

				return $cached['data'];
				}

				$this->cache->delete($cache_key);
			}
		}

		$query = $this->db->query("SELECT DISTINCT *, p.use_advanced_description, p.advanced_description, pd.advanced_content, pd.name AS name, p.image, m.name AS manufacturer, (SELECT price FROM " . DB_PREFIX . "product_discount pd2 WHERE pd2.product_id = p.product_id AND pd2.customer_group_id = '" . (int)$this->config->get('config_customer_group_id') . "' AND pd2.quantity = '1' AND ((pd2.date_start = '0000-00-00' OR pd2.date_start < NOW()) AND (pd2.date_end = '0000-00-00' OR pd2.date_end > NOW())) ORDER BY pd2.priority ASC, pd2.price ASC, pd2.product_discount_id ASC LIMIT 1) AS discount, (SELECT price FROM " . DB_PREFIX . "product_special ps WHERE ps.product_id = p.product_id AND ps.customer_group_id = '" . (int)$this->config->get('config_customer_group_id') . "' AND ((ps.date_start = '0000-00-00' OR ps.date_start < NOW()) AND (ps.date_end = '0000-00-00' OR ps.date_end > NOW())) ORDER BY ps.priority ASC, ps.price ASC, ps.product_special_id ASC LIMIT 1) AS special, (SELECT ps2.date_end FROM " . DB_PREFIX . "product_special ps2 WHERE ps2.product_id = p.product_id AND ps2.customer_group_id = '" . (int)$this->config->get('config_customer_group_id') . "' AND ((ps2.date_start = '0000-00-00' OR ps2.date_start < NOW()) AND (ps2.date_end = '0000-00-00' OR ps2.date_end > NOW())) ORDER BY ps2.priority ASC, ps2.price ASC, ps2.product_special_id ASC LIMIT 1) AS special_date_end, (SELECT price FROM " . DB_PREFIX . "dockercart_product_customer_group_price dcgp WHERE dcgp.product_id = p.product_id AND dcgp.customer_group_id = '" . (int)$this->config->get('config_customer_group_id') . "') AS customer_group_price, (SELECT points FROM " . DB_PREFIX . "product_reward pr WHERE pr.product_id = p.product_id AND pr.customer_group_id = '" . (int)$this->config->get('config_customer_group_id') . "') AS reward, p.preorder, (SELECT wcd.unit FROM " . DB_PREFIX . "weight_class_description wcd WHERE p.weight_class_id = wcd.weight_class_id AND wcd.language_id = '" . (int)$this->config->get('config_language_id') . "') AS weight_class, (SELECT lcd.unit FROM " . DB_PREFIX . "length_class_description lcd WHERE p.length_class_id = lcd.length_class_id AND lcd.language_id = '" . (int)$this->config->get('config_language_id') . "') AS length_class, (SELECT AVG(rating) AS total FROM " . DB_PREFIX . "review r1 WHERE r1.product_id = p.product_id AND r1.status = '1' AND r1.parent_id IS NULL AND r1.rating > 0 GROUP BY r1.product_id) AS rating, (SELECT COUNT(*) AS total FROM " . DB_PREFIX . "review r2 WHERE r2.product_id = p.product_id AND r2.status = '1' AND r2.parent_id IS NULL GROUP BY r2.product_id) AS reviews, (SELECT 1 FROM " . DB_PREFIX . "product_gift pg WHERE pg.product_id = p.product_id AND (pg.date_start = '0000-00-00' OR pg.date_start <= NOW()) AND (pg.date_end = '0000-00-00' OR pg.date_end >= NOW()) LIMIT 1) AS has_gift, p.sort_order FROM " . DB_PREFIX . "product p LEFT JOIN " . DB_PREFIX . "product_description pd ON (p.product_id = pd.product_id) LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id) LEFT JOIN " . DB_PREFIX . "manufacturer m ON (p.manufacturer_id = m.manufacturer_id) WHERE p.product_id = '" . (int)$product_id . "' AND pd.language_id = '" . (int)$this->config->get('config_language_id') . "' AND p.status = '1' AND p.date_available <= NOW() AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "'");

		if ($query->num_rows) {
			$product_data = $this->normalizeProductRow($query->row);

			$pc = new ProductConfigurable($this->registry);
			$configurable = $pc->getConfigurable($product_id);

			if (!empty($configurable)) {
				$product_data = $this->hydrateConfigurable($product_data, $product_id, $pc);
			}
		} else {
			$product_data = false;
		}

		if ($cache_enabled) {
			$this->cache->set($cache_key, array(
				'expires_at' => time() + 3600,
				'data'       => $product_data
			));
		}

		return $product_data;
	}

	/**
	 * Active holiday-sale badges for a set of products (one bulk read).
	 * Returns an empty map until the holiday-sales migration has run, so a
	 * code deploy ahead of `make migrate` cannot break the catalogue.
	 *
	 * @param array $product_ids
	 * @return array<int, array>
	 */
	private function holidayBadges(array $product_ids) {
		static $available = null;

		if ($available === null) {
			$check = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "dockercart_holiday_sale'");
			$available = !empty($check->rows);
		}

		if (!$available) {
			return array();
		}

		$library = new \Dockercart\Catalog\HolidaySales($this->registry);

		return $library->badgesForProducts($product_ids, (int)$this->config->get('config_language_id'));
	}

	/**
	 * Normalize a raw product row from the catalog SELECT into the canonical
	 * product data array (price overrides, group discount/markup, special,
	 * sale timer). Shared by getProduct() and getProductsByIds().
	 *
	 * @param array $row
	 * @return array
	 */
	private function normalizeProductRow(array $row, ?array $pricing = null, $holiday_badge = null, $holiday_badge_precomputed = false) {
		// Holiday-sale badge: bulk callers pass the precomputed map entry;
		// the single-product path computes it here (one extra bulk query
		// for one id, never per-row on listings).
		if (!$holiday_badge_precomputed) {
			$badges = $this->holidayBadges(array((int)$row['product_id']));
			$holiday_badge = $badges[(int)$row['product_id']] ?? null;
		}
		// DockerCart: цена считается единым калькулятором (та же формула,
		// что в корзине и админке заказов). Количество для количественных
		// скидок в каталоге — 1 (цена «от»; реальное количество считают
		// корзина и заказ). В bulk-пути (getProductsByIds) pricing приходит
		// готовым из одного вызова calculateForLines() — без N+1.
		if ($pricing === null) {
			$calculator = new ProductPricingCalculator($this->registry);
			$pricing = $calculator->calculate((int)$row['product_id'], 0, 1);
		}

		$special = $pricing['special'];

		if ($special !== null) {
			$price = (float)$pricing['base_price'];
		} else {
			$price = (float)$pricing['price'];
		}

		// Sale timer: unix timestamp of the active special's end date (0 = no end date)
		$special_date_end = 0;

		if ($special !== null && !empty($row['special_date_end'])) {
			$date_end = (string)$row['special_date_end'];

			if ($date_end !== '' && $date_end !== '0000-00-00' && $date_end !== '0000-00-00 00:00:00') {
				$special_date_end = (int)strtotime($date_end);
			}
		}

		$quantity_step = isset($row['quantity_step']) ? (float)$row['quantity_step'] : 1.0;

		if ($quantity_step <= 0) {
			$quantity_step = 1.0;
		}

		return array(
			'product_id'       => $row['product_id'],
			'main_category_id' => isset($row['main_category_id']) ? (int)$row['main_category_id'] : 0,
			'name'             => $row['name'],
			'description'      => $row['description'],
			// Advanced Description: the mode flag + shared structure stay on the
			// product row; the per-language section texts ride the description row
			// (both columns arrive in this row through the SELECT DISTINCT * join).
			'use_advanced_description' => !empty($row['use_advanced_description']),
			'advanced_description'    => (string)($row['advanced_description'] ?? ''),
			'advanced_content'        => (string)($row['advanced_content'] ?? ''),
			'meta_title'       => $row['meta_title'],
			'meta_description' => $row['meta_description'],
			'meta_keyword'     => $row['meta_keyword'],
			'tag'              => $row['tag'],
			'model'            => $row['model'],
			'sku'              => $row['sku'],
			'upc'              => $row['upc'],
			'ean'              => $row['ean'],
			'jan'              => $row['jan'],
			'isbn'             => $row['isbn'],
			'mpn'              => $row['mpn'],
			'quantity'         => (float)$row['quantity'],
			'preorder'         => (int)$row['preorder'],
			'image'            => $row['image'],
			'model_3d'         => $row['model_3d'],
			'image_360'        => isset($row['image_360']) ? $row['image_360'] : '',
			'manufacturer_id'  => $row['manufacturer_id'],
			'manufacturer'     => $row['manufacturer'],
			'price'            => $this->currency->convertProductPrice($price, isset($row['currency_id']) ? (int)$row['currency_id'] : 0),
			'special'          => ($special === null) ? null : $this->currency->convertProductPrice((float)$special, isset($row['currency_id']) ? (int)$row['currency_id'] : 0),
			'currency_id'      => isset($row['currency_id']) ? (int)$row['currency_id'] : 0,
			'special_date_end' => $special_date_end,
			'reward'           => $row['reward'],
			'points'           => $row['points'],
			'tax_class_id'     => $row['tax_class_id'],
			'date_available'   => $row['date_available'],
			'weight'           => $row['weight'],
			'weight_class_id'  => $row['weight_class_id'],
			'length'           => $row['length'],
			'width'            => $row['width'],
			'height'           => $row['height'],
			'length_class_id'  => $row['length_class_id'],
			'subtract'         => $row['subtract'],
			'rating'           => round(($row['rating']===null) ? 0 : $row['rating'], 1),
			'reviews'          => $row['reviews'] ? $row['reviews'] : 0,
			'minimum'          => (float)$row['minimum'],
			'quantity_step'    => $quantity_step,
			'sort_order'       => $row['sort_order'],
			'status'           => $row['status'],
			'date_added'       => $row['date_added'],
			'date_modified'    => $row['date_modified'],
			'viewed'           => $row['viewed'],
			'has_gift'         => !empty($row['has_gift']),
			'holiday_sale'     => $holiday_badge,
			'discontinued'     => !empty($row['discontinued']),
			'call_for_price'   => !empty($row['call_for_price']),
			// Consumed by the product page's payment/shipping methods block: a
			// digital product has no delivery methods, and an offline-only
			// product hides every method that takes the money online.
			'digital'           => !empty($row['digital']),
			'no_online_payment' => !empty($row['no_online_payment'])
		);
	}

	/**
	 * Hydrate a configurable product: axes, variants, default variant overrides,
	 * aggregated stock and listing swatches. Identical shape to the original
	 * inline block that lived in getProduct().
	 *
	 * @param array $product_data normalized product row
	 * @param int $product_id
	 * @param ProductConfigurable $pc
	 * @return array
	 */
	private function hydrateConfigurable(array $product_data, $product_id, $pc) {
		$product_data['is_configurable'] = true;
		$product_data['configurable_options'] = $pc->getConfigurableOptions($product_id);
		$product_data['variants'] = $pc->getVariants($product_id);

		$default_variant = $pc->getDefaultVariant($product_id);

		if ($default_variant) {
			$product_data['default_variant'] = $default_variant;
			$product_data['default_variant_id'] = $default_variant['variant_id'];

			$product_data['default_option_value_ids'] = array();
			if (!empty($default_variant['values'])) {
				foreach ($default_variant['values'] as $dv) {
					$product_data['default_option_value_ids'][] = (int)$dv['option_value_id'];
				}
			}

			// Override base product data with default variant values
			if (isset($default_variant['price']) && $default_variant['price'] !== '' && (float)$default_variant['price'] > 0) {
				$product_data['base_price'] = $product_data['price'];

				// Цена/спеццена дефолтного варианта — единым калькулятором
				// (та же формула, что в корзине и админке заказов).
				$calculator = new ProductPricingCalculator($this->registry);
				$default_pricing = $calculator->calculate((int)$product_id, (int)$default_variant['variant_id'], 1);
				$currency_id = isset($product_data['currency_id']) ? (int)$product_data['currency_id'] : 0;

				if ($default_pricing['special'] !== null) {
					$product_data['price'] = (float)$this->currency->convertProductPrice($default_pricing['base_price'], $currency_id);
					$product_data['special'] = $this->currency->convertProductPrice($default_pricing['special'], $currency_id);
				} else {
					$product_data['price'] = (float)$this->currency->convertProductPrice($default_pricing['price'], $currency_id);
					$product_data['special'] = null;
				}

				if (!empty($default_pricing['special_date_end'])) {
					$product_data['special_date_end'] = (int)$default_pricing['special_date_end'];
				}
			}
			if (isset($default_variant['quantity'])) {
				$product_data['quantity'] = (float)$default_variant['quantity'];
			}
			if (isset($default_variant['subtract'])) {
				$product_data['subtract'] = (int)$default_variant['subtract'];
			}
			if (!empty($default_variant['model'])) {
				$product_data['model'] = $default_variant['model'];
			} elseif (!empty($default_variant['sku'])) {
				$product_data['model'] = $default_variant['sku'];
			}
			if (!empty($default_variant['upc'])) {
				$product_data['upc'] = $default_variant['upc'];
			}
			if (!empty($default_variant['ean'])) {
				$product_data['ean'] = $default_variant['ean'];
			}
			if (!empty($default_variant['mpn'])) {
				$product_data['mpn'] = $default_variant['mpn'];
			}
			if (!empty($default_variant['image'])) {
				$product_data['image'] = $default_variant['image'];
			}
			if (isset($default_variant['weight']) && (float)$default_variant['weight'] > 0) {
				$product_data['weight'] = (float)$default_variant['weight'];
			}
			if (!empty($product_data['is_configurable'])) {
				// Per-variant dimensions: override head values when the default
				// variant carries non-zero ones. Length/weight classes stay
				// global on the product row (shared across variants).
				if (isset($default_variant['length']) && (float)$default_variant['length'] > 0) {
					$product_data['length'] = (float)$default_variant['length'];
				}
				if (isset($default_variant['width']) && (float)$default_variant['width'] > 0) {
					$product_data['width'] = (float)$default_variant['width'];
				}
				if (isset($default_variant['height']) && (float)$default_variant['height'] > 0) {
					$product_data['height'] = (float)$default_variant['height'];
				}
			}
			if (isset($default_variant['weight_class_id']) && (int)$default_variant['weight_class_id'] > 0) {
				$product_data['weight_class_id'] = (int)$default_variant['weight_class_id'];
			}

			// Override price/special from the default variant via the shared
			// ProductPricingCalculator (same formula as the cart and admin).
			$calculator = new ProductPricingCalculator($this->registry);
			$default_pricing = $calculator->calculate((int)$product_id, (int)$default_variant['variant_id'], 1);
			$currency_id = isset($product_data['currency_id']) ? (int)$product_data['currency_id'] : 0;

			if ($default_pricing['special'] !== null) {
				$product_data['price'] = (float)$this->currency->convertProductPrice($default_pricing['base_price'], $currency_id);
				$product_data['special'] = $this->currency->convertProductPrice($default_pricing['special'], $currency_id);
			} else {
				if (!empty($default_pricing['price'])) {
					$product_data['price'] = (float)$this->currency->convertProductPrice($default_pricing['price'], $currency_id);
				}

				$product_data['special'] = null;
			}

			if (!empty($default_pricing['special_date_end'])) {
				$product_data['special_date_end'] = (int)$default_pricing['special_date_end'];
			}
		}

		$aggregated_stock = $pc->getAggregatedStock($product_id);
		$product_data['variants_in_stock'] = $aggregated_stock['variants_in_stock'];
		$product_data['total_variants'] = $aggregated_stock['total_variants'];

		$product_data['variant_specials'] = $pc->getVariantsSpecials($product_id);

		// When the search query matched a specific variant code, point the
		// product data at that variant instead of the default one, so listing
		// cards deep-link to it and show its code.
		if (isset($this->request->get['search']) && !empty($this->request->get['search'])) {
			$this->load->model('extension/module/dockercart_search');

			$matched = $this->model_extension_module_dockercart_search->resolveVariantsForProducts(
				array((int)$product_id),
				\Dockercart\Request\Query::decode($this->request->get['search'])
			);

			if (!empty($matched[$product_id]['variant_id'])) {
				$matched_variant = array();

				foreach ($product_data['variants'] as $variant) {
					if ((int)$variant['variant_id'] === (int)$matched[$product_id]['variant_id']) {
						$matched_variant = $variant;
						break;
					}
				}

				if (!empty($matched_variant)) {
					if (!empty($matched_variant['model'])) {
						$product_data['model'] = $matched_variant['model'];
					} elseif (!empty($matched_variant['sku'])) {
						$product_data['model'] = $matched_variant['sku'];
					}
					if (!empty($matched_variant['image'])) {
						$product_data['image'] = $matched_variant['image'];
					}
					if (isset($matched_variant['quantity'])) {
						$product_data['quantity'] = (float)$matched_variant['quantity'];
					}
					$product_data['default_variant_id'] = (int)$matched_variant['variant_id'];
					$product_data['default_variant'] = $matched_variant;
					$product_data['matched_variant_id'] = (int)$matched_variant['variant_id'];
					$product_data['matched_variant_model'] = !empty($matched_variant['model']) ? $matched_variant['model'] : ($matched_variant['sku'] ?? '');

					// Keep swatch "active" states in sync with the matched variant.
					$product_data['default_option_value_ids'] = array();
					if (!empty($matched_variant['values'])) {
						foreach ($matched_variant['values'] as $mv) {
							$product_data['default_option_value_ids'][] = (int)$mv['option_value_id'];
						}
					}

					// Price/special of the matched variant via the shared calculator
					// (same formula as the cart and product page).
					$calculator = new ProductPricingCalculator($this->registry);
					$matched_pricing = $calculator->calculate((int)$product_id, (int)$matched_variant['variant_id'], 1);

					if ($matched_pricing['special'] !== null) {
						$product_data['price'] = (float)$matched_pricing['base_price'];
						$product_data['special'] = $matched_pricing['special'];
					} else {
						if (!empty($matched_pricing['price'])) {
							$product_data['price'] = (float)$matched_pricing['price'];
						}
						$product_data['special'] = null;
					}
				}
			}
		}

		// Build variant swatches for listing cards
		$swatches = array();
		if (!empty($product_data['variants'])) {
			// Map of option_id => option_value_id for the default variant
			$default_map = array();
			if (!empty($product_data['default_variant']['values'])) {
				foreach ($product_data['default_variant']['values'] as $dv) {
					$default_map[(int)$dv['option_id']] = (int)$dv['option_value_id'];
				}
			}

			$best_variant = array();
			foreach ($product_data['variants'] as $v) {
				if (!$v['status']) continue;
				if (empty($v['values'])) continue;

				// Count how many other option values match the default variant
				$match = 0;
				foreach ($v['values'] as $vv) {
					$oid = (int)$vv['option_id'];
					if (isset($default_map[$oid]) && (int)$vv['option_value_id'] === $default_map[$oid]) {
						$match++;
					}
				}

				// For each option value in this variant, keep the best match
				foreach ($v['values'] as $vv) {
					$oid = (int)$vv['option_id'];
					$ovid = (int)$vv['option_value_id'];
					if (!isset($best_variant[$oid][$ovid]) || $match > $best_variant[$oid][$ovid]['match']) {
						$best_variant[$oid][$ovid] = array(
							'variant_id' => (int)$v['variant_id'],
							'name'       => $vv['name'],
							'image'      => $v['image'] ?? '',
							'match'      => $match,
						);
					}
				}
			}

			// Build color_code lookup from configurable_options values
			$color_code_map = array();
			foreach ($product_data['configurable_options'] as $axis) {
				foreach ($axis['values'] as $vv) {
					if (!empty($vv['color_code'])) {
						$color_code_map[(int)$vv['option_value_id']] = $vv['color_code'];
					}
				}
			}

			foreach ($product_data['configurable_options'] as $axis) {
				$oid = (int)$axis['option_id'];
				if (!empty($best_variant[$oid])) {
					$values = array();
					foreach ($best_variant[$oid] as $ovid => $bv) {
						$val = array(
							'option_value_id' => $ovid,
							'name'            => $bv['name'],
							'variant_id'      => $bv['variant_id'],
							'image'           => $bv['image'],
						);
						if (isset($color_code_map[$ovid])) {
							$val['color_code'] = $color_code_map[$ovid];
						}
						$values[] = $val;
					}
					$swatches[$oid] = array(
						'option_id' => $oid,
						'name'      => $axis['name'],
						'type'      => $axis['type'] ?? 'select',
						'values'    => $values,
					);
				}
			}
		}
		$product_data['variant_swatches'] = $swatches;

		return $product_data;
	}

	/**
	 * Bulk product hydration for listings (N+1 killer).
	 * Returns [product_id => product data] with the same shape as getProduct().
	 *
	 * @param array $product_ids
	 * @param array $opts  'use_cache' => bool — write per-product cache entries when product cache is enabled
	 * @return array
	 */
	public function getProductsByIds(array $product_ids, array $opts = array()) {
		if (empty($product_ids)) {
			return array();
		}

		$this->autoRenewProductEntities();

		$ids = array_values(array_unique(array_map('intval', $product_ids)));
		$ids = array_filter($ids, function ($id) {
			return $id > 0;
		});

		if (empty($ids)) {
			return array();
		}

		$cache_enabled = (int)$this->config->get('config_product_cache_status');
		$use_cache = $cache_enabled && !empty($opts['use_cache']);
		$language_id = (int)$this->config->get('config_language_id');
		$store_id = (int)$this->config->get('config_store_id');
		$customer_group_id = (int)$this->config->get('config_customer_group_id');

		$in = implode(',', $ids);

		$query = $this->db->query("SELECT DISTINCT *, p.use_advanced_description, p.advanced_description, pd.advanced_content, pd.name AS name, p.image, m.name AS manufacturer, (SELECT price FROM " . DB_PREFIX . "product_discount pd2 WHERE pd2.product_id = p.product_id AND pd2.customer_group_id = '" . $customer_group_id . "' AND pd2.quantity = '1' AND ((pd2.date_start = '0000-00-00' OR pd2.date_start < NOW()) AND (pd2.date_end = '0000-00-00' OR pd2.date_end > NOW())) ORDER BY pd2.priority ASC, pd2.price ASC, pd2.product_discount_id ASC LIMIT 1) AS discount, (SELECT price FROM " . DB_PREFIX . "product_special ps WHERE ps.product_id = p.product_id AND ps.customer_group_id = '" . $customer_group_id . "' AND ((ps.date_start = '0000-00-00' OR ps.date_start < NOW()) AND (ps.date_end = '0000-00-00' OR ps.date_end > NOW())) ORDER BY ps.priority ASC, ps.price ASC, ps.product_special_id ASC LIMIT 1) AS special, (SELECT ps2.date_end FROM " . DB_PREFIX . "product_special ps2 WHERE ps2.product_id = p.product_id AND ps2.customer_group_id = '" . $customer_group_id . "' AND ((ps2.date_start = '0000-00-00' OR ps2.date_start < NOW()) AND (ps2.date_end = '0000-00-00' OR ps2.date_end > NOW())) ORDER BY ps2.priority ASC, ps2.price ASC, ps2.product_special_id ASC LIMIT 1) AS special_date_end, (SELECT price FROM " . DB_PREFIX . "dockercart_product_customer_group_price dcgp WHERE dcgp.product_id = p.product_id AND dcgp.customer_group_id = '" . $customer_group_id . "') AS customer_group_price, (SELECT points FROM " . DB_PREFIX . "product_reward pr WHERE pr.product_id = p.product_id AND pr.customer_group_id = '" . $customer_group_id . "') AS reward, p.preorder, (SELECT wcd.unit FROM " . DB_PREFIX . "weight_class_description wcd WHERE p.weight_class_id = wcd.weight_class_id AND wcd.language_id = '" . $language_id . "') AS weight_class, (SELECT lcd.unit FROM " . DB_PREFIX . "length_class_description lcd WHERE p.length_class_id = lcd.length_class_id AND lcd.language_id = '" . $language_id . "') AS length_class, (SELECT AVG(rating) AS total FROM " . DB_PREFIX . "review r1 WHERE r1.product_id = p.product_id AND r1.status = '1' AND r1.parent_id IS NULL AND r1.rating > 0 GROUP BY r1.product_id) AS rating, (SELECT COUNT(*) AS total FROM " . DB_PREFIX . "review r2 WHERE r2.product_id = p.product_id AND r2.status = '1' AND r2.parent_id IS NULL GROUP BY r2.product_id) AS reviews, (SELECT 1 FROM " . DB_PREFIX . "product_gift pg WHERE pg.product_id = p.product_id AND (pg.date_start = '0000-00-00' OR pg.date_start <= NOW()) AND (pg.date_end = '0000-00-00' OR pg.date_end >= NOW()) LIMIT 1) AS has_gift, p.sort_order FROM " . DB_PREFIX . "product p LEFT JOIN " . DB_PREFIX . "product_description pd ON (p.product_id = pd.product_id) LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id) LEFT JOIN " . DB_PREFIX . "manufacturer m ON (p.manufacturer_id = m.manufacturer_id) WHERE p.product_id IN (" . $in . ") AND pd.language_id = '" . $language_id . "' AND p.status = '1' AND p.date_available <= NOW() AND p2s.store_id = '" . $store_id . "' GROUP BY p.product_id");

		$product_data = array();

		// DockerCart: единый bulk-расчёт цены для всех товаров списка
		// (один вызов калькулятора вместо N одиночных — без N+1).
		$bulk_lines = array();
		$preloaded_products = array(
			'product_rows' => array(),
			'rewards'      => array(
				'customer_group_id' => $customer_group_id,
				'points'            => array(),
			),
		);

		foreach ($query->rows as $row) {
			$pid = (int)$row['product_id'];
			$preloaded_products['product_rows'][$pid] = $row;
			$preloaded_products['rewards']['points'][$pid] = (int)($row['reward'] ?? 0);
			$bulk_lines[] = array(
				'product_id' => $pid,
				'variant_id' => 0,
				'quantity'   => 1
			);
		}

		$bulk_pricing = array();

		if (!empty($bulk_lines)) {
			$calculator = new ProductPricingCalculator($this->registry);
			$bulk_result = $calculator->calculateForLines($bulk_lines, $preloaded_products);
			$bulk_pricing = $bulk_result['pricing'];
		}

		// One bulk read for every badge on the page (no N+1).
		$holiday_badges = $this->holidayBadges(array_column($query->rows, 'product_id'));

		foreach ($query->rows as $row) {
			$pricing = isset($bulk_pricing[(int)$row['product_id'] . ':0']) ? $bulk_pricing[(int)$row['product_id'] . ':0'] : null;
			$product_data[(int)$row['product_id']] = $this->normalizeProductRow($row, $pricing, $holiday_badges[(int)$row['product_id']] ?? null, true);
		}

		if (empty($product_data)) {
			return $product_data;
		}

		// Attach the aggregate from the rating cache in one bulk query so listing
		// cards show exactly the same value as the product page (top-level reviews
		// only; replies carry rating = 0) and render the on-hover breakdown. Do
		// this before the per-product cache write below so cached entities agree.
		$ids_for_ratings = array_keys($product_data);

		if ($ids_for_ratings) {
			$rating_query = $this->db->query("SELECT product_id, rating, review_count, distribution FROM " . DB_PREFIX . "product_rating WHERE product_id IN (" . implode(',', $ids_for_ratings) . ") AND review_count > 0");

			foreach ($rating_query->rows as $rating_row) {
				$pid = (int)$rating_row['product_id'];

				if (!isset($product_data[$pid])) {
					continue;
				}

				$rating = (float)$rating_row['rating'];
				$distribution = json_decode((string)$rating_row['distribution'], true);

				$product_data[$pid]['rating'] = $rating;
				$product_data[$pid]['rating_value'] = ReviewRating::format($rating);
				$product_data[$pid]['reviews'] = (int)$rating_row['review_count'];
				$product_data[$pid]['rating_distribution'] = is_array($distribution) ? $distribution : array();
			}
		}

		// Configurable hydration in bulk (axes, variants, defaults, stock, swatches)
		$pc = new ProductConfigurable($this->registry);
		$configurable_data = $pc->getConfigurableDataByProductIds(array_keys($product_data));

		if (!empty($configurable_data['configurable'])) {
			$default_variants = $pc->getDefaultVariantsByProductIds(array_keys($configurable_data['configurable']));
			$stocks = $pc->getAggregatedStocksByProductIds(array_keys($configurable_data['configurable']));
			$pricing = $pc->getVariantPricingByProductIds(array_keys($configurable_data['configurable']), $customer_group_id);

			$cg_price_map = isset($pricing['cg_prices']) ? $pricing['cg_prices'] : array();
			$specials_map = isset($pricing['specials']) ? $pricing['specials'] : array();

			// Default-variant prices for the whole batch in ONE pass. The loop
			// below used to call calculate() per configurable product (~8
			// queries each) although the batch can be priced like a cart line
			// list — same ProductPricingCalculator formula, same bulk maps.
			$default_variant_pricing = array();
			$default_pricing_lines = array();

			foreach ($default_variants as $default_pid => $default_row) {
				if (empty($default_row) || !isset($default_row['price']) || $default_row['price'] === '' || (float)$default_row['price'] <= 0) {
					continue;
				}

				$default_pricing_lines[(int)$default_pid] = array(
					'product_id' => (int)$default_pid,
					'variant_id' => (int)$default_row['variant_id'],
					'quantity'   => 1,
				);
			}

			if ($default_pricing_lines) {
				$variant_rows_by_id = array();

				foreach ($configurable_data['variants'] as $variant_rows) {
					foreach ($variant_rows as $variant_row) {
						$vid = (int)($variant_row['variant_id'] ?? 0);

						if ($vid > 0 && !empty($variant_row['status'])) {
							$variant_rows_by_id[$vid] = $variant_row;
						}
					}
				}

				$default_preloaded = $preloaded_products;
				$default_preloaded['variant_rows'] = $variant_rows_by_id;

				$default_calculator = new ProductPricingCalculator($this->registry);
				$default_variant_pricing = $default_calculator->calculateLines(array_values($default_pricing_lines), $default_preloaded);
			}

			foreach ($configurable_data['configurable'] as $pid => $config_row) {
				if (!isset($product_data[$pid])) {
					continue;
				}

				$data = $product_data[$pid];
				$data['is_configurable'] = true;
				$data['configurable_options'] = isset($configurable_data['options'][$pid]) ? $configurable_data['options'][$pid] : array();
				$data['variants'] = isset($configurable_data['variants'][$pid]) ? $configurable_data['variants'][$pid] : array();

				// Default variant overrides (same rules as hydrateConfigurable)
				$default_variant = isset($default_variants[$pid]) ? $default_variants[$pid] : array();

				if (!empty($default_variant)) {
					$data['default_variant'] = $default_variant;
					$data['default_variant_id'] = $default_variant['variant_id'];

					$data['default_option_value_ids'] = array();
					if (!empty($default_variant['values'])) {
						foreach ($default_variant['values'] as $dv) {
							$data['default_option_value_ids'][] = (int)$dv['option_value_id'];
						}
					}

					// Default variant price/special via the shared
					// ProductPricingCalculator (same formula as the cart and
					// admin) — replaces the inline group-%/special re-derivation.
					$default_pricing = isset($default_variant_pricing[(int)$pid . ':' . (int)$default_variant['variant_id']])
						? $default_variant_pricing[(int)$pid . ':' . (int)$default_variant['variant_id']]
						: null;

					if ($default_pricing !== null) {
						$data['base_price'] = $data['price'];

						$currency_id = isset($data['currency_id']) ? (int)$data['currency_id'] : 0;

						if ($default_pricing['special'] !== null) {
							$data['price'] = (float)$this->currency->convertProductPrice($default_pricing['base_price'], $currency_id);
							$data['special'] = $this->currency->convertProductPrice($default_pricing['special'], $currency_id);
						} else {
							$data['price'] = (float)$this->currency->convertProductPrice($default_pricing['price'], $currency_id);
							$data['special'] = null;
						}

						if (!empty($default_pricing['special_date_end'])) {
							$data['special_date_end'] = (int)$default_pricing['special_date_end'];
						}
					}
					if (isset($default_variant['quantity'])) {
						$data['quantity'] = (float)$default_variant['quantity'];
					}
					if (isset($default_variant['subtract'])) {
						$data['subtract'] = (int)$default_variant['subtract'];
					}
					if (!empty($default_variant['model'])) {
						$data['model'] = $default_variant['model'];
					} elseif (!empty($default_variant['sku'])) {
						$data['model'] = $default_variant['sku'];
					}
					if (!empty($default_variant['upc'])) {
						$data['upc'] = $default_variant['upc'];
					}
					if (!empty($default_variant['ean'])) {
						$data['ean'] = $default_variant['ean'];
					}
					if (!empty($default_variant['mpn'])) {
						$data['mpn'] = $default_variant['mpn'];
					}
					if (!empty($default_variant['image'])) {
						$data['image'] = $default_variant['image'];
					}
					if (isset($default_variant['weight']) && (float)$default_variant['weight'] > 0) {
						$data['weight'] = (float)$default_variant['weight'];
					}
					if (isset($default_variant['weight_class_id']) && (int)$default_variant['weight_class_id'] > 0) {
						$data['weight_class_id'] = (int)$default_variant['weight_class_id'];
					}
				}

				$stock = isset($stocks[$pid]) ? $stocks[$pid] : array('variants_in_stock' => 0, 'total_variants' => 0);
				$data['variants_in_stock'] = $stock['variants_in_stock'];
				$data['total_variants'] = $stock['total_variants'];

				// variant_specials: full map (all groups) — same as getVariantsSpecials()
				$data['variant_specials'] = array();

				foreach ($specials_map as $vid => $rows) {
					foreach ($rows as $vs) {
						$data['variant_specials'][$vid][] = array(
							'variant_special_id' => (int)$vs['variant_special_id'],
							'customer_group_id'  => (int)$vs['customer_group_id'],
							'priority'           => (int)$vs['priority'],
							'price'              => $vs['price'],
							'date_start'         => $vs['date_start'],
							'date_end'           => $vs['date_end'],
							'auto_renew'         => (int)$vs['auto_renew'],
						);
					}
				}

				$data = $this->buildBulkSwatches($data);

				// Per-product cache entry (same shape as getProduct() cache)
				if ($use_cache) {
					$version_query = $this->db->query("SELECT date_modified FROM " . DB_PREFIX . "product WHERE product_id = '" . (int)$pid . "'");
					$cache_stamp = 0;

					if ($version_query->num_rows && !empty($version_query->row['date_modified'])) {
						$cache_stamp = (int)strtotime($version_query->row['date_modified']);
					}

					$cache_key = 'product.get.v7.' . (int)$pid . '.' . $language_id . '.' . $store_id . '.' . $customer_group_id . '.' . $cache_stamp;

					$this->cache->set($cache_key, array(
						'expires_at' => time() + 3600,
						'data'       => $data
					));
				}

				// The search module (Manticore) attaches `matched_variant_*` to
				// override the default variant with the one that matched the
				// query. Without this, the cached configurable product resets
				// to its default variant on every render.
				if (isset($this->request->get['search']) && !empty($this->request->get['search'])) {
					$this->load->model('extension/module/dockercart_search');

					$matched = $this->model_extension_module_dockercart_search->resolveVariantsForProducts(
						array((int)$pid),
						\Dockercart\Request\Query::decode($this->request->get['search'])
					);

					if (!empty($matched[$pid]['variant_id'])) {
						$data['matched_variant_id'] = (int)$matched[$pid]['variant_id'];
						$data['matched_variant_model'] = !empty($matched[$pid]['model']) ? $matched[$pid]['model'] : '';

						// Point the card at the matched variant instead of the
						// default one (image/price/model follow the variant).
						$matched_variant = array();

						foreach (array($data['variants'] ?? array()) as $variants) {
							foreach ($variants as $variant) {
								if ((int)$variant['variant_id'] === (int)$matched[$pid]['variant_id']) {
									$matched_variant = $variant;
									break 2;
								}
							}
						}

						if (!empty($matched_variant)) {
							if (!empty($matched_variant['image'])) {
								$data['image'] = $matched_variant['image'];
							}
							if (isset($matched_variant['quantity'])) {
								$data['quantity'] = (float)$matched_variant['quantity'];
							}
							if (!empty($matched_variant['model'])) {
								$data['model'] = $matched_variant['model'];
							} elseif (!empty($matched_variant['sku'])) {
								$data['model'] = $matched_variant['sku'];
							}
							$data['default_variant_id'] = (int)$matched_variant['variant_id'];

							// Price/special of the matched variant via the shared
							// calculator (same formula as the cart and product page).
							$calculator = new ProductPricingCalculator($this->registry);
							$matched_pricing = $calculator->calculate((int)$pid, (int)$matched_variant['variant_id'], 1);
							$currency_id = isset($data['currency_id']) ? (int)$data['currency_id'] : 0;

							if ($matched_pricing['special'] !== null) {
								$data['price'] = (float)$this->currency->convertProductPrice($matched_pricing['base_price'], $currency_id);
								$data['special'] = $this->currency->convertProductPrice($matched_pricing['special'], $currency_id);
							} else {
								if (!empty($matched_pricing['price'])) {
									$data['price'] = (float)$this->currency->convertProductPrice($matched_pricing['price'], $currency_id);
								}
								$data['special'] = null;
							}
						}
					}
				}

				$product_data[$pid] = $data;
			}
		}

		return $product_data;
	}

	private function buildBulkSwatches(array $product_data) {
		$swatches = array();

		if (!empty($product_data['variants'])) {
			$default_map = array();
			if (!empty($product_data['default_variant']['values'])) {
				foreach ($product_data['default_variant']['values'] as $dv) {
					$default_map[(int)$dv['option_id']] = (int)$dv['option_value_id'];
				}
			}

			$best_variant = array();
			foreach ($product_data['variants'] as $v) {
				if (!$v['status']) continue;
				if (empty($v['values'])) continue;

				$match = 0;
				foreach ($v['values'] as $vv) {
					$oid = (int)$vv['option_id'];
					if (isset($default_map[$oid]) && (int)$vv['option_value_id'] === $default_map[$oid]) {
						$match++;
					}
				}

				foreach ($v['values'] as $vv) {
					$oid = (int)$vv['option_id'];
					$ovid = (int)$vv['option_value_id'];
					if (!isset($best_variant[$oid][$ovid]) || $match > $best_variant[$oid][$ovid]['match']) {
						$best_variant[$oid][$ovid] = array(
							'variant_id' => (int)$v['variant_id'],
							'name'       => $vv['name'],
							'image'      => $v['image'] ?? '',
							'match'      => $match,
						);
					}
				}
			}

			$color_code_map = array();
			foreach ($product_data['configurable_options'] as $axis) {
				foreach ($axis['values'] as $vv) {
					if (!empty($vv['color_code'])) {
						$color_code_map[(int)$vv['option_value_id']] = $vv['color_code'];
					}
				}
			}

			foreach ($product_data['configurable_options'] as $axis) {
				$oid = (int)$axis['option_id'];
				if (!empty($best_variant[$oid])) {
					$values = array();
					foreach ($best_variant[$oid] as $ovid => $bv) {
						$val = array(
							'option_value_id' => $ovid,
							'name'            => $bv['name'],
							'variant_id'      => $bv['variant_id'],
							'image'           => $bv['image'],
						);
						if (isset($color_code_map[$ovid])) {
							$val['color_code'] = $color_code_map[$ovid];
						}
						$values[] = $val;
					}
					$swatches[$oid] = array(
						'option_id' => $oid,
						'name'      => $axis['name'],
						'type'      => $axis['type'] ?? 'select',
						'values'    => $values,
					);
				}
			}
		}
		$product_data['variant_swatches'] = $swatches;

		return $product_data;
	}

	public function getProducts($data = array()) {
		$sql = "SELECT p.product_id, (SELECT AVG(rating) AS total FROM " . DB_PREFIX . "review r1 WHERE r1.product_id = p.product_id AND r1.status = '1' AND r1.parent_id IS NULL AND r1.rating > 0 GROUP BY r1.product_id) AS rating, (SELECT price FROM " . DB_PREFIX . "product_discount pd2 WHERE pd2.product_id = p.product_id AND pd2.customer_group_id = '" . (int)$this->config->get('config_customer_group_id') . "' AND pd2.quantity = '1' AND ((pd2.date_start = '0000-00-00' OR pd2.date_start < NOW()) AND (pd2.date_end = '0000-00-00' OR pd2.date_end > NOW())) ORDER BY pd2.priority ASC, pd2.price ASC LIMIT 1) AS discount, (SELECT price FROM " . DB_PREFIX . "product_special ps WHERE ps.product_id = p.product_id AND ps.customer_group_id = '" . (int)$this->config->get('config_customer_group_id') . "' AND ((ps.date_start = '0000-00-00' OR ps.date_start < NOW()) AND (ps.date_end = '0000-00-00' OR ps.date_end > NOW())) ORDER BY ps.priority ASC, ps.price ASC LIMIT 1) AS special";

		if (!empty($data['filter_category_id'])) {
			if (!empty($data['filter_sub_category'])) {
				$sql .= " FROM " . DB_PREFIX . "category_path cp LEFT JOIN " . DB_PREFIX . "product_to_category p2c ON (cp.category_id = p2c.category_id)";
			} else {
				$sql .= " FROM " . DB_PREFIX . "product_to_category p2c";
			}

			$sql .= " LEFT JOIN " . DB_PREFIX . "product p ON (p2c.product_id = p.product_id)";
		} else {
			$sql .= " FROM " . DB_PREFIX . "product p";
		}

		$sql .= " LEFT JOIN " . DB_PREFIX . "product_description pd ON (p.product_id = pd.product_id) LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id) WHERE pd.language_id = '" . (int)$this->config->get('config_language_id') . "' AND p.status = '1' AND p.date_available <= NOW() AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "'";

		if (!empty($data['filter_category_id'])) {
			if (!empty($data['filter_sub_category'])) {
				$sql .= " AND cp.path_id = '" . (int)$data['filter_category_id'] . "'";
			} else {
				$sql .= " AND p2c.category_id = '" . (int)$data['filter_category_id'] . "'";
			}
		}

		if (!empty($data['filter_name']) || !empty($data['filter_tag'])) {
			$sql .= " AND (";

			if (!empty($data['filter_name'])) {
				$implode = array();

				$words = explode(' ', trim(preg_replace('/\s+/', ' ', $data['filter_name'])));

				foreach ($words as $word) {
					// Skip pure punctuation tokens ("—", "/", "-") — they carry no searchable text.
					if (!preg_match('/[\p{L}\p{N}]/u', (string)$word)) {
						continue;
					}

					// Match the word against the product name OR against any active variant's
					// option-value names (e.g. "White", "128 GB") so searching by
					// "name — White / 128 GB" finds configurable products even without Manticore.
					$implode[] = "(pd.name LIKE '%" . $this->db->escape($word) . "%'
						OR EXISTS (
							SELECT 1
							FROM " . DB_PREFIX . "product_variant pv
							INNER JOIN " . DB_PREFIX . "product_variant_value pvv ON (pvv.variant_id = pv.variant_id)
							INNER JOIN " . DB_PREFIX . "option_value_description ovd
								ON (ovd.option_value_id = pvv.option_value_id
									AND ovd.language_id = '" . (int)$this->config->get('config_language_id') . "')
							WHERE pv.product_id = p.product_id
							AND pv.status = '1'
							AND ovd.name LIKE '%" . $this->db->escape($word) . "%'
						))";
				}

				// All words were pure punctuation ("—", "/") — the name branch is empty;
				// use a false condition so the surrounding OR branches stay valid SQL.
				if (!$implode) {
					$implode[] = '1=0';
				}

				if ($implode) {
					$sql .= " " . implode(" AND ", $implode) . "";
				}

				if (!empty($data['filter_description'])) {
					$sql .= " OR pd.description LIKE '%" . $this->db->escape($data['filter_name']) . "%'";
				}
			}

			if (!empty($data['filter_name']) && !empty($data['filter_tag'])) {
				$sql .= " OR ";
			}

			if (!empty($data['filter_tag'])) {
				$tag_query = trim(html_entity_decode($data['filter_tag'], ENT_QUOTES, 'UTF-8'));

				if ($tag_query !== '') {
					$tag_phrase = "pd.tag LIKE '%" . $this->db->escape($tag_query) . "%'";

					$tag_tokens = preg_split('/[\s\p{P}\p{S}]+/u', $tag_query, -1, PREG_SPLIT_NO_EMPTY);
					$token_conditions = array();

					foreach ($tag_tokens as $token) {
						if (utf8_strlen($token) > 1 || is_numeric($token)) {
							$token_conditions[] = "pd.tag LIKE '%" . $this->db->escape($token) . "%'";
						}
					}

					if ($token_conditions) {
						$sql .= " (" . $tag_phrase . " OR (" . implode(" AND ", $token_conditions) . "))";
					} else {
						$sql .= " " . $tag_phrase;
					}
				}
			}

			if (!empty($data['filter_name'])) {
				$sql .= " OR LCASE(p.model) = '" . $this->db->escape(utf8_strtolower($data['filter_name'])) . "'";
				$sql .= " OR LCASE(p.sku) = '" . $this->db->escape(utf8_strtolower($data['filter_name'])) . "'";
				$sql .= " OR LCASE(p.upc) = '" . $this->db->escape(utf8_strtolower($data['filter_name'])) . "'";
				$sql .= " OR LCASE(p.ean) = '" . $this->db->escape(utf8_strtolower($data['filter_name'])) . "'";
				$sql .= " OR LCASE(p.jan) = '" . $this->db->escape(utf8_strtolower($data['filter_name'])) . "'";
				$sql .= " OR LCASE(p.isbn) = '" . $this->db->escape(utf8_strtolower($data['filter_name'])) . "'";
				$sql .= " OR LCASE(p.mpn) = '" . $this->db->escape(utf8_strtolower($data['filter_name'])) . "'";
			}

			$sql .= ")";
		}

		if (!empty($data['filter_manufacturer_id'])) {
			$sql .= " AND p.manufacturer_id = '" . (int)$data['filter_manufacturer_id'] . "'";
		}

		$sql .= " GROUP BY p.product_id";

		$sort_data = array(
			'pd.name',
			'p.model',
			'p.quantity',
			'p.price',
			'rating',
			'p.sort_order',
			'p.date_added'
		);

		if (isset($data['sort']) && in_array($data['sort'], $sort_data)) {
			if ($data['sort'] == 'pd.name' || $data['sort'] == 'p.model') {
				$sql .= " ORDER BY (p.quantity <= 0 AND p.preorder = '0') ASC, LCASE(" . $data['sort'] . ")";
			} elseif ($data['sort'] == 'p.price') {
				$sql .= " ORDER BY (p.quantity <= 0 AND p.preorder = '0') ASC, (CASE WHEN special IS NOT NULL THEN special WHEN discount IS NOT NULL THEN discount ELSE p.price END)";
			} else {
				$sql .= " ORDER BY (p.quantity <= 0 AND p.preorder = '0') ASC, " . $data['sort'];
			}
		} else {
			$sql .= " ORDER BY (p.quantity <= 0 AND p.preorder = '0') ASC, p.sort_order";
		}

		if (isset($data['order']) && ($data['order'] == 'DESC')) {
			$sql .= " DESC, LCASE(pd.name) DESC";
		} else {
			$sql .= " ASC, LCASE(pd.name) ASC";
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

		$product_data = array();

		$query = $this->db->query($sql);

		$ids = array();

		foreach ($query->rows as $result) {
			$ids[] = $result['product_id'];
		}

		if ($ids) {
			$product_data = $this->getProductsByIds($ids, array('use_cache' => true));
		}

		// Товары не в наличии — в конец списка (точное правило: preorder
		// и живые варианты конфигурируемых считаются в наличии).
		return ProductStockSorter::sort($product_data);
	}

	public function getProductSpecials($data = array()) {
		$sql = "SELECT DISTINCT ps.product_id, (SELECT AVG(rating) FROM " . DB_PREFIX . "review r1 WHERE r1.product_id = ps.product_id AND r1.status = '1' AND r1.parent_id IS NULL AND r1.rating > 0 GROUP BY r1.product_id) AS rating FROM " . DB_PREFIX . "product_special ps LEFT JOIN " . DB_PREFIX . "product p ON (ps.product_id = p.product_id) LEFT JOIN " . DB_PREFIX . "product_description pd ON (p.product_id = pd.product_id) LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id) WHERE p.status = '1' AND p.date_available <= NOW() AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "' AND ps.customer_group_id = '" . (int)$this->config->get('config_customer_group_id') . "' AND ((ps.date_start = '0000-00-00' OR ps.date_start < NOW()) AND (ps.date_end = '0000-00-00' OR ps.date_end > NOW())) GROUP BY ps.product_id";

		$sort_data = array(
			'pd.name',
			'p.model',
			'ps.price',
			'rating',
			'p.sort_order'
		);

		if (isset($data['sort']) && in_array($data['sort'], $sort_data)) {
			if ($data['sort'] == 'pd.name' || $data['sort'] == 'p.model') {
				$sql .= " ORDER BY (p.quantity <= 0 AND p.preorder = '0') ASC, LCASE(" . $data['sort'] . ")";
			} else {
				$sql .= " ORDER BY (p.quantity <= 0 AND p.preorder = '0') ASC, " . $data['sort'];
			}
		} else {
			$sql .= " ORDER BY (p.quantity <= 0 AND p.preorder = '0') ASC, p.sort_order";
		}

		if (isset($data['order']) && ($data['order'] == 'DESC')) {
			$sql .= " DESC, LCASE(pd.name) DESC";
		} else {
			$sql .= " ASC, LCASE(pd.name) ASC";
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

		$product_data = array();

		$query = $this->db->query($sql);

		$ids = array();

		foreach ($query->rows as $result) {
			$ids[] = $result['product_id'];
		}

		if ($ids) {
			$product_data = $this->getProductsByIds($ids, array('use_cache' => true));
		}

		return ProductStockSorter::sort($product_data);
	}

	public function getLatestProducts($limit) {
		$product_data = $this->cache->get('product.latest.' . (int)$this->config->get('config_language_id') . '.' . (int)$this->config->get('config_store_id') . '.' . $this->config->get('config_customer_group_id') . '.' . (int)$limit);

		if (!$product_data) {
			$product_data = array();
			$query = $this->db->query("SELECT p.product_id FROM " . DB_PREFIX . "product p LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id) WHERE p.status = '1' AND p.date_available <= NOW() AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "' ORDER BY (p.quantity <= 0 AND p.preorder = '0') ASC, p.date_added DESC LIMIT " . (int)$limit);

			$ids = array();

			foreach ($query->rows as $result) {
				$ids[] = $result['product_id'];
			}

			if ($ids) {
				$product_data = $this->getProductsByIds($ids, array('use_cache' => true));
			}

			$this->cache->set('product.latest.' . (int)$this->config->get('config_language_id') . '.' . (int)$this->config->get('config_store_id') . '.' . $this->config->get('config_customer_group_id') . '.' . (int)$limit, $product_data);
		}

		return ProductStockSorter::sort($product_data);
	}

	public function getPopularProducts($limit) {
		$product_data = $this->cache->get('product.popular.' . (int)$this->config->get('config_language_id') . '.' . (int)$this->config->get('config_store_id') . '.' . $this->config->get('config_customer_group_id') . '.' . (int)$limit);

		if (!$product_data) {
			$product_data = array();
			$query = $this->db->query("SELECT p.product_id FROM " . DB_PREFIX . "product p LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id) WHERE p.status = '1' AND p.date_available <= NOW() AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "' ORDER BY (p.quantity <= 0 AND p.preorder = '0') ASC, p.viewed DESC, p.date_added DESC LIMIT " . (int)$limit);

			$ids = array();

			foreach ($query->rows as $result) {
				$ids[] = $result['product_id'];
			}

			if ($ids) {
				$product_data = $this->getProductsByIds($ids, array('use_cache' => true));
			}

			$this->cache->set('product.popular.' . (int)$this->config->get('config_language_id') . '.' . (int)$this->config->get('config_store_id') . '.' . $this->config->get('config_customer_group_id') . '.' . (int)$limit, $product_data);
		}

		return ProductStockSorter::sort($product_data);
	}

	public function getBestSellerProducts($limit) {
		$product_data = $this->cache->get('product.bestseller.' . (int)$this->config->get('config_language_id') . '.' . (int)$this->config->get('config_store_id') . '.' . $this->config->get('config_customer_group_id') . '.' . (int)$limit);

		if (!$product_data) {
			$product_data = array();

			$query = $this->db->query("SELECT op.product_id, SUM(op.quantity) AS total FROM " . DB_PREFIX . "order_product op LEFT JOIN `" . DB_PREFIX . "order` o ON (op.order_id = o.order_id) LEFT JOIN `" . DB_PREFIX . "product` p ON (op.product_id = p.product_id) LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id) WHERE o.order_status_id > '0' AND p.status = '1' AND p.date_available <= NOW() AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "' GROUP BY op.product_id ORDER BY (p.quantity <= 0 AND p.preorder = '0') ASC, total DESC LIMIT " . (int)$limit);

			$ids = array();

			foreach ($query->rows as $result) {
				$ids[] = $result['product_id'];
			}

			if ($ids) {
				$product_data = $this->getProductsByIds($ids, array('use_cache' => true));
			}

			$this->cache->set('product.bestseller.' . (int)$this->config->get('config_language_id') . '.' . (int)$this->config->get('config_store_id') . '.' . $this->config->get('config_customer_group_id') . '.' . (int)$limit, $product_data);
		}

		return ProductStockSorter::sort($product_data);
	}

	public function getProductAttributes($product_id) {
		$product_attribute_group_data = array();

		$product_attribute_group_query = $this->db->query("SELECT ag.attribute_group_id, agd.name FROM " . DB_PREFIX . "product_attribute pa LEFT JOIN " . DB_PREFIX . "attribute a ON (pa.attribute_id = a.attribute_id) LEFT JOIN " . DB_PREFIX . "attribute_group ag ON (a.attribute_group_id = ag.attribute_group_id) LEFT JOIN " . DB_PREFIX . "attribute_group_description agd ON (ag.attribute_group_id = agd.attribute_group_id) WHERE pa.product_id = '" . (int)$product_id . "' AND agd.language_id = '" . (int)$this->config->get('config_language_id') . "' AND ag.status = '1' GROUP BY ag.attribute_group_id ORDER BY ag.sort_order, agd.name");

		$group_ids = array();

		foreach ($product_attribute_group_query->rows as $product_attribute_group) {
			$group_ids[] = (int)$product_attribute_group['attribute_group_id'];
		}

		if (empty($group_ids)) {
			return $product_attribute_group_data;
		}

		$product_attribute_query = $this->db->query("SELECT a.attribute_id, a.attribute_group_id, ad.name, pa.text FROM " . DB_PREFIX . "product_attribute pa LEFT JOIN " . DB_PREFIX . "attribute a ON (pa.attribute_id = a.attribute_id) LEFT JOIN " . DB_PREFIX . "attribute_description ad ON (a.attribute_id = ad.attribute_id) WHERE pa.product_id = '" . (int)$product_id . "' AND a.attribute_group_id IN (" . implode(',', $group_ids) . ") AND ad.language_id = '" . (int)$this->config->get('config_language_id') . "' AND pa.language_id = '" . (int)$this->config->get('config_language_id') . "' AND a.status = '1' ORDER BY a.sort_order, ad.name");

		$attributes_by_group = array();

		foreach ($product_attribute_query->rows as $product_attribute) {
			$attributes_by_group[(int)$product_attribute['attribute_group_id']][] = array(
				'attribute_id' => $product_attribute['attribute_id'],
				'name'         => $this->decodeAttributeValue($product_attribute['name']),
				'text'         => $this->decodeAttributeValue($product_attribute['text'])
			);
		}

		foreach ($product_attribute_group_query->rows as $product_attribute_group) {
			$gid = (int)$product_attribute_group['attribute_group_id'];
			$product_attribute_group_data[] = array(
				'attribute_group_id' => $gid,
				'name'               => $this->decodeAttributeValue($product_attribute_group['name']),
				'attribute'          => isset($attributes_by_group[$gid]) ? $attributes_by_group[$gid] : array()
			);
		}

		return $product_attribute_group_data;
	}

	/**
	 * Decode (possibly multiply-encoded) HTML entities stored in attribute
	 * names/texts (e.g. 6.1&quot; saved as 6.1&amp;quot;). Loops until stable
	 * so legacy rows with 2-6 levels of encoding all render as 6.1".
	 * Twig auto-escapes on output, so returning raw text is correct.
	 */
	private function decodeAttributeValue($value) {
		if (!is_string($value) || $value === '' || strpos($value, '&') === false) {
			return $value;
		}

		$decoded = $value;

		for ($i = 0; $i < 10; $i++) {
			$next = html_entity_decode($decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');

			if ($next === $decoded) {
				break;
			}

			$decoded = $next;
		}

		return $decoded;
	}

	/**
	 * Bulk attributes for many products (compare page).
	 * Returns [product_id => [grouped attributes]].
	 */
	public function getProductAttributesByIds(array $product_ids) {
		$result = array();

		if (empty($product_ids)) {
			return $result;
		}

		$ids = array_values(array_unique(array_map('intval', $product_ids)));
		$in = implode(',', $ids);
		$language_id = (int)$this->config->get('config_language_id');

		$group_query = $this->db->query("SELECT pa.product_id, ag.attribute_group_id, agd.name FROM " . DB_PREFIX . "product_attribute pa LEFT JOIN " . DB_PREFIX . "attribute a ON (pa.attribute_id = a.attribute_id) LEFT JOIN " . DB_PREFIX . "attribute_group ag ON (a.attribute_group_id = ag.attribute_group_id) LEFT JOIN " . DB_PREFIX . "attribute_group_description agd ON (ag.attribute_group_id = agd.attribute_group_id) WHERE pa.product_id IN (" . $in . ") AND agd.language_id = '" . $language_id . "' AND ag.status = '1' GROUP BY pa.product_id, ag.attribute_group_id ORDER BY ag.sort_order, agd.name");

		$groups_by_product = array();
		$group_ids = array();

		foreach ($group_query->rows as $row) {
			$groups_by_product[(int)$row['product_id']][] = array(
				'attribute_group_id' => (int)$row['attribute_group_id'],
				'name'               => $this->decodeAttributeValue($row['name']),
			);
			$group_ids[(int)$row['attribute_group_id']] = true;
		}

		if (empty($group_ids)) {
			return $result;
		}

		$attribute_query = $this->db->query("SELECT pa.product_id, a.attribute_id, a.attribute_group_id, ad.name, pa.text FROM " . DB_PREFIX . "product_attribute pa LEFT JOIN " . DB_PREFIX . "attribute a ON (pa.attribute_id = a.attribute_id) LEFT JOIN " . DB_PREFIX . "attribute_description ad ON (a.attribute_id = ad.attribute_id) WHERE pa.product_id IN (" . $in . ") AND a.attribute_group_id IN (" . implode(',', array_keys($group_ids)) . ") AND ad.language_id = '" . $language_id . "' AND pa.language_id = '" . $language_id . "' AND a.status = '1' ORDER BY a.sort_order, ad.name");

		$attributes_by_product_group = array();

		foreach ($attribute_query->rows as $row) {
			$attributes_by_product_group[(int)$row['product_id']][(int)$row['attribute_group_id']][] = array(
				'attribute_id' => $row['attribute_id'],
				'name'         => $this->decodeAttributeValue($row['name']),
				'text'         => $this->decodeAttributeValue($row['text']),
			);
		}

		foreach ($groups_by_product as $pid => $groups) {
			$result[$pid] = array();

			foreach ($groups as $group) {
				$gid = $group['attribute_group_id'];
				$result[$pid][] = array(
					'attribute_group_id' => $gid,
					'name'               => $group['name'],
					'attribute'          => isset($attributes_by_product_group[$pid][$gid]) ? $attributes_by_product_group[$pid][$gid] : array()
				);
			}
		}

		return $result;
	}

	public function getProductOptions($product_id) {
		$product_option_data = array();

		$product_option_query = $this->db->query("SELECT * FROM " . DB_PREFIX . "product_option po LEFT JOIN `" . DB_PREFIX . "option` o ON (po.option_id = o.option_id) LEFT JOIN " . DB_PREFIX . "option_description od ON (o.option_id = od.option_id) WHERE po.product_id = '" . (int)$product_id . "' AND od.language_id = '" . (int)$this->config->get('config_language_id') . "' AND o.status = '1' ORDER BY o.sort_order");

		$option_ids = array();

		foreach ($product_option_query->rows as $product_option) {
			$option_ids[] = (int)$product_option['product_option_id'];
		}

		if (!empty($option_ids)) {
			$product_option_value_query = $this->db->query("SELECT pov.product_option_value_id, pov.product_option_id, pov.product_id, pov.option_id, pov.option_value_id, pov.price, pov.price_prefix, pov.points, pov.points_prefix, pov.weight, pov.weight_prefix, pov.is_hit, ov.color_code, ovd.name, cgp.price AS cg_price, cgp.price_prefix AS cg_price_prefix FROM " . DB_PREFIX . "product_option_value pov LEFT JOIN " . DB_PREFIX . "option_value ov ON (pov.option_value_id = ov.option_value_id) LEFT JOIN " . DB_PREFIX . "option_value_description ovd ON (ov.option_value_id = ovd.option_value_id) LEFT JOIN " . DB_PREFIX . "dockercart_product_option_value_customer_group_price cgp ON (cgp.product_option_value_id = pov.product_option_value_id AND cgp.customer_group_id = '" . (int)$this->config->get('config_customer_group_id') . "') WHERE pov.product_id = '" . (int)$product_id . "' AND pov.product_option_id IN (" . implode(',', $option_ids) . ") AND ovd.language_id = '" . (int)$this->config->get('config_language_id') . "' ORDER BY pov.sort_order ASC, pov.product_option_value_id ASC");

			$values_by_option = array();

			foreach ($product_option_value_query->rows as $product_option_value) {
				$price = $product_option_value['price'];
				$price_prefix = $product_option_value['price_prefix'];

				if ($product_option_value['cg_price'] !== null) {
					$price = $product_option_value['cg_price'];
					$price_prefix = $product_option_value['cg_price_prefix'];
				}

				$values_by_option[(int)$product_option_value['product_option_id']][] = array(
					'product_option_value_id' => $product_option_value['product_option_value_id'],
					'option_value_id'         => $product_option_value['option_value_id'],
					'name'                    => $product_option_value['name'],
					'color_code'              => $product_option_value['color_code'],
					'price'                   => $price,
					'price_prefix'            => $price_prefix,
					'weight'                  => $product_option_value['weight'],
					'weight_prefix'           => $product_option_value['weight_prefix'],
					'is_hit'                  => $product_option_value['is_hit']
				);
			}

			foreach ($product_option_query->rows as $product_option) {
				$product_option_data[] = array(
					'product_option_id'    => $product_option['product_option_id'],
					'product_option_value' => isset($values_by_option[(int)$product_option['product_option_id']]) ? $values_by_option[(int)$product_option['product_option_id']] : array(),
					'option_id'            => $product_option['option_id'],
					'name'                 => $product_option['name'],
					'type'                 => $product_option['type'],
					'value'                => $product_option['value'],
					'required'             => $product_option['required'],
					'show_option_price'    => $product_option['show_option_price']
				);
			}
		}

		$pc = new ProductConfigurable($this->registry);

		if ($pc->isConfigurable($product_id)) {
			$configurable_options = $pc->getConfigurableOptions($product_id);
			$configurable_option_ids = array();

			foreach ($configurable_options as $co) {
				$configurable_option_ids[] = (int)$co['option_id'];
			}

			foreach ($product_option_data as &$option) {
				if (in_array((int)$option['option_id'], $configurable_option_ids)) {
					$option['is_configurable_axis'] = true;
				}
			}
			unset($option);
		}

		return $product_option_data;
	}

	public function getProductDiscounts($product_id) {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "product_discount WHERE product_id = '" . (int)$product_id . "' AND customer_group_id = '" . (int)$this->config->get('config_customer_group_id') . "' AND quantity > 1 AND ((date_start = '0000-00-00' OR date_start < NOW()) AND (date_end = '0000-00-00' OR date_end > NOW())) ORDER BY quantity ASC, priority ASC, price ASC");

		return $query->rows;
	}

	public function getProductImages($product_id, $language_id = null) {
		if ($language_id !== null) {
			// Check if language-specific images exist for the given language
			$specific = $this->db->query("SELECT * FROM " . DB_PREFIX . "product_image WHERE product_id = '" . (int)$product_id . "' AND language_id = '" . (int)$language_id . "' ORDER BY sort_order ASC");
			if ($specific->num_rows > 0) {
				return $specific->rows;
			}

			// Fall back to global images
			$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "product_image WHERE product_id = '" . (int)$product_id . "' AND language_id IS NULL ORDER BY sort_order ASC");
			return $query->rows;
		}

		// No language specified: return all images (backward compatible)
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "product_image WHERE product_id = '" . (int)$product_id . "' ORDER BY sort_order ASC");
		return $query->rows;
	}

	public function getProductVideos($product_id, $language_id = null) {
		if ($language_id !== null) {
			$specific = $this->db->query("SELECT * FROM " . DB_PREFIX . "product_video WHERE product_id = '" . (int)$product_id . "' AND language_id = '" . (int)$language_id . "' ORDER BY sort_order ASC");
			if ($specific->num_rows > 0) {
				return $specific->rows;
			}

			$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "product_video WHERE product_id = '" . (int)$product_id . "' AND language_id IS NULL ORDER BY sort_order ASC");
			return $query->rows;
		}

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "product_video WHERE product_id = '" . (int)$product_id . "' ORDER BY sort_order ASC");
		return $query->rows;
	}

	public function getProductRelated($product_id) {
		$product_data = array();

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "product_related pr LEFT JOIN " . DB_PREFIX . "product p ON (pr.related_id = p.product_id) LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id) WHERE pr.product_id = '" . (int)$product_id . "' AND p.status = '1' AND p.date_available <= NOW() AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "' ORDER BY (p.quantity <= 0 AND p.preorder = '0') ASC, pr.related_id ASC");

		$ids = array();

		foreach ($query->rows as $result) {
			$ids[] = $result['related_id'];
		}

		if ($ids) {
			$product_data = $this->getProductsByIds($ids);
		}

		return ProductStockSorter::sort($product_data);
	}

	public function getProductUpsell($product_id) {
		$product_data = array();

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "product_upsell pu LEFT JOIN " . DB_PREFIX . "product p ON (pu.upsell_id = p.product_id) LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id) WHERE pu.product_id = '" . (int)$product_id . "' AND p.status = '1' AND p.date_available <= NOW() AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "' ORDER BY (p.quantity <= 0 AND p.preorder = '0') ASC, pu.upsell_id ASC");

		$ids = array();

		foreach ($query->rows as $result) {
			$ids[] = $result['upsell_id'];
		}

		if ($ids) {
			$product_data = $this->getProductsByIds($ids);
		}

		return ProductStockSorter::sort($product_data);
	}

	public function getProductAccessory($product_id) {
		$product_data = array();

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "product_accessory pa LEFT JOIN " . DB_PREFIX . "product p ON (pa.accessory_id = p.product_id) LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id) WHERE pa.product_id = '" . (int)$product_id . "' AND p.status = '1' AND p.date_available <= NOW() AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "' ORDER BY (p.quantity <= 0 AND p.preorder = '0') ASC, pa.accessory_id ASC");

		$ids = array();

		foreach ($query->rows as $result) {
			$ids[] = $result['accessory_id'];
		}

		if ($ids) {
			$product_data = $this->getProductsByIds($ids);
		}

		return ProductStockSorter::sort($product_data);
	}

	public function getProductFbt($product_id) {
		$product_data = array();

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "product_fbt pf LEFT JOIN " . DB_PREFIX . "product p ON (pf.fbt_id = p.product_id) LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id) WHERE pf.product_id = '" . (int)$product_id . "' AND pf.fbt_id <> '" . (int)$product_id . "' AND p.status = '1' AND p.date_available <= NOW() AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "' ORDER BY (p.quantity <= 0 AND p.preorder = '0') ASC, pf.fbt_id ASC");

		$ids = array();

		foreach ($query->rows as $result) {
			$ids[] = $result['fbt_id'];
		}

		if ($ids) {
			$product_data = $this->getProductsByIds($ids);
		}

		return ProductStockSorter::sort($product_data);
	}

	public function getProductSimilar($product_id) {
		$product_data = array();

		// Manually assigned similar products
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "product_similar ps LEFT JOIN " . DB_PREFIX . "product p ON (ps.similar_id = p.product_id) LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id) WHERE ps.product_id = '" . (int)$product_id . "' AND ps.similar_id <> '" . (int)$product_id . "' AND p.status = '1' AND p.date_available <= NOW() AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "' ORDER BY (p.quantity <= 0 AND p.preorder = '0') ASC, ps.similar_id ASC");

		$ids = array();

		foreach ($query->rows as $result) {
			$ids[] = $result['similar_id'];
		}

		if ($ids) {
			$product_data = $this->getProductsByIds($ids);
		}

		// Вручную назначенные similar: не в наличии — в конец
		$product_data = ProductStockSorter::sort($product_data);

		// Top up with in-stock products from the same categories when not enough similar ones
		$limit = 12;

		if (count($product_data) < $limit) {
			$exclude_ids = array_merge(array_keys($product_data), array((int)$product_id));

			$sql = "SELECT DISTINCT p.product_id FROM " . DB_PREFIX . "product p LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id) LEFT JOIN " . DB_PREFIX . "product_to_category p2c ON (p.product_id = p2c.product_id) WHERE p.status = '1' AND p.date_available <= NOW() AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "' AND (p.quantity > 0 OR p.preorder = '1') AND p2c.category_id IN (SELECT category_id FROM " . DB_PREFIX . "product_to_category WHERE product_id = '" . (int)$product_id . "')";

			if ($exclude_ids) {
				$sql .= " AND p.product_id NOT IN (" . implode(',', $exclude_ids) . ")";
			}

			$sql .= " ORDER BY p.viewed DESC LIMIT " . ($limit - count($product_data));

			$query = $this->db->query($sql);

			$ids = array();

			foreach ($query->rows as $result) {
				$ids[] = $result['product_id'];
			}

			if ($ids) {
				$topup_data = $this->getProductsByIds($ids);

				foreach ($topup_data as $pid => $product_info) {
					if (count($product_data) >= $limit) {
						break;
					}

					// Only in-stock (or pre-order) products make good substitutes
					if ($product_info && ((float)$product_info['quantity'] > 0 || !empty($product_info['preorder']))) {
						$product_data[$pid] = $product_info;
					}
				}
			}
		}

		return $product_data;
	}

	public function getProductLayoutId($product_id) {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "product_to_layout WHERE product_id = '" . (int)$product_id . "' AND store_id = '" . (int)$this->config->get('config_store_id') . "'");

		if ($query->num_rows) {
			return (int)$query->row['layout_id'];
		} else {
			return 0;
		}
	}

	public function getCategories($product_id) {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "product_to_category WHERE product_id = '" . (int)$product_id . "'");

		return $query->rows;
	}

	public function getTotalProducts($data = array()) {
		$sql = "SELECT COUNT(DISTINCT p.product_id) AS total";

		if (!empty($data['filter_category_id'])) {
			if (!empty($data['filter_sub_category'])) {
				$sql .= " FROM " . DB_PREFIX . "category_path cp LEFT JOIN " . DB_PREFIX . "product_to_category p2c ON (cp.category_id = p2c.category_id)";
			} else {
				$sql .= " FROM " . DB_PREFIX . "product_to_category p2c";
			}

			$sql .= " LEFT JOIN " . DB_PREFIX . "product p ON (p2c.product_id = p.product_id)";
		} else {
			$sql .= " FROM " . DB_PREFIX . "product p";
		}

		$sql .= " LEFT JOIN " . DB_PREFIX . "product_description pd ON (p.product_id = pd.product_id) LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id) WHERE pd.language_id = '" . (int)$this->config->get('config_language_id') . "' AND p.status = '1' AND p.date_available <= NOW() AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "'";

		if (!empty($data['filter_category_id'])) {
			if (!empty($data['filter_sub_category'])) {
				$sql .= " AND cp.path_id = '" . (int)$data['filter_category_id'] . "'";
			} else {
				$sql .= " AND p2c.category_id = '" . (int)$data['filter_category_id'] . "'";
			}
		}

		if (!empty($data['filter_name']) || !empty($data['filter_tag'])) {
			$sql .= " AND (";

			if (!empty($data['filter_name'])) {
				$implode = array();

				$words = explode(' ', trim(preg_replace('/\s+/', ' ', $data['filter_name'])));

				foreach ($words as $word) {
					// Skip pure punctuation tokens ("—", "/", "-") — they carry no searchable text.
					if (!preg_match('/[\p{L}\p{N}]/u', (string)$word)) {
						continue;
					}

					// Match the word against the product name OR against any active variant's
					// option-value names (e.g. "White", "128 GB") so searching by
					// "name — White / 128 GB" finds configurable products even without Manticore.
					$implode[] = "(pd.name LIKE '%" . $this->db->escape($word) . "%'
						OR EXISTS (
							SELECT 1
							FROM " . DB_PREFIX . "product_variant pv
							INNER JOIN " . DB_PREFIX . "product_variant_value pvv ON (pvv.variant_id = pv.variant_id)
							INNER JOIN " . DB_PREFIX . "option_value_description ovd
								ON (ovd.option_value_id = pvv.option_value_id
									AND ovd.language_id = '" . (int)$this->config->get('config_language_id') . "')
							WHERE pv.product_id = p.product_id
							AND pv.status = '1'
							AND ovd.name LIKE '%" . $this->db->escape($word) . "%'
						))";
				}

				// All words were pure punctuation ("—", "/") — the name branch is empty;
				// use a false condition so the surrounding OR branches stay valid SQL.
				if (!$implode) {
					$implode[] = '1=0';
				}

				if ($implode) {
					$sql .= " " . implode(" AND ", $implode) . "";
				}

				if (!empty($data['filter_description'])) {
					$sql .= " OR pd.description LIKE '%" . $this->db->escape($data['filter_name']) . "%'";
				}
			}

			if (!empty($data['filter_name']) && !empty($data['filter_tag'])) {
				$sql .= " OR ";
			}

			if (!empty($data['filter_tag'])) {
				$tag_query = trim(html_entity_decode($data['filter_tag'], ENT_QUOTES, 'UTF-8'));

				if ($tag_query !== '') {
					$tag_phrase = "pd.tag LIKE '%" . $this->db->escape($tag_query) . "%'";

					$tag_tokens = preg_split('/[\s\p{P}\p{S}]+/u', $tag_query, -1, PREG_SPLIT_NO_EMPTY);
					$token_conditions = array();

					foreach ($tag_tokens as $token) {
						if (utf8_strlen($token) > 1 || is_numeric($token)) {
							$token_conditions[] = "pd.tag LIKE '%" . $this->db->escape($token) . "%'";
						}
					}

					if ($token_conditions) {
						$sql .= " (" . $tag_phrase . " OR (" . implode(" AND ", $token_conditions) . "))";
					} else {
						$sql .= " " . $tag_phrase;
					}
				}
			}

			if (!empty($data['filter_name'])) {
				$sql .= " OR LCASE(p.model) = '" . $this->db->escape(utf8_strtolower($data['filter_name'])) . "'";
				$sql .= " OR LCASE(p.sku) = '" . $this->db->escape(utf8_strtolower($data['filter_name'])) . "'";
				$sql .= " OR LCASE(p.upc) = '" . $this->db->escape(utf8_strtolower($data['filter_name'])) . "'";
				$sql .= " OR LCASE(p.ean) = '" . $this->db->escape(utf8_strtolower($data['filter_name'])) . "'";
				$sql .= " OR LCASE(p.jan) = '" . $this->db->escape(utf8_strtolower($data['filter_name'])) . "'";
				$sql .= " OR LCASE(p.isbn) = '" . $this->db->escape(utf8_strtolower($data['filter_name'])) . "'";
				$sql .= " OR LCASE(p.mpn) = '" . $this->db->escape(utf8_strtolower($data['filter_name'])) . "'";
			}

			$sql .= ")";
		}

		if (!empty($data['filter_manufacturer_id'])) {
			$sql .= " AND p.manufacturer_id = '" . (int)$data['filter_manufacturer_id'] . "'";
		}

		$query = $this->db->query($sql);

		return $query->row['total'];
	}

	public function getTotalProductSpecials() {
		$query = $this->db->query("SELECT COUNT(DISTINCT ps.product_id) AS total FROM " . DB_PREFIX . "product_special ps LEFT JOIN " . DB_PREFIX . "product p ON (ps.product_id = p.product_id) LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id) WHERE p.status = '1' AND p.date_available <= NOW() AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "' AND ps.customer_group_id = '" . (int)$this->config->get('config_customer_group_id') . "' AND ((ps.date_start = '0000-00-00' OR ps.date_start < NOW()) AND (ps.date_end = '0000-00-00' OR ps.date_end > NOW()))");

		if (isset($query->row['total'])) {
			return $query->row['total'];
		} else {
			return 0;
		}
	}

	public function getNewArrivalProducts($data = array(), $days = 90) {
		$days = (int)$days;

		if ($days < 1) {
			$days = 90;
		}

		$sql = "SELECT DISTINCT p.product_id, (SELECT AVG(rating) FROM " . DB_PREFIX . "review r1 WHERE r1.product_id = p.product_id AND r1.status = '1' AND r1.parent_id IS NULL AND r1.rating > 0 GROUP BY r1.product_id) AS rating FROM " . DB_PREFIX . "product p LEFT JOIN " . DB_PREFIX . "product_description pd ON (p.product_id = pd.product_id) LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id) WHERE p.status = '1' AND p.date_available <= NOW() AND p.date_added >= DATE_SUB(NOW(), INTERVAL " . $days . " DAY) AND pd.language_id = '" . (int)$this->config->get('config_language_id') . "' AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "' GROUP BY p.product_id";

		$sort_data = array(
			'pd.name',
			'p.model',
			'p.price',
			'rating',
			'p.sort_order',
			'p.date_added'
		);

		if (isset($data['sort']) && in_array($data['sort'], $sort_data)) {
			if ($data['sort'] == 'pd.name' || $data['sort'] == 'p.model') {
				$sql .= " ORDER BY (p.quantity <= 0 AND p.preorder = '0') ASC, LCASE(" . $data['sort'] . ")";
			} else {
				$sql .= " ORDER BY (p.quantity <= 0 AND p.preorder = '0') ASC, " . $data['sort'];
			}
		} else {
			$sql .= " ORDER BY (p.quantity <= 0 AND p.preorder = '0') ASC, p.date_added";
		}

		if (isset($data['order']) && ($data['order'] == 'ASC')) {
			$sql .= " ASC, LCASE(pd.name) ASC";
		} else {
			$sql .= " DESC, LCASE(pd.name) ASC";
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

		$product_data = array();

		$query = $this->db->query($sql);

		$ids = array();

		foreach ($query->rows as $result) {
			$ids[] = $result['product_id'];
		}

		if ($ids) {
			$product_data = $this->getProductsByIds($ids, array('use_cache' => true));
		}

		// Товары не в наличии — в конец списка.
		return ProductStockSorter::sort($product_data);
	}

	public function getTotalNewArrivalProducts($days = 90) {
		$days = (int)$days;

		if ($days < 1) {
			$days = 90;
		}

		$query = $this->db->query("SELECT COUNT(DISTINCT p.product_id) AS total FROM " . DB_PREFIX . "product p LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id) WHERE p.status = '1' AND p.date_available <= NOW() AND p.date_added >= DATE_SUB(NOW(), INTERVAL " . $days . " DAY) AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "'");

		if (isset($query->row['total'])) {
			return $query->row['total'];
		} else {
			return 0;
		}
	}

	public function checkProductCategory($product_id, $category_ids) {

		$implode = array();

		foreach ($category_ids as $category_id) {
			$implode[] = (int)$category_id;
		}

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "product_to_category WHERE product_id = '" . (int)$product_id . "' AND category_id IN(" . implode(',', $implode) . ")");
  	    return $query->row;
	}

	public function getProductGifts($product_id) {
		$query = $this->db->query("SELECT g.*, pd.name AS name, p.image, p.price FROM " . DB_PREFIX . "product_gift g LEFT JOIN " . DB_PREFIX . "product p ON (g.gift_product_id = p.product_id) LEFT JOIN " . DB_PREFIX . "product_description pd ON (g.gift_product_id = pd.product_id) WHERE g.product_id = '" . (int)$product_id . "' AND pd.language_id = '" . (int)$this->config->get('config_language_id') . "' AND (g.date_start = '0000-00-00' OR g.date_start <= NOW()) AND (g.date_end = '0000-00-00' OR g.date_end >= NOW()) ORDER BY g.minimum_quantity ASC");

		return $query->rows;
	}

	/**
	 * Bulk gifts lookup (N+1 killer for cart/checkout).
	 * Returns [product_id => [gift rows]].
	 */
	public function getProductGiftsByIds(array $product_ids) {
		if (empty($product_ids)) {
			return array();
		}

		$ids = array_values(array_unique(array_map('intval', $product_ids)));

		$query = $this->db->query("SELECT g.*, pd.name AS name, p.image, p.price, p.currency_id FROM " . DB_PREFIX . "product_gift g LEFT JOIN " . DB_PREFIX . "product p ON (g.gift_product_id = p.product_id) LEFT JOIN " . DB_PREFIX . "product_description pd ON (g.gift_product_id = pd.product_id) WHERE g.product_id IN (" . implode(',', $ids) . ") AND pd.language_id = '" . (int)$this->config->get('config_language_id') . "' AND (g.date_start = '0000-00-00' OR g.date_start <= NOW()) AND (g.date_end = '0000-00-00' OR g.date_end >= NOW()) ORDER BY g.minimum_quantity ASC");

		$gifts = array();

		foreach ($query->rows as $row) {
			$gifts[(int)$row['product_id']][] = $row;
		}

		return $gifts;
	}

	public function getProductBxgy($product_id) {
		$query = $this->db->query("SELECT bx.*, pd.name AS reward_product_name FROM " . DB_PREFIX . "product_bxgy bx LEFT JOIN " . DB_PREFIX . "product_description pd ON (bx.reward_product_id = pd.product_id AND pd.language_id = '" . (int)$this->config->get('config_language_id') . "') WHERE bx.product_id = '" . (int)$product_id . "' AND (bx.date_start = '0000-00-00' OR bx.date_start <= NOW()) AND (bx.date_end = '0000-00-00' OR bx.date_end >= NOW()) ORDER BY bx.trigger_quantity ASC");

		return $query->rows;
	}

	/**
	 * Attach the default-variant label to gift names for configurable gift
	 * products, e.g. "Sofa (Blue, XL)".
	 *
	 * @param array $gift_rows rows from getProductGiftsByIds()
	 * @return array
	 */
	public function hydrateGiftVariants(array $gift_rows) {
		if (empty($gift_rows)) {
			return $gift_rows;
		}

		$gift_product_ids = array();

		foreach ($gift_rows as $gift) {
			$gift_product_ids[(int)$gift['gift_product_id']] = true;
		}

		$pc = new ProductConfigurable($this->registry);
		$defaults = $pc->getDefaultVariantsByProductIds(array_keys($gift_product_ids));

		foreach ($gift_rows as &$gift) {
			$gift_pid = (int)$gift['gift_product_id'];

			if (!isset($defaults[$gift_pid])) {
				continue;
			}

			$variant = $defaults[$gift_pid];
			$label_parts = array();

			foreach ($variant['values'] as $value) {
				if (!empty($value['name'])) {
					$label_parts[] = $value['name'];
				}
			}

			if (!empty($label_parts)) {
				$gift['name'] = $gift['name'] . ' (' . implode(', ', $label_parts) . ')';
			}
		}

		return $gift_rows;
	}

	private function autoRenewProductEntities() {
		static $done = [];

		$today = date('Y-m-d');
		$entities = array(
			'special' => array(
				'table'  => 'product_special',
				'insert' => "
					INSERT INTO " . DB_PREFIX . "product_special (product_id, customer_group_id, priority, price, date_start, date_end, auto_renew)
					SELECT ps.product_id, ps.customer_group_id, ps.priority, ps.price,
						CURDATE(),
						DATE_ADD(CURDATE(), INTERVAL DATEDIFF(ps.date_end, ps.date_start) DAY),
						1
					FROM " . DB_PREFIX . "product_special ps
					WHERE ps.auto_renew = '1'
						AND ps.date_end < CURDATE()
						AND ps.date_end != '0000-00-00'
						AND NOT EXISTS (
							SELECT 1 FROM " . DB_PREFIX . "product_special ps2
							WHERE ps2.product_id = ps.product_id
								AND ps2.customer_group_id = ps.customer_group_id
								AND ps2.priority = ps.priority
								AND ps2.price = ps.price
								AND ps2.date_end > CURDATE()
						)",
			),
			'variant_special' => array(
				'table'  => 'dockercart_product_variant_special',
				'insert' => "
					INSERT INTO " . DB_PREFIX . "dockercart_product_variant_special (variant_id, customer_group_id, priority, price, date_start, date_end, auto_renew)
					SELECT pvs.variant_id, pvs.customer_group_id, pvs.priority, pvs.price,
						CURDATE(),
						DATE_ADD(CURDATE(), INTERVAL DATEDIFF(pvs.date_end, pvs.date_start) DAY),
						1
					FROM " . DB_PREFIX . "dockercart_product_variant_special pvs
					WHERE pvs.auto_renew = '1'
						AND pvs.date_end < CURDATE()
						AND pvs.date_end != '0000-00-00'
						AND NOT EXISTS (
							SELECT 1 FROM " . DB_PREFIX . "dockercart_product_variant_special pvs2
							WHERE pvs2.variant_id = pvs.variant_id
								AND pvs2.customer_group_id = pvs.customer_group_id
								AND pvs2.priority = pvs.priority
								AND pvs2.price = pvs.price
								AND pvs2.date_end > CURDATE()
						)",
			),
			'discount' => array(
				'table'  => 'product_discount',
				'insert' => "
					INSERT INTO " . DB_PREFIX . "product_discount (product_id, customer_group_id, quantity, priority, price, date_start, date_end, auto_renew)
					SELECT pd.product_id, pd.customer_group_id, pd.quantity, pd.priority, pd.price,
						CURDATE(),
						DATE_ADD(CURDATE(), INTERVAL DATEDIFF(pd.date_end, pd.date_start) DAY),
						1
					FROM " . DB_PREFIX . "product_discount pd
					WHERE pd.auto_renew = '1'
						AND pd.date_end < CURDATE()
						AND pd.date_end != '0000-00-00'
						AND NOT EXISTS (
							SELECT 1 FROM " . DB_PREFIX . "product_discount pd2
							WHERE pd2.product_id = pd.product_id
								AND pd2.customer_group_id = pd.customer_group_id
								AND pd2.quantity = pd.quantity
								AND pd2.priority = pd.priority
								AND pd2.price = pd.price
								AND pd2.date_end > CURDATE()
						)",
			),
			'gift' => array(
				'table'  => 'product_gift',
				'insert' => "
					INSERT INTO " . DB_PREFIX . "product_gift (product_id, gift_product_id, minimum_quantity, date_start, date_end, auto_renew)
					SELECT pg.product_id, pg.gift_product_id, pg.minimum_quantity,
						CURDATE(),
						DATE_ADD(CURDATE(), INTERVAL DATEDIFF(pg.date_end, pg.date_start) DAY),
						1
					FROM " . DB_PREFIX . "product_gift pg
					WHERE pg.auto_renew = '1'
						AND pg.date_end < CURDATE()
						AND pg.date_end != '0000-00-00'
						AND NOT EXISTS (
							SELECT 1 FROM " . DB_PREFIX . "product_gift pg2
							WHERE pg2.product_id = pg.product_id
								AND pg2.gift_product_id = pg.gift_product_id
								AND pg2.minimum_quantity = pg.minimum_quantity
								AND pg2.date_end > CURDATE()
						)",
			),
		);

		foreach ($entities as $entity => $config) {
			$key = $entity . '.' . $today;

			if (!empty($done[$key])) {
				continue;
			}

			$cache_key = 'auto_renew.product.' . $key;

			if ($this->cache->get($cache_key)) {
				$done[$key] = true;
				continue;
			}

			$this->db->query($config['insert']);

			$this->cache->set($cache_key, true, 86400);
			$done[$key] = true;
		}
	}
}
