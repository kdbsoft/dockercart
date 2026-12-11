<?php
class ControllerCommonHeader extends Controller {
	public function index() {
		// Phone input mask (used by cfp-request modal and account forms).
		// addScript de-duplicates by href, so register/login/etc. including
		// the same script won't load it twice.
		$this->document->addScript('catalog/view/javascript/common/phone-mask.js', 'header');

		// Analytics
		$this->load->model('setting/extension');

		$data['analytics'] = array();

		$analytics = $this->model_setting_extension->getExtensions('analytics');

		foreach ($analytics as $analytic) {
			if ($this->config->get('analytics_' . $analytic['code'] . '_status')) {
				$data['analytics'][] = $this->load->controller('extension/analytics/' . $analytic['code'], $this->config->get('analytics_' . $analytic['code'] . '_status'));
			}
		}

		if ($this->request->server['HTTPS']) {
			$server = $this->config->get('config_ssl');
		} else {
			$server = $this->config->get('config_url');
		}

		$data['favicon_links'] = array();

		$favicon_master = (string)$this->config->get('dockercart_theme_favicon_master');

		if ($favicon_master === '') {
			// Backward compatibility for previously stored value in theme settings.
			$favicon_master = (string)$this->config->get('theme_dockercart_favicon_master');
		}
		$favicon_source = '';

		if ($favicon_master && is_file(DIR_IMAGE . $favicon_master)) {
			$favicon_source = $favicon_master;
		} else {
			$config_icon = (string)$this->config->get('config_icon');

			if ($config_icon && is_file(DIR_IMAGE . $config_icon)) {
				$favicon_source = $config_icon;
			}
		}

		if ($favicon_source) {
			$this->load->model('tool/image');

			$favicon_sizes = array(16, 32, 48, 64, 96, 128);

			foreach ($favicon_sizes as $size) {
				$favicon_href = $this->model_tool_image->resize($favicon_source, $size, $size, 'cover', true);

				if ($favicon_href) {
					$data['favicon_links'][] = array(
						'rel' => 'icon',
						'type' => 'image/png',
						'sizes' => $size . 'x' . $size,
						'href' => $favicon_href
					);
				}
			}

			$apple_touch = $this->model_tool_image->resize($favicon_source, 120, 120, 'cover', true);

			if ($apple_touch) {
				$data['favicon_links'][] = array(
					'rel' => 'apple-touch-icon',
					'type' => 'image/png',
					'sizes' => '120x120',
					'href' => $apple_touch
				);
			}
		} elseif (is_file(DIR_IMAGE . $this->config->get('config_icon'))) {
			$this->document->addLink($server . 'image/' . $this->config->get('config_icon'), 'icon');
		}

		// Canonical URL fallback: generate automatically if page controller didn't set one
		$links = $this->document->getLinks();
		$has_canonical = false;
		foreach ($links as $link) {
			if (isset($link['rel']) && $link['rel'] === 'canonical') {
				$has_canonical = true;
				break;
			}
		}

		if (!$has_canonical && isset($this->request->get['route'])) {
			$route = $this->request->get['route'];
			$args = '';

			// Include known entity ID params in canonical URL
			$entity_keys = [
				'product_id', 'path', 'manufacturer_id', 'information_id',
				'blog_post_id', 'blog_category_id', 'blog_author_id', 'module_id'
			];

			foreach ($entity_keys as $key) {
				if (isset($this->request->get[$key])) {
					if ($args) $args .= '&';
					$args .= $key . '=' . $this->request->get[$key];
				}
			}

			// Include page param only if > 1 (page 1 is canonical without it)
			if (isset($this->request->get['page']) && (int)$this->request->get['page'] > 1) {
				if ($args) $args .= '&';
				$args .= 'page=' . (int)$this->request->get['page'];
			}

			$this->document->addLink($this->url->link($route, $args), 'canonical');
		}

		$data['title'] = $this->decodeHtmlEntities($this->document->getTitle());

		$data['base'] = $server;
		$data['description'] = $this->decodeHtmlEntities($this->document->getDescription());
		$data['keywords'] = $this->decodeHtmlEntities($this->document->getKeywords());
		$data['links'] = $this->document->getLinks();
		$data['styles'] = $this->document->getStyles();
		$data['scripts'] = $this->document->getScripts('header');
		$data['dockercart_version'] = DOCKERCART_VERSION;
		$data['lang'] = $this->language->get('code');
		$data['direction'] = $this->language->get('direction');

		$data['name'] = $this->decodeHtmlEntities($this->config->get('config_name'));

		$logo_light = (string)$this->config->get('dockercart_theme_logo_light');
		if ($logo_light && is_file(DIR_IMAGE . $logo_light)) {
			$data['logo'] = $server . 'image/' . $logo_light;
		} elseif (is_file(DIR_IMAGE . $this->config->get('config_logo'))) {
			$data['logo'] = $server . 'image/' . $this->config->get('config_logo');
		} else {
			$data['logo'] = '';
		}

		// Named variants for themes with light/dark headers.
		$data['logo_light'] = $data['logo'];

		$logo_dark = (string)$this->config->get('dockercart_theme_logo_dark');
		$data['logo_dark'] = ($logo_dark !== '' && is_file(DIR_IMAGE . $logo_dark))
			? $server . 'image/' . $logo_dark
			: '';

		$this->load->language('common/header');

		// Localized home text for client-side breadcrumb insertion
		$data['text_home'] = $this->language->get('text_home');

		$data['menu_type'] = (string)$this->config->get('dockercart_theme_menu_type');
		if ($data['menu_type'] !== 'vertical') {
			$data['menu_type'] = 'horizontal';
		}
		$data['text_catalog'] = $this->language->get('text_catalog');

		// UI strings for header mobile menu
		$data['text_new_arrivals'] = $this->language->get('text_new_arrivals');
		$data['text_sale'] = $this->language->get('text_sale');
		// Accent links (language-aware)
		$data['new_arrivals'] = $this->url->link('product/new_arrivals');
		$data['special'] = $this->url->link('product/special');

		// Quick view / product UI (global)
		$data['text_model_prefix'] = $this->language->get('text_model_prefix');
		$data['text_qv_feature_delivery'] = $this->language->get('text_qv_feature_delivery');
		$data['text_qv_feature_warranty'] = $this->language->get('text_qv_feature_warranty');
		$data['text_qv_feature_returns'] = $this->language->get('text_qv_feature_returns');
		$data['text_you_save'] = $this->language->get('text_you_save');

		$quickview_feature_defaults = array(
			array(
				'icon' => 'truck',
				'title' => '',
				'text' => $this->language->get('text_qv_feature_delivery'),
				'sort_order' => 0
			),
			array(
				'icon' => 'shield-check',
				'title' => '',
				'text' => $this->language->get('text_qv_feature_warranty'),
				'sort_order' => 1
			),
			array(
				'icon' => 'refresh-ccw',
				'title' => '',
				'text' => $this->language->get('text_qv_feature_returns'),
				'sort_order' => 2
			)
		);
		$data['quickview_features'] = $this->resolveThemeFeatures('dockercart_theme_quickview_features', $quickview_feature_defaults);
		$data['quickview_features_json'] = json_encode($data['quickview_features'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

		// Button text for quick view
		$data['button_cart'] = $this->language->get('button_cart');

		// View full product link text for quick view
		$data['text_view_full_product'] = $this->language->get('text_view_full_product');

		// Call for price (for quick view JS)
		$data['text_call_for_price'] = $this->language->get('text_call_for_price');
		$data['text_call_for_price_request'] = $this->language->get('text_call_for_price_request');
		$data = array_merge($data, $this->callForPriceViewData());

		// Call for price request modal (for cfp-request.js)
		$data['text_cfp_request_title'] = $this->language->get('text_cfp_request_title');
		$data['text_cfp_request_bundle_title'] = $this->language->get('text_cfp_request_bundle_title');
		$data['text_cfp_request_items'] = $this->language->get('text_cfp_request_items');
		$data['text_cfp_request_name'] = $this->language->get('text_cfp_request_name');
		$data['text_cfp_request_phone'] = $this->language->get('text_cfp_request_phone');
		$data['text_cfp_request_email'] = $this->language->get('text_cfp_request_email');
		$data['text_cfp_request_comment'] = $this->language->get('text_cfp_request_comment');
		$data['text_cfp_request_quantity'] = $this->language->get('text_cfp_request_quantity');
		$data['text_cfp_request_submit'] = $this->language->get('text_cfp_request_submit');
		$data['text_cfp_request_loading'] = $this->language->get('text_cfp_request_loading');
		$data['text_cfp_request_close'] = $this->language->get('text_cfp_request_close');
		$data['text_cfp_request_error_name'] = $this->language->get('text_cfp_request_error_name');
		$data['text_cfp_request_error_phone'] = $this->language->get('text_cfp_request_error_phone');
		$data['text_cfp_request_error_email'] = $this->language->get('text_cfp_request_error_email');
		$data['text_cfp_request_error_general'] = $this->language->get('text_cfp_request_error_general');

		// Phone input mask format (same source as account register/login forms)
		$data['telephone_mask'] = '';
		$this->load->model('localisation/country');
		$default_country_id = $this->config->get('config_country_id');
		if ($default_country_id) {
			$country_info = $this->model_localisation_country->getCountry($default_country_id);
			$data['telephone_mask'] = $country_info['phone_format'] ?? '';
		}

		// Wishlist/compare store toggles (Settings -> Store -> Option, on by
		// default; a missing key means the 20261216 migration has not run yet).
		// When off, the header renders no badges/links, the JS key lists stay
		// empty and the wishlist DB read is skipped. Stored lists survive and
		// come back when the toggle is switched on again.
		$wishlist_status = $this->config->get('config_wishlist_status');
		$compare_status = $this->config->get('config_compare_status');

		$data['wishlist_status'] = $wishlist_status === null ? 1 : (int)$wishlist_status;
		$data['compare_status'] = $compare_status === null ? 1 : (int)$compare_status;

		// Wishlist
		$data['wishlist_keys'] = array();
		$data['wishlist_total'] = 0;
		$data['text_wishlist'] = sprintf($this->language->get('text_wishlist'), 0);

		if ($data['wishlist_status'] && $this->customer->isLogged()) {
			$this->load->model('account/wishlist');

			$data['wishlist_total'] = (int)$this->model_account_wishlist->getTotalWishlist();
			$data['text_wishlist'] = sprintf($this->language->get('text_wishlist'), $data['wishlist_total']);

			foreach ($this->model_account_wishlist->getWishlist() as $w) {
				$data['wishlist_keys'][] = (int)$w['variant_id'] > 0 ? (int)$w['product_id'] . ':' . (int)$w['variant_id'] : (string)(int)$w['product_id'];
			}
		} elseif ($data['wishlist_status']) {
			$data['wishlist_total'] = isset($this->session->data['wishlist']) && is_array($this->session->data['wishlist']) ? count($this->session->data['wishlist']) : 0;
			$data['text_wishlist'] = sprintf($this->language->get('text_wishlist'), $data['wishlist_total']);

			if (isset($this->session->data['wishlist']) && is_array($this->session->data['wishlist'])) {
				$data['wishlist_keys'] = array_values(array_unique(array_map('strval', $this->session->data['wishlist'])));
			}
		}

		// Compare
		$data['text_compare'] = sprintf($this->language->get('text_compare'), 0);
		$data['compare_total'] = 0;
		$data['compare_product_ids'] = array();

		if ($data['compare_status'] && isset($this->session->data['compare']) && is_array($this->session->data['compare'])) {
			$data['compare_total'] = count($this->session->data['compare']);
			$data['text_compare'] = sprintf($this->language->get('text_compare'), $data['compare_total']);
			$data['compare_product_ids'] = array_values(array_unique(array_map('strval', $this->session->data['compare'])));
		}

		// CSRF token exposed to storefront JS (wishlist/upload fetches)
		$data['csrf_token'] = $this->csrfToken();

		$data['text_logged'] = sprintf($this->language->get('text_logged'), $this->url->link('account/account', '', true), $this->customer->getFirstName(), $this->url->link('account/logout', '', true));
		
		$data['home'] = '/';
		$data['schema_organization_url'] = $this->url->link('common/home');
		$data['schema_website_url'] = $this->url->link('common/home');

		$schema_search_target = $this->url->link('product/search', 'search={search_term_string}');
		$schema_search_target = str_replace(array('%7B', '%7D', '&amp;'), array('{', '}', '&'), $schema_search_target);
		$data['schema_search_target'] = $schema_search_target;

		$data['wishlist'] = $this->url->link('account/wishlist', '', true);
		$data['viewed'] = $this->url->link('account/viewed', '', true);
		$data['compare'] = $this->url->link('product/compare');
		$data['logged'] = $this->customer->isLogged();
		$data['account_download_status'] = (int)$this->config->get('config_account_download_status');
		$data['account'] = $this->url->link('account/account', '', true);
		$data['register'] = $this->url->link('account/register', '', true);
		$data['login'] = $this->url->link('account/login', '', true);
		$data['order'] = $this->url->link('account/order', '', true);
		$data['transaction'] = $this->url->link('account/transaction', '', true);
		$data['download'] = $this->url->link('account/download', '', true);
		$data['logout'] = $this->url->link('account/logout', '', true);
		$data['shopping_cart'] = $this->url->link('checkout/cart');
		$data['checkout'] = $this->url->link('checkout/checkout', '', true);
		$data['contact'] = $this->url->link('information/contact');
		$data['telephone'] = trim((string)$this->config->get('config_telephone'));
		$data['fax'] = trim((string)$this->config->get('config_fax'));
		$data['store_email'] = $this->config->get('config_email');
		$data['store_address'] = $this->config->get('config_address');
		$data['store_geocode'] = $this->config->get('config_geocode');

		// Build social links for schema sameAs
		$data['schema_sameAs'] = array();
		for ($i = 1; $i <= 10; $i++) {
			$link = (string)$this->config->get('dockercart_theme_social_' . $i . '_link');
			if ($link !== '') {
				$data['schema_sameAs'][] = $link;
			}
		}

		// Expose dedicated schema fields
		$data['schema_organization_telephone'] = $data['telephone'];
		$data['schema_organization_email'] = $data['store_email'];
		$data['schema_organization_address'] = $data['store_address'];

		// Build Organization schema JSON to avoid template comma issues
		$schema_org = array(
			'@context' => 'https://schema.org',
			'@type' => 'Organization',
			'name' => $data['name'],
			'url' => $this->url->link('common/home')
		);

		if ($data['logo']) {
			$schema_org['logo'] = $data['logo'];
		}

		if ($data['schema_organization_telephone']) {
			$schema_org['telephone'] = $data['schema_organization_telephone'];
			$schema_org['contactPoint'] = array(array(
				'@type' => 'ContactPoint',
				'telephone' => $data['schema_organization_telephone'],
				'contactType' => 'customer service'
			));
		}

		if ($data['schema_organization_email']) {
			$schema_org['email'] = $data['schema_organization_email'];
		}

		if ($data['schema_organization_address']) {
			$schema_org['address'] = array(
				'@type' => 'PostalAddress',
				'streetAddress' => preg_replace('/\s+/u', ' ', strip_tags($data['schema_organization_address']))
			);
		}

		if (!empty($data['schema_sameAs'])) {
			$schema_org['sameAs'] = array_values($data['schema_sameAs']);
		}

		$data['schema_organization_json'] = json_encode($schema_org, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		$open_i18n = $this->config->get('config_open_i18n');
		$data['open_hours'] = '';

		if (is_array($open_i18n) && $open_i18n) {
			$language_id = (int)$this->config->get('config_language_id');

			if (!empty($open_i18n[$language_id])) {
				$data['open_hours'] = $open_i18n[$language_id];
			} else {
				$first_value = reset($open_i18n);

				if (!empty($first_value)) {
					$data['open_hours'] = $first_value;
				}
			}
		} elseif (is_string($open_i18n) && $open_i18n !== '') {
			$data['open_hours'] = $open_i18n;
		}

		$show_open_hours_raw = $this->config->get('dockercart_theme_show_open_hours');
		$data['show_open_hours'] = ($show_open_hours_raw === null) ? 0 : (int)$show_open_hours_raw;

		if (!$data['show_open_hours']) {
			$data['open_hours'] = '';
		}
		
		$data['language'] = $this->load->controller('common/language');
		$data['currency'] = $this->load->controller('common/currency');
		$data['search'] = $this->load->controller('common/search');
		$data['cart'] = $this->load->controller('common/cart');
		$data['menu'] = $this->load->controller('common/menu');

		// Top information links (shown in header navigation bar)
		$this->load->model('catalog/information');
		$data['top_informations'] = array();
		foreach ($this->model_catalog_information->getInformations() as $result) {
			if (!empty($result['top'])) {
				$data['top_informations'][] = array(
					'title' => $result['title'],
					'href'  => $this->url->link('information/information', 'information_id=' . $result['information_id'])
				);
			}
		}
		
		// Add Contacts link after information links
		$data['top_informations'][] = array(
			'title' => $this->language->get('text_contact'),
			'href'  => $this->url->link('information/contact')
		);

		// Custom header links from theme settings (multilingual, JSON)
		$header_links_raw = $this->config->get('dockercart_theme_header_links');
		$header_links = $header_links_raw ? json_decode($header_links_raw, true) : array();
		if (is_array($header_links)) {
			$language_id = (int)$this->config->get('config_language_id');
			foreach ($header_links as $link) {
				$title = '';
				if (isset($link['title']) && is_array($link['title']) && isset($link['title'][$language_id])) {
					$title = trim((string)$link['title'][$language_id]);
				}
				$url = '';
				if (isset($link['url']) && is_array($link['url']) && isset($link['url'][$language_id])) {
					$url = trim((string)$link['url'][$language_id]);
				}
				if ($title === '' || $url === '') {
					if ($title === '' && isset($link['title']) && is_array($link['title'])) {
						foreach ($link['title'] as $t) {
							if ($t) { $title = trim((string)$t); break; }
						}
					}
					if ($url === '' && isset($link['url']) && is_array($link['url'])) {
						foreach ($link['url'] as $u) {
							if ($u) { $url = trim((string)$u); break; }
						}
					}
				}
				if ($title !== '' && $url !== '') {
					$data['top_informations'][] = array(
						'title' => $title,
						'href'  => $url
					);
				}
			}
		}

		// Mobile categories for slide-in menu (simple two-level tree)
		$this->load->model('catalog/category');
		$data['mobile_categories'] = array();
		$show_product_count = (bool)$this->config->get('config_product_count');
		$mobile_menu_cache_key = 'category.mobile.tree.v3.'
			. (int)$this->config->get('config_store_id')
			. '.' . (int)$this->config->get('config_language_id')
			. '.' . (int)$show_product_count;

		$mobile_categories = $this->cache->get($mobile_menu_cache_key);

		if (!is_array($mobile_categories)) {
			$mobile_categories = array();
			$top_categories = $this->model_catalog_category->getCategories(0);

			$top_with_children = array();
			$child_category_ids = array();

			foreach ($top_categories as $category) {
				if (empty($category['top'])) {
					continue;
				}

				$children = $this->model_catalog_category->getCategories((int)$category['category_id']);

				$top_with_children[] = array(
					'category' => $category,
					'children' => $children
				);

				foreach ($children as $child) {
					$child_category_ids[] = (int)$child['category_id'];
				}
			}

			$child_totals = array();

			if ($show_product_count && $child_category_ids) {
				$child_totals = $this->getCategoryProductTotals($child_category_ids);
			}

			foreach ($top_with_children as $item) {
				$category = $item['category'];
				$children_data = array();

				foreach ($item['children'] as $child) {
					$child_id = (int)$child['category_id'];
					$total = isset($child_totals[$child_id]) ? (int)$child_totals[$child_id] : 0;

					$child_icon = '';
					if (!empty($child['icon'])) {
						$this->load->model('tool/image');
						$child_icon = $this->model_tool_image->resize($child['icon'], 20, 20);
					}

					$children_data[] = array(
						'name' => $child['name'] . ($show_product_count ? ' (' . $total . ')' : ''),
						'icon' => $child_icon,
						'href' => $this->url->link('product/category', 'path=' . (int)$category['category_id'] . '_' . $child_id)
					);
				}

				$icon = '';
				if (!empty($category['icon'])) {
					$this->load->model('tool/image');
					$icon = $this->model_tool_image->resize($category['icon'], 24, 24);
				}

				$mobile_categories[] = array(
					'category_id' => (int)$category['category_id'],
					'name' => $category['name'],
					'icon' => $icon,
					'children' => $children_data,
					'href' => $this->url->link('product/category', 'path=' . (int)$category['category_id'])
				);
			}

			$this->cache->set($mobile_menu_cache_key, $mobile_categories, 900);
		}

		$data['mobile_categories'] = $mobile_categories;

		$data['custom_css'] = (string)$this->config->get('dockercart_theme_custom_css');

		return $this->load->view('common/header', $data);
	}

	private function getCategoryProductTotals(array $category_ids) {
		static $request_cache = array();

		$store_id = (int)$this->config->get('config_store_id');
		$totals = array();
		$missing = array();

		$category_ids = array_values(array_unique(array_map('intval', $category_ids)));

		foreach ($category_ids as $category_id) {
			if ($category_id <= 0) {
				continue;
			}

			$cache_key = 'category.mobile.count.' . $store_id . '.' . $category_id;

			if (isset($request_cache[$cache_key])) {
				$totals[$category_id] = (int)$request_cache[$cache_key];
				continue;
			}

			$cached_total = $this->cache->get($cache_key);

			if ($cached_total !== false && $cached_total !== null) {
				$request_cache[$cache_key] = (int)$cached_total;
				$totals[$category_id] = (int)$cached_total;
			} else {
				$missing[$category_id] = $cache_key;
			}
		}

		if ($missing) {
			$ids = array_keys($missing);
			$db_totals = array_fill_keys($ids, 0);

			$query = $this->db->query("SELECT cp.path_id AS category_id, COUNT(DISTINCT p.product_id) AS total
				FROM " . DB_PREFIX . "category_path cp
				LEFT JOIN " . DB_PREFIX . "product_to_category p2c ON (cp.category_id = p2c.category_id)
				LEFT JOIN " . DB_PREFIX . "product p ON (p2c.product_id = p.product_id)
				LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id)
				WHERE cp.path_id IN (" . implode(',', array_map('intval', $ids)) . ")
				AND p.status = '1'
				AND p.date_available <= NOW()
				AND p2s.store_id = '" . $store_id . "'
				GROUP BY cp.path_id");

			foreach ($query->rows as $row) {
				$category_id = (int)$row['category_id'];

				if (isset($db_totals[$category_id])) {
					$db_totals[$category_id] = isset($row['total']) ? (int)$row['total'] : 0;
				}
			}

			foreach ($db_totals as $category_id => $total) {
				$cache_key = $missing[$category_id];
				$this->cache->set($cache_key, (int)$total, 900);
				$request_cache[$cache_key] = (int)$total;
				$totals[$category_id] = (int)$total;
			}
		}

		return $totals;
	}

	private function decodeHtmlEntities($value) {
		if (!is_scalar($value)) {
			return '';
		}

		$decoded = (string)$value;

		for ($i = 0; $i < 2; $i++) {
			$next = html_entity_decode($decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');

			if ($next === $decoded) {
				break;
			}

			$decoded = $next;
		}

		return $decoded;
	}

	private function resolveThemeFeatures($setting_key, $defaults = array()) {
		$raw_value = $this->config->get($setting_key);

		if (!is_string($raw_value) || $raw_value === '') {
			return $defaults;
		}

		$decoded = json_decode($raw_value, true);
		if (!is_array($decoded)) {
			return $defaults;
		}

		$language_id = (int)$this->config->get('config_language_id');
		$features = array();

		foreach ($decoded as $feature) {
			if (!is_array($feature)) {
				continue;
			}

			$icon = isset($feature['icon']) ? (string)$feature['icon'] : 'truck';
			if (!preg_match('/^[a-z0-9\-]+$/', $icon)) {
				$icon = 'truck';
			}

			$title = '';
			if (isset($feature['title']) && is_array($feature['title'])) {
				if (isset($feature['title'][$language_id]) && trim((string)$feature['title'][$language_id]) !== '') {
					$title = trim((string)$feature['title'][$language_id]);
				} else {
					foreach ($feature['title'] as $title_candidate) {
						$title_candidate = trim((string)$title_candidate);
						if ($title_candidate !== '') {
							$title = $title_candidate;
							break;
						}
					}
				}
			}

			$text = '';
			if (isset($feature['text']) && is_array($feature['text'])) {
				if (isset($feature['text'][$language_id]) && trim((string)$feature['text'][$language_id]) !== '') {
					$text = trim((string)$feature['text'][$language_id]);
				} else {
					foreach ($feature['text'] as $text_candidate) {
						$text_candidate = trim((string)$text_candidate);
						if ($text_candidate !== '') {
							$text = $text_candidate;
							break;
						}
					}
				}
			}

			if ($title === '' && $text === '') {
				continue;
			}

			$features[] = array(
				'icon' => $icon,
				'title' => $title,
				'text' => $text,
				'sort_order' => isset($feature['sort_order']) ? (int)$feature['sort_order'] : 0
			);
		}

		usort($features, function($a, $b) {
			return (int)$a['sort_order'] <=> (int)$b['sort_order'];
		});

		return $features ? $features : $defaults;
	}
}
