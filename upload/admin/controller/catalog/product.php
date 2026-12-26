<?php
class ControllerCatalogProduct extends Controller {
	private $error = array();

	/**
	 * Hard allowlist of formats accepted as product files.
	 *
	 * Product files are public downloads (instructions, datasheets, ...), so
	 * only document, raster image, archive and drawing formats are accepted.
	 * Scripts, executables, HTML/SVG/XML and other active content are rejected
	 * even when an administrator adds them to config_file_ext_allowed — that
	 * global list is intentionally NOT used here.
	 */
	private const PRODUCT_FILE_EXTENSIONS = array(
		'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf', 'txt', 'csv',
		'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'tif', 'tiff',
		'zip', 'rar', '7z',
		'dwg', 'dxf', 'eps', 'ai', 'psd',
	);

	/**
	 * Extensions whose payload is legitimately plain text. A text/* payload
	 * under any other extension is treated as a renamed script and rejected.
	 */
	private const PRODUCT_FILE_TEXT_EXTENSIONS = array('txt', 'csv', 'rtf', 'dxf');

	/**
	 * Active-content extensions that must never be accepted, as a second line
	 * of defence behind the allowlist.
	 */
	private const PRODUCT_FILE_DANGEROUS_EXTENSIONS = array(
		'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phar', 'phps',
		'pl', 'py', 'rb', 'sh', 'bash', 'zsh', 'cgi', 'fcgi', 'exe', 'dll', 'com',
		'bat', 'cmd', 'msi', 'cab', 'scr', 'vbs', 'vbe', 'wsf', 'wsh',
		'js', 'mjs', 'cjs', 'html', 'htm', 'xhtml', 'svg', 'svgz', 'xml', 'xsl', 'xslt',
		'jsp', 'asp', 'aspx', 'jar', 'class', 'so', 'dylib',
		'htaccess', 'ini', 'lnk', 'ps1', 'psd1', 'psm1', 'apk', 'deb', 'rpm', 'app', 'dmg', 'iso',
	);

	/**
	 * MIME types detected from the payload (never from the client) that always
	 * mean active content.
	 */
	private const PRODUCT_FILE_DANGEROUS_MIME = array(
		'text/x-php', 'application/x-php', 'application/x-httpd-php', 'application/x-httpd-php-source',
		'text/html', 'application/xhtml+xml', 'image/svg+xml', 'application/javascript', 'text/javascript',
		'application/x-sh', 'application/x-shellscript', 'application/x-executable', 'application/x-dosexec',
		'application/x-msdownload', 'application/x-msdos-program', 'application/vnd.microsoft.portable-executable',
		'application/x-ms-shortcut', 'text/x-python', 'text/x-ruby', 'text/x-perl',
	);

	public function index() {
		$this->load->language('catalog/product');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('catalog/product');

		$this->getList();
	}

	public function add() {
		$this->load->language('catalog/product');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('catalog/product');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validateForm()) {
			// Auto-detect video from unified fields (no selector)
			$video_youtube = !empty($this->request->post['video_youtube']) ? $this->request->post['video_youtube'] : '';
			$video_mp4 = !empty($this->request->post['video_mp4']) ? $this->request->post['video_mp4'] : '';

			if (!empty($video_youtube)) {
				$this->request->post['video_type'] = 'youtube';
				$this->request->post['video'] = $this->extractYouTubeId($video_youtube);
			} elseif (!empty($video_mp4)) {
				$this->request->post['video_type'] = 'mp4';
				$this->request->post['video'] = $video_mp4;
			} else {
				$this->request->post['video_type'] = '';
				$this->request->post['video'] = '';
			}

			// Convert flat video fields to product_video array format
			if (!empty($this->request->post['video_type']) && !empty($this->request->post['video'])) {
				$this->request->post['product_video'] = array(
					array(
						'video_type'  => $this->request->post['video_type'],
						'video'       => $this->request->post['video'],
						'language_id' => '',
						'sort_order'  => 0
					)
				);
			}

			$product_id = $this->model_catalog_product->addProduct($this->request->post);

			if (!empty($this->request->post['product_bundle']) && is_array($this->request->post['product_bundle'])) {
				$this->load->model('catalog/product_bundle');

				$product_store = !empty($this->request->post['product_store']) ? array_map('intval', $this->request->post['product_store']) : array(0);

				foreach ($this->request->post['product_bundle'] as $bundle_entry) {
					if (empty($bundle_entry['bundle_product_ids']) || empty($bundle_entry['discount_value'])) {
						continue;
					}

					$all_products = $this->buildBundleLines((int)$product_id, explode(',', (string)$bundle_entry['bundle_product_ids']));

					if (count($all_products) < 2) {
						continue;
					}

					if (!empty($this->model_catalog_product_bundle->findConfigurableWithoutVariant($all_products))) {
						continue;
					}

					$data = array(
						'name'            => '',
						'discount_type'   => !empty($bundle_entry['discount_type']) ? $bundle_entry['discount_type'] : 'percentage',
						'discount_value'  => (float) $bundle_entry['discount_value'],
						'date_start'      => !empty($bundle_entry['date_start']) ? $bundle_entry['date_start'] : '0000-00-00',
						'date_end'        => !empty($bundle_entry['date_end']) ? $bundle_entry['date_end'] : '0000-00-00',
						'status'          => 1,
						'sort_order'      => 0,
						'auto_renew'      => !empty($bundle_entry['auto_renew']),
						'bundle_product'  => $all_products,
						'bundle_store'    => $product_store
					);

					if (empty($data['date_start'])) {
						$data['date_start'] = '0000-00-00';
					}

					if (empty($data['date_end'])) {
						$data['date_end'] = '0000-00-00';
					}

					$this->model_catalog_product_bundle->addBundle($data);
				}
			}

			$this->session->data['success'] = $this->language->get('text_success');

			$url = '';

			if (isset($this->request->get['filter_name'])) {
				$url .= '&filter_name=' . urlencode(html_entity_decode($this->request->get['filter_name'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['filter_model'])) {
				$url .= '&filter_model=' . urlencode(html_entity_decode($this->request->get['filter_model'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['filter_sku'])) {
				$url .= '&filter_sku=' . urlencode(html_entity_decode($this->request->get['filter_sku'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['filter_search'])) {
				$url .= '&filter_search=' . urlencode(html_entity_decode($this->request->get['filter_search'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['filter_quantity_min'])) {
				$url .= '&filter_quantity_min=' . $this->request->get['filter_quantity_min'];
			}

			if (isset($this->request->get['filter_quantity_max'])) {
				$url .= '&filter_quantity_max=' . $this->request->get['filter_quantity_max'];
			}

			if (isset($this->request->get['filter_status'])) {
				$url .= '&filter_status=' . $this->request->get['filter_status'];
			}

			if (isset($this->request->get['filter_manufacturer'])) {
				$url .= '&filter_manufacturer=' . urlencode(html_entity_decode($this->request->get['filter_manufacturer'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['filter_category'])) {
				$url .= '&filter_category=' . urlencode(html_entity_decode($this->request->get['filter_category'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['sort'])) {
				$url .= '&sort=' . $this->request->get['sort'];
			}

			if (isset($this->request->get['order'])) {
				$url .= '&order=' . $this->request->get['order'];
			}

			if (isset($this->request->get['page'])) {
				$url .= '&page=' . $this->request->get['page'];
			}

			$this->response->redirect($this->url->link('catalog/product', 'user_token=' . $this->session->data['user_token'] . $url, true));
		}

		$this->getForm();
	}

	public function edit() {
		$this->load->language('catalog/product');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('catalog/product');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validateForm()) {
			// Auto-detect video from unified fields (no selector)
			$video_youtube = !empty($this->request->post['video_youtube']) ? $this->request->post['video_youtube'] : '';
			$video_mp4 = !empty($this->request->post['video_mp4']) ? $this->request->post['video_mp4'] : '';

			if (!empty($video_youtube)) {
				$this->request->post['video_type'] = 'youtube';
				$this->request->post['video'] = $this->extractYouTubeId($video_youtube);
			} elseif (!empty($video_mp4)) {
				$this->request->post['video_type'] = 'mp4';
				$this->request->post['video'] = $video_mp4;
			} else {
				$this->request->post['video_type'] = '';
				$this->request->post['video'] = '';
			}

			// Convert flat video fields to product_video array format
			if (!empty($this->request->post['video_type']) && !empty($this->request->post['video'])) {
				$this->request->post['product_video'] = array(
					array(
						'video_type'  => $this->request->post['video_type'],
						'video'       => $this->request->post['video'],
						'language_id' => '',
						'sort_order'  => 0
					)
				);
			}

			$this->model_catalog_product->editProduct($this->request->get['product_id'], $this->request->post);

			$this->load->model('catalog/product_bundle');

			$current_product_id = (int) $this->request->get['product_id'];
			$product_store = !empty($this->request->post['product_store']) ? array_map('intval', $this->request->post['product_store']) : array(0);
			$submitted_bundle_ids = array();

			if (!empty($this->request->post['product_bundle']) && is_array($this->request->post['product_bundle'])) {
				foreach ($this->request->post['product_bundle'] as $bundle_entry) {
					if (empty($bundle_entry['bundle_product_ids']) || empty($bundle_entry['discount_value'])) {
						continue;
					}

					$all_products = $this->buildBundleLines($current_product_id, explode(',', (string)$bundle_entry['bundle_product_ids']));

					if (count($all_products) < 2) {
						continue;
					}

					if (!empty($this->model_catalog_product_bundle->findConfigurableWithoutVariant($all_products))) {
						continue;
					}

					$data = array(
						'name'            => '',
						'discount_type'   => !empty($bundle_entry['discount_type']) ? $bundle_entry['discount_type'] : 'percentage',
						'discount_value'  => (float) $bundle_entry['discount_value'],
						'date_start'      => !empty($bundle_entry['date_start']) ? $bundle_entry['date_start'] : '0000-00-00',
						'date_end'        => !empty($bundle_entry['date_end']) ? $bundle_entry['date_end'] : '0000-00-00',
						'status'          => 1,
						'sort_order'      => 0,
						'auto_renew'      => !empty($bundle_entry['auto_renew']),
						'bundle_product'  => $all_products,
						'bundle_store'    => $product_store
					);

					if (empty($data['date_start'])) {
						$data['date_start'] = '0000-00-00';
					}

					if (empty($data['date_end'])) {
						$data['date_end'] = '0000-00-00';
					}

					$bundle_id = !empty($bundle_entry['bundle_id']) ? (int) $bundle_entry['bundle_id'] : 0;

					if ($bundle_id) {
						$this->model_catalog_product_bundle->editBundle($bundle_id, $data);
						$submitted_bundle_ids[] = $bundle_id;
					} else {
						$this->model_catalog_product_bundle->addBundle($data);
					}
				}
			}

			$existing_bundles = $this->model_catalog_product_bundle->getBundlesByProduct($current_product_id);

			foreach ($existing_bundles as $eb) {
				if (!in_array((int) $eb['bundle_id'], $submitted_bundle_ids)) {
					$this->model_catalog_product_bundle->deleteBundle((int) $eb['bundle_id']);
				}
			}

			$this->session->data['success'] = $this->language->get('text_success');

			$url = '';

			if (isset($this->request->get['filter_name'])) {
				$url .= '&filter_name=' . urlencode(html_entity_decode($this->request->get['filter_name'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['filter_model'])) {
				$url .= '&filter_model=' . urlencode(html_entity_decode($this->request->get['filter_model'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['filter_sku'])) {
				$url .= '&filter_sku=' . urlencode(html_entity_decode($this->request->get['filter_sku'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['filter_search'])) {
				$url .= '&filter_search=' . urlencode(html_entity_decode($this->request->get['filter_search'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['filter_quantity_min'])) {
				$url .= '&filter_quantity_min=' . $this->request->get['filter_quantity_min'];
			}

			if (isset($this->request->get['filter_quantity_max'])) {
				$url .= '&filter_quantity_max=' . $this->request->get['filter_quantity_max'];
			}

			if (isset($this->request->get['filter_status'])) {
				$url .= '&filter_status=' . $this->request->get['filter_status'];
			}

			if (isset($this->request->get['filter_manufacturer'])) {
				$url .= '&filter_manufacturer=' . urlencode(html_entity_decode($this->request->get['filter_manufacturer'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['filter_category'])) {
				$url .= '&filter_category=' . urlencode(html_entity_decode($this->request->get['filter_category'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['sort'])) {
				$url .= '&sort=' . $this->request->get['sort'];
			}

			if (isset($this->request->get['order'])) {
				$url .= '&order=' . $this->request->get['order'];
			}

			if (isset($this->request->get['page'])) {
				$url .= '&page=' . $this->request->get['page'];
			}

			$this->response->redirect($this->url->link('catalog/product', 'user_token=' . $this->session->data['user_token'] . $url, true));
		}

		$this->getForm();
	}

	public function delete() {
		$this->load->language('catalog/product');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('catalog/product');

		$product_ids = [];

		if (isset($this->request->post['selected'])) {
			$product_ids = $this->request->post['selected'];
		} elseif (isset($this->request->get['product_id'])) {
			$product_ids = [(int) $this->request->get['product_id']];
		}

		if ($product_ids && $this->validateDelete()) {
			foreach ($product_ids as $product_id) {
				$this->model_catalog_product->deleteProduct((int) $product_id);
			}

			$this->session->data['success'] = $this->language->get('text_success');

			$url = '';

			if (isset($this->request->get['filter_name'])) {
				$url .= '&filter_name=' . urlencode(html_entity_decode($this->request->get['filter_name'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['filter_model'])) {
				$url .= '&filter_model=' . urlencode(html_entity_decode($this->request->get['filter_model'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['filter_sku'])) {
				$url .= '&filter_sku=' . urlencode(html_entity_decode($this->request->get['filter_sku'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['filter_search'])) {
				$url .= '&filter_search=' . urlencode(html_entity_decode($this->request->get['filter_search'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['filter_quantity_min'])) {
				$url .= '&filter_quantity_min=' . $this->request->get['filter_quantity_min'];
			}

			if (isset($this->request->get['filter_quantity_max'])) {
				$url .= '&filter_quantity_max=' . $this->request->get['filter_quantity_max'];
			}

			if (isset($this->request->get['filter_status'])) {
				$url .= '&filter_status=' . $this->request->get['filter_status'];
			}

			if (isset($this->request->get['filter_manufacturer'])) {
				$url .= '&filter_manufacturer=' . urlencode(html_entity_decode($this->request->get['filter_manufacturer'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['filter_category'])) {
				$url .= '&filter_category=' . urlencode(html_entity_decode($this->request->get['filter_category'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['sort'])) {
				$url .= '&sort=' . $this->request->get['sort'];
			}

			if (isset($this->request->get['order'])) {
				$url .= '&order=' . $this->request->get['order'];
			}

			if (isset($this->request->get['page'])) {
				$url .= '&page=' . $this->request->get['page'];
			}

			$this->response->redirect($this->url->link('catalog/product', 'user_token=' . $this->session->data['user_token'] . $url, true));
		}

		$this->getList();
	}

	public function copy() {
		$this->load->language('catalog/product');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('catalog/product');

		$product_ids = [];

		if (isset($this->request->post['selected'])) {
			$product_ids = $this->request->post['selected'];
		} elseif (isset($this->request->get['product_id'])) {
			$product_ids = [(int) $this->request->get['product_id']];
		}

		if ($product_ids && $this->validateCopy()) {
			foreach ($product_ids as $product_id) {
				$this->model_catalog_product->copyProduct((int) $product_id);
			}

			$this->session->data['success'] = $this->language->get('text_success');

			$url = '';

			if (isset($this->request->get['filter_name'])) {
				$url .= '&filter_name=' . urlencode(html_entity_decode($this->request->get['filter_name'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['filter_model'])) {
				$url .= '&filter_model=' . urlencode(html_entity_decode($this->request->get['filter_model'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['filter_sku'])) {
				$url .= '&filter_sku=' . urlencode(html_entity_decode($this->request->get['filter_sku'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['filter_search'])) {
				$url .= '&filter_search=' . urlencode(html_entity_decode($this->request->get['filter_search'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['filter_quantity_min'])) {
				$url .= '&filter_quantity_min=' . $this->request->get['filter_quantity_min'];
			}

			if (isset($this->request->get['filter_quantity_max'])) {
				$url .= '&filter_quantity_max=' . $this->request->get['filter_quantity_max'];
			}

			if (isset($this->request->get['filter_status'])) {
				$url .= '&filter_status=' . $this->request->get['filter_status'];
			}

			if (isset($this->request->get['filter_manufacturer'])) {
				$url .= '&filter_manufacturer=' . urlencode(html_entity_decode($this->request->get['filter_manufacturer'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['filter_category'])) {
				$url .= '&filter_category=' . urlencode(html_entity_decode($this->request->get['filter_category'], ENT_QUOTES, 'UTF-8'));
			}

			if (isset($this->request->get['sort'])) {
				$url .= '&sort=' . $this->request->get['sort'];
			}

			if (isset($this->request->get['order'])) {
				$url .= '&order=' . $this->request->get['order'];
			}

			if (isset($this->request->get['page'])) {
				$url .= '&page=' . $this->request->get['page'];
			}

			$this->response->redirect($this->url->link('catalog/product', 'user_token=' . $this->session->data['user_token'] . $url, true));
		}

		$this->getList();
	}

	protected function getList() {
		$data['heading_title'] = $this->language->get('heading_title');
		if (isset($this->request->get['filter_name'])) {
			$filter_name = $this->request->get['filter_name'];
		} else {
			$filter_name = '';
		}

		if (isset($this->request->get['filter_model'])) {
			$filter_model = $this->request->get['filter_model'];
		} else {
			$filter_model = '';
		}

		if (isset($this->request->get['filter_quantity_min'])) {
			$filter_quantity_min = $this->request->get['filter_quantity_min'];
		} else {
			$filter_quantity_min = '';
		}

		if (isset($this->request->get['filter_quantity_max'])) {
			$filter_quantity_max = $this->request->get['filter_quantity_max'];
		} else {
			$filter_quantity_max = '';
		}

		if (isset($this->request->get['filter_status'])) {
			$filter_status = $this->request->get['filter_status'];
		} else {
			$filter_status = '';
		}

		if (isset($this->request->get['filter_sku'])) {
			$filter_sku = $this->request->get['filter_sku'];
		} else {
			$filter_sku = '';
		}

		if (isset($this->request->get['filter_search'])) {
			$filter_search = $this->request->get['filter_search'];
		} else {
			$filter_search = '';
		}

		if (isset($this->request->get['filter_manufacturer'])) {
			$filter_manufacturer = $this->request->get['filter_manufacturer'];
		} else {
			$filter_manufacturer = '';
		}

		if (isset($this->request->get['filter_category'])) {
			$filter_category = $this->request->get['filter_category'];
		} else {
			$filter_category = '';
		}

		if (isset($this->request->get['filter_category_id'])) {
			$filter_category_id = (int)$this->request->get['filter_category_id'];
		} else {
			$filter_category_id = '';
		}

		if (isset($this->request->get['sort'])) {
			$sort = $this->request->get['sort'];
		} else {
			$sort = 'pd.name';
		}

		if (isset($this->request->get['order'])) {
			$order = $this->request->get['order'];
		} else {
			$order = 'ASC';
		}

		if (isset($this->request->get['page'])) {
			$page = (int)$this->request->get['page'];
		} else {
			$page = 1;
		}

		$url = '';

		if (isset($this->request->get['filter_name'])) {
			$url .= '&filter_name=' . urlencode(html_entity_decode($this->request->get['filter_name'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_model'])) {
			$url .= '&filter_model=' . urlencode(html_entity_decode($this->request->get['filter_model'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_sku'])) {
			$url .= '&filter_sku=' . urlencode(html_entity_decode($this->request->get['filter_sku'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_quantity_min'])) {
			$url .= '&filter_quantity_min=' . $this->request->get['filter_quantity_min'];
		}

		if (isset($this->request->get['filter_quantity_max'])) {
			$url .= '&filter_quantity_max=' . $this->request->get['filter_quantity_max'];
		}

		if (isset($this->request->get['filter_status'])) {
			$url .= '&filter_status=' . $this->request->get['filter_status'];
		}

		if (isset($this->request->get['filter_manufacturer'])) {
			$url .= '&filter_manufacturer=' . urlencode(html_entity_decode($this->request->get['filter_manufacturer'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_category'])) {
			$url .= '&filter_category=' . urlencode(html_entity_decode($this->request->get['filter_category'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_category_id'])) {
			$url .= '&filter_category_id=' . $this->request->get['filter_category_id'];
		}

		if (isset($this->request->get['sort'])) {
			$url .= '&sort=' . $this->request->get['sort'];
		}

		if (isset($this->request->get['order'])) {
			$url .= '&order=' . $this->request->get['order'];
		}

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . $this->request->get['page'];
		}

		$data['add'] = $this->url->link('catalog/product/add', 'user_token=' . $this->session->data['user_token'] . $url, true);
		$data['copy'] = $this->url->link('catalog/product/copy', 'user_token=' . $this->session->data['user_token'] . $url, true);
		$data['delete'] = $this->url->link('catalog/product/delete', 'user_token=' . $this->session->data['user_token'] . $url, true);

		// Per-admin saved filters (Shopify-style tabs)
		$active_filter = $this->getActiveUserFilter('product');

		$this->load->model('user/user_filter');

		$user_id = (int)$this->user->getId();
		$saved_filters = $this->model_user_user_filter->getFilters($user_id, 'product');

		$tab_counts = array(
			'all' => $this->model_catalog_product->getTotalProducts(array())
		);

		foreach ($saved_filters as $saved) {
			$tab_counts['custom_' . $saved['filter_id']] = $this->model_catalog_product->getTotalProducts($this->buildProductFilterData($saved['conditions']));
		}

		$status_options = array(
			array('value' => '1', 'label' => $this->language->get('text_enabled')),
			array('value' => '0', 'label' => $this->language->get('text_disabled'))
		);

		$data['user_filter'] = $this->renderUserFilter('product', 'catalog/product', array(
			array('key' => 'name', 'label' => $this->language->get('entry_name'), 'type' => 'text'),
			array('key' => 'model', 'label' => $this->language->get('entry_model'), 'type' => 'text'),
			array('key' => 'sku', 'label' => $this->language->get('entry_sku'), 'type' => 'text'),
			array('key' => 'quantity', 'label' => $this->language->get('entry_quantity'), 'type' => 'number'),
			array('key' => 'status', 'label' => $this->language->get('entry_status'), 'type' => 'select', 'options' => $status_options),
			array('key' => 'manufacturer', 'label' => $this->language->get('entry_manufacturer'), 'type' => 'text')
		), $tab_counts, '', array(), array(
			'placeholder' => $this->language->get('text_search_products'),
			'url'         => $this->url->link('catalog/product/autocomplete', 'user_token=' . $this->session->data['user_token'], true)
		));

		$data['active_filter'] = $active_filter;

		$data['products'] = array();

		$filter_data = array(
			'filter_name'	      => $filter_name,
			'filter_model'	      => $filter_model,
			'filter_sku'	      => $filter_sku,
			'filter_search'	      => $filter_search,
			'filter_quantity_min' => $filter_quantity_min,
			'filter_quantity_max' => $filter_quantity_max,
			'filter_status'       => $filter_status,
			'filter_manufacturer' => $filter_manufacturer,
			'filter_category'     => $filter_category,
			'filter_category_id'  => $filter_category_id,
			'sort'                => $sort,
			'order'               => $order,
			'start'               => ($page - 1) * $this->config->get('config_limit_admin'),
			'limit'               => $this->config->get('config_limit_admin')
		);

		if ($active_filter) {
			foreach ($this->buildProductFilterData($active_filter['conditions']) as $key => $value) {
				$filter_data[$key] = $value;
			}
		}

		$this->load->model('tool/image');

		$product_total = $this->model_catalog_product->getTotalProducts($filter_data);

		$results = $this->model_catalog_product->getProducts($filter_data);

		$this->load->model('catalog/manufacturer');

		$manufacturers = $this->model_catalog_manufacturer->getManufacturers();

		$product_ids = array_map(function($r) { return (int)$r['product_id']; }, $results);
		$categories_by_product = array();
		$option_qty_by_product = array();
		$store_count_by_product = array();

		if ($product_ids) {
			$ids_str = implode(',', $product_ids);
			$cat_query = $this->db->query("SELECT p2c.product_id, GROUP_CONCAT(cd.name SEPARATOR ', ') AS categories, GROUP_CONCAT(p2c.category_id SEPARATOR ',') AS category_ids FROM " . DB_PREFIX . "product_to_category p2c LEFT JOIN " . DB_PREFIX . "category_description cd ON (p2c.category_id = cd.category_id AND cd.language_id = '" . (int)$this->config->get('config_language_id') . "') WHERE p2c.product_id IN (" . $ids_str . ") GROUP BY p2c.product_id");

			foreach ($cat_query->rows as $row) {
				$categories_by_product[$row['product_id']] = $row;
			}

			$variant_qty_query = $this->db->query("SELECT pv.product_id, SUM(pv.quantity) AS total_qty, COUNT(*) AS values_count FROM " . DB_PREFIX . "product_configurable pc INNER JOIN " . DB_PREFIX . "product_variant pv ON (pv.product_id = pc.product_id) WHERE pc.is_configurable = '1' AND pv.status = '1' AND pc.product_id IN (" . $ids_str . ") GROUP BY pv.product_id");

			foreach ($variant_qty_query->rows as $row) {
				$option_qty_by_product[$row['product_id']] = array(
					'total_qty'    => (float)$row['total_qty'],
					'values_count' => (int)$row['values_count']
				);
			}

			$store_count_by_product = $this->model_catalog_product->getProductStoreCounts($product_ids);

			// Combined (configurable) products: their price is computed from the
			// variants, so the list shows a range instead of an editable field.
			$configurable_map = array();
			$config_query = $this->db->query("SELECT product_id FROM " . DB_PREFIX . "product_configurable WHERE is_configurable = '1' AND product_id IN (" . $ids_str . ")");

			foreach ($config_query->rows as $row) {
				$configurable_map[(int)$row['product_id']] = true;
			}

			// Effective active special per product for the default customer group
			// (same row the storefront shows a guest).
			$special_by_product = array();
			$default_customer_group_id = (int)$this->config->get('config_customer_group_id');

			if ($default_customer_group_id) {
				$special_query = $this->db->query("SELECT product_id, product_special_id, price FROM " . DB_PREFIX . "product_special WHERE customer_group_id = '" . $default_customer_group_id . "' AND ((date_start = '0000-00-00' OR date_start < NOW()) AND (date_end = '0000-00-00' OR date_end > NOW())) AND product_id IN (" . $ids_str . ") ORDER BY priority ASC, price ASC, product_special_id ASC");

				foreach ($special_query->rows as $row) {
					if (!isset($special_by_product[(int)$row['product_id']])) {
						$special_by_product[(int)$row['product_id']] = $row;
					}
				}
			}
		}

		foreach ($results as $result) {
			if (is_file(DIR_IMAGE . $result['image'])) {
				$image = $this->model_tool_image->resize($result['image'], 40, 40);
			} else {
				$image = $this->model_tool_image->resize('no_image.png', 40, 40);
			}

			$pid = $result['product_id'];
			$cat_data = isset($categories_by_product[$pid]) ? $categories_by_product[$pid] : null;
			$opt_qty = isset($option_qty_by_product[$pid]) ? $option_qty_by_product[$pid] : null;
			$has_options = $opt_qty !== null;
			$option_count = $opt_qty ? (int)$opt_qty['values_count'] : 0;

			if ($has_options && $opt_qty) {
				$display_qty = $this->formatQuantityForDisplay($opt_qty['total_qty']);
			} else {
				$display_qty = $this->formatQuantityForDisplay($result['quantity']);
			}

			$main_cat_id = (int)($result['main_category_id'] ?? 0);
			$cat_display = '';

			if ($cat_data && $cat_data['categories']) {
				$cat_names = array_map('trim', explode(', ', $cat_data['categories']));
				$cat_ids_arr = array_map('intval', explode(',', $cat_data['category_ids']));

				$display_parts = [];
				foreach ($cat_names as $idx => $cat_name) {
					$cid = $cat_ids_arr[$idx] ?? 0;
					if ($main_cat_id && $cid === $main_cat_id) {
						$display_parts[] = '<strong>' . htmlspecialchars($cat_name, ENT_QUOTES, 'UTF-8') . '</strong>';
					} else {
						$display_parts[] = htmlspecialchars($cat_name, ENT_QUOTES, 'UTF-8');
					}
				}
				$cat_display = implode(', ', $display_parts);
			}

			$manufacturer_name = isset($result['manufacturer_name']) ? $result['manufacturer_name'] : '';
			$store_count = isset($store_count_by_product[$pid]) ? $store_count_by_product[$pid] : 0;
			$is_configurable = isset($configurable_map[$pid]);
			$price_special = isset($special_by_product[$pid]) ? $special_by_product[$pid] : null;
			$price_html = $this->renderPriceCellHtml($pid, $is_configurable, (float)$result['price'], (int)$result['currency_id'], $price_special);

			$data['products'][] = array(
				'product_id'    => $pid,
				'image'         => $image,
				'image_path'    => $result['image'],
				'name'          => $result['name'],
				'name_raw'      => $result['name'],
				'model'         => $result['model'],
				'model_raw'     => $result['model'],
				'manufacturer'  => $manufacturer_name,
				'manufacturer_id' => (int)$result['manufacturer_id'],
				'store_count'   => $store_count,
				'quantity'      => $display_qty,
				'quantity_raw'  => $has_options ? 0 : $result['quantity'],
				'status'        => $result['status'] ? $this->language->get('text_enabled') : $this->language->get('text_disabled'),
				'status_raw'    => $result['status'],
				'categories'    => $cat_display,
				'categories_raw'=> $cat_data ? $cat_data['category_ids'] : '',
				'price_html'    => $price_html,
				'has_options'   => $has_options,
				'option_count'  => $option_count,
				'option_qty_sum'=> $opt_qty ? (float)$opt_qty['total_qty'] : 0,
				'option_values_count' => $opt_qty ? (int)$opt_qty['values_count'] : 0,
				'edit'          => $this->url->link('catalog/product/edit', 'user_token=' . $this->session->data['user_token'] . '&product_id=' . $pid . $url, true),
				'copy'          => $this->url->link('catalog/product/copy', 'user_token=' . $this->session->data['user_token'] . '&product_id=' . $pid . $url, true),
				'delete'        => $this->url->link('catalog/product/delete', 'user_token=' . $this->session->data['user_token'] . '&product_id=' . $pid . $url, true)
			);
		}

		$data['user_token'] = $this->session->data['user_token'];

		if (isset($this->error['warning'])) {
			$data['error_warning'] = $this->error['warning'];
		} else {
			$data['error_warning'] = '';
		}

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		if (isset($this->request->post['selected'])) {
			$data['selected'] = (array)$this->request->post['selected'];
		} else {
			$data['selected'] = array();
		}

		$url = '';

		if (isset($this->request->get['filter_name'])) {
			$url .= '&filter_name=' . urlencode(html_entity_decode($this->request->get['filter_name'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_model'])) {
			$url .= '&filter_model=' . urlencode(html_entity_decode($this->request->get['filter_model'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_sku'])) {
			$url .= '&filter_sku=' . urlencode(html_entity_decode($this->request->get['filter_sku'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_quantity_min'])) {
			$url .= '&filter_quantity_min=' . $this->request->get['filter_quantity_min'];
		}

		if (isset($this->request->get['filter_quantity_max'])) {
			$url .= '&filter_quantity_max=' . $this->request->get['filter_quantity_max'];
		}

		if (isset($this->request->get['filter_status'])) {
			$url .= '&filter_status=' . $this->request->get['filter_status'];
		}

		if (isset($this->request->get['filter_manufacturer'])) {
			$url .= '&filter_manufacturer=' . urlencode(html_entity_decode($this->request->get['filter_manufacturer'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_category'])) {
			$url .= '&filter_category=' . urlencode(html_entity_decode($this->request->get['filter_category'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_category_id'])) {
			$url .= '&filter_category_id=' . $this->request->get['filter_category_id'];
		}

		if ($order == 'ASC') {
			$url .= '&order=DESC';
		} else {
			$url .= '&order=ASC';
		}

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . $this->request->get['page'];
		}

		$data['sort_name'] = $this->url->link('catalog/product', 'user_token=' . $this->session->data['user_token'] . '&sort=pd.name' . $url, true);
		$data['sort_model'] = $this->url->link('catalog/product', 'user_token=' . $this->session->data['user_token'] . '&sort=p.model' . $url, true);
		$data['sort_manufacturer'] = $this->url->link('catalog/product', 'user_token=' . $this->session->data['user_token'] . '&sort=m.name' . $url, true);
		$data['sort_quantity'] = $this->url->link('catalog/product', 'user_token=' . $this->session->data['user_token'] . '&sort=p.quantity' . $url, true);
		$data['sort_status'] = $this->url->link('catalog/product', 'user_token=' . $this->session->data['user_token'] . '&sort=p.status' . $url, true);
		$data['sort_order'] = $this->url->link('catalog/product', 'user_token=' . $this->session->data['user_token'] . '&sort=p.sort_order' . $url, true);

		$url = '';

		if (isset($this->request->get['filter_name'])) {
			$url .= '&filter_name=' . urlencode(html_entity_decode($this->request->get['filter_name'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_model'])) {
			$url .= '&filter_model=' . urlencode(html_entity_decode($this->request->get['filter_model'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_sku'])) {
			$url .= '&filter_sku=' . urlencode(html_entity_decode($this->request->get['filter_sku'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_quantity_min'])) {
			$url .= '&filter_quantity_min=' . $this->request->get['filter_quantity_min'];
		}

		if (isset($this->request->get['filter_quantity_max'])) {
			$url .= '&filter_quantity_max=' . $this->request->get['filter_quantity_max'];
		}

		if (isset($this->request->get['filter_status'])) {
			$url .= '&filter_status=' . $this->request->get['filter_status'];
		}

		if (isset($this->request->get['filter_manufacturer'])) {
			$url .= '&filter_manufacturer=' . urlencode(html_entity_decode($this->request->get['filter_manufacturer'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_category'])) {
			$url .= '&filter_category=' . urlencode(html_entity_decode($this->request->get['filter_category'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_category_id'])) {
			$url .= '&filter_category_id=' . $this->request->get['filter_category_id'];
		}

		if (isset($this->request->get['sort'])) {
			$url .= '&sort=' . $this->request->get['sort'];
		}

		if (isset($this->request->get['order'])) {
			$url .= '&order=' . $this->request->get['order'];
		}

		$pagination = new Pagination();
		$pagination->total = $product_total;
		$pagination->page = $page;
		$pagination->limit = $this->config->get('config_limit_admin');
		$pagination->url = $this->url->link('catalog/product', 'user_token=' . $this->session->data['user_token'] . $url . '&page={page}', true);

		$data['pagination'] = $pagination->render();

		$data['results'] = $pagination->renderResults($this->language->get('text_pagination'));

		$data['filter_name'] = $filter_name;
		$data['filter_model'] = $filter_model;
		$data['filter_sku'] = $filter_sku;
		$data['filter_search'] = $filter_search;
		$data['filter_quantity_min'] = $filter_quantity_min;
		$data['filter_quantity_max'] = $filter_quantity_max;
		$data['filter_status'] = $filter_status;
		$data['filter_manufacturer'] = $filter_manufacturer;
		$data['filter_category'] = $filter_category;
		$data['filter_category_id'] = $filter_category_id;

		$data['sort'] = $sort;
		$data['order'] = $order;

		$data['text_min'] = $this->language->get('text_min');
		$data['text_max'] = $this->language->get('text_max');
		$data['text_options'] = $this->language->get('text_option') . 's';
		$data['text_variant'] = $this->language->get('text_variant');
		$data['column_category'] = $this->language->get('column_category');
		$data['column_manufacturer'] = $this->language->get('column_manufacturer');
		$data['column_price'] = $this->language->get('column_price');
		$data['column_store'] = $this->language->get('column_store');
		$data['text_configurable_price'] = $this->language->get('text_configurable_price');
		$data['text_enabled'] = $this->language->get('text_enabled');
		$data['text_disabled'] = $this->language->get('text_disabled');
		$data['text_select_category'] = $this->language->get('text_select_category');
		$data['text_none'] = $this->language->get('text_none');
		$data['manufacturers'] = $manufacturers;

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('catalog/product_list', $data));
	}

	/**
	 * Inner HTML of the list price cell for one product.
	 *
	 * Simple products expose editable price (and, when the default customer
	 * group has an active special, an editable special rendered like the
	 * storefront: red special + struck-through base). Configurable products
	 * show the variant price range and a pencil that only alerts.
	 */
	protected function renderPriceCellHtml($product_id, $is_configurable, $price, $currency_id, $special = null) {
		$product_id = (int)$product_id;
		$price = (float)$price;
		$currency_code = $this->getProductCurrencyCode($currency_id);

		if ($is_configurable) {
			$pc = new \ProductConfigurable($this->registry);
			$range = $pc->getAggregatedPriceRange($product_id, null);

			$min = isset($range['min']) ? (float)$range['min'] : 0.0;
			$max = isset($range['max']) ? (float)$range['max'] : 0.0;

			if ($min <= 0 && $max <= 0) {
				$range_text = $this->currency->format($price, $currency_code, 1);
			} else {
				$range_text = $this->currency->format($min, $currency_code, 1);

				if ($max > $min) {
					$range_text .= ' – ' . $this->currency->format($max, $currency_code, 1);
				}
			}

			return '<span class="inline-edit dc-price-value" data-product-id="' . $product_id . '" data-field="price" data-configurable="1">' . $range_text . ' <i data-lucide="pencil" width="13" height="13" class="inline-edit-icon"></i></span>';
		}

		$price_text = $this->currency->format($price, $currency_code, 1);

		if ($special && isset($special['price']) && (float)$special['price'] < $price) {
			$special_price = (float)$special['price'];

			return '<span class="inline-edit dc-price-special" data-product-id="' . $product_id . '" data-field="special" data-value="' . htmlspecialchars((string)$special_price, ENT_QUOTES, 'UTF-8') . '"><span class="dc-price-special-value">' . $this->currency->format($special_price, $currency_code, 1) . '</span> <i data-lucide="pencil" width="13" height="13" class="inline-edit-icon"></i></span>'
				. '<span class="inline-edit dc-price-base" data-product-id="' . $product_id . '" data-field="price" data-value="' . htmlspecialchars((string)$price, ENT_QUOTES, 'UTF-8') . '"><span class="dc-price-struck">' . $price_text . '</span> <i data-lucide="pencil" width="13" height="13" class="inline-edit-icon"></i></span>';
		}

		return '<span class="inline-edit dc-price-base" data-product-id="' . $product_id . '" data-field="price" data-value="' . htmlspecialchars((string)$price, ENT_QUOTES, 'UTF-8') . '">' . $price_text . ' <i data-lucide="pencil" width="13" height="13" class="inline-edit-icon"></i></span>';
	}

	/**
	 * Currency code a product's price is denominated in (0 = store default).
	 */
	protected function getProductCurrencyCode($currency_id) {
		$currency_id = (int)$currency_id;
		$default_code = $this->config->get('config_currency');

		if ($currency_id <= 0) {
			return $default_code;
		}

		foreach ($this->currency->getCurrencies() as $code => $info) {
			if ((int)$info['currency_id'] === $currency_id) {
				return $code;
			}
		}

		return $default_code;
	}

	protected function getForm() {
		$this->load->language('catalog/product');
		$this->load->language('common/description_sections');

		$data['heading_title'] = $this->language->get('heading_title');
		$data['text_form'] = !isset($this->request->get['product_id']) ? $this->language->get('text_add') : $this->language->get('text_edit');

		// Load additional sections AFTER the base language file so their
		// shared keys (text_add/text_edit) do not override the product ones.
		$this->load->language('catalog/product_bundle');
		$this->load->language('catalog/product_configurable');
		$data['text_form_subtitle'] = !isset($this->request->get['product_id'])
		    ? $this->language->get('text_add_product_subtitle')
		    : $this->language->get('text_edit_product_subtitle');

		$data['text_drag_to_reorder'] = $this->language->get('text_drag_to_reorder');

		// Panel titles
		$data['text_panel_description_title']    = $this->language->get('text_panel_description_title');
		$data['text_panel_description_subtitle'] = $this->language->get('text_panel_description_subtitle');
		$data['text_panel_identifiers_title']    = $this->language->get('text_panel_identifiers_title');
		$data['text_panel_identifiers_subtitle'] = $this->language->get('text_panel_identifiers_subtitle');
		$data['text_panel_organization_title']   = $this->language->get('text_panel_organization_title');
		$data['text_panel_organization_subtitle'] = $this->language->get('text_panel_organization_subtitle');
		$data['text_panel_dimensions_title']     = $this->language->get('text_panel_dimensions_title');
		$data['text_panel_dimensions_subtitle']  = $this->language->get('text_panel_dimensions_subtitle');
		$data['text_panel_settings_title']       = $this->language->get('text_panel_settings_title');
		$data['text_panel_settings_subtitle']    = $this->language->get('text_panel_settings_subtitle');
		$data['text_panel_pricing_title']        = $this->language->get('text_panel_pricing_title');
		$data['text_panel_pricing_subtitle']     = $this->language->get('text_panel_pricing_subtitle');
		$data['text_panel_inventory_title']      = $this->language->get('text_panel_inventory_title');
		$data['text_panel_inventory_subtitle']   = $this->language->get('text_panel_inventory_subtitle');
		$data['text_variant_qty_title']          = $this->language->get('text_variant_qty_title');
		$data['text_variant_qty_total']          = $this->language->get('text_variant_qty_total');
		$data['text_variant_price_title']        = $this->language->get('text_variant_price_title');
		$data['text_variant_codes_title']        = $this->language->get('text_variant_codes_title');
		$data['text_variant_price_range']        = $this->language->get('text_variant_price_range');
		$data['help_variant_price_computed']     = $this->language->get('help_variant_price_computed');

		// Make all product_configurable language keys available to product_variants.twig
		foreach ($this->language->all() as $lang_key => $lang_value) {
			if (!isset($data[$lang_key])) {
				$data[$lang_key] = $lang_value;
			}
		}
		$data['text_panel_media_title']          = $this->language->get('text_panel_media_title');
		$data['text_panel_media_subtitle']       = $this->language->get('text_panel_media_subtitle');
		$data['text_panel_attributes_title']     = $this->language->get('text_panel_attributes_title');
		$data['text_panel_attributes_subtitle']  = $this->language->get('text_panel_attributes_subtitle');
		$data['text_help_attributes']         = $this->language->get('text_help_attributes');
		$data['text_attribute_set_selector']   = $this->language->get('text_attribute_set_selector');
		$data['button_attribute_set_load']     = $this->language->get('button_attribute_set_load');
		$data['text_help_attribute_set']       = $this->language->get('text_help_attribute_set');
		$data['text_attribute_set_loaded']     = $this->language->get('text_attribute_set_loaded');
		$data['text_attribute_set_empty']      = $this->language->get('text_attribute_set_empty');
		$data['text_attribute_set_replace_confirm'] = $this->language->get('text_attribute_set_replace_confirm');
		$data['text_no_attribute_sets']       = $this->language->get('text_no_attribute_sets');
		$data['text_panel_options_title']        = $this->language->get('text_panel_options_title');
		$data['text_panel_options_subtitle']     = $this->language->get('text_panel_options_subtitle');
		$data['text_help_options_mode']        = $this->language->get('text_help_options_mode');
		$data['text_option_set_selector']       = $this->language->get('text_option_set_selector');
		$data['button_option_set_load']         = $this->language->get('button_option_set_load');
		$data['text_help_option_set']           = $this->language->get('text_help_option_set');
		$data['text_option_set_loaded']         = $this->language->get('text_option_set_loaded');
		$data['text_option_set_empty']          = $this->language->get('text_option_set_empty');
		$data['text_option_set_replace_confirm'] = $this->language->get('text_option_set_replace_confirm');
		$data['text_no_option_sets']            = $this->language->get('text_no_option_sets');
		$data['text_panel_discounts_title']      = $this->language->get('text_panel_discounts_title');
		$data['text_panel_discounts_subtitle']   = $this->language->get('text_panel_discounts_subtitle');
		$data['text_panel_specials_title']       = $this->language->get('text_panel_specials_title');
		$data['text_panel_specials_subtitle']    = $this->language->get('text_panel_specials_subtitle');
		$data['text_panel_gifts_title']          = $this->language->get('text_panel_gifts_title');
		$data['text_panel_gifts_subtitle']       = $this->language->get('text_panel_gifts_subtitle');
		$data['text_panel_rewards_title']        = $this->language->get('text_panel_rewards_title');
		$data['text_panel_rewards_subtitle']     = $this->language->get('text_panel_rewards_subtitle');
		$data['text_rewards_purchase_title']     = $this->language->get('text_rewards_purchase_title');
		$data['text_rewards_earned_title']      = $this->language->get('text_rewards_earned_title');
		$data['text_panel_seo_title']            = $this->language->get('text_panel_seo_title');
		$data['text_panel_seo_subtitle']         = $this->language->get('text_panel_seo_subtitle');
		$data['text_panel_design_title']         = $this->language->get('text_panel_design_title');
		$data['text_panel_design_subtitle']      = $this->language->get('text_panel_design_subtitle');

		$data['text_no_discounts'] = $this->language->get('text_no_discounts');
		$data['text_no_specials']  = $this->language->get('text_no_specials');
		$data['text_no_gifts']     = $this->language->get('text_no_gifts');
		$data['text_panel_promo_title']    = $this->language->get('text_panel_promo_title');
		$data['text_panel_promo_subtitle'] = $this->language->get('text_panel_promo_subtitle');
		$data['text_no_promo']             = $this->language->get('text_no_promo');
		$data['text_promo_product_level']  = $this->language->get('text_promo_product_level');
		$data['text_promo_discount']       = $this->language->get('text_promo_discount');
		$data['text_promo_special']        = $this->language->get('text_promo_special');
		$data['text_promo_gift']           = $this->language->get('text_promo_gift');
		$data['text_promo_bxgy']          = $this->language->get('text_promo_bxgy');
		$data['button_promo_add']          = $this->language->get('button_promo_add');
		$data['text_no_bxgy']             = $this->language->get('text_no_bxgy');
		$data['entry_bxgy_reward_product']   = $this->language->get('entry_bxgy_reward_product');
		$data['entry_bxgy_trigger_quantity'] = $this->language->get('entry_bxgy_trigger_quantity');
		$data['entry_bxgy_discount_value']   = $this->language->get('entry_bxgy_discount_value');
		$data['help_bxgy_reward_product']    = $this->language->get('help_bxgy_reward_product');
		$data['help_bxgy_trigger_quantity']  = $this->language->get('help_bxgy_trigger_quantity');
		$data['help_bxgy_discount_value']    = $this->language->get('help_bxgy_discount_value');

		$data['text_panel_bundles_title']    = $this->language->get('text_panel_bundles_title');
		$data['text_panel_bundles_subtitle'] = $this->language->get('text_panel_bundles_subtitle');
		$data['text_no_bundles']             = $this->language->get('text_no_bundles');
		$data['text_promo_bundle']           = $this->language->get('text_promo_bundle');
		$data['button_bundle_add']           = $this->language->get('button_bundle_add');
		$data['button_bundle_edit']          = $this->language->get('button_bundle_edit');
		$data['button_bundle_remove']        = $this->language->get('button_bundle_remove');
		$data['button_bundle_delete']        = $this->language->get('button_bundle_delete');
		$data['entry_bundle_name']           = $this->language->get('entry_bundle_name');
		$data['entry_bundle_products']       = $this->language->get('entry_bundle_products');
		$data['help_bundle_products']        = $this->language->get('help_bundle_products');
		$data['error_bundle_products']       = $this->language->get('error_bundle_products');
		$data['error_bundle_discount']       = $this->language->get('error_bundle_discount');
		$data['text_bundle_delete_confirm']  = $this->language->get('text_bundle_delete_confirm');
		$data['text_bundle_remove_confirm']  = $this->language->get('text_bundle_remove_confirm');
		$data['text_bundle_other_products']  = $this->language->get('text_bundle_other_products');
		$data['entry_bundle_variant']            = $this->language->get('entry_bundle_variant');
		$data['help_bundle_variant']             = $this->language->get('help_bundle_variant');
		$data['text_bundle_variant_placeholder'] = $this->language->get('text_bundle_variant_placeholder');
		$data['text_bundle_variant_required']   = $this->language->get('text_bundle_variant_required');
		$data['error_bundle_variant_required']   = $this->language->get('error_bundle_variant_required');

		// Sidebar card titles
		$data['text_seo_card']    = $this->language->get('text_seo_card');
		$data['text_design_card'] = $this->language->get('text_design_card');
		$data['text_organization_card'] = $this->language->get('text_organization_card');
		$data['text_status_card'] = $this->language->get('text_status_card');
		$data['entry_main_category'] = $this->language->get('entry_main_category');
		$data['help_main_category'] = $this->language->get('help_main_category');
		$data['help_category'] = $this->language->get('help_category');
		$data['button_select_category'] = $this->language->get('button_select_category');
		$data['text_select_category'] = $this->language->get('text_select_category');
		$data['entry_categories_display'] = $this->language->get('entry_categories_display');
		$data['text_picker_type_to_search'] = $this->language->get('text_picker_type_to_search');
		$data['text_picker_no_results'] = $this->language->get('text_picker_no_results');
		$data['text_picker_error'] = $this->language->get('text_picker_error');

		if (isset($this->error['warning'])) {
			$data['error_warning'] = $this->error['warning'];
		} else {
			$data['error_warning'] = '';
		}

		if (isset($this->error['name'])) {
			$data['error_name'] = $this->error['name'];
		} else {
			$data['error_name'] = array();
		}

		if (isset($this->error['meta_title'])) {
			$data['error_meta_title'] = $this->error['meta_title'];
		} else {
			$data['error_meta_title'] = array();
		}

		if (isset($this->error['model'])) {
			$data['error_model'] = $this->error['model'];
		} else {
			$data['error_model'] = '';
		}

		if (isset($this->error['keyword'])) {
			$data['error_keyword'] = $this->error['keyword'];
		} else {
			$data['error_keyword'] = '';
		}

		if (isset($this->error['option'])) {
			$data['error_option'] = $this->error['option'];
		} else {
			$data['error_option'] = array();
		}

		if (isset($this->error['default_variant'])) {
			$data['error_default_variant'] = $this->error['default_variant'];
		} else {
			$data['error_default_variant'] = '';
		}

		$url = '';

		if (isset($this->request->get['filter_name'])) {
			$url .= '&filter_name=' . urlencode(html_entity_decode($this->request->get['filter_name'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_model'])) {
			$url .= '&filter_model=' . urlencode(html_entity_decode($this->request->get['filter_model'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_quantity_min'])) {
			$url .= '&filter_quantity_min=' . $this->request->get['filter_quantity_min'];
		}

		if (isset($this->request->get['filter_quantity_max'])) {
			$url .= '&filter_quantity_max=' . $this->request->get['filter_quantity_max'];
		}

		if (isset($this->request->get['filter_status'])) {
			$url .= '&filter_status=' . $this->request->get['filter_status'];
		}

		if (isset($this->request->get['sort'])) {
			$url .= '&sort=' . $this->request->get['sort'];
		}

		if (isset($this->request->get['order'])) {
			$url .= '&order=' . $this->request->get['order'];
		}

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . $this->request->get['page'];
		}

		if (!isset($this->request->get['product_id'])) {
			$data['action'] = $this->url->link('catalog/product/add', 'user_token=' . $this->session->data['user_token'] . $url, true);
		} else {
			$data['action'] = $this->url->link('catalog/product/edit', 'user_token=' . $this->session->data['user_token'] . '&product_id=' . $this->request->get['product_id'] . $url, true);
		}

		$data['cancel'] = $this->url->link('catalog/product', 'user_token=' . $this->session->data['user_token'] . $url, true);

		if (isset($this->request->get['product_id']) && ($this->request->server['REQUEST_METHOD'] != 'POST')) {
			$product_info = $this->model_catalog_product->getProduct($this->request->get['product_id']);
		}

		$data['user_token'] = $this->session->data['user_token'];

		$this->load->model('localisation/language');

		$data['languages'] = $this->model_localisation_language->getLanguages();

		if (isset($this->request->post['product_description'])) {
			$data['product_description'] = $this->request->post['product_description'];
		} elseif (isset($this->request->get['product_id'])) {
			$data['product_description'] = $this->model_catalog_product->getProductDescriptions($this->request->get['product_id']);
		} else {
			$data['product_description'] = array();
		}

		$data['product_description'] = $this->decodeDescriptionFields($data['product_description'], array('name', 'meta_title'));

		// Advanced Description: one lightweight section editor shared by
		// products, categories and manufacturers (independent of Page Builder).
		$advanced_state = \Dockercart\Description\Admin::state(
			$this->language,
			$data['languages'],
			(string)($product_info['advanced_description'] ?? ''),
			$data['product_description'],
			isset($this->request->post['advanced_description']) ? (string)$this->request->post['advanced_description'] : null,
			isset($this->request->post['use_advanced_description']) ? !empty($this->request->post['use_advanced_description']) : !empty($product_info['use_advanced_description']),
			$this->storefrontBaseUrl() . 'image/'
		);

		foreach ($advanced_state['advanced_content'] as $language_id => $section_content) {
			$data['product_description'][$language_id]['advanced_content'] = $section_content;
		}

		$data['use_advanced_description'] = $advanced_state['use_advanced_description'];
		$data['advanced_description'] = $advanced_state['advanced_description'];
		$data['advanced_editor_document'] = $advanced_state['advanced_editor_document'];
		$data['advanced_description_json'] = $advanced_state['advanced_description_json'];
		$data['description_editor_config'] = $advanced_state['description_editor_config'];
		$this->document->addScript('view/javascript/dockercart_description_editor.js');
		$this->document->addStyle('view/stylesheet/dockercart_description_editor.css');

		// Product name for page header
		if (isset($this->request->post['product_description'][$this->config->get('config_language_id')]['name'])) {
			$data['product_name'] = $this->request->post['product_description'][$this->config->get('config_language_id')]['name'];
		} elseif (!empty($product_info)) {
			$descriptions = $this->model_catalog_product->getProductDescriptions($this->request->get['product_id']);
			$data['product_name'] = isset($descriptions[$this->config->get('config_language_id')]['name']) ? $descriptions[$this->config->get('config_language_id')]['name'] : '';
		} else {
			$data['product_name'] = '';
		}

		if (isset($this->request->post['model'])) {
			$data['model'] = $this->request->post['model'];
		} elseif (!empty($product_info)) {
			$data['model'] = $product_info['model'];
		} else {
			$data['model'] = '';
		}

		if (isset($this->request->post['main_category_id'])) {
			$data['main_category_id'] = $this->request->post['main_category_id'];
		} elseif (!empty($product_info)) {
			$data['main_category_id'] = $product_info['main_category_id'];
		} else {
			$data['main_category_id'] = 0;
		}

		if (isset($this->request->post['sku'])) {
			$data['sku'] = $this->request->post['sku'];
		} elseif (!empty($product_info)) {
			$data['sku'] = $product_info['sku'];
		} else {
			$data['sku'] = '';
		}

		if (isset($this->request->post['upc'])) {
			$data['upc'] = $this->request->post['upc'];
		} elseif (!empty($product_info)) {
			$data['upc'] = $product_info['upc'];
		} else {
			$data['upc'] = '';
		}

		if (isset($this->request->post['ean'])) {
			$data['ean'] = $this->request->post['ean'];
		} elseif (!empty($product_info)) {
			$data['ean'] = $product_info['ean'];
		} else {
			$data['ean'] = '';
		}

		if (isset($this->request->post['jan'])) {
			$data['jan'] = $this->request->post['jan'];
		} elseif (!empty($product_info)) {
			$data['jan'] = $product_info['jan'];
		} else {
			$data['jan'] = '';
		}

		if (isset($this->request->post['isbn'])) {
			$data['isbn'] = $this->request->post['isbn'];
		} elseif (!empty($product_info)) {
			$data['isbn'] = $product_info['isbn'];
		} else {
			$data['isbn'] = '';
		}

		if (isset($this->request->post['mpn'])) {
			$data['mpn'] = $this->request->post['mpn'];
		} elseif (!empty($product_info)) {
			$data['mpn'] = $product_info['mpn'];
		} else {
			$data['mpn'] = '';
		}

		$this->load->model('setting/store');

		$data['stores'] = array();

		$data['stores'][] = array(
			'store_id' => 0,
			'name'     => $this->language->get('text_default')
		);

		$stores = $this->model_setting_store->getStores();

		foreach ($stores as $store) {
			$data['stores'][] = array(
				'store_id' => $store['store_id'],
				'name'     => $store['name']
			);
		}

		if (isset($this->request->post['product_store'])) {
			$data['product_store'] = $this->request->post['product_store'];
		} elseif (isset($this->request->get['product_id'])) {
			$data['product_store'] = $this->model_catalog_product->getProductStores($this->request->get['product_id']);
		} else {
			$data['product_store'] = array(0);
		}

		if (isset($this->request->post['digital'])) {
			$data['digital'] = $this->request->post['digital'];
		} elseif (!empty($product_info)) {
			$data['digital'] = $product_info['digital'];
		} else {
			$data['digital'] = 0;
		}

		if (isset($this->request->post['price'])) {
			$data['price'] = $this->request->post['price'];
		} elseif (!empty($product_info)) {
			$data['price'] = $product_info['price'];
		} else {
			$data['price'] = '';
		}

		if (isset($this->request->post['call_for_price'])) {
			$data['call_for_price'] = $this->request->post['call_for_price'];
		} elseif (!empty($product_info)) {
			$data['call_for_price'] = $product_info['call_for_price'];
		} else {
			$data['call_for_price'] = 0;
		}

		if (isset($this->request->post['currency_id'])) {
			$data['currency_id'] = (int)$this->request->post['currency_id'];
		} elseif (!empty($product_info) && isset($product_info['currency_id'])) {
			$data['currency_id'] = (int)$product_info['currency_id'];
		} else {
			$data['currency_id'] = 0;
		}

		$this->load->model('localisation/currency');

		$data['currencies'] = $this->model_localisation_currency->getCurrencies();

		$this->load->model('localisation/tax_class');

		$data['tax_classes'] = $this->model_localisation_tax_class->getTaxClasses();

		if (isset($this->request->post['tax_class_id'])) {
			$data['tax_class_id'] = $this->request->post['tax_class_id'];
		} elseif (!empty($product_info)) {
			$data['tax_class_id'] = $product_info['tax_class_id'];
		} else {
			$data['tax_class_id'] = 0;
		}

		if (isset($this->request->post['date_available'])) {
			$data['date_available'] = $this->request->post['date_available'];
		} elseif (!empty($product_info)) {
			$data['date_available'] = ($product_info['date_available'] != '0000-00-00') ? $product_info['date_available'] : '';
		} else {
			$data['date_available'] = date('Y-m-d');
		}

		if (isset($this->request->post['quantity'])) {
			$data['quantity'] = $this->request->post['quantity'];
		} elseif (!empty($product_info)) {
			$data['quantity'] = $this->formatQuantityForDisplay($product_info['quantity']);
		} else {
			$data['quantity'] = 1;
		}

		// Warehouse hint + stock card are only useful for a product that has
		// warehouse_stock rows (variants included). Without them the card has
		// nothing to show, so neither the help text nor the link is rendered.
		$data['warehouse_stock_linked'] = false;

		if (!empty($this->request->get['product_id'])) {
			$warehouse_stock = $this->db->query("SELECT 1 FROM `" . DB_PREFIX . "warehouse_stock` WHERE `product_id` = '" . (int)$this->request->get['product_id'] . "' LIMIT 1");
			$data['warehouse_stock_linked'] = (bool)$warehouse_stock->num_rows;
		}

		// Quantity held by active checkout reservations (admin perspective:
		// counted against the product's stock so the seller sees what is
		// actually still sellable).
		$data['reserved_quantity'] = 0.0;

		if (!empty($product_info['product_id'])) {
			$stock_reservation = new \DockercartStockReservation($this->registry);
			$reserved_map = $stock_reservation->getReservedTotalByProductIds([(int)$product_info['product_id']]);
			$data['reserved_quantity'] = (float)($reserved_map[(int)$product_info['product_id']] ?? 0);
		}

		if (isset($this->request->post['minimum'])) {
			$data['minimum'] = $this->request->post['minimum'];
		} elseif (!empty($product_info)) {
			$data['minimum'] = $this->formatQuantityForDisplay($product_info['minimum']);
		} else {
			$data['minimum'] = 1;
		}

		if (isset($this->request->post['quantity_step'])) {
			$data['quantity_step'] = $this->request->post['quantity_step'];
		} elseif (!empty($product_info) && isset($product_info['quantity_step'])) {
			$data['quantity_step'] = $this->formatQuantityForDisplay($product_info['quantity_step']);
		} else {
			$data['quantity_step'] = 1;
		}

		if (isset($this->request->post['subtract'])) {
			$data['subtract'] = $this->request->post['subtract'];
		} elseif (!empty($product_info)) {
			$data['subtract'] = $product_info['subtract'];
		} else {
			$data['subtract'] = 1;
		}

		if (isset($this->request->post['sort_order'])) {
			$data['sort_order'] = $this->request->post['sort_order'];
		} elseif (!empty($product_info)) {
			$data['sort_order'] = $product_info['sort_order'];
		} else {
			$data['sort_order'] = 1;
		}

		if (isset($this->request->post['preorder'])) {
			$data['preorder'] = (int)$this->request->post['preorder'];
		} elseif (!empty($product_info)) {
			$data['preorder'] = (int)$product_info['preorder'];
		} else {
			$data['preorder'] = 0;
		}

		if (isset($this->request->post['discontinued'])) {
			$data['discontinued'] = (int)$this->request->post['discontinued'];
		} elseif (!empty($product_info)) {
			$data['discontinued'] = (int)$product_info['discontinued'];
		} else {
			$data['discontinued'] = 0;
		}

		if (isset($this->request->post['no_online_payment'])) {
			$data['no_online_payment'] = (int)$this->request->post['no_online_payment'];
		} elseif (!empty($product_info)) {
			$data['no_online_payment'] = (int)($product_info['no_online_payment'] ?? 0);
		} else {
			$data['no_online_payment'] = 0;
		}

		if (isset($this->request->post['status'])) {
			$data['status'] = $this->request->post['status'];
		} elseif (!empty($product_info)) {
			$data['status'] = $product_info['status'];
		} else {
			$data['status'] = true;
		}

		if (isset($this->request->post['weight'])) {
			$data['weight'] = $this->request->post['weight'];
		} elseif (!empty($product_info)) {
			$data['weight'] = \ProductConfigurable::formatDecimal($product_info['weight']);
		} else {
			$data['weight'] = '';
		}

		$this->load->model('localisation/weight_class');

		$data['weight_classes'] = $this->model_localisation_weight_class->getWeightClasses();

		if (isset($this->request->post['weight_class_id'])) {
			$data['weight_class_id'] = $this->request->post['weight_class_id'];
		} elseif (!empty($product_info)) {
			$data['weight_class_id'] = $product_info['weight_class_id'];
		} else {
			$data['weight_class_id'] = $this->config->get('config_weight_class_id');
		}

		if (isset($this->request->post['length'])) {
			$data['length'] = $this->request->post['length'];
		} elseif (!empty($product_info)) {
			$data['length'] = \ProductConfigurable::formatDecimal($product_info['length']);
		} else {
			$data['length'] = '';
		}

		if (isset($this->request->post['width'])) {
			$data['width'] = $this->request->post['width'];
		} elseif (!empty($product_info)) {
			$data['width'] = \ProductConfigurable::formatDecimal($product_info['width']);
		} else {
			$data['width'] = '';
		}

		if (isset($this->request->post['height'])) {
			$data['height'] = $this->request->post['height'];
		} elseif (!empty($product_info)) {
			$data['height'] = \ProductConfigurable::formatDecimal($product_info['height']);
		} else {
			$data['height'] = '';
		}

		$this->load->model('localisation/length_class');

		$data['length_classes'] = $this->model_localisation_length_class->getLengthClasses();

		if (isset($this->request->post['length_class_id'])) {
			$data['length_class_id'] = $this->request->post['length_class_id'];
		} elseif (!empty($product_info)) {
			$data['length_class_id'] = $product_info['length_class_id'];
		} else {
			$data['length_class_id'] = $this->config->get('config_length_class_id');
		}

		$this->load->model('catalog/manufacturer');

		if (isset($this->request->post['manufacturer_id'])) {
			$data['manufacturer_id'] = $this->request->post['manufacturer_id'];
		} elseif (!empty($product_info)) {
			$data['manufacturer_id'] = $product_info['manufacturer_id'];
		} else {
			$data['manufacturer_id'] = 0;
		}

		if (isset($this->request->post['manufacturer'])) {
			$data['manufacturer'] = $this->request->post['manufacturer'];
		} elseif (!empty($product_info)) {
			$manufacturer_info = $this->model_catalog_manufacturer->getManufacturer($product_info['manufacturer_id']);

			if ($manufacturer_info) {
				$data['manufacturer'] = $manufacturer_info['name'];
			} else {
				$data['manufacturer'] = '';
			}
		} else {
			$data['manufacturer'] = '';
		}

		$data['manufacturer'] = $this->decodeHtmlEntitiesForDisplay($data['manufacturer']);

		// Categories
		$this->load->model('catalog/category');

		if (isset($this->request->post['product_category'])) {
			$categories = $this->request->post['product_category'];
		} elseif (isset($this->request->get['product_id'])) {
			$categories = $this->model_catalog_product->getProductCategories($this->request->get['product_id']);
		} else {
			$categories = array();
		}

		$data['product_categories'] = array();

		foreach ($categories as $category_id) {
			$category_info = $this->model_catalog_category->getCategory($category_id);

			if ($category_info) {
				$data['product_categories'][] = array(
					'category_id' => $category_info['category_id'],
					'name'        => ($category_info['path']) ? $category_info['path'] . ' &gt; ' . $category_info['name'] : $category_info['name']
				);
			}
		}

		// Main category name
		$data['main_category_name'] = '';
		if (!empty($data['main_category_id'])) {
			$main_cat = $this->model_catalog_category->getCategory($data['main_category_id']);
			if ($main_cat) {
				$data['main_category_name'] = ($main_cat['path']) ? $main_cat['path'] . ' &gt; ' . $main_cat['name'] : $main_cat['name'];
			}
		}

		// Attributes
		$this->load->model('catalog/attribute');

		if (isset($this->request->post['product_attribute'])) {
			$product_attributes = $this->request->post['product_attribute'];
		} elseif (isset($this->request->get['product_id'])) {
			$product_attributes = $this->model_catalog_product->getProductAttributes($this->request->get['product_id']);
		} else {
			$product_attributes = array();
		}

		$data['product_attributes'] = array();

		foreach ($product_attributes as $product_attribute) {
			$attribute_info = $this->model_catalog_attribute->getAttribute($product_attribute['attribute_id']);

			if ($attribute_info) {
				$attribute_descriptions = array();

				if (!empty($product_attribute['product_attribute_description']) && is_array($product_attribute['product_attribute_description'])) {
					foreach ($product_attribute['product_attribute_description'] as $language_id => $attribute_description) {
						$attribute_descriptions[$language_id] = array(
							'text' => $this->decodeHtmlEntitiesForDisplay($attribute_description['text'] ?? '')
						);
					}
				}

				$data['product_attributes'][] = array(
					'attribute_id'                  => $product_attribute['attribute_id'],
					'name'                          => $this->decodeHtmlEntitiesForDisplay($attribute_info['name']),
					'product_attribute_description' => $attribute_descriptions
				);
			}
		}

		// Attribute sets (quick-load bundles of attributes)
		$this->load->model('catalog/attribute_set');

		$data['attribute_sets'] = $this->model_catalog_attribute_set->getAttributeSets(array(
			'sort'  => 'astd.name',
			'order' => 'ASC'
		));

		// Option sets (quick-load bundles of options)
		$this->load->model('catalog/option_set');

		$data['option_sets'] = $this->model_catalog_option_set->getOptionSets(array(
			'sort'  => 'ostd.name',
			'order' => 'ASC'
		));

		// Options
		$this->load->model('catalog/option');

		if (isset($this->request->post['product_option'])) {
			$product_options = $this->request->post['product_option'];
		} elseif (isset($this->request->get['product_id'])) {
			$product_options = $this->model_catalog_product->getProductOptions($this->request->get['product_id']);
		} else {
			$product_options = array();
		}

		$data['product_options'] = array();

		foreach ($product_options as $product_option) {
			$product_option_value_data = array();

			if (isset($product_option['product_option_value'])) {
				foreach ($product_option['product_option_value'] as $product_option_value) {
				$product_option_value_data[] = array(
					'product_option_value_id' => $product_option_value['product_option_value_id'],
					'option_value_id'         => $product_option_value['option_value_id'],
					'price'                   => $product_option_value['price'],
					'price_prefix'            => isset($product_option_value['price_prefix']) ? $product_option_value['price_prefix'] : '+',
					'points'                  => $product_option_value['points'],
					'points_prefix'           => isset($product_option_value['points_prefix']) ? $product_option_value['points_prefix'] : '+',
					'weight'                  => $product_option_value['weight'],
					'weight_prefix'           => isset($product_option_value['weight_prefix']) ? $product_option_value['weight_prefix'] : '+',
					'is_hit'                  => isset($product_option_value['is_hit']) ? (int)$product_option_value['is_hit'] : 0,
					'customer_group_prices'   => isset($product_option_value['customer_group_prices']) ? $product_option_value['customer_group_prices'] : array()
				);
				}
			}

			$data['product_options'][] = array(
				'product_option_id'    => $product_option['product_option_id'],
				'product_option_value' => $product_option_value_data,
				'option_id'            => $product_option['option_id'],
				'name'                 => $this->decodeHtmlEntitiesForDisplay($product_option['name']),
				'type'                 => $product_option['type'],
				'value'                => isset($product_option['value']) ? $product_option['value'] : '',
				'required'             => $product_option['required'],
				'is_axis'              => false
			);
		}

		$this->load->model('catalog/product_configurable');

		$product_id_for_form = isset($this->request->get['product_id']) ? (int)$this->request->get['product_id'] : 0;
		$data['product_id'] = $product_id_for_form;
		$data['is_configurable'] = false;
		$data['axis_option_ids'] = array();

		if ($product_id_for_form) {
			$data['is_configurable'] = $this->model_catalog_product_configurable->isConfigurable($product_id_for_form);

			if ($data['is_configurable']) {
				$axes = $this->model_catalog_product_configurable->getConfigurableOptions($product_id_for_form);

				foreach ($axes as $axis) {
					$data['axis_option_ids'][] = (int)$axis['option_id'];
				}

				foreach ($data['product_options'] as &$po) {
					if (in_array((int)$po['option_id'], $data['axis_option_ids'])) {
						$po['is_axis'] = true;
					}
				}

			unset($po);
			}
		}

		$data['option_values'] = array();

		foreach ($data['product_options'] as $product_option) {
			if ($product_option['type'] == 'select' || $product_option['type'] == 'radio' || $product_option['type'] == 'checkbox' || $product_option['type'] == 'image' || $product_option['type'] == 'color') {
				if (!isset($data['option_values'][$product_option['option_id']])) {
					$data['option_values'][$product_option['option_id']] = $this->model_catalog_option->getOptionValues($product_option['option_id']);
				}
			}
		}

		$this->load->model('customer/customer_group');

		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		// Price range for configurable products (readonly display in Pricing panel)
		$data['price_range'] = null;
		$data['price_range_text'] = '';

		if ($data['is_configurable'] && $product_id_for_form) {
			$pc_for_range = new \ProductConfigurable($this->registry);
			$range = $pc_for_range->getAggregatedPriceRange($product_id_for_form, null);
			$format_currency = $this->config->get('config_currency');

			if (isset($range['min']) && isset($range['max']) && ((float)$range['min'] > 0 || (float)$range['max'] > 0)) {
				$p_min = (float)$this->currency->convertProductPrice((float)$range['min'], (int)$data['currency_id']);
				$p_max = (float)$this->currency->convertProductPrice((float)$range['max'], (int)$data['currency_id']);
				$data['price_range_text'] = $this->currency->format($p_min, $format_currency);

				if ($p_max > $p_min) {
					$data['price_range_text'] .= ' – ' . $this->currency->format($p_max, $format_currency);
				}

				$data['price_range'] = $range;
			}
		}

		$data['help_price_range_computed'] = $this->language->get('help_price_range_computed');
		$data['help_weight_range_computed'] = $this->language->get('help_weight_range_computed');
		$data['help_dimension_range_computed'] = $this->language->get('help_dimension_range_computed');
		$data['text_no_variants'] = $this->language->get('text_no_variants');
		$data['text_price_range'] = $this->language->get('text_price_range');

		// Weight / Dimensions ranges for configurable products (readonly ranges like price)
		$data['weight_range_text'] = '';
		$data['dimensions_range_text'] = '';
		$data['length_range_text'] = '';
		$data['width_range_text'] = '';
		$data['height_range_text'] = '';
		$data['weight_range'] = null;
		$data['dimensions_range'] = null;

		if ($data['is_configurable'] && $product_id_for_form) {
			$pc_for_dim = new \ProductConfigurable($this->registry);

			$this->load->model('localisation/weight_class');
			$this->load->model('localisation/length_class');

			$weight_range = $pc_for_dim->getAggregatedWeightRange($product_id_for_form);
			$dim_range = $pc_for_dim->getAggregatedDimensionsRange($product_id_for_form);

			$weight_class_id_for_range = isset($data['weight_class_id']) ? (int)$data['weight_class_id'] : (int)$this->config->get('config_weight_class_id');
			$length_class_id_for_range = isset($data['length_class_id']) ? (int)$data['length_class_id'] : (int)$this->config->get('config_length_class_id');

			$weight_unit = '';

			if ($weight_class_id_for_range) {
				$wc = $this->model_localisation_weight_class->getWeightClass($weight_class_id_for_range);
				if ($wc && !empty($wc['unit'])) {
					$weight_unit = $wc['unit'];
				}
			}

			if (isset($weight_range['min'], $weight_range['max']) && ((float)$weight_range['min'] > 0 || (float)$weight_range['max'] > 0)) {
				$w_min_str = rtrim(rtrim(number_format((float)$weight_range['min'], 4, '.', ''), '0'), '.');
				$w_max_str = rtrim(rtrim(number_format((float)$weight_range['max'], 4, '.', ''), '0'), '.');
				if ($w_min_str === '') { $w_min_str = '0'; }
				if ($w_max_str === '') { $w_max_str = '0'; }

				if ((float)$weight_range['max'] > (float)$weight_range['min']) {
					$data['weight_range_text'] = $w_min_str . ' – ' . $w_max_str;
				} else {
					$data['weight_range_text'] = $w_min_str;
				}

				if ($weight_unit) {
					$data['weight_range_text'] .= ' ' . $weight_unit;
				}

				$data['weight_range'] = $weight_range;
			}

			$length_unit = '';

			if ($length_class_id_for_range) {
				$lc = $this->model_localisation_length_class->getLengthClass($length_class_id_for_range);
				if ($lc && !empty($lc['unit'])) {
					$length_unit = $lc['unit'];
				}
			}

			$format_dim = function($val) {
				$s = rtrim(rtrim(number_format((float)$val, 4, '.', ''), '0'), '.');
				return $s === '' ? '0' : $s;
			};

			$dim_texts = array();
			$dim_has_data = false;

			foreach (array('length', 'width', 'height') as $k) {
				$min = isset($dim_range[$k]['min']) ? (float)$dim_range[$k]['min'] : 0;
				$max = isset($dim_range[$k]['max']) ? (float)$dim_range[$k]['max'] : 0;
				if ($min > 0 || $max > 0) { $dim_has_data = true; }
				if ($max > $min) {
					$dim_texts[$k] = $format_dim($min) . ' – ' . $format_dim($max);
				} else {
					$dim_texts[$k] = $format_dim($min);
				}
			}

			if ($dim_has_data) {
				$data['dimensions_range_text'] = $dim_texts['length'] . ' × ' . $dim_texts['width'] . ' × ' . $dim_texts['height'];
				if ($length_unit) { $data['dimensions_range_text'] .= ' ' . $length_unit; }
				$data['length_range_text'] = $dim_texts['length'] . ($length_unit ? ' ' . $length_unit : '');
				$data['width_range_text'] = $dim_texts['width'] . ($length_unit ? ' ' . $length_unit : '');
				$data['height_range_text'] = $dim_texts['height'] . ($length_unit ? ' ' . $length_unit : '');
				$data['dimensions_range'] = $dim_range;
			}
		}

		if (isset($this->request->post['product_discount'])) {
			$product_discounts = $this->request->post['product_discount'];
		} elseif (isset($this->request->get['product_id'])) {
			$product_discounts = $this->model_catalog_product->getProductDiscounts($this->request->get['product_id']);
		} else {
			$product_discounts = array();
		}

		$data['product_discounts'] = array();

		foreach ($product_discounts as $product_discount) {
			$data['product_discounts'][] = array(
				'variant_id'        => isset($product_discount['variant_id']) ? (int)$product_discount['variant_id'] : 0,
				'customer_group_id' => $product_discount['customer_group_id'],
				'quantity'          => $product_discount['quantity'],
				'priority'          => $product_discount['priority'],
				'price'             => $product_discount['price'],
				'date_start'        => ($product_discount['date_start'] != '0000-00-00') ? $product_discount['date_start'] : '',
				'date_end'          => ($product_discount['date_end'] != '0000-00-00') ? $product_discount['date_end'] : '',
				'auto_renew'        => !empty($product_discount['auto_renew']),
				'date_added'        => $product_discount['date_added'] ?? '0000-00-00 00:00:00'
			);
		}

		if (isset($this->request->post['product_special'])) {
			$product_specials = $this->request->post['product_special'];
		} elseif (isset($this->request->get['product_id'])) {
			$product_specials = $this->model_catalog_product->getProductSpecials($this->request->get['product_id']);
		} else {
			$product_specials = array();
		}

		$data['product_specials'] = array();

		foreach ($product_specials as $product_special) {
			$data['product_specials'][] = array(
				'variant_id'        => isset($product_special['variant_id']) ? (int)$product_special['variant_id'] : 0,
				'customer_group_id' => $product_special['customer_group_id'],
				'priority'          => $product_special['priority'],
				'price'             => $product_special['price'],
				'date_start'        => ($product_special['date_start'] != '0000-00-00') ? $product_special['date_start'] : '',
				'date_end'          => ($product_special['date_end'] != '0000-00-00') ? $product_special['date_end'] : '',
				'auto_renew'        => !empty($product_special['auto_renew']),
				'date_added'        => $product_special['date_added'] ?? '0000-00-00 00:00:00'
			);
		}

		// Variant-scoped promotions for configurable products are merged into
		// the same lists so the Promotions panel manages everything in one
		// place. Rows carry variant_id; on save saveProductPromotions() routes
		// them to the variant promo tables, rows without stay product-level.
		$data['promo_variants'] = array();

		if ($data['is_configurable'] && $product_id_for_form) {
			$configurable_row = $this->model_catalog_product_configurable->getConfigurable($product_id_for_form);
			$default_variant_id = !empty($configurable_row['default_variant_id']) ? (int)$configurable_row['default_variant_id'] : 0;

			foreach ($this->model_catalog_product_configurable->getVariants($product_id_for_form) as $promo_variant) {
				$label_parts = array();

				foreach ($promo_variant['values'] as $promo_variant_value) {
					if (!empty($promo_variant_value['name'])) {
						$label_parts[] = $promo_variant_value['name'];
					}
				}

				$data['promo_variants'][] = array(
					'variant_id' => (int)$promo_variant['variant_id'],
					'label'      => $label_parts ? implode(' / ', $label_parts) : ('#' . (int)$promo_variant['variant_id']),
					'sku'        => $promo_variant['sku'],
					'is_default' => (int)$promo_variant['variant_id'] === $default_variant_id
				);
			}

			$variant_label_map = array();

			foreach ($data['promo_variants'] as $promo_variant) {
				$variant_label_map[$promo_variant['variant_id']] = $promo_variant['label'];
			}

			// Labels for variant rows that came from POST after validation failure.
			foreach (array('product_specials', 'product_discounts') as $promo_list_key) {
				foreach ($data[$promo_list_key] as &$promo_list_row) {
					if (!empty($promo_list_row['variant_id'])) {
						$promo_list_row['variant_label'] = isset($variant_label_map[$promo_list_row['variant_id']]) ? $variant_label_map[$promo_list_row['variant_id']] : ('#' . (int)$promo_list_row['variant_id']);
					} else {
						$promo_list_row['variant_label'] = '';
					}
				}
			}

			unset($promo_list_row);

			$variants_specials_map = $this->model_catalog_product_configurable->getVariantsSpecials($product_id_for_form);

			foreach ($variants_specials_map as $map_variant_id => $map_rows) {
				foreach ($map_rows as $map_row) {
					$data['product_specials'][] = array(
						'variant_id'        => (int)$map_variant_id,
						'variant_label'     => isset($variant_label_map[$map_variant_id]) ? $variant_label_map[$map_variant_id] : ('#' . (int)$map_variant_id),
						'customer_group_id' => $map_row['customer_group_id'],
						'priority'          => $map_row['priority'],
						'price'             => $map_row['price'],
						'date_start'        => ($map_row['date_start'] != '0000-00-00') ? $map_row['date_start'] : '',
						'date_end'          => ($map_row['date_end'] != '0000-00-00') ? $map_row['date_end'] : '',
						'auto_renew'        => !empty($map_row['auto_renew']),
						'date_added'        => $map_row['date_added']
					);
				}
			}

			$variants_discounts_map = $this->model_catalog_product_configurable->getVariantsDiscounts($product_id_for_form);

			foreach ($variants_discounts_map as $map_variant_id => $map_rows) {
				foreach ($map_rows as $map_row) {
					$data['product_discounts'][] = array(
						'variant_id'        => (int)$map_variant_id,
						'variant_label'     => isset($variant_label_map[$map_variant_id]) ? $variant_label_map[$map_variant_id] : ('#' . (int)$map_variant_id),
						'customer_group_id' => $map_row['customer_group_id'],
						'quantity'          => $map_row['quantity'],
						'priority'          => $map_row['priority'],
						'price'             => $map_row['price'],
						'date_start'        => ($map_row['date_start'] != '0000-00-00') ? $map_row['date_start'] : '',
						'date_end'          => ($map_row['date_end'] != '0000-00-00') ? $map_row['date_end'] : '',
						'auto_renew'        => !empty($map_row['auto_renew']),
						'date_added'        => $map_row['date_added']
					);
				}
			}
		} else {
			foreach (array('product_specials', 'product_discounts') as $promo_list_key) {
				foreach ($data[$promo_list_key] as &$promo_list_row) {
					$promo_list_row['variant_id'] = 0;
					$promo_list_row['variant_label'] = '';
				}
			}

			unset($promo_list_row);
		}

		if (isset($this->request->post['product_gift'])) {
			$product_gifts = $this->request->post['product_gift'];
		} elseif (isset($this->request->get['product_id'])) {
			$product_gifts = $this->model_catalog_product->getProductGifts($this->request->get['product_id']);
		} else {
			$product_gifts = array();
		}

		$data['product_gifts'] = array();

		foreach ($product_gifts as $product_gift) {
			$data['product_gifts'][] = array(
				'gift_product_id'   => $product_gift['gift_product_id'],
				'gift_product_name' => $product_gift['gift_product_name'] ?? '',
				'minimum_quantity'  => $product_gift['minimum_quantity'],
				'date_start'        => ($product_gift['date_start'] != '0000-00-00') ? $product_gift['date_start'] : '',
				'date_end'          => ($product_gift['date_end'] != '0000-00-00') ? $product_gift['date_end'] : '',
				'auto_renew'        => !empty($product_gift['auto_renew']),
				'date_added'        => $product_gift['date_added'] ?? '0000-00-00 00:00:00'
			);
		}

		if (isset($this->request->post['product_bxgy'])) {
			$product_bxgy_rules = $this->request->post['product_bxgy'];
		} elseif (isset($this->request->get['product_id'])) {
			$product_bxgy_rules = $this->model_catalog_product->getProductBxgy($this->request->get['product_id']);
		} else {
			$product_bxgy_rules = array();
		}

		$data['product_bxgy_rules'] = array();

		foreach ($product_bxgy_rules as $product_bxgy) {
			$data['product_bxgy_rules'][] = array(
				'product_bxgy_id'    => $product_bxgy['product_bxgy_id'] ?? 0,
				'reward_product_id'  => $product_bxgy['reward_product_id'],
				'reward_product_name' => $product_bxgy['reward_product_name'] ?? '',
				'trigger_quantity'   => $product_bxgy['trigger_quantity'],
				'discount_type'      => $product_bxgy['discount_type'],
				'discount_value'     => $product_bxgy['discount_value'],
				'date_start'         => ($product_bxgy['date_start'] != '0000-00-00') ? $product_bxgy['date_start'] : '',
				'date_end'           => ($product_bxgy['date_end'] != '0000-00-00') ? $product_bxgy['date_end'] : '',
				'auto_renew'         => !empty($product_bxgy['auto_renew']),
				'date_added'         => $product_bxgy['date_added'] ?? '0000-00-00 00:00:00'
			);
		}

		if (isset($this->request->post['product_customer_group_price'])) {
			$product_customer_group_prices = $this->request->post['product_customer_group_price'];
		} elseif (isset($this->request->get['product_id'])) {
			$product_customer_group_prices = $this->model_catalog_product->getProductCustomerGroupPrices($this->request->get['product_id']);
		} else {
			$product_customer_group_prices = array();
		}

		$data['product_customer_group_prices'] = array();

		foreach ($product_customer_group_prices as $product_customer_group_price) {
			$data['product_customer_group_prices'][] = array(
				'customer_group_id' => $product_customer_group_price['customer_group_id'],
				'price'             => $product_customer_group_price['price']
			);
		}

		// Image
		if (isset($this->request->post['image'])) {
			$data['image'] = $this->request->post['image'];
		} elseif (!empty($product_info)) {
			$data['image'] = $product_info['image'];
		} else {
			$data['image'] = '';
		}

		$this->load->model('tool/image');

		if (isset($this->request->post['image']) && is_file(DIR_IMAGE . $this->request->post['image'])) {
			$data['thumb'] = $this->model_tool_image->resize($this->request->post['image'], 260, 200);
		} elseif (!empty($product_info) && is_file(DIR_IMAGE . $product_info['image'])) {
			$data['thumb'] = $this->model_tool_image->resize($product_info['image'], 260, 200);
		} else {
			$data['thumb'] = $this->model_tool_image->resize('no_image.png', 260, 200);
		}

		$data['placeholder'] = $this->model_tool_image->resize('no_image.png', 260, 200);

		// Images
		if (isset($this->request->post['product_image'])) {
			$product_images = $this->request->post['product_image'];
		} elseif (isset($this->request->get['product_id'])) {
			$product_images = $this->model_catalog_product->getProductImages($this->request->get['product_id']);
		} else {
			$product_images = array();
		}

		$data['text_all_languages'] = $this->language->get('text_all_languages');
		$data['product_images_global'] = array();
		$data['product_images_by_lang'] = array();

		// Separate into global (language_id is NULL/empty) and per-language
		$images_global = array();
		$images_by_lang = array();

		foreach ($product_images as $pi) {
			$lang_id = isset($pi['language_id']) ? $pi['language_id'] : null;
			if (empty($lang_id)) {
				$images_global[] = $pi;
			} else {
				$lang = (int) $lang_id;
				if (!isset($images_by_lang[$lang])) {
					$images_by_lang[$lang] = array();
				}
				$images_by_lang[$lang][] = $pi;
			}
		}

		foreach ($images_global as $product_image) {
			if (is_file(DIR_IMAGE . $product_image['image'])) {
				$image = $product_image['image'];
				$thumb = $product_image['image'];
			} else {
				$image = '';
				$thumb = 'no_image.png';
			}

			$data['product_images_global'][] = array(
				'image'       => $image,
				'thumb'       => $this->model_tool_image->resize($thumb, 100, 100),
				'sort_order'  => $product_image['sort_order'],
				'language_id' => ''
			);
		}

		foreach ($images_by_lang as $lang_id => $lang_images) {
			$data['product_images_by_lang'][$lang_id] = array();
			foreach ($lang_images as $product_image) {
				if (is_file(DIR_IMAGE . $product_image['image'])) {
					$image = $product_image['image'];
					$thumb = $product_image['image'];
				} else {
					$image = '';
					$thumb = 'no_image.png';
				}

				$data['product_images_by_lang'][$lang_id][] = array(
					'image'       => $image,
					'thumb'       => $this->model_tool_image->resize($thumb, 100, 100),
					'sort_order'  => $product_image['sort_order'],
					'language_id' => $lang_id
				);
			}
		}

		// Video
		if (isset($this->request->post['video_type']) && isset($this->request->post['video'])) {
			$data['video_type'] = $this->request->post['video_type'];
			$data['video'] = $this->request->post['video'];
		} elseif (isset($this->request->get['product_id'])) {
			$product_videos = $this->model_catalog_product->getProductVideos($this->request->get['product_id']);
			if (!empty($product_videos)) {
				$first_video = $product_videos[0];
				$data['video_type'] = $first_video['video_type'];
				$data['video'] = $first_video['video'];
			} else {
				$data['video_type'] = '';
				$data['video'] = '';
			}
		} else {
			$data['video_type'] = '';
			$data['video'] = '';
		}

		$video_id = $this->extractYouTubeId((string)$data['video']);
		$data['video_youtube_id'] = preg_match('/^[A-Za-z0-9_-]{11}$/', $video_id) ? $video_id : '';

		$data['video_thumb'] = $this->model_tool_image->resize('video_placeholder.svg', 100, 100);
		$data['video_placeholder'] = $this->model_tool_image->resize('video_placeholder.svg', 100, 100);

		// 3D Model
		if (isset($this->request->post['model_3d'])) {
			$data['model_3d'] = $this->request->post['model_3d'];
		} elseif (!empty($product_info)) {
			$data['model_3d'] = $product_info['model_3d'];
		} else {
			$data['model_3d'] = '';
		}

		if (!empty($data['model_3d']) && is_file(DIR_IMAGE . $data['model_3d'])) {
			$data['model_3d_thumb'] = $this->model_tool_image->resize('model_3d_placeholder.svg', 100, 100);
		} else {
			$data['model_3d_thumb'] = $this->model_tool_image->resize('model_3d_placeholder.svg', 100, 100);
		}
		$data['model_3d_placeholder'] = $this->model_tool_image->resize('model_3d_placeholder.svg', 100, 100);

		// 360° Image
		if (isset($this->request->post['image_360'])) {
			$data['image_360'] = $this->request->post['image_360'];
		} elseif (!empty($product_info)) {
			$data['image_360'] = $product_info['image_360'];
		} else {
			$data['image_360'] = '';
		}

		$data['image_360_thumb'] = $this->model_tool_image->resize('image_360_placeholder.svg', 100, 100);
		$data['image_360_placeholder'] = $this->model_tool_image->resize('image_360_placeholder.svg', 100, 100);

		// Downloads
		$this->load->model('catalog/download');

		if (isset($this->request->post['product_download'])) {
			$product_downloads = $this->request->post['product_download'];
		} elseif (isset($this->request->get['product_id'])) {
			$product_downloads = $this->model_catalog_product->getProductDownloads($this->request->get['product_id']);
		} else {
			$product_downloads = array();
		}

		$data['product_downloads'] = array();

		foreach ($product_downloads as $download_id) {
			$download_info = $this->model_catalog_download->getDownload($download_id);

			if ($download_info) {
				$data['product_downloads'][] = array(
					'download_id' => $download_info['download_id'],
					'name'        => $download_info['name']
				);
			}
		}

		// Product files (public downloads shown on the product page)
		$this->load->model('catalog/product_file');

		if (isset($this->request->post['product_file']) && is_array($this->request->post['product_file'])) {
			$product_files = $this->request->post['product_file'];
		} elseif (isset($this->request->get['product_id'])) {
			$product_files = array();

			foreach ($this->model_catalog_product_file->getProductFiles($this->request->get['product_id']) as $file_row) {
				$file_row['name'] = $this->model_catalog_product_file->getFileDescriptions($file_row['product_file_id']);

				$product_files[] = $file_row;
			}
		} else {
			$product_files = array();
		}

		$data['product_files'] = array();

		foreach ($product_files as $index => $file) {
			if (!is_array($file) || empty($file['storage_key'])) {
				continue;
			}

			$names = array();

			foreach ($data['languages'] as $language) {
				$names[$language['language_id']] = isset($file['name'][$language['language_id']]) ? (string)$file['name'][$language['language_id']] : '';
			}

			$file_size = isset($file['file_size']) ? (int)$file['file_size'] : 0;

			$data['product_files'][] = array(
				'product_file_id'      => isset($file['product_file_id']) ? (int)$file['product_file_id'] : 0,
				'storage_key'          => (string)$file['storage_key'],
				'original_name'        => isset($file['original_name']) ? (string)$file['original_name'] : '',
				'file_size'            => $file_size,
				'file_size_label'      => $this->formatFileSize($file_size),
				'mime_type'            => isset($file['mime_type']) ? (string)$file['mime_type'] : '',
				'sort_order'           => isset($file['sort_order']) ? (int)$file['sort_order'] : (int)$index,
				'status'               => !empty($file['status']),
				'downloads_count'      => isset($file['downloads_count']) ? (int)$file['downloads_count'] : 0,
				'date_last_downloaded' => !empty($file['date_last_downloaded']) ? (string)$file['date_last_downloaded'] : '',
				'name'                 => $names,
			);
		}

		$data['product_file_allowed_extensions'] = implode(', ', $this->productFileAllowedExtensions());
		$data['product_file_max_size'] = $this->formatFileSize((int)$this->config->get('config_file_max_size'));

		if (isset($this->request->post['product_related'])) {
			$products = $this->request->post['product_related'];
		} elseif (isset($this->request->get['product_id'])) {
			$products = $this->model_catalog_product->getProductRelated($this->request->get['product_id']);
		} else {
			$products = array();
		}

		$data['product_relateds'] = array();

		if ($products) {
			$related_map = $this->model_catalog_product->getProductsByIds($products);

			foreach ($products as $product_id) {
				$related_info = isset($related_map[(int)$product_id]) ? $related_map[(int)$product_id] : null;

				if ($related_info) {
					$data['product_relateds'][] = array(
						'product_id' => $related_info['product_id'],
						'name'       => $related_info['name']
					);
				}
			}
		}

		if (isset($this->request->post['product_upsell'])) {
			$products = $this->request->post['product_upsell'];
		} elseif (isset($this->request->get['product_id'])) {
			$products = $this->model_catalog_product->getProductUpsell($this->request->get['product_id']);
		} else {
			$products = array();
		}

		$data['product_upsells'] = array();

		if ($products) {
			$upsell_map = $this->model_catalog_product->getProductsByIds($products);

			foreach ($products as $product_id) {
				$upsell_info = isset($upsell_map[(int)$product_id]) ? $upsell_map[(int)$product_id] : null;

				if ($upsell_info) {
					$data['product_upsells'][] = array(
						'product_id' => $upsell_info['product_id'],
						'name'       => $upsell_info['name']
					);
				}
			}
		}

		if (isset($this->request->post['product_accessory'])) {
			$products = $this->request->post['product_accessory'];
		} elseif (isset($this->request->get['product_id'])) {
			$products = $this->model_catalog_product->getProductAccessory($this->request->get['product_id']);
		} else {
			$products = array();
		}

		$data['product_accessories'] = array();

		if ($products) {
			$accessory_map = $this->model_catalog_product->getProductsByIds($products);

			foreach ($products as $product_id) {
				$accessory_info = isset($accessory_map[(int)$product_id]) ? $accessory_map[(int)$product_id] : null;

				if ($accessory_info) {
					$data['product_accessories'][] = array(
						'product_id' => $accessory_info['product_id'],
						'name'       => $accessory_info['name']
					);
				}
			}
		}

		if (isset($this->request->post['product_fbt'])) {
			$products = $this->request->post['product_fbt'];
		} elseif (isset($this->request->get['product_id'])) {
			$products = $this->model_catalog_product->getProductFbt($this->request->get['product_id']);
		} else {
			$products = array();
		}

		$data['product_fbt'] = array();

		if ($products) {
			$fbt_map = $this->model_catalog_product->getProductsByIds($products);

			foreach ($products as $product_id) {
				$fbt_info = isset($fbt_map[(int)$product_id]) ? $fbt_map[(int)$product_id] : null;

				if ($fbt_info) {
					$data['product_fbt'][] = array(
						'product_id' => $fbt_info['product_id'],
						'name'       => $fbt_info['name']
					);
				}
			}
		}

		if (isset($this->request->post['product_similar'])) {
			$products = $this->request->post['product_similar'];
		} elseif (isset($this->request->get['product_id'])) {
			$products = $this->model_catalog_product->getProductSimilar($this->request->get['product_id']);
		} else {
			$products = array();
		}

		$data['product_similars'] = array();

		if ($products) {
			$similar_map = $this->model_catalog_product->getProductsByIds($products);

			foreach ($products as $product_id) {
				$similar_info = isset($similar_map[(int)$product_id]) ? $similar_map[(int)$product_id] : null;

				if ($similar_info) {
					$data['product_similars'][] = array(
						'product_id' => $similar_info['product_id'],
						'name'       => $similar_info['name']
					);
				}
			}
		}

		if (isset($this->request->post['product_related_category'])) {
			$category_ids = $this->request->post['product_related_category'];
		} elseif (isset($this->request->get['product_id'])) {
			$category_ids = $this->model_catalog_product->getProductRelatedCategories($this->request->get['product_id']);
		} else {
			$category_ids = array();
		}

		$data['product_related_categories'] = array();

		foreach ($category_ids as $category_id) {
			$category_info = $this->model_catalog_category->getCategory($category_id);

			if ($category_info) {
				$data['product_related_categories'][] = array(
					'category_id' => $category_info['category_id'],
					'name'        => ($category_info['path'] ? $category_info['path'] . ' &gt; ' . $category_info['name'] : $category_info['name'])
				);
			}
		}

		if (isset($this->request->post['points'])) {
			$data['points'] = $this->request->post['points'];
		} elseif (!empty($product_info)) {
			$data['points'] = $product_info['points'];
		} else {
			$data['points'] = '';
		}

		if (isset($this->request->post['product_reward'])) {
			$data['product_reward'] = $this->request->post['product_reward'];
		} elseif (isset($this->request->get['product_id'])) {
			$data['product_reward'] = $this->model_catalog_product->getProductRewards($this->request->get['product_id']);
		} else {
			$data['product_reward'] = array();
		}

		if (isset($this->request->post['product_seo_url'])) {
			$data['product_seo_url'] = $this->request->post['product_seo_url'];
		} elseif (isset($this->request->get['product_id'])) {
			$data['product_seo_url'] = $this->model_catalog_product->getProductSeoUrls($this->request->get['product_id']);
		} else {
			$data['product_seo_url'] = array();
		}

		if (isset($this->request->post['product_layout'])) {
			$data['product_layout'] = $this->request->post['product_layout'];
		} elseif (isset($this->request->get['product_id'])) {
			$data['product_layout'] = $this->model_catalog_product->getProductLayouts($this->request->get['product_id']);
		} else {
			$data['product_layout'] = array();
		}

		$this->load->model('design/layout');

		foreach ($data['stores'] as &$store) {
			$store_id = (int)$store['store_id'];
			$selected_layout_id = isset($data['product_layout'][$store_id]) ? (int)$data['product_layout'][$store_id] : 0;

			$store['layouts'] = $this->model_design_layout->getLayoutsForStore($store_id, $selected_layout_id);
		}
		unset($store);

		$this->load->language('catalog/product_configurable');

		$this->load->model('catalog/product_bundle');

		$data['product_bundles'] = array();

		if (isset($this->request->get['product_id'])) {
			$bundle_results = $this->model_catalog_product_bundle->getBundlesByProduct((int) $this->request->get['product_id']);

			foreach ($bundle_results as $bundle) {
				$bundle_products = $this->model_catalog_product_bundle->getBundleProducts($bundle['bundle_id']);
				$products_for_template = array();

				$bundle_product_ids = array();

				foreach ($bundle_products as $line) {
					$bundle_product_ids[] = is_array($line) ? (int)$line['product_id'] : (int)$line;
				}

				$bundle_configurable_map = array();

				if (!empty($bundle_product_ids)) {
					$cfg_query = $this->db->query("SELECT product_id FROM " . DB_PREFIX . "product_configurable WHERE product_id IN (" . implode(',', array_map('intval', array_unique($bundle_product_ids))) . ") AND is_configurable = '1'");

					foreach ($cfg_query->rows as $cfg_row) {
						$bundle_configurable_map[(int)$cfg_row['product_id']] = true;
					}
				}

				foreach ($bundle_products as $line) {
					$product_id = is_array($line) ? (int)$line['product_id'] : (int)$line;
					$variant_id = (is_array($line) && isset($line['variant_id'])) ? (int)$line['variant_id'] : 0;
					$product_info = $this->model_catalog_product->getProduct($product_id);

					if ($product_info) {
						$variant_label = '';

						if ($variant_id > 0) {
							$variant_label = $this->getBundleVariantLabel($product_id, $variant_id);
						}

						$products_for_template[] = array(
							'product_id'      => $product_info['product_id'],
							'variant_id'      => $variant_id,
							'name'            => $product_info['name'] . ($variant_label !== '' ? ' — ' . $variant_label : ''),
							'price'           => $this->currency->format($product_info['price'], $this->config->get('config_currency')),
							'variant_label'   => $variant_label,
							'is_configurable' => isset($bundle_configurable_map[$product_id])
						);
					}
				}

				$data['product_bundles'][] = array(
					'bundle_id'       => $bundle['bundle_id'],
					'discount_type'   => $bundle['discount_type'],
					'discount_value'  => $bundle['discount_value'],
					'date_start'      => ($bundle['date_start'] != '0000-00-00') ? $bundle['date_start'] : '',
					'date_end'        => ($bundle['date_end'] != '0000-00-00') ? $bundle['date_end'] : '',
					'auto_renew'      => (int) $bundle['auto_renew'],
					'date_added'      => $bundle['date_added'] ?? '0000-00-00 00:00:00',
					'products'        => $products_for_template,
					'product_ids_csv' => $this->model_catalog_product_bundle->encodeBundleLinesCsv($bundle_products)
				);
			}
		}

		$data['all_promotions'] = array_merge(
			array_map(fn($v, $k) => ['promo_type' => 'discount', 'row_index' => $k] + $v,
				$data['product_discounts'], array_keys($data['product_discounts'])),
			array_map(fn($v, $k) => ['promo_type' => 'special', 'row_index' => $k] + $v,
				$data['product_specials'], array_keys($data['product_specials'])),
			array_map(fn($v, $k) => ['promo_type' => 'gift', 'row_index' => $k] + $v,
				$data['product_gifts'], array_keys($data['product_gifts'])),
			array_map(fn($v, $k) => ['promo_type' => 'bxgy', 'row_index' => $k] + $v,
				$data['product_bxgy_rules'], array_keys($data['product_bxgy_rules'])),
			array_map(fn($v, $k) => ['promo_type' => 'bundle', 'row_index' => $k] + $v,
				$data['product_bundles'], array_keys($data['product_bundles']))
		);

		$typeSort = ['discount' => 0, 'special' => 1, 'gift' => 2, 'bxgy' => 3, 'bundle' => 4];

		usort($data['all_promotions'], fn($a, $b) => (
			$cmp = strcmp($b['date_added'] ?? '0000-00-00 00:00:00', $a['date_added'] ?? '0000-00-00 00:00:00')
		) ? $cmp : (
			($a['row_index'] * 5 + ($typeSort[$a['promo_type']] ?? 0))
			<=>
			($b['row_index'] * 5 + ($typeSort[$b['promo_type']] ?? 0))
		));

		$data['discount_row'] = count($data['product_discounts']);
		$data['special_row']  = count($data['product_specials']);
		$data['gift_row']     = count($data['product_gifts']);

		// Reference date used by the admin UI to tell running / expired / scheduled promotions apart
		$data['promo_today'] = date('Y-m-d');

		// Holiday-sale rows are not editable here (they are filtered out of
		// the promo lists above); tell the operator the product takes part.
		$data['holiday_sale_notice'] = '';

		if ($product_id_for_form) {
			$campaigns = (new \Dockercart\Catalog\HolidaySales($this->registry))->campaignsForProduct($product_id_for_form, (int)$this->config->get('config_language_id'));
			$names = array();

			foreach ($campaigns as $campaign) {
				$names[] = $campaign['name'] !== '' ? $campaign['name'] : ('#' . $campaign['holiday_sale_id']);
			}

			if ($names) {
				$data['holiday_sale_notice'] = sprintf($this->language->get('text_holiday_sale_notice'), implode(', ', $names));
			}
		}
		$data['bxgy_row']     = count($data['product_bxgy_rules']);
		$data['bundle_row']   = count($data['product_bundles']);

		$data['dockercart_version'] = defined('DOCKERCART_VERSION') ? DOCKERCART_VERSION : '';

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('catalog/product_form', $data));
	}

	private function decodeDescriptionFields($descriptions, $fields = array()) {
		if (!is_array($descriptions)) {
			return array();
		}

		foreach ($descriptions as $language_id => $description) {
			if (!is_array($description)) {
				continue;
			}

			foreach ($fields as $field) {
				if (isset($description[$field])) {
					$descriptions[$language_id][$field] = $this->decodeHtmlEntitiesForDisplay($description[$field]);
				}
			}
		}

		return $descriptions;
	}

	private function decodeHtmlEntitiesForDisplay($value) {
		if (!is_scalar($value)) {
			return '';
		}

		$decoded = (string)$value;

		for ($i = 0; $i < 10; $i++) {
			$next = html_entity_decode($decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');

			if ($next === $decoded) {
				break;
			}

			$decoded = $next;
		}

		return $decoded;
	}

	private function isValidDecimalValue($value) {
		return DockercartProductRules::isValidDecimal($value);
	}

	private function normalizeDecimal($value, $default = 0.0) {
		return DockercartProductRules::normalizeDecimal($value, $default);
	}

	private function formatQuantityForDisplay($value) {
		$formatted = number_format((float)$value, 2, '.', '');

		return rtrim(rtrim($formatted, '0'), '.');
	}

	private function isQuantityMultiple($quantity, $step) {
		return DockercartProductRules::isQuantityMultiple($quantity, $step);
	}

	protected function validateForm() {
		if (!$this->user->hasPermission('modify', 'catalog/product')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		// Field rules shared with the REST API (POST/PATCH /v1/products).
		$product_rules = new DockercartProductRules($this->registry);
		$product_errors = $product_rules->validate((array)$this->request->post, isset($this->request->get['product_id']) ? (int)$this->request->get['product_id'] : 0);

		foreach ($product_errors as $key => $value) {
			$this->error[$key] = $value;
		}

		// Bundles: a configurable product cannot be added without an exact variant.
		if (!empty($this->request->post['product_bundle']) && is_array($this->request->post['product_bundle'])) {
			$this->load->model('catalog/product_bundle');

			$current_product_id = isset($this->request->get['product_id']) ? (int)$this->request->get['product_id'] : 0;

			foreach ($this->request->post['product_bundle'] as $bundle_entry) {
				if (empty($bundle_entry['bundle_product_ids']) || empty($bundle_entry['discount_value'])) {
					continue;
				}

				$lines = $this->buildBundleLines($current_product_id, explode(',', (string)$bundle_entry['bundle_product_ids']));

				if (count($lines) >= 2 && !empty($this->model_catalog_product_bundle->findConfigurableWithoutVariant($lines))) {
					$this->error['bundle_variant'] = $this->language->get('error_bundle_variant_required');
					$this->error['warning'] = $this->language->get('error_bundle_variant_required');
					break;
				}
			}
		}

		// A configurable product must have a default variant selected, otherwise
		// the storefront cannot determine which variant to show first.
		if (isset($this->request->get['product_id'])) {
			$configurable_query = $this->db->query("SELECT pc.default_variant_id, (SELECT COUNT(*) FROM " . DB_PREFIX . "product_variant pv WHERE pv.product_id = pc.product_id AND pv.status = '1') AS active_variants FROM " . DB_PREFIX . "product_configurable pc WHERE pc.product_id = '" . (int)$this->request->get['product_id'] . "' AND pc.is_configurable = '1'");

			if ($configurable_query->num_rows) {
				$configurable = $configurable_query->row;

				if ((int)$configurable['active_variants'] > 0) {
					$default_valid = !empty($configurable['default_variant_id']) && $this->db->query("SELECT variant_id FROM " . DB_PREFIX . "product_variant WHERE variant_id = '" . (int)$configurable['default_variant_id'] . "' AND product_id = '" . (int)$this->request->get['product_id'] . "' AND status = '1'")->num_rows;

					if (!$default_valid) {
						$this->error['default_variant'] = $this->language->get('error_default_variant');
					}
				}
			}
		}

		if ($this->error && !isset($this->error['warning'])) {
			$this->error['warning'] = $this->language->get('error_warning');
		}

		return !$this->error;
	}

	protected function validateDelete() {
		if (!$this->user->hasPermission('modify', 'catalog/product')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}

	protected function validateCopy() {
		if (!$this->user->hasPermission('modify', 'catalog/product')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}

	/**
	 * AJAX upload of a product file (PDF instruction, datasheet, ...).
	 *
	 * The payload is stored outside the webroot immediately; the product form
	 * keeps the returned metadata in hidden inputs and the DB row is written on
	 * save (ModelCatalogProductFile::saveFiles).
	 */
	public function fileUpload() {
		$this->load->language('catalog/product');

		$json = array();

		if (!$this->user->hasPermission('modify', 'catalog/product')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$original_name = '';
		$file = array();

		if (!isset($json['error'])) {
			$this->load->model('catalog/product_file');

			$file = isset($this->request->files['file']) ? $this->request->files['file'] : array();

			if (empty($file['name']) || empty($file['tmp_name']) || !is_file($file['tmp_name'])) {
				$json['error'] = $this->language->get('error_upload');
			} else {
				$original_name = basename(html_entity_decode((string)$file['name'], ENT_QUOTES, 'UTF-8'));

				if (utf8_strlen($original_name) < 3 || utf8_strlen($original_name) > 128) {
					$json['error'] = $this->language->get('error_filename');
				}

				if ((int)$file['error'] != UPLOAD_ERR_OK) {
					$json['error'] = $this->language->get('error_upload_' . (int)$file['error']);
				}

				if (!isset($json['error'])) {
					$upload_error = $this->validateProductFileUpload($file, $original_name);

					if ($upload_error !== null) {
						$json['error'] = $this->language->get($upload_error);
					}
				}

				$max_size = (int)$this->config->get('config_file_max_size');

				if (!isset($json['error']) && $max_size > 0 && (int)$file['size'] > $max_size) {
					$json['error'] = sprintf($this->language->get('error_file_size'), $this->formatFileSize($max_size));
				}
			}
		}

		if (!isset($json['error'])) {
			$directory = $this->model_catalog_product_file->getStorageDirectory();
			$storage_key = $this->model_catalog_product_file->createStorageKey($original_name);

			if ($directory === '' || !move_uploaded_file($file['tmp_name'], $directory . $storage_key)) {
				$json['error'] = $this->language->get('error_upload_move');
			} else {
				$json['file'] = array(
					'storage_key'   => $storage_key,
					'original_name' => $original_name,
					'file_size'     => (int)filesize($directory . $storage_key),
					'mime_type'     => (string)$file['type'],
				);
				$json['success'] = $this->language->get('text_file_uploaded');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * AJAX removal of a product file from the form. A persisted file is removed
	 * by id (row + payload); a not-yet-saved upload only has a storage key.
	 */
	public function fileDelete() {
		$this->load->language('catalog/product');

		$json = array();

		if (!$this->user->hasPermission('modify', 'catalog/product')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($json['error'])) {
			$this->load->model('catalog/product_file');

			$product_file_id = isset($this->request->post['product_file_id']) ? (int)$this->request->post['product_file_id'] : 0;

			if ($product_file_id) {
				$this->model_catalog_product_file->deleteFile($product_file_id);
			} else {
				$storage_key = isset($this->request->post['storage_key']) ? (string)$this->request->post['storage_key'] : '';

				if ($storage_key !== '') {
					$this->model_catalog_product_file->deleteUploadedFile($storage_key);
				}
			}

			$json['success'] = $this->language->get('text_file_deleted');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function updateImage() {
		$json = array();

		if (!$this->user->hasPermission('modify', 'catalog/product')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($this->request->post['product_id']) || !isset($this->request->post['image'])) {
			$json['error'] = 'Invalid request';
		}

		if (!isset($json['error'])) {
			$this->load->model('catalog/product');
			$this->model_catalog_product->updateProductImage((int)$this->request->post['product_id'], $this->request->post['image']);
			$json['success'] = 'Image updated';
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function updateField() {
		$json = array();

		if (!$this->user->hasPermission('modify', 'catalog/product')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($this->request->post['product_id']) || !isset($this->request->post['field']) || !isset($this->request->post['value'])) {
			$json['error'] = 'Invalid request';
		}

		if (!isset($json['error'])) {
			$product_id = (int)$this->request->post['product_id'];
			$field = $this->request->post['field'];
			$value = $this->request->post['value'];

			$this->load->model('catalog/product');

			if ($field === 'model') {
				$val = trim((string)$value);

				if (utf8_strlen($val) < 1 || utf8_strlen($val) > 64) {
					$json['error'] = $this->language->get('error_model');
				} else {
					$this->model_catalog_product->updateProductField($product_id, array('model' => $val));
					$json['success'] = true;
					$json['value_html'] = htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
				}
			} elseif ($field === 'manufacturer') {
				$manufacturer_id = (int)$value;

				$this->load->model('catalog/manufacturer');

				$manufacturer_info = $manufacturer_id ? $this->model_catalog_manufacturer->getManufacturer($manufacturer_id) : null;

				if ($manufacturer_id && !$manufacturer_info) {
					$json['error'] = 'Invalid manufacturer';
				} else {
					$this->model_catalog_product->updateProductManufacturer($product_id, $manufacturer_id);
					$json['success'] = true;

					$this->load->language('catalog/product');
					$json['value_html'] = $manufacturer_info ? htmlspecialchars($manufacturer_info['name'], ENT_QUOTES, 'UTF-8') : $this->language->get('text_none');
				}
			} elseif ($field === 'status') {
				$val = (int)$value;

				if ($val !== 0 && $val !== 1) {
					$json['error'] = 'Invalid status value';
				} else {
					$this->model_catalog_product->updateProductField($product_id, array('status' => $val));
					$json['success'] = true;

					$this->load->language('catalog/product');
					if ($val) {
						$json['value_html'] = '<span class="label label-success">' . $this->language->get('text_enabled') . '</span>';
					} else {
						$json['value_html'] = '<span class="label label-danger">' . $this->language->get('text_disabled') . '</span>';
					}
				}
			} elseif ($field === 'quantity') {
				$normalized = $this->normalizeDecimal($value);

				if (!is_numeric(str_replace(',', '.', trim((string)$value))) || $normalized < 0) {
					$json['error'] = $this->language->get('error_invalid_quantity');
				} else {
					$this->model_catalog_product->updateProductField($product_id, array('quantity' => $normalized));
					$json['success'] = true;
					$display = $this->formatQuantityForDisplay($normalized);

					if ($normalized <= 0) {
						$json['value_html'] = '<span style="color:#e74c3c;font-weight:600;">' . $display . '</span>';
					} elseif ($normalized <= 5) {
						$json['value_html'] = '<span style="color:#e67e22;font-weight:600;">' . $display . '</span>';
					} else {
						$json['value_html'] = '<span style="color:#27ae60;font-weight:600;">' . $display . '</span>';
					}
				}
			} elseif ($field === 'price' || $field === 'special') {
				$this->load->language('catalog/product');

				$pc = new \ProductConfigurable($this->registry);

				if ($pc->isConfigurable($product_id)) {
					// Combined products are priced per variant — point the admin
					// to the product form instead of silently doing nothing.
					$json['error'] = $this->language->get('text_configurable_price');
				} else {
					$normalized_input = str_replace(',', '.', trim((string)$value));

					if (!is_numeric($normalized_input) || (float)$normalized_input < 0) {
						$json['error'] = $this->language->get('error_invalid_price');
					} else {
						$price_value = round((float)$normalized_input, 4);
						$product_query = $this->db->query("SELECT price, currency_id FROM " . DB_PREFIX . "product WHERE product_id = '" . (int)$product_id . "'");

						if (!$product_query->num_rows) {
							$json['error'] = 'Invalid product';
						} else {
							$currency_id = (int)$product_query->row['currency_id'];

							if ($field === 'price') {
								$this->model_catalog_product->updateProductField($product_id, array('price' => $price_value));
							} else {
								$special = $this->model_catalog_product->getActiveProductSpecial($product_id, (int)$this->config->get('config_customer_group_id'));

								if (!$special) {
									$json['error'] = 'Invalid special';
								} else {
									$this->model_catalog_product->updateProductSpecialPrice((int)$special['product_special_id'], $price_value);
								}
							}

							if (!isset($json['error'])) {
								$price_query = $this->db->query("SELECT price FROM " . DB_PREFIX . "product WHERE product_id = '" . (int)$product_id . "'");
								$special = $this->model_catalog_product->getActiveProductSpecial($product_id, (int)$this->config->get('config_customer_group_id'));

								$json['success'] = true;
								$json['value_html'] = $this->renderPriceCellHtml($product_id, false, (float)$price_query->row['price'], $currency_id, $special);
							}
						}
					}
				}
			} elseif ($field === 'categories') {
				$raw = isset($this->request->post['value']) ? $this->request->post['value'] : '';
				$category_ids = $raw ? array_map('intval', explode(',', $raw)) : array();

				$this->load->model('catalog/product');
				$this->model_catalog_product->updateProductCategories($product_id, $category_ids);

				$json['success'] = true;

				$main_cat_id = 0;
				$main_q = $this->db->query("SELECT main_category_id FROM " . DB_PREFIX . "product WHERE product_id = '" . (int)$product_id . "'");
				if ($main_q->num_rows) {
					$main_cat_id = (int)$main_q->row['main_category_id'];
				}

				$cat_display_parts = array();
				if ($category_ids) {
					$cat_query = $this->db->query("SELECT cd.category_id, cd.name FROM " . DB_PREFIX . "category_description cd WHERE cd.category_id IN (" . implode(',', array_map('intval', $category_ids)) . ") AND cd.language_id = '" . (int)$this->config->get('config_language_id') . "'");
					foreach ($cat_query->rows as $cat_row) {
						$name = htmlspecialchars($cat_row['name'], ENT_QUOTES, 'UTF-8');
						if ($main_cat_id && (int)$cat_row['category_id'] === $main_cat_id) {
							$cat_display_parts[] = '<strong>' . $name . '</strong>';
						} else {
							$cat_display_parts[] = $name;
						}
					}
				}

				$json['value_html'] = $cat_display_parts ? implode(', ', $cat_display_parts) : '';
			} else {
				$json['error'] = 'Invalid field';
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function getName() {
		$json = array();

		if (!$this->user->hasPermission('modify', 'catalog/product')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($this->request->get['product_id'])) {
			$json['error'] = 'Invalid request';
		}

		if (!isset($json['error'])) {
			$product_id = (int)$this->request->get['product_id'];

			$this->load->model('catalog/product');
			$this->load->model('localisation/language');

			$languages = $this->model_localisation_language->getLanguages();
			$descriptions = $this->model_catalog_product->getProductDescriptions($product_id);

			$names = array();

			foreach ($languages as $language) {
				$lid = $language['language_id'];
				$names[$lid] = isset($descriptions[$lid]) ? $descriptions[$lid]['name'] : '';
			}

			$json['success'] = true;
			$json['languages'] = array_values($languages);
			$json['names'] = $names;
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function updateNames() {
		$json = array();

		if (!$this->user->hasPermission('modify', 'catalog/product')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($this->request->post['product_id']) || !isset($this->request->post['names'])) {
			$json['error'] = 'Invalid request';
		}

		if (!isset($json['error'])) {
			$product_id = (int)$this->request->post['product_id'];
			$names = $this->request->post['names'];

			$this->load->model('catalog/product');
			$this->load->model('localisation/language');

			$languages = $this->model_localisation_language->getLanguages();

			$error_names = array();

			foreach ($languages as $language) {
				$lid = $language['language_id'];

				if (isset($names[$lid])) {
					$name = trim((string)$names[$lid]);

					if (utf8_strlen($name) < 1 || utf8_strlen($name) > 255) {
						$error_names[$lid] = $this->language->get('error_name');
					}
				}
			}

			if (!empty($error_names)) {
				$json['error'] = $this->language->get('error_name');
				$json['error_names'] = $error_names;
			} else {
				$this->model_catalog_product->updateProductNames($product_id, $names);
				$json['success'] = true;
				$json['value_html'] = htmlspecialchars($names[$this->config->get('config_language_id')] ?? '', ENT_QUOTES, 'UTF-8');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function autocomplete() {
		$json = array();

		// Search-as-you-type for the product list toolbar (name / model / all SKUs)
		if (isset($this->request->get['filter_search'])) {
			$filter_search = trim((string)$this->request->get['filter_search']);

			if ($filter_search !== '') {
				$this->load->model('catalog/product');
				$this->load->model('common/admin_search');

				$results = $this->getHybridProductResults($filter_search, 8);

				if ($results === null) {
					// Fallback: Manticore unavailable → SQL LIKE path
					$filter_data = array(
						'filter_search' => $filter_search,
						'sort'          => 'pd.name',
						'order'         => 'ASC',
						'start'         => 0,
						'limit'         => 8
					);

					$results = $this->model_catalog_product->getProducts($filter_data);
				}

				foreach ($results as $result) {
					$json[] = array(
						'id'       => $result['product_id'],
						'name'     => $result['name'],
						'subtitle' => $result['model'],
						'href'     => $this->url->link('catalog/product/edit', 'user_token=' . $this->session->data['user_token'] . '&product_id=' . $result['product_id'], true)
					);
				}
			}
		} elseif (isset($this->request->get['filter_name']) || isset($this->request->get['filter_model']) || isset($this->request->get['filter_sku'])) {
			$this->load->model('catalog/product');
			$this->load->model('catalog/option');
			$this->load->model('tool/image');

			$filter_name = $this->request->get['filter_name'] ?? '';
			$filter_model = $this->request->get['filter_model'] ?? '';
			$filter_sku = $this->request->get['filter_sku'] ?? '';
			$filter_any = (bool)($this->request->get['filter_any'] ?? false);

			$limit = (int)($this->request->get['limit'] ?? 5);

			$currency_code = (string)($this->request->get['currency_code'] ?? '');
			$currency_value = (float)($this->request->get['currency_value'] ?? 1.0);
			$customer_group_id = (int)($this->request->get['customer_group_id'] ?? 0);

			$format_currency = $currency_code ? $currency_code : $this->config->get('config_currency');

			$filter_data = array(
				'filter_name'  => $filter_name,
				'filter_model' => $filter_model,
				'filter_sku'   => $filter_sku,
				'start'        => 0,
				'limit'        => $limit
			);

			$this->load->model('common/admin_search');

			// Manticore path: single MATCH over name/model/SKU/variant codes (OR semantics for filter_any,
			// per-field MATCH otherwise). Falls back to the SQL LIKE path when Manticore is unavailable.
			$manticore_search = '';

			if ($filter_any) {
				$manticore_search = trim(implode(' ', array_filter(array($filter_name, $filter_model, $filter_sku))));
			} elseif ($filter_name !== '') {
				$manticore_search = $filter_name;
			} elseif ($filter_model !== '') {
				$manticore_search = $filter_model;
			} elseif ($filter_sku !== '') {
				$manticore_search = $filter_sku;
			}

			$results = null;

			if ($manticore_search !== '') {
				$results = $this->getHybridProductResults($manticore_search, $limit);
			}

			if ($results === null) {
				// Fallback: Manticore unavailable → SQL LIKE path (original behaviour)
				if ($filter_any) {
					// OR-search across name/model/SKU: run each filter separately and merge
					$results = array();
					$seen = array();

					foreach (array('filter_name' => $filter_name, 'filter_model' => $filter_model, 'filter_sku' => $filter_sku) as $filter_key => $filter_value) {
						if ($filter_value === '') {
							continue;
						}

						$single_filter = array('start' => 0, 'limit' => $limit * 3);
						$single_filter[$filter_key] = $filter_value;

						$rows = $this->model_catalog_product->getProducts($single_filter);

						foreach ($rows as $row) {
							if (!isset($seen[(int)$row['product_id']])) {
								$seen[(int)$row['product_id']] = true;
								$results[] = $row;
							}
						}
					}

					$results = array_slice($results, 0, $limit);
				} else {
					$results = $this->model_catalog_product->getProducts($filter_data);
				}
			}

			if ($results) {
				$product_ids = array_map('intval', array_column($results, 'product_id'));

				$configurable_map = array();
				$config_query = $this->db->query("SELECT product_id, is_configurable FROM " . DB_PREFIX . "product_configurable WHERE product_id IN (" . implode(',', $product_ids) . ")");

				foreach ($config_query->rows as $row) {
					$configurable_map[(int)$row['product_id']] = (bool)$row['is_configurable'];
				}

				$manufacturer_map = array();
				$manufacturer_query = $this->db->query("SELECT manufacturer_id, name FROM " . DB_PREFIX . "manufacturer WHERE manufacturer_id IN (" . implode(',', array_filter(array_map('intval', array_column($results, 'manufacturer_id')))) . ")");

				foreach ($manufacturer_query->rows as $row) {
					$manufacturer_map[(int)$row['manufacturer_id']] = $row['name'];
				}

				$pc = new \ProductConfigurable($this->registry);

				foreach ($results as $result) {
					$product_id = (int)$result['product_id'];
					$is_configurable = !empty($configurable_map[$product_id]);
					$currency_id = isset($result['currency_id']) ? (int)$result['currency_id'] : 0;

					// The search results are normalized for the admin's default
					// customer group; when the picker targets a specific order
					// customer group, re-apply the storefront catalog pricing for
					// that group so the displayed price matches what will be
					// charged (mirrors sale/order calculateProductPricing()).
					$display_price = (float)$this->currency->convertProductPrice($result['price'], $currency_id);

					if (!$is_configurable && $customer_group_id > 0) {
						// Единый калькулятор цены (та же формула, что в корзине
						// и админке заказов) — цена для группы заказа.
						$calculator = new \ProductPricingCalculator($this->registry, array(
							'customer_group_id' => $customer_group_id
						));

						$pricing = $calculator->calculate((int)$product_id, 0, 1);
						$display_price = (float)$this->currency->convertProductPrice($pricing['price'], $currency_id);
					}

					$price_text = $this->currency->format($display_price, $format_currency, $currency_value);

					$price_min = 0.0;
					$price_max = 0.0;
					$price_range_text = '';

					if ($is_configurable) {
						$range = $pc->getAggregatedPriceRange($product_id, $customer_group_id ? $customer_group_id : null);

						if ($range['min'] > 0 || $range['max'] > 0) {
							$price_min = (float)$this->currency->convertProductPrice($range['min'], $currency_id);
							$price_max = (float)$this->currency->convertProductPrice($range['max'], $currency_id);
							$price_range_text = $this->currency->format($price_min, $format_currency, $currency_value);

							if ($price_max > $price_min) {
								$price_range_text .= ' – ' . $this->currency->format($price_max, $format_currency, $currency_value);
							}
						}
					}

				$stock = array(
					'total'  => (float)$result['quantity'],
					'not_tracked' => !(bool)$result['subtract']
				);

				if ($is_configurable) {
					$aggregated = $pc->getAggregatedStock($product_id);
					$stock['total'] = $aggregated['total_stock'];
					$stock['variants_in_stock'] = $aggregated['variants_in_stock'];
					$stock['total_variants'] = $aggregated['total_variants'];
				}

				// Reservations held by active checkouts (counted against the
				// product's stock so the admin sees what is still sellable).
				$stock_reservation = new \DockercartStockReservation($this->registry);
				$reserved_total_map = $stock_reservation->getReservedTotalByProductIds([$product_id]);
				$stock['reserved'] = $reserved_total_map[$product_id] ?? 0.0;

					if ($result['image'] && is_file(DIR_IMAGE . $result['image'])) {
						$thumb = $this->model_tool_image->resize($result['image'], 40, 40);
					} else {
						$thumb = $this->model_tool_image->resize('no_image.png', 40, 40);
					}

					$option_data = array();

					$product_options = $this->model_catalog_product->getProductOptions($product_id);

					foreach ($product_options as $product_option) {
						$option_info = $this->model_catalog_option->getOption($product_option['option_id']);

						if ($option_info) {
							$product_option_value_data = array();

							foreach ($product_option['product_option_value'] as $product_option_value) {
								$option_value_info = $this->model_catalog_option->getOptionValue($product_option_value['option_value_id']);

								if ($option_value_info) {
									$option_price = (float)$product_option_value['price'];

									if ($option_price != 0) {
										$price_text_value = $this->currency->format($option_price, $format_currency, $currency_value);
									} else {
										$price_text_value = '';
									}

									$product_option_value_data[] = array(
										'product_option_value_id' => $product_option_value['product_option_value_id'],
										'option_value_id'         => $product_option_value['option_value_id'],
										'name'                    => $option_value_info['name'],
										'price'                   => (float)$product_option_value['price'] ? $this->currency->format($product_option_value['price'], $this->config->get('config_currency')) : false,
										'price_text'              => $price_text_value,
										'price_prefix'            => isset($product_option_value['price_prefix']) ? $product_option_value['price_prefix'] : '+'
									);
								}
							}

							$option_data[] = array(
								'product_option_id'    => $product_option['product_option_id'],
								'product_option_value' => $product_option_value_data,
								'option_id'            => $product_option['option_id'],
								'name'                 => $option_info['name'],
								'type'                 => $option_info['type'],
								'value'                => $product_option['value'],
								'required'             => $product_option['required']
							);
						}
					}

					$json[] = array(
						'product_id'       => $product_id,
						'name'             => strip_tags(html_entity_decode($result['name'], ENT_QUOTES, 'UTF-8')),
						'model'            => $result['model'],
						'sku'              => (string)($result['sku'] ?? ''),
						'manufacturer'     => $manufacturer_map[(int)$result['manufacturer_id']] ?? '',
						'quantity'         => $result['quantity'],
						'subtract'         => (bool)$result['subtract'],
						'status'           => (bool)$result['status'],
						'is_configurable'  => $is_configurable,
						'price'            => $result['price'],
						'price_text'       => $price_text,
						'price_min'        => $price_min,
						'price_max'        => $price_max,
						'price_range_text' => $price_range_text,
						'stock'            => $stock,
						'thumb'            => $thumb,
						'option'           => $option_data
					);
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Hybrid product search: Manticore finds & ranks, MySQL enriches.
	 *
	 * Returns full product rows (from the catalog product model) in Manticore
	 * relevance order, or null when Manticore is unavailable (caller falls
	 * back to the SQL LIKE path).
	 *
	 * @param string $search
	 * @param int    $limit
	 * @return array|null
	 */
	private function getHybridProductResults($search, $limit) {
		$search = trim((string)$search);

		if ($search === '') {
			return array();
		}

		$manticore = $this->model_common_admin_search->searchEntity('product', $search, array('limit' => $limit));

		if ($manticore === false) {
			return null;
		}

		$product_ids = array_column($manticore['results'], 'id');

		if (!$product_ids) {
			return array();
		}

		$rows = $this->model_catalog_product->getProducts(array(
			'filter_product_ids' => $product_ids,
			'start'              => 0,
			'limit'              => count($product_ids)
		));

		// Restore Manticore relevance order (getProducts sorts by name by default)
		$order = array_flip(array_map('intval', $product_ids));
		$ordered = array();

		foreach ($rows as $row) {
			$ordered[$order[(int)$row['product_id']]] = $row;
		}

		ksort($ordered);

		return array_values($ordered);
	}

	private function extractYouTubeId($value): string {
		$value = trim($value);
		if (preg_match('/^[A-Za-z0-9_-]{11}$/', $value)) {
			return $value;
		}
		$patterns = [
			'/(?:youtube\.com|youtu\.be|youtube-nocookie\.com)\/(?:watch\?v=|embed\/|shorts\/)?([A-Za-z0-9_-]{11})/',
			'/^[A-Za-z0-9_-]{11}$/'
		];
		foreach ($patterns as $pattern) {
			if (preg_match($pattern, $value, $matches)) {
				return $matches[1];
			}
		}
		return $value;
	}

	public function getBundles() {
		$json = array();

		if (!$this->user->hasPermission('access', 'catalog/product')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($this->request->get['product_id'])) {
			$json['error'] = 'Invalid request';
		}

		if (!isset($json['error'])) {
			$product_id = (int) $this->request->get['product_id'];

			$this->load->model('catalog/product_bundle');

			$bundle_results = $this->model_catalog_product_bundle->getBundlesByProduct($product_id);

			$json['bundles'] = array();

			foreach ($bundle_results as $bundle) {
				$bundle_products = $this->model_catalog_product_bundle->getBundleProducts($bundle['bundle_id']);

				$other_products = array();

				foreach ($bundle_products as $bp) {
					$bp_product_id = is_array($bp) ? (int)$bp['product_id'] : (int)$bp;
					$bp_variant_id = (is_array($bp) && isset($bp['variant_id'])) ? (int)$bp['variant_id'] : 0;

					if ($bp_product_id !== $product_id) {
						$product_info = $this->model_catalog_product->getProduct($bp_product_id);

						if ($product_info) {
							$variant_label = $bp_variant_id > 0 ? $this->getBundleVariantLabel($bp_product_id, $bp_variant_id) : '';

							$other_products[] = array(
								'product_id'    => $product_info['product_id'],
								'variant_id'    => $bp_variant_id,
								'name'          => $product_info['name'] . ($variant_label !== '' ? ' — ' . $variant_label : ''),
								'model'         => $product_info['model'],
								'price'         => $this->currency->format($product_info['price'], $this->config->get('config_currency')),
								'variant_label' => $variant_label
							);
						}
					}
				}

				$discount_text = '';

				if ($bundle['discount_type'] == 'percentage') {
					$discount_text = '-' . $this->currency->format($bundle['discount_value'], $this->config->get('config_currency'), 1) . '%';
				} else {
					$discount_text = '-' . $this->currency->format($bundle['discount_value'], $this->session->data['currency']);
				}

				$json['bundles'][] = array(
					'bundle_id'       => $bundle['bundle_id'],
					'name'            => $bundle['name'] ?: '',
					'discount_type'   => $bundle['discount_type'],
					'discount_value'  => $bundle['discount_value'],
					'discount_text'   => $discount_text,
					'date_start'      => ($bundle['date_start'] != '0000-00-00') ? $bundle['date_start'] : '',
					'date_end'        => ($bundle['date_end'] != '0000-00-00') ? $bundle['date_end'] : '',
					'status'          => (int) $bundle['status'],
					'sort_order'      => (int) $bundle['sort_order'],
					'auto_renew'      => (int) $bundle['auto_renew'],
					'other_products'  => $other_products,
					'product_count'   => count($bundle_products)
				);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function getBundleProducts() {
		$json = array();

		if (!$this->user->hasPermission('access', 'catalog/product')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($this->request->get['bundle_id'])) {
			$json['error'] = 'Invalid request';
		}

		if (!isset($json['error'])) {
			$bundle_id = (int) $this->request->get['bundle_id'];

			$this->load->model('catalog/product_bundle');
			$this->load->model('catalog/product');

			$bundle_info = $this->model_catalog_product_bundle->getBundle($bundle_id);

			if ($bundle_info) {
				$bundle_products = $this->model_catalog_product_bundle->getBundleProducts($bundle_id);

				$json['bundle'] = array(
					'bundle_id'      => $bundle_info['bundle_id'],
					'name'           => $bundle_info['name'],
					'discount_type'  => $bundle_info['discount_type'],
					'discount_value' => $bundle_info['discount_value'],
					'date_start'     => ($bundle_info['date_start'] != '0000-00-00') ? $bundle_info['date_start'] : '',
					'date_end'       => ($bundle_info['date_end'] != '0000-00-00') ? $bundle_info['date_end'] : '',
					'status'         => (int) $bundle_info['status'],
					'sort_order'     => (int) $bundle_info['sort_order'],
					'auto_renew'     => (int) $bundle_info['auto_renew'],
					'products'       => array()
				);

				$json['bundle']['stores'] = $this->model_catalog_product_bundle->getBundleStores($bundle_id);

				foreach ($bundle_products as $bp) {
					$bp_product_id = is_array($bp) ? (int)$bp['product_id'] : (int)$bp;
					$bp_variant_id = (is_array($bp) && isset($bp['variant_id'])) ? (int)$bp['variant_id'] : 0;
					$product_info = $this->model_catalog_product->getProduct($bp_product_id);

					if ($product_info) {
						$variant_label = $bp_variant_id > 0 ? $this->getBundleVariantLabel($bp_product_id, $bp_variant_id) : '';

						$json['bundle']['products'][] = array(
							'product_id'    => $product_info['product_id'],
							'variant_id'    => $bp_variant_id,
							'name'          => $product_info['name'] . ($variant_label !== '' ? ' — ' . $variant_label : ''),
							'model'         => $product_info['model'],
							'price'         => $this->currency->format($product_info['price'], $this->config->get('config_currency')),
							'variant_label' => $variant_label
						);
					}
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function saveBundle() {
		$json = array();

		if (!$this->user->hasPermission('modify', 'catalog/product_bundle')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($this->request->post['product_id']) || !isset($this->request->post['bundle_products']) || !is_array($this->request->post['bundle_products']) || count($this->request->post['bundle_products']) < 1) {
			$json['error'] = $this->language->get('error_bundle_products');
		}

		if (!isset($this->request->post['discount_value']) || (float) $this->request->post['discount_value'] <= 0) {
			$json['error'] = $this->language->get('error_bundle_discount');
		}

		if (!isset($json['error'])) {
			$this->load->model('catalog/product_bundle');

			$current_product_id = (int) $this->request->post['product_id'];
			$bundle_id = isset($this->request->post['bundle_id']) ? (int) $this->request->post['bundle_id'] : 0;

			$all_products = $this->buildBundleLines($current_product_id, $this->request->post['bundle_products']);

			if (count($all_products) < 2) {
				$json['error'] = $this->language->get('error_bundle_products');
			} elseif (!empty($this->model_catalog_product_bundle->findConfigurableWithoutVariant($all_products))) {
				$json['error'] = $this->language->get('error_bundle_variant_required');
			}
		}

		if (!isset($json['error'])) {

			$data = array(
				'name'            => isset($this->request->post['name']) ? trim($this->request->post['name']) : '',
				'discount_type'   => isset($this->request->post['discount_type']) ? $this->request->post['discount_type'] : 'percentage',
				'discount_value'  => (float) $this->request->post['discount_value'],
				'date_start'      => isset($this->request->post['date_start']) ? $this->request->post['date_start'] : '0000-00-00',
				'date_end'        => isset($this->request->post['date_end']) ? $this->request->post['date_end'] : '0000-00-00',
				'status'          => isset($this->request->post['status']) ? (int) $this->request->post['status'] : 1,
				'sort_order'      => isset($this->request->post['sort_order']) ? (int) $this->request->post['sort_order'] : 0,
				'auto_renew'      => !empty($this->request->post['auto_renew']),
				'bundle_product'  => $all_products,
				'bundle_store'    => isset($this->request->post['bundle_store']) ? array_map('intval', $this->request->post['bundle_store']) : array(0)
			);

			if (empty($data['date_start'])) {
				$data['date_start'] = '0000-00-00';
			}

			if (empty($data['date_end'])) {
				$data['date_end'] = '0000-00-00';
			}

			if ($bundle_id) {
				$this->model_catalog_product_bundle->editBundle($bundle_id, $data);
			} else {
				$bundle_id = $this->model_catalog_product_bundle->addBundle($data);
			}

			$json['success'] = true;
			$json['bundle_id'] = $bundle_id;
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function removeProductFromBundle() {
		$json = array();

		if (!$this->user->hasPermission('modify', 'catalog/product_bundle')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($this->request->post['bundle_id']) || !isset($this->request->post['product_id'])) {
			$json['error'] = 'Invalid request';
		}

		if (!isset($json['error'])) {
			$bundle_id = (int) $this->request->post['bundle_id'];
			$product_id = (int) $this->request->post['product_id'];
			$variant_id = isset($this->request->post['variant_id']) ? (int)$this->request->post['variant_id'] : 0;

			$this->load->model('catalog/product_bundle');

			if ($variant_id > 0) {
				$this->db->query("DELETE FROM " . DB_PREFIX . "product_bundle_product WHERE bundle_id = '" . (int) $bundle_id . "' AND product_id = '" . (int) $product_id . "' AND variant_id = '" . (int) $variant_id . "'");
			} else {
				$this->db->query("DELETE FROM " . DB_PREFIX . "product_bundle_product WHERE bundle_id = '" . (int) $bundle_id . "' AND product_id = '" . (int) $product_id . "'");
			}

			$remaining = $this->model_catalog_product_bundle->getBundleProducts($bundle_id);

			if (count($remaining) < 2) {
				$this->model_catalog_product_bundle->deleteBundle($bundle_id);

				$json['bundle_deleted'] = true;
			}

			$json['success'] = true;
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteBundle() {
		$json = array();

		if (!$this->user->hasPermission('modify', 'catalog/product_bundle')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($this->request->post['bundle_id'])) {
			$json['error'] = 'Invalid request';
		}

		if (!isset($json['error'])) {
			$bundle_id = (int) $this->request->post['bundle_id'];

			$this->load->model('catalog/product_bundle');

			$this->model_catalog_product_bundle->deleteBundle($bundle_id);

			$json['success'] = true;
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Builds normalised bundle lines from posted values, ensuring the current
	 * product is part of the bundle. Accepts legacy ints and "pid:vid" strings.
	 *
	 * @param int $current_product_id
	 * @param array|string $posted
	 * @return array<int, array{product_id: int, variant_id: int}>
	 */
	private function buildBundleLines($current_product_id, $posted) {
		$this->load->model('catalog/product_bundle');

		if (!is_array($posted)) {
			$posted = $this->model_catalog_product_bundle->parseBundleLinesCsv((string)$posted);
		} else {
			$posted = $this->model_catalog_product_bundle->normalizeBundleLines($posted);
		}

		$has_current = false;

		foreach ($posted as $line) {
			if ((int)$line['product_id'] === (int)$current_product_id) {
				$has_current = true;
				break;
			}
		}

		if (!$has_current && (int)$current_product_id > 0) {
			$posted[] = array('product_id' => (int)$current_product_id, 'variant_id' => 0);
		}

		return $this->model_catalog_product_bundle->normalizeBundleLines($posted);
	}

	/**
	 * Human-readable variant label for bundle chips ("Red / M" + SKU).
	 */
	private function getBundleVariantLabel($product_id, $variant_id) {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "product_variant WHERE variant_id = '" . (int)$variant_id . "' AND product_id = '" . (int)$product_id . "'");

		if (!$query->num_rows) {
			return '';
		}

		$variant = $query->row;
		$names = array();
		$values_query = $this->db->query("SELECT ovd.name FROM " . DB_PREFIX . "product_variant_value pvv LEFT JOIN " . DB_PREFIX . "option_value_description ovd ON (pvv.option_value_id = ovd.option_value_id) WHERE pvv.variant_id = '" . (int)$variant_id . "' AND ovd.language_id = '" . (int)$this->config->get('config_language_id') . "' ORDER BY pvv.option_id ASC");

		foreach ($values_query->rows as $value_row) {
			if (!empty($value_row['name'])) {
				$names[] = $value_row['name'];
			}
		}

		$label = implode(' / ', $names);

		if (!empty($variant['sku'])) {
			$label = $label !== '' ? $label . ' (' . $variant['sku'] . ')' : (string)$variant['sku'];
		} elseif (!empty($variant['model'])) {
			$label = $label !== '' ? $label . ' [' . $variant['model'] . ']' : (string)$variant['model'];
		}

		return $label;
	}

	/**
	 * Convert saved filter conditions into product model filter_data.
	 */
	private function buildProductFilterData(array $conditions): array {
		$data = array();

		foreach ($conditions as $condition) {
			$field = (string)($condition['field'] ?? '');
			$value = $condition['value'] ?? '';

			switch ($field) {
				case 'name':
					$data['filter_name'] = (string)$value;
					break;
				case 'model':
					$data['filter_model'] = (string)$value;
					break;
				case 'sku':
					$data['filter_sku'] = (string)$value;
					break;
				case 'quantity':
					$data['filter_quantity_min'] = (string)$value;
					break;
				case 'status':
					$data['filter_status'] = (string)$value;
					break;
				case 'manufacturer':
					$data['filter_manufacturer'] = (string)$value;
					break;
			}
		}

		return $data;
	}

	/**
	 * Validate an uploaded product file.
	 *
	 * The extension must be on the hard allowlist, the payload must not be
	 * detected as active content, a text payload is only accepted under a text
	 * extension and the raw bytes must not carry a PHP tag or a shebang.
	 *
	 * @param array<string, mixed> $file
	 *
	 * @return string|null a language key on rejection, null when acceptable
	 */
	private function validateProductFileUpload(array $file, string $original_name) {
		$extension = strtolower((string)pathinfo($original_name, PATHINFO_EXTENSION));

		if ($extension === '' || !in_array($extension, self::PRODUCT_FILE_EXTENSIONS, true)) {
			return 'error_filetype';
		}

		// Defence in depth: never accept an active-content extension, even if it
		// were ever added to the allowlist by mistake.
		if (in_array($extension, self::PRODUCT_FILE_DANGEROUS_EXTENSIONS, true)) {
			return 'error_filetype';
		}

		$tmp_name = (string)($file['tmp_name'] ?? '');

		if ($tmp_name === '' || !is_file($tmp_name)) {
			return 'error_upload';
		}

		// Detect the real content type; the client-sent mime is not trusted.
		$detected = '';

		if (function_exists('finfo_open')) {
			$finfo = finfo_open(FILEINFO_MIME_TYPE);

			if ($finfo !== false) {
				$detected = strtolower((string)finfo_file($finfo, $tmp_name));

				finfo_close($finfo);
			}
		}

		if ($detected !== '' && in_array($detected, self::PRODUCT_FILE_DANGEROUS_MIME, true)) {
			return 'error_filetype';
		}

		// A text payload under a binary extension is a renamed script.
		if ($detected !== '' && strpos($detected, 'text/') === 0 && !in_array($extension, self::PRODUCT_FILE_TEXT_EXTENSIONS, true)) {
			return 'error_filetype';
		}

		// Reject server-side script markers and shebangs in the first 64 KiB.
		$content = (string)file_get_contents($tmp_name, false, null, 0, 65536);

		if (preg_match('/<\?(php|=|\s)/i', $content) || strpos($content, '#!') === 0) {
			return 'error_filetype';
		}

		return null;
	}

	/**
	 * Human-readable allowlist for the admin help text.
	 *
	 * @return string[]
	 */
	private function productFileAllowedExtensions() {
		$extensions = array();

		foreach (self::PRODUCT_FILE_EXTENSIONS as $extension) {
			if (!in_array($extension, self::PRODUCT_FILE_DANGEROUS_EXTENSIONS, true)) {
				$extensions[] = strtoupper($extension);
			}
		}

		return $extensions;
	}

	private function formatFileSize($bytes) {
		$bytes = max(0, (int)$bytes);

		$units = array('B', 'KB', 'MB', 'GB', 'TB');
		$index = 0;
		$size = (float)$bytes;

		while ($size >= 1024 && $index < count($units) - 1) {
			$size /= 1024;
			$index++;
		}

		return ($index === 0 ? (string)(int)$size : number_format($size, 1, '.', '')) . ' ' . $units[$index];
	}
}
