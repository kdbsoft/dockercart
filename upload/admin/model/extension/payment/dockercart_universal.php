<?php
/**
 * DockerCart Universal Payment Model (Admin)
 * Handles CRUD operations for payment methods with database storage.
 *
 * @package    DockerCart
 * @author     DockerCart Official
 * @copyright  2024-2026 DockerCart
 * @license    MIT
 */
class ModelExtensionPaymentDockercartUniversal extends Model {
    /**
     * Ensure schema updates for existing installations.
     */
    public function __construct($registry) {
        parent::__construct($registry);

        $this->ensureShippingMethodsColumn();
        $this->ensureReserveMinutesColumn();
        $this->ensureOnlineColumn();
    }

    /**
     * Install database tables
     */
    public function install() {
        // Main payment methods table
        $this->db->query("
            CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "dockercart_universal_payment` (
                `method_id` INT(11) NOT NULL AUTO_INCREMENT,
                `geo_zone_id` INT(11) NOT NULL DEFAULT '0',
                `min_total` DECIMAL(15,4) DEFAULT NULL,
                `max_total` DECIMAL(15,4) DEFAULT NULL,
                `shipping_methods` TEXT DEFAULT NULL,
                `status` TINYINT(1) NOT NULL DEFAULT '1',
                `is_online` TINYINT(1) NOT NULL DEFAULT '0',
                `sort_order` INT(3) NOT NULL DEFAULT '0',
                `reserve_minutes` INT(11) NULL DEFAULT NULL,
                `date_added` DATETIME NOT NULL,
                `date_modified` DATETIME NOT NULL,
                PRIMARY KEY (`method_id`),
                KEY `idx_status` (`status`),
                KEY `idx_geo_zone` (`geo_zone_id`),
                KEY `idx_sort_order` (`sort_order`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // Method descriptions (multilingual)
        $this->db->query("
            CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "dockercart_universal_payment_description` (
                `method_id` INT(11) NOT NULL,
                `language_id` INT(11) NOT NULL,
                `name` VARCHAR(255) NOT NULL,
                `description` TEXT,
                PRIMARY KEY (`method_id`, `language_id`),
                KEY `idx_language` (`language_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
    }

    /**
     * Uninstall database tables
     */
    public function uninstall() {
        $this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "dockercart_universal_payment_description`");
        $this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "dockercart_universal_payment`");
    }

    /**
     * Add a new payment method
     */
    public function addMethod(array $data): int {
        $shipping_methods = $this->normalizeShippingMethods($data['shipping_methods'] ?? []);

        $this->db->query("
            INSERT INTO `" . DB_PREFIX . "dockercart_universal_payment` SET
            `geo_zone_id` = '" . (int)($data['geo_zone_id'] ?? 0) . "',
            `min_total` = " . ($data['min_total'] !== '' ? "'" . (float)$data['min_total'] . "'" : "NULL") . ",
            `max_total` = " . ($data['max_total'] !== '' ? "'" . (float)$data['max_total'] . "'" : "NULL") . ",
            `shipping_methods` = " . (!empty($shipping_methods) ? "'" . $this->db->escape(json_encode($shipping_methods)) . "'" : "NULL") . ",
            `reserve_minutes` = " . (isset($data['reserve_minutes']) && $data['reserve_minutes'] !== '' ? "'" . (int)$data['reserve_minutes'] . "'" : "NULL") . ",
            `status` = '" . (int)($data['status'] ?? 1) . "',
            `is_online` = '" . (!empty($data['is_online']) ? 1 : 0) . "',
            `sort_order` = '" . (int)($data['sort_order'] ?? 0) . "',
            `date_added` = NOW(),
            `date_modified` = NOW()
        ");

        $method_id = $this->db->getLastId();

        // Add descriptions for each language
        if (!empty($data['method_description'])) {
            foreach ($data['method_description'] as $language_id => $value) {
                $this->db->query("
                    INSERT INTO `" . DB_PREFIX . "dockercart_universal_payment_description` SET
                    `method_id` = '" . (int)$method_id . "',
                    `language_id` = '" . (int)$language_id . "',
                    `name` = '" . $this->db->escape($value['name'] ?? '') . "',
                    `description` = '" . $this->db->escape($value['description'] ?? '') . "'
                ");
            }
        }

        return $method_id;
    }

    /**
     * Edit existing payment method
     */
    public function editMethod(int $method_id, array $data): void {
        $shipping_methods = $this->normalizeShippingMethods($data['shipping_methods'] ?? []);

        $this->db->query("
            UPDATE `" . DB_PREFIX . "dockercart_universal_payment` SET
            `geo_zone_id` = '" . (int)($data['geo_zone_id'] ?? 0) . "',
            `min_total` = " . ($data['min_total'] !== '' ? "'" . (float)$data['min_total'] . "'" : "NULL") . ",
            `max_total` = " . ($data['max_total'] !== '' ? "'" . (float)$data['max_total'] . "'" : "NULL") . ",
            `shipping_methods` = " . (!empty($shipping_methods) ? "'" . $this->db->escape(json_encode($shipping_methods)) . "'" : "NULL") . ",
            `reserve_minutes` = " . (isset($data['reserve_minutes']) && $data['reserve_minutes'] !== '' ? "'" . (int)$data['reserve_minutes'] . "'" : "NULL") . ",
            `status` = '" . (int)($data['status'] ?? 1) . "',
            `is_online` = '" . (!empty($data['is_online']) ? 1 : 0) . "',
            `sort_order` = '" . (int)($data['sort_order'] ?? 0) . "',
            `date_modified` = NOW()
            WHERE `method_id` = '" . (int)$method_id . "'
        ");

        // Update descriptions
        $this->db->query("DELETE FROM `" . DB_PREFIX . "dockercart_universal_payment_description` WHERE `method_id` = '" . (int)$method_id . "'");

        if (!empty($data['method_description'])) {
            foreach ($data['method_description'] as $language_id => $value) {
                $this->db->query("
                    INSERT INTO `" . DB_PREFIX . "dockercart_universal_payment_description` SET
                    `method_id` = '" . (int)$method_id . "',
                    `language_id` = '" . (int)$language_id . "',
                    `name` = '" . $this->db->escape($value['name'] ?? '') . "',
                    `description` = '" . $this->db->escape($value['description'] ?? '') . "'
                ");
            }
        }
    }

    /**
     * Delete payment method
     */
    public function deleteMethod(int $method_id): void {
        $this->db->query("DELETE FROM `" . DB_PREFIX . "dockercart_universal_payment` WHERE `method_id` = '" . (int)$method_id . "'");
        $this->db->query("DELETE FROM `" . DB_PREFIX . "dockercart_universal_payment_description` WHERE `method_id` = '" . (int)$method_id . "'");
    }

    /**
     * Get single payment method
     */
    public function getMethod(int $method_id): ?array {
        $query = $this->db->query("
            SELECT * FROM `" . DB_PREFIX . "dockercart_universal_payment`
            WHERE `method_id` = '" . (int)$method_id . "'
        ");

        return $query->num_rows ? $query->row : null;
    }

    /**
     * Checkout methods for the order editor / display overrides / order localizer.
     *
     * @return array<int, array{code: string, title: string, description: string}>
     */
    public function getCheckoutMethods(int $language_id = 0): array {
        $language_id = $language_id > 0 ? $language_id : (int)$this->config->get('config_language_id');

        $query = $this->db->query("SELECT m.method_id, md.name, md.description FROM `" . DB_PREFIX . "dockercart_universal_payment` m LEFT JOIN `" . DB_PREFIX . "dockercart_universal_payment_description` md ON (m.method_id = md.method_id AND md.language_id = '" . (int)$language_id . "') ORDER BY m.sort_order ASC, m.method_id ASC");

        $methods = [];

        foreach ($query->rows as $row) {
            $methods[] = [
                'code'        => 'dockercart_universal.dockercart_universal_' . (int)$row['method_id'],
                'title'       => (string)($row['name'] ?? ''),
                'description' => (string)($row['description'] ?? ''),
            ];
        }

        return $methods;
    }

    /**
     * Get methods with optional pagination.
     */
    public function getMethods(array $data = []): array {
        $sql = "
            SELECT m.*, md.name, md.description
            FROM `" . DB_PREFIX . "dockercart_universal_payment` m
            LEFT JOIN `" . DB_PREFIX . "dockercart_universal_payment_description` md
                ON (m.method_id = md.method_id AND md.language_id = '" . (int)$this->config->get('config_language_id') . "')
        ";

        $sql .= " ORDER BY m.sort_order ASC, m.method_id ASC";

        if (isset($data['start']) || isset($data['limit'])) {
            if ($data['start'] < 0) {
                $data['start'] = 0;
            }

            if ($data['limit'] < 1) {
                $data['limit'] = 20;
            }

            $sql .= " LIMIT " . (int)$data['start'] . "," . (int)$data['limit'];
        }

        $query = $this->db->query($sql);

        return $query->rows;
    }

    /**
     * Get method descriptions for all languages
     */
    public function getMethodDescriptions(int $method_id): array {
        $method_description_data = [];

        $query = $this->db->query("
            SELECT * FROM `" . DB_PREFIX . "dockercart_universal_payment_description`
            WHERE `method_id` = '" . (int)$method_id . "'
        ");

        foreach ($query->rows as $result) {
            $method_description_data[$result['language_id']] = [
                'name'        => $result['name'],
                'description' => $result['description']
            ];
        }

        return $method_description_data;
    }

    /**
     * Get total count of payment methods
     */
    public function getTotalMethods(): int {
        $query = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "dockercart_universal_payment`");

        return (int)$query->row['total'];
    }

    /**
     * Ensure shipping_methods column exists for old installations.
     */
    protected function ensureShippingMethodsColumn(): void {
        $table = DB_PREFIX . 'dockercart_universal_payment';

        $check = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape($table) . "'");

        if (!$check->num_rows) {
            return;
        }

        $column = $this->db->query("SHOW COLUMNS FROM `" . $this->db->escape($table) . "` LIKE 'shipping_methods'");

        if (!$column->num_rows) {
            $this->db->query("ALTER TABLE `" . $this->db->escape($table) . "` ADD `shipping_methods` TEXT NULL AFTER `max_total`");
        }
    }

    /**
     * Ensure reserve_minutes column exists for old installations.
     */
    protected function ensureReserveMinutesColumn(): void {
        $table = DB_PREFIX . 'dockercart_universal_payment';

        $check = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape($table) . "'");

        if (!$check->num_rows) {
            return;
        }

        $column = $this->db->query("SHOW COLUMNS FROM `" . $this->db->escape($table) . "` LIKE 'reserve_minutes'");

        if (!$column->num_rows) {
            $this->db->query("ALTER TABLE `" . $this->db->escape($table) . "` ADD `reserve_minutes` INT(11) NULL DEFAULT NULL AFTER `sort_order`");
        }
    }

    /**
     * Ensure is_online column exists for old installations.
     */
    protected function ensureOnlineColumn(): void {
        $table = DB_PREFIX . 'dockercart_universal_payment';

        $check = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape($table) . "'");

        if (!$check->num_rows) {
            return;
        }

        $column = $this->db->query("SHOW COLUMNS FROM `" . $this->db->escape($table) . "` LIKE 'is_online'");

        if (!$column->num_rows) {
            $this->db->query("ALTER TABLE `" . $this->db->escape($table) . "` ADD `is_online` TINYINT(1) NOT NULL DEFAULT '0' AFTER `status`");
        }
    }

    /**
     * Normalize allowed shipping methods list from form input.
     */
    protected function normalizeShippingMethods($shipping_methods): array {
        if (!is_array($shipping_methods)) {
            return [];
        }

        $normalized = [];

        foreach ($shipping_methods as $method_code) {
            $method_code = trim((string)$method_code);

            if ($method_code === '') {
                continue;
            }

            $normalized[$method_code] = $method_code;
        }

        return array_values($normalized);
    }
}
