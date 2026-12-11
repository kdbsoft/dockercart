-- Store-admin toggles for the classic wishlist (`account/wishlist`) and the
-- classic session compare page (`product/compare`): Settings -> Store ->
-- Option, next to `config_review_status`. Both default ON so an existing
-- store keeps the features until the operator switches them off; turning one
-- off only hides the UI and blocks the endpoints — stored wishlists and the
-- guest sessions are never touched, re-enabling brings everything back.
--
-- Seeded for the default store only: OpenCart loads store 0 values first and
-- overlays store-specific rows, so a child store without its own row inherits
-- this default (same as `config_review_status` on a fresh install).
-- Idempotent: `make migrate` re-runs every *.sql file.

INSERT INTO `oc_setting` (`store_id`, `code`, `key`, `value`, `serialized`)
SELECT 0, 'config', 'config_wishlist_status', '1', 0
FROM DUAL
WHERE NOT EXISTS (
	SELECT 1 FROM `oc_setting`
	WHERE `store_id` = 0 AND `code` = 'config' AND `key` = 'config_wishlist_status'
);

INSERT INTO `oc_setting` (`store_id`, `code`, `key`, `value`, `serialized`)
SELECT 0, 'config', 'config_compare_status', '1', 0
FROM DUAL
WHERE NOT EXISTS (
	SELECT 1 FROM `oc_setting`
	WHERE `store_id` = 0 AND `code` = 'config' AND `key` = 'config_compare_status'
);
