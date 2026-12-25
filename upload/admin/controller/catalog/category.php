<?php
class ControllerCatalogCategory extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('catalog/category');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('catalog/category');

		$this->getList();
	}

	public function add() {
		$this->load->language('catalog/category');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('catalog/category');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validateForm()) {
			$this->model_catalog_category->addCategory($this->request->post);

			$this->session->data['success'] = $this->language->get('text_success');

			$url = '';

			if (isset($this->request->get['sort'])) {
				$url .= '&sort=' . $this->request->get['sort'];
			}

			if (isset($this->request->get['order'])) {
				$url .= '&order=' . $this->request->get['order'];
			}

			if (isset($this->request->get['page'])) {
				$url .= '&page=' . $this->request->get['page'];
			}

			$this->response->redirect($this->url->link('catalog/category', 'user_token=' . $this->session->data['user_token'] . $url, true));
		}

		$this->getForm();
	}

	public function edit() {
		$this->load->language('catalog/category');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('catalog/category');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validateForm()) {
			$this->model_catalog_category->editCategory($this->request->get['category_id'], $this->request->post);

			$this->session->data['success'] = $this->language->get('text_success');

			$url = '';

			if (isset($this->request->get['sort'])) {
				$url .= '&sort=' . $this->request->get['sort'];
			}

			if (isset($this->request->get['order'])) {
				$url .= '&order=' . $this->request->get['order'];
			}

			if (isset($this->request->get['page'])) {
				$url .= '&page=' . $this->request->get['page'];
			}

			$this->response->redirect($this->url->link('catalog/category', 'user_token=' . $this->session->data['user_token'] . $url, true));
		}

		$this->getForm();
	}

	public function copy() {
		$this->load->language('catalog/category');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('catalog/category');

		$category_ids = [];

		if (isset($this->request->post['selected'])) {
			$category_ids = $this->request->post['selected'];
		} elseif (isset($this->request->get['category_id'])) {
			$category_ids = [(int) $this->request->get['category_id']];
		}

		if ($category_ids && $this->validateCopy()) {
			foreach ($category_ids as $category_id) {
				$this->model_catalog_category->copyCategory((int) $category_id);
			}

			$this->session->data['success'] = $this->language->get('text_success');

			$url = '';

			if (isset($this->request->get['sort'])) {
				$url .= '&sort=' . $this->request->get['sort'];
			}

			if (isset($this->request->get['order'])) {
				$url .= '&order=' . $this->request->get['order'];
			}

			if (isset($this->request->get['page'])) {
				$url .= '&page=' . $this->request->get['page'];
			}

			$this->response->redirect($this->url->link('catalog/category', 'user_token=' . $this->session->data['user_token'] . $url, true));
		}

		$this->getList();
	}

	public function delete() {
		$this->load->language('catalog/category');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('catalog/category');

		$category_ids = [];

		if (isset($this->request->post['selected'])) {
			$category_ids = $this->request->post['selected'];
		} elseif (isset($this->request->get['category_id'])) {
			$category_ids = [(int) $this->request->get['category_id']];
		}

		if ($category_ids && $this->validateDelete()) {
			foreach ($category_ids as $category_id) {
				$this->model_catalog_category->deleteCategory((int) $category_id);
			}

			$this->session->data['success'] = $this->language->get('text_success');

			$url = '';

			if (isset($this->request->get['sort'])) {
				$url .= '&sort=' . $this->request->get['sort'];
			}

			if (isset($this->request->get['order'])) {
				$url .= '&order=' . $this->request->get['order'];
			}

			if (isset($this->request->get['page'])) {
				$url .= '&page=' . $this->request->get['page'];
			}

			$this->response->redirect($this->url->link('catalog/category', 'user_token=' . $this->session->data['user_token'] . $url, true));
		}

		$this->getList();
	}

	public function repair() {
		$this->load->language('catalog/category');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('catalog/category');

		if ($this->validateRepair()) {
			$this->model_catalog_category->repairCategories();

			$this->session->data['success'] = $this->language->get('text_success');

			$url = '';

			if (isset($this->request->get['sort'])) {
				$url .= '&sort=' . $this->request->get['sort'];
			}

			if (isset($this->request->get['order'])) {
				$url .= '&order=' . $this->request->get['order'];
			}

			if (isset($this->request->get['page'])) {
				$url .= '&page=' . $this->request->get['page'];
			}

			$this->response->redirect($this->url->link('catalog/category', 'user_token=' . $this->session->data['user_token'] . $url, true));
		}

		$this->getList();
	}

	protected function getList() {
		if (isset($this->request->get['sort'])) {
			$sort = $this->request->get['sort'];
		} else {
			$sort = 'name';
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

		if (isset($this->request->get['sort'])) {
			$url .= '&sort=' . $this->request->get['sort'];
		}

		if (isset($this->request->get['order'])) {
			$url .= '&order=' . $this->request->get['order'];
		}

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . $this->request->get['page'];
		}

		$data['add'] = $this->url->link('catalog/category/add', 'user_token=' . $this->session->data['user_token'] . $url, true);
		$data['copy'] = $this->url->link('catalog/category/copy', 'user_token=' . $this->session->data['user_token'] . $url, true);
		$data['delete'] = $this->url->link('catalog/category/delete', 'user_token=' . $this->session->data['user_token'] . $url, true);
		$data['repair'] = $this->url->link('catalog/category/repair', 'user_token=' . $this->session->data['user_token'] . $url, true);

		$data['categories'] = array();
		$this->load->model('tool/image');
		$limit = (int)$this->config->get('config_limit_admin');

		if ($limit < 1) {
			$limit = 20;
		}

		$filter_data = array(
			'sort'  => $sort,
			'order' => $order,
			'start' => ($page - 1) * $limit,
			'limit' => $limit
		);

		$category_total = $this->model_catalog_category->getTotalParentCategories();
		$parent_categories = $this->model_catalog_category->getParentCategories($filter_data);
		$parent_category_ids = array();

		foreach ($parent_categories as $parent_category) {
			$parent_category_ids[] = (int)$parent_category['category_id'];
		}

		$child_categories = $this->model_catalog_category->getCategoriesByTopParents($parent_category_ids, $sort, $order);
		$children_map = array();

		foreach ($child_categories as $child_category) {
			$children_map[(int)$child_category['parent_id']][] = $child_category;
		}

		foreach ($parent_categories as $parent_category) {
			$parent_category_id = (int)$parent_category['category_id'];
			$has_children = !empty($children_map[$parent_category_id]);

			if (is_file(DIR_IMAGE . $parent_category['image'])) {
				$image = $this->model_tool_image->resize($parent_category['image'], 40, 40);
			} else {
				$image = $this->model_tool_image->resize('no_image.png', 40, 40);
			}

			$data['categories'][] = array(
				'category_id'   => $parent_category_id,
				'parent_id'     => 0,
				'image'         => $image,
				'image_path'    => $parent_category['image'],
				'level'         => 0,
				'indent'        => 0,
				'has_children'  => $has_children,
				'name'          => $parent_category['name'],
				'name_raw'      => $parent_category['name'],
				'sort_order'    => $parent_category['sort_order'],
				'sort_order_raw'=> $parent_category['sort_order'],
				'status'        => $parent_category['status'],
				'status_raw'    => $parent_category['status'],
				'edit'          => $this->url->link('catalog/category/edit', 'user_token=' . $this->session->data['user_token'] . '&category_id=' . $parent_category_id . $url, true),
				'copy'          => $this->url->link('catalog/category/copy', 'user_token=' . $this->session->data['user_token'] . '&category_id=' . $parent_category_id . $url, true),
				'delete'        => $this->url->link('catalog/category/delete', 'user_token=' . $this->session->data['user_token'] . '&category_id=' . $parent_category_id . $url, true)
			);

			if ($has_children) {
				$this->appendCategoryChildren($data['categories'], $children_map, $parent_category_id, 1, $url);
			}
		}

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

		if ($order == 'ASC') {
			$url .= '&order=DESC';
		} else {
			$url .= '&order=ASC';
		}

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . $this->request->get['page'];
		}

		$data['sort_name'] = $this->url->link('catalog/category', 'user_token=' . $this->session->data['user_token'] . '&sort=name' . $url, true);
		$data['sort_sort_order'] = $this->url->link('catalog/category', 'user_token=' . $this->session->data['user_token'] . '&sort=sort_order' . $url, true);

		$url = '';

		if (isset($this->request->get['sort'])) {
			$url .= '&sort=' . $this->request->get['sort'];
		}

		if (isset($this->request->get['order'])) {
			$url .= '&order=' . $this->request->get['order'];
		}

		$pagination = new Pagination();
		$pagination->total = $category_total;
		$pagination->page = $page;
		$pagination->limit = $limit;
		$pagination->url = $this->url->link('catalog/category', 'user_token=' . $this->session->data['user_token'] . $url . '&page={page}', true);

		$data['pagination'] = $pagination->render();

		$data['results'] = $pagination->renderResults($this->language->get('text_pagination'));

		$data['sort'] = $sort;
		$data['order'] = $order;

		$data['user_token'] = $this->session->data['user_token'];

		$data['text_enabled'] = $this->language->get('text_enabled');
		$data['text_disabled'] = $this->language->get('text_disabled');

		$this->document->addStyle('view/stylesheet/category_list.css');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('catalog/category_list', $data));
	}

	protected function appendCategoryChildren(array &$categories, array &$children_map, $parent_id, $level, $url) {
		if (empty($children_map[(int)$parent_id])) {
			return;
		}

		foreach ($children_map[(int)$parent_id] as $child_category) {
			$category_id = (int)$child_category['category_id'];
			$has_children = !empty($children_map[$category_id]);

			if (is_file(DIR_IMAGE . $child_category['image'])) {
				$image = $this->model_tool_image->resize($child_category['image'], 40, 40);
			} else {
				$image = $this->model_tool_image->resize('no_image.png', 40, 40);
			}

			$categories[] = array(
				'category_id'   => $category_id,
				'parent_id'     => (int)$child_category['parent_id'],
				'image'         => $image,
				'image_path'    => $child_category['image'],
				'level'         => (int)$level,
				'indent'        => (int)(min((int)$level, 8) * 16),
				'has_children'  => $has_children,
				'name'          => $child_category['name'],
				'name_raw'      => $child_category['name'],
				'sort_order'    => $child_category['sort_order'],
				'sort_order_raw'=> $child_category['sort_order'],
				'status'        => $child_category['status'],
				'status_raw'    => $child_category['status'],
				'edit'          => $this->url->link('catalog/category/edit', 'user_token=' . $this->session->data['user_token'] . '&category_id=' . $category_id . $url, true),
				'copy'          => $this->url->link('catalog/category/copy', 'user_token=' . $this->session->data['user_token'] . '&category_id=' . $category_id . $url, true),
				'delete'        => $this->url->link('catalog/category/delete', 'user_token=' . $this->session->data['user_token'] . '&category_id=' . $category_id . $url, true)
			);

			if ($has_children) {
				$this->appendCategoryChildren($categories, $children_map, $category_id, $level + 1, $url);
			}
		}
	}

	protected function getForm() {
		$this->load->language('common/description_sections');

		$data['text_form'] = !isset($this->request->get['category_id']) ? $this->language->get('text_add') : $this->language->get('text_edit');
		$data['text_form_subtitle'] = !isset($this->request->get['category_id'])
		    ? $this->language->get('text_add_category_subtitle')
		    : $this->language->get('text_edit_category_subtitle');

		$data['text_tab_params_title'] = $this->language->get('text_tab_params_title');
		$data['text_tab_params_subtitle'] = $this->language->get('text_tab_params_subtitle');
		$data['text_tab_seo_title'] = $this->language->get('text_tab_seo_title');
		$data['text_tab_seo_subtitle'] = $this->language->get('text_tab_seo_subtitle');
		$data['text_tab_design_title'] = $this->language->get('text_tab_design_title');
		$data['text_tab_design_subtitle'] = $this->language->get('text_tab_design_subtitle');

		$data['text_status_card'] = $this->language->get('text_status_card');
		$data['text_organization_card'] = $this->language->get('text_organization_card');
		$data['text_seo_card'] = $this->language->get('text_seo_card');
		$data['text_design_card'] = $this->language->get('text_design_card');
		$data['text_url_handle'] = $this->language->get('text_url_handle');
		$data['text_visibility'] = $this->language->get('text_visibility');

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

		if (isset($this->error['keyword'])) {
			$data['error_keyword'] = $this->error['keyword'];
		} else {
			$data['error_keyword'] = '';
		}

		if (isset($this->error['parent'])) {
			$data['error_parent'] = $this->error['parent'];
		} else {
			$data['error_parent'] = '';
		}

		$url = '';

		if (isset($this->request->get['sort'])) {
			$url .= '&sort=' . $this->request->get['sort'];
		}

		if (isset($this->request->get['order'])) {
			$url .= '&order=' . $this->request->get['order'];
		}

		if (isset($this->request->get['page'])) {
			$url .= '&page=' . $this->request->get['page'];
		}

		if (!isset($this->request->get['category_id'])) {
			$data['action'] = $this->url->link('catalog/category/add', 'user_token=' . $this->session->data['user_token'] . $url, true);
		} else {
			$data['action'] = $this->url->link('catalog/category/edit', 'user_token=' . $this->session->data['user_token'] . '&category_id=' . $this->request->get['category_id'] . $url, true);
		}

		$data['cancel'] = $this->url->link('catalog/category', 'user_token=' . $this->session->data['user_token'] . $url, true);

		if (isset($this->request->get['category_id']) && ($this->request->server['REQUEST_METHOD'] != 'POST')) {
			$category_info = $this->model_catalog_category->getCategory($this->request->get['category_id']);
		}

		$data['user_token'] = $this->session->data['user_token'];

		$this->load->model('localisation/language');

		$data['languages'] = $this->model_localisation_language->getLanguages();

		if (isset($this->request->post['category_description'])) {
			$data['category_description'] = $this->request->post['category_description'];
		} elseif (isset($this->request->get['category_id'])) {
			$data['category_description'] = $this->model_catalog_category->getCategoryDescriptions($this->request->get['category_id']);
		} else {
			$data['category_description'] = array();
		}

		$data['category_description'] = $this->decodeDescriptionFields($data['category_description'], array('name', 'meta_title'));

		// Advanced Description: the same section editor as the product form.
		$advanced_state = \Dockercart\Description\Admin::state(
			$this->language,
			$data['languages'],
			(string)($category_info['advanced_description'] ?? ''),
			$data['category_description'],
			isset($this->request->post['advanced_description']) ? (string)$this->request->post['advanced_description'] : null,
			isset($this->request->post['use_advanced_description']) ? !empty($this->request->post['use_advanced_description']) : !empty($category_info['use_advanced_description']),
			$this->storefrontBaseUrl() . 'image/'
		);

		foreach ($advanced_state['advanced_content'] as $language_id => $section_content) {
			$data['category_description'][$language_id]['advanced_content'] = $section_content;
		}

		$data['use_advanced_description'] = $advanced_state['use_advanced_description'];
		$data['advanced_description'] = $advanced_state['advanced_description'];
		$data['advanced_editor_document'] = $advanced_state['advanced_editor_document'];
		$data['advanced_description_json'] = $advanced_state['advanced_description_json'];
		$data['description_editor_config'] = $advanced_state['description_editor_config'];
		$this->document->addScript('view/javascript/dockercart_description_editor.js');
		$this->document->addStyle('view/stylesheet/dockercart_description_editor.css');

		$data['category_name'] = '';
		$lang_id = (int)$this->config->get('config_language_id');
		if (!empty($data['category_description'][$lang_id]['name'])) {
			$data['category_name'] = $data['category_description'][$lang_id]['name'];
		}

		if (isset($this->request->post['path'])) {
			$data['path'] = $this->request->post['path'];
		} elseif (!empty($category_info)) {
			$data['path'] = $category_info['path'];
		} else {
			$data['path'] = '';
		}

		$data['path'] = $this->decodeHtmlEntitiesForDisplay($data['path']);

		if (isset($this->request->post['parent_id'])) {
			$data['parent_id'] = $this->request->post['parent_id'];
		} elseif (!empty($category_info)) {
			$data['parent_id'] = $category_info['parent_id'];
		} else {
			$data['parent_id'] = 0;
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

		if (isset($this->request->post['category_store'])) {
			$data['category_store'] = $this->request->post['category_store'];
		} elseif (isset($this->request->get['category_id'])) {
			$data['category_store'] = $this->model_catalog_category->getCategoryStores($this->request->get['category_id']);
		} else {
			$data['category_store'] = array(0);
		}

		if (isset($this->request->post['image'])) {
			$data['image'] = $this->request->post['image'];
		} elseif (!empty($category_info)) {
			$data['image'] = $category_info['image'];
		} else {
			$data['image'] = '';
		}

		$this->load->model('tool/image');

		if (isset($this->request->post['image']) && is_file(DIR_IMAGE . $this->request->post['image'])) {
			$data['thumb'] = $this->model_tool_image->resize($this->request->post['image'], 140, 140);
		} elseif (!empty($category_info) && is_file(DIR_IMAGE . $category_info['image'])) {
			$data['thumb'] = $this->model_tool_image->resize($category_info['image'], 140, 140);
		} else {
			$data['thumb'] = $this->model_tool_image->resize('no_image.png', 140, 140);
		}

		$data['placeholder'] = $this->model_tool_image->resize('no_image.png', 140, 140);

		if (isset($this->request->post['icon'])) {
			$data['icon'] = $this->request->post['icon'];
		} elseif (!empty($category_info)) {
			$data['icon'] = $category_info['icon'];
		} else {
			$data['icon'] = '';
		}

		if (isset($this->request->post['icon']) && is_file(DIR_IMAGE . $this->request->post['icon'])) {
			$data['icon_thumb'] = $this->model_tool_image->resize($this->request->post['icon'], 140, 140);
		} elseif (!empty($category_info) && is_file(DIR_IMAGE . $category_info['icon'])) {
			$data['icon_thumb'] = $this->model_tool_image->resize($category_info['icon'], 140, 140);
		} else {
			$data['icon_thumb'] = $this->model_tool_image->resize('no_image.png', 140, 140);
		}

		if (isset($this->request->post['background_image'])) {
			$data['background_image'] = $this->request->post['background_image'];
		} elseif (!empty($category_info)) {
			$data['background_image'] = $category_info['background_image'];
		} else {
			$data['background_image'] = '';
		}

		if (isset($this->request->post['background_image']) && is_file(DIR_IMAGE . $this->request->post['background_image'])) {
			$data['background_thumb'] = $this->model_tool_image->resize($this->request->post['background_image'], 140, 140);
		} elseif (!empty($category_info) && is_file(DIR_IMAGE . $category_info['background_image'])) {
			$data['background_thumb'] = $this->model_tool_image->resize($category_info['background_image'], 140, 140);
		} else {
			$data['background_thumb'] = $this->model_tool_image->resize('no_image.png', 140, 140);
		}

		if (isset($this->request->post['banner_id'])) {
			$data['banner_id'] = (int)$this->request->post['banner_id'];
		} elseif (!empty($category_info)) {
			$data['banner_id'] = (int)$category_info['banner_id'];
		} else {
			$data['banner_id'] = 0;
		}

		$this->load->model('design/banner');

		$data['banners'] = $this->model_design_banner->getBanners();

		$data['banner_edit_base'] = $this->url->link('design/banner/edit', 'user_token=' . $this->session->data['user_token'] . '&banner_id=');
		$data['banner_list_url'] = $this->url->link('design/banner', 'user_token=' . $this->session->data['user_token']);

		// Review criteria group (per-category "what is rated" override)
		if (isset($this->request->post['review_criteria_group_id'])) {
			$data['review_criteria_group_id'] = (int)$this->request->post['review_criteria_group_id'];
		} elseif (!empty($category_info) && isset($category_info['review_criteria_group_id'])) {
			$data['review_criteria_group_id'] = (int)$category_info['review_criteria_group_id'];
		} else {
			$data['review_criteria_group_id'] = 0;
		}

		$this->load->model('catalog/review_criteria');

		// "Compare with similar products" tri-state (inherit / on / off).
		if (isset($this->request->post['compare_block'])) {
			$data['compare_block'] = \Dockercart\Catalog\CompareVisibility::normalize($this->request->post['compare_block']);
		} elseif (!empty($category_info['compare_block'])) {
			$data['compare_block'] = \Dockercart\Catalog\CompareVisibility::normalize($category_info['compare_block']);
		} else {
			$data['compare_block'] = \Dockercart\Catalog\CompareVisibility::INHERIT;
		}

		$data['compare_block_options'] = array(
			array('value' => \Dockercart\Catalog\CompareVisibility::INHERIT, 'label' => $this->language->get('text_compare_block_inherit')),
			array('value' => \Dockercart\Catalog\CompareVisibility::ON, 'label' => $this->language->get('text_compare_block_on')),
			array('value' => \Dockercart\Catalog\CompareVisibility::OFF, 'label' => $this->language->get('text_compare_block_off')),
		);

		$data['review_criteria_groups'] = array();
		$data['review_criteria_groups'][] = array(
			'criteria_group_id' => 0,
			'name'              => $this->language->get('text_review_criteria_inherit'),
		);

		foreach ($this->model_catalog_review_criteria->getGroups() as $group) {
			$data['review_criteria_groups'][] = array(
				'criteria_group_id' => $group['criteria_group_id'],
				'name'              => $group['name'] . ($group['is_default'] ? ' (' . $this->language->get('text_default') . ')' : ''),
			);
		}

		if (isset($this->request->post['top'])) {
			$data['top'] = $this->request->post['top'];
		} elseif (!empty($category_info)) {
			$data['top'] = $category_info['top'];
		} else {
			$data['top'] = 0;
		}

		if (isset($this->request->post['column'])) {
			$data['column'] = $this->request->post['column'];
		} elseif (!empty($category_info)) {
			$data['column'] = $category_info['column'];
		} else {
			$data['column'] = 1;
		}

		if (isset($this->request->post['sort_order'])) {
			$data['sort_order'] = $this->request->post['sort_order'];
		} elseif (!empty($category_info)) {
			$data['sort_order'] = $category_info['sort_order'];
		} else {
			$data['sort_order'] = 0;
		}

		if (isset($this->request->post['status'])) {
			$data['status'] = $this->request->post['status'];
		} elseif (!empty($category_info)) {
			$data['status'] = $category_info['status'];
		} else {
			$data['status'] = true;
		}

		if (isset($this->request->post['category_seo_url'])) {
			$data['category_seo_url'] = $this->request->post['category_seo_url'];
		} elseif (isset($this->request->get['category_id'])) {
			$data['category_seo_url'] = $this->model_catalog_category->getCategorySeoUrls($this->request->get['category_id']);
		} else {
			$data['category_seo_url'] = array();
		}

		if (isset($this->request->post['category_layout'])) {
			$data['category_layout'] = $this->request->post['category_layout'];
		} elseif (isset($this->request->get['category_id'])) {
			$data['category_layout'] = $this->model_catalog_category->getCategoryLayouts($this->request->get['category_id']);
		} else {
			$data['category_layout'] = array();
		}

		if (isset($this->request->post['category_related'])) {
			$category_relateds = $this->request->post['category_related'];
		} elseif (isset($this->request->get['category_id'])) {
			$category_relateds = $this->model_catalog_category->getCategoryRelated($this->request->get['category_id']);
		} else {
			$category_relateds = array();
		}

		$data['category_relateds'] = array();

		foreach ($category_relateds as $related_id) {
			$related_info = $this->model_catalog_category->getCategory($related_id);

			if ($related_info) {
				$data['category_relateds'][] = array(
					'category_id' => $related_id,
					'name'        => $related_info['name']
				);
			}
		}

		$this->load->model('design/layout');

		foreach ($data['stores'] as &$store) {
			$store_id = (int)$store['store_id'];
			$selected_layout_id = isset($data['category_layout'][$store_id]) ? (int)$data['category_layout'][$store_id] : 0;

			$store['layouts'] = $this->model_design_layout->getLayoutsForStore($store_id, $selected_layout_id);
		}
		unset($store);

		$data['dockercart_version'] = defined('DOCKERCART_VERSION') ? DOCKERCART_VERSION : '';

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('catalog/category_form', $data));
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

		for ($i = 0; $i < 2; $i++) {
			$next = html_entity_decode($decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');

			if ($next === $decoded) {
				break;
			}

			$decoded = $next;
		}

		return $decoded;
	}

	protected function validateForm() {
		if (!$this->user->hasPermission('modify', 'catalog/category')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		foreach ($this->request->post['category_description'] as $language_id => $value) {
			if ((utf8_strlen($value['name']) < 1) || (utf8_strlen($value['name']) > 255)) {
				$this->error['name'][$language_id] = $this->language->get('error_name');
			}

			if ((utf8_strlen($value['meta_title']) < 1) || (utf8_strlen($value['meta_title']) > 255)) {
				$this->error['meta_title'][$language_id] = $this->language->get('error_meta_title');
			}
		}

		if (isset($this->request->get['category_id']) && $this->request->post['parent_id']) {
			$results = $this->model_catalog_category->getCategoryPath($this->request->post['parent_id']);

			foreach ($results as $result) {
				if ($result['path_id'] == $this->request->get['category_id']) {
					$this->error['parent'] = $this->language->get('error_parent');

					break;
				}
			}
		}

		if ($this->request->post['category_seo_url']) {
			$this->load->model('design/seo_url');

			foreach ($this->request->post['category_seo_url'] as $store_id => $language) {
				foreach ($language as $language_id => $keyword) {
					if (!empty($keyword)) {
						$seo_urls = $this->model_design_seo_url->getSeoUrlsByKeyword($keyword, $language_id);

						foreach ($seo_urls as $seo_url) {
							if (($seo_url['store_id'] == $store_id) && (!isset($this->request->get['category_id']) || ($seo_url['query'] != 'category_id=' . $this->request->get['category_id']))) {
								$this->error['keyword'][$store_id][$language_id] = $this->language->get('error_keyword');

								break;
							}
						}
					}
				}
			}
		}

		if ($this->error && !isset($this->error['warning'])) {
			$this->error['warning'] = $this->language->get('error_warning');
		}

		return !$this->error;
	}

	protected function validateCopy() {
		if (!$this->user->hasPermission('modify', 'catalog/category')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}

	protected function validateDelete() {
		if (!$this->user->hasPermission('modify', 'catalog/category')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}

	protected function validateRepair() {
		if (!$this->user->hasPermission('modify', 'catalog/category')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}

	public function updateImage() {
		$json = array();

		if (!$this->user->hasPermission('modify', 'catalog/category')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($this->request->post['category_id']) || !isset($this->request->post['image'])) {
			$json['error'] = 'Invalid request';
		}

		if (!isset($json['error'])) {
			$this->load->model('catalog/category');
			$this->model_catalog_category->updateCategoryImage((int)$this->request->post['category_id'], $this->request->post['image']);
			$json['success'] = 'Image updated';
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function updateIcon() {
		$json = array();

		if (!$this->user->hasPermission('modify', 'catalog/category')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($this->request->post['category_id']) || !isset($this->request->post['icon'])) {
			$json['error'] = 'Invalid request';
		}

		if (!isset($json['error'])) {
			$this->load->model('catalog/category');
			$this->model_catalog_category->updateCategoryIcon((int)$this->request->post['category_id'], $this->request->post['icon']);
			$json['success'] = 'Icon updated';
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function updateField() {
		$json = array();

		if (!$this->user->hasPermission('modify', 'catalog/category')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($this->request->post['category_id']) || !isset($this->request->post['field']) || !isset($this->request->post['value'])) {
			$json['error'] = 'Invalid request';
		}

		if (!isset($json['error'])) {
			$category_id = (int)$this->request->post['category_id'];
			$field = $this->request->post['field'];
			$value = $this->request->post['value'];

			$this->load->model('catalog/category');

			if ($field === 'sort_order') {
				$val = (int)$value;

				if ($val < 0) {
					$json['error'] = $this->language->get('error_invalid_sort_order');
				} else {
					$this->model_catalog_category->updateCategoryField($category_id, array('sort_order' => $val));
					$json['success'] = true;
					$json['value_html'] = (string)$val;
				}
			} elseif ($field === 'status') {
				$val = (int)$value;
				$this->model_catalog_category->updateCategoryField($category_id, array('status' => $val));

				if ($val) {
					$json['value_html'] = '<span class="label label-success">' . $this->language->get('text_enabled') . '</span>';
				} else {
					$json['value_html'] = '<span class="label label-danger">' . $this->language->get('text_disabled') . '</span>';
				}
				$json['success'] = true;
			} else {
				$json['error'] = 'Invalid field';
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function getName() {
		$json = array();

		if (!$this->user->hasPermission('modify', 'catalog/category')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($this->request->get['category_id'])) {
			$json['error'] = 'Invalid request';
		}

		if (!isset($json['error'])) {
			$category_id = (int)$this->request->get['category_id'];

			$this->load->model('catalog/category');
			$this->load->model('localisation/language');

			$languages = $this->model_localisation_language->getLanguages();
			$descriptions = $this->model_catalog_category->getCategoryDescriptions($category_id);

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

		if (!$this->user->hasPermission('modify', 'catalog/category')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($this->request->post['category_id']) || !isset($this->request->post['names'])) {
			$json['error'] = 'Invalid request';
		}

		if (!isset($json['error'])) {
			$category_id = (int)$this->request->post['category_id'];
			$names = $this->request->post['names'];

			$this->load->model('catalog/category');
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
				$this->model_catalog_category->updateCategoryNames($category_id, $names);
				$json['success'] = true;
				$json['value_html'] = htmlspecialchars($names[$this->config->get('config_language_id')] ?? '', ENT_QUOTES, 'UTF-8');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function autocomplete() {
		$json = array();

		if (isset($this->request->get['filter_name'])) {
			$filter_name = (string)$this->request->get['filter_name'];

			$this->load->model('common/admin_search');

			$manticore = $this->model_common_admin_search->searchEntity('category', $filter_name, array('limit' => 5));

			if ($manticore === false) {
				// Fallback: Manticore unavailable → SQL LIKE path
				$this->load->model('catalog/category');

				$filter_data = array(
					'filter_name' => $filter_name,
					'sort'        => 'name',
					'order'       => 'ASC',
					'start'       => 0,
					'limit'       => 5
				);

				$results = $this->model_catalog_category->getCategories($filter_data);
			} else {
				$results = array();

				foreach ($manticore['results'] as $result) {
					$results[] = array(
						'category_id' => $result['id'],
						'name'        => $result['row']['name'] ?? ''
					);
				}
			}

			foreach ($results as $result) {
				$json[] = array(
					'category_id' => $result['category_id'],
					'name'        => strip_tags(html_entity_decode($result['name'], ENT_QUOTES, 'UTF-8'))
				);
			}
		}

		$sort_order = array();

		foreach ($json as $key => $value) {
			$sort_order[$key] = $value['name'];
		}

		array_multisort($sort_order, SORT_ASC, $json);

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function tree() {
		$this->load->model('catalog/category');

		$results = $this->model_catalog_category->getTreeCategories();

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($results));
	}
}
