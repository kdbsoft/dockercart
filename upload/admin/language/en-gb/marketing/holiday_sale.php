<?php
// Heading
$_['heading_title'] = 'Holiday Sales';

// Text
$_['text_success']        = 'Success: You have modified holiday sales!';
$_['text_reapplied']      = 'Campaign recalculated: %d products, %d prices applied.';
$_['text_list']           = 'Holiday Sale List';
$_['text_add']            = 'Add Holiday Sale';
$_['text_edit']           = 'Edit Holiday Sale';
$_['text_list_subtitle']  = 'Seasonal campaigns: discounts and badges (Black Friday, Cyber Monday, Valentine\'s Day)';
$_['text_add_subtitle']   = 'Create a new holiday sale campaign';
$_['text_edit_subtitle']  = 'Edit campaign rules, period and badge';
$_['text_card']           = 'Campaign';
$_['tab_language']        = 'Language';
$_['text_rules_card']     = 'Products';
$_['text_badge_card']     = 'Storefront Badge';
$_['text_parameters_card'] = 'Parameters';
$_['text_preview']        = 'Preview';
$_['text_preview_run']    = 'Calculate';
$_['text_badge_preview']  = 'Sale';
$_['text_percent']        = 'Percentage';
$_['text_amount']         = 'Fixed amount';
$_['text_copy']           = 'Copy campaign';
$_['text_reapply']        = 'Recalculate prices';
$_['text_storefront']     = 'View on the storefront';
$_['text_variant_all']    = 'Whole product (all variants)';
$_['text_select_categories'] = 'Select Categories';

// Columns
$_['column_name']       = 'Name';
$_['column_discount']   = 'Discount';
$_['column_date_start'] = 'Date Start';
$_['column_date_end']   = 'Date End';
$_['column_period']     = 'Period';
$_['column_state']      = 'State';
$_['column_products']   = 'Products';
$_['column_status']     = 'Status';
$_['column_action']     = 'Action';

// States
$_['state_disabled']  = 'Disabled';
$_['state_scheduled'] = 'Scheduled';
$_['state_active']    = 'Active';
$_['state_ended']     = 'Ended';

// Entries
$_['entry_name']             = 'Campaign name (badge text)';
$_['entry_description']      = 'Description (sale page)';
$_['entry_date_start']       = 'Start';
$_['entry_date_end']         = 'End';
$_['entry_discount_type']    = 'Discount type';
$_['entry_discount_value']   = 'Discount value';
$_['entry_priority']         = 'Special priority';
$_['entry_status']           = 'Status';
$_['entry_sort_order']       = 'Sort order';
$_['entry_badge_style']      = 'Badge colour';
$_['entry_badge_icon']       = 'Badge icon';
$_['entry_category']         = 'Categories (incl. subcategories)';
$_['entry_manufacturer']     = 'Manufacturers';
$_['entry_include_product']  = 'Include products';
$_['entry_exclude_product']  = 'Exclude products';
$_['entry_variant']          = 'Variant';

// Preview counters
$_['text_preview_products']      = 'Products in scope';
$_['text_preview_applied']       = 'Prices to apply';
$_['text_preview_skipped_cheaper'] = 'Skipped: a cheaper manual special exists';
$_['text_preview_skipped_no_price'] = 'Skipped: no price (price on request)';
$_['text_preview_excluded']      = 'Excluded manually';

// Help
$_['help_period']        = 'The discount and badge are active only inside this period. Set the end to 23:59 to include the whole last day.';
$_['help_discount']      = 'Percentage: taken off the stored product/variant price. Fixed amount: subtracted in the product currency. A campaign never stacks on a cheaper manual special.';
$_['help_category']      = 'Every product in these categories (subcategories included) joins the campaign.';
$_['help_manufacturer']  = 'Every product of these manufacturers joins the campaign.';
$_['help_include']       = 'Manually add products (or a single variant). Manual excludes below always win over categories, manufacturers and includes.';
$_['help_exclude']       = 'Products excluded here never join the campaign, even if a category/manufacturer rule matches.';
$_['help_badge']         = 'Shown on product cards and the product page while the campaign is active and its discount is applied.';
$_['help_preview']       = 'Counts are calculated from the current form values, without saving.';
$_['help_price_recalc']  = 'Changing a product base price afterwards does not recalculate the campaign discount automatically — use "Recalculate prices" in the campaign list.';

// Errors
$_['error_permission'] = 'Warning: You do not have permission to modify holiday sales!';
$_['error_name']       = 'Campaign name must be between 1 and 128 characters!';
$_['error_date_start'] = 'Warning: the start date is invalid!';
$_['error_date_end']   = 'Warning: the end date is invalid or not after the start date!';
$_['error_discount']   = 'Warning: discount must be a percentage between 1 and 99, or a positive fixed amount!';
$_['error_preview']    = 'Warning: preview is unavailable!';
$_['error_apply']      = 'Warning: the campaign was saved, but its prices could not be recalculated. Use "Recalculate prices" in the list.';

$_['text_empty_title']       = 'No holiday sales yet';
$_['text_empty_description'] = 'Create a seasonal campaign — Black Friday, Cyber Monday or Valentine\'s Day — and its products get a discount and a badge automatically.';
$_['help_name'] = 'Shown as the badge text on product cards and as the sale page title. Fill it in every language — an empty translation falls back to the default language.';
$_['help_description'] = 'Optional text shown under the title on the sale page.';
$_['help_discount_value'] = 'Percent: 1–99 off the stored price. Fixed amount: subtracted in the product currency.';
$_['help_status'] = 'A disabled campaign prices nothing and shows no badge; its generated prices are removed immediately.';
$_['help_priority'] = 'Priority of the generated special price (lower wins). Campaigns share the default priority of manual specials.';
$_['help_sort_order'] = 'Only orders campaigns in lists.';
$_['help_badge_icon'] = 'Optional. Leave empty for a text-only badge.';
$_['text_badge_icon_none'] = '(no icon)';
$_['text_badge_style_black'] = 'Black';
$_['text_badge_style_red'] = 'Red';
$_['text_badge_style_pink'] = 'Pink';
$_['text_badge_style_violet'] = 'Violet';
$_['text_badge_style_emerald'] = 'Emerald';
$_['text_badge_style_amber'] = 'Amber';
$_['entry_preset'] = 'Occasion preset';
$_['text_preset_apply'] = 'Apply preset';
$_['text_preset_confirm'] = 'Replace the filled campaign fields with this preset?';
$_['help_preset'] = 'Fills the name (all languages), the next period and the badge style/icon. Everything stays editable — a preset is a starting point, not a rule.';
$_['entry_import_csv'] = 'Import products from CSV';
$_['text_import_csv'] = 'Import';
$_['text_template_csv'] = 'Download CSV template';
$_['text_export_csv'] = 'Export current list as CSV';
$_['text_import_done'] = 'Imported %d rows into the lists below. Review them, then save the campaign.';
$_['text_import_replace_confirm'] = 'Replace the current include/exclude lists with the imported rows?';
$_['help_import_csv'] = 'Columns: sku (product article, required), name, variant_sku (article of one variant; empty = whole product), variant_label, mode (include/exclude). The name columns are context only. Every row is validated before anything is applied — the file is rejected as a whole when a line is wrong.';
$_['error_import_upload'] = 'Warning: the CSV file could not be uploaded!';
$_['error_import_size'] = 'Warning: the CSV file is larger than %d MB!';
$_['error_import_header'] = 'Warning: the CSV header must carry a sku or variant_sku column (template columns: sku, name, variant_sku, variant_label, mode)!';
$_['error_import_empty'] = 'Warning: the CSV file has no data rows!';
$_['error_import_encoding'] = 'Warning: line %d is not valid UTF-8 — save the file as UTF-8 CSV!';
$_['error_import_too_many'] = 'Warning: the CSV file has more than %d rows!';
$_['error_import_line'] = 'Line %d: %s';
$_['error_import_nothing_applied'] = 'Nothing was imported — fix the marked lines and retry.';
$_['error_csv_bad_mode'] = 'mode "%s" is not include/exclude';
$_['error_csv_variant_not_found'] = 'no variant with sku "%s" belongs to this product';
$_['error_csv_sku_not_found'] = 'no product with sku "%s"';
$_['error_csv_sku_ambiguous'] = 'sku "%s" matches several products, so the row is ambiguous';
$_['error_csv_conflicting_mode'] = 'product %s is both included and excluded';
$_['error_csv_missing_sku'] = 'neither sku nor variant_sku is filled';
$_['error_csv_variant_sku_not_found'] = 'no variant with sku "%s"';
$_['error_csv_variant_sku_ambiguous'] = 'variant sku "%s" matches several variants — add the product sku as well';
