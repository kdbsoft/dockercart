-- Remove the main store's URL rows from oc_setting.
--
-- For store_id = 0, config_url/config_ssl now come from the generated
-- config.php constants (HTTP_SERVER/HTTPS_SERVER in the catalog config,
-- HTTP_CATALOG/HTTPS_CATALOG in admin/API) and are loaded into Config by
-- system/config/default.php. Keeping a second copy in oc_setting let the two
-- drift apart, so the main store must not persist them.
--
-- Additional stores (store_id > 0) keep their per-store URL rows: they have no
-- config.php of their own and the store form still writes oc_store + oc_setting.
--
-- Idempotent: `make migrate` re-runs every *.sql file, and a second DELETE is
-- a no-op.

DELETE FROM `oc_setting`
WHERE `code` = 'config'
	AND `store_id` = 0
	AND `key` IN ('config_url', 'config_ssl');
