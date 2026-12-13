<?php
// Heading
$_['heading_title']     = 'Theme Settings';

// Text
$_['text_extension']    = 'Add-ons';
$_['text_success']      = 'Success: Theme settings have been updated.';
$_['text_edit']         = 'Edit Theme Settings';
$_['text_enabled']      = 'Enabled';
$_['text_disabled']     = 'Disabled';
$_['text_home']         = 'Home';

// Entry labels
$_['entry_call_for_price_status'] = 'Show "Price on request" button';
$_['entry_call_for_price_mode'] = '"Price on request" button mode';
$_['entry_sale_timer_status'] = 'Show sale timers';
$_['entry_show_open_hours'] = 'Show open hours in header';
$_['entry_logo_dark']   = 'Logo on dark background';
$_['entry_logo_light']  = 'Logo on light background';
$_['entry_favicon_master'] = 'Favicon master image';
$_['entry_menu_type']   = 'Category Menu Type';
$_['entry_brand_color'] = 'Theme brand colour';
$_['entry_social_block'] = 'Social Icons & Links';
$_['entry_social_icon']  = 'Icon';
$_['entry_social_link']  = 'Link';
$_['entry_payment_block'] = 'Payment Icons';
$_['entry_messenger_block'] = 'Messenger Icons & Links';
$_['entry_messenger_name'] = 'Name';
$_['entry_payment_image'] = 'Payment Image';
$_['entry_payment_link']  = 'Payment Link';
$_['entry_features_product'] = 'Product card features';
$_['entry_features_category'] = 'Category features';
$_['entry_features_quickview'] = 'Quick view features';
$_['entry_feature_icon'] = 'Icon';
$_['entry_feature_title'] = 'Title';
$_['entry_feature_text'] = 'Description';
$_['entry_feature_sort_order'] = 'Sort Order';

// Help texts
$_['help_logo_dark']    = 'Version optimised for dark backgrounds (footer, dark sections). Recommended: white or light-coloured variant of your logo. If empty, the store name is shown as text. Path is relative to the /image/ directory.';
$_['help_logo_light']   = 'Version optimised for light backgrounds (header, light sections). If empty, the store logo from settings will be used.';
$_['text_logo_preview_light'] = 'Preview on light';
$_['text_logo_preview_dark']  = 'Preview on dark';
$_['help_favicon_master'] = 'Single source image for all favicon sizes (16x16 to 128x128 + Apple touch icon).';
$_['help_favicon_master_hint'] = 'Recommended upload: square 128x128 PNG. The theme will auto-generate favicon sizes and insert them into the site header.';
$_['help_menu_type']    = 'Choose how categories are shown in the header: classic horizontal bar or vertical dropdown button.';
$_['help_brand_color']  = 'One hex colour the paid theme paints its accents with (buttons, links, active states). The theme derives the hover shade, the tinted background and the readable text colour automatically. Leave the field empty to keep the theme palette.';
$_['help_brand_color_pro'] = 'Works on paid DockerCart themes only. The bundled free theme uses its own blue palette and ignores the value.';
$_['text_brand_color_pro'] = 'PRO';
$_['text_brand_color_placeholder'] = '#2563eb';
$_['text_brand_color_state_paid'] = 'The active theme «%s» applies the brand colour.';
$_['text_brand_color_state_free'] = 'The active theme «%s» is the bundled free theme: the colour is saved but takes effect only after you switch to a paid theme.';
$_['text_brand_color_token_brand'] = 'Base';
$_['text_brand_color_token_hover'] = 'Hover';
$_['text_brand_color_token_soft'] = 'Background';
$_['text_brand_color_token_contrast'] = 'Text on colour';
$_['button_brand_color_reset'] = 'Reset';
$_['help_call_for_price_status'] = 'When enabled, products with zero price show a "Price on request" button instead of a price. Individual products can override this with the per-product setting in the Data tab.';
$_['help_call_for_price_mode'] = 'Call: the button dials the store phone number (tel: link). If no phone is configured, it becomes a "Write to us" choice: the store messengers first, then e-mail. Request: the button opens a modal with a request form (name, phone, comment) and creates a one-click order with the "Awaiting request" status.';
$_['text_call_for_price_mode_call'] = 'Call (phone link)';
$_['text_call_for_price_mode_request'] = 'Request (one-click order form)';
$_['help_sale_timer_status'] = 'Show countdown timers on products with an active special price (until the sale end date). When disabled, sale prices are still shown without a timer.';
$_['help_show_open_hours'] = 'Show store open hours next to the phone in the header top bar. Disabled by default.';
$_['help_social_block']   = 'Configure up to 4 social links with selectable icons. Empty link = icon is not displayed in footer.';
$_['entry_messenger_fab_status'] = 'Messenger on product page';
$_['help_messenger_fab_status']  = 'Show messenger contact buttons on the product page, below the feature blocks. Enabled by default.';
$_['help_payment_block']  = 'Upload payment icons (images). Empty image = item is not displayed in footer.';
$_['help_messenger_block'] = 'Configure messenger icons and links for the FAB widget and the "Write to us" call-for-price fallback. Empty image hides the FAB icon; a link alone is enough for the fallback.';
$_['help_theme_features']   = 'These feature blocks are used on product page, category page and quick view. Add as many rows as needed; all texts are multilingual.';

// Menu type labels
$_['text_menu_horizontal'] = 'Horizontal';
$_['text_menu_vertical']   = 'Vertical';

// Entry labels (custom links)
$_['entry_header_links'] = 'Header Links';
$_['entry_footer_links'] = 'Footer Links';
$_['entry_link_title']   = 'Link Title';
$_['entry_link_url']     = 'Link URL';

// Help texts (custom links)
$_['help_header_links']  = 'Custom links shown in the header navigation after information pages. Empty title or URL = item is not displayed.';
$_['help_footer_links']  = 'Custom links shown in the footer Information column after information pages. Empty title or URL = item is not displayed.';

// Buttons
$_['button_save']       = 'Save';
$_['button_cancel']     = 'Cancel';
$_['button_image']      = 'Select';
$_['button_clear']      = 'Clear';
$_['button_add_social'] = 'Add social link';
$_['button_add_payment']= 'Add payment icon';
$_['button_add_messenger'] = 'Add messenger';
$_['button_add_feature'] = 'Add feature';
$_['button_add_header_link'] = 'Add header link';
$_['button_add_footer_link'] = 'Add footer link';

// Tab titles
$_['text_tab_general']             = 'General';
$_['text_tab_general_subtitle']    = 'Menu type, logos, favicon and brand colour';
$_['text_tab_social_payments']     = 'Social & Payments';
$_['text_tab_social_payments_subtitle'] = 'Social links, messenger widget and payment icons';
$_['text_tab_features']            = 'Features';
$_['text_tab_features_subtitle']   = 'Product, category and quick view feature blocks';
$_['text_tab_links']               = 'Links';
$_['text_tab_links_subtitle']      = 'Custom navigation links for header and footer';
$_['text_tab_custom_code']         = 'Custom Code';
$_['text_tab_custom_code_subtitle'] = 'Custom CSS and JavaScript';

// Custom code (CSS/JS)
$_['entry_custom_css'] = 'Custom CSS';
$_['entry_custom_js'] = 'Custom JavaScript';
$_['help_custom_css'] = 'Custom CSS code inserted into the <head> section of every page.';
$_['help_custom_js'] = 'Custom JavaScript code inserted before the closing </body> tag.';
$_['help_custom_code_superuser'] = 'Only the Administrator group can change the custom CSS/JavaScript: this code runs in every storefront visitor\'s browser.';

// Section headings
$_['text_section_general'] = 'Module Settings';
$_['text_section_logos']   = 'Logos';
$_['text_search_icons']    = 'Search icons...';
$_['text_multilingual_settings'] = 'Multilingual content';
$_['text_choose_icon'] = 'Choose icon';
$_['text_close'] = 'Close';
$_['text_icon_picker_aria'] = 'Icon picker';

// Column
$_['column_action'] = 'Action';

// Default feature content
$_['text_default_product_feature_1_title'] = 'Delivery';
$_['text_default_product_feature_1_text'] = 'Free shipping';
$_['text_default_product_feature_2_title'] = 'Warranty';
$_['text_default_product_feature_2_text'] = 'Official warranty';
$_['text_default_product_feature_3_title'] = 'Returns';
$_['text_default_product_feature_3_text'] = '30-day return';

$_['text_default_category_feature_1_title'] = 'Catalog depth';
$_['text_default_category_feature_1_text'] = '%s+ products across %s subcategories';
$_['text_default_category_feature_2_title'] = 'Brand coverage';
$_['text_default_category_feature_2_text'] = '%s global brands and verified suppliers';
$_['text_default_category_feature_3_title'] = 'Support';
$_['text_default_category_feature_3_text'] = 'Expert guidance before and after purchase';

$_['text_default_quickview_feature_1_title'] = '';
$_['text_default_quickview_feature_1_text'] = 'Free shipping on this item';
$_['text_default_quickview_feature_2_title'] = '';
$_['text_default_quickview_feature_2_text'] = '2-year manufacturer warranty';
$_['text_default_quickview_feature_3_title'] = '';
$_['text_default_quickview_feature_3_text'] = '30-day hassle-free returns';

// Errors
$_['error_permission']  = 'Warning: You do not have permission to modify this module!';
$_['error_brand_color'] = 'Warning: The brand colour must be a hex value such as #2563eb or #26e.';
