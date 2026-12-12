<?php
class ControllerProductHolidaySale extends Controller {
	public function index() {
		// product/category first: it carries the text_view_* labels the
		// listing toolbar prints; the holiday/special files load after it
		// and override every overlapping key (heading, empty, products).
		$this->load->language('product/category');
		$this->load->language('product/holiday_sale');
		$this->load->language('product/special');

		$this->load->model('catalog/product');

		$holiday_sale_id = isset($this->request->get['holiday_sale_id']) ? (int)$this->request->get['holiday_sale_id'] : 0;

		$library = new \Dockercart\Catalog\HolidaySales($this->registry);
		$sale = $holiday_sale_id > 0 ? $library->getSale($holiday_sale_id) : null;

		if (!$sale || \Dockercart\Catalog\HolidaySales::state($sale, time()) !== \Dockercart\Catalog\HolidaySales::STATE_ACTIVE) {
			$this->response->redirect($this->url->link('error/not_found', '', true));

			return;
		}

		$language_id = (int)$this->config->get('config_language_id');
		$descriptions = $library->getDescriptions($holiday_sale_id);
		$description = $descriptions[$language_id] ?? (array_values($descriptions)[0] ?? array('name' => '', 'description' => ''));
		$name = trim((string)($description['name'] ?? ''));

		if ($name === '') {
			$name = $this->language->get('heading_title');
		}

		$this->document->setTitle($name);
		$this->document->setDescription(trim(strip_tags((string)($description['description'] ?? ''))));

		$sort = isset($this->request->get['sort']) ? $this->request->get['sort'] : 'p.sort_order';
		$order = isset($this->request->get['order']) && strtoupper($this->request->get['order']) === 'DESC' ? 'DESC' : 'ASC';
		$page = isset($this->request->get['page']) ? max(1, (int)$this->request->get['page']) : 1;

		$limit = $this->config->get('theme_' . $this->config->get('config_theme') . '_product_limit');

		if (isset($this->request->get['limit']) && (int)$this->request->get['limit'] > 0) {
			$limit = (int)$this->request->get['limit'];
		}

		$limit = $limit ? (int)$limit : 20;

		// Resolve once for every priced product, sort by the normalised rows
		// in PHP (no per-product queries) and only then paginate.
		$ids = $library->pricedProductIds($holiday_sale_id);
		$products_info = $ids ? $this->model_catalog_product->getProductsByIds($ids) : array();
		$ids = array_values(array_filter($ids, static function (int $id) use ($products_info): bool {
			return isset($products_info[$id]);
		}));

		$direction = $order === 'DESC' ? -1 : 1;

		usort($ids, static function (int $a, int $b) use ($products_info, $sort, $direction): int {
			$pa = $products_info[$a];
			$pb = $products_info[$b];

			switch ($sort) {
				case 'pd.name':
					$cmp = strcasecmp((string)$pa['name'], (string)$pb['name']);
					break;
				case 'price':
					$price_a = $pa['special'] !== null ? (float)$pa['special'] : (float)$pa['price'];
					$price_b = $pb['special'] !== null ? (float)$pb['special'] : (float)$pb['price'];
					$cmp = $price_a <=> $price_b;
					break;
				case 'rating':
					$cmp = (float)$pa['rating'] <=> (float)$pb['rating'];
					break;
				default:
					$cmp = (int)$pa['sort_order'] <=> (int)$pb['sort_order'];

					if ($cmp === 0) {
						$cmp = strcasecmp((string)$pa['name'], (string)$pb['name']);
					}
			}

			return $direction * $cmp;
		});

		$total = count($ids);
		$page_ids = array_slice($ids, ($page - 1) * $limit, $limit);

		$cards = new \Dockercart\Catalog\ProductCards($this->registry);

		$data['products'] = $page_ids ? $cards->cards($page_ids) : array();
		$data = array_merge($data, $cards->texts());
		$data = array_merge($data, $this->callForPriceViewData());

		$data['heading_title'] = $name;
		$data['holiday_sale_name'] = $name;
		$data['holiday_sale_description'] = (string)($description['description'] ?? '');
		$data['badge_class'] = \Dockercart\Catalog\HolidaySales::badgeClass((string)($sale['badge_style'] ?? ''));
		$data['badge_icon'] = (string)($sale['badge_icon'] ?? \Dockercart\Catalog\HolidaySales::BADGE_ICON_DEFAULT);
		$data['discount_text'] = $sale['discount_type'] === 'fixed'
			? '-' . $this->currency->format((float)$sale['discount_value'], $this->session->data['currency'] ?? $this->config->get('config_currency'))
			: '-' . rtrim(rtrim((string)(float)$sale['discount_value'], '0'), '.') . '%';
		$data['period_text'] = sprintf(
			$this->language->get('text_period'),
			$sale['date_start'] ? date($this->language->get('date_format_short'), strtotime((string)$sale['date_start'])) : '',
			$sale['date_end'] ? date($this->language->get('date_format_short'), strtotime((string)$sale['date_end'])) : ''
		);

		$data['text_empty'] = $this->language->get('text_empty');
		$data['text_products'] = sprintf($this->language->get('text_products'), $total);
		$data['text_sale'] = $this->language->get('text_sale');
		$data['text_view_grid'] = $this->language->get('text_view_grid');
		$data['text_view_list'] = $this->language->get('text_view_list');
		$data['text_view_table'] = $this->language->get('text_view_table');
		$data['text_sort'] = $this->language->get('text_sort');
		$data['text_limit'] = $this->language->get('text_limit');
		$data['button_continue'] = $this->language->get('button_continue');
		$data['show_distribution'] = (int)$this->config->get('config_review_show_distribution');
		$data['accent_color'] = 'blue-600';
		$data['btn_cart_classes'] = 'bg-blue-600 text-white hover:bg-blue-700';
		$data['btn_quick_hover'] = 'hover:bg-blue-600';
		$data['wishlist_status'] = $this->config->get('config_wishlist_status') === null ? 1 : (int)$this->config->get('config_wishlist_status');

		$data['breadcrumbs'] = array();

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/home'),
		);

		$data['breadcrumbs'][] = array(
			'text' => $name,
			'href' => $this->url->link('product/holiday_sale', 'holiday_sale_id=' . $holiday_sale_id),
		);

		$url = 'holiday_sale_id=' . $holiday_sale_id;

		if (isset($this->request->get['sort'])) {
			$url .= '&sort=' . $this->request->get['sort'];
		}

		if (isset($this->request->get['order'])) {
			$url .= '&order=' . $this->request->get['order'];
		}

		if (isset($this->request->get['limit'])) {
			$url .= '&limit=' . $this->request->get['limit'];
		}

		$data['sorts'] = array(
			array('text' => $this->language->get('text_default'), 'value' => 'p.sort_order-ASC', 'href' => $this->url->link('product/holiday_sale', 'holiday_sale_id=' . $holiday_sale_id . '&sort=p.sort_order&order=ASC')),
			array('text' => $this->language->get('text_name_asc'), 'value' => 'pd.name-ASC', 'href' => $this->url->link('product/holiday_sale', 'holiday_sale_id=' . $holiday_sale_id . '&sort=pd.name&order=ASC')),
			array('text' => $this->language->get('text_name_desc'), 'value' => 'pd.name-DESC', 'href' => $this->url->link('product/holiday_sale', 'holiday_sale_id=' . $holiday_sale_id . '&sort=pd.name&order=DESC')),
			array('text' => $this->language->get('text_price_asc'), 'value' => 'price-ASC', 'href' => $this->url->link('product/holiday_sale', 'holiday_sale_id=' . $holiday_sale_id . '&sort=price&order=ASC')),
			array('text' => $this->language->get('text_price_desc'), 'value' => 'price-DESC', 'href' => $this->url->link('product/holiday_sale', 'holiday_sale_id=' . $holiday_sale_id . '&sort=price&order=DESC')),
		);

		if ($this->config->get('config_review_status')) {
			$data['sorts'][] = array('text' => $this->language->get('text_rating_desc'), 'value' => 'rating-DESC', 'href' => $this->url->link('product/holiday_sale', 'holiday_sale_id=' . $holiday_sale_id . '&sort=rating&order=DESC'));
			$data['sorts'][] = array('text' => $this->language->get('text_rating_asc'), 'value' => 'rating-ASC', 'href' => $this->url->link('product/holiday_sale', 'holiday_sale_id=' . $holiday_sale_id . '&sort=rating&order=ASC'));
		}

		$data['limits'] = array();
		$limits = array_unique(array($this->config->get('theme_' . $this->config->get('config_theme') . '_product_limit'), 25, 50, 75, 100));
		sort($limits);

		foreach ($limits as $value) {
			if (!$value) {
				continue;
			}

			$limit_url = 'holiday_sale_id=' . $holiday_sale_id;

			if (isset($this->request->get['sort'])) {
				$limit_url .= '&sort=' . $this->request->get['sort'];
			}

			if (isset($this->request->get['order'])) {
				$limit_url .= '&order=' . $this->request->get['order'];
			}

			$data['limits'][] = array(
				'text'  => $value,
				'value' => $value,
				'href'  => $this->url->link('product/holiday_sale', $limit_url . '&limit=' . $value),
			);
		}

		$pagination = new Pagination();
		$pagination->total = $total;
		$pagination->page = $page;
		$pagination->limit = $limit;
		$pagination->url = $this->url->link('product/holiday_sale', $url . '&page={page}');

		$data['pagination'] = $total > $limit ? $pagination->render() : '';
		$data['results'] = sprintf($this->language->get('text_pagination'), ($total) ? (($page - 1) * $limit) + 1 : 0, ((($page - 1) * $limit) > ($total - $limit)) ? $total : ((($page - 1) * $limit) + $limit), $total, $limit ? ceil($total / $limit) : 0);

		$this->document->addLink($this->url->link('product/holiday_sale', 'holiday_sale_id=' . $holiday_sale_id . ($page > 1 ? '&page=' . $page : '')), 'canonical');

		$data['sort'] = $sort;
		$data['order'] = $order;
		$data['limit'] = $limit;
		$data['continue'] = $this->url->link('common/home');
		$data['page'] = $page;

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('product/holiday_sale', $data));
	}
}
