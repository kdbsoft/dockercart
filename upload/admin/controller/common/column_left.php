<?php
class ControllerCommonColumnLeft extends Controller {
	public function index() {
		if (isset($this->request->get['user_token']) && isset($this->session->data['user_token']) && ($this->request->get['user_token'] == $this->session->data['user_token'])) {
			$this->load->language('common/column_left');

			// Create a 3 level menu array
			// Level 2 can not have children

			// Menu
			// Home (dashboard)
			$data['menus'][] = array(
				'id'       => 'menu-dashboard',
				'icon'	   => 'home',
				'name'	   => $this->language->get('text_home'),
				'href'     => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true),
				'children' => array()
			);

			// Sales (Продажи) — parent with Orders, Returns, Vouchers
			$sales_children = array();

			// Pending orders count (exclude completed and fraud)
			$pending_orders = 0;
			if ($this->user->hasPermission('access', 'sale/order')) {
				$this->load->model('sale/order');
				$exclude_statuses = (array)$this->config->get('config_complete_status');
				$fraud_status = (int)$this->config->get('config_fraud_status_id');
				if ($fraud_status) {
					$exclude_statuses[] = $fraud_status;
				}
				$pending_orders = (int)$this->model_sale_order->getTotalOrdersExcludingStatuses($exclude_statuses, true);
			}

			// Abandoned carts count (unrecovered checkout carts)
			$pending_abandoned = 0;
			if ($this->user->hasPermission('access', 'sale/order')) {
				try {
					$this->load->model('extension/module/dockercart_checkout');
					$pending_abandoned = (int)$this->model_extension_module_dockercart_checkout->getTotalAbandonedCarts();
				} catch (\Exception $e) {
					// Table may not exist yet (module not installed)
					$pending_abandoned = 0;
				}
			}

			// Pending returns count (exclude completed)
			$pending_returns = 0;
			if ($this->user->hasPermission('access', 'sale/return')) {
				$this->load->model('sale/return');
				$pending_returns = (int)$this->model_sale_return->getTotalReturnsExcludingStatuses(array(3));
			}

			// Pending reviews count (awaiting publication)
			$pending_reviews = 0;
			if ($this->user->hasPermission('access', 'catalog/review')) {
				$this->load->model('catalog/review');
				$pending_reviews = (int)$this->model_catalog_review->getTotalReviewsAwaitingApproval();
			}

			if ($this->user->hasPermission('access', 'sale/order')) {
				$sales_children[] = array(
					'name'	   => $this->language->get('text_order'),
					'href'     => $this->url->link('sale/order', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'receipt',
					'badge'    => $pending_orders,
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'sale/return')) {
				$sales_children[] = array(
					'name'	   => $this->language->get('text_return'),
					'href'     => $this->url->link('sale/return', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'rotate-ccw',
					'badge'    => $pending_returns,
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'catalog/review')) {
				$sales_children[] = array(
					'name'	   => $this->language->get('text_review'),
					'href'     => $this->url->link('catalog/review', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'message-square',
					'badge'    => $pending_reviews,
					'children' => array()
				);
			}

			// Voucher
			$voucher = array();

			if ($this->user->hasPermission('access', 'sale/voucher')) {
				$voucher[] = array(
					'name'	   => $this->language->get('text_voucher'),
					'href'     => $this->url->link('sale/voucher', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'ticket',
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'sale/voucher_theme')) {
				$voucher[] = array(
					'name'	   => $this->language->get('text_voucher_theme'),
					'href'     => $this->url->link('sale/voucher_theme', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'palette',
					'children' => array()
				);
			}

			if ($voucher) {
				$sales_children[] = array(
					'name'	   => $this->language->get('text_voucher'),
					'href'     => '',
					'icon'	   => 'gift',
					'children' => $voucher
				);
			}

			if ($sales_children) {
				$data['menus'][] = array(
					'id'       => 'menu-sale',
					'icon'	   => 'shopping-cart',
					'name'	   => $this->language->get('text_sale'),
					'href'     => '',
					'badge'    => $pending_orders + $pending_returns + $pending_reviews,
					'children' => $sales_children
				);
			}

			// Catalog
			$catalog = array();

		if ($this->user->hasPermission('access', 'catalog/category')) {
			$catalog[] = array(
				'name'	   => $this->language->get('text_category'),
				'href'     => $this->url->link('catalog/category', 'user_token=' . $this->session->data['user_token'], true),
				'icon'	   => 'folder-tree',
				'children' => array()
			);
		}

		if ($this->user->hasPermission('access', 'catalog/product')) {
			$catalog[] = array(
				'name'	   => $this->language->get('text_product'),
				'href'     => $this->url->link('catalog/product', 'user_token=' . $this->session->data['user_token'], true),
				'icon'	   => 'package',
				'children' => array()
			);
		}

			// Attributes
			$attribute = array();

			if ($this->user->hasPermission('access', 'catalog/attribute')) {
				$attribute[] = array(
					'name'     => $this->language->get('text_attribute'),
					'href'     => $this->url->link('catalog/attribute', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'hash',
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'catalog/attribute_group')) {
				$attribute[] = array(
					'name'	   => $this->language->get('text_attribute_group'),
					'href'     => $this->url->link('catalog/attribute_group', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'folder-open',
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'catalog/attribute_set')) {
				$attribute[] = array(
					'name'	   => $this->language->get('text_attribute_set'),
					'href'     => $this->url->link('catalog/attribute_set', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'layers-2',
					'children' => array()
				);
			}

			if ($attribute) {
				$catalog[] = array(
					'name'	   => $this->language->get('text_attribute'),
					'href'     => '',
					'icon'	   => 'layers',
					'children' => $attribute
				);
			}

			// Options
			$option = array();

			if ($this->user->hasPermission('access', 'catalog/option')) {
				$option[] = array(
					'name'     => $this->language->get('text_option'),
					'href'     => $this->url->link('catalog/option', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'sliders-horizontal',
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'catalog/option_set')) {
				$option[] = array(
					'name'	   => $this->language->get('text_option_set'),
					'href'     => $this->url->link('catalog/option_set', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'layers-2',
					'children' => array()
				);
			}

			if ($option) {
				$catalog[] = array(
					'name'	   => $this->language->get('text_option'),
					'href'     => '',
					'icon'	   => 'sliders-horizontal',
					'children' => $option
				);
			}

			if ($this->user->hasPermission('access', 'catalog/manufacturer')) {
				$catalog[] = array(
					'name'	   => $this->language->get('text_manufacturer'),
					'href'     => $this->url->link('catalog/manufacturer', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'factory',
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'catalog/download')) {
				$catalog[] = array(
					'name'	   => $this->language->get('text_download'),
					'href'     => $this->url->link('catalog/download', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'download',
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'catalog/information')) {
				$catalog[] = array(
					'name'	   => $this->language->get('text_information'),
					'href'     => $this->url->link('catalog/information', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'file-text',
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'design/seo_url')) {
				$catalog[] = array(
					'name'	   => $this->language->get('text_seo_url'),
					'href'     => $this->url->link('design/seo_url', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'link',
					'children' => array()
				);
			}

			// Import (populated by events)
			$catalog[] = array(
				'name'     => $this->language->get('text_import'),
				'href'     => '',
				'icon'	   => 'upload',
				'children' => array()
			);

			// Feeds
			$feeds = array();
			$this->load->model('setting/extension');
			$feed_extensions = $this->model_setting_extension->getInstalled('feed');

			foreach ($feed_extensions as $extension) {
				if ($this->user->hasPermission('access', 'extension/feed/' . $extension)) {
					$this->load->language('extension/feed/' . $extension, 'extension');
					$feeds[] = array(
						'name'     => $this->language->get('extension')->get('heading_title'),
						'href'     => $this->url->link('extension/feed/' . $extension, 'user_token=' . $this->session->data['user_token'], true),
						'children' => array()
					);
				}
			}

			if ($feeds) {
				$catalog[] = array(
					'name'     => $this->language->get('text_feed'),
					'href'     => '',
					'icon'	   => 'rss',
					'children' => $feeds
				);
			}

			if ($catalog) {
				$data['menus'][] = array(
					'id'       => 'menu-catalog',
					'icon'	   => 'tags',
					'name'	   => $this->language->get('text_catalog'),
					'href'     => '',
					'children' => $catalog
				);
			}

			// Customer
			$customer = array();

			if ($this->user->hasPermission('access', 'customer/customer')) {
				$customer[] = array(
					'name'	   => $this->language->get('text_customer'),
					'href'     => $this->url->link('customer/customer', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'user',
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'customer/customer_group')) {
				$customer[] = array(
					'name'	   => $this->language->get('text_customer_group'),
					'href'     => $this->url->link('customer/customer_group', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'users',
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'customer/customer_approval')) {
				$customer[] = array(
					'name'	   => $this->language->get('text_customer_approval'),
					'href'     => $this->url->link('customer/customer_approval', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'user-check',
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'customer/custom_field')) {
				$customer[] = array(
					'name'	   => $this->language->get('text_custom_field'),
					'href'     => $this->url->link('customer/custom_field', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'text',
					'children' => array()
				);
			}

			if ($customer) {
				$data['menus'][] = array(
					'id'       => 'menu-customer',
					'icon'	   => 'users',
					'name'	   => $this->language->get('text_customer'),
					'href'     => '',
					'children' => $customer
				);
			}

			// Extension
			$marketplace = array();

			// Installed add-ons with available updates (green badge, cache-only — never blocks on network)
			$extension_updates = 0;

			if ($this->user->hasPermission('access', 'extension/store') && is_file(DIR_SYSTEM . 'library/dockercart/extension_store.php')) {
				try {
					$extension_store = new DockercartExtensionStore($this->registry);
					$extension_updates = $extension_store->countAvailableUpdates();
				} catch (\Throwable $e) {
					$extension_updates = 0;
				}
			}

			if ($this->user->hasPermission('access', 'extension/store')) {
				$marketplace[] = array(
					'name'	       => $this->language->get('text_extensions_store'),
					'href'         => $this->url->link('extension/store', 'user_token=' . $this->session->data['user_token'], true),
					'icon'         => 'boxes',
					'badge'        => $extension_updates,
					'badge_class'  => 'badge-success',
					'children'     => array()
				);
			}

			if ($this->user->hasPermission('access', 'marketplace/installer')) {
				$marketplace[] = array(
					'name'	   => $this->language->get('text_installer'),
					'href'     => $this->url->link('marketplace/installer', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'download',
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'marketplace/extension')) {
				$marketplace[] = array(
					'name'	   => $this->language->get('text_extension'),
					'href'     => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'component',
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'marketplace/modification')) {
				$marketplace[] = array(
					'name'	   => $this->language->get('text_modification'),
					'href'     => $this->url->link('marketplace/modification', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'refresh-cw',
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'marketplace/event')) {
				$marketplace[] = array(
					'name'	   => $this->language->get('text_event'),
					'href'     => $this->url->link('marketplace/event', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'zap',
					'children' => array()
				);
			}

			if ($marketplace) {
				$data['menus'][] = array(
					'id'          => 'menu-extension',
					'icon'	      => 'puzzle',
					'name'	      => $this->language->get('text_extension'),
					'href'        => '',
					'badge'       => $extension_updates,
					'badge_class' => 'badge-success',
					'children'    => $marketplace
				);
			}

			// Warehouses (Склады)
			$warehouse_children = array();

			if ($this->user->hasPermission('access', 'warehouse/warehouse')) {
				$warehouse_children[] = array(
					'name'     => $this->language->get('text_warehouse_warehouses'),
					'href'     => $this->url->link('warehouse/warehouse', 'user_token=' . $this->session->data['user_token'], true),
					'icon'     => 'building-2',
					'children' => array()
				);
			}
			if ($this->user->hasPermission('access', 'warehouse/stock')) {
				$warehouse_children[] = array(
					'name'     => $this->language->get('text_warehouse_stock'),
					'href'     => $this->url->link('warehouse/stock', 'user_token=' . $this->session->data['user_token'], true),
					'icon'     => 'boxes',
					'children' => array()
				);
			}
			if ($this->user->hasPermission('access', 'warehouse/movement')) {
				$warehouse_children[] = array(
					'name'     => $this->language->get('text_warehouse_movement'),
					'href'     => $this->url->link('warehouse/movement', 'user_token=' . $this->session->data['user_token'], true),
					'icon'     => 'arrow-right-left',
					'children' => array()
				);
			}
			if ($this->user->hasPermission('access', 'warehouse/transfer')) {
				$warehouse_children[] = array(
					'name'     => $this->language->get('text_warehouse_transfer'),
					'href'     => $this->url->link('warehouse/transfer', 'user_token=' . $this->session->data['user_token'], true),
					'icon'     => 'move-horizontal',
					'children' => array()
				);
			}
			if ($this->user->hasPermission('access', 'warehouse/supplier_orders')) {
				$warehouse_children[] = array(
					'name'     => $this->language->get('text_warehouse_supplier'),
					'href'     => $this->url->link('warehouse/supplier_orders', 'user_token=' . $this->session->data['user_token'], true),
					'icon'     => 'truck',
					'children' => array()
				);
			}

			if ($warehouse_children) {
				$data['menus'][] = array(
					'id'       => 'menu-warehouse',
					'icon'     => 'warehouse',
					'name'     => $this->language->get('text_warehouse'),
					'href'     => '',
					'children' => $warehouse_children
				);
			}

			// Design
			$design = array();

			if ($this->user->hasPermission('access', 'design/layout')) {
				$design[] = array(
					'name'	   => $this->language->get('text_layout'),
					'href'     => $this->url->link('design/layout', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'layout-grid',
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'design/landing')) {
				$design[] = array(
					'name'	   => $this->language->get('text_landing'),
					'href'     => $this->url->link('design/landing', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'layout-template',
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'design/banner')) {
				$design[] = array(
					'name'	   => $this->language->get('text_banner'),
					'href'     => $this->url->link('design/banner', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'image',
					'children' => array()
				);
			}

			if ($design) {
				$data['menus'][] = array(
					'id'       => 'menu-design',
					'icon'	   => 'monitor',
					'name'	   => $this->language->get('text_design'),
					'href'     => '',
					'children' => $design
				);
			}

			// Marketing
			$marketing = array();

			if ($this->user->hasPermission('access', 'marketing/marketing')) {
				$marketing[] = array(
					'name'	   => $this->language->get('text_campaigns'),
					'href'     => $this->url->link('marketing/marketing', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'megaphone',
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'marketing/coupon')) {
				$marketing[] = array(
					'name'	   => $this->language->get('text_coupon'),
					'href'     => $this->url->link('marketing/coupon', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'tag',
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'marketing/holiday_sale')) {
				$marketing[] = array(
					'name'	   => $this->language->get('text_holiday_sale'),
					'href'     => $this->url->link('marketing/holiday_sale', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'party-popper',
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'marketing/contact')) {
				$marketing[] = array(
					'name'	   => $this->language->get('text_contact'),
					'href'     => $this->url->link('marketing/contact', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'mail',
					'children' => array()
				);
			}

			// Carts submenu (abandoned carts + conversion statistics)
			if ($this->user->hasPermission('access', 'sale/order')) {
				$carts = array();

				$carts[] = array(
					'name'	   => $this->language->get('text_abandoned_cart'),
					'href'     => $this->url->link('sale/order_abandoned', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'shopping-basket',
					'badge'    => $pending_abandoned,
					'children' => array()
				);

				$carts[] = array(
					'name'	   => $this->language->get('text_abandoned_stats'),
					'href'     => $this->url->link('marketing/abandoned_stats', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'chart-column',
					'children' => array()
				);

				$marketing[] = array(
					'name'	   => $this->language->get('text_carts'),
					'href'     => '',
					'icon'	   => 'shopping-cart',
					'children' => $carts
				);
			}

			if ($marketing) {
				$data['menus'][] = array(
					'id'       => 'menu-marketing',
					'icon'	   => 'share-2',
					'name'	   => $this->language->get('text_marketing'),
					'href'     => '',
					'children' => $marketing
				);
			}

			// Analytics
			if ($this->user->hasPermission('access', 'report/report')) {
				$data['menus'][] = array(
					'id'       => 'menu-report',
					'icon'	   => 'bar-chart-3',
					'name'	   => $this->language->get('text_analytics'),
					'href'     => $this->url->link('report/report', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			// System
			$system = array();

			// Store settings
			if ($this->user->hasPermission('access', 'setting/setting')) {
				$system[] = array(
					'name'	   => $this->language->get('text_setting'),
					'href'     => $this->url->link('setting/store', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'store',
					'children' => array()
				);
			}

			// Theme settings (installed dockercart_theme module)
			if (in_array('dockercart_theme', $this->model_setting_extension->getInstalled('module'), true) && $this->user->hasPermission('access', 'extension/module/dockercart_theme')) {
				$system[] = array(
					'name'	   => $this->language->get('text_theme_settings'),
					'href'     => $this->url->link('extension/module/dockercart_theme', 'user_token=' . $this->session->data['user_token'], true),
					'icon'	   => 'palette',
					'children' => array()
				);
			}

			// Indexing (robots.txt)
			if ($this->user->hasPermission('access', 'setting/indexing')) {
				$system[] = array(
					'id'       => 'menu-indexing',
					'icon'	   => 'globe',
					'name'	   => $this->language->get('text_indexing'),
					'href'     => $this->url->link('setting/indexing', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			// API (keys, request journal, Swagger docs)
			$api = array();

			if ($this->user->hasPermission('access', 'setting/api_key')) {
				$api[] = array(
					'name'	   => $this->language->get('text_api_keys'),
					'href'     => $this->url->link('setting/api_key', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'setting/api_log')) {
				$api[] = array(
					'name'	   => $this->language->get('text_api_log'),
					'href'     => $this->url->link('setting/api_log', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			// Webhooks (subscriptions + delivery journal)
			if ($this->user->hasPermission('access', 'setting/webhook')) {
				$api[] = array(
					'name'	   => $this->language->get('text_webhooks'),
					'href'     => $this->url->link('setting/webhook', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'setting/webhook_log')) {
				$api[] = array(
					'name'	   => $this->language->get('text_webhook_log'),
					'href'     => $this->url->link('setting/webhook_log', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'setting/api_docs')) {
				$api[] = array(
					'name'	   => $this->language->get('text_api_docs'),
					'href'     => $this->url->link('setting/api_docs', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($api) {
				$system[] = array(
					'id'       => 'menu-api',
					'icon'	   => 'key-round',
					'name'	   => $this->language->get('text_api'),
					'href'     => '',
					'children' => $api
				);
			}
		// Order flow (moved out of References -> Orders into System -> Settings)
		if ($this->user->hasPermission('access', 'sale/order')) {
			$system[] = array(
				'name'	   => $this->language->get('text_order_flow'),
				'href'     => $this->url->link('sale/order_flow', 'user_token=' . $this->session->data['user_token'], true),
				'icon'	   => 'workflow',
				'children' => array()
			);
		}

		// Users
			$user = array();

			if ($this->user->hasPermission('access', 'user/user')) {
				$user[] = array(
					'name'	   => $this->language->get('text_users'),
					'href'     => $this->url->link('user/user', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'user/user_permission')) {
				$user[] = array(
					'name'	   => $this->language->get('text_user_group'),
					'href'     => $this->url->link('user/user_permission', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($user) {
				$system[] = array(
					'name'	   => $this->language->get('text_users'),
					'href'     => '',
					'icon'	   => 'shield',
					'children' => $user
				);
			}

			// Localisation
			$localisation = array();

			if ($this->user->hasPermission('access', 'localisation/language')) {
				$localisation[] = array(
					'name'	   => $this->language->get('text_language'),
					'href'     => $this->url->link('localisation/language', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'localisation/currency')) {
				$localisation[] = array(
					'name'	   => $this->language->get('text_currency'),
					'href'     => $this->url->link('localisation/currency', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'localisation/order_status')) {
				$localisation[] = array(
					'name'	   => $this->language->get('text_order_status'),
					'href'     => $this->url->link('localisation/order_status', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			// Returns
			$return = array();

			if ($this->user->hasPermission('access', 'localisation/return_status')) {
				$return[] = array(
					'name'	   => $this->language->get('text_return_status'),
					'href'     => $this->url->link('localisation/return_status', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'localisation/return_action')) {
				$return[] = array(
					'name'	   => $this->language->get('text_return_action'),
					'href'     => $this->url->link('localisation/return_action', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'localisation/return_reason')) {
				$return[] = array(
					'name'	   => $this->language->get('text_return_reason'),
					'href'     => $this->url->link('localisation/return_reason', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($return) {
				$localisation[] = array(
					'name'	   => $this->language->get('text_return'),
					'href'     => '',
					'children' => $return
				);
			}

			if ($this->user->hasPermission('access', 'localisation/country')) {
				$localisation[] = array(
					'name'	   => $this->language->get('text_country'),
					'href'     => $this->url->link('localisation/country', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'localisation/zone')) {
				$localisation[] = array(
					'name'	   => $this->language->get('text_zone'),
					'href'     => $this->url->link('localisation/zone', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'localisation/geo_zone')) {
				$localisation[] = array(
					'name'	   => $this->language->get('text_geo_zone'),
					'href'     => $this->url->link('localisation/geo_zone', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			// Tax
			$tax = array();

			if ($this->user->hasPermission('access', 'localisation/tax_class')) {
				$tax[] = array(
					'name'	   => $this->language->get('text_tax_class'),
					'href'     => $this->url->link('localisation/tax_class', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'localisation/tax_rate')) {
				$tax[] = array(
					'name'	   => $this->language->get('text_tax_rate'),
					'href'     => $this->url->link('localisation/tax_rate', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($tax) {
				$localisation[] = array(
					'name'	   => $this->language->get('text_tax'),
					'href'     => '',
					'children' => $tax
				);
			}

			if ($this->user->hasPermission('access', 'localisation/length_class')) {
				$localisation[] = array(
					'name'	   => $this->language->get('text_length_class'),
					'href'     => $this->url->link('localisation/length_class', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'localisation/weight_class')) {
				$localisation[] = array(
					'name'	   => $this->language->get('text_weight_class'),
					'href'     => $this->url->link('localisation/weight_class', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($localisation) {
				$system[] = array(
					'name'	   => $this->language->get('text_localisation'),
					'href'     => '',
					'icon'	   => 'book-open',
					'children' => $localisation
				);
			}

			// Tools
			$maintenance = array();

			if ($this->user->hasPermission('access', 'tool/backup')) {
				$maintenance[] = array(
					'name'	   => $this->language->get('text_backup'),
					'href'     => $this->url->link('tool/backup', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'tool/upload')) {
				$maintenance[] = array(
					'name'	   => $this->language->get('text_upload'),
					'href'     => $this->url->link('tool/upload', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'tool/log')) {
				$maintenance[] = array(
					'name'	   => $this->language->get('text_log'),
					'href'     => $this->url->link('tool/log', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($maintenance) {
				$system[] = array(
					'id'       => 'menu-maintenance',
					'icon'	   => 'wrench',
					'name'	   => $this->language->get('text_maintenance'),
					'href'     => '',
					'children' => $maintenance
				);
			}

			// Scheduler
			if ($this->user->hasPermission('access', 'tool/dockercart_scheduler')) {
				$system[] = array(
					'id'       => 'menu-scheduler',
					'icon'	   => 'clock',
					'name'	   => $this->language->get('text_scheduler'),
					'href'     => $this->url->link('tool/dockercart_scheduler', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($this->user->hasPermission('access', 'tool/update')) {
				$system[] = array(
					'id'       => 'menu-update',
					'icon'	   => 'download',
					'name'	   => $this->language->get('text_update'),
					'href'     => $this->url->link('tool/update', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			// Recycle Bin
			if ($this->user->hasPermission('access', 'tool/recycle_bin')) {
				$system[] = array(
					'id'       => 'menu-recycle-bin',
					'icon'	   => 'trash-2',
					'name'	   => $this->language->get('text_recycle_bin'),
					'href'     => $this->url->link('tool/recycle_bin', 'user_token=' . $this->session->data['user_token'], true),
					'children' => array()
				);
			}

			if ($system) {
				$data['menus'][] = array(
					'id'       => 'menu-system',
					'icon'	   => 'settings',
					'name'	   => $this->language->get('text_system'),
					'href'     => '',
					'children' => $system
				);
			}

			// Stats
			if ($this->user->hasPermission('access', 'report/report')) {
				$cache_key = 'sidebar_stats';
				$cached = $this->cache->get($cache_key);

				if ($cached !== false) {
					$data['complete_status'] = $cached['complete_status'];
					$data['processing_status'] = $cached['processing_status'];
					$data['pending_status'] = $cached['pending_status'] ?? 0;
					$data['other_status'] = $cached['other_status'];
					$data['statistics_status'] = true;
				} else {
					$order_total = (float)$this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "order` WHERE order_status_id > '0'")->row['total'];

					$config_complete_status = (array)$this->config->get('config_complete_status');
					$config_processing_status = (array)$this->config->get('config_processing_status');
					$config_pending_status = (int)$this->config->get('config_order_status_id');

					if ($order_total) {
						$complete_total = 0;
						if ($config_complete_status) {
							$completeimplode = array();
							foreach ($config_complete_status as $status_id) {
								$completeimplode[] = "'" . (int)$status_id . "'";
							}
							$complete_total = (float)$this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "order` WHERE order_status_id IN(" . implode(',', $completeimplode) . ")")->row['total'];
						}

						$processing_total = 0;
						if ($config_processing_status) {
							$processingimplode = array();
							foreach ($config_processing_status as $status_id) {
								$processingimplode[] = "'" . (int)$status_id . "'";
							}
							$processing_total = (float)$this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "order` WHERE order_status_id IN(" . implode(',', $processingimplode) . ")")->row['total'];
						}

						$pending_total = 0;
						if ($config_pending_status) {
							$pending_total = (float)$this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "order` WHERE order_status_id = '" . $config_pending_status . "'")->row['total'];
						}

						$other_total = $order_total - $complete_total - $processing_total - $pending_total;

						$data['complete_status'] = round(($complete_total / $order_total) * 100);
						$data['processing_status'] = round(($processing_total / $order_total) * 100);
						$data['pending_status'] = round(($pending_total / $order_total) * 100);
						$data['other_status'] = max(0, round(($other_total / $order_total) * 100));
					} else {
						$data['complete_status'] = 0;
						$data['processing_status'] = 0;
						$data['pending_status'] = 0;
						$data['other_status'] = 0;
					}

					$this->cache->set($cache_key, array(
						'complete_status' => $data['complete_status'],
						'processing_status' => $data['processing_status'],
						'pending_status' => $data['pending_status'],
						'other_status' => $data['other_status']
					), 300);

					$data['statistics_status'] = true;
				}
			} else {
				$data['statistics_status'] = false;
			}

			return $this->load->view('common/column_left', $data);
		}
	}
}
