<?php
class ControllerDesignBanner extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('design/banner');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('design/banner');

		$this->getList();
	}

	public function add() {
		$this->load->language('design/banner');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('design/banner');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validateForm()) {
			// Auto-detect video type from unified fields (no selector)
			if (isset($this->request->post['banner_image'])) {
				foreach ($this->request->post['banner_image'] as $language_id => &$slides) {
					foreach ($slides as &$slide) {
						$youtube = !empty($slide['video_youtube']) ? $slide['video_youtube'] : '';
						$mp4 = !empty($slide['video_mp4']) ? $slide['video_mp4'] : '';
						if (!empty($youtube)) {
							$slide['video_type'] = 'youtube';
							$slide['video'] = $this->extractYouTubeId($youtube);
						} elseif (!empty($mp4)) {
							$slide['video_type'] = 'mp4';
							$slide['video'] = $mp4;
						} else {
							$slide['video_type'] = '';
							$slide['video'] = '';
						}
						unset($slide['video_youtube'], $slide['video_mp4']);
					}
				}
				unset($slides, $slide);
			}

			$this->model_design_banner->addBanner($this->request->post);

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

			$this->response->redirect($this->url->link('design/banner', 'user_token=' . $this->session->data['user_token'] . $url, true));
		}

		$this->getForm();
	}

	public function edit() {
		$this->load->language('design/banner');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('design/banner');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validateForm()) {
			// Auto-detect video type from unified fields (no selector)
			if (isset($this->request->post['banner_image'])) {
				foreach ($this->request->post['banner_image'] as $language_id => &$slides) {
					foreach ($slides as &$slide) {
						$youtube = !empty($slide['video_youtube']) ? $slide['video_youtube'] : '';
						$mp4 = !empty($slide['video_mp4']) ? $slide['video_mp4'] : '';
						if (!empty($youtube)) {
							$slide['video_type'] = 'youtube';
							$slide['video'] = $this->extractYouTubeId($youtube);
						} elseif (!empty($mp4)) {
							$slide['video_type'] = 'mp4';
							$slide['video'] = $mp4;
						} else {
							$slide['video_type'] = '';
							$slide['video'] = '';
						}
						unset($slide['video_youtube'], $slide['video_mp4']);
					}
				}
				unset($slides, $slide);
			}

			$this->model_design_banner->editBanner($this->request->get['banner_id'], $this->request->post);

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

			$this->response->redirect($this->url->link('design/banner', 'user_token=' . $this->session->data['user_token'] . $url, true));
		}

		$this->getForm();
	}

	public function delete() {
		$this->load->language('design/banner');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('design/banner');

		if (isset($this->request->post['selected']) && $this->validateDelete()) {
			foreach ($this->request->post['selected'] as $banner_id) {
				$this->model_design_banner->deleteBanner($banner_id);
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

			$this->response->redirect($this->url->link('design/banner', 'user_token=' . $this->session->data['user_token'] . $url, true));
		}

		$this->getList();
	}

	public function updateField() {
		$json = array();

		if (!$this->user->hasPermission('modify', 'design/banner')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($this->request->post['banner_id']) || !isset($this->request->post['field']) || !isset($this->request->post['value'])) {
			$json['error'] = 'Invalid request';
		}

		if (!isset($json['error'])) {
			$banner_id = (int)$this->request->post['banner_id'];
			$field = $this->request->post['field'];
			$value = $this->request->post['value'];

			$this->load->model('design/banner');

			if ($field === 'status') {
				$val = (int)$value;
				$this->model_design_banner->editBannerField($banner_id, $val);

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

		$data['add'] = $this->url->link('design/banner/add', 'user_token=' . $this->session->data['user_token'] . $url, true);
		$data['delete'] = $this->url->link('design/banner/delete', 'user_token=' . $this->session->data['user_token'] . $url, true);
		$data['text_list_subtitle'] = $this->language->get('text_list_subtitle');

		$data['banners'] = array();

		$filter_data = array(
			'sort'  => $sort,
			'order' => $order,
			'start' => ($page - 1) * $this->config->get('config_limit_admin'),
			'limit' => $this->config->get('config_limit_admin')
		);

		$banner_total = $this->model_design_banner->getTotalBanners();

		$results = $this->model_design_banner->getBanners($filter_data);

		foreach ($results as $result) {
			$data['banners'][] = array(
				'banner_id' => $result['banner_id'],
				'name'      => $result['name'],
				'status'    => ($result['status'] ? $this->language->get('text_enabled') : $this->language->get('text_disabled')),
				'status_raw' => (int)$result['status'],
				'edit'      => $this->url->link('design/banner/edit', 'user_token=' . $this->session->data['user_token'] . '&banner_id=' . $result['banner_id'] . $url, true)
			);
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

		$data['sort_name'] = $this->url->link('design/banner', 'user_token=' . $this->session->data['user_token'] . '&sort=name' . $url, true);
		$data['sort_status'] = $this->url->link('design/banner', 'user_token=' . $this->session->data['user_token'] . '&sort=status' . $url, true);

		$url = '';

		if (isset($this->request->get['sort'])) {
			$url .= '&sort=' . $this->request->get['sort'];
		}

		if (isset($this->request->get['order'])) {
			$url .= '&order=' . $this->request->get['order'];
		}

		$pagination = new Pagination();
		$pagination->total = $banner_total;
		$pagination->page = $page;
		$pagination->limit = $this->config->get('config_limit_admin');
		$pagination->url = $this->url->link('design/banner', 'user_token=' . $this->session->data['user_token'] . $url . '&page={page}', true);

		$data['pagination'] = $pagination->render();

		$data['results'] = $pagination->renderResults($this->language->get('text_pagination'));

		$data['sort'] = $sort;
		$data['order'] = $order;

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('design/banner_list', $data));
	}

	protected function getForm() {
		$data['text_form'] = !isset($this->request->get['banner_id']) ? $this->language->get('text_add') : $this->language->get('text_edit');
		$data['text_form_subtitle'] = !isset($this->request->get['banner_id'])
		    ? $this->language->get('text_add_subtitle')
		    : $this->language->get('text_edit_subtitle');

		// Localization keys for banner_form.twig
		$data['text_tab_general']        = $this->language->get('text_tab_general');
		$data['text_tab_slides']         = $this->language->get('text_tab_slides');
		$data['text_status_card']   = $this->language->get('text_status_card');
		$data['text_slides_by_language'] = $this->language->get('text_slides_by_language');
		$data['text_slide']              = $this->language->get('text_slide');
		$data['text_new_slide']          = $this->language->get('text_new_slide');
		$data['text_no_slides']          = $this->language->get('text_no_slides');
		$data['button_add_slide']        = $this->language->get('button_add_slide');
		$data['text_landscape']          = $this->language->get('text_landscape');
		$data['text_portrait']           = $this->language->get('text_portrait');
		$data['text_mp4']                = $this->language->get('text_mp4');
		$data['placeholder_primary_btn']    = $this->language->get('placeholder_primary_btn');
		$data['placeholder_secondary_btn']  = $this->language->get('placeholder_secondary_btn');
		$data['button_duplicate_slide']    = $this->language->get('button_duplicate_slide');
		$data['text_banner_sizes_card']     = $this->language->get('text_banner_sizes_card');
		$data['text_banner_sizes_help']     = $this->language->get('text_banner_sizes_help');
		$data['text_no_banner_sizes']       = $this->language->get('text_no_banner_sizes');
		$data['text_recommended_size']      = $this->language->get('text_recommended_size');
		$data['text_module_size']           = $this->language->get('text_module_size');
		$data['text_actual_size']           = $this->language->get('text_actual_size');
		$data['text_used_in']               = $this->language->get('text_used_in');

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

		if (isset($this->error['banner_image'])) {
			$data['error_banner_image'] = $this->error['banner_image'];
		} else {
			$data['error_banner_image'] = array();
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

		if (!isset($this->request->get['banner_id'])) {
			$data['action'] = $this->url->link('design/banner/add', 'user_token=' . $this->session->data['user_token'] . $url, true);
		} else {
			$data['action'] = $this->url->link('design/banner/edit', 'user_token=' . $this->session->data['user_token'] . '&banner_id=' . $this->request->get['banner_id'] . $url, true);
		}

		$data['cancel'] = $this->url->link('design/banner', 'user_token=' . $this->session->data['user_token'] . $url, true);

		if (isset($this->request->get['banner_id']) && ($this->request->server['REQUEST_METHOD'] != 'POST')) {
			$banner_info = $this->model_design_banner->getBanner($this->request->get['banner_id']);
		}

		$data['user_token'] = $this->session->data['user_token'];

		if (isset($this->request->post['banner_description'])) {
			$data['banner_descriptions'] = $this->request->post['banner_description'];
		} elseif (!empty($banner_info)) {
			$data['banner_descriptions'] = $this->model_design_banner->getBannerDescriptions($this->request->get['banner_id']);
		} else {
			$data['banner_descriptions'] = array();
		}

		if (isset($this->request->post['status'])) {
			$data['status'] = $this->request->post['status'];
		} elseif (!empty($banner_info)) {
			$data['status'] = $banner_info['status'];
		} else {
			$data['status'] = true;
		}

		$this->load->model('localisation/language');

		$data['languages'] = $this->model_localisation_language->getLanguages();

		$this->load->model('tool/image');
		$this->load->model('design/banner_size');

		$banner_id = isset($this->request->get['banner_id']) ? (int)$this->request->get['banner_id'] : 0;
		$data['banner_id'] = $banner_id;

		if ($banner_id > 0) {
			$data['banner_size_info'] = $this->model_design_banner_size->bannerInfo($banner_id, (int)$this->config->get('config_language_id'));
		} else {
			$data['banner_size_info'] = array('rows' => array(), 'has' => false);
		}

		$data['image_base'] = $this->storefrontBaseUrl() . 'image/';

		if (isset($this->request->post['banner_image'])) {
			$banner_images = $this->request->post['banner_image'];
		} elseif (isset($this->request->get['banner_id'])) {
			$banner_images = $this->model_design_banner->getBannerImages($this->request->get['banner_id']);
		} else {
			$banner_images = array();
		}

		$data['banner_images'] = array();

		foreach ($banner_images as $key => $value) {
			foreach ($value as $banner_image) {
				if (is_file(DIR_IMAGE . $banner_image['image'])) {
					$image = $banner_image['image'];
					$thumb = $banner_image['image'];
				} else {
					$image = '';
					$thumb = 'no_image.png';
				}

			// Process portrait image
			if (!empty($banner_image['image_portrait']) && is_file(DIR_IMAGE . $banner_image['image_portrait'])) {
				$image_portrait = $banner_image['image_portrait'];
				$thumb_portrait = $banner_image['image_portrait'];
			} else {
				$image_portrait = '';
				$thumb_portrait = 'no_image.png';
			}

			$video = isset($banner_image['video']) ? $banner_image['video'] : '';
			$video_thumb = 'no_image.png';

			$link = isset($banner_image['link']) ? $banner_image['link'] : '';
			$link_data = $this->parseSlideLink($link);

			$video_youtube_id = $this->extractYouTubeId($video);
			if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $video_youtube_id)) {
				$video_youtube_id = '';
			}

			$landscape_dimensions = $image !== '' ? $this->model_design_banner_size->imageDimensions($image) : null;
			$portrait_dimensions = $image_portrait !== '' ? $this->model_design_banner_size->imageDimensions($image_portrait) : null;

			$content_position = isset($banner_image['content_position']) ? (string)$banner_image['content_position'] : '';
			if (!in_array($content_position, array('left', 'center', 'right'), true)) {
				$content_position = 'left';
			}

			$data['banner_images'][$key][] = array(
				'title'              => $banner_image['title'],
				// Form field is `text` (paragraph under the title); `subtitle`
				// is the legacy DB column/key kept as an alias.
				'text'               => isset($banner_image['text']) ? $banner_image['text'] : (isset($banner_image['subtitle']) ? $banner_image['subtitle'] : ''),
				'subtitle'           => isset($banner_image['subtitle']) ? $banner_image['subtitle'] : (isset($banner_image['text']) ? $banner_image['text'] : ''),
				'accent_text'        => isset($banner_image['accent_text']) ? $banner_image['accent_text'] : '',
				'primary_btn_text'   => isset($banner_image['primary_btn_text']) ? $banner_image['primary_btn_text'] : '',
				'primary_btn_color'  => isset($banner_image['primary_btn_color']) ? $banner_image['primary_btn_color'] : '',
				'content_position'   => $content_position,
				'link'               => $link,
				'link_type'          => $link_data['type'],
				'link_value'         => $link_data['value'],
				'link_entity_name'   => $link_data['entity_name'],
				'image'              => $image,
				'image_width'        => $landscape_dimensions ? (int)$landscape_dimensions['width'] : 0,
				'image_height'       => $landscape_dimensions ? (int)$landscape_dimensions['height'] : 0,
				'thumb'          	 => $this->model_tool_image->resize($thumb, 100, 100),
				'image_portrait'     => $image_portrait,
				'image_portrait_width'  => $portrait_dimensions ? (int)$portrait_dimensions['width'] : 0,
				'image_portrait_height' => $portrait_dimensions ? (int)$portrait_dimensions['height'] : 0,
				'thumb_portrait'     => $this->model_tool_image->resize($thumb_portrait, 100, 100),
				'video_type'         => isset($banner_image['video_type']) ? $banner_image['video_type'] : '',
				'video'              => $video,
				'video_youtube_id'   => $video_youtube_id,
				'video_thumb'        => $this->model_tool_image->resize($video_thumb, 100, 100),
				'sort_order'         => $banner_image['sort_order']
		);
	}
}

$data['placeholder'] = $this->model_tool_image->resize('no_image.png', 100, 100);
$data['video_placeholder'] = $this->model_tool_image->resize('no_image.png', 100, 100);

$data['header'] = $this->load->controller('common/header');
$data['column_left'] = $this->load->controller('common/column_left');
$data['footer'] = $this->load->controller('common/footer');

$this->response->setOutput($this->load->view('design/banner_form', $data));
}

	private function parseSlideLink($link) {
		$result = array(
			'type' => 'custom',
			'value' => $link,
			'entity_name' => ''
		);

		if (empty($link)) {
			return $result;
		}

		// Normalize: decode HTML entities and URL-encode
		$clean = html_entity_decode($link, ENT_QUOTES, 'UTF-8');

		// Strip full URL or path prefix, leave only query string
		if (preg_match('/^https?:\/\/[^\/]+\/?(?:index\.php)?\?(.*)$/', $clean, $urlMatch)) {
			$clean = $urlMatch[1];
		} elseif (preg_match('/^\/?(?:index\.php)?\?(.*)$/', $clean, $pathMatch)) {
			$clean = $pathMatch[1];
		} elseif (strpos($clean, '?') === 0) {
			$clean = substr($clean, 1);
		}

		if (preg_match('/^route=([^&]+)&(.+)$/', $clean, $m)) {
			$route = urldecode($m[1]);
			$params = array();
			parse_str($m[2], $params);

			$map = array(
				'product/product' => array('type' => 'product', 'id_key' => 'product_id'),
				'product/category' => array('type' => 'category', 'id_key' => 'path'),
				'product/manufacturer/info' => array('type' => 'manufacturer', 'id_key' => 'manufacturer_id'),
				'information/information' => array('type' => 'information', 'id_key' => 'information_id'),
				'blog/post' => array('type' => 'blog', 'id_key' => 'blog_post_id'),
			);

			if (isset($map[$route]) && isset($params[$map[$route]['id_key']])) {
				$result['type'] = $map[$route]['type'];
				$result['value'] = $params[$map[$route]['id_key']];
				$result['entity_name'] = $this->getLinkEntityName($result['type'], $result['value']);
			}
		}

		return $result;
	}

	private function getLinkEntityName($type, $value) {
		switch ($type) {
			case 'product':
				$this->load->model('catalog/product');
				$info = $this->model_catalog_product->getProduct((int)$value);
				return $info ? $info['name'] : '';

			case 'category':
				$this->load->model('catalog/category');
				$info = $this->model_catalog_category->getCategory((int)$value);
				return $info ? strip_tags(html_entity_decode($info['name'], ENT_QUOTES, 'UTF-8')) : '';

			case 'manufacturer':
				$this->load->model('catalog/manufacturer');
				$info = $this->model_catalog_manufacturer->getManufacturer((int)$value);
				return $info ? $info['name'] : '';

			case 'information':
				$this->load->model('catalog/information');
				$descriptions = $this->model_catalog_information->getInformationDescriptions((int)$value);
				if ($descriptions) {
					$first = reset($descriptions);
					return isset($first['title']) ? $first['title'] : '';
				}
				return '';

			case 'blog':
				$this->load->model('extension/module/dockercart_blog_post');
				$info = $this->model_extension_module_dockercart_blog_post->getPost((int)$value);
				if ($info) {
					$descriptions = $this->model_extension_module_dockercart_blog_post->getPostDescriptions((int)$value);
					if ($descriptions) {
						$first = reset($descriptions);
						return isset($first['title']) ? $first['title'] : '';
					}
				}
				return '';
		}

		return '';
	}

	private function extractYouTubeId($value): string {
		$value = trim((string)$value);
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

	protected function validateForm() {
		if (!$this->user->hasPermission('modify', 'design/banner')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		if (isset($this->request->post['banner_description'])) {
			foreach ($this->request->post['banner_description'] as $language_id => $value) {
				if ((utf8_strlen($value['name']) < 3) || (utf8_strlen($value['name']) > 64)) {
					$this->error['name'][$language_id] = $this->language->get('error_name');
				}
			}
		}

		if (isset($this->request->post['banner_image'])) {
			foreach ($this->request->post['banner_image'] as $language_id => $value) {
				foreach ($value as $banner_image_id => $banner_image) {
					if (!empty($banner_image['title']) && ((utf8_strlen($banner_image['title']) < 2) || (utf8_strlen($banner_image['title']) > 255))) {
						$this->error['banner_image'][$language_id][$banner_image_id] = $this->language->get('error_title');
					}
				}
			}
		}

		return !$this->error;
	}

	protected function validateDelete() {
		if (!$this->user->hasPermission('modify', 'design/banner')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}
}
