<?php
/**
 * Clean seed mode: demo information pages must not survive.
 *
 * DOCKERCART_SEED_MODE=clean seeds init.sql and then runs clean_demo.sql. The
 * information pages (About Us, Delivery, Payment, Privacy Policy, Terms &
 * Conditions) are demo content with demo copy and owned Page Builder landings;
 * leaving them behind makes a "clean" store open with the demo pages. Their SEO
 * URLs, owned landings and the store settings that point at them must be
 * removed/reset too — a dangling config_checkout_id hides the agree checkbox
 * while checkout validation still requires it, blocking every order.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

return [
	'clean_demo.sql: removes demo information pages and their related rows' => static function (): void {
		$sql = repo_file('docker/mysql/clean_demo.sql');

		foreach (['oc_information', 'oc_information_description', 'oc_information_to_layout', 'oc_information_to_store'] as $table) {
			Assert::contains('DELETE FROM `' . $table . '`;', $sql, 'clean mode must delete ' . $table);
		}

		Assert::contains(
			'DELETE FROM `oc_landing` WHERE `information_id` IS NOT NULL;',
			$sql,
			'owned builder landings must be removed with their information page'
		);

		foreach (['oc_landing_block_description', 'oc_landing_block', 'oc_landing_description'] as $table) {
			Assert::contains('DELETE FROM `' . $table . '` WHERE ', $sql, 'owned landing children must not be left orphaned (' . $table . ')');
		}

		Assert::contains("OR `query` LIKE 'information_id=%'", $sql, 'SEO URLs of deleted information pages must be removed');
		Assert::notContains("LIKE 'information/%'", $sql, 'the built-in contact/sitemap routes keep their SEO URLs');
	},

	'clean_demo.sql: resets settings that referenced demo information pages' => static function (): void {
		$sql = repo_file('docker/mysql/clean_demo.sql');

		Assert::contains("UPDATE `oc_setting` SET `value` = '0'", $sql, 'dangling page ids must be reset to none');
		Assert::contains(
			"WHERE `key` IN ('config_account_id', 'config_checkout_id', 'config_affiliate_id', 'config_return_id')",
			$sql,
			'every agreement-page link must be reset, especially config_checkout_id which would block checkout'
		);
	},

	'clean_demo.sql: resets the information auto-increment' => static function (): void {
		$sql = repo_file('docker/mysql/clean_demo.sql');

		Assert::contains('ALTER TABLE `oc_information` AUTO_INCREMENT = 1;', $sql, 'a clean store starts its first information page at 1');
	},

	'clean_demo.sql: keeps configured payment and shipping methods' => static function (): void {
		$sql = repo_file('docker/mysql/clean_demo.sql');

		foreach ([
			'oc_dockercart_universal_payment',
			'oc_dockercart_universal_payment_description',
			'oc_dockercart_universal_shipping',
			'oc_dockercart_universal_shipping_description',
		] as $table) {
			Assert::notContains('DELETE FROM `' . $table . '`;', $sql, 'clean mode must keep ' . $table);
			Assert::notContains('ALTER TABLE `' . $table . '` AUTO_INCREMENT = 1;', $sql, 'clean mode must not reset the ' . $table . ' counter while keeping its rows');
		}
	},
];
