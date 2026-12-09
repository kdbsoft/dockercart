<?php
/**
 * Guest cart recovery cookie (`guest_cart`).
 *
 * The old `cart_session` cookie was an exact copy of the PHP session id and had
 * no HttpOnly flag. The storefront and the admin panel share `OCSESSID`, the
 * session storage and the session table, so a storefront XSS could read an
 * administrator's session id and replay it as the admin session — the chain
 * this suite pins down:
 *
 *   - the cookie value is a random 256-bit token, never a 26/32-char session id;
 *   - it is HttpOnly + SameSite=Lax and `Secure` follows the actual scheme;
 *   - the token is stored hashed (SHA-256), so a database read cannot be
 *     replayed as a cookie;
 *   - a guest cart is still recovered after the session id rotates;
 *   - requests without the cookie do no work at all (crawlers must not grow the
 *     table);
 *   - the legacy `cart_session` value is read once, migrated and dropped, and a
 *     malformed value never reaches the cart UPDATE.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Security\GuestCart;

return [
	'guest cart: token format is unrelated to a session id' => static function (): void {
		$token = GuestCart::generateToken();

		Assert::same(64, strlen($token));
		Assert::true(GuestCart::isValidToken($token));
		Assert::same($token, strtolower($token), 'hex is lower-case');

		// Session ids of this stack: 26 hex chars (Session::start()) — accepted
		// legacy values, but never valid tokens.
		Assert::false(GuestCart::isValidToken('a1b2c3d4e5f60718293a4b5c6d'));
		Assert::false(GuestCart::isValidToken(''));
		Assert::false(GuestCart::isValidToken(str_repeat('Z', 64)), 'not hex');
		Assert::false(GuestCart::isValidToken(array('x')));
		Assert::false(GuestCart::isValidToken(null));

		// Two tokens never collide.
		Assert::true(GuestCart::generateToken() !== GuestCart::generateToken());
	},

	'guest cart: the token is stored as a hash' => static function (): void {
		$token = str_repeat('ab', 32);

		$hash = GuestCart::tokenHash($token);

		Assert::same(hash('sha256', $token), $hash);
		Assert::same(64, strlen($hash));
		Assert::true($hash !== $token, 'the stored value must not be the cookie value');
	},

	'guest cart: cookie flags follow the request scheme' => static function (): void {
		$http = GuestCart::cookieOptions(false);

		Assert::same(true, $http['httponly'], 'a script must not read the token');
		Assert::same('Lax', $http['samesite']);
		Assert::same('/', $http['path']);
		Assert::same(false, $http['secure'], 'plain HTTP dev host: Secure would drop the cookie');
		Assert::true(
			abs(($http['expires'] - time()) - GuestCart::LIFETIME) <= 2,
			'the cookie must live 30 days'
		);

		$https = GuestCart::cookieOptions(true);

		Assert::same(true, $https['secure']);
		Assert::same(true, $https['httponly']);
	},

	'guest cart: no cookie means no database work' => static function (): void {
		$db = new FakeDb();

		Assert::same(null, GuestCart::resolve($db, 'session-1', array(), false));
		Assert::same(array(), $db->queries, 'crawlers without a cart must not insert rows');
	},

	'guest cart: an unchanged mapping is a single SELECT' => static function (): void {
		$db = new FakeDb();
		$token = str_repeat('cd', 32);

		$db->pushResult(array(array('session_id' => 'session-1')));

		Assert::same(null, GuestCart::resolve($db, 'session-1', array(GuestCart::COOKIE => $token), false));

		Assert::same(1, count($db->queries));
		Assert::true(strpos($db->queries[0], 'SELECT session_id FROM oc_guest_cart') === 0);
	},

	'guest cart: a rotated session moves the guest cart' => static function (): void {
		$db = new FakeDb();
		$token = str_repeat('ef', 32);

		$db->pushResult(array(array('session_id' => 'old-session')));

		$cookie = GuestCart::resolve($db, 'new-session', array(GuestCart::COOKIE => $token), true);

		Assert::same(null, $cookie, 'no new cookie: the token keeps working');

		$move_sql = $db->queries[1];
		Assert::true(strpos($move_sql, "UPDATE oc_cart SET session_id = 'new-session'") === 0, 'cart rows follow the new session');
		Assert::same(1, substr_count($move_sql, "session_id = 'old-session'"));
		Assert::true(strpos($move_sql, "customer_id = '0'") !== false, 'only guest rows may move');

		$mapping_sql = $db->queries[2];
		Assert::true(strpos($mapping_sql, "UPDATE oc_guest_cart SET session_id = 'new-session'") === 0);
		Assert::true(strpos($mapping_sql, hash('sha256', $token)) !== false, 'mapping is addressed by the hash, not the token');
	},

	'guest cart: an unknown token is adopted, not replaced' => static function (): void {
		$db = new FakeDb();
		$token = str_repeat('11', 32);

		$db->pushResult(array());

		$cookie = GuestCart::resolve($db, 'session-1', array(GuestCart::COOKIE => $token), false);

		Assert::same(null, $cookie);
		Assert::true(strpos($db->queries[1], 'INSERT INTO oc_guest_cart') === 0);
		Assert::true(strpos($db->queries[1], hash('sha256', $token)) !== false);
	},

	'guest cart: the legacy session-id cookie is migrated exactly once' => static function (): void {
		$db = new FakeDb();
		$legacy = 'a1b2c3d4e5f60718293a4b5c6d';

		$cookie = GuestCart::resolve($db, 'new-session', array(GuestCart::LEGACY_COOKIE => $legacy), false);

		Assert::true(is_array($cookie));
		Assert::true(GuestCart::isValidToken($cookie['token']));
		Assert::true($cookie['token'] !== $legacy, 'the response cookie must not echo the session id');
		Assert::same(true, $cookie['clear_legacy']);
		Assert::same(true, $cookie['options']['httponly']);
		Assert::same(false, $cookie['options']['secure']);

		Assert::true(strpos($db->queries[0], "UPDATE oc_cart SET session_id = 'new-session'") === 0);
		Assert::true(strpos($db->queries[0], "session_id = '" . $legacy . "'") !== false);
		Assert::true(strpos($db->queries[1], 'INSERT INTO oc_guest_cart') === 0);
	},

	'guest cart: a malformed legacy value never reaches the cart UPDATE' => static function (): void {
		$db = new FakeDb();

		$cookie = GuestCart::resolve($db, 'new-session', array(GuestCart::LEGACY_COOKIE => "' OR 1=1 -- x"), false);

		Assert::true(is_array($cookie));
		Assert::true($cookie['clear_legacy']);

		foreach ($db->queries as $sql) {
			Assert::true(strpos($sql, 'UPDATE oc_cart') === false, 'a non-session value must not move cart rows');
		}
	},

	'guest cart: a token is issued for a guest with cart contents' => static function (): void {
		$db = new FakeDb();

		$cookie = GuestCart::ensure($db, 'session-1', array(), false);

		Assert::true(is_array($cookie));
		Assert::true(GuestCart::isValidToken($cookie['token']));
		Assert::same(false, $cookie['clear_legacy']);
		Assert::true(strpos($db->queries[0], 'INSERT INTO oc_guest_cart') === 0);

		// An existing token cookie is left alone — no second INSERT.
		$db = new FakeDb();

		Assert::same(null, GuestCart::ensure($db, 'session-1', array(GuestCart::COOKIE => $cookie['token']), false));
		Assert::same(array(), $db->queries);
	},

	'guest cart: a dead table must not break the cart' => static function (): void {
		$db = new FakeDb();
		$db->failOn('guest_cart', 'table does not exist');

		// Best effort: resolve() still returns a usable cookie even when the
		// mapping table cannot be read/written (a store that skipped migrations).
		Assert::same(null, GuestCart::resolve($db, 'session-1', array(), false));

		$cookie = GuestCart::resolve($db, 'session-1', array(GuestCart::LEGACY_COOKIE => 'a1b2c3d4e5f60718293a4b5c6d'), false);

		Assert::true(is_array($cookie));
		Assert::true(GuestCart::isValidToken($cookie['token']));
	},

	'guest cart: Cart never writes the session id into a cookie' => static function (): void {
		$source = repo_file('upload/system/library/cart/cart.php');

		Assert::true(strpos($source, 'GuestCart::resolve') !== false, 'Cart must go through the token library');
		Assert::true(strpos($source, 'GuestCart::ensure') !== false);
		Assert::true(strpos($source, '"cart_session"') === false, 'the legacy cookie must not be set by Cart');

		// setcookie() must never receive $this->session->getId() again.
		preg_match_all('/setcookie\((.*?)\);/s', $source, $matches);

		foreach ($matches[1] as $call) {
			Assert::true(
				strpos($call, 'session->getId') === false,
				'setcookie() must not be given the session id: ' . preg_replace('/\s+/', ' ', $call)
			);
		}

		$migration = repo_file('docker/mysql/migrations/20261215_guest_cart_token.sql');

		Assert::true(strpos($migration, 'CREATE TABLE IF NOT EXISTS `oc_guest_cart`') !== false);
		Assert::true(strpos($migration, 'PRIMARY KEY (`token_hash`)') !== false);

		// Exactly one guest_cart cookie per response: $request->cookie is a
		// snapshot from the start of the request, so without the flag a second
		// ensure() call would issue another token (the browser keeps the last,
		// the first mapping is orphaned). Found by the live add-to-cart test.
		Assert::contains('$this->guest_cookie_sent', $source, 'Cart must send at most one guest cookie per response');

		$gc = repo_file('upload/bin/dockercart_cart_gc.php');

		Assert::true(strpos($gc, 'guest_cart') !== false, 'the GC must purge expired tokens');
	},
];
