-- Retention for the view log used by the similarity index.
--
-- The worker prunes `oc_dockercart_viewed_product` by `date_modified`
-- (Similarity::VIEW_WINDOW_DAYS). Neither existing index can serve that
-- predicate: `idx_customer_modified` / `idx_session_modified` have
-- customer_id / session_id as their leftmost column, and the prune has no
-- customer/session filter. Without a dedicated index each DELETE chunk scans
-- the whole table, which on a store with hundreds of thousands of abandoned
-- guest views is the same full scan that made the index rebuild time out.
--
-- Idempotent: `make migrate` re-runs every *.sql file.
ALTER TABLE `oc_dockercart_viewed_product`
  ADD INDEX IF NOT EXISTS `idx_modified` (`date_modified`);
