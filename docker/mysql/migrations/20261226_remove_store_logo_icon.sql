-- Remove the per-store logo and icon settings.
--
-- `config_logo` and `config_icon` were stock per-store OpenCart settings that
-- duplicated the DockerCart Theme Settings logos/favicon. Every consumer
-- (storefront header/footer/checkout, admin favicon, landing/layout builders,
-- outgoing mail, review alerts) now reads the theme settings through
-- `Dockercart\Theme\Branding`, and the fields are gone from both store forms.
-- No backfill is done: an install that relied on a custom store logo uploads
-- it once in Theme Settings.
--
-- Idempotent: `make migrate` re-runs every *.sql file, and a second DELETE is
-- a no-op. Store overrides (store_id > 0) are removed too.

DELETE FROM `oc_setting`
WHERE `code` = 'config'
	AND `key` IN ('config_logo', 'config_icon');
