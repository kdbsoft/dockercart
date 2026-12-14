<?php
// Heading
$_['heading_title']          = 'Theme Page Schemes';
$_['text_theme_schemes']     = 'Theme page schemes';

// Text
$_['text_report']            = 'Report of the last run:';
$_['text_scheme_invalid']    = 'The scheme file is invalid:';
$_['text_layouts']           = 'Layouts';
$_['text_instances']         = 'Modules';
$_['text_banners']           = 'Banners';
$_['text_warnings']          = 'Warnings:';
$_['text_skipped']           = 'Skipped modules:';
$_['text_none']              = 'Nothing';
$_['text_not_applied']       = 'Not applied';
$_['text_up_to_date']        = 'Applied';
$_['text_update_available']  = 'An update is available';
$_['text_unresolved']        = 'No banner bound';
$_['text_no_scheme']         = 'No installed theme ships a page scheme.';
$_['text_banner_none']       = '— choose a banner —';
$_['text_confirm_revert']    = 'Remove this theme\'s page composition for the selected store? Your own layouts are not touched.';
$_['text_success_apply']     = 'The page scheme has been applied:';
$_['text_success_revert']    = 'The page scheme has been reverted for this store.';
$_['text_success_banner']    = 'An empty banner has been created — add images in Design → Banners.';

$_['text_action_create']     = 'created';
$_['text_action_update']     = 'updated';
$_['text_action_adopt']      = 'bound';
$_['text_action_unchanged']  = 'unchanged';
$_['text_action_keep']       = 'kept (your changes)';
$_['text_action_delete']     = 'deleted';
$_['text_action_unbind']     = 'unbound';

$_['text_reason_module_not_installed'] = 'module is not installed';
$_['text_reason_missing_banner']       = 'no banner is bound to the scheme key';
$_['text_reason_local_changes']        = 'changed locally';
$_['text_reason_still_placed']         = 'still placed by a layout';

// Column
$_['column_theme']           = 'Theme';
$_['column_scheme']          = 'Scheme';
$_['column_state']           = 'State';
$_['column_banners']         = 'Banners';
$_['column_key']             = 'Key';
$_['column_name']            = 'Name';
$_['column_module']          = 'Module';
$_['column_banner']          = 'Banner';
$_['column_action']          = 'Action';

// Entry
$_['entry_store']            = 'Store';

// Help
$_['help_banners']           = 'Banners belong to the store, not to the theme. Bind each key the scheme declares to one of your banners; an unbound key skips its module (nothing breaks, the page renders without that block).';
$_['help_required']          = 'The theme marks this banner as required for its demo look.';
$_['help_all_stores']        = 'Apply to every store';
$_['help_reset']             = 'Overwrite my local changes in this theme\'s layouts';
$_['help_fallback'] = 'The theme\'s settings page manages its page scheme (build, download, upload, preview, apply, revert). This page remains the detailed diff and fallback for themes without a settings panel.';

// Button
$_['button_manage'] = 'Manage';
$_['text_install_theme'] = 'Install and activate the theme to manage its scheme';
$_['button_preview']         = 'Preview';
$_['button_revert']          = 'Revert';
$_['button_layouts']         = 'Layouts';
$_['button_apply']           = 'Apply the scheme';
$_['button_create_banner']   = 'Create an empty banner';
$_['button_back']            = 'Back';
$_['button_cancel']          = 'Cancel';
$_['button_filter']          = 'Filter';

// Error
$_['error_permission']       = 'Warning: You do not have permission to manage theme page schemes!';
$_['error_theme']            = 'Warning: Unknown theme!';
$_['error_scheme']           = 'Warning: This theme has no valid scheme file!';
$_['error_store_apply']      = 'Store %s: %s';
