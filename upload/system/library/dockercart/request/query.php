<?php
/**
 * Request query-string helper.
 *
 * OpenCart's `Request::clean()` runs `htmlspecialchars($value, ENT_COMPAT)` over
 * every value in `$_GET` / `$_POST`, so a raw request term and the value a
 * controller reads are not the same string:
 *
 *     customer types:   Dell XPS 13 — 8 ГБ / 13"
 *     $request->get:    Dell XPS 13 — 8 ГБ / 13&quot;
 *
 * Two things used to go wrong because of that mismatch:
 *
 *  - search read the *escaped* value, and a search engine can never match it
 *    (Manticore splits `13&quot;` into `13 & quot & ;`, where `&` is the AND
 *    operator), so any query with a quote, an apostrophe or `&` silently
 *    returned zero results — even though the SQL `LIKE` path in
 *    `product/search.php` did decode the term. See the search controllers and
 *    `ModelCommonAdminSearch::searchEntity()`;
 *  - the SEO canonical redirect (`startup/seo_url`) re-encoded the *escaped*
 *    values into `Location:`, so the term gained a second layer of entities on
 *    every redirect (`13"` → `13&quot;` → `13&amp;quot;`) and the destination
 *    page decoded it back to `13&quot;`, never to an inch mark.
 *
 * `decode()` turns a cleaned request value back into what the customer typed;
 * `build()` builds a query string from cleaned request values without
 * re-escaping them. Use both instead of hand-rolled `urlencode($value)` loops.
 *
 * @package    DockerCart
 * @subpackage Library
 * @author     DockerCart Official
 * @copyright  2026 DockerCart
 * @license    MIT
 * @link       https://github.com/dockercart
 */

declare(strict_types=1);

namespace Dockercart\Request;

class Query {
	/**
	 * Decode one `Request::clean()`-escaped value.
	 *
	 * Decoding is single pass: `html_entity_decode()` only converts one level of
	 * entities, so a value that legitimately contains the text `&amp;quot;`
	 * comes back as `&quot;` and is not decoded twice.
	 *
	 * @param mixed $raw Cleaned request value
	 * @return string The text the visitor sent, trimmed
	 */
	public static function decode($raw): string {
		if (!is_scalar($raw)) {
			return '';
		}

		// ENT_QUOTES covers everything Request::clean() produces with ENT_COMPAT
		// (&amp; &quot; &lt; &gt;) plus the apostrophe entity, so `O&#039;Brien`
		// is searched for as an apostrophe and not as an entity name.
		return trim(html_entity_decode((string)$raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	}

	/**
	 * Build a query string from cleaned request values, e.g. `?search=13%22&page=2`.
	 *
	 * Values are decoded before `urlencode()`, so a redirect never doubles the
	 * entities of a term it is supposed to preserve.
	 *
	 * @param array<int|string, mixed> $params  Typically `$this->request->get`
	 * @param string[]                 $exclude Parameter names to drop
	 * @return string Query string including the leading `?`, or '' when empty
	 */
	public static function build(array $params, array $exclude = []): string {
		$pairs = [];

		foreach ($params as $key => $value) {
			if (in_array((string)$key, $exclude, true)) {
				continue;
			}

			$key = urlencode(self::decode($key));

			// Array parameters (`filter[0]=x`) are flattened with indexed names,
			// matching what the browser sent; a nested array is ignored.
			if (is_array($value)) {
				foreach ($value as $index => $item) {
					if (is_scalar($item)) {
						$pairs[] = $key . '%5B' . urlencode(self::decode($index)) . '%5D=' . urlencode(self::decode($item));
					}
				}

				continue;
			}

			if (!is_scalar($value)) {
				continue;
			}

			$pairs[] = $key . '=' . urlencode(self::decode($value));
		}

		return $pairs ? '?' . implode('&', $pairs) : '';
	}
}
