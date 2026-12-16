<?php
class ControllerExtensionModuleDockercartShopFeatures extends Controller {
    public function index($setting) {
        if (!isset($setting['status']) || !(int)$setting['status']) {
            return '';
        }

        $this->load->language('extension/module/dockercart_shop_features');

        $this->load->model('localisation/language');

        $context = \Dockercart\LocalizedValue::context(
            $this->model_localisation_language->getLanguages(),
            (int)$this->config->get('config_language_id'),
            isset($this->session->data['language']) ? (string)$this->session->data['language'] : '',
            (string)$this->config->get('config_language')
        );

        $features = isset($setting['features']) && is_array($setting['features']) ? $setting['features'] : array();

        $data['features'] = array();

        $data['section_title'] = \Dockercart\LocalizedValue::resolve(
            isset($setting['section_title']) ? $setting['section_title'] : null,
            $context['language_id'],
            $context['language_code'],
            $context['default_language_id'],
            $context['default_language_code']
        );

        $data['section_subtitle'] = \Dockercart\LocalizedValue::resolve(
            isset($setting['section_subtitle']) ? $setting['section_subtitle'] : null,
            $context['language_id'],
            $context['language_code'],
            $context['default_language_id'],
            $context['default_language_code']
        );

        foreach ($features as $feature) {
            if (!is_array($feature)) {
                continue;
            }

            $title = \Dockercart\LocalizedValue::resolve(
                isset($feature['title']) ? $feature['title'] : null,
                $context['language_id'],
                $context['language_code'],
                $context['default_language_id'],
                $context['default_language_code']
            );

            $text = \Dockercart\LocalizedValue::resolve(
                isset($feature['text']) ? $feature['text'] : null,
                $context['language_id'],
                $context['language_code'],
                $context['default_language_id'],
                $context['default_language_code']
            );

            if ($title === '' && $text === '') {
                continue;
            }

            $data['features'][] = array(
                'icon' => isset($feature['icon']) && $feature['icon'] !== '' ? (string)$feature['icon'] : 'truck',
                'title' => $title,
                'text' => $text,
                'sort_order' => isset($feature['sort_order']) ? (int)$feature['sort_order'] : 0
            );
        }

        usort($data['features'], function($a, $b) {
            return (int)$a['sort_order'] <=> (int)$b['sort_order'];
        });

        if (!$data['features']) {
            $data['features'][] = array('icon' => 'truck', 'title' => $this->language->get('text_default_feature_1_title'), 'text' => $this->language->get('text_default_feature_1_text'));
            $data['features'][] = array('icon' => 'shield-check', 'title' => $this->language->get('text_default_feature_2_title'), 'text' => $this->language->get('text_default_feature_2_text'));
            $data['features'][] = array('icon' => 'refresh-ccw', 'title' => $this->language->get('text_default_feature_3_title'), 'text' => $this->language->get('text_default_feature_3_text'));
            $data['features'][] = array('icon' => 'headset', 'title' => $this->language->get('text_default_feature_4_title'), 'text' => $this->language->get('text_default_feature_4_text'));
        }

        return $this->load->view('extension/module/dockercart_shop_features', $data);
    }
}
