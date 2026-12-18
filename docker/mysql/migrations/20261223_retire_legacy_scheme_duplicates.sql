-- Retire legacy unclaimed rows duplicated by the first scheme apply.
--
-- 20261222_no_shared_layouts re-homed shared layouts into the active theme
-- without a `scheme_key`; the first activation of that theme then treated the
-- scheme as never applied and created a second, scheme-owned set of layouts and
-- module instances on the same routes. Importer adoption now claims matching
-- legacy rows on the first apply, but databases that already applied the
-- scheme carry both sets. The same-name data migration merges the legacy pair
-- into the scheme-owned rows and deletes the legacy duplicates.
--
-- Idempotent: a database without duplicate sets is left untouched.

DO 0;
