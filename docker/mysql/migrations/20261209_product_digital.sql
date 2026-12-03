-- Replace the product-level "requires shipping" flag with a "digital product" flag.
--
-- The old column said the opposite (`shipping = 1` meant delivery is needed), which
-- was easy to mis-read and defaulted to 1 for every new product. `digital = 1` now
-- means "no delivery": the checkout and the product page skip shipping methods, and
-- the cart ignores the product's weight for shipping cost. Physical products keep
-- the default 0.
--
-- Backfill: a product that was not shipped before is a digital product now. The
-- update is guarded by information_schema so a re-run after the drop is a no-op.
ALTER TABLE `oc_product` ADD COLUMN IF NOT EXISTS `digital` tinyint(1) NOT NULL DEFAULT 0 AFTER `manufacturer_id`;

SET @has_shipping = (
	SELECT COUNT(*)
	FROM information_schema.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE()
		AND TABLE_NAME = 'oc_product'
		AND COLUMN_NAME = 'shipping'
);
SET @sql = IF(@has_shipping > 0, 'UPDATE `oc_product` SET `digital` = IF(`shipping` = 0, 1, 0)', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

ALTER TABLE `oc_product` DROP COLUMN IF EXISTS `shipping`;
