<?php
/**
 * Order e-mail display rules.
 *
 * Checkout (and the "call for price" form) generate a placeholder address when
 * the buyer did not provide one: `localhost_<timestamp>@localhost`. Demo/local
 * accounts commonly use `*@something.local` too. Such an address is not a real
 * contact and must never be printed on an official document (invoice, order
 * print) or offered as a copyable buyer contact — it is shown as an empty
 * value instead, so callers can render a dash or omit the line entirely.
 *
 * Detection is deliberately domain-based and limited to names that cannot be
 * routed on the public internet (`localhost`, the mDNS `.local` TLD and the
 * `.localdomain` suffix). `user@localhost.com` is a normal address and stays.
 *
 * @package    DockerCart
 * @subpackage Library
 */

declare(strict_types=1);

namespace Dockercart\Order;

final class Email {
	/**
	 * True when the address is empty, malformed or a local placeholder.
	 */
	public static function isPlaceholder(string $email): bool {
		$email = trim($email);

		if ($email === '') {
			return true;
		}

		$at = strrpos($email, '@');

		if ($at === false || $at === strlen($email) - 1) {
			return true;
		}

		$domain = strtolower(trim(substr($email, $at + 1), " \t\n\r\0\x0B."));

		if ($domain === '') {
			return true;
		}

		foreach (['localhost', 'local', 'localdomain'] as $local_domain) {
			if ($domain === $local_domain || str_ends_with($domain, '.' . $local_domain)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Address safe to show/print: the trimmed address, or '' for a placeholder.
	 */
	public static function display(string $email): string {
		return self::isPlaceholder($email) ? '' : trim($email);
	}
}
