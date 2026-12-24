<?php

$_['heading_title']    = 'Sitemap';

$_['text_home']        = 'Home';
$_['text_extension']   = 'Add-ons';
$_['text_success']     = 'Success: You have modified Sitemap module!';
$_['text_edit']        = 'Edit Sitemap Module';
$_['text_module_subtitle'] = 'Configure sitemap generation and content rules';
$_['text_enabled']     = 'Enabled';
$_['text_disabled']    = 'Disabled';
$_['text_tab_general']   = 'General';
$_['text_tab_about']     = 'About';
$_['text_tab_general_subtitle'] = 'Sitemap status, URL, content types and generation limits';
$_['text_tab_about_subtitle'] = 'Module information and support contacts';

$_['entry_status']     = 'Status';
$_['button_save']       = 'Save';
$_['button_cancel']     = 'Cancel';
$_['button_generate']   = 'Generate Sitemap';

$_['text_sitemap_url']  = 'Sitemap URL';
$_['text_generated']    = 'Sitemap generated successfully!';
$_['text_last_generated'] = 'Last generated: %s — %d files';
$_['text_last_generated_never'] = 'Last generated: Never';
$_['text_generate_error'] = 'Unexpected error while generating sitemap.';
$_['text_section_module_settings'] = 'Module Status';
$_['text_section_content_types'] = 'Content Types';
$_['text_section_limits'] = 'Sitemap Limits';
$_['tab_products'] = 'Products';
$_['tab_reviews'] = 'Product Reviews';
$_['tab_categories'] = 'Categories';
$_['tab_manufacturers'] = 'Manufacturers';
$_['tab_information'] = 'Information';
$_['text_developer'] = 'Developer';
$_['text_developer_name'] = 'DockerCart Official';
$_['text_contact'] = 'Contact';

$_['entry_products']    = 'Include Products';
$_['entry_product_priority'] = 'Products Priority';
$_['entry_product_changefreq'] = 'Products Change Frequency';

$_['entry_reviews']    = 'Include Product Reviews';
$_['entry_review_priority'] = 'Reviews Priority';
$_['entry_review_changefreq'] = 'Reviews Change Frequency';

$_['entry_categories']  = 'Include Categories';
$_['entry_category_priority'] = 'Categories Priority';
$_['entry_category_changefreq'] = 'Categories Change Frequency';

$_['entry_manufacturers'] = 'Include Manufacturers';
$_['entry_manufacturer_priority'] = 'Manufacturers Priority';
$_['entry_manufacturer_changefreq'] = 'Manufacturers Change Frequency';

$_['entry_information'] = 'Include Information Pages';
$_['entry_information_priority'] = 'Information Pages Priority';
$_['entry_information_changefreq'] = 'Information Pages Change Frequency';

$_['help_products']     = 'Include products in sitemap';
$_['help_reviews']      = 'Include the SEO-indexable review pages of products that have approved reviews';
$_['help_categories']   = 'Include categories in sitemap';
$_['help_manufacturers'] = 'Include manufacturers in sitemap';
$_['help_information']  = 'Include information pages in sitemap';
$_['help_priority']     = 'Priority value from 0.0 to 1.0';
$_['help_changefreq']   = 'How often the page content changes';

$_['entry_limits_heading'] = 'Sitemap Limits';
$_['entry_max_urls']    = 'Maximum URLs per File';
$_['entry_max_file_size_mb'] = 'Maximum File Size (MB)';

$_['help_max_urls']     = 'Maximum number of URLs in one XML file. Default: 50000';
$_['help_max_file_size_mb'] = 'Maximum file size in megabytes. Default: 50';

$_['text_always']      = 'Always';
$_['text_hourly']      = 'Hourly';
$_['text_daily']       = 'Daily';
$_['text_weekly']      = 'Weekly';
$_['text_monthly']     = 'Monthly';
$_['text_yearly']      = 'Yearly';
$_['text_never']       = 'Never';

$_['error_permission']      = 'Warning: You do not have permission to modify Sitemap module!';
$_['error_priority']        = 'Priority must be between 0.0 and 1.0';
$_['error_max_urls']        = 'Max URLs must be between 1000 and 50000';
$_['error_max_file_size_mb'] = 'Max file size must be between 1 and 50 MB';
$_['error_changefreq']      = 'Invalid change frequency';

$_['entry_scheduler_schedule'] = 'Cron Schedule';
$_['text_scheduler_prefix']   = 'Automatic regeneration runs';
$_['text_scheduler_active']   = 'Active';
$_['text_scheduler_inactive'] = 'Inactive';
$_['text_scheduler_hint']     = 'Managed by DockerCart Scheduler. Schedule can be changed in the Scheduler panel.';
$_['entry_autogenerate']      = 'Auto-generate';
$_['entry_schedule']          = 'Auto generate';
$_['help_schedule']           = 'Automatic sitemap regeneration schedule';
$_['text_cron_disabled']      = 'Disabled';
$_['text_every_15m']          = 'Every 15 min';
$_['text_every_30m']          = 'Every 30 min';
$_['text_hourly']             = 'Hourly';
$_['text_every_6h']           = 'Every 6 hours';
$_['text_every_12h']          = 'Every 12 hours';
$_['text_every_3d']           = 'Every 3 days';
$_['text_every_week']         = 'Weekly';
$_['text_every_month']        = 'Monthly';
$_['text_custom']             = 'Custom';

$_['entry_create_gzip']       = 'Create gzipped sitemap files';
$_['help_create_gzip']        = 'When enabled, the generator will create .xml.gz versions of sitemap fragments and update the sitemap index to reference the compressed files. XML is generated by default.';
