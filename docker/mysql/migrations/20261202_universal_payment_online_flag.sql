-- Universal payment methods need to know whether they take the money online.
--
-- `oc_product.no_online_payment` marks a product as "cannot be paid by card /
-- Apple Pay / any online gateway". Until now nothing could act on that flag,
-- because a configured payment method carried no such information. The product
-- page now lists the payment methods that are actually valid for the product,
-- so every universal method gets an explicit flag.
--
-- Default 0 (offline): the universal payment module ships manual methods
-- (cash on delivery, bank transfer), so an unticked box keeps existing stores
-- behaving as before. Real gateways are separate payment extensions and are
-- always treated as online.
--
-- Idempotent: `make migrate` re-runs every *.sql file.

ALTER TABLE `oc_dockercart_universal_payment`
	ADD COLUMN IF NOT EXISTS `is_online` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status`;
