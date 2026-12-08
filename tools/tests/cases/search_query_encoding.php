<?php
/**
 * Search terms must survive `Request::clean()`.
 *
 * OpenCart's `Request::clean()` runs `htmlspecialchars($value, ENT_COMPAT)` over
 * every `$_GET`/`$_POST` value, so a controller never sees what the visitor
 * typed: `Dell XPS 13 — 8 ГБ / 13"` arrives as `... 13&quot;`.
 *
 * Two bugs came from reading that escaped value as if it were the term:
 *
 *  - the storefront Manticore override searched for the literal text `&quot;`.
 *    The MATCH expression splits it into `13 & quot & ;` (`&` is the AND
 *    operator), no document can contain those tokens, and because adjacent
 *    terms are ANDed the whole query silently returned zero results — while
 *    `product/search.php` (SQL path) did decode the term, so the search box and
 *    the search page disagreed;
 *  - the SEO canonical redirect (`startup/seo_url`) re-encoded the *escaped*
 *    value, so each redirect added an entity layer (`13"` → `13&quot;` →
 *    `13&amp;quot;`) and the destination page decoded it back to `&quot;`,
 *    never to an inch mark.
 *
 * `Dockercart\Request\Query` is the single decode/encode point. These are unit
 * tests for it plus static anchors on the call sites (the controllers cannot be
 * executed without a full storefront request).
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * Result stub for the capturing Manticore client below.
 */
final class SearchQueryStubResult {
	/** @var array<int, array<string, mixed>> */
	private array $rows;

	/**
	 * @param array<int, array<string, mixed>> $rows
	 */
	public function __construct(array $rows = []) {
		$this->rows = $rows;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function fetch_assoc() {
		return array_shift($this->rows);
	}
}

/**
 * ManticoreClient that records the SQL it would send instead of connecting.
 *
 * `escape()` falls back to `addslashes()` when `connect()` is false, so the
 * generated MATCH expression is observable without a Manticore server — which is
 * exactly the part the encoding bug corrupted.
 */
final class SearchQueryCapturingClient extends \Dockercart\ManticoreClient {
	/** @var string[] */
	public array $queries = [];

	public function connect() {
		return false;
	}

	public function query($query) {
		$this->queries[] = (string)$query;

		return new SearchQueryStubResult();
	}
}

return [
	'query encoding: decode() reverses Request::clean() for real search terms' => static function (): void {
		// Every term a customer can plausibly type into the search box, including
		// the reported failure (`Dell XPS 13 — 8 ГБ / 13"`).
		$terms = [
			'Dell XPS 13 — 8 ГБ / 13"',
			'Dell XPS 13 — 8 GB / 13"',
			'"MacBook Air" 15"',
			"O'Brien",
			'RAM & SSD',
			'5 < 6 > 4',
			'Ноутбук «XPS» 13″',
			'plain query',
		];

		foreach ($terms as $term) {
			// Request::clean() in one line — the value the controller receives.
			$cleaned = htmlspecialchars($term, ENT_COMPAT, 'UTF-8');

			Assert::same($term, \Dockercart\Request\Query::decode($cleaned), 'decode() must restore "' . $term . '"');
		}
	},

	'query encoding: decode() is single pass and trims' => static function (): void {
		// A term that legitimately contains the text of an entity keeps it: a
		// second decode would turn a literal `&amp;quot;` search into a quote.
		Assert::same('&quot;', \Dockercart\Request\Query::decode('&amp;quot;'));
		Assert::same('13"', \Dockercart\Request\Query::decode('  13&quot;  '));
		Assert::same('', \Dockercart\Request\Query::decode(null));
		Assert::same('', \Dockercart\Request\Query::decode(['13"']));
	},

	'query encoding: build() keeps redirect query strings from doubling entities' => static function (): void {
		$params = [
			'search' => 'Dell XPS 13 — 8 GB / 13&quot;',
			'page'   => '2',
			'route'  => 'product/search',
			'_route_' => 'product/search',
			'empty'  => '',
		];

		$query = \Dockercart\Request\Query::build($params, ['route', '_route_']);

		Assert::same('?search=Dell+XPS+13+%E2%80%94+8+GB+%2F+13%22&page=2&empty=', $query);

		// The visitor's term comes back out of the redirect URL unchanged — no
		// `quot` survives the round trip.
		$decoded = urldecode($query);

		Assert::contains('13"', $decoded, 'the inch mark survives the redirect');
		Assert::notContains('quot', $decoded, 'the redirect must not re-encode an entity');

		Assert::same('', \Dockercart\Request\Query::build([]));
		Assert::same('', \Dockercart\Request\Query::build(['route' => 'x'], ['route']));
	},

	'query encoding: build() flattens array parameters instead of "Array"' => static function (): void {
		$query = \Dockercart\Request\Query::build(['filter' => ['a&b', 'c "d"']]);

		Assert::same('?filter%5B0%5D=a%26b&filter%5B1%5D=c+%22d%22', $query);
	},

	'query encoding: the storefront search override searches the decoded term' => static function (): void {
		$source = repo_file('upload/catalog/controller/extension/module/dockercart_search.php');

		$position = strpos($source, 'function overrideGetProducts(');
		Assert::true($position !== false, 'overrideGetProducts() not found');

		$body = substr($source, $position, 3000);

		Assert::contains("\\Dockercart\\Request\\Query::decode(\$this->request->get['search'])", $body, 'the Manticore override must decode the term');
		Assert::contains('$this->model_extension_module_dockercart_search->search($search, $search_options)', $body, 'the decoded term must reach the model');
		Assert::notContains('search($this->request->get', $body, 'the raw (HTML-escaped) request value must never reach the model');
	},

	'query encoding: the autocomplete endpoint searches the decoded term' => static function (): void {
		$source = repo_file('upload/catalog/controller/extension/module/dockercart_search.php');

		$position = strpos($source, 'public function suggest(');
		Assert::true($position !== false, 'suggest() not found');

		$body = substr($source, $position, 4000);

		Assert::contains("\\Dockercart\\Request\\Query::decode(\$this->request->get['query'])", $body, 'the dropdown must decode the term too');
		Assert::notContains("trim(\$this->request->get['query'])", $body, 'the raw (HTML-escaped) request value must never reach the model');
	},

	'query encoding: admin Manticore searches decode the filter value' => static function (): void {
		$source = repo_file('upload/admin/model/common/admin_search.php');

		$position = strpos($source, 'public function searchEntity(');
		Assert::true($position !== false, 'searchEntity() not found');

		$body = substr($source, $position, 600);

		Assert::contains('\\Dockercart\\Request\\Query::decode($query)', $body, 'searchEntity() must decode the request-escaped filter');
	},

	'query encoding: SEO canonical redirects encode decoded values' => static function (): void {
		$source = repo_file('upload/catalog/controller/startup/seo_url.php');

		$position = strpos($source, 'private function buildRemainingQueryString(');
		Assert::true($position !== false, 'buildRemainingQueryString() not found');

		$body = substr($source, $position, 800);

		Assert::contains('\\Dockercart\\Request\\Query::build($this->request->get, $excluded_params)', $body, 'the redirect must reuse the shared builder');
		Assert::notContains('urlencode($value)', $body, 're-encoding the escaped request value double-escapes the Location header');

		// The category-breadcrumb canonical redirect had the same hand-rolled loop.
		Assert::notContains("urlencode(\$value)", $source, 'every redirect query string goes through Dockercart\\Request\\Query::build()');
	},

	'query encoding: the generated MATCH expression carries the quote, not the entity' => static function (): void {
		$client = new SearchQueryCapturingClient();

		$client->search('products', \Dockercart\Request\Query::decode(htmlspecialchars('Dell XPS 13 — 8 GB / 13"', ENT_COMPAT, 'UTF-8')), [
			'wildcard' => true,
			'limit'    => 20,
		]);

		Assert::count(1, $client->queries, 'one SQL statement expected');

		$sql = $client->queries[0];

		Assert::notContains('&quot;', $sql, 'the escaped entity must never reach Manticore');
		Assert::notContains('&amp;', $sql, 'the escaped entity must never reach Manticore');

		// `13"` is escaped for the fulltext syntax and still tokens down to `13`,
		// which is what the index stores for a variant label. The SQL layer doubles
		// that backslash (`13\"`), so accept any depth above one.
		Assert::true(
			(bool)preg_match('/13\\\\+"\s*\|/', $sql),
			'the inch mark must stay escaped-for-MATCH, not entity-encoded: ' . $sql
		);
	},
];
