-- Store-admin toggle for the brands list page (`product/manufacturer`,
-- the A-Z index): Settings -> Store -> Option, next to the wishlist/compare
-- toggles. Defaults ON so an existing store keeps the page until the operator
-- switches it off (single-brand shops); turning it off only redirects the
-- list route to the home page and hides the footer/breadcrumb links — the
-- single-brand page (`product/manufacturer/info`), brand data and Advanced
-- Description sections are never touched, re-enabling brings everything back.
--
-- Seeded for the default store only: OpenCart loads store 0 values first and
-- overlays store-specific rows, so a child store without its own row inherits
-- this default (same as `config_wishlist_status`).
-- Idempotent: `make migrate` re-runs every *.sql file.

INSERT INTO `oc_setting` (`store_id`, `code`, `key`, `value`, `serialized`)
SELECT 0, 'config', 'config_manufacturer_status', '1', 0
FROM DUAL
WHERE NOT EXISTS (
	SELECT 1 FROM `oc_setting`
	WHERE `store_id` = 0 AND `code` = 'config' AND `key` = 'config_manufacturer_status'
);
