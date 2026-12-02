-- Comparison rules per attribute: "bigger is better" / "smaller is better" / hide.
--
-- The row engine derives a direction from the attribute *name* (a multilingual
-- dictionary in Dockercart\Catalog\Comparison). That guess is right for
-- "Вага"/"Weight" and wrong or empty for everything the dictionary does not
-- know — in the demo catalogue 38 of 56 attributes come out `neutral`, which
-- means the row is shown but no cell is ever marked best ("Місткість", used by
-- 57 products, is one of them). No dictionary can be complete in three
-- languages, so the decision belongs to the shop owner.
--
-- `compare_direction` is therefore a property of the attribute, not of a
-- translation (one value covers every language):
--
--   auto     use the name dictionary — the default, i.e. current behaviour
--   higher   больше — лучше (capacity, warranty, battery life …)
--   lower    меньше — лучше (weight, noise, charging time …)
--   neutral  show the row but never claim a winner
--   hide     do not show the row in the comparison table at all
--
-- `hide` affects the table only; similarity scoring keeps using every attribute,
-- so hiding a row never changes which products are offered as substitutes.
--
-- Rules are edited on the module page (Extensions → Modules → DockerCart
-- Compare → Attributes) and on the attribute form itself; both write this
-- column through Dockercart\Catalog\AttributeRules, which also drops the
-- prepared payloads so a change is visible immediately.
--
-- Idempotent: `make migrate` re-runs every *.sql file.

ALTER TABLE `oc_attribute`
	ADD COLUMN IF NOT EXISTS `compare_direction` VARCHAR(10) NOT NULL DEFAULT 'auto'
		COMMENT 'auto|higher|lower|neutral|hide — Dockercart\Catalog\AttributeRules';
