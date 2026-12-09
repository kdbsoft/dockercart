<?php
/**
 * Customer passwords are written with Argon2id, never with salted SHA1.
 *
 * The storefront model (catalog/model/account/customer.php) has used
 * `password_hash(..., PASSWORD_ARGON2ID)` for registrations and resets for
 * years, but the *admin* model still wrote the legacy
 * `sha1(salt . sha1(salt . sha1(password)))` format when an operator created a
 * customer or reset a password. That format has a 9-character random salt and
 * one SHA1 pass: a stolen dump is cheap to attack, and a customer created in the
 * panel ended up with the weakest hash in the database.
 *
 * Login keeps verifying the legacy format and upgrades it in place
 * (Cart\Customer::login()), so old rows stay valid — this only pins down what
 * is *written* from now on.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * Body of a model method ('' when missing).
 */
function password_hash_method_source(string $file, string $method): string {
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
	'admin customer model: new and changed passwords use Argon2id' => static function (): void {
		$file = 'upload/admin/model/customer/customer.php';

		foreach (array('addCustomer', 'editCustomer') as $method) {
			$body = password_hash_method_source($file, $method);

			Assert::true($body !== '', $method . '() must exist');
			Assert::contains('password_hash(', $body, $method . ' must hash the password');
			Assert::contains('PASSWORD_ARGON2ID', $body, $method . ' must use Argon2id, not the default bcrypt');
			Assert::notContains('sha1(', $body, $method . ' must not write the legacy salted SHA1 hash');
			Assert::contains("salt = ''", $body, $method . ' must not generate a salt for Argon2id');
		}

		// Nothing anywhere in the admin customer model may write SHA1 passwords.
		Assert::notContains('sha1(', repo_file($file));
	},

	'admin customer model: the written hash verifies and upgrades' => static function (): void {
		// Replays what addCustomer()/editCustomer() build (the SQL is not
		// executed here): a real Argon2id hash of a known password verifies.
		$hash = password_hash('Panel-Password-123', PASSWORD_ARGON2ID);

		Assert::true(str_starts_with($hash, '$argon2id$'), 'the produced hash must be Argon2id');
		Assert::true(password_verify('Panel-Password-123', $hash));
		Assert::false(password_verify('wrong', $hash));

		// The storefront login still accepts the legacy format and replaces it,
		// so customers created before this change keep working.
		$customer = repo_file('upload/system/library/cart/customer.php');

		Assert::contains('password_verify($password, $hash)', $customer, 'login must keep verifying modern hashes');
		Assert::contains("sha1(\$customer_query->row['salt']", $customer, 'legacy hashes must stay verifiable');
		Assert::contains('PASSWORD_ARGON2ID', $customer, 'the legacy hash must be upgraded on login');
	},
];
