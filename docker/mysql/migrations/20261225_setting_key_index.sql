-- Lookups by setting `key` (the early config_timezone bootstrap in
-- system/framework.php and module/licensing readers) had no index: `oc_setting`
-- only had PRIMARY(setting_id), so every lookup scanned the whole table.
--
-- Idempotent: `make migrate` re-runs every *.sql file.
ALTER TABLE `oc_setting`
  ADD INDEX IF NOT EXISTS `idx_setting_key` (`key`);
