-- Foreign keys: the variant promo tables live and die with their variant.
--
-- `oc_product_variant` is removed by `fk_pv_product` CASCADE as soon as the
-- product row goes, and the variant-level child tables have no FK of their own,
-- so `ProductConfigurable::deleteAllVariants()` (which enumerates variant ids)
-- cannot clean them by hand in the deleteProduct() path - it ran too late by
-- design. That is how promo rows of deleted products used to survive as ghosts
-- (ghost discounts were already visible in the catalogue: 189 rows without a
-- variant in a fresh demo install).
--
-- The PHP layer stays the primary path (`deleteVariant()` /
-- `deleteAllVariants()` delete the rows explicitly, and deleteProduct() now runs
-- them while the variants still exist); these FKs are the second-level guard for
-- direct SQL deletes and for the product-level CASCADE, mirroring
-- 20260721_add_product_variant_fk.sql.
--
-- No FK on `oc_warehouse_stock.variant_id` / `oc_stock_reservation.variant_id`:
-- `variant_id = 0` is the head-row sentinel and no such variant exists, so those
-- rows keep being cleaned by `product_id` in the PHP layer.
--
-- Idempotent: orphan rows are swept first (the ALTER fails while they exist),
-- then each constraint is added only when its name is still missing.

-- 1) Sweep promo rows whose variant no longer exists.
DELETE p FROM `oc_dockercart_product_variant_customer_group_price` p
	LEFT JOIN `oc_product_variant` v ON (v.`variant_id` = p.`variant_id`)
	WHERE v.`variant_id` IS NULL;

DELETE p FROM `oc_dockercart_product_variant_special` p
	LEFT JOIN `oc_product_variant` v ON (v.`variant_id` = p.`variant_id`)
	WHERE v.`variant_id` IS NULL;

DELETE p FROM `oc_dockercart_product_variant_discount` p
	LEFT JOIN `oc_product_variant` v ON (v.`variant_id` = p.`variant_id`)
	WHERE v.`variant_id` IS NULL;

-- 2) fk_vcgp_variant: oc_dockercart_product_variant_customer_group_price.variant_id
SET @exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'oc_dockercart_product_variant_customer_group_price' AND CONSTRAINT_NAME = 'fk_vcgp_variant');
SET @sql = IF(@exists = 0,
	'ALTER TABLE `oc_dockercart_product_variant_customer_group_price` ADD CONSTRAINT `fk_vcgp_variant` FOREIGN KEY (`variant_id`) REFERENCES `oc_product_variant`(`variant_id`) ON DELETE CASCADE',
	'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3) fk_vsp_variant: oc_dockercart_product_variant_special.variant_id
SET @exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'oc_dockercart_product_variant_special' AND CONSTRAINT_NAME = 'fk_vsp_variant');
SET @sql = IF(@exists = 0,
	'ALTER TABLE `oc_dockercart_product_variant_special` ADD CONSTRAINT `fk_vsp_variant` FOREIGN KEY (`variant_id`) REFERENCES `oc_product_variant`(`variant_id`) ON DELETE CASCADE',
	'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4) fk_vd_variant: oc_dockercart_product_variant_discount.variant_id
SET @exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'oc_dockercart_product_variant_discount' AND CONSTRAINT_NAME = 'fk_vd_variant');
SET @sql = IF(@exists = 0,
	'ALTER TABLE `oc_dockercart_product_variant_discount` ADD CONSTRAINT `fk_vd_variant` FOREIGN KEY (`variant_id`) REFERENCES `oc_product_variant`(`variant_id`) ON DELETE CASCADE',
	'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
