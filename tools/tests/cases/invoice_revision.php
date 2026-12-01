<?php
/**
 * Invoice revisions: visible numbering (`DC-2` -> `DC-2/2`) and the content
 * fingerprint that decides when a new revision has to be issued.
 *
 * The fingerprint is the contract behind "an invoice must not change silently":
 * it has to react to everything the PDF prints (line items, options, totals,
 * addresses, methods, comment, currency) and to nothing else — a payment, a
 * status change or a seller-settings edit must not reissue issued invoices.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Invoice\Revision;

if (!class_exists('ModelSaleOrder', false)) {
	require_once DIR_APPLICATION . 'model/sale/order.php';
}

/**
 * ModelSaleOrder wired to a FakeDb, with the three queries the fingerprint
 * consumes already queued: order products, their options, order totals.
 *
 * @param array<int, array<string, mixed>> $products
 * @param array<int, array<string, mixed>> $options
 * @param array<int, array<string, mixed>> $totals
 */
function invoice_revision_model(array $products, array $options = [], array $totals = []): ModelSaleOrder {
	$db = new FakeDb();
	$db->pushResult($products);
	$db->pushResult($options);
	$db->pushResult($totals);

	$registry = new \Registry();
	$registry->set('db', $db);

	return new ModelSaleOrder($registry);
}

/**
 * @param array<string, mixed> $override
 *
 * @return array<string, mixed>
 */
function invoice_revision_order(array $override = []): array {
	return array_merge([
		'firstname'            => 'Jane',
		'lastname'             => 'Buyer',
		'email'                => 'jane@example.com',
		'telephone'            => '+380501112233',
		'payment_firstname'    => 'Jane',
		'payment_lastname'     => 'Buyer',
		'payment_company'      => 'ACME',
		'payment_address_1'    => '1 Main St',
		'payment_address_2'    => '',
		'payment_city'         => 'Kyiv',
		'payment_postcode'     => '01001',
		'payment_zone'         => 'Kyiv',
		'payment_zone_code'    => 'KV',
		'payment_country'      => 'Ukraine',
		'payment_custom_field' => '[]',
		'shipping_firstname'   => 'Jane',
		'shipping_lastname'    => 'Buyer',
		'shipping_address_1'   => '1 Main St',
		'shipping_city'        => 'Kyiv',
		'shipping_country'     => 'Ukraine',
		'payment_code'         => 'bank_transfer',
		'payment_method'       => 'Bank transfer',
		'shipping_code'        => 'flat.flat',
		'shipping_method'      => 'Flat rate',
		'tracking_number'      => '',
		'comment'              => 'Please call before delivery',
		'currency_code'        => 'UAH',
		'currency_value'       => '1.00000000',
		'order_currency_code'  => 'UAH',
		'order_currency_value' => '1.00000000',
		// Never part of the printed invoice content:
		'order_status_id'      => '1',
		'paid_amount'          => '0.0000',
	], $override);
}

/**
 * @return array<int, array<string, mixed>>
 */
function invoice_revision_products(): array {
	return [
		[
			'order_product_id' => 91,
			'product_id'       => 5012,
			'name'             => 'Desk lamp',
			'model'            => 'LAMP-01',
			'quantity'         => 2,
			'price'            => '125.0000',
			'tax'              => '0.0000',
			'total'            => '250.0000',
		],
	];
}

/**
 * @return array<int, array<string, mixed>>
 */
function invoice_revision_options(): array {
	return [
		['order_product_id' => 91, 'name' => 'Color', 'value' => 'Black', 'type' => 'radio'],
	];
}

/**
 * @return array<int, array<string, mixed>>
 */
function invoice_revision_totals(): array {
	return [
		['code' => 'sub_total', 'title' => 'Sub-Total', 'value' => '250.0000'],
		['code' => 'shipping', 'title' => 'Flat rate', 'value' => '50.0000'],
		['code' => 'total', 'title' => 'Total', 'value' => '300.0000'],
	];
}

/**
 * @param array<string, mixed>             $order
 * @param array<int, array<string, mixed>> $products
 * @param array<int, array<string, mixed>> $options
 * @param array<int, array<string, mixed>> $totals
 */
function invoice_revision_fingerprint(array $order, array $products = [], array $options = [], array $totals = []): string {
	$model = invoice_revision_model(
		$products ?: invoice_revision_products(),
		$options ?: invoice_revision_options(),
		$totals ?: invoice_revision_totals()
	);

	return $model->getInvoiceFingerprint(1234, $order);
}

return [
	'revision number: first revision keeps the base number' => static function (): void {
		Assert::same('DC-2', Revision::number('DC-2', 1));
	},

	'revision number: reissues get a slash suffix' => static function (): void {
		Assert::same('DC-2/2', Revision::number('DC-2', 2));
		Assert::same('DC-2/3', Revision::number('DC-2', 3));
		Assert::same('DC-2/12', Revision::number('DC-2', 12));
	},

	'revision number: invalid revisions collapse to the first one' => static function (): void {
		Assert::same('DC-2', Revision::number('DC-2', 0));
		Assert::same('DC-2', Revision::number('DC-2', -5));
		Assert::same('DC-2', Revision::number('  DC-2  ', 1));
	},

	'revision number: without a base number nothing is invented' => static function (): void {
		Assert::same('', Revision::number('', 1));
		Assert::same('', Revision::number('', 4));
	},

	'fingerprint: canonicalises map key order' => static function (): void {
		Assert::same(
			Revision::fingerprint(['b' => ['y' => '2', 'x' => '1'], 'a' => '0']),
			Revision::fingerprint(['a' => '0', 'b' => ['x' => '1', 'y' => '2']])
		);
	},

	'fingerprint: list order matters' => static function (): void {
		Assert::notSame(
			Revision::fingerprint(['lines' => ['a', 'b']]),
			Revision::fingerprint(['lines' => ['b', 'a']])
		);
	},

	'fingerprint: scalar types are normalised (int/float vs DB string)' => static function (): void {
		Assert::same(
			Revision::fingerprint(['quantity' => '2', 'price' => '1.5']),
			Revision::fingerprint(['quantity' => 2, 'price' => 1.5])
		);
		Assert::notSame(
			Revision::fingerprint(['quantity' => '2']),
			Revision::fingerprint(['quantity' => '2.0001'])
		);
	},

	'fingerprint: is stable for the same order snapshot' => static function (): void {
		Assert::same(
			invoice_revision_fingerprint(invoice_revision_order()),
			invoice_revision_fingerprint(invoice_revision_order())
		);
	},

	'fingerprint: ignores fields that are not printed on the invoice' => static function (): void {
		$changed = invoice_revision_order([
			'order_status_id' => '15',
			'paid_amount'     => '300.0000',
			'date_modified'   => '2026-12-01 10:00:00',
			'customer_id'     => '77',
		]);

		Assert::same(
			invoice_revision_fingerprint(invoice_revision_order()),
			invoice_revision_fingerprint($changed)
		);
	},

	'fingerprint: reacts to a quantity change' => static function (): void {
		$products = invoice_revision_products();
		$products[0]['quantity'] = 3;
		$products[0]['total'] = '375.0000';

		$totals = invoice_revision_totals();
		$totals[0]['value'] = '375.0000';
		$totals[2]['value'] = '425.0000';

		Assert::notSame(
			invoice_revision_fingerprint(invoice_revision_order()),
			invoice_revision_fingerprint(invoice_revision_order(), $products, [], $totals)
		);
	},

	'fingerprint: reacts to a price change' => static function (): void {
		$products = invoice_revision_products();
		$products[0]['price'] = '99.0000';
		$products[0]['total'] = '198.0000';

		Assert::notSame(
			invoice_revision_fingerprint(invoice_revision_order()),
			invoice_revision_fingerprint(invoice_revision_order(), $products)
		);
	},

	'fingerprint: reacts to the option snapshot' => static function (): void {
		$options = invoice_revision_options();
		$options[0]['value'] = 'White';

		Assert::notSame(
			invoice_revision_fingerprint(invoice_revision_order()),
			invoice_revision_fingerprint(invoice_revision_order(), [], $options)
		);
	},

	'fingerprint: reacts to address and method changes' => static function (): void {
		$base = invoice_revision_fingerprint(invoice_revision_order());

		Assert::notSame($base, invoice_revision_fingerprint(invoice_revision_order(['payment_address_1' => '2 Side St'])));
		Assert::notSame($base, invoice_revision_fingerprint(invoice_revision_order(['shipping_city' => 'Lviv'])));
		Assert::notSame($base, invoice_revision_fingerprint(invoice_revision_order(['shipping_code' => 'free.free', 'shipping_method' => 'Free shipping'])));
		Assert::notSame($base, invoice_revision_fingerprint(invoice_revision_order(['comment' => ''])));
		Assert::notSame($base, invoice_revision_fingerprint(invoice_revision_order(['currency_code' => 'USD'])));
		Assert::notSame($base, invoice_revision_fingerprint(invoice_revision_order(['tracking_number' => 'TTN-1'])));
	},

	'fingerprint: reacts to a total row change (discount, shipping, coupon)' => static function (): void {
		$totals = invoice_revision_totals();
		$totals[1]['value'] = '0.0000';

		Assert::notSame(
			invoice_revision_fingerprint(invoice_revision_order()),
			invoice_revision_fingerprint(invoice_revision_order(), [], [], $totals)
		);
	},

	'fingerprint: reacts to added or reordered lines' => static function (): void {
		$first = invoice_revision_products()[0];
		$second = $first;
		$second['order_product_id'] = 92;
		$second['name'] = 'Chair';
		$second['model'] = 'CHAIR-02';
		$second['total'] = '100.0000';

		$options = invoice_revision_options();
		$options[] = ['order_product_id' => 92, 'name' => 'Material', 'value' => 'Oak', 'type' => 'select'];

		Assert::notSame(
			invoice_revision_fingerprint(invoice_revision_order(), [$first], $options),
			invoice_revision_fingerprint(invoice_revision_order(), [$first, $second], $options)
		);
		Assert::notSame(
			invoice_revision_fingerprint(invoice_revision_order(), [$first, $second], $options),
			invoice_revision_fingerprint(invoice_revision_order(), [$second, $first], $options)
		);
	},
];
