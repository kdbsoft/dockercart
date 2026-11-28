<?php
// Heading
$_['heading_title'] = 'System Update';

// Text
$_['text_current_version']   = 'Current version';
$_['text_remote_version']    = 'Available version';
$_['text_up_to_date']        = 'Up to date';
$_['text_update_available']   = 'Update available';
$_['text_checking']          = 'Checking…';
$_['text_running']           = 'Update in progress…';
$_['text_progress']          = 'Progress';
$_['text_changelog']          = 'Changelog';
$_['text_no_changelog']       = 'Changelog is not available for this source.';
$_['text_system_update']       = 'System Update';
$_['text_maintenance_on']    = 'Maintenance mode is enabled during the update. The storefront is temporarily unavailable to visitors.';
$_['text_source']           = 'Update source';
$_['text_source_hint']      = 'The repository is fixed in this release. The branch follows the host git checkout recorded at start (main is used when no checkout is available).';
$_['text_trust_warning']     = 'The updater downloads and executes code from the official DockerCart repository. Only run updates from a trusted source.';
$_['text_limitations']       = 'The GUI updater synchronizes application files (upload/), applies SQL migrations and refreshes OCMOD modifications. Infrastructure changes (Dockerfile, docker-compose, entrypoint, composer.lock) are NOT applied by the GUI — use `make update` on the host for those.';
$_['text_stale']             = 'A previous update run was interrupted. Maintenance mode may still be enabled. Use the button below to restore maintenance mode and clear the update state, then try again.';
$_['text_request_failed']    = 'Request failed';
$_['text_update_failed']     = 'Update failed';
$_['text_update_complete']   = 'Update complete — now running version %s.';
$_['text_reconnecting']      = 'Connection to the server was lost — reconnecting…';
$_['text_reload_hint']       = 'Could not reach the server. Reload the page to see the current status.';
$_['text_warnings']          = 'Warnings';
$_['text_host_git']          = 'Host git checkout';
$_['text_source_match']      = 'The update source matches the host git checkout.';
$_['text_source_mismatch']   = 'Warning: the update source or branch differs from the host git checkout. GUI updates and `make update` would deploy different code — align them.';
$_['text_last_deploy']       = 'Last deployment';

// Button
$_['button_check']           = 'Check for updates';
$_['button_update']          = 'Update now';
$_['button_reset']           = 'Reset update state';

// Error
$_['error_permission']       = 'Warning: You do not have permission to use system updates!';
$_['error_method']           = 'Invalid request method.';
$_['error_fetch']            = 'Could not fetch the remote version. Check network access to the update source and try again.';
$_['error_running']          = 'An update is already running. Please wait for it to finish.';
