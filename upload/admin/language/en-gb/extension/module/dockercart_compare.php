<?php
// Heading
$_['heading_title']          = 'Compare with similar products';

// Text
$_['text_extension']         = 'Add-ons';
$_['text_success']           = 'Success: You have modified the comparison block!';
$_['text_edit']              = 'Comparison block settings';
$_['text_edit_subtitle']     = 'The table appears on product pages, sorted so the viewed product is shown at its best. Enable it per category on the category form.';
$_['text_status_card']       = 'Module status';
$_['text_index_card']        = 'Similarity index';
$_['text_service_rows']      = 'Service rows';
$_['help_service_rows']      = 'Price, availability and rating are taken live at render time (multi-currency aware), never from the index.';
$_['text_pairs']             = 'Scored pairs';
$_['text_payloads']          = 'Prepared blocks';
$_['text_products']          = 'Visible products';
$_['text_no_attributes']     = 'Without a prepared block';
$_['text_no_payload_attributes'] = 'attributes: none';
$_['text_no_payload_similar'] = 'no similar products';
$_['text_no_payload_rows']   = 'too few comparable rows';
$_['text_category_off']      = 'In disabled categories';
$_['text_last_run']          = 'Last rebuild';
$_['text_never']             = 'never';
$_['text_task_missing']      = 'task not registered';
$_['text_categories']        = 'Per-category switch';
$_['text_recalc_running']    = 'Rebuilding…';
$_['text_recalc_done']       = 'Done: %d products, %d pairs, %d blocks in %.2fs.';

// Entry
$_['entry_schedule']           = 'Rebuild schedule';
$_['help_schedule']            = 'How often the scheduler re-runs the similarity index. The same list as in System → Scheduler; a task disabled there can be re-enabled from here. "Daily" is the default and is enough for a normal catalogue.';
$_['entry_status']           = 'Status';
$_['entry_columns']          = 'Similar products shown';
$_['entry_rows']             = 'Rows before "show all"';
$_['entry_min_score']        = 'Minimum similarity';
$_['entry_show_price']       = 'Price row';
$_['entry_show_stock']       = 'Availability row';
$_['entry_show_rating']      = 'Rating row';

// Help
$_['help_columns']           = 'How many similar products are put next to the viewed one (2 is the safe default for tablets).';
$_['help_rows']              = 'Advantages come first; the remaining differences stay behind a "show all" toggle.';
$_['help_min_score']         = '0 – 1. Lower values add less similar products (other price class, other purpose), higher values may leave the block empty.';

// Button
// Attribute rules panel
$_['text_attributes_card'] = 'Comparison attributes';
$_['help_attributes_card'] = 'Which characteristics reach the table and which way a win counts. “Auto” is the rule derived from the attribute name — it is shown under the name.';
$_['column_attribute'] = 'Attribute';
$_['column_group'] = 'Group';
$_['column_products'] = 'Products';
$_['entry_filter_name'] = 'Search by name';
$_['entry_compare_direction'] = 'In comparison';
$_['text_all_groups'] = 'All groups';
$_['text_show_unused'] = 'Show unused';
$_['text_hide_unused'] = 'Used only';
$_['text_auto_resolves'] = 'Auto';
$_['text_auto_higher'] = 'bigger is better';
$_['text_auto_lower'] = 'smaller is better';
$_['text_auto_neutral'] = 'no winner';
$_['text_auto_skipped'] = 'Auto: identity attribute, never shown in the table';
$_['text_products_short'] = 'products';
$_['text_direction_auto'] = 'Auto';
$_['text_direction_higher'] = 'Bigger is better';
$_['text_direction_lower'] = 'Smaller is better';
$_['text_direction_neutral'] = 'Neutral';
$_['text_direction_hide'] = 'Do not show';
$_['text_rules_filter_empty'] = 'No attributes match this filter.';
$_['text_bulk_confirm'] = 'Hide the selected attributes (%s)? Their rows disappear from the comparison table.';
$_['text_bulk_confirm_all'] = 'Hide every matching attribute (%s)? Their rows disappear from the comparison table.';
$_['button_apply_selected'] = 'Apply to selected';
$_['button_apply_all'] = 'Apply to all found';

// Unit catalogue panel
$_['text_units_card'] = 'Units of measurement';
$_['help_units_card'] = 'Spellings and factors used to compare values like 256 GB and 1 TB. A fresh install is seeded with presets; add a unit only when the catalogue is missing an abbreviation your attributes actually use.';
$_['text_units_hint'] = 'Unit code is a language-independent id (lowercase). Synonyms are comma-separated and may be written in any language, because they are matched against the attribute text as written. Values from the same family are converted through the factor before comparison; unknown units are never guessed.';
$_['column_unit'] = 'Unit';
$_['column_family'] = 'Family';
$_['column_factor'] = 'Factor';
$_['column_synonyms'] = 'Synonyms';
$_['column_unit_status'] = 'Active';
$_['entry_unit_code'] = 'code';
$_['entry_family_custom'] = 'Custom family code';
$_['help_unit_code'] = 'Technical id of the unit, e.g. gb. It never changes with the admin language — translations go into synonyms.';
$_['help_factor'] = 'How much of the family base unit one of these is. GB = 1024 MB, so bytes uses MB as its base.';
$_['help_synonyms'] = 'Every spelling that appears in your attributes: гб, ГБ, gigabyte. Matching is case-insensitive.';
$_['button_add_unit'] = 'Add unit';
$_['button_remove_unit'] = 'Remove unit';
$_['button_reset_units'] = 'Restore presets';
$_['text_units_reset_confirm'] = 'Discard all unit edits and restore the factory presets? The comparison index will be invalidated.';
$_['text_no_units'] = 'No units stored. Restore the presets to get the factory catalogue.';

$_['text_unit_family_bytes'] = 'Data size';
$_['text_unit_family_mah'] = 'Battery capacity';
$_['text_unit_family_power'] = 'Power';
$_['text_unit_family_mass'] = 'Weight';
$_['text_unit_family_volume'] = 'Volume';
$_['text_unit_family_length'] = 'Length';
$_['text_unit_family_duration'] = 'Time';
$_['text_unit_family_warranty'] = 'Warranty period';
$_['text_unit_family_frequency'] = 'Frequency';
$_['text_unit_family_custom'] = 'Other…';

$_['button_recalc']          = 'Rebuild index now';

// Error
$_['error_permission']       = 'Warning: You do not have permission to modify the comparison block!';
$_['error_recalc']           = 'The index rebuild failed. See System → Maintenance → Error Log.';
