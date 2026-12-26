<?php
/**
 * DockerCart Theme Settings
 * Stores global visual settings for the dockercart storefront theme.
 *
 * Settings key group: dockercart_theme
 * Available settings:
 *   dockercart_theme_status         int  1
 *   dockercart_theme_logo_dark      str  path relative to DIR_IMAGE
 *   dockercart_theme_logo_light     str  path relative to DIR_IMAGE
 *   dockercart_theme_logo_text      str  JSON map language_id => text shown beside the logo
 *   dockercart_theme_menu_type      str  horizontal|vertical
 *   dockercart_theme_brand_color    str  #rrggbb (paid themes only — see
 *                                        Dockercart\Catalog\BrandColor)
 *   dockercart_theme_menu_category_images int 0|1 (paid themes only — see
 *                                        Dockercart\Catalog\MenuCategoryImages)
 *   dockercart_theme_show_open_hours  int  0|1 (default 0 — hide open hours in header)
 *   dockercart_theme_social_N_image str  social icon image path (relative to DIR_IMAGE)
 *   dockercart_theme_social_N_link  str  social link URL
 *   dockercart_theme_payment_N_image str  payment icon image path
 *   dockercart_theme_payment_N_link  str  payment link URL
 *
 * Social and payment items support up to 10 rows each.
 * POST uses array inputs: dockercart_theme_social_image[], dockercart_theme_payment_image[], etc.
 *
 * Custom header/footer links also support up to 10 rows each:
 *   dockercart_theme_header_link_N_title  str  link title
 *   dockercart_theme_header_link_N_url    str  link URL
 *   dockercart_theme_footer_link_N_title  str  link title
 *   dockercart_theme_footer_link_N_url    str  link URL
 */

use Dockercart\Catalog\BrandColor;
use Dockercart\Catalog\MenuCategoryImages;
use Dockercart\Theme\LogoText;

class ControllerExtensionModuleDockerCartTheme extends Controller {

    private $error = [];

    public function index() {
        $this->load->language('extension/module/dockercart_theme');
        $this->document->setTitle($this->language->get('heading_title'));

        $this->load->model('setting/setting');
        $this->load->model('tool/image');
        $this->load->model('localisation/language');

        $data['languages'] = $this->model_localisation_language->getLanguages();

        if ($this->request->server['REQUEST_METHOD'] === 'POST' && $this->validate()) {
            $this->_saveSettings();
            $this->session->data['success'] = $this->language->get('text_success');
            $this->response->redirect($this->url->link(
                'extension/module/dockercart_theme',
                'user_token=' . $this->session->data['user_token'],
                true
            ));
        }

        /* ── Breadcrumbs ── */
        /* ── Errors ── */
        $data['error_warning'] = $this->error['warning'] ?? '';
        $data['error_brand_color'] = $this->error['brand_color'] ?? '';

        /* ── Flash success ── */
        if (isset($this->session->data['success'])) {
            $data['success'] = $this->session->data['success'];
            unset($this->session->data['success']);
        } else {
            $data['success'] = '';
        }

        /* ── URLs ── */
        $data['action']      = $this->url->link('extension/module/dockercart_theme', 'user_token=' . $this->session->data['user_token'], true);
        $data['cancel']      = $this->buildExtensionBackUrl();
        $data['user_token']  = $this->session->data['user_token'];

        /* ── Module Status (system module — always enabled) ── */
        $data['dockercart_theme_status'] = 1;

        /* ── Dark Logo ── */
        $logo_dark = (string)$this->config->get('dockercart_theme_logo_dark');
        $data['dockercart_theme_logo_dark'] = $logo_dark;

        if ($logo_dark && is_file(DIR_IMAGE . $logo_dark)) {
            $data['logo_dark_thumb'] = $this->model_tool_image->resize($logo_dark, 200, 80);
        } else {
            $data['logo_dark_thumb'] = $this->model_tool_image->resize('no_image.png', 200, 80);
        }

        $data['placeholder']         = $this->model_tool_image->resize('no_image.png', 200, 80);
        $data['placeholder_payment'] = $this->model_tool_image->resize('no_image.png', 120, 40);
        $data['placeholder_social']  = $this->model_tool_image->resize('no_image.png', 40, 40);

        /* ── Light Logo ── */
        $logo_light = (string)$this->config->get('dockercart_theme_logo_light');
        $data['dockercart_theme_logo_light'] = $logo_light;

        if ($logo_light && is_file(DIR_IMAGE . $logo_light)) {
            $data['logo_light_thumb'] = $this->model_tool_image->resize($logo_light, 200, 80);
        } else {
            $data['logo_light_thumb'] = $this->model_tool_image->resize('no_image.png', 200, 80);
        }

        /* ── Logo text (multilingual, JSON map) ── */
        $logo_text_raw = isset($this->request->post['dockercart_theme_logo_text'])
            ? $this->request->post['dockercart_theme_logo_text']
            : $this->config->get(LogoText::SETTING_KEY);
        $data['dockercart_theme_logo_text'] = LogoText::normalise($logo_text_raw, $data['languages']);

        /* ── Favicon master ── */
        $favicon_master = (string)$this->config->get('dockercart_theme_favicon_master');
        $data['dockercart_theme_favicon_master'] = $favicon_master;

        if ($favicon_master && is_file(DIR_IMAGE . $favicon_master)) {
            $data['favicon_master_thumb'] = $this->model_tool_image->resize($favicon_master, 100, 100);
        } else {
            $data['favicon_master_thumb'] = $this->model_tool_image->resize('no_image.png', 100, 100);
        }

        $data['placeholder_favicon'] = $this->model_tool_image->resize('no_image.png', 100, 100);

        /* ── Category menu type ── */
        $menu_type = (string)$this->config->get('dockercart_theme_menu_type');
        $data['dockercart_theme_menu_type'] = ($menu_type === 'vertical') ? 'vertical' : 'horizontal';

        /* ── Brand colour (paid themes only) ── */
        // The bundled free `dockercart` theme hard-codes its blue palette, so the
        // storefront applies the colour only on installed (paid) themes. The
        // form stays editable everywhere: the value is stored and takes effect
        // as soon as a paid theme is activated.
        $brand_color_raw = isset($this->request->post['dockercart_theme_brand_color'])
            ? (string)$this->request->post['dockercart_theme_brand_color']
            : (string)$this->config->get(BrandColor::SETTING_KEY);
        $data['dockercart_theme_brand_color'] = BrandColor::normalise($brand_color_raw) ?? trim($brand_color_raw);
        $data['brand_color_palette'] = BrandColor::palette($data['dockercart_theme_brand_color']);
        $data['brand_color_default'] = BrandColor::DEFAULT_BRAND;
        $data['brand_color_directory'] = BrandColor::resolveDirectory(
            (string)$this->config->get('config_theme'),
            (string)$this->config->get('theme_' . (string)$this->config->get('config_theme') . '_directory')
        );
        $data['brand_color_supported'] = BrandColor::isSupportedBy($data['brand_color_directory']);

        /* ── Category images in menu (paid themes only) ── */
        // Same gate as the brand colour above: the value is stored
        // everywhere and takes effect as soon as a paid theme is activated
        // (and the setting is switched on).
        $menu_category_images_raw = isset($this->request->post['dockercart_theme_menu_category_images'])
            ? $this->request->post['dockercart_theme_menu_category_images']
            : $this->config->get(MenuCategoryImages::SETTING_KEY);
        $data['dockercart_theme_menu_category_images'] = MenuCategoryImages::isSettingEnabled($menu_category_images_raw) ? 1 : 0;
        $data['menu_category_images_supported'] = MenuCategoryImages::isSupportedBy($data['brand_color_directory']);

        /* ── Call for Price status (default: enabled) ── */
        $call_for_price_raw = $this->config->get('dockercart_theme_call_for_price_status');
        $data['dockercart_theme_call_for_price_status'] = ($call_for_price_raw === null) ? 1 : (int)$call_for_price_raw;

        /* ── Call for Price mode (default: request) ── */
        $call_for_price_mode = (string)$this->config->get('dockercart_theme_call_for_price_mode');
        $data['dockercart_theme_call_for_price_mode'] = ($call_for_price_mode === 'call') ? 'call' : 'request';

        /* ── Sale timer status (default: enabled) ── */
        $sale_timer_raw = $this->config->get('dockercart_theme_sale_timer_status');
        $data['dockercart_theme_sale_timer_status'] = ($sale_timer_raw === null) ? 1 : (int)$sale_timer_raw;

        /* ── Header open hours status (default: disabled) ── */
        $show_open_hours_raw = $this->config->get('dockercart_theme_show_open_hours');
        $data['dockercart_theme_show_open_hours'] = ($show_open_hours_raw === null) ? 0 : (int)$show_open_hours_raw;

        /* ── Messenger FAB status (default: enabled) ── */
        $fab_raw = $this->config->get('dockercart_theme_messenger_fab_status');
        $data['dockercart_theme_messenger_fab_status'] = ($fab_raw === null) ? 0 : (int)$fab_raw;

        /* ── Custom CSS/JS ── */
        // Arbitrary CSS/JS runs in every storefront visitor's browser, so it is
        // a superuser capability (see _saveSettings()): a content manager must
        // not be able to turn a role into stored XSS that reads admin sessions.
        $data['can_custom_code'] = $this->user->isSuperuser();
        $data['dockercart_theme_custom_css'] = (string)$this->config->get('dockercart_theme_custom_css');
        $data['dockercart_theme_custom_js'] = (string)$this->config->get('dockercart_theme_custom_js');

        /* ── Social icons/images (dynamic, up to 10) ── */
        $social_items = [];
        for ($i = 1; $i <= 10; $i++) {
            $image = $this->config->get('dockercart_theme_social_' . $i . '_image');
            $link  = $this->config->get('dockercart_theme_social_' . $i . '_link');
            if (($image === null || (string)$image === '') && ($link === null || (string)$link === '')) {
                break;
            }
            $image_str = (string)$image;
            if ($image_str && is_file(DIR_IMAGE . $image_str)) {
                $thumb = $this->model_tool_image->resize($image_str, 40, 40);
            } else {
                $thumb = $this->model_tool_image->resize('no_image.png', 40, 40);
            }
            $social_items[] = [
                'image' => $image_str,
                'link'  => (string)$link,
                'thumb' => $thumb,
            ];
        }
        $data['social_items'] = $social_items;

        /* ── Messenger icons/images (dynamic, up to 10) ── */
        $messenger_items = [];
        for ($i = 1; $i <= 10; $i++) {
            $image = $this->config->get('dockercart_theme_messenger_' . $i . '_image');
            $link  = $this->config->get('dockercart_theme_messenger_' . $i . '_link');
            $name  = $this->config->get('dockercart_theme_messenger_' . $i . '_name');
            if (($image === null || (string)$image === '') && ($link === null || (string)$link === '')) {
                break;
            }
            $image_str = (string)$image;
            if ($image_str && is_file(DIR_IMAGE . $image_str)) {
                $thumb = $this->model_tool_image->resize($image_str, 40, 40);
            } else {
                $thumb = $this->model_tool_image->resize('no_image.png', 40, 40);
            }
            $messenger_items[] = [
                'image' => $image_str,
                'link'  => (string)$link,
                'name'  => (string)$name,
                'thumb' => $thumb,
            ];
        }
        $data['messenger_items'] = $messenger_items;

        /* ── Payment icons/images (dynamic, up to 10) ── */
        $payment_items = [];
        for ($i = 1; $i <= 10; $i++) {
            $image = $this->config->get('dockercart_theme_payment_' . $i . '_image');
            $link  = $this->config->get('dockercart_theme_payment_' . $i . '_link');
            // Stop at blanked-out or never-written slots
            if (($image === null || (string)$image === '') && ($link === null || (string)$link === '')) {
                break;
            }
            $image_str = (string)$image;
            if ($image_str && is_file(DIR_IMAGE . $image_str)) {
                $thumb = $this->model_tool_image->resize($image_str, 120, 40);
            } else {
                $thumb = $this->model_tool_image->resize('no_image.png', 120, 40);
            }
            $payment_items[] = [
                'image' => $image_str,
                'link'  => (string)$link,
                'thumb' => $thumb,
            ];
        }
        $data['payment_items'] = $payment_items;

        /* ── Custom links (multilingual, JSON arrays) ── */
        if (isset($this->request->post['dockercart_theme_header_links'])) {
            $data['dockercart_theme_header_links'] = $this->normalizeLinks($this->request->post['dockercart_theme_header_links'], $data['languages']);
        } else {
            $data['dockercart_theme_header_links'] = $this->getLinksFromConfig('dockercart_theme_header_links', $data['languages']);
        }

        if (isset($this->request->post['dockercart_theme_footer_links'])) {
            $data['dockercart_theme_footer_links'] = $this->normalizeLinks($this->request->post['dockercart_theme_footer_links'], $data['languages']);
        } else {
            $data['dockercart_theme_footer_links'] = $this->getLinksFromConfig('dockercart_theme_footer_links', $data['languages']);
        }

        /* ── Layout ── */
        $data['header']      = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer']      = $this->load->controller('common/footer');

        $this->response->setOutput($this->load->view('extension/module/dockercart_theme', $data));
    }

    /**
     * Build and persist the full settings array from POST data.
     * Social & payment items are submitted as arrays and saved using flat _N_ key format.
     */
    private function _saveSettings() {
        $p = $this->request->post;
        $languages = $this->model_localisation_language->getLanguages();

        $settings = [
            'dockercart_theme_status'              => 1,
            'dockercart_theme_logo_dark'           => trim((string)($p['dockercart_theme_logo_dark'] ?? '')),
            'dockercart_theme_logo_light'          => trim((string)($p['dockercart_theme_logo_light'] ?? '')),
            'dockercart_theme_logo_text'           => LogoText::encode($p['dockercart_theme_logo_text'] ?? null, $languages),
            'dockercart_theme_favicon_master'      => trim((string)($p['dockercart_theme_favicon_master'] ?? '')),
            'dockercart_theme_menu_type'           => ($p['dockercart_theme_menu_type'] ?? '') === 'vertical' ? 'vertical' : 'horizontal',
            'dockercart_theme_brand_color'         => BrandColor::normalise($p['dockercart_theme_brand_color'] ?? null) ?? '',
            'dockercart_theme_menu_category_images' => MenuCategoryImages::isSettingEnabled($p['dockercart_theme_menu_category_images'] ?? null) ? 1 : 0,
            'dockercart_theme_call_for_price_status' => (int)($p['dockercart_theme_call_for_price_status'] ?? 1),
            'dockercart_theme_call_for_price_mode' => (($p['dockercart_theme_call_for_price_mode'] ?? 'request') === 'call') ? 'call' : 'request',
            'dockercart_theme_sale_timer_status' => (int)($p['dockercart_theme_sale_timer_status'] ?? 1),
            'dockercart_theme_show_open_hours' => (int)($p['dockercart_theme_show_open_hours'] ?? 0),
            'dockercart_theme_messenger_fab_status' => (int)($p['dockercart_theme_messenger_fab_status'] ?? 0),
        ];

        // Custom CSS/JS are executed by every storefront visitor's browser. A
        // script there can read anything the page can read, so only the
        // Administrator group (the implicit superuser) may change them. For
        // every other role the stored values are copied back unchanged:
        // editSetting() replaces *all* rows of this code, so simply omitting the
        // keys would silently wipe the superuser's code on the next save.
        if ($this->user->isSuperuser()) {
            $settings['dockercart_theme_custom_css'] = trim((string)($p['dockercart_theme_custom_css'] ?? ''));
            $settings['dockercart_theme_custom_js'] = trim((string)($p['dockercart_theme_custom_js'] ?? ''));
        } else {
            $settings['dockercart_theme_custom_css'] = (string)$this->config->get('dockercart_theme_custom_css');
            $settings['dockercart_theme_custom_js'] = (string)$this->config->get('dockercart_theme_custom_js');
        }

        // Blank out all 10 slots first (ensures removed rows are cleared)
        for ($n = 1; $n <= 10; $n++) {
            $settings['dockercart_theme_social_' . $n . '_image'] = '';
            $settings['dockercart_theme_social_' . $n . '_link']  = '';
            $settings['dockercart_theme_messenger_' . $n . '_image'] = '';
            $settings['dockercart_theme_messenger_' . $n . '_link']  = '';
            $settings['dockercart_theme_messenger_' . $n . '_name']  = '';
            $settings['dockercart_theme_payment_' . $n . '_image'] = '';
            $settings['dockercart_theme_payment_' . $n . '_link']  = '';
        }

        // Social items (array POST fields)
        $social_images = array_values((array)($p['dockercart_theme_social_image'] ?? []));
        $social_links  = array_values((array)($p['dockercart_theme_social_link']  ?? []));
        foreach ($social_images as $idx => $image) {
            $n = $idx + 1;
            if ($n > 10) break;
            $settings['dockercart_theme_social_' . $n . '_image'] = trim((string)$image);
            $settings['dockercart_theme_social_' . $n . '_link']  = trim((string)($social_links[$idx] ?? ''));
        }

        // Messenger items (array POST fields)
        $messenger_images = array_values((array)($p['dockercart_theme_messenger_image'] ?? []));
        $messenger_links  = array_values((array)($p['dockercart_theme_messenger_link']  ?? []));
        $messenger_names  = array_values((array)($p['dockercart_theme_messenger_name']  ?? []));
        foreach ($messenger_images as $idx => $image) {
            $n = $idx + 1;
            if ($n > 10) break;
            $settings['dockercart_theme_messenger_' . $n . '_image'] = trim((string)$image);
            $settings['dockercart_theme_messenger_' . $n . '_link']  = trim((string)($messenger_links[$idx] ?? ''));
            $settings['dockercart_theme_messenger_' . $n . '_name']  = trim((string)($messenger_names[$idx] ?? ''));
        }

        // Payment items (array POST fields)
        $payment_images = array_values((array)($p['dockercart_theme_payment_image'] ?? []));
        $payment_links  = array_values((array)($p['dockercart_theme_payment_link']  ?? []));
        foreach ($payment_images as $idx => $image) {
            $n = $idx + 1;
            if ($n > 10) break;
            $settings['dockercart_theme_payment_' . $n . '_image'] = trim((string)$image);
            $settings['dockercart_theme_payment_' . $n . '_link']  = trim((string)($payment_links[$idx] ?? ''));
        }

        // Custom header/footer links (multilingual JSON arrays)
        $header_links = $this->normalizeLinks(
            isset($p['dockercart_theme_header_links']) ? $p['dockercart_theme_header_links'] : array(),
            $languages
        );
        $footer_links = $this->normalizeLinks(
            isset($p['dockercart_theme_footer_links']) ? $p['dockercart_theme_footer_links'] : array(),
            $languages
        );

        $settings['dockercart_theme_header_links'] = json_encode($header_links, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $settings['dockercart_theme_footer_links'] = json_encode($footer_links, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $this->model_setting_setting->editSetting('dockercart_theme', $settings);
    }

    private function getLinksFromConfig($setting_key, $languages) {
        $raw_value = $this->config->get($setting_key);

        if (!is_string($raw_value) || $raw_value === '') {
            return [];
        }

        $decoded = json_decode($raw_value, true);

        if (!is_array($decoded)) {
            return [];
        }

        return $this->normalizeLinks($decoded, $languages);
    }

    private function normalizeLinks($links, $languages) {
        if (!is_array($links)) {
            return [];
        }

        $normalized = [];

        foreach ($links as $link) {
            if (!is_array($link)) {
                continue;
            }

            $item = [
                'title' => [],
                'url' => [],
                'sort_order' => isset($link['sort_order']) ? (int)$link['sort_order'] : 0,
            ];

            $has_content = false;

            foreach ($languages as $language) {
                $language_id = (int)$language['language_id'];

                $title = '';
                if (isset($link['title']) && is_array($link['title']) && isset($link['title'][$language_id])) {
                    $title = trim((string)$link['title'][$language_id]);
                }

                $url = '';
                if (isset($link['url']) && is_array($link['url']) && isset($link['url'][$language_id])) {
                    $url = trim((string)$link['url'][$language_id]);
                }

                if ($title !== '' || $url !== '') {
                    $has_content = true;
                }

                $item['title'][$language_id] = $title;
                $item['url'][$language_id] = $url;
            }

            if ($has_content) {
                $normalized[] = $item;
            }
        }

        usort($normalized, function ($a, $b) {
            return (int)$a['sort_order'] <=> (int)$b['sort_order'];
        });

        return $normalized;
    }

    protected function validate() {
        if (!$this->user->hasPermission('modify', 'extension/module/dockercart_theme')) {
            $this->error['warning'] = $this->language->get('error_permission');
        }

        // A value that is neither empty nor a hex colour would be silently
        // dropped by normalise(), so reject the save instead of losing it.
        $brand_color = trim((string)($this->request->post['dockercart_theme_brand_color'] ?? ''));

        if ($brand_color !== '' && BrandColor::normalise($brand_color) === null) {
            $this->error['brand_color'] = $this->language->get('error_brand_color');
        }

        return !$this->error;
    }

    /* Called by marketplace installer */
    public function install() {
        $this->load->model('setting/setting');

        $this->model_setting_setting->editSetting('dockercart_theme', [
            'dockercart_theme_status'    => 1,
            'dockercart_theme_logo_dark' => '',
            'dockercart_theme_logo_light' => '',
            'dockercart_theme_logo_text' => '',
            'dockercart_theme_favicon_master' => '',
            'dockercart_theme_menu_type' => 'horizontal',
            'dockercart_theme_brand_color' => '',
            'dockercart_theme_menu_category_images' => 0,
            'dockercart_theme_call_for_price_status' => 1,
            'dockercart_theme_call_for_price_mode' => 'request',
            'dockercart_theme_sale_timer_status' => 1,
            'dockercart_theme_show_open_hours' => 0,
            'dockercart_theme_social_1_image' => '',
            'dockercart_theme_social_1_link'  => '',
            'dockercart_theme_social_2_image' => '',
            'dockercart_theme_social_2_link'  => '',
            'dockercart_theme_social_3_image' => '',
            'dockercart_theme_social_3_link'  => '',
            'dockercart_theme_social_4_image' => '',
            'dockercart_theme_social_4_link'  => '',
            'dockercart_theme_payment_1_image' => '',
            'dockercart_theme_payment_1_link' => '',
            'dockercart_theme_payment_2_image' => '',
            'dockercart_theme_payment_2_link' => '',
            'dockercart_theme_payment_3_image' => '',
            'dockercart_theme_payment_3_link' => '',
            'dockercart_theme_payment_4_image' => '',
            'dockercart_theme_payment_4_link' => '',
            'dockercart_theme_header_links' => '[]',
            'dockercart_theme_footer_links' => '[]',
        ]);
    }

    public function uninstall() {
        $this->load->model('setting/setting');
        $this->model_setting_setting->deleteSetting('dockercart_theme');
    }
}
