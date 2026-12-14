-- Theme-scoped layouts: a paid theme can ship its own page composition.
--
-- Until now `oc_layout` belonged to the store as a whole and
-- `oc_layout_route(layout_id, store_id, route)` allowed exactly one layout per
-- route: switching the store theme kept the previous theme's module stack, so a
-- theme could never look like its demo. The columns below let a layout belong to
-- a theme directory (`catalog/view/theme/<directory>/`); the storefront prefers
-- the active theme's layout and falls back to the shared one (`theme = ''`),
-- which keeps every existing store byte-for-byte on its current composition.
--
--   * `theme`      — theme directory the layout belongs to, '' = shared
--   * `scheme_key` — the key inside that theme's `scheme.json` ("home", "category");
--                    together with `theme` it is the layout's identity, so applying
--                    the same scheme twice (or for a second store) updates the
--                    existing row instead of creating a duplicate.
--
-- `oc_module` gets the same pair for instances a page scheme created: the module
-- form rewrites `setting` wholesale, so a marker inside the JSON would be lost on
-- the first manual save; dedicated columns survive it.
--
-- `oc_theme_scheme` records what was applied per (store, theme, scheme): the
-- document version (for "an update is available") and the snapshot the importer
-- diffs against, so a re-apply keeps the operator's own edits (3-way merge).
--
-- Idempotent: `make migrate` re-runs every *.sql file.

ALTER TABLE `oc_layout`
	ADD COLUMN IF NOT EXISTS `theme` varchar(64) NOT NULL DEFAULT '' AFTER `name`,
	ADD COLUMN IF NOT EXISTS `scheme_key` varchar(64) NOT NULL DEFAULT '' AFTER `theme`,
	ADD INDEX IF NOT EXISTS `idx_theme_scheme` (`theme`, `scheme_key`);

ALTER TABLE `oc_module`
	ADD COLUMN IF NOT EXISTS `scheme_theme` varchar(64) NOT NULL DEFAULT '' AFTER `setting`,
	ADD COLUMN IF NOT EXISTS `scheme_key` varchar(64) NOT NULL DEFAULT '' AFTER `scheme_theme`,
	ADD INDEX IF NOT EXISTS `idx_scheme` (`scheme_theme`, `scheme_key`);

CREATE TABLE IF NOT EXISTS `oc_theme_scheme` (
	`store_id` int(11) NOT NULL,
	`theme` varchar(64) NOT NULL,
	`scheme_key` varchar(64) NOT NULL DEFAULT 'default',
	`version` varchar(16) NOT NULL DEFAULT '',
	`applied_at` datetime NOT NULL,
	`snapshot` mediumtext NOT NULL,
	PRIMARY KEY (`store_id`, `theme`, `scheme_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
