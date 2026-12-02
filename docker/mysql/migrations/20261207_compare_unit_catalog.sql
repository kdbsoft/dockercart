-- Admin-editable unit catalogue for product comparison.
-- Families and synonym spellings used to be private PHP constants; keeping
-- them in the database lets an operator add a local spelling or fix a factor
-- without a release, while the seeded rows preserve factory behaviour.
CREATE TABLE IF NOT EXISTS `oc_dockercart_compare_unit` (
  `unit_id` INT(11) NOT NULL AUTO_INCREMENT,
  `unit_code` VARCHAR(32) NOT NULL,
  `family_code` VARCHAR(32) NOT NULL,
  `factor` DECIMAL(20,8) NOT NULL DEFAULT 1.00000000,
  `synonyms` TEXT NOT NULL,
  `status` TINYINT(1) NOT NULL DEFAULT 1,
  `sort_order` INT(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`unit_id`),
  UNIQUE KEY `uniq_dc_compare_unit_code` (`unit_code`),
  KEY `idx_dc_compare_unit_family` (`family_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
