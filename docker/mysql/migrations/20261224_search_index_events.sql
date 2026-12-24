-- Migration: 20261224 - Manticore search index sync events
-- The search module exposes handlers for orders, customers and the direct
-- variant-edit endpoints, but those listeners were never registered in
-- oc_event, leaving the admin search stale until the daily reindex.
-- Idempotent: `make migrate` re-runs every file, so inserts guard on NOT EXISTS.
INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_order_add', 'admin/model/sale/order/createOrder/after', 'extension/module/dockercart_search/eventOrderAdd', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_order_add');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_order_duplicate', 'admin/model/sale/order/duplicateOrder/after', 'extension/module/dockercart_search/eventOrderAdd', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_order_duplicate');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_order_quick_edit', 'admin/model/sale/order/updateOrderQuick/after', 'extension/module/dockercart_search/eventOrderEdit', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_order_quick_edit');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_order_field_edit', 'admin/model/sale/order/updateOrderField/after', 'extension/module/dockercart_search/eventOrderEdit', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_order_field_edit');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_order_attach_customer', 'admin/model/sale/order/attachCustomer/after', 'extension/module/dockercart_search/eventOrderEdit', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_order_attach_customer');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_order_status', 'admin/model/sale/order/addOrderHistory/after', 'extension/module/dockercart_search/eventOrderStatusChange', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_order_status');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_order_delete', 'admin/model/sale/order/deleteOrder/after', 'extension/module/dockercart_search/eventOrderDelete', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_order_delete');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_order_shipment', 'admin/model/sale/order/addOrderShipment/after', 'extension/module/dockercart_search/eventOrderEdit', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_order_shipment');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_customer_add', 'admin/model/customer/customer/addCustomer/after', 'extension/module/dockercart_search/eventCustomerAdd', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_customer_add');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_customer_edit', 'admin/model/customer/customer/editCustomer/after', 'extension/module/dockercart_search/eventCustomerEdit', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_customer_edit');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_customer_delete', 'admin/model/customer/customer/deleteCustomer/after', 'extension/module/dockercart_search/eventCustomerDelete', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_customer_delete');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_variant_quantity', 'admin/model/catalog/product_configurable/updateVariantQuantity/after', 'extension/module/dockercart_search/eventVariantEdit', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_variant_quantity');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_variant_codes', 'admin/model/catalog/product_configurable/updateVariantCodes/after', 'extension/module/dockercart_search/eventVariantEdit', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_variant_codes');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_variant_image', 'admin/model/catalog/product_configurable/updateVariantImage/after', 'extension/module/dockercart_search/eventVariantEdit', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_variant_image');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_variant_price', 'admin/model/catalog/product_configurable/updateVariantPrice/after', 'extension/module/dockercart_search/eventVariantEdit', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_variant_price');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_variant_pricing', 'admin/model/catalog/product_configurable/updateVariantPricing/after', 'extension/module/dockercart_search/eventVariantEdit', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_variant_pricing');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_variant_dimensions', 'admin/model/catalog/product_configurable/updateVariantDimensions/after', 'extension/module/dockercart_search/eventVariantEdit', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_variant_dimensions');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_variant_default', 'admin/model/catalog/product_configurable/setDefaultVariant/after', 'extension/module/dockercart_search/eventVariantEdit', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_variant_default');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_variant_group_price', 'admin/model/catalog/product_configurable/setVariantCustomerGroupPrice/after', 'extension/module/dockercart_search/eventVariantEdit', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_variant_group_price');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_variant_group_price_delete', 'admin/model/catalog/product_configurable/deleteAllVariantCustomerGroupPrices/after', 'extension/module/dockercart_search/eventVariantEdit', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_variant_group_price_delete');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_configurable_set', 'admin/model/catalog/product_configurable/setConfigurable/after', 'extension/module/dockercart_search/eventProductEdit', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_configurable_set');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_configurable_options', 'admin/model/catalog/product_configurable/setConfigurableOptions/after', 'extension/module/dockercart_search/eventProductEdit', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_configurable_options');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_configurable_disable', 'admin/model/catalog/product_configurable/disableConfigurable/after', 'extension/module/dockercart_search/eventProductEdit', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_configurable_disable');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_front_order_add', 'catalog/model/checkout/order/addOrder/after', 'extension/module/dockercart_search/eventOrderAdd', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_front_order_add');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_front_order_edit', 'catalog/model/checkout/order/editOrder/after', 'extension/module/dockercart_search/eventOrderEdit', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_front_order_edit');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_front_order_status', 'catalog/model/checkout/order/addOrderHistory/after', 'extension/module/dockercart_search/eventOrderStatusChange', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_front_order_status');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_front_order_delete', 'catalog/model/checkout/order/deleteOrder/after', 'extension/module/dockercart_search/eventOrderDelete', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_front_order_delete');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_front_customer_add', 'catalog/model/account/customer/addCustomer/after', 'extension/module/dockercart_search/eventCustomerAddFront', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_front_customer_add');

INSERT INTO `oc_event` (`code`, `trigger`, `action`, `status`, `sort_order`)
SELECT 'dockercart_search_front_customer_edit', 'catalog/model/account/customer/editCustomer/after', 'extension/module/dockercart_search/eventCustomerEditFront', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM `oc_event` WHERE `code` = 'dockercart_search_front_customer_edit');
