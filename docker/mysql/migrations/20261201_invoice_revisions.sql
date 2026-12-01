-- Invoices are versioned documents.
--
-- An invoice is a demand for payment: once issued it must not change silently.
-- When the order content changes (products, quantities, prices, discounts,
-- shipping, addresses, currency, comment) the next invoice open issues a new
-- revision (numbering DC-2 -> DC-2/2 -> DC-2/3, see Dockercart\Invoice\Revision)
-- and the previous PDFs stay readable as an archive.
--
-- `content_hash` is the fingerprint of the printed content at render time; it is
-- what tells the resolver whether the latest revision still matches the order.
-- The unique key therefore has to cover the revision. Existing rows are
-- revision 1 with a NULL hash; the first open after this migration stamps the
-- current fingerprint onto them instead of issuing a spurious DC-2/2.
--
-- Idempotent: `make migrate` re-runs every *.sql file.

ALTER TABLE `oc_order_document`
	ADD COLUMN IF NOT EXISTS `revision` INT(11) NOT NULL DEFAULT 1 AFTER `document_type`;

ALTER TABLE `oc_order_document`
	ADD COLUMN IF NOT EXISTS `content_hash` VARCHAR(40) NULL DEFAULT NULL AFTER `public_token`;

-- Replace the one-document-per-order key with one-document-per-revision.
ALTER TABLE `oc_order_document`
	DROP INDEX IF EXISTS `ux_order_document_type`;

CREATE UNIQUE INDEX IF NOT EXISTS `ux_order_document_revision`
	ON `oc_order_document` (`order_id`,`document_type`,`revision`);
