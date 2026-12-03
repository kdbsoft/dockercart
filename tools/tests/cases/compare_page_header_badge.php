<?php
/**
 * The badge in the comparison page's first section is a readable count phrase.
 *
 * The site-wide header keeps its small numeric compare counter; only the hero
 * of `product/compare` swaps the declined «3 товара в сравнении» for the fixed
 * «Товаров в сравнении: 3» wording. The summary card below the hero keeps its
 * declined label, so the two surfaces never fight over the same string.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

return array(
	'comparison page hero badge uses the fixed count phrase' => static function (): void {
		$page = repo_file('upload/catalog/view/theme/dockercart/template/product/compare.twig');
		$controller = repo_file('upload/catalog/controller/product/compare.php');

		$hero_start = strpos($page, '<section class="bg-gradient-to-br');
		$hero_end = strpos($page, '</section>', $hero_start === false ? 0 : $hero_start);

		Assert::true($hero_start !== false && $hero_end !== false, 'the hero section exists');

		$hero = substr($page, $hero_start, $hero_end - $hero_start);
		$below_hero = substr($page, $hero_end);

		Assert::contains('{{ text_compare_count_badge|format(compare_total) }}', $hero, 'the hero renders the fixed phrase');
		Assert::notContains('text_in_comparison', $hero, 'the declined phrase is not used in the hero');
		Assert::contains('{{ text_in_comparison|format(compare_count_label) }}', $below_hero, 'the summary card keeps the declined phrase');

		Assert::contains("\$compare_total = count(\$data['products']);", $controller, 'the controller counts the compared products once');
		Assert::contains("\$data['compare_total'] = \$compare_total;", $controller, 'the raw count reaches the hero');
	},

	'hero badge phrase is translated in every locale' => static function (): void {
		$expected = array(
			'en-gb' => array('Products in comparison: 3', '%s in comparison'),
			'ru-ua' => array('Товаров в сравнении: 3', '%s в сравнении'),
			'uk-ua' => array('Товарів у порівнянні: 3', '%s у порівнянні'),
		);

		foreach ($expected as $locale => $phrases) {
			$strings = read_language_file(UPLOAD_DIR . '/catalog/language/' . $locale . '/product/compare.php');
			$template = (string)($strings['text_compare_count_badge'] ?? '');

			Assert::contains('%s', $template, 'text_compare_count_badge carries the count placeholder in ' . $locale);
			Assert::same($phrases[0], sprintf($template, 3), 'wrong badge wording in ' . $locale);
			Assert::same($phrases[1], (string)($strings['text_in_comparison'] ?? ''), 'the summary phrase survives in ' . $locale);
		}
	},

	'the shared storefront header is untouched' => static function (): void {
		$header = repo_file('upload/catalog/view/theme/dockercart/template/common/header.twig');
		$header_controller = repo_file('upload/catalog/controller/common/header.php');

		Assert::contains('id="compare-total">', $header, 'the site-wide compare icon is still there');
		Assert::notContains('data-compare-count', $header, 'no hero-badge markup leaked into the shared header');
		Assert::notContains('text_compare_count_badge', $header, 'the shared header does not use the hero phrase');
		Assert::notContains('text_compare_badge', $header_controller, 'the shared header controller does not build that phrase');

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$strings = read_language_file(UPLOAD_DIR . '/catalog/language/' . $locale . '/common/header.php');

			Assert::false(isset($strings['text_compare_badge']), 'no badge phrase in common/header.php for ' . $locale);
		}
	},
);
