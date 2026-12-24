<?php
/**
 * Manticore index schema ⇄ indexer parity (dockercart_search).
 *
 * The RT tables are declared twice: as `rt_field`/`rt_attr_*` lines in
 * `docker/manticore/manticore.conf` (the source of truth — the runtime
 * `CREATE TABLE` fallback cannot set table options on this Manticore build) and
 * as the `$doc` array of every `ModelExtensionModuleDockercartSearch::index*()`
 * method. Nothing at runtime notices when the two drift:
 *
 *   - a document key the table does not declare makes `REPLACE` fail, and
 *     `reindexProducts()` ignores the boolean return — the entity silently never
 *     reaches the index (a search that "just doesn't find that product");
 *   - a declared column the indexer never writes is filled with the type default
 *     and looks like data to whoever reads the result row next.
 *
 * The second half of this file pins the one intentional case: `products.special`
 * is declared but never written, because a special price is per customer group
 * (`oc_product_special.customer_group_id`) and per variant, so one float can only
 * describe one group — and no consumer reads it (filters are store/language/
 * status/category/manufacturer, sorts are price/title/date_added, and cards are
 * built from `ModelCatalogProduct`). Fixing the value would have been dead weight
 * plus one SELECT per (product × language) on every reindex; the column survives
 * only until the next Manticore restart. See `docs/guide.md` §20.
 *
 * Static checks over the repository files — no Manticore, no database.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * Columns declared per RT table in manticore.conf.
 *
 * `rt_field`, `rt_attr_<type>` and the legacy `rt_multi` spellings are all
 * columns of the table as far as a REPLACE statement is concerned, so they land
 * in one set (the products table declares `model`/`sku`/… as both a field and
 * an attribute on purpose).
 *
 * @return array<string, array<int, string>> table name => declared column names
 */
function search_index_conf_columns(): array {
	$tables  = [];
	$current = '';

	foreach (preg_split('/\R/', repo_file('docker/manticore/manticore.conf')) ?: [] as $line) {
		// Comments carry documentation only; they must not be parsed as directives.
		$line = (string)preg_replace('/#.*$/', '', $line);

		if (preg_match('/^\s*table\s+([A-Za-z0-9_]+)\s*\{/', $line, $match)) {
			$current = $match[1];

			$tables[$current] = [];

			continue;
		}

		if (preg_match('/^\s*\}/', $line)) {
			$current = '';

			continue;
		}

		if ($current !== '' && preg_match('/^\s*rt_(?:field|multi|attr_[a-z]+)\s*=\s*([A-Za-z0-9_]+)/', $line, $match)) {
			$tables[$current][] = $match[1];
		}
	}

	$tables = array_map(static function (array $columns): array {
		$columns = array_values(array_unique($columns));

		sort($columns);

		return $columns;
	}, $tables);

	ksort($tables);

	return $tables;
}

/**
 * Body of one method of the admin search model (brace-balanced, so a nested
 * closure or an array literal cannot truncate it).
 */
function search_index_method_body(string $source, string $method): string {
	$needle = 'function ' . $method . '(';
	$start  = strpos($source, $needle);

	if ($start === false) {
		throw new TestFailure('missing method ' . $method . '() in upload/admin/model/extension/module/dockercart_search.php');
	}

	$open = strpos($source, '{', $start);

	if ($open === false) {
		throw new TestFailure($method . '() has no body');
	}

	$depth = 0;
	$length = strlen($source);

	for ($i = $open; $i < $length; $i++) {
		if ($source[$i] === '{') {
			$depth++;
		} elseif ($source[$i] === '}') {
			$depth--;

			if ($depth === 0) {
				return substr($source, $open, $i - $open + 1);
			}
		}
	}

	throw new TestFailure($method . '() body is not balanced');
}

/**
 * Keys of the `$doc` a given index method sends to Manticore.
 *
 * Two shapes exist in the model: the `$doc = [ ... ]` literal and later
 * `$doc['key'] = ...` assignments (`variant_codes`, `variant_labels`,
 * `out_of_stock`).
 *
 * @return array<int, string>
 */
function search_index_doc_keys(string $source, string $method): array {
	$body = search_index_method_body($source, $method);

	preg_match_all("/'([A-Za-z0-9_]+)'\s*=>/", $body, $literal);
	preg_match_all("/\\\$doc\['([A-Za-z0-9_]+)'\]\s*=/", $body, $assigned);

	$keys = array_values(array_unique(array_merge($literal[1], $assigned[1])));

	sort($keys);

	return $keys;
}

const SEARCH_INDEX_MODEL = 'upload/admin/model/extension/module/dockercart_search.php';

return [
	'index docs only send columns the RT tables declare' => static function (): void {
		$conf = search_index_conf_columns();
		$source = repo_file(SEARCH_INDEX_MODEL);

		// `id` is implicit in Manticore (it is the document id, never declared as a column).
		$methods = [
			'indexProduct'      => 'products',
			'indexCategory'     => 'categories',
			'indexManufacturer' => 'manufacturers',
			'indexInformation'  => 'information',
			'indexOrder'        => 'orders',
			'indexCustomer'     => 'customers',
			'indexBlogPost'     => 'blog_posts',
		];

		foreach ($methods as $method => $table) {
			Assert::true(isset($conf[$table]), 'manticore.conf declares no `' . $table . '` table');

			$doc    = search_index_doc_keys($source, $method);
			$undeclared = array_values(array_diff($doc, $conf[$table], ['id']));

			sort($undeclared);

			Assert::same(
				[],
				$undeclared,
				$method . '() writes column(s) the `' . $table . '` table does not declare (REPLACE would fail and the entity would silently never be indexed)'
			);

			Assert::true(in_array('id', $doc, true), $method . '() must send a document id');
		}
	},

	'products declares exactly one column the indexer never writes' => static function (): void {
		$conf   = search_index_conf_columns();
		$source = repo_file(SEARCH_INDEX_MODEL);

		$unused = array_values(array_diff($conf['products'], search_index_doc_keys($source, 'indexProduct')));

		sort($unused);

		// Adding a dead attribute (or dropping `special` from the config) is a decision,
		// not an accident: this list has to be updated together with docs/guide.md §20.
		Assert::same(['special'], $unused, 'products declares unused column(s) — declare only columns a filter, a sort or a result reader uses');
	},

	'special is not written, sorted or queried by the indexer' => static function (): void {
		$model  = repo_file(SEARCH_INDEX_MODEL);
		$source = repo_file('upload/admin/model/extension/module/dockercart_search.php');

		Assert::same([], array_values(array_intersect(['special'], search_index_doc_keys($source, 'indexProduct'))), 'indexProduct() must not write the group-less `special` attribute');

		// The dead lookup itself: a special price is per customer group, so this query
		// never described the buyer who sees the result. Match the SQL, not the prose
		// (the docblock above the `$doc` literal mentions the table on purpose).
		Assert::notContains('FROM " . DB_PREFIX . "product_special', $model, 'the product indexer must not query oc_product_special (a single float cannot describe per-group specials)');

		// Sort keys are whitelisted in applySort() and must exist as attributes; a
		// "sort by special" would silently order by an all-zero column, and
		// ORDER BY on a full-text field (title) fails in Manticore.
		$catalog = repo_file('upload/catalog/model/extension/module/dockercart_search.php');
		$sort_body = search_index_method_body($catalog, 'applySort');

		preg_match_all("/'([a-z0-9_.]+)'\s*=>\s*\[\s*'([a-z0-9_]+)'/", $sort_body, $matches);

		$sorts = array_values(array_unique($matches[2]));

		sort($sorts);

		Assert::same(['date_added', 'price', 'rating', 'sort_model', 'sort_title'], $sorts, 'the storefront sort whitelist changed — every new key must be a declared attribute that is actually written');

		$conf = search_index_conf_columns();
		$doc  = search_index_doc_keys($source, 'indexProduct');

		foreach ($sorts as $sort) {
			Assert::true(in_array($sort, $conf['products'], true), 'sort key `' . $sort . '` is not declared on the products table');
			Assert::true(in_array($sort, $doc, true), 'sort key `' . $sort . '` is not written by indexProduct()');
		}
	},

	'the schema and the guide document the reserved attribute' => static function (): void {
		$conf = repo_file('docker/manticore/manticore.conf');
		$guide = repo_file('docs/guide.md');

		// The column is still in the schema, so the config must say out loud why nobody
		// writes it — otherwise the next reader takes `0` for a real price.
		Assert::contains('rt_attr_float = special', $conf, 'the reserved column must stay declared until the next Manticore restart');
		Assert::contains('NOT written by the indexer', $conf, 'manticore.conf must document the reserved `special` column');

		Assert::contains('`special` is declared but never', $guide, 'docs/guide.md §20 must document the declared-but-unwritten attribute rule');
		Assert::contains('search_index_fields.php', $guide, 'docs/guide.md §20 should point at this guard');
	},
];
