<?php
// Site
$_['site_url']           = HTTP_SERVER;
$_['site_ssl']           = HTTPS_SERVER;

// Url
$_['url_autostart']      = false;

// Database
$_['db_autostart']       = true;
$_['db_engine']          = DB_DRIVER; // mpdo, mysqli or pgsql
$_['db_hostname']        = DB_HOSTNAME;
$_['db_username']        = DB_USERNAME;
$_['db_password']        = DB_PASSWORD;
$_['db_database']        = DB_DATABASE;
$_['db_port']            = DB_PORT;

// Session
$_['session_autostart']  = false;
// Same adaptor as the panel and the APIs (SESSION_ENGINE in .env). The stock
// OpenCart value was 'db', which put one row per visitor session into
// oc_session and cost ~4 database round trips per page view (read + GET_LOCK +
// REPLACE + RELEASE_LOCK). Expiry of the file store is handled by the hourly
// `session_gc` scheduler task, never inside the request.
$_['session_engine']     = defined('SESSION_ENGINE') ? SESSION_ENGINE : 'db';
$_['session_name']       = 'OCSESSID';

// Template
$_['template_engine']    = 'twig';
$_['template_directory'] = '';
$_['template_cache']     = true;

// Autoload Libraries
$_['library_autoload']   = array();

// Actions
// startup/error installs the app's error handler and the shutdown logger, so it
// must come before any pre-action that can itself fail: a fatal in a later
// startup controller is then reported in storage/logs/error.log instead of only
// in the web server's log (the admin app has the same order).
$_['action_pre_action']  = array(
	'startup/session',
	'startup/startup',
	'startup/error',
	'startup/theme',
	'startup/event',
	'startup/maintenance',
	'startup/seo_url',
	'startup/multilanguage'
);

// Action Events
$_['action_event'] = array(
	'controller/*/before' => array(
		'event/language/before'
	),
	'controller/*/after' => array(
		'event/language/after'
	),	
	'view/*/before' => array(
		998  => 'event/language',
	),
	// Theme brand colour: injected into <head> for every theme except the
	// bundled free `dockercart` one (see Dockercart\Catalog\BrandColor).
	'view/common/header/after' => array(
		'event/theme_brand/after'
	),
	//'view/*/before' => array(
	//	1000  => 'event/debug/before'
	//),
	//'controller/*/after'  => array(
	//	'event/debug/after'
//	)
);