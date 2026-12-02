-- Product page: "compare with similar products" block.
--
-- Three pieces:
--
--   1. `oc_category.compare_block` — tri-state switch with inheritance
--      ('inherit' | 'on' | 'off'). A product inherits from its main category;
--      the nearest explicit on/off wins while walking `oc_category_path`
--      upwards, so one root can silence a whole subtree.
--   2. `oc_dockercart_product_similarity` — precomputed similarity pairs
--      (spec overlap, price corridor, brand, category overlap, co-view and
--      co-purchase), written by bin/dockercart_similar_index.php.
--   3. `oc_dockercart_product_compare` — prebuilt, per-language comparison
--      payload (rows, best-cell flags, ordering). The storefront reads it with
--      one indexed SELECT instead of parsing attributes on every hit.
--
-- The scheduler task, the module row and the default settings are seeded here
-- as well: `oc_extension` marks the module as installed, so the admin
-- `install()` action (which would register the task) never runs on upgrade.
--
-- Idempotent: `make migrate` re-runs every *.sql file.

ALTER TABLE `oc_category`
	ADD COLUMN IF NOT EXISTS `compare_block` VARCHAR(10) NOT NULL DEFAULT 'inherit' AFTER `review_criteria_group_id`;

CREATE TABLE IF NOT EXISTS `oc_dockercart_product_similarity` (
	`product_id` INT(11) NOT NULL,
	`similar_id` INT(11) NOT NULL,
	`score` DECIMAL(6,4) NOT NULL DEFAULT 0.0000,
	`spec_score` DECIMAL(6,4) NOT NULL DEFAULT 0.0000,
	`price_score` DECIMAL(6,4) NOT NULL DEFAULT 0.0000,
	`brand_score` DECIMAL(6,4) NOT NULL DEFAULT 0.0000,
	`co_view` INT(11) NOT NULL DEFAULT 0,
	`co_purchase` INT(11) NOT NULL DEFAULT 0,
	`reason` VARCHAR(24) NOT NULL DEFAULT '',
	`date_modified` DATETIME NOT NULL,
	PRIMARY KEY (`product_id`, `similar_id`),
	KEY `idx_product_score` (`product_id`, `score`),
	KEY `idx_modified` (`date_modified`),
	CONSTRAINT `fk_dc_similarity_product` FOREIGN KEY (`product_id`) REFERENCES `oc_product` (`product_id`) ON DELETE CASCADE,
	CONSTRAINT `fk_dc_similarity_similar` FOREIGN KEY (`similar_id`) REFERENCES `oc_product` (`product_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `oc_dockercart_product_compare` (
	`product_id` INT(11) NOT NULL,
	`language_id` INT(11) NOT NULL,
	`payload` MEDIUMTEXT NOT NULL,
	`rows_total` SMALLINT(4) NOT NULL DEFAULT 0,
	`source` VARCHAR(16) NOT NULL DEFAULT 'index',
	`date_modified` DATETIME NOT NULL,
	PRIMARY KEY (`product_id`, `language_id`),
	KEY `idx_modified` (`date_modified`),
	CONSTRAINT `fk_dc_compare_product` FOREIGN KEY (`product_id`) REFERENCES `oc_product` (`product_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `oc_extension` (`type`, `code`) VALUES ('module', 'dockercart_compare');

-- Self-healing: `oc_setting` has no unique key on (store_id, `key`) and a
-- bootstrap/CLI context that re-runs the module install() before loading the
-- settings can insert a duplicate. The last row then wins, which is how an
-- enabled module can be silently shadowed by a "0". Keep the oldest row.
DELETE dup FROM `oc_setting` dup
JOIN `oc_setting` keep
  ON keep.`key` = dup.`key`
 AND keep.store_id = dup.store_id
 AND keep.setting_id < dup.setting_id
WHERE dup.`key` LIKE 'module_dockercart_compare%'
   OR dup.`key` IN ('dockercart_compare_index_stamp', 'dockercart_compare_last_run');

INSERT INTO `oc_setting` (`store_id`, `code`, `key`, `value`, `serialized`)
SELECT 0, 'module_dockercart_compare', 'module_dockercart_compare_status', '0', 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_setting` WHERE `key` = 'module_dockercart_compare_status');

INSERT INTO `oc_setting` (`store_id`, `code`, `key`, `value`, `serialized`)
SELECT 0, 'module_dockercart_compare', 'module_dockercart_compare_columns', '2', 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_setting` WHERE `key` = 'module_dockercart_compare_columns');

INSERT INTO `oc_setting` (`store_id`, `code`, `key`, `value`, `serialized`)
SELECT 0, 'module_dockercart_compare', 'module_dockercart_compare_rows', '8', 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_setting` WHERE `key` = 'module_dockercart_compare_rows');

INSERT INTO `oc_setting` (`store_id`, `code`, `key`, `value`, `serialized`)
SELECT 0, 'module_dockercart_compare', 'module_dockercart_compare_min_score', '0.35', 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_setting` WHERE `key` = 'module_dockercart_compare_min_score');

INSERT INTO `oc_setting` (`store_id`, `code`, `key`, `value`, `serialized`)
SELECT 0, 'module_dockercart_compare', 'module_dockercart_compare_show_price', '1', 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_setting` WHERE `key` = 'module_dockercart_compare_show_price');

INSERT INTO `oc_setting` (`store_id`, `code`, `key`, `value`, `serialized`)
SELECT 0, 'module_dockercart_compare', 'module_dockercart_compare_show_stock', '1', 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_setting` WHERE `key` = 'module_dockercart_compare_show_stock');

INSERT INTO `oc_setting` (`store_id`, `code`, `key`, `value`, `serialized`)
SELECT 0, 'module_dockercart_compare', 'module_dockercart_compare_show_rating', '1', 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_setting` WHERE `key` = 'module_dockercart_compare_show_rating');

-- Index version stamp. Deliberately lives under its own `code`: the module form
-- saves with editSetting('module_dockercart_compare', ...), which deletes every
-- row with that code first and would wipe the stamp on each save.
INSERT INTO `oc_setting` (`store_id`, `code`, `key`, `value`, `serialized`)
SELECT 0, 'dockercart_compare', 'dockercart_compare_index_stamp', '0', 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_setting` WHERE `key` = 'dockercart_compare_index_stamp');

-- Nightly similarity index + payload rebuild (visible in the scheduler UI).
-- `daily` is the scheduler preset (not a raw cron string): the module form and
-- System → Scheduler both list the same presets, so nobody has to read cron.
INSERT INTO `oc_dockercart_scheduler_task`
	(`task_type`, `task_name`, `source_id`, `worker_command`, `cron_enabled`, `cron_schedule`, `status`, `is_system`, `date_added`, `date_modified`)
VALUES
	('dockercart_similar_index', 'Similar products index', 0, 'php /var/www/html/bin/dockercart_similar_index.php', 1, 'daily', 1, 0, NOW(), NOW())
ON DUPLICATE KEY UPDATE
	`worker_command` = VALUES(`worker_command`),
	`cron_schedule` = VALUES(`cron_schedule`),
	`date_modified` = NOW();
