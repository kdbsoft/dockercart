<?php
/**
 * A refused order-flow transition must tell the operator how to force it.
 *
 * The panel exposes the escape hatch under two labels ("Override" in the
 * timeline form, "Force (skip flow validation)" in the status modals), so the
 * error text has to name both in every locale — otherwise an operator sees a
 * dead end instead of the checkbox that lets them finish the job.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

return [
	'order status: invalid transition error points at the override controls in every locale' => static function (): void {
		foreach (['en-gb', 'ru-ua', 'uk-ua'] as $locale) {
			$language = read_language_file(REPO_ROOT . '/upload/admin/language/' . $locale . '/sale/order.php');
			$message = (string)($language['error_invalid_transition'] ?? '');

			Assert::true($message !== '', $locale . ' misses error_invalid_transition');

			foreach (['entry_override', 'text_flow_override'] as $key) {
				$label = (string)($language[$key] ?? '');

				Assert::true($label !== '', $locale . ' misses ' . $key);
				Assert::contains($label, $message, $locale . ' error_invalid_transition must mention "' . $label . '"');
			}
		}
	},
];
