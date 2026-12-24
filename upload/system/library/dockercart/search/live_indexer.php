<?php
/**
 * Live Manticore index updates for storefront events (orders, customers).
 *
 * The admin model owns the full reindex and its document shapes
 * (tools/tests/cases/search_index_fields.php pins those `$doc` keys). The
 * catalog application cannot load that model (same class name as the catalog
 * search model), so the storefront listeners build the same order/customer
 * documents here. Failures are swallowed by the callers: a search index
 * problem must never block checkout or registration.
 *
 * @package    DockerCart
 * @subpackage Library
 * @author     DockerCart Official
 * @copyright  2026 DockerCart
 * @license    MIT
 */

declare(strict_types=1);

namespace Dockercart\Search;

use Dockercart\ManticoreClient;

class LiveIndexer {
    /** @var \Config */
    private $config;

    /** @var \DB */
    private $db;

    /** @var ManticoreClient|null */
    private $manticore;

    public function __construct($registry) {
        $this->config = $registry->get('config');
        $this->db = $registry->get('db');
    }

    private function getManticore(): ManticoreClient {
        if (!$this->manticore) {
            $host = $this->config->get('module_dockercart_search_host') ?: 'manticore';
            $port = $this->config->get('module_dockercart_search_port') ?: 9306;

            $this->manticore = new ManticoreClient($host, $port);
        }

        return $this->manticore;
    }

    public function indexOrder($order_id): bool {
        $query = $this->db->query("
            SELECT o.*, os.name AS order_status_name
            FROM " . DB_PREFIX . "order o
            LEFT JOIN " . DB_PREFIX . "order_status os ON (o.order_status_id = os.order_status_id AND os.language_id = o.language_id)
            WHERE o.order_id = '" . (int)$order_id . "'
        ");

        if (!$query->num_rows) {
            return true;
        }

        $order = $query->row;

        $doc = [
            'id' => (int)$order_id,
            'order_number' => (string)$order_id,
            'store_id' => (int)$order['store_id'],
            'customer_id' => (int)$order['customer_id'],
            'customer_group_id' => (int)$order['customer_group_id'],
            'order_status_id' => (int)$order['order_status_id'],
            'total' => (float)$order['total'],
            'currency_code' => $order['currency_code'],
            'order_status_name' => $order['order_status_name'] ?? '',
            'language_id' => (int)$order['language_id'],
            'date_added' => strtotime($order['date_added']),
            'date_modified' => strtotime($order['date_modified']),
            'firstname' => $order['firstname'],
            'lastname' => $order['lastname'],
            'email' => $order['email'],
            'telephone' => $order['telephone'],
            'payment_firstname' => $order['payment_firstname'],
            'payment_lastname' => $order['payment_lastname'],
            'payment_company' => $order['payment_company'],
            'payment_address_1' => $order['payment_address_1'],
            'payment_address_2' => $order['payment_address_2'],
            'payment_city' => $order['payment_city'],
            'payment_postcode' => $order['payment_postcode'],
            'payment_country' => $order['payment_country'],
            'payment_zone' => $order['payment_zone'],
            'shipping_firstname' => $order['shipping_firstname'],
            'shipping_lastname' => $order['shipping_lastname'],
            'shipping_company' => $order['shipping_company'],
            'shipping_address_1' => $order['shipping_address_1'],
            'shipping_address_2' => $order['shipping_address_2'],
            'shipping_city' => $order['shipping_city'],
            'shipping_postcode' => $order['shipping_postcode'],
            'shipping_country' => $order['shipping_country'],
            'shipping_zone' => $order['shipping_zone'],
            'comment' => $order['comment'],
            'tracking_number' => $order['tracking_number'] ?? '',
        ];

        return $this->getManticore()->replace('orders', $doc);
    }

    public function deleteOrder($order_id): bool {
        return $this->getManticore()->delete('orders', (int)$order_id);
    }

    public function indexCustomer($customer_id): bool {
        $query = $this->db->query("
            SELECT c.*, cgd.name AS customer_group_name
            FROM " . DB_PREFIX . "customer c
            LEFT JOIN " . DB_PREFIX . "customer_group_description cgd ON (c.customer_group_id = cgd.customer_group_id AND cgd.language_id = '" . (int)$this->config->get('config_language_id') . "')
            WHERE c.customer_id = '" . (int)$customer_id . "'
        ");

        if (!$query->num_rows) {
            return true;
        }

        $customer = $query->row;

        $doc = [
            'id' => (int)$customer_id,
            'store_id' => (int)$customer['store_id'],
            'customer_group_id' => (int)$customer['customer_group_id'],
            'status' => (int)$customer['status'],
            'customer_group_name' => $customer['customer_group_name'] ?? '',
            'language_id' => (int)$customer['language_id'],
            'date_added' => strtotime($customer['date_added']),
            'firstname' => $customer['firstname'],
            'lastname' => $customer['lastname'],
            'email' => $customer['email'],
            'telephone' => $customer['telephone'],
            'company' => $customer['company'] ?? '',
        ];

        return $this->getManticore()->replace('customers', $doc);
    }

    public function deleteCustomer($customer_id): bool {
        return $this->getManticore()->delete('customers', (int)$customer_id);
    }
}
