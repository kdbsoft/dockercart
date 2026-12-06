-- `oc_product_reward` had only its surrogate primary key.
--
-- The reward lookup — `SELECT points FROM oc_product_reward WHERE product_id = ?
-- AND customer_group_id = ?` — is run by the shared pricing calculator for every
-- priced product (the product page, every card of a listing, the cart). EXPLAIN
-- said `type: ALL, possible_keys: NULL`: a full table scan per call, on a table
-- that grows with products × customer groups.
--
-- (product_id, customer_group_id) is the pair the admin form writes, so this
-- index also serves the product form and the API resource.
--
-- Idempotent: `make migrate` re-runs every *.sql file.
ALTER TABLE `oc_product_reward`
  ADD INDEX IF NOT EXISTS `idx_product_customer_group` (`product_id`, `customer_group_id`);
