-- No shared layouts: a layout (and a module instance) always belongs to a
-- theme.
--
-- `oc_layout.theme = ''` used to mean "shared by every theme": the storefront
-- fell back to those rows under any active theme, admin selectors merged them
-- in by name, and the Add-layout dialog offered a "Shared (all themes)"
-- option. The concept is gone — the platform default theme (`dockercart`)
-- owns what the shared set used to cover, and the data migration of the same
-- name re-homes every `theme = ''` layout and stamps/cleans the untagged
-- `oc_module.scheme_theme = ''` instances.
--
-- These defaults make the schema stop offering '' as a theme: a row inserted
-- without an explicit owner joins the default theme's composition.
--
-- Idempotent: `make migrate` re-runs every *.sql file.

ALTER TABLE `oc_layout`
	ALTER COLUMN `theme` SET DEFAULT 'dockercart';

ALTER TABLE `oc_module`
	ALTER COLUMN `scheme_theme` SET DEFAULT 'dockercart';
