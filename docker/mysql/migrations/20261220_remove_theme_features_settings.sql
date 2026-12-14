-- Remove the *Features* tab of the theme settings
-- (`extension/module/dockercart_theme`, Extensions -> Modules -> Theme Settings).
--
-- The tab held three multilingual JSON arrays (icon + title + text + sort_order)
-- that the storefront rendered as "feature cards" on the product page, the
-- category page and in quick view. The tab, the admin normalisation, the three
-- storefront blocks and the icon picker are gone, so the rows would only be dead
-- weight: `editSetting('dockercart_theme', ...)` replaces every row of that code
-- anyway, and nothing reads them any more.
--
-- Idempotent: `make migrate` re-runs every *.sql file, and a second DELETE is a
-- no-op. Store overrides (store_id > 0) are removed too — they inherited the
-- same keys.

DELETE FROM `oc_setting`
WHERE `code` = 'dockercart_theme'
	AND `key` IN (
		'dockercart_theme_product_features',
		'dockercart_theme_category_features',
		'dockercart_theme_quickview_features'
	);
