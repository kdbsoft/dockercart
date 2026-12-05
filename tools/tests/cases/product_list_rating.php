<?php
/**
 * Listing cards must show the same aggregate rating as the product page.
 *
 * Replies are stored in oc_review with rating = 0 and status = 1. A raw
 * AVG(oc_review.rating) therefore drags 4.5 down to 3 as soon as a product gets
 * a reply. The aggregate cache and every listing query must count only approved
 * top-level reviews, and bulk hydration must read that cache.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

if (!class_exists('ReviewRating', false)) {
	require_once DIR_SYSTEM . 'library/review_rating.php';
}

/**
 * Files that build a product rating for a list/card (native listings and the
 * customer storefront API).
 *
 * Blog recommendations are no longer listed here: they render rows from
 * `ModelCatalogProduct::getProductsByIds()` (the catalogue model source below),
 * so they cannot drift into an unfiltered aggregate of their own.
 *
 * @return array<string, string>
 */
function product_list_rating_sources(): array {
	return array(
		'catalog product model'   => 'catalog/model/catalog/product.php',
		'customer storefront API' => 'system/library/dockercart/api/store_catalog.php',
	);
}

/**
 * Pull the WHERE clause out of every `review ... ) AS rating|reviews` aggregate
 * subquery in a source file.
 *
 * @return array<int, string>
 */
function product_list_rating_aggregates(string $source): array {
	preg_match_all('/review`?\s+r\d*\s+WHERE\s+(.+?)\)\s+AS\s+(?:rating|reviews|total)/s', $source, $matches);

	return $matches[1];
}

return [
	'fractional average ignores zero-rating replies' => static function (): void {
		$rating = ReviewRating::average(array(5.0, 4.0, 0.0));

		Assert::same(4.5, $rating, 'two real reviews must not be diluted by a reply');
		Assert::same('4.5', ReviewRating::format($rating));
		Assert::same(array('full' => 4, 'half' => true, 'empty' => 0), ReviewRating::starComponents($rating));
	},

	'every listing aggregate excludes replies' => static function (): void {
		foreach (product_list_rating_sources() as $label => $file) {
			$source = file_get_contents(UPLOAD_DIR . '/' . $file);

			Assert::true($source !== false, $label . ' source is readable');

			$aggregates = product_list_rating_aggregates((string)$source);

			Assert::true(count($aggregates) > 0, $label . ' exposes its rating aggregates for inspection');

			foreach ($aggregates as $aggregate) {
				Assert::contains("status = '1'", $aggregate, $label . ' only counts approved reviews');
				Assert::contains('parent_id IS NULL', $aggregate, $label . ' must never count replies');
			}

			foreach (array('r.status', 'r1.status', 'r2.status') as $alias) {
				Assert::notContains($alias . " = '1' GROUP", (string)$source, $label . ' has no unfiltered review aggregate left');
			}
		}
	},

	'rating sort uses the same aggregate as the cards' => static function (): void {
		$source = (string)file_get_contents(UPLOAD_DIR . '/system/library/dockercart/api/store_catalog.php');
		$start = strpos($source, 'private function orderBy(');
		$end = strpos($source, 'private function productRows(', $start === false ? 0 : $start);

		Assert::true($start !== false && $end !== false, 'the API order builder is present');

		$method = substr($source, $start, $end - $start);

		Assert::contains('AND r.parent_id IS NULL', $method, 'sorting by rating must ignore replies');
		Assert::contains('AND r.rating > 0', $method, 'rating sort matches ReviewRating::average()');
	},

	'bulk listing hydration uses the product-page rating cache' => static function (): void {
		$source = (string)file_get_contents(UPLOAD_DIR . '/catalog/model/catalog/product.php');

		Assert::contains('SELECT product_id, rating, review_count, distribution FROM " . DB_PREFIX . "product_rating', $source);
		Assert::contains('$product_data[$pid][\'rating\'] = $rating;', $source);
		Assert::contains('$product_data[$pid][\'rating_value\'] = ReviewRating::format($rating);', $source);
		Assert::contains('$product_data[$pid][\'reviews\'] = (int)$rating_row[\'review_count\'];', $source);

		$rating_pos = strpos($source, '$product_data[$pid][\'rating\'] = $rating;');
		$cache_pos = strpos($source, '// Per-product cache entry');

		Assert::true($rating_pos !== false && $cache_pos !== false && $rating_pos < $cache_pos, 'the aggregate is applied before the per-product cache write');
	},
];
