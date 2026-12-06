-- Cart garbage collection: guest carts older than 30 days and stale checkout
-- claims, moved out of the request path.
--
-- Why:
--   * `Cart\Cart::__construct()` ran two DELETEs on **every** storefront page
--     view — a write transaction plus a binlog entry per visitor, and a scan
--     of `oc_order_claim`, which had no index on `date_added` at all;
--   * neither statement is needed for correctness: the storefront addresses
--     cart rows by session/customer id, and `ModelCheckoutOrder::addOrder()`
--     only reuses a claim that points at an order younger than 15 minutes.
--
-- The worker (bin/dockercart_cart_gc.php) keeps the old retention (30 days /
-- 24 hours) and runs hourly. `date_added` gets an index so neither DELETE is
-- a full scan; it also serves the "guest cart by session" lookups, whose
-- existing `cart_id` index stops at `customer_id`.
--
-- is_system = 1 keeps the row hidden from the scheduler UI (the model lists
-- only is_system = 0) — operators should not reschedule the janitor.
--
-- Idempotent: `make migrate` re-runs every *.sql file.

INSERT INTO `oc_dockercart_scheduler_task`
	(`task_type`, `task_name`, `source_id`, `worker_command`, `cron_enabled`, `cron_schedule`, `status`, `is_system`, `date_added`, `date_modified`)
VALUES
	('cart_gc', 'Cart cleanup', 0, 'php /var/www/html/bin/dockercart_cart_gc.php', 1, 'hourly', 1, 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
	`worker_command` = VALUES(`worker_command`),
	`cron_enabled` = 1,
	`cron_schedule` = VALUES(`cron_schedule`),
	`is_system` = 1,
	`status` = 1,
	`date_modified` = NOW();

ALTER TABLE `oc_order_claim`
  ADD INDEX IF NOT EXISTS `idx_date_added` (`date_added`);
