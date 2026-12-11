<?php
/**
 * Account returns page toggle (`config_account_return_status`,
 * Settings -> Store -> Option -> Returns).
 *
 * The returns page is core OpenCart with no module switch of its own, so the
 * toggle is a `config_*` setting like `config_account_download_status` /
 * `config_wishlist_status`. The contract pinned here:
 *
 *  - it defaults ON (the 20261218 migration seeds `1`; a missing key is
 *    treated as on — existing stores must not lose the page);
 *  - the admin form exists in BOTH setting screens (main + per-store) with
 *    the hidden-0 pattern, because `editSetting('config', …)` rebuilds the
 *    whole code from POST and a missing field would silently drop the key;
 *  - the toggle lives in the Returns section, next to `config_return_id`
 *    and `config_return_status_id` (a different key — the default status
 *    of a return request, which stays editable);
 *  - when off, the catalog controller blocks every action (list, details,
 *    form, success) — hiding links alone is not enough, a direct URL or a
 *    forged POST must not reach the page;
 *  - every customer surface is gated: account menu, footer, account
 *    module, the per-product return link in the order, and the return
 *    badges on the order pages (their lookups are skipped too);
 *  - the customer store-API follows the page: returns list/details/create
 *    and the return meta dictionaries answer 404 when off;
 *  - the panel is a staff tool, not a customer surface: `sale/return` and
 *    the admin API keep working either way, and stored returns are never
 *    touched by the toggle.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

return array(
	'the migration seeds the toggle on, idempotently' => static function (): void {
		$migration = repo_file('docker/mysql/migrations/20261218_account_return_status.sql');

		Assert::contains("'config_account_return_status', '1'", $migration, 'seeded on');
		Assert::contains('WHERE NOT EXISTS', $migration, 'the seed is re-runnable');
		Assert::same(1, substr_count($migration, "`key` = 'config_account_return_status'"), 'one guarded insert');
	},

	'both admin setting screens carry the toggle in the Returns section' => static function (): void {
		foreach (array('setting', 'store') as $controller) {
			$source = repo_file('upload/admin/controller/setting/' . $controller . '.php');

			Assert::contains("\$this->request->post['config_account_return_status']", $source, $controller . ': reads POST');
			Assert::contains('$account_return_status === null ? 1', $source, $controller . ': defaults to on before the migration');
		}

		foreach (array('setting/setting.twig', 'setting/store_form.twig') as $template) {
			$source = repo_file('upload/admin/view/template/' . $template);

			Assert::contains('<input type="hidden" name="config_account_return_status" value="0" />', $source, $template . ': hidden 0');
			Assert::contains('name="config_account_return_status" value="1"', $source, $template . ': checkbox');

			// Inside the Returns section, before the terms/status selects —
			// not a stray field elsewhere on the Option tab.
			$section_at = strpos($source, '{{ text_return }}');
			$field_at = strpos($source, 'name="config_account_return_status"');
			$terms_at = strpos($source, 'name="config_return_id"');

			Assert::true($section_at !== false && $field_at !== false && $terms_at !== false && $section_at < $field_at && $field_at < $terms_at, $template . ': toggle sits in the Returns section');
		}

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			foreach (array('setting', 'store') as $screen) {
				$source = repo_file('upload/admin/language/' . $locale . '/setting/' . $screen . '.php');

				Assert::contains("\$_['entry_account_return_status']", $source, $locale . '/' . $screen . ': entry label');
				Assert::contains("\$_['help_account_return_status']", $source, $locale . '/' . $screen . ': help label');
			}
		}
	},

	'the catalog returns controller blocks every action when switched off' => static function (): void {
		$source = repo_file('upload/catalog/controller/account/return.php');

		Assert::contains("\$this->config->get('config_account_return_status')", $source, 'reads the toggle');
		Assert::same(4, substr_count($source, 'if (!$this->returnEnabled())'), 'index, info, add and success are all gated');

		// The gate must sit before the first write in add(): the toggle is a
		// shopfront switch, never a data operation — a forged POST to the
		// form action must not create a return.
		$add_at = strpos($source, 'public function add()');
		$gate_at = strpos($source, 'if (!$this->returnEnabled())', $add_at);
		$write_at = strpos($source, 'addReturn(', $add_at);

		Assert::true($gate_at !== false && $write_at !== false && $gate_at < $write_at, 'the add() gate precedes the write');
	},

	'every catalog surface is gated on the toggle' => static function (): void {
		$menu = repo_file('upload/catalog/controller/common/account_menu.php');
		Assert::contains("'status' => \$return_enabled ? 1 : 0", $menu, 'account menu entry carries the status flag');
		Assert::contains("\$this->config->get('config_account_return_status')", $menu, 'account menu reads the toggle');

		$footer = repo_file('upload/catalog/controller/common/footer.php');
		Assert::contains("\$data['account_return_status']", $footer, 'footer passes the flag');
		Assert::contains("\$data['account_return_status'] ? \$this->url->link('account/return/add'", $footer, 'footer link is empty when off');

		$theme = 'upload/catalog/view/theme/dockercart/template/';
		Assert::contains('account_return_status|default(1)', repo_file($theme . 'common/footer.twig'), 'footer return link');
		Assert::contains('account_return_status|default(1)', repo_file($theme . 'extension/module/account.twig'), 'account module return link');

		$module = repo_file('upload/catalog/controller/extension/module/account.php');
		Assert::contains("\$data['account_return_status']", $module, 'account module passes the flag');
	},

	'the order pages hide the return link and badges when switched off' => static function (): void {
		$source = repo_file('upload/catalog/controller/account/order.php');

		Assert::contains("\$this->config->get('config_account_return_status')", $source, 'reads the toggle');
		Assert::contains("\$order_ids && \$this->accountReturnEnabled()) ? \$this->model_account_order->getReturnStatusByOrderIds", $source, 'list lookup is skipped when off');
		Assert::contains("'return'   => \$return_enabled ? \$this->url->link('account/return/add'", $source, 'per-product return link is empty when off');

		$theme = 'upload/catalog/view/theme/dockercart/template/account/';
		Assert::contains('account_return_status|default(1)', repo_file($theme . 'order_list.twig'), 'order list badge');
		Assert::contains('account_return_status|default(1)', repo_file($theme . 'order_info.twig'), 'order details badge');
		Assert::contains('{% if product.return %}', repo_file($theme . 'order_info.twig'), 'order details return button');
	},

	'the customer store-API returns endpoints answer 404 when switched off' => static function (): void {
		$source = repo_file('upload/admin/controller/store_api/returns.php');

		Assert::contains("\$this->config->get('config_account_return_status')", $source, 'reads the toggle');
		Assert::same(3, substr_count($source, '$this->assertReturnsEnabled();'), 'index, get and add are all gated');
		Assert::contains('throw new HttpException(Error::NOT_FOUND)', $source, 'a disabled page looks like a missing feature');

		// The gate must sit before the write in add().
		$add_at = strpos($source, 'public function add()');
		$gate_at = strpos($source, '$this->assertReturnsEnabled();', $add_at);
		$write_at = strpos($source, 'addReturn(', $add_at);

		Assert::true($gate_at !== false && $write_at !== false && $gate_at < $write_at, 'the add() gate precedes the write');

		$meta = repo_file('upload/admin/controller/store_api/meta.php');
		Assert::same(2, substr_count($meta, '$this->assertReturnsEnabled();'), 'return-reasons and return-actions are gated');
		Assert::contains('Error::NOT_FOUND', $meta, 'meta dictionaries answer 404 too');
	},

	'the panel keeps processing returns either way' => static function (): void {
		// Staff side is not a customer surface: the toggle must not leak
		// into the admin controllers (a panel that cannot complete a
		// return created before the switch-off would strand the money).
		foreach (array(
			'upload/admin/controller/sale/return.php',
			'upload/admin/controller/api/sale/returns.php',
		) as $controller) {
			$source = repo_file($controller);

			Assert::notContains('config_account_return_status', $source, $controller . ': panel untouched');
		}
	},
);
