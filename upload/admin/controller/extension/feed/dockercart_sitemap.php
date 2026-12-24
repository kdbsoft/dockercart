<?php

use Dockercart\Seo\StoreUrl;

class ControllerExtensionFeedDockercartSitemap extends Controller {
    private $logger;
    private $error = array();

     /**
     * Constructor - Initialize logger
     */
    public function __construct($registry) {
        parent::__construct($registry);
        
        // Initialize centralized logger
        $this->logger = new DockercartLogger($this->registry, 'sitemap');
    }

    public function index() {
        $this->load->language('extension/feed/dockercart_sitemap');

        $this->document->setTitle($this->language->get('heading_title'));

        $this->load->model('setting/setting');

        if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
            $schedule = null;
            if (isset($this->request->post['dockercart_sitemap_schedule'])) {
                $schedule = (string)$this->request->post['dockercart_sitemap_schedule'];
            }

            $settings_post = $this->request->post;
            if ($schedule !== null) {
                // The scheduler task row is the single source of truth for the
                // schedule; do not keep a stale copy in oc_setting.
                unset($settings_post['dockercart_sitemap_schedule']);
            }

            $this->model_setting_setting->editSetting('dockercart_sitemap', $settings_post);

            // Keep native feed status in sync so Extensions > Feeds shows the correct state
            if (isset($this->request->post['feed_dockercart_sitemap_status'])) {
                $feed_status = (int)$this->request->post['feed_dockercart_sitemap_status'];
            } elseif (isset($this->request->post['dockercart_sitemap_status'])) {
                $feed_status = (int)$this->request->post['dockercart_sitemap_status'];
            } elseif (isset($this->request->post['module_dockercart_sitemap_status'])) {
                $feed_status = (int)$this->request->post['module_dockercart_sitemap_status'];
            } else {
                $feed_status = 0;
            }
            // editSetting() replaces the whole feed code and inserts the row when
            // it is missing (editSettingValue() is UPDATE-only and was a no-op).
            $this->model_setting_setting->editSetting('feed_dockercart_sitemap', array('feed_dockercart_sitemap_status' => $feed_status));

            $module_data = array();
            foreach ($settings_post as $key => $value) {
                if (strpos($key, 'module_') === 0) {
                    $module_data[$key] = $value;
                } else {
                    $module_data['module_' . $key] = $value;
                }
            }
            $this->model_setting_setting->editSetting('module_dockercart_sitemap', $module_data);

            // Update scheduler task (normalises the posted schedule and enables/
            // disables the task in one place).
            $tasks = $this->dockercart_scheduler->getTasksByType('dockercart_sitemap_generate');
            $task = !empty($tasks) ? $tasks[0] : null;
            $schedule = $schedule ?? (string)($task['cron_schedule'] ?? '');

            if ($task) {
                $this->dockercart_scheduler->updateTaskSchedule('dockercart_sitemap_generate', $schedule);
            } else {
                $normalized = \DockercartScheduler::normalizeSchedule($schedule);
                $this->dockercart_scheduler->registerTask(
                    'dockercart_sitemap_generate',
                    'Sitemap Generate',
                    'php /var/www/html/bin/dockercart_sitemap_generate.php',
                    $normalized,
                    $normalized !== ''
                );
            }

            $this->session->data['success'] = $this->language->get('text_success');

            $this->response->redirect($this->buildExtensionBackUrl('feed'));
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


        $data['action'] = $this->url->link('extension/feed/dockercart_sitemap', 'user_token=' . $this->session->data['user_token'], true);
        $data['cancel'] = $this->buildExtensionBackUrl('feed');
        $data['generate'] = $this->url->link('extension/feed/dockercart_sitemap', 'user_token=' . $this->session->data['user_token'] . '&generate=1', true);


        $settings = array(
            'dockercart_sitemap_status',
            'dockercart_sitemap_products',
            'dockercart_sitemap_reviews',
            'dockercart_sitemap_review_priority',
            'dockercart_sitemap_review_changefreq',
            'dockercart_sitemap_categories',
            'dockercart_sitemap_manufacturers',
            'dockercart_sitemap_information',
            'dockercart_sitemap_product_priority',
            'dockercart_sitemap_product_changefreq',
            'dockercart_sitemap_category_priority',
            'dockercart_sitemap_category_changefreq',
            'dockercart_sitemap_manufacturer_priority',
            'dockercart_sitemap_manufacturer_changefreq',
            'dockercart_sitemap_information_priority',
            'dockercart_sitemap_information_changefreq',
            'dockercart_sitemap_max_urls',
            'dockercart_sitemap_max_file_size_mb'
            ,'dockercart_sitemap_create_gzip'
        );

        foreach ($settings as $setting) {
            if (isset($this->request->post[$setting])) {
                $data[$setting] = $this->request->post[$setting];
            } else {
                $data[$setting] = $this->config->get($setting);
            }
        }

        if (!isset($data['dockercart_sitemap_review_priority'])) {
            $data['dockercart_sitemap_review_priority'] = '0.6';
        }
        if (!isset($data['dockercart_sitemap_review_changefreq'])) {
            $data['dockercart_sitemap_review_changefreq'] = 'weekly';
        }

        if (!isset($data['dockercart_sitemap_product_priority'])) {
            $data['dockercart_sitemap_product_priority'] = '0.8';
        }
        if (!isset($data['dockercart_sitemap_product_changefreq'])) {
            $data['dockercart_sitemap_product_changefreq'] = 'weekly';
        }
        if (!isset($data['dockercart_sitemap_category_priority'])) {
            $data['dockercart_sitemap_category_priority'] = '0.9';
        }
        if (!isset($data['dockercart_sitemap_category_changefreq'])) {
            $data['dockercart_sitemap_category_changefreq'] = 'weekly';
        }
        if (!isset($data['dockercart_sitemap_manufacturer_priority'])) {
            $data['dockercart_sitemap_manufacturer_priority'] = '0.7';
        }
        if (!isset($data['dockercart_sitemap_manufacturer_changefreq'])) {
            $data['dockercart_sitemap_manufacturer_changefreq'] = 'monthly';
        }
        if (!isset($data['dockercart_sitemap_information_priority'])) {
            $data['dockercart_sitemap_information_priority'] = '0.5';
        }
        if (!isset($data['dockercart_sitemap_information_changefreq'])) {
            $data['dockercart_sitemap_information_changefreq'] = 'monthly';
        }
        if (!isset($data['dockercart_sitemap_max_urls'])) {
            $data['dockercart_sitemap_max_urls'] = '50000';
        }
        if (!isset($data['dockercart_sitemap_max_file_size_mb'])) {
            $data['dockercart_sitemap_max_file_size_mb'] = '50';
        }
        if (!isset($data['dockercart_sitemap_create_gzip'])) {
            $data['dockercart_sitemap_create_gzip'] = 0;
        }

        $data['changefreq_options'] = array(
            'always'  => $this->language->get('text_always'),
            'hourly'  => $this->language->get('text_hourly'),
            'daily'   => $this->language->get('text_daily'),
            'weekly'  => $this->language->get('text_weekly'),
            'monthly' => $this->language->get('text_monthly'),
            'yearly'  => $this->language->get('text_yearly'),
            'never'   => $this->language->get('text_never')
        );


        $data['sitemap_url'] = StoreUrl::base(
            (string)$this->config->get('config_url') ?: (defined('HTTP_CATALOG') ? HTTP_CATALOG : ''),
            (string)$this->config->get('config_ssl') ?: (defined('HTTPS_CATALOG') ? HTTPS_CATALOG : '')
        ) . 'sitemap.xml';

        $sitemap_files = glob(DIR_APPLICATION . '../sitemap*.xml');
        $sitemap_gzfiles = glob(DIR_APPLICATION . '../sitemap*.xml.gz');
        $sitemap_all = array_merge($sitemap_files ?: [], $sitemap_gzfiles ?: []);
        if (!empty($sitemap_all)) {
            $latest_mtime = 0;
            foreach ($sitemap_all as $sf) {
                $mt = filemtime($sf);
                if ($mt > $latest_mtime) {
                    $latest_mtime = $mt;
                }
            }
            $data['last_generated'] = date('c', $latest_mtime);
        } else {
            $data['last_generated'] = '';
        }
        $data['sitemap_file_count'] = count(array_unique($sitemap_all));

        $data['generate_ajax'] = $this->url->link('extension/feed/dockercart_sitemap/ajaxGenerate', 'user_token=' . $this->session->data['user_token'], true);

        // Scheduler info
        $tasks = $this->dockercart_scheduler->getTasksByType('dockercart_sitemap_generate');
        $task = !empty($tasks) ? $tasks[0] : null;

        $data['schedule_options'] = array(
            '' => $this->language->get('text_cron_disabled'),
        );

        foreach (\DockercartScheduler::SCHEDULES as $preset) {
            $data['schedule_options'][$preset] = $this->language->get(\DockercartScheduler::SCHEDULE_LABELS[$preset]);
        }

        if (isset($this->request->post['dockercart_sitemap_schedule'])) {
            $current_schedule = (string)$this->request->post['dockercart_sitemap_schedule'];
        } else {
            $current_schedule = $task ? (string)($task['cron_schedule'] ?? 'daily') : 'daily';
        }

        // Old installs may carry a raw cron expression; show it instead of
        // letting the browser fall back to the first option (Disabled).
        if ($current_schedule !== '' && !\DockercartScheduler::isPreset($current_schedule)) {
            $data['schedule_options'][$current_schedule] = $this->language->get('text_custom') . ': ' . $current_schedule;
        }

        $data['dockercart_sitemap_schedule'] = $current_schedule;



        $data['entry_limits_heading'] = $this->language->get('entry_limits_heading');
        $data['entry_max_urls'] = $this->language->get('entry_max_urls');
        $data['help_max_urls'] = $this->language->get('help_max_urls');
        $data['entry_max_file_size_mb'] = $this->language->get('entry_max_file_size_mb');
        $data['help_max_file_size_mb'] = $this->language->get('help_max_file_size_mb');

        $data['entry_create_gzip'] = $this->language->get('entry_create_gzip');
        $data['help_create_gzip'] = $this->language->get('help_create_gzip');

        $data['header'] = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer'] = $this->load->controller('common/footer');

        $this->response->setOutput($this->load->view('extension/feed/dockercart_sitemap', $data));
    }

    public function ajaxGenerate() {
        $this->load->language('extension/feed/dockercart_sitemap');

        $json = array();


        if (!$this->user->hasPermission('modify', 'extension/feed/dockercart_sitemap')) {
            $json['error'] = $this->language->get('error_permission');
            $this->response->addHeader('Content-Type: application/json');
            $this->response->setOutput(json_encode($json));
            return;
        }

        try {

            set_error_handler(function($errno, $errstr, $errfile, $errline) {
                throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
            });


            try {
                $cli_script = DIR_APPLICATION . '../bin/dockercart_sitemap_generate.php';
                $cmd = sprintf('php %s 2>&1', escapeshellarg($cli_script));
                $output = [];
                $return_code = 0;
                exec($cmd, $output, $return_code);

                if ($return_code !== 0) {
                    throw new \RuntimeException('Catalog generation failed: ' . implode("\n", $output));
                }
            } finally {
                restore_error_handler();
            }

            $files = glob(DIR_APPLICATION . '../sitemap*.xml');
            $gzfiles = glob(DIR_APPLICATION . '../sitemap*.xml.gz');
            $files = $files ?: array();
            $gzfiles = $gzfiles ?: array();
            $files = array_values(array_unique(array_merge($files, $gzfiles)));

            if (!empty($files)) {
                $latest_mtime = 0;
                foreach ($files as $sf) {
                    $mt = filemtime($sf);
                    if ($mt > $latest_mtime) {
                        $latest_mtime = $mt;
                    }
                }
                $last_generated = date('c', $latest_mtime);
            } else {
                $last_generated = '';
            }
            $file_count = count($files);


            $json['success'] = $this->language->get('text_generated');
            $json['files'] = array();
            foreach ($files as $f) {
                $json['files'][] = array(
                    'name' => basename($f),
                    'size' => is_file($f) ? filesize($f) : 0,
                    'lastmod' => is_file($f) ? date('c', filemtime($f)) : null
                );
            }
            $json['last_generated'] = $last_generated;
            $json['file_count'] = $file_count;
        } catch (\Throwable $e) {
            $json['error'] = $e->getMessage();
            $this->logger->info('DockerCart Sitemap generation error: ' . $e->__toString());
        }

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }



    public function install() {
        $this->load->model('setting/setting');


        $defaults = array(
            'dockercart_sitemap_status' => 0,
            'dockercart_sitemap_products' => 1,
            'dockercart_sitemap_reviews' => 1,
            'dockercart_sitemap_review_priority' => '0.6',
            'dockercart_sitemap_review_changefreq' => 'weekly',
            'dockercart_sitemap_categories' => 1,
            'dockercart_sitemap_manufacturers' => 1,
            'dockercart_sitemap_information' => 1,
            'dockercart_sitemap_product_priority' => '0.8',
            'dockercart_sitemap_product_changefreq' => 'weekly',
            'dockercart_sitemap_category_priority' => '0.9',
            'dockercart_sitemap_category_changefreq' => 'weekly',
            'dockercart_sitemap_manufacturer_priority' => '0.7',
            'dockercart_sitemap_manufacturer_changefreq' => 'monthly',
            'dockercart_sitemap_information_priority' => '0.5',
            'dockercart_sitemap_information_changefreq' => 'monthly',
            'dockercart_sitemap_max_urls' => '50000',
            'dockercart_sitemap_max_file_size_mb' => '50',
            'dockercart_sitemap_create_gzip' => 0,
            'dockercart_sitemap_autogenerate' => 0
        );

        // editSetting() only keeps keys that start with the code, so the module
        // copy needs the `module_` prefix or it deletes every module row and
        // inserts nothing (leaving module_dockercart_sitemap_status missing).
        $module_defaults = array();
        foreach ($defaults as $key => $value) {
            $module_defaults['module_' . $key] = $value;
        }

        $this->model_setting_setting->editSetting('dockercart_sitemap', $defaults);
        $this->model_setting_setting->editSetting('module_dockercart_sitemap', $module_defaults);
        $this->model_setting_setting->editSetting('feed_dockercart_sitemap', array('feed_dockercart_sitemap_status' => 0));

        // Register scheduled sitemap generation task (preset, enabled like the seed)
        $this->dockercart_scheduler->registerTask(
            'dockercart_sitemap_generate',
            'Sitemap Generate',
            'php /var/www/html/bin/dockercart_sitemap_generate.php',
            \DockercartScheduler::DEFAULT_SCHEDULE,
            true
        );

    }


    public function uninstall() {
        $this->load->model('setting/setting');
        $this->model_setting_setting->deleteSetting('dockercart_sitemap');

        // Unregister scheduled sitemap generation task
        $this->dockercart_scheduler->unregisterTask('dockercart_sitemap_generate');


        $files = array_merge(
            glob(DIR_APPLICATION . '../sitemap*.xml') ?: array(),
            glob(DIR_APPLICATION . '../sitemap*.xml.gz') ?: array(),
            glob(DIR_APPLICATION . '../sitemap*.tmp') ?: array()
        );
        foreach (array_unique($files) as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        foreach (array(DIR_APPLICATION . '../sitemap.lock', (defined('DIR_STORAGE') ? DIR_STORAGE . 'sitemap.lock' : '')) as $lock) {
            if ($lock !== '' && is_file($lock)) {
                @unlink($lock);
            }
        }


        $this->model_setting_setting->deleteSetting('module_dockercart_sitemap');
    }



    protected function validate() {
        if (!$this->user->hasPermission('modify', 'extension/feed/dockercart_sitemap')) {
            $this->error['warning'] = $this->language->get('error_permission');
        }


        $priorities = array(
            'dockercart_sitemap_product_priority',
            'dockercart_sitemap_review_priority',
            'dockercart_sitemap_category_priority',
            'dockercart_sitemap_manufacturer_priority',
            'dockercart_sitemap_information_priority'
        );

        foreach ($priorities as $priority) {
            if (isset($this->request->post[$priority])) {
                $raw = $this->request->post[$priority];
                if (!is_numeric($raw)) {
                    $this->error['warning'] = $this->language->get('error_priority');
                    break;
                }
                $value = (float)$raw;
                if ($value < 0 || $value > 1) {
                    $this->error['warning'] = $this->language->get('error_priority');
                    break;
                }
            }
        }

        $changefreq_options = array('always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never');
        foreach (array(
            'dockercart_sitemap_product_changefreq',
            'dockercart_sitemap_review_changefreq',
            'dockercart_sitemap_category_changefreq',
            'dockercart_sitemap_manufacturer_changefreq',
            'dockercart_sitemap_information_changefreq'
        ) as $changefreq_key) {
            if (isset($this->request->post[$changefreq_key]) && !in_array((string)$this->request->post[$changefreq_key], $changefreq_options, true)) {
                $this->error['warning'] = $this->language->get('error_changefreq');
                break;
            }
        }

        // sitemaps.org: max 50,000 URLs and 50 MB (uncompressed) per file.
        if (isset($this->request->post['dockercart_sitemap_max_urls'])) {
            $max_urls = $this->request->post['dockercart_sitemap_max_urls'];
            if (!ctype_digit((string)$max_urls) || (int)$max_urls < 1000 || (int)$max_urls > 50000) {
                $this->error['warning'] = $this->language->get('error_max_urls');
            }
        }

        if (isset($this->request->post['dockercart_sitemap_max_file_size_mb'])) {
            $max_mb = $this->request->post['dockercart_sitemap_max_file_size_mb'];
            if (!ctype_digit((string)$max_mb) || (int)$max_mb < 1 || (int)$max_mb > 50) {
                $this->error['warning'] = $this->language->get('error_max_file_size_mb');
            }
        }

        return !$this->error;
    }
}
?>
