<?php
/**
 * Variant label matching (search → variant deep link).
 *
 * A product page can be opened from search at a specific variant
 * (`…/variant-706`): `ModelExtensionModuleDockercartSearch::resolveVariantByQuery()`
 * tokenises the term and scores it against every variant's option-value names.
 * The matching rules live in `Dockercart\Search\VariantLabel`; those are pure
 * functions, and the two bugs they were written for are pinned here:
 *
 *  1. `Adidas Ultraboost Light — Серебро / S` opened the **L** variant. The size
 *     token `S` was dropped because the title "Adidas Ultraboost Light" contains
 *     an "s" (substring!), and `L` was dropped for the same reason ("light").
 *     What remained was `серебро`, which all three Silver variants matched, so the
 *     tie went to whichever row was stored first (sort order put L first).
 *  2. `Apple iPhone 15 Pro — White / 512 GB / 12 GB / 12 months` opened the
 *     24-month variant: `12` is satisfied by "12 GB" in *both* variants, so
 *     counting matched tokens tied and the wrong row won.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

return [
	'variant label: tokens()/\compact() split labels the way the indexer writes them' => static function (): void {
		Assert::same(['8', 'gb', 's'], \Dockercart\Search\VariantLabel::tokens('8 GB / S'));
		Assert::same(['128', 'гб'], \Dockercart\Search\VariantLabel::tokens('128 ГБ'));
		Assert::same(['серебро', 's'], \Dockercart\Search\VariantLabel::tokens('Серебро / S'));
		Assert::same(['white', '512', 'gb'], \Dockercart\Search\VariantLabel::tokens('  White—512_GB  '));
		Assert::same([], \Dockercart\Search\VariantLabel::tokens('/ —'));

		Assert::same('128gb', \Dockercart\Search\VariantLabel::compact('128 GB'));
		Assert::same('12гб', \Dockercart\Search\VariantLabel::compact('12 ГБ'));
		Assert::same('white512gb', \Dockercart\Search\VariantLabel::compact('White / 512 GB'));
	},

	'variant label: a single character is a size, never a substring' => static function (): void {
		// The reported bug: "S" must not match "Silver", "L" must not match "Silver".
		Assert::true(\Dockercart\Search\VariantLabel::matches('s', ['Silver', 'S']));
		Assert::false(\Dockercart\Search\VariantLabel::matches('s', ['Silver', 'L']));
		Assert::false(\Dockercart\Search\VariantLabel::matches('s', ['Silver', 'M']));
		Assert::false(\Dockercart\Search\VariantLabel::matches('l', ['Silver', 'S']));
		Assert::true(\Dockercart\Search\VariantLabel::matches('L', ['Silver', 'L']));

		// Cyrillic labels and digits follow the same rule.
		Assert::true(\Dockercart\Search\VariantLabel::matches('s', ['Серебро', 'S']));
		Assert::false(\Dockercart\Search\VariantLabel::matches('s', ['Серебро', 'L']));
		Assert::true(\Dockercart\Search\VariantLabel::matches('8', ['8 GB']));
		Assert::false(\Dockercart\Search\VariantLabel::matches('8', ['128 GB']));

		Assert::false(\Dockercart\Search\VariantLabel::matches('', ['S']));
	},

	'variant label: longer tokens match infix and without separators' => static function (): void {
		Assert::true(\Dockercart\Search\VariantLabel::matches('128', ['128 GB']));
		Assert::true(\Dockercart\Search\VariantLabel::matches('128gb', ['128 GB']));
		Assert::true(\Dockercart\Search\VariantLabel::matches('гб', ['12 ГБ']));
		Assert::true(\Dockercart\Search\VariantLabel::matches('сереб', ['Серебро', 'S']));
		Assert::false(\Dockercart\Search\VariantLabel::matches('золото', ['Серебро', 'S']));
	},

	'variant label: the token sequence picks the variant when amounts collide' => static function (): void {
		$names = ['White', '512 GB', '12 GB', '12 months'];

		Assert::true(\Dockercart\Search\VariantLabel::matchesSequence(['White', '512', 'GB', '12', 'GB', '12', 'months'], $names));
		Assert::false(\Dockercart\Search\VariantLabel::matchesSequence(['White', '512', 'GB', '12', 'GB', '24', 'months'], $names));

		// A partial query (no size) is not a sequence match — it falls back on scoring.
		Assert::false(\Dockercart\Search\VariantLabel::matchesSequence(['Серебро'], ['Серебро', 'S']));
		Assert::false(\Dockercart\Search\VariantLabel::matchesSequence([], $names));
	},

	'variant label: the search model keeps the size token and compares title words whole' => static function (): void {
		$source = repo_file('upload/catalog/model/extension/module/dockercart_search.php');

		$position = strpos($source, 'private function resolveVariantByQuery(');
		Assert::true($position !== false, 'resolveVariantByQuery() not found');

		$body = substr($source, $position, 6000);

		// The matching rule lives in the library, not in a copy inside the model.
		Assert::contains('\\Dockercart\\Search\\VariantLabel::matches(', $body, 'the model must delegate token matching');
		Assert::contains('\\Dockercart\\Search\\VariantLabel::matchesSequence(', $body, 'the model must prefer the label sequence');

		// Bug 1: single letters were dropped when the *title contained* the letter.
		Assert::notContains('ctype_alpha', $body, 'single-letter tokens must not be filtered by title substring');
		Assert::notContains('mb_strpos($title, $token_lc)', $body, 'title words must be compared as whole words');

		// Title words are collected as a token set.
		Assert::contains('$title_tokens[mb_strtolower($title_token', $body, 'title words must be tokenised');

		// Bug 2: the sequence must be built from the query order.
		Assert::contains('$label_tokens[] = $value_token;', $body, 'the expected label sequence must keep query order');
	},

	'variant label: the storefront card links to the matched variant' => static function (): void {
		$source = repo_file('upload/catalog/controller/product/search.php');

		Assert::contains('resolveVariantsForProducts(', $source, 'the search page must resolve the matched variant');
		Assert::contains("'matched_variant_id'", $source, 'the card must receive the matched variant id');

		$controller = repo_file('upload/catalog/controller/extension/module/dockercart_search.php');

		Assert::contains("'&variant_id=' . (int)\$result['matched_variant_id']", $controller, 'the autocomplete link must carry variant_id');
	},
];
