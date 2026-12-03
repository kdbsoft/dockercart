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
$_['text_last_full']        = 'Last full rebuild';
$_['text_seconds']          = 's';
$_['text_mode_full']        = 'full';
$_['text_mode_incremental'] = 'incremental';
$_['text_rebuild_progress'] = 'Rebuilding';
$_['text_recalc_queued']    = 'The rebuild is running in the background: you can leave this page, the card above updates when it finishes.';
$_['text_recalc_progress']  = 'Rebuilding: %d / %d products…';
$_['text_recalc_idle']      = 'No rebuild is running.';
$_['text_recalc_partial']     = 'Partial sweep: products up to #%d of %d are done; the rest continues on the next run.';
$_['text_sweep_pending']      = 'Unfinished sweep';
$_['text_last_incomplete']    = 'Not finished — continues on the next run';
$_['text_last_error']         = 'Stopped with an error';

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

// CSV import / export (attribute rules and the unit catalogue)
$_['button_export_csv'] = 'Export CSV';
$_['button_import_csv'] = 'Import CSV';
$_['help_rules_csv'] = 'CSV columns: attribute_id, attribute, group, direction. Only attribute_id and direction are read back; direction is one of auto, higher, lower, neutral, hide. Download the file first — it already contains every attribute with its current rule.';
$_['help_units_csv'] = 'CSV columns: unit_code, family_code, factor, synonyms, status, sort_order. Rows are matched by unit_code: an existing unit is updated, a missing one is created. Synonyms are comma-separated.';
$_['text_import_running'] = 'Importing…';
$_['text_import_rules_done'] = 'Imported %d rows, %d rules changed.';
$_['text_import_units_done'] = 'Imported %d units.';

$_['button_recalc']          = 'Rebuild index now';

// Error
$_['error_permission']       = 'Warning: You do not have permission to modify the comparison block!';
$_['error_recalc']           = 'The index rebuild failed. See System → Maintenance → Error Log.';
$_['error_recalc_start']    = 'Could not start the background rebuild. Check storage/logs/compare-index.log.';

// CSV import errors
$_['error_import_upload']    = 'The file could not be uploaded.';
$_['error_import_size']      = 'The file is larger than %d MB.';
$_['error_import_header']    = 'The first line must be a header with the columns: %s.';
$_['error_import_too_many']  = 'Too many rows: the limit is %d.';
$_['error_import_empty']     = 'The file has no data rows.';
$_['error_import_encoding']  = 'Line %d is not valid UTF-8. Save the file as “CSV UTF-8” and try again.';
$_['error_import_line']      = 'Line %d: %s';
$_['error_import_failed']    = 'The import failed. Nothing was saved.';
$_['error_import_nothing_saved'] = 'Nothing was imported: fix the rows below and upload the file again.';
$_['error_rule_missing_id']  = 'attribute_id is missing or is not a number';
$_['error_rule_missing_direction'] = 'direction is empty';
$_['error_rule_bad_direction'] = 'unknown rule “%s” (auto, higher, lower, neutral, hide)';
$_['error_rule_unknown']     = 'attribute_id %s does not exist';
$_['error_unit_missing_code'] = 'unit code is empty';
$_['error_unit_missing_family'] = 'family code is empty';
$_['error_unit_bad_factor']  = 'factor “%s” is not a number greater than 0';
$_['error_unit_bad_status']  = 'status “%s” is not on/off (1/0)';
$_['error_unit_duplicate']   = 'unit “%s” appears more than once';
