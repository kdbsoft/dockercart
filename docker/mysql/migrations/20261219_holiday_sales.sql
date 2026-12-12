-- Holiday sales: named marketing campaigns (Black Friday, Cyber Monday,
-- Valentine's Day, ...) that materialise a percentage/fixed discount into
-- the EXISTING special-price tables, plus a storefront badge.
--
--   1. `oc_dockercart_holiday_sale` — one row per campaign: period, discount
--      type/value, enabled switch, badge preset (style key + Lucide icon).
--   2. `..._description` — per-language name (badge text + sale page title)
--      and optional description, mirroring `oc_coupon_description`.
--   3. `..._category` / `..._manufacturer` / `..._product` — selection rules:
--      categories (with descendants), manufacturers, manual includes and
--      excludes per product/variant.
--   4. `campaign_id` (NULL = manual) on both special tables, so a campaign
--      can be re-applied/removed without touching hand-written specials.
--      Campaign rows always carry `auto_renew = 0`: the promo-renew worker
--      must never resurrect them. No FK to the campaign: the PHP layer
--      deletes a campaign's generated rows explicitly (a failed delete
--      leaves inert, date-gated rows behind rather than a broken order).
--
-- Idempotent: `CREATE TABLE IF NOT EXISTS` / `ADD COLUMN IF NOT EXISTS`;
-- the index adds go through an information_schema check.

CREATE TABLE IF NOT EXISTS `oc_dockercart_holiday_sale` (
	`holiday_sale_id` INT(11) NOT NULL AUTO_INCREMENT,
	`date_start` DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
	`date_end` DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
	`discount_type` ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
	`discount_value` DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
	`priority` INT(11) NOT NULL DEFAULT 1,
	`status` TINYINT(1) NOT NULL DEFAULT 1,
	`badge_style` VARCHAR(64) NOT NULL DEFAULT 'black',
	`badge_icon` VARCHAR(64) NOT NULL DEFAULT 'tag',
	`sort_order` INT(11) NOT NULL DEFAULT 0,
	`date_added` DATETIME NOT NULL,
	`date_modified` DATETIME NOT NULL,
	PRIMARY KEY (`holiday_sale_id`),
	KEY `idx_period` (`status`, `date_start`, `date_end`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `oc_dockercart_holiday_sale_description` (
	`holiday_sale_id` INT(11) NOT NULL,
	`language_id` INT(11) NOT NULL,
	`name` VARCHAR(255) NOT NULL DEFAULT '',
	`description` TEXT,
	PRIMARY KEY (`holiday_sale_id`, `language_id`),
	KEY `idx_language` (`language_id`),
	CONSTRAINT `fk_dholiday_desc_sale` FOREIGN KEY (`holiday_sale_id`) REFERENCES `oc_dockercart_holiday_sale` (`holiday_sale_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `oc_dockercart_holiday_sale_category` (
	`holiday_sale_id` INT(11) NOT NULL,
	`category_id` INT(11) NOT NULL,
	PRIMARY KEY (`holiday_sale_id`, `category_id`),
	KEY `idx_category` (`category_id`),
	CONSTRAINT `fk_dholiday_cat_sale` FOREIGN KEY (`holiday_sale_id`) REFERENCES `oc_dockercart_holiday_sale` (`holiday_sale_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `oc_dockercart_holiday_sale_manufacturer` (
	`holiday_sale_id` INT(11) NOT NULL,
	`manufacturer_id` INT(11) NOT NULL,
	PRIMARY KEY (`holiday_sale_id`, `manufacturer_id`),
	KEY `idx_manufacturer` (`manufacturer_id`),
	CONSTRAINT `fk_dholiday_mfr_sale` FOREIGN KEY (`holiday_sale_id`) REFERENCES `oc_dockercart_holiday_sale` (`holiday_sale_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `oc_dockercart_holiday_sale_product` (
	`holiday_sale_id` INT(11) NOT NULL,
	`product_id` INT(11) NOT NULL,
	`variant_id` INT(11) NOT NULL DEFAULT 0,
	`mode` TINYINT(1) NOT NULL DEFAULT 1,
	PRIMARY KEY (`holiday_sale_id`, `product_id`, `variant_id`, `mode`),
	KEY `idx_product` (`product_id`),
	CONSTRAINT `fk_dholiday_prod_sale` FOREIGN KEY (`holiday_sale_id`) REFERENCES `oc_dockercart_holiday_sale` (`holiday_sale_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `oc_product_special`
	ADD COLUMN IF NOT EXISTS `campaign_id` INT(11) NULL DEFAULT NULL AFTER `auto_renew`;

ALTER TABLE `oc_dockercart_product_variant_special`
	ADD COLUMN IF NOT EXISTS `campaign_id` INT(11) NULL DEFAULT NULL AFTER `auto_renew`;

SET @exists = (SELECT COUNT(*) FROM information_schema.STATISTICS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'oc_product_special' AND INDEX_NAME = 'idx_campaign');
SET @sql = IF(@exists = 0,
	'ALTER TABLE `oc_product_special` ADD INDEX `idx_campaign` (`campaign_id`)',
	'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @exists = (SELECT COUNT(*) FROM information_schema.STATISTICS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'oc_dockercart_product_variant_special' AND INDEX_NAME = 'idx_campaign');
SET @sql = IF(@exists = 0,
	'ALTER TABLE `oc_dockercart_product_variant_special` ADD INDEX `idx_campaign` (`campaign_id`)',
	'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
