<?php
/**
 * Payments panel hint: recording a payment with another method must not silently
 * diverge from the order's own payment method — the operator is pointed at the
 * "Order Details" card, where the order method is edited.
 *
 * The hint is a template contract (element + language key in all three admin
 * locales + the JS that toggles it), so a missing piece is caught here instead
 * of showing an empty box in one language.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

return [
	'payment hint: all admin locales define the hint text' => static function (): void {
		$expected = [
			'en-gb' => 'Order Details',
			'ru-ua' => 'Детали заказа',
			'uk-ua' => 'Деталі замовлення',
		];

		foreach ($expected as $locale => $order_details_label) {
			$strings = read_language_file(UPLOAD_DIR . '/admin/language/' . $locale . '/sale/order.php');

			Assert::true(isset($strings['text_payment_method_order_hint']), $locale . ': missing text_payment_method_order_hint');
			Assert::contains($order_details_label, $strings['text_payment_method_order_hint'], $locale . ': the hint must name the order-details card');
		}
	},

	'payment hint: the payments form renders the hint under the method select' => static function (): void {
		$template = repo_file('upload/admin/view/template/sale/order_payments.twig');

		Assert::contains('id="payment-method"', $template, 'the payment method select is gone');
		Assert::contains('id="payment-method-hint"', $template);
		Assert::contains('text_payment_method_order_hint', $template);

		$select = strpos($template, 'id="payment-method"');
		$hint = strpos($template, 'id="payment-method-hint"');

		Assert::true($select !== false && $hint !== false && $hint > $select, 'the hint must follow the select');
	},

	'payment hint: the order page toggles it against the live order payment code' => static function (): void {
		$template = repo_file('upload/admin/view/template/sale/order_detail.twig');

		Assert::contains('let ORDER_PAYMENT_CODE', $template);
		Assert::contains('function syncPaymentMethodHint()', $template);
		Assert::contains("event.target.id === 'payment-method'", $template);

		// Changing the order's method in "Order details" must refresh the baseline.
		Assert::contains("if (field === 'payment_method') {", $template);

		// The payments card is rebuilt after every payment action.
		Assert::contains('syncPaymentMethodHint();', $template);
	},
];
