-- The comparison module enriches the product comparison page through
-- OpenCart's view event. The installer registers it for new installs; this
-- row covers stores where the module was seeded directly by an earlier
-- migration. Idempotent: the module owns exactly one event code.
INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_compare_page', 'catalog/view/product/compare/before', 'extension/module/dockercart_compare/eventCompareView', 1, 0
WHERE NOT EXISTS (
  SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_compare_page'
);
