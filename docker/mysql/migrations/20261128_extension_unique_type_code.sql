-- `oc_extension` has no unique key on (type, code), so the INSERT IGNORE in
-- 20260823_00_warehouses.sql inserted a new row on every replay: the
-- shipping/dockercart_warehouse_pickup pair ended up with ids 504/506/511.
-- The duplicates were then copied into the generated init.sql dump.
--
-- Keep the oldest row of each (type, code) pair, then make the invariant
-- explicit so future INSERT IGNORE statements really are no-ops.
--
-- Idempotent: the derived table is empty once the rows are unique, and
-- CREATE UNIQUE INDEX IF NOT EXISTS is a no-op on a re-run.

DELETE `e` FROM `oc_extension` AS `e`
INNER JOIN (
	SELECT `type`, `code`, MIN(`extension_id`) AS `keep_id`
	FROM `oc_extension`
	GROUP BY `type`, `code`
	HAVING COUNT(*) > 1
) AS `d`
	ON `d`.`type` = `e`.`type` AND `d`.`code` = `e`.`code`
WHERE `e`.`extension_id` > `d`.`keep_id`;

CREATE UNIQUE INDEX IF NOT EXISTS `ux_extension_type_code` ON `oc_extension` (`type`, `code`);
