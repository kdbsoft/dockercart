<?php
/**
 * DockerCart Universal Payment - Admin Language (English)
 */

// Heading
$_['heading_title']                = 'Universal Payment';

// Text
$_['text_extension']               = 'Add-ons';
$_['text_success']                 = 'Success: You have modified Universal Payment settings!';
$_['text_success_add']             = 'Success: Payment method has been added!';
$_['text_success_edit']            = 'Success: Payment method has been updated!';
$_['text_success_delete']          = 'Success: Payment method has been deleted!';
$_['text_edit']                    = 'Edit Universal Payment';
$_['text_module_description']      = 'Flexible payment configuration with multiple methods, geo zones, and order conditions';
$_['text_add_method']              = 'Add Payment Method';
$_['text_edit_method']             = 'Edit Payment Method';
$_['text_method_form_description'] = 'Configure payment method name, description and availability conditions';
$_['text_name_description']        = 'Name & Description';
$_['text_conditions']              = 'Conditions';
$_['text_status_sorting']          = 'Status';
$_['text_general_settings']        = 'Module Status';
$_['text_geo_restriction']         = 'Geographic Restriction';
$_['text_order_total_range']       = 'Order Total Range';
$_['text_shipping_dependency']      = 'Shipping Dependency';
$_['text_all_methods_of_module']    = 'all methods of module';
$_['text_all_zones']               = 'All Zones';
$_['text_unlimited']               = 'Unlimited';
$_['text_enabled']                 = 'Enabled';
$_['text_disabled']                = 'Disabled';
$_['text_unnamed']                 = '(Unnamed)';
$_['text_no_methods']              = 'No payment methods have been created yet.';
$_['text_no_shipping_methods_available'] = 'No active shipping methods found.';
$_['text_reserve_global']            = 'Global';
$_['text_total_methods']           = 'Total Methods';
$_['text_active_methods']          = 'Active Methods';
$_['text_geo_zones']               = 'Geo Zones';
$_['text_confirm_delete']          = 'Are you sure you want to delete this payment method?';

// Tabs
$_['tab_methods']                  = 'Payment Methods';
$_['tab_settings']                 = 'Settings';

// Columns
$_['column_name']                  = 'Name';
$_['column_geo_zone']              = 'Geo Zone';
$_['column_status']                = 'Status';
$_['column_sort_order']            = 'Sort Order';
$_['column_action']                = 'Action';

// Entry
$_['entry_name']                   = 'Method Name';
$_['entry_description']            = 'Description';
$_['entry_geo_zone']               = 'Geo Zone';
$_['entry_min_total']              = 'Min Order Total';
$_['entry_max_total']              = 'Max Order Total';
$_['entry_shipping_methods']        = 'Allowed Shipping Methods';
$_['entry_order_status']           = 'Order Status';
$_['entry_status']                 = 'Status';
$_['entry_method_status']          = 'Status';
$_['entry_sort_order']             = 'Sort Order';
$_['entry_reserve_minutes']        = 'Reserve Duration (minutes)';
$_['entry_is_online']              = 'Online payment';

// Help
$_['help_description']             = 'Shown to customer during checkout as payment method details (optional)';
$_['help_shipping_methods']         = 'Select one or more shipping methods for which this payment method is available. Leave empty to allow all shipping methods.';
$_['help_order_status']            = 'Order status to set after customer confirms checkout';
$_['help_sort_order']              = 'Display order among other payment extensions';
$_['help_reserve_minutes']         = 'How long (in minutes) ordered items stay reserved at checkout for orders placed with this payment method. Leave empty to use the store-wide Reserve Duration setting; 0 disables reservation for this method.';
$_['help_is_online']               = 'Tick when this method takes the money online (card, Apple Pay, gateway). Products marked “Disallow Online Payment” are sold without online methods, so such methods are hidden on their product page.';

// Button
$_['button_add_method']            = 'Add Payment Method';
$_['button_save']                  = 'Save';
$_['button_cancel']                = 'Cancel';
$_['button_edit']                  = 'Edit';
$_['button_delete']                = 'Delete';

// Error
$_['error_permission']             = 'Warning: You do not have permission to modify Universal Payment!';
$_['error_name']                   = 'Method name is required for all languages!';
$_['error_reserve_minutes']        = 'Reserve duration must be 0 or a positive number of minutes!';
$_['error_method_id']              = 'Invalid payment method ID!';
$_['error_ajax']                   = 'An error occurred. Please try again.';
