-- Foreign keys: a deleted product takes its warehouse stock and its holds with it.
--
-- `oc_warehouse_stock` is the per-warehouse source of truth behind the
-- denormalised `oc_product.quantity` cache. Deleting a product used to leave its
-- head row (variant_id = 0) behind - `ProductConfigurable::deleteAllVariants()`
-- only removes the variant-level rows - so the stock matrix kept ghost positions
-- of deleted products (blank name, editable, journaling a movement and a
-- `stock.changed` webhook for a product that no longer exists) and the warehouse
-- card counted them. The PHP layer is the primary deletion path
-- (`admin/model/catalog/product.php` deleteProduct); these FKs are the
-- second-level guard for direct SQL deletes, mirroring
-- 20260721_add_product_variant_fk.sql.
--
-- Deliberately NOT added:
--   * `oc_warehouse_stock.variant_id` -> `oc_product_variant.variant_id`:
--     variant_id = 0 is the "head row" sentinel and no such variant exists, so
--     the FK would reject every simple product's stock row. Variant-level ghosts
--     stay the PHP layer's job (`deleteVariant()` / `deleteAllVariants()`).
--   * `oc_warehouse_stock_movement`: the journal is history and must survive a
--     product delete (same treatment as `oc_order_product`).
--
-- Idempotent: rows orphaned by earlier deletes are swept first (the FK cannot be
-- added while they exist), then each constraint is added only when its name is
-- still missing (MariaDB has no ADD CONSTRAINT IF NOT EXISTS).

-- 1) Sweep rows that already point at a product which no longer exists.
DELETE ws FROM `oc_warehouse_stock` ws
	LEFT JOIN `oc_product` p ON (p.`product_id` = ws.`product_id`)
	WHERE p.`product_id` IS NULL;

DELETE sr FROM `oc_stock_reservation` sr
	LEFT JOIN `oc_product` p ON (p.`product_id` = sr.`product_id`)
	WHERE p.`product_id` IS NULL;

-- 2) fk_ws_product: oc_warehouse_stock.product_id -> oc_product.product_id
SET @exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'oc_warehouse_stock' AND CONSTRAINT_NAME = 'fk_ws_product');
SET @sql = IF(@exists = 0,
	'ALTER TABLE `oc_warehouse_stock` ADD CONSTRAINT `fk_ws_product` FOREIGN KEY (`product_id`) REFERENCES `oc_product`(`product_id`) ON DELETE CASCADE',
	'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3) fk_sr_product: oc_stock_reservation.product_id -> oc_product.product_id
SET @exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
	WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'oc_stock_reservation' AND CONSTRAINT_NAME = 'fk_sr_product');
SET @sql = IF(@exists = 0,
	'ALTER TABLE `oc_stock_reservation` ADD CONSTRAINT `fk_sr_product` FOREIGN KEY (`product_id`) REFERENCES `oc_product`(`product_id`) ON DELETE CASCADE',
	'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
