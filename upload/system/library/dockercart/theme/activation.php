<?php
/**
 * DockerCart theme page scheme — activation policy.
 *
 * A theme's `scheme.json` is applied automatically only on a lifecycle event
 * (switching to the theme, or updating its package), never on an ordinary
 * settings save: saving "Store name" must not create layouts or flash a
 * notice. The rule is pure so it can be pinned by a truth table without a
 * database:
 *
 *   - no / invalid document      → never
 *   - already up to date         → never
 *   - valid, never applied       → only when the theme was just activated
 *   - valid, stale revision      → on activation or on a package update
 *
 * An operator who has not enabled the demo (no applied row) keeps their store
 * composition when a theme package updates; activation is the explicit opt-in.
 *
 * @package    DockerCart
 * @subpackage Theme
 */

declare(strict_types=1);

namespace Dockercart\Theme;

final class Activation {
	/**
	 * Whether a theme's scheme should be applied now.
	 *
	 * @param array<string, mixed> $state     `Importer::state()` result
	 * @param bool                 $activated theme was switched on for the store
	 * @param bool                 $updated   theme package was updated
	 */
	public static function shouldApply(array $state, bool $activated, bool $updated = false): bool {
		if (empty($state['ok']) || !empty($state['up_to_date'])) {
			return false;
		}

		if (($state['applied'] ?? null) === null) {
			return $activated;
		}

		return $activated || $updated;
	}
}
