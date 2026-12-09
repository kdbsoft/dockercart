<?php
/**
 * Customer impersonation requires a write capability.
 *
 * `customer/customer/login` hands the admin a one-time storefront token and
 * opens the shop as the selected customer. The route's `access` permission only
 * means "may open the customer list": the accountant role (and any custom
 * read-only role) holds access but no modify for it, and before this fix could
 * still impersonate — a read-only role taking over a customer account.
 *
 * The permission half is a pure check on DockercartRoles::templates(); the
 * controller half is a static check (the admin controller needs a full registry
 * and session to run).
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

require_once DIR_SYSTEM . 'library/dockercart/roles.php';

/**
 * Method body of an admin controller ('' when the method is missing).
 */
function impersonation_method_source(string $file, string $method): string {
	$source = repo_file($file);
	$position = strpos($source, 'function ' . $method . '(');

	if ($position === false) {
		return '';
	}

	$start = strpos($source, '{', $position);

	if ($start === false) {
		return '';
	}

	$depth = 0;

	for ($i = $start, $length = strlen($source); $i < $length; $i++) {
		if ($source[$i] === '{') {
			$depth++;
		} elseif ($source[$i] === '}') {
			$depth--;

			if ($depth === 0) {
				return substr($source, $start, $i - $start + 1);
			}
		}
	}

	return '';
}

return [
	'impersonation: read-only roles do not hold the modify capability' => static function (): void {
		$roles = \DockercartRoles::templates();

		// Accountant: access to the list (they read orders/customers for
		// reporting) but no customer writes — must not impersonate.
		Assert::true(in_array('customer/customer', $roles['accountant']['access'], true), 'the accountant must keep list access');
		Assert::false(in_array('customer/customer', $roles['accountant']['modify'], true), 'the accountant must not be able to impersonate');

		// Sales / support work with customers and keep the ability.
		foreach (array('sales_manager', 'support_operator') as $role) {
			Assert::true(
				in_array('customer/customer', $roles[$role]['modify'], true),
				$role . ' must keep the customer write capability'
			);
		}

		// Content/marketing/courier/storekeeper never get customer writes.
		foreach (array('content_manager', 'marketer', 'courier', 'storekeeper') as $role) {
			Assert::false(
				in_array('customer/customer', (array)($roles[$role]['modify'] ?? array()), true),
				$role . ' must not be able to impersonate'
			);
		}
	},

	'impersonation: the controller checks modify before issuing a token' => static function (): void {
		$file = 'upload/admin/controller/customer/customer.php';
		$login = impersonation_method_source($file, 'login');

		Assert::true($login !== '', 'login() must exist');

		$guard = strpos($login, "userCanModify('customer/customer')");
		$token = strpos($login, 'editToken(');

		Assert::true($guard !== false, 'login() must require the customer/customer modify capability');
		Assert::true($token !== false, 'login() must still issue the impersonation token');
		Assert::true($guard < $token, 'the permission check must run before the token is created');

		Assert::contains('error/permission', $login, 'a denied request must render the permission page');
		Assert::contains('Customer impersonation denied', $login, 'denied attempts must be logged');

		// The list must not render the icon for roles that cannot use it.
		$list = impersonation_method_source($file, 'getList');

		Assert::contains("\$data['can_login'] = \$this->userCanModify('customer/customer')", $list);
		Assert::contains('Customer impersonation', $login, 'successful impersonation must be logged too');

		$template = repo_file('upload/admin/view/template/customer/customer_list.twig');

		Assert::contains('{% if can_login %}', $template, 'the impersonation icon must be gated in the list template');
	},
];
