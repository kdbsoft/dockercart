<?php

declare(strict_types=1);

class ModelToolRecycleBin extends Model
{
    protected const RETENTION_DAYS = 30;

    /**
     * Per-entity descriptor map. `table`/`pk` are the primary table and its
     * auto-increment column; `restore_pk` keeps that id on restore, so the trash
     * undoes the delete instead of cloning the row into a new id (the id must be
     * free, restore refuses otherwise). `description` is the multilingual
     * description table (row keys must unravel from ODBC style). `to_store`
     * holds the multi-store mapping table (nil when the entity has none).
     * `related` lists the child tables captured with the row and re-inserted in
     * order on restore: `fk` is a column pointing at the primary id, `via` names
     * a parent child table whose `<key>` values select the rows (for tables that
     * carry no primary id of their own), `keep_pk` re-inserts the child rows with
     * their original ids. `seo_query` is the query prefix used when writing
     * oc_seo_url. `file_payload` names the child table/column whose values are
     * storage keys under documents/product/ — the payload is copied into
     * storage/trash/<trash_id>/ on capture and copied back on restore.
     * `fk_reset` lists columns on the primary table that are reset to 0 / NULL on
     * restore because their target rows may themselves have been deleted
     * (best-effort fidelity); `fk_verify` maps such a column to the table it
     * references, so a target that still exists is kept instead of reset.
     * `cache_keys` are cleared on restore/purge.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getEntityDescriptors(): array
    {
        return array(
            'product'    => array(
                'entity_type' => 'product',
                'label'       => 'text_product',
                'table'       => 'product',
                'pk'          => 'product_id',
                'primary_name'=> '',
                'description' => array('table' => 'product_description', 'fk' => 'product_id', 'name' => 'name'),
                'to_store'    => array('table' => 'product_to_store'),
                'seo_query'   => 'product_id=',
                'seo_table'   => 'seo_url',
                'fk_reset'    => array('manufacturer_id', 'main_category_id'),
                'fk_verify'   => array(
                    'manufacturer_id' => array('table' => 'manufacturer', 'column' => 'manufacturer_id'),
                    'main_category_id' => array('table' => 'category', 'column' => 'category_id'),
                ),
                'restore_pk'  => true,
                'cache_keys'  => array('product'),
                'file_payload' => array('table' => 'product_file', 'column' => 'storage_key'),
                // Order matters: it mirrors the FK graph, so a restore never
                // inserts a child before its parent (fk_pv_product,
                // fk_pvv_variant, fk_ws_product, fk_pc_product, fk_pco_product).
                // Every table deleteProduct()/deleteAllVariants()/
                // deleteFilesByProduct() removes must be listed here - the
                // recycle-bin test fails the build when one is missing.
                'related'     => array(
                    array('table' => 'product_option', 'fk' => 'product_id', 'keep_pk' => true),
                    array('table' => 'product_option_value', 'fk' => 'product_id', 'keep_pk' => true),
                    array('table' => 'dockercart_product_option_value_customer_group_price', 'via' => array('table' => 'product_option_value', 'key' => 'product_option_value_id')),
                    array('table' => 'product_variant', 'fk' => 'product_id', 'keep_pk' => true),
                    array('table' => 'product_variant_value', 'fk' => 'product_id', 'keep_pk' => true),
                    array('table' => 'dockercart_product_variant_customer_group_price', 'via' => array('table' => 'product_variant', 'key' => 'variant_id')),
                    array('table' => 'dockercart_product_variant_special', 'via' => array('table' => 'product_variant', 'key' => 'variant_id')),
                    array('table' => 'dockercart_product_variant_discount', 'via' => array('table' => 'product_variant', 'key' => 'variant_id')),
                    array('table' => 'product_configurable', 'fk' => 'product_id', 'keep_pk' => true),
                    array('table' => 'product_configurable_option', 'fk' => 'product_id'),
                    array('table' => 'warehouse_stock', 'fk' => 'product_id', 'keep_pk' => true),
                    array('table' => 'product_file', 'fk' => 'product_id', 'keep_pk' => true),
                    array('table' => 'product_file_description', 'via' => array('table' => 'product_file', 'key' => 'product_file_id')),
                    array('table' => 'product_attribute', 'fk' => 'product_id'),
                    array('table' => 'product_discount', 'fk' => 'product_id'),
                    array('table' => 'product_image', 'fk' => 'product_id'),
                    array('table' => 'product_related', 'fk' => 'product_id'),
                    array('table' => 'product_related_category', 'fk' => 'product_id'),
                    array('table' => 'product_upsell', 'fk' => 'product_id'),
                    array('table' => 'product_accessory', 'fk' => 'product_id'),
                    array('table' => 'product_fbt', 'fk' => 'product_id'),
                    array('table' => 'product_similar', 'fk' => 'product_id'),
                    array('table' => 'product_reward', 'fk' => 'product_id'),
                    array('table' => 'product_special', 'fk' => 'product_id'),
                    array('table' => 'product_gift', 'fk' => 'product_id'),
                    array('table' => 'product_bxgy', 'fk' => 'product_id'),
                    array('table' => 'dockercart_product_customer_group_price', 'fk' => 'product_id'),
                    array('table' => 'product_to_category', 'fk' => 'product_id'),
                    array('table' => 'product_to_download', 'fk' => 'product_id'),
                    array('table' => 'product_to_layout', 'fk' => 'product_id'),
                    array('table' => 'review', 'fk' => 'product_id', 'keep_pk' => true),
                    array('table' => 'coupon_product', 'fk' => 'product_id'),
                ),
            ),
            'category'   => array(
                'entity_type' => 'category',
                'label'       => 'text_category',
                'table'       => 'category',
                'pk'          => 'category_id',
                'primary_name'=> '',
                'description' => array('table' => 'category_description', 'fk' => 'category_id', 'name' => 'name'),
                'to_store'    => array('table' => 'category_to_store'),
                'seo_query'   => 'category_id=',
                'seo_table'   => 'seo_url',
                'fk_reset'    => array('parent_id'),
                'cache_keys'  => array('category', 'product'),
            ),
            'manufacturer' => array(
                'entity_type' => 'manufacturer',
                'label'       => 'text_manufacturer',
                'table'       => 'manufacturer',
                'pk'          => 'manufacturer_id',
                'primary_name'=> 'name',
                'description' => array('table' => 'manufacturer_description', 'fk' => 'manufacturer_id', 'name' => 'name'),
                'to_store'    => array('table' => 'manufacturer_to_store'),
                'seo_query'   => 'manufacturer_id=',
                'seo_table'   => 'seo_url',
                'fk_reset'    => array(),
                'cache_keys'  => array('manufacturer'),
            ),
            'information' => array(
                'entity_type' => 'information',
                'label'       => 'text_information',
                'table'       => 'information',
                'pk'          => 'information_id',
                'primary_name'=> '',
                'description' => array('table' => 'information_description', 'fk' => 'information_id', 'name' => 'title'),
                'to_store'    => array('table' => 'information_to_store'),
                'seo_query'   => 'information_id=',
                'seo_table'   => 'seo_url',
                'fk_reset'    => array(),
                'cache_keys'  => array('information'),
            ),
            'review'     => array(
                'entity_type' => 'review',
                'label'       => 'text_review',
                'table'       => 'review',
                'pk'          => 'review_id',
                'primary_name'=> '',
                'description' => null,
                'to_store'    => null,
                'seo_query'   => '',
                'seo_table'   => 'seo_url',
                'fk_reset'    => array('product_id', 'customer_id', 'parent_id'),
                'cache_keys'  => array('product'),
            ),
            'customer'   => array(
                'entity_type' => 'customer',
                'label'       => 'text_customer',
                'table'       => 'customer',
                'pk'          => 'customer_id',
                'primary_name'=> '',
                'description' => null,
                'to_store'    => null,
                'seo_query'   => '',
                'seo_table'   => 'seo_url',
                'fk_reset'    => array(),
                'cache_keys'  => array(),
            ),
            'order'      => array(
                'entity_type' => 'order',
                'label'       => 'text_order',
                'table'       => 'order',
                'pk'          => 'order_id',
                'primary_name'=> '',
                'description' => null,
                'to_store'    => null,
                'seo_query'   => '',
                'seo_table'   => 'seo_url',
                'fk_reset'    => array('customer_id', 'customer_group_id'),
                'related'     => array(
                    array('table' => 'order_history', 'fk' => 'order_id', 'pk' => 'order_history_id'),
                    array('table' => 'order_total', 'fk' => 'order_id', 'pk' => 'order_total_id'),
                ),
                'cache_keys'  => array('product'),
            ),
            'blog_post'  => array(
                'entity_type' => 'blog_post',
                'label'       => 'text_blog_post',
                'table'       => 'blog_post',
                'pk'          => 'post_id',
                'primary_name'=> '',
                'description' => array('table' => 'blog_post_description', 'fk' => 'post_id', 'name' => 'name'),
                'to_store'    => array('table' => 'blog_post_to_store'),
                'seo_query'   => 'blog_post_id=',
                'seo_table'   => 'blog_seo_url',
                'fk_reset'    => array('author_id'),
                'cache_keys'  => array('blog.post', 'blog.popular', 'blog.recent', 'blog.archive', 'blog.category', 'blog.author'),
            ),
        );
    }

    /**
     * Map a model delete route (as passed to the event) to an entity_type.
     */
    public function entityTypeFromRoute(string $route): string
    {
        $map = array(
            'catalog/product/deleteProduct'                 => 'product',
            'catalog/category/deleteCategory'               => 'category',
            'catalog/manufacturer/deleteManufacturer'       => 'manufacturer',
            'catalog/information/deleteInformation'         => 'information',
            'catalog/review/deleteReview'                   => 'review',
            'customer/customer/deleteCustomer'              => 'customer',
            'sale/order/deleteOrder'                        => 'order',
            'extension/module/dockercart_blog_post/deletePost' => 'blog_post',
        );

        return isset($map[$route]) ? $map[$route] : '';
    }

    /**
     * Capture a delete into oc_trash (called from the event before the core
     * DELETE runs, so the rows are still present).
     */
    public function capture(string $entity_type, int $entity_id, int $deleted_by = 0): void
    {
        try {
            $this->captureSnapshot($entity_type, $entity_id, $deleted_by);
        } catch (\Throwable $e) {
            // A snapshot problem must never block the delete it describes (the
            // same rule as the webhook outbox): log it and let the delete run.
            if ($this->registry->has('log')) {
                $this->log->write('Recycle bin: capturing ' . $entity_type . ' #' . $entity_id . ' failed: ' . $e->getMessage());
            }
        }
    }

    /**
     * Build and store the snapshot (called from capture(), which swallows any
     * failure so a delete is never blocked by the trash).
     */
    protected function captureSnapshot(string $entity_type, int $entity_id, int $deleted_by): void
    {
        $descriptors = $this->getEntityDescriptors();

        if (!isset($descriptors[$entity_type]) || $entity_id <= 0) {
            return;
        }

        $descriptor   = $descriptors[$entity_type];
        $primary      = $this->fetchByPk($descriptor['table'], $descriptor['pk'], $entity_id);
        $description  = array();
        $to_store     = array();
        $seo_url      = array();
        $related      = array();

        if (!$primary) {
            return;
        }

        if ($descriptor['description'] !== null) {
            $description = $this->fetchRelated($descriptor['description']['table'], $descriptor['description']['fk'], (string) $entity_id);
        }

        if ($descriptor['to_store'] !== null) {
            $fk = $descriptor['pk'];
            $to_store = $this->fetchRelated($descriptor['to_store']['table'], $fk, (string) $entity_id);
        }

        if (!empty($descriptor['related'])) {
            foreach ($descriptor['related'] as $rel) {
                if (isset($rel['via'])) {
                    // Child table without the primary id: select it through the
                    // parent rows captured just before (variants, option values,
                    // attachments).
                    $related[$rel['table']] = $this->fetchRelatedVia(
                        $rel['table'],
                        $rel['via']['key'],
                        isset($related[$rel['via']['table']]) ? $related[$rel['via']['table']] : array()
                    );
                } else {
                    $related[$rel['table']] = $this->fetchRelated($rel['table'], $rel['fk'], (string) $entity_id);
                }
            }
        }

        if ($descriptor['seo_query'] !== '') {
            $seo_url = $this->fetchRelated('seo_url', 'query', $descriptor['seo_query'] . (int) $entity_id, true);
        }

        $name = $this->resolveName($entity_type, $descriptor, $primary, $description);

        $data = json_encode(
            array(
                'primary'     => $primary,
                'description' => $description,
                'to_store'    => $to_store,
                'seo_url'     => $seo_url,
                'related'     => $related,
            ),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        // Avoid double-capture when a record is deleted more than once. The
        // replaced entry's payload folder goes with it, otherwise the copies
        // would pile up under an id nothing points at any more.
        $previous = $this->db->query(
            "SELECT `trash_id` FROM `" . DB_PREFIX . "trash`
             WHERE `entity_type` = '" . $this->db->escape($entity_type) . "'
               AND `entity_id` = '" . (int) $entity_id . "'
               AND `restored_at` IS NULL"
        );

        foreach ($previous->rows as $row) {
            $this->purgePayloads((int) $row['trash_id']);
        }

        $this->db->query(
            "DELETE FROM `" . DB_PREFIX . "trash`
             WHERE `entity_type` = '" . $this->db->escape($entity_type) . "'
               AND `entity_id` = '" . (int) $entity_id . "'
               AND `restored_at` IS NULL"
        );

        $this->db->query(
            "INSERT INTO `" . DB_PREFIX . "trash` SET
             `entity_type` = '" . $this->db->escape($entity_type) . "',
             `entity_id`   = '" . (int) $entity_id . "',
             `name`        = '" . $this->db->escape($name) . "',
             `data`        = '" . $this->db->escape($data) . "',
             `deleted_by`  = '" . (int) $deleted_by . "',
             `deleted_at`  = NOW()"
        );

        $trash_id = (int) $this->db->getLastId();

        if ($trash_id > 0 && !empty($descriptor['file_payload'])) {
            $table = $descriptor['file_payload']['table'];

            $this->stashPayloads($trash_id, isset($related[$table]) ? $related[$table] : array(), (string) $descriptor['file_payload']['column']);
        }
    }

    public function getTrash(array $data = array()): array
    {
        // Explicit columns: `data` now carries the whole product snapshot (stock
        // rows, variants, options, ...), and the list never reads it - only
        // getTrashEntry() does.
        $sql = "SELECT t.trash_id, t.entity_type, t.entity_id, t.name, t.deleted_by, t.deleted_at, t.restored_at,
                       u.username AS deleted_username
                FROM `" . DB_PREFIX . "trash` t
                LEFT JOIN `" . DB_PREFIX . "user` u ON (u.user_id = t.deleted_by)
                WHERE t.restored_at IS NULL
                  AND t.deleted_at >= DATE_SUB(NOW(), INTERVAL " . (int) self::RETENTION_DAYS . " DAY)";

        if (!empty($data['filter_entity_type'])) {
            $sql .= " AND t.entity_type = '" . $this->db->escape($data['filter_entity_type']) . "'";
        }

        if (!empty($data['filter_name'])) {
            if (empty($data['filter_exact'])) {
                $sql .= " AND t.name LIKE '%" . $this->db->escape($data['filter_name']) . "%'";
            } else {
                $sql .= " AND t.name = '" . $this->db->escape($data['filter_name']) . "'";
            }
        }

        $sort_data = array('name', 'entity_type', 'deleted_at', 'deleted_username');

        if (isset($data['sort']) && in_array($data['sort'], $sort_data, true)) {
            $sql .= " ORDER BY t." . $data['sort'];
        } else {
            $sql .= " ORDER BY t.deleted_at";
        }

        if (isset($data['order']) && $data['order'] === 'ASC') {
            $sql .= " ASC";
        } else {
            $sql .= " DESC";
        }

        if (isset($data['start']) || isset($data['limit'])) {
            if ($data['start'] < 0) {
                $data['start'] = 0;
            }

            if ($data['limit'] < 1) {
                $data['limit'] = 20;
            }

            $sql .= " LIMIT " . (int) $data['start'] . "," . (int) $data['limit'];
        }

        $query = $this->db->query($sql);

        return $query->rows;
    }

    public function getTotalTrash(array $data = array()): int
    {
        $sql = "SELECT COUNT(*) AS total
                FROM `" . DB_PREFIX . "trash` t
                WHERE t.restored_at IS NULL
                  AND t.deleted_at >= DATE_SUB(NOW(), INTERVAL " . (int) self::RETENTION_DAYS . " DAY)";

        if (!empty($data['filter_entity_type'])) {
            $sql .= " AND t.entity_type = '" . $this->db->escape($data['filter_entity_type']) . "'";
        }

        if (!empty($data['filter_name'])) {
            if (empty($data['filter_exact'])) {
                $sql .= " AND t.name LIKE '%" . $this->db->escape($data['filter_name']) . "%'";
            } else {
                $sql .= " AND t.name = '" . $this->db->escape($data['filter_name']) . "'";
            }
        }

        $query = $this->db->query($sql);

        return (int) $query->row['total'];
    }

    public function getTrashEntry(int $trash_id): array
    {
        $query = $this->db->query(
            "SELECT * FROM `" . DB_PREFIX . "trash`
             WHERE trash_id = '" . (int) $trash_id . "'
               AND restored_at IS NULL
             LIMIT 1"
        );

        if (!$query->num_rows) {
            return array();
        }

        return $query->row;
    }

    /**
     * Reason the last restore() failed ('id_taken'), so the controller can
     * explain it instead of the generic "could not restore" message.
     */
    protected $restore_error = '';

    public function getRestoreError(): string
    {
        return $this->restore_error;
    }

    /**
     * Restore an entity from trash.
     *
     * Entities with `restore_pk` come back under their original id - the trash is
     * an undo, not a clone - and their child rows are re-inserted as captured. If
     * that id has been taken in the meantime the restore is refused
     * (`id_taken`) rather than silently duplicating the entity.
     */
    public function restore(int $trash_id): bool
    {
        $this->restore_error = '';

        $entry = $this->getTrashEntry($trash_id);

        if (empty($entry)) {
            return false;
        }

        $entity_type = $entry['entity_type'];
        $data        = json_decode($entry['data'], true);

        if (!is_array($data) || empty($data['primary'])) {
            return false;
        }

        $descriptors = $this->getEntityDescriptors();

        if (!isset($descriptors[$entity_type])) {
            return false;
        }

        $descriptor = $descriptors[$entity_type];

        if (!empty($descriptor['restore_pk']) && $this->primaryIdExists($descriptor, (int) ($data['primary'][$descriptor['pk']] ?? 0))) {
            $this->restore_error = 'id_taken';

            return false;
        }

        $this->db->query("START TRANSACTION");

        try {
            $captured_descriptions = !empty($data['description']) ? $data['description'] : array();
            $new_id                = $this->insertPrimary($descriptor, $data['primary'], $captured_descriptions);

            if ($new_id <= 0) {
                throw new \Exception('Recycle bin: failed to restore primary row.');
            }

            if (!empty($data['description'])) {
                $this->reinsertDescriptions($descriptor, $new_id, $captured_descriptions);
            }

            if (!empty($data['to_store'])) {
                $this->reinsertToStore($descriptor, $new_id, $data['to_store']);
            }

            if (!empty($data['related'])) {
                $this->reinsertRelated($descriptor, $new_id, $data['related']);
            }

            if (!empty($data['seo_url'])) {
                $new_query = $descriptor['seo_query'] . $new_id;
                foreach ($data['seo_url'] as $seo) {
                    $this->insertSeoUrl($descriptor, $new_query, $seo);
                }
            }

            if ($entity_type === 'category') {
                $this->repairCategoryPath($new_id);
            }

            $this->db->query(
                "UPDATE `" . DB_PREFIX . "trash`
                 SET restored_at = NOW()
                 WHERE trash_id = '" . (int) $trash_id . "'"
            );

            $this->db->query("COMMIT");
        } catch (\Exception $e) {
            $this->db->query("ROLLBACK");
            $this->logRestoreFailure($trash_id, $e);

            return false;
        } catch (\Throwable $e) {
            $this->db->query("ROLLBACK");
            $this->logRestoreFailure($trash_id, $e);

            return false;
        }

        try {
            $this->afterRestore($entity_type, $descriptor, (int) $new_id, $trash_id);
        } catch (\Throwable $e) {
            // The rows are committed already: a cache/index hiccup must not turn a
            // successful restore into an error page.
            $this->logRestoreFailure($trash_id, $e);
        }

        return true;
    }

    /**
     * A refused restore is otherwise silent (the controller shows one generic
     * message), so the reason goes to storage/logs/error.log.
     */
    protected function logRestoreFailure(int $trash_id, \Throwable $e): void
    {
        if ($this->registry->has('log')) {
            $this->log->write('Recycle bin: restoring entry #' . $trash_id . ' failed: ' . $e->getMessage());
        }
    }

    /**
     * Side effects that must follow a committed restore: caches, the denormalised
     * quantity cache (the stock rows are the source of truth again), the search
     * index and the attachment payloads.
     */
    protected function afterRestore(string $entity_type, array $descriptor, int $entity_id, int $trash_id): void
    {
        if ($entity_type === 'product') {
            // Variants/options were written behind ProductConfigurable's back.
            if (class_exists('ProductConfigurable', false)) {
                \ProductConfigurable::flushRequestMemo();
            }

            // Re-derive oc_product.quantity from the restored warehouse rows: the
            // cache must equal the source of truth, not the snapshot.
            $warehouse = new \DockercartWarehouse($this->registry);

            $warehouse->recomputeTotals($entity_id);
        }

        foreach ($descriptor['cache_keys'] as $cache_key) {
            $this->cache->delete($cache_key);
        }

        $this->load->model('design/seo_url');

        if ($this->registry->has('model_design_seo_url')) {
            $this->model_design_seo_url->invalidateSeoUrlCache();
        }

        $this->cache->delete('seo_url');

        if ($this->registry->has('event')) {
            // Re-index the restored entity the same way its add* model event
            // does. The event arguments mirror Loader::callback(): (route, model
            // args, output) — passing a single scalar made Action::execute()
            // reject the handler on its required-parameter count.
            $restore_triggers = array(
                'product'      => 'model/catalog/product/addProduct/after',
                'category'     => 'model/catalog/category/addCategory/after',
                'manufacturer' => 'model/catalog/manufacturer/addManufacturer/after',
                'information'  => 'model/catalog/information/addInformation/after',
                'blog_post'    => 'model/extension/module/dockercart_blog_post/addPost/after',
                'customer'     => 'model/customer/customer/addCustomer/after',
                'order'        => 'model/sale/order/addOrderHistory/after',
            );

            if (isset($restore_triggers[$entity_type])) {
                $trigger = $restore_triggers[$entity_type] ?? '';
                $route   = '';
                $args    = array($entity_id);
                $output  = $entity_id;

                $this->event->trigger($trigger, array(&$route, &$args, &$output));
            }
        }

        // The payloads now live next to their entries again; the copies only
        // existed to survive the delete.
        $this->restorePayloads($trash_id);
        $this->purgePayloads($trash_id);
    }

    /**
     * Does the entity id from the snapshot already exist? Only checked for
     * descriptors that restore under the original id.
     */
    protected function primaryIdExists(array $descriptor, int $entity_id): bool
    {
        if ($entity_id <= 0) {
            return true;
        }

        $query = $this->db->query(
            "SELECT 1 FROM `" . DB_PREFIX . $descriptor['table'] . "`
             WHERE `" . $descriptor['pk'] . "` = '" . (int) $entity_id . "' LIMIT 1"
        );

        return $query->num_rows > 0;
    }

    /**
     * Permanently remove a trash entry (the real entity delete already ran at
     * trash time; this only removes the snapshot).
     */
    public function purge(int $trash_id): void
    {
        // The attachment copies only exist to survive the delete; once the
        // snapshot is gone nothing can restore them any more.
        $this->purgePayloads($trash_id);

        $this->db->query(
            "DELETE FROM `" . DB_PREFIX . "trash` WHERE trash_id = '" . (int) $trash_id . "'"
        );
    }

    /**
     * Permanently remove every non-restored trash entry (the snapshots only).
     */
    public function clearAll(): int
    {
        $query = $this->db->query(
            "SELECT trash_id FROM `" . DB_PREFIX . "trash`
             WHERE restored_at IS NULL
               AND deleted_at >= DATE_SUB(NOW(), INTERVAL " . (int) self::RETENTION_DAYS . " DAY)"
        );

        $count = 0;

        foreach ($query->rows as $row) {
            $this->purge((int) $row['trash_id']);
            ++$count;
        }

        return $count;
    }

    /**
     * Purge trash older than the retention period. Returns count removed.
     */
    public function purgeExpired(int $days = self::RETENTION_DAYS): int
    {
        if ($days < 1) {
            $days = self::RETENTION_DAYS;
        }

        $query = $this->db->query(
            "SELECT trash_id FROM `" . DB_PREFIX . "trash`
             WHERE deleted_at < DATE_SUB(NOW(), INTERVAL " . (int) $days . " DAY)"
        );

        $count = 0;

        foreach ($query->rows as $row) {
            $this->purge((int) $row['trash_id']);
            ++$count;
        }

        return $count;
    }

    /**************************************************************************
     * Capture helpers
     **************************************************************************/

    private function fetchByPk(string $table, string $pk, int $id): array
    {
        $query = $this->db->query(
            "SELECT * FROM `" . DB_PREFIX . $table . "`
             WHERE `" . $pk . "` = '" . (int) $id . "' LIMIT 1"
        );

        return $query->num_rows ? $query->row : array();
    }

    private function fetchRelated(string $table, string $column, string $value, bool $is_string = false): array
    {
        $escaped = $is_string ? "'" . $this->db->escape($value) . "'" : "'" . (int) $value . "'";

        $query = $this->db->query(
            "SELECT * FROM `" . DB_PREFIX . $table . "`
             WHERE `" . $column . "` = " . $escaped
        );

        return $query->rows;
    }

    /**
     * Child rows selected through a parent child table (`via` in the descriptor):
     * the `<key>` values come from the rows already captured for that parent.
     *
     * @param array<int, array<string, mixed>> $parent_rows
     * @return array<int, array<string, mixed>>
     */
    private function fetchRelatedVia(string $table, string $key, array $parent_rows): array
    {
        $ids = array();

        foreach ($parent_rows as $row) {
            $id = (int) ($row[$key] ?? 0);

            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        if (!$ids) {
            return array();
        }

        $query = $this->db->query(
            "SELECT * FROM `" . DB_PREFIX . $table . "`
             WHERE `" . $key . "` IN (" . implode(',', $ids) . ")"
        );

        return $query->rows;
    }

    /**************************************************************************
     * Attachment payloads
     *
     * The physical files live outside the webroot; the trash keeps its own copy
     * so the product delete's unlink cannot lose them and a restore hands them
     * back byte for byte.
     **************************************************************************/

    /**
     * Folder holding the payload copies of one trash entry.
     */
    protected function payloadDirectory(int $trash_id): string
    {
        return DIR_STORAGE . 'trash/' . $trash_id . '/';
    }

    /**
     * Live attachment directory, from the shared catalogue constant. Reused so
     * a change of the storage layout cannot split the trash from the originals.
     *
     * Not read through `ModelCatalogProductFile`: that class exists twice (admin
     * writer + storefront reader) and the analyser resolves the name to the
     * reader, which has no STORAGE_DIR (`classConstant.notFound`).
     */
    protected function attachmentDirectory(): string
    {
        return DIR_STORAGE . \Dockercart\Catalog\ProductFiles::STORAGE_DIR;
    }

    /**
     * Copy the attachment payloads into the entry folder.
     *
     * A copy, never a move: `deleteProduct()` unlinks the originals right after
     * the capture, but until it does, a failed delete must leave a working
     * product - and its downloads - untouched.
     *
     * @param array<int, array<string, mixed>> $rows
     */
    protected function stashPayloads(int $trash_id, array $rows, string $column): void
    {
        if (!$rows) {
            return;
        }

        $source = $this->attachmentDirectory();
        $target = $this->payloadDirectory($trash_id);

        foreach ($rows as $row) {
            $key = basename((string) ($row[$column] ?? ''));

            if ($key === '' || $key === '.' || $key === '..') {
                continue;
            }

            $file = $source . $key;

            if (!is_file($file)) {
                continue;
            }

            if (!is_dir($target) && !@mkdir($target, 0775, true) && !is_dir($target)) {
                return;
            }

            @copy($file, $target . $key);
        }
    }

    /**
     * Copy the entry's payloads back next to the restored rows.
     */
    protected function restorePayloads(int $trash_id): void
    {
        $source = $this->payloadDirectory($trash_id);

        if (!is_dir($source)) {
            return;
        }

        $target = $this->attachmentDirectory();

        if (!is_dir($target) && !@mkdir($target, 0775, true) && !is_dir($target)) {
            return;
        }

        foreach ((array) glob($source . '*') as $file) {
            $key = basename((string) $file);

            if ($key === '' || $key === '.' || $key === '..' || !is_file((string) $file)) {
                continue;
            }

            @copy((string) $file, $target . $key);
        }
    }

    /**
     * Drop the entry's payload folder (purge, retention, replaced capture).
     */
    protected function purgePayloads(int $trash_id): void
    {
        $directory = rtrim($this->payloadDirectory($trash_id), '/');

        if ($trash_id <= 0 || !is_dir($directory)) {
            return;
        }

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($files as $file) {
            if ($file->isDir()) {
                @rmdir($file->getPathname());
            } else {
                @unlink($file->getPathname());
            }
        }

        @rmdir($directory);
    }

    private function resolveName(string $entity_type, array $descriptor, array $primary, array $description): string
    {
        if ($entity_type === 'customer') {
            $name = trim(($primary['firstname'] ?? '') . ' ' . ($primary['lastname'] ?? ''));

            return $name !== '' ? $name : ($primary['email'] ?? '');
        }

        if ($entity_type === 'order') {
            return '#' . (int) ($primary['order_id'] ?? 0) . ' — ' . ($primary['store_name'] ?? '');
        }

        if ($entity_type === 'review') {
            return ($primary['author'] ?? '') !== '' ? $primary['author'] : '#' . (int) ($primary['review_id'] ?? 0);
        }

        if ($descriptor['primary_name'] !== '' && isset($primary[$descriptor['primary_name']]) && $primary[$descriptor['primary_name']] !== '') {
            return $primary[$descriptor['primary_name']];
        }

        if (!empty($description) && isset($descriptor['description']['name'])) {
            $name_col = $descriptor['description']['name'];

            foreach ($description as $row) {
                if (!empty($row[$name_col])) {
                    return $row[$name_col];
                }
            }
        }

        return '#' . (int) ($primary[$descriptor['pk']] ?? 0);
    }

    /**************************************************************************
     * Restore helpers
     **************************************************************************/

    private function insertPrimary(array $descriptor, array $row, array $descriptions = array()): int
    {
        $columns = array();
        $values  = array();

        // A descriptor with restore_pk is a true undo: the row comes back under
        // its original id, so child rows and external references (order lines,
        // API consumers, analytics) keep pointing at it.
        $restore_pk = !empty($descriptor['restore_pk']);

        foreach ($row as $column => $value) {
            if ($column === $descriptor['pk'] && !$restore_pk) {
                continue;
            }

            if (in_array($column, $descriptor['fk_reset'], true) && !$this->referenceExists($descriptor, $column, $value)) {
                $value = 0;
            }

            $columns[] = '`' . $column . '`';
            $values[]  = $value === null ? 'NULL' : "'" . $this->db->escape((string) $value) . "'";
        }

        if (!$columns) {
            return 0;
        }

        $this->db->query(
            "INSERT INTO `" . DB_PREFIX . $descriptor['table'] . "` (" . implode(', ', $columns) . ")
             VALUES (" . implode(', ', $values) . ")"
        );

        // An explicit primary key does not set LAST_INSERT_ID(), so the id comes
        // from the snapshot in restore_pk mode.
        $new_id = $restore_pk ? (int) ($row[$descriptor['pk']] ?? 0) : (int) $this->db->getLastId();

        if ($descriptor['primary_name'] !== '' && $new_id > 0) {
            $default_name = $this->resolveDescriptionName($descriptor, $descriptions);

            if ($default_name !== '') {
                $this->db->query(
                    "UPDATE `" . DB_PREFIX . $descriptor['table'] . "`
                     SET `" . $descriptor['primary_name'] . "` = '" . $this->db->escape($default_name) . "'
                     WHERE `" . $descriptor['pk'] . "` = '" . (int) $new_id . "'"
                );
            }
        }

        return $new_id;
    }

    /**
     * Is the target of a reset-on-restore FK still there?
     *
     * `fk_verify` maps such a column to the table/column it references, so a
     * restore keeps the link when the target survived the retention window and
     * only blanks it when it really is gone.
     */
    private function referenceExists(array $descriptor, string $column, $value): bool
    {
        $target = $descriptor['fk_verify'][$column] ?? array();

        if (empty($target['table']) || empty($target['column']) || (int) $value <= 0) {
            return false;
        }

        $query = $this->db->query(
            "SELECT 1 FROM `" . DB_PREFIX . $target['table'] . "`
             WHERE `" . $target['column'] . "` = '" . (int) $value . "' LIMIT 1"
        );

        return $query->num_rows > 0;
    }

    private function insertRelatedRow(string $table, array $row): void
    {
        if (!$row) {
            return;
        }

        $columns = array();
        $values  = array();

        foreach ($row as $column => $value) {
            $columns[] = '`' . $column . '`';
            $values[]  = $value === null ? 'NULL' : "'" . $this->db->escape((string) $value) . "'";
        }

        try {
            $this->db->query(
                "INSERT INTO `" . DB_PREFIX . $table . "` (" . implode(', ', $columns) . ")
                 VALUES (" . implode(', ', $values) . ")"
            );
        } catch (\Throwable $e) {
            // A bare "Duplicate entry" says nothing about which child table is
            // at fault, and the delete is long gone by the time this surfaces.
            throw new \RuntimeException('Recycle bin: inserting into ' . $table . ' failed: ' . $e->getMessage(), 0, $e);
        }
    }

    private function reinsertDescriptions(array $descriptor, int $new_id, array $rows): void
    {
        $table = $descriptor['description']['table'];
        $fk    = $descriptor['description']['fk'];

        foreach ($rows as $row) {
            unset($row[$fk]);
            $row[$fk] = $new_id;
            $this->insertRelatedRow($table, $row);
        }
    }

    private function reinsertToStore(array $descriptor, int $new_id, array $rows): void
    {
        $table = $descriptor['to_store']['table'];
        $fk    = $descriptor['pk'];

        foreach ($rows as $row) {
            unset($row[$fk]);
            $row[$fk] = $new_id;
            $this->insertRelatedRow($table, $row);
        }
    }

    private function reinsertRelated(array $descriptor, int $new_id, array $grouped): void
    {
        $map = array();

        foreach ($descriptor['related'] as $rel) {
            $map[$rel['table']] = $rel;
        }

        foreach ($grouped as $table => $rows) {
            $rel = $map[$table] ?? null;

            foreach ($rows as $row) {
                if ($rel !== null) {
                    // `keep_pk` re-inserts the child rows under their original
                    // ids, so intra-child references (variant -> variant value,
                    // option -> option value, file -> description) stay valid
                    // without any id mapping. Only the primary FK is re-pointed.
                    if (empty($rel['keep_pk']) && !empty($rel['pk'])) {
                        unset($row[$rel['pk']]);
                    }

                    if (!empty($rel['fk'])) {
                        $row[$rel['fk']] = $new_id;
                    }
                }

                if (isset($row['order_id'])) {
                    $row['order_id'] = $new_id;
                }

                $this->insertRelatedRow($table, $row);
            }
        }
    }

    private function insertSeoUrl(array $descriptor, string $new_query, array $seo): void
    {
        $table = $descriptor['seo_table'] ?? 'seo_url';

        $store_id = (int) ($seo['store_id'] ?? 0);
        $language_id = (int) ($seo['language_id'] ?? 0);

        if (empty($seo['keyword'])) {
            return;
        }

        $columns = '`store_id`, `language_id`, `query`, `keyword`';
        $values  = "'" . (int) $store_id . "', '" . (int) $language_id . "', '" . $this->db->escape($new_query) . "', '" . $this->db->escape($seo['keyword']) . "'";

        // Keep the old keyword unless it has since been claimed by another record.
        $conflict = $this->db->query(
            "SELECT 1 FROM `" . DB_PREFIX . $table . "`
             WHERE `keyword` = '" . $this->db->escape($seo['keyword']) . "'
               AND `store_id` = '" . (int) $store_id . "'
               AND `language_id` = '" . (int) $language_id . "'
             LIMIT 1"
        );

        if (!$conflict->num_rows) {
            $this->db->query(
                "INSERT INTO `" . DB_PREFIX . $table . "` (" . $columns . ") VALUES (" . $values . ")"
            );
        }
    }

    private function repairCategoryPath(int $category_id): void
    {
        // Best-effort: ensure the category has at least its own path row so it
        // is listed as a root category. The administrator can re-parent it.
        $exists = $this->db->query(
            "SELECT 1 FROM `" . DB_PREFIX . "category_path`
             WHERE category_id = '" . (int) $category_id . "' AND path_id = '" . (int) $category_id . "'
             LIMIT 1"
        );

        if (!$exists->num_rows) {
            $this->db->query(
                "INSERT IGNORE INTO `" . DB_PREFIX . "category_path`
                 SET category_id = '" . (int) $category_id . "', path_id = '" . (int) $category_id . "', level = 0"
            );
        }
    }

    private function resolveDescriptionName(array $descriptor, array $descriptions): string
    {
        if ($descriptor['description'] === null || empty($descriptions)) {
            return '';
        }

        $name_col = $descriptor['description']['name'];

        foreach ($descriptions as $row) {
            if (!empty($row[$name_col])) {
                return $row[$name_col];
            }
        }

        return '';
    }
}