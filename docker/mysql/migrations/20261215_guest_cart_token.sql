-- Guest cart recovery token (replaces the `cart_session` cookie that copied
-- the PHP session id verbatim).
--
-- Why: `Cart\Cart` mirrored `OCSESSID` into a `cart_session` cookie (no
-- HttpOnly) so a guest cart could be moved to a new session after login or
-- after the browser was closed. The storefront and the admin panel share the
-- session name, storage and session table, so any script injected into a
-- storefront page could read an administrator's session id and replay it as
-- `OCSESSID` — a complete admin session takeover.
--
-- The replacement cookie carries a random 256-bit token, unrelated to the
-- session id. This table maps the token hash (SHA-256) to the session that most
-- recently owned the guest cart; the cart rows themselves stay keyed by
-- `session_id`, so no storefront query changes.
--
-- Rows are cleaned by the hourly `cart_gc` worker (30 days, the old cookie
-- lifetime). `session_id` is varchar(32) because `oc_cart.session_id` is
-- varchar(32); `token_hash` is char(64) as hex SHA-256.
--
-- Idempotent: `make migrate` re-runs every *.sql file.

CREATE TABLE IF NOT EXISTS `oc_guest_cart` (
  `token_hash` char(64) NOT NULL,
  `session_id` varchar(32) NOT NULL,
  `date_modified` datetime NOT NULL,
  PRIMARY KEY (`token_hash`),
  KEY `session_id` (`session_id`),
  KEY `date_modified` (`date_modified`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
