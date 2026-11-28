<?php
// Heading
$_['heading_title']        = 'Currencies';

// Text
$_['text_success']         = 'Success: You have modified currencies!';
$_['text_list']            = 'Currency List';
$_['text_add']             = 'Add Currency';
$_['text_edit']            = 'Edit Currency';
$_['text_iso']             = 'You can find a full list of ISO currency codes and settings <a href="https://en.wikipedia.org/wiki/ISO_4217" target="_blank" class="alert-link">here</a>.';

// Sidebar
$_['text_status_card']     = 'Status';

// Subtitle

$_['text_list_subtitle'] = 'Manage store currencies and rates';

$_['text_add_currency_subtitle'] = 'Add a new store currency';

$_['text_edit_currency_subtitle'] = 'Edit currency rate and settings';



// Column
$_['column_title']         = 'Currency Title';
$_['column_code']          = 'Code';
$_['column_value']         = 'Rate';
$_['column_date_modified'] = 'Last Updated';
$_['column_action']        = 'Action';

// Entry
$_['entry_title']          = 'Currency Title';
$_['entry_code']           = 'Code';
$_['entry_value']          = 'Rate';
$_['entry_symbol_left']    = 'Symbol Left';
$_['entry_symbol_right']   = 'Symbol Right';
$_['entry_decimal_place']  = 'Decimal Places';
$_['entry_status']         = 'Status';

// Help
$_['help_code']            = 'Do not change if this is your default currency.';
$_['help_value']           = 'Exchange rate: how many units of the default currency equal 1 unit of this currency. Set to 1.00000 for the default currency.';
$_['help_value_hint']      = 'With Auto Update Currency enabled, setting the rate to 1 makes this currency the default and recalculates all exchange rates on save.';

// Error
$_['error_permission']     = 'Warning: You do not have permission to modify currencies!';
$_['error_title']          = 'Currency Title must be between 3 and 32 characters!';
$_['error_code']           = 'Currency Code must contain 3 characters!';
$_['error_default']        = 'Warning: This currency cannot be deleted as it is currently assigned as the default store currency!';
$_['error_store']          = 'Warning: This currency cannot be deleted as it is currently assigned to %s stores!';
$_['error_order']          = 'Warning: This currency cannot be deleted as it is currently assigned to %s orders!';
$_['error_currency_engine'] = 'Warning: No active Currency Rate Engine found!';
$_['error_currency_refresh'] = 'Warning: Exchange rates could not be updated. Check the currency rate engine and try again.';