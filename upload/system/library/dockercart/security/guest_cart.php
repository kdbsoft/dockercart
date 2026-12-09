<?php
/**
 * Guest cart recovery token.
 *
 * `Cart\Cart` used to mirror the PHP session id into a `cart_session` cookie so
 * a guest's cart could be moved to a new session after the session id rotated
 * (login) or after the browser was closed. That cookie was an exact copy of
 * `OCSESSID` and carried no `HttpOnly` flag, while the storefront and the admin
 * panel share the same session name, storage directory and session table. Any
 * script injected into a storefront page (theme `custom_js`, a landing block, a
 * stored XSS) could therefore read the session id of an administrator browsing
 * the shop and replay it as `OCSESSID` — a full admin session takeover.
 *
 * The replacement cookie (`guest_cart`) carries an unrelated 256-bit random
 * token and never the session id. The token is linked to the session that most
 * recently owned the guest cart in `oc_guest_cart` (token hash => session id),
 * hashed so a database leak does not hand out cart access. The cart rows
 * themselves stay keyed by `session_id`, so no cart query changes.
 *
 * Cost: one primary-key SELECT on requests that carry the cookie, and a write
 * only when the session id changed (login, new browser session). Requests with
 * no cookie do no work until the guest actually puts something in the cart
 * (`ensure()`), which keeps crawlers out of the table.
 *
 * @package    DockerCart
 * @subpackage Security
 */

declare(strict_types=1);

namespace Dockercart\Security;

final class GuestCart {
	/** Cookie that carries the random recovery token (never the session id). */
	public const COOKIE = 'guest_cart';

	/** Pre-3.68 cookie: an exact copy of the session id. Read once, then dropped. */
	public const LEGACY_COOKIE = 'cart_session';

	/** Same 30-day window the legacy cookie used. */
	public const LIFETIME = 2592000;

	/**
	 * 32 random bytes as hex — 64 characters, far outside the session-id
	 * alphabet/length so a value can never be mistaken for (or replayed as) a
	 * session id by a confused client.
	 */
	public static function generateToken(): string {
		try {
			return bin2hex(random_bytes(32));
		} catch (\Throwable $e) {
			return bin2hex(openssl_random_pseudo_bytes(32));
		}
	}

	public static function isValidToken($token): bool {
		return is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token) === 1;
	}

	/**
	 * Lookup value for `oc_guest_cart.token_hash`.
	 *
	 * The token is a full-entropy random value, so a plain SHA-256 is enough:
	 * there is nothing to brute-force, and the hash only stops a read-only
	 * database leak from being replayed as a cookie.
	 */
	public static function tokenHash(string $token): string {
		return hash('sha256', strtolower($token));
	}

	/**
	 * A legacy `cart_session` value is a session id: `Session::start()` accepts
	 * `[a-zA-Z0-9,-]{22,52}`, the cart column is varchar(32), and this stack
	 * generates 26 hex characters. Anything else is garbage from an older bug
	 * and must not be interpolated into a cart UPDATE.
	 */
	public static function isValidLegacySessionId($value): bool {
		return is_string($value) && preg_match('/^[a-zA-Z0-9,\-]{22,32}$/', $value) === 1;
	}

	/**
	 * Options for setcookie(): no JavaScript access, no cross-site sending, and
	 * `Secure` only when the request itself arrived over HTTPS.
	 *
	 * @return array{expires: int, path: string, secure: bool, httponly: bool, samesite: string}
	 */
	public static function cookieOptions(bool $secure): array {
		return array(
			'expires' => time() + self::LIFETIME,
			'path' => '/',
			'secure' => $secure,
			'httponly' => true,
			'samesite' => 'Lax',
		);
	}

	/**
	 * Runs once per cart construction.
	 *
	 * - a valid token whose mapping points at a previous session moves that
	 *   guest's cart rows to the current session (login / new browser session);
	 * - a valid token with no mapping (cleaned up by the GC) is adopted for the
	 *   current session — the cart rows it pointed at are gone anyway;
	 * - a legacy `cart_session` cookie is migrated once and replaced;
	 * - no cookie at all is a no-op (see ensure()).
	 *
	 * @param object $db       DB connection (`query()`, `escape()`)
	 * @param array  $cookies  request cookies
	 * @return array{token: string, options: array, clear_legacy: bool}|null cookie to send
	 */
	public static function resolve($db, string $session_id, array $cookies, bool $secure): ?array {
		$token = isset($cookies[self::COOKIE]) ? $cookies[self::COOKIE] : '';
		$legacy = isset($cookies[self::LEGACY_COOKIE]) ? $cookies[self::LEGACY_COOKIE] : '';

		if (self::isValidToken($token)) {
			$hash = self::tokenHash($token);

			$row = self::selectSession($db, $hash);

			if ($row !== null) {
				if ($row !== $session_id) {
					self::moveCart($db, $row, $session_id);
					self::updateSession($db, $hash, $session_id);
				}

				// The legacy cookie may still be in the browser of a visitor who
				// upgraded mid-session: drop it on the next request.
				return $legacy === '' ? null : array(
					'token' => $token,
					'options' => self::cookieOptions($secure),
					'clear_legacy' => true,
				);
			}

			// Valid-format token the table does not know (GC or a restored DB):
			// adopt it for this session instead of handing out a second cookie.
			self::insertSession($db, $hash, $session_id);

			return null;
		}

		if ($token === '' && $legacy === '') {
			return null;
		}

		// Upgrade path: the old cookie was the previous session id. Migrating it
		// here keeps a guest's cart through the release that introduced the token.
		if (self::isValidLegacySessionId($legacy) && $legacy !== $session_id) {
			self::moveCart($db, $legacy, $session_id);
		}

		$token = self::generateToken();
		self::insertSession($db, self::tokenHash($token), $session_id);

		return array(
			'token' => $token,
			'options' => self::cookieOptions($secure),
			'clear_legacy' => $legacy !== '',
		);
	}

	/**
	 * Issues the recovery cookie for a guest who has cart contents but no token
	 * yet (first add to cart, or an upgrade where the legacy cookie was already
	 * dropped). Returns null when a token cookie is already present.
	 *
	 * @param object $db
	 * @return array{token: string, options: array, clear_legacy: bool}|null
	 */
	public static function ensure($db, string $session_id, array $cookies, bool $secure): ?array {
		if (isset($cookies[self::COOKIE]) && self::isValidToken($cookies[self::COOKIE])) {
			return null;
		}

		$token = self::generateToken();
		self::insertSession($db, self::tokenHash($token), $session_id);

		return array(
			'token' => $token,
			'options' => self::cookieOptions($secure),
			'clear_legacy' => isset($cookies[self::LEGACY_COOKIE]) && $cookies[self::LEGACY_COOKIE] !== '',
		);
	}

	/**
	 * Keeps the mapping alive while the guest cart is still in use, so the GC
	 * (30 days, same retention as the cart rows) does not drop it early.
	 *
	 * @param object $db
	 */
	public static function touch($db, array $cookies): void {
		if (!isset($cookies[self::COOKIE]) || !self::isValidToken($cookies[self::COOKIE])) {
			return;
		}

		try {
			$db->query(
				"UPDATE " . DB_PREFIX . "guest_cart SET date_modified = NOW() WHERE token_hash = '" . $db->escape(self::tokenHash($cookies[self::COOKIE])) . "'"
			);
		} catch (\Throwable $e) {
			// Best effort: a missing table/row must never break the cart.
		}
	}

	/**
	 * @param object $db
	 */
	private static function selectSession($db, string $hash): ?string {
		try {
			$query = $db->query(
				"SELECT session_id FROM " . DB_PREFIX . "guest_cart WHERE token_hash = '" . $db->escape($hash) . "'"
			);
		} catch (\Throwable $e) {
			return null;
		}

		if (!$query || !$query->num_rows) {
			return null;
		}

		return (string)$query->row['session_id'];
	}

	/**
	 * @param object $db
	 */
	private static function insertSession($db, string $hash, string $session_id): void {
		try {
			$db->query(
				"INSERT INTO " . DB_PREFIX . "guest_cart SET token_hash = '" . $db->escape($hash) . "', session_id = '" . $db->escape($session_id) . "', date_modified = NOW() ON DUPLICATE KEY UPDATE session_id = '" . $db->escape($session_id) . "', date_modified = NOW()"
			);
		} catch (\Throwable $e) {
			// Best effort (see touch()).
		}
	}

	/**
	 * @param object $db
	 */
	private static function updateSession($db, string $hash, string $session_id): void {
		try {
			$db->query(
				"UPDATE " . DB_PREFIX . "guest_cart SET session_id = '" . $db->escape($session_id) . "', date_modified = NOW() WHERE token_hash = '" . $db->escape($hash) . "'"
			);
		} catch (\Throwable $e) {
			// Best effort (see touch()).
		}
	}

	/**
	 * Moves guest cart rows to the current session (the only recovery action).
	 *
	 * @param object $db
	 */
	private static function moveCart($db, string $from_session, string $to_session): void {
		try {
			$db->query(
				"UPDATE " . DB_PREFIX . "cart SET session_id = '" . $db->escape($to_session) . "' WHERE session_id = '" . $db->escape($from_session) . "' AND customer_id = '0'"
			);
		} catch (\Throwable $e) {
			// Best effort (see touch()).
		}
	}
}
