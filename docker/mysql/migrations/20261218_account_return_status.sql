-- Store-admin toggle for the customer returns page (`account/return`):
-- Settings -> Store -> Option -> Returns section, next to `config_return_id`
-- and `config_return_status_id`. Defaults ON so an existing store keeps the
-- page until the operator switches it off; turning it off hides every
-- customer link to the page, blocks the catalog actions (list, details,
-- form, success) and the customer store-API returns endpoints, and stops
-- the return badges on the order pages — stored returns are never touched,
-- the panel keeps processing them, and re-enabling brings everything back.
--
-- Seeded for the default store only: OpenCart loads store 0 values first and
-- overlays store-specific rows, so a child store without its own row inherits
-- this default (same as `config_wishlist_status` on a fresh install).
-- Idempotent: `make migrate` re-runs every *.sql file.

INSERT INTO `oc_setting` (`store_id`, `code`, `key`, `value`, `serialized`)
SELECT 0, 'config', 'config_account_return_status', '1', 0
FROM DUAL
WHERE NOT EXISTS (
	SELECT 1 FROM `oc_setting`
	WHERE `store_id` = 0 AND `code` = 'config' AND `key` = 'config_account_return_status'
);
