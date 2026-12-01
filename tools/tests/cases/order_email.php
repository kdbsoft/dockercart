<?php
/**
 * Placeholder buyer e-mails (checkout generates `localhost_<ts>@localhost` when
 * the buyer gave no address; local/demo accounts use `*.local`).
 *
 * They are not a real contact, so they must not be printed on an invoice or an
 * order print, must show as a dash in the buyer card — and changing one
 * placeholder for another must not reissue the invoice either.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Order\Email;

if (!class_exists('ModelSaleOrder', false)) {
	require_once DIR_APPLICATION . 'model/sale/order.php';
}

/**
 * ModelSaleOrder wired to a FakeDb with the three queries the invoice
 * fingerprint consumes queued: products, their options, totals.
 *
 * @param array<int, array<string, mixed>> $products
 * @param array<int, array<string, mixed>> $totals
 */
function order_email_fingerprint(string $email, array $products = [], array $totals = []): string {
	$db = new FakeDb();
	$db->pushResult($products ?: [[
		'order_product_id' => 1,
		'product_id'       => 10,
		'name'             => 'Lamp',
		'model'            => 'LAMP',
		'quantity'         => 1,
		'price'            => '100.0000',
		'tax'              => '0.0000',
		'total'            => '100.0000',
	]]);
	$db->pushResult([]);
	$db->pushResult($totals ?: [['code' => 'total', 'title' => 'Total', 'value' => '100.0000']]);

	$registry = new \Registry();
	$registry->set('db', $db);

	$model = new ModelSaleOrder($registry);

	return $model->getInvoiceFingerprint(42, [
		'firstname' => 'Jane',
		'lastname'  => 'Buyer',
		'email'     => $email,
		'telephone' => '+380501112233',
		'currency_code'  => 'UAH',
		'currency_value' => '1.00000000',
	]);
}

return [
	'email: the generated checkout placeholder is not a real address' => static function (): void {
		Assert::true(Email::isPlaceholder('localhost_1699999999@localhost'));
		Assert::true(Email::isPlaceholder('buyer@localhost'));
		Assert::true(Email::isPlaceholder('buyer@LOCALHOST'));
		Assert::true(Email::isPlaceholder('buyer@mail.localhost'));
		Assert::true(Email::isPlaceholder('root@localhost.localdomain'));
		Assert::same('', Email::display('localhost_1699999999@localhost'));
	},

	'email: local/demo domains are not real addresses either' => static function (): void {
		Assert::true(Email::isPlaceholder('vip@demo.local'));
		Assert::true(Email::isPlaceholder('buyer@local'));
	},

	'email: empty and malformed values are not displayable' => static function (): void {
		Assert::true(Email::isPlaceholder(''));
		Assert::true(Email::isPlaceholder('   '));
		Assert::true(Email::isPlaceholder('not-an-email'));
		Assert::true(Email::isPlaceholder('buyer@'));
		Assert::same('', Email::display(''));
	},

	'email: a real address stays untouched' => static function (): void {
		Assert::false(Email::isPlaceholder('buyer@example.com'));
		Assert::false(Email::isPlaceholder('buyer@localhost.com'));
		Assert::false(Email::isPlaceholder('buyer@shop.example.ua'));
		Assert::same('buyer@example.com', Email::display(' buyer@example.com '));
	},

	'email: swapping one placeholder for another does not reissue the invoice' => static function (): void {
		Assert::same(
			order_email_fingerprint('localhost_1@localhost'),
			order_email_fingerprint('localhost_2@localhost')
		);
		Assert::same(
			order_email_fingerprint('localhost_1@localhost'),
			order_email_fingerprint('vip@demo.local')
		);
	},

	'email: replacing a placeholder with a real address does reissue the invoice' => static function (): void {
		Assert::notSame(
			order_email_fingerprint('localhost_1@localhost'),
			order_email_fingerprint('buyer@example.com')
		);
	},

	'email: the buyer card shows a dash and no copy button for placeholders' => static function (): void {
		$template = repo_file('upload/admin/view/template/sale/order_detail.twig');

		Assert::contains('{{ email_display }}', $template);
		Assert::contains('{% if not email_copyable %} data-masked="1"{% endif %}', $template);
		Assert::contains('{% if email_copyable %}<a href="#" class="dc-copy-btn"', $template);
	},

	'email: invoice and order print omit a hidden address entirely' => static function (): void {
		Assert::contains('{% if order.email %}{{ order.email }}<br>{% endif %}', repo_file('upload/admin/view/template/sale/order_invoice.twig'));
		Assert::contains('{% if order.email %}{{ order.email }}<br>{% endif %}', repo_file('upload/admin/view/template/sale/order_detail_print.twig'));
	},

	'email: the admin controller hides it in documents and the buyer card' => static function (): void {
		$controller = repo_file('upload/admin/controller/sale/order_detail.php');

		Assert::contains('$data[\'email_display\'] = $display_email', $controller);
		Assert::contains("\$data['email'] = \\Dockercart\\Order\\Email::display((string)\$order_info['email']);", $controller);
	},
];
