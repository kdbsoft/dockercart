<?php
/**
 * Banner dimensions — theme-declared desktop sizes and admin display wiring.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Theme\BannerSizes;
use Dockercart\Theme\Scheme;

return array(
	'banner sizes: declarations expose desktop width and height' => static function (): void {
		$declared = BannerSizes::declared(array(
			'banners' => array(
				'hero' => array(
					'name' => array('en-gb' => 'Hero', 'ru-ua' => 'Герой'),
					'width' => 1920,
					'height' => 600,
				),
				'no-size' => array(
					'name' => array('en-gb' => 'No size'),
					'width' => 0,
					'height' => 0,
				),
			),
		), 'ru-ua');

		Assert::same(array('hero'), array_keys($declared), 'only sized declarations are exposed');
		Assert::same('Герой', $declared['hero']['name'], 'preferred language name');
		Assert::same(1920, $declared['hero']['width'], 'width');
		Assert::same(600, $declared['hero']['height'], 'height');
	},

	'banner sizes: matching prefers bound keys and falls back to names' => static function (): void {
		$document = array(
			'banners' => array(
				'hero' => array('name' => array('en-gb' => 'Hero'), 'width' => 1920, 'height' => 600),
				'promo' => array('name' => array('en-gb' => 'Promo'), 'width' => 800, 'height' => 200),
			),
		);

		Assert::same(array('promo'), BannerSizes::matchKeys($document, array('promo'), array('Hero')), 'explicit binding wins over the name');
		Assert::same(array('hero'), BannerSizes::matchKeys($document, array('missing'), array('  hErO ')), 'name match is case-insensitive');
		Assert::same(array(), BannerSizes::matchKeys($document, array(), array()), 'no data means no match');
	},

	'banner sizes: configured module size is the fallback and labels are formatted' => static function (): void {
		$configured = BannerSizes::fromSetting(array('width' => '1000', 'height' => '300'));

		Assert::same(array('width' => 1000, 'height' => 300), $configured, 'numeric strings from oc_module setting are accepted');
		Assert::same(null, BannerSizes::fromSetting(array('width' => '0', 'height' => '300')), 'zero dimensions are unusable');

		$recommended = BannerSizes::resolve(array('width' => 1920, 'height' => 540), $configured);

		Assert::same('recommended', $recommended['source'] ?? null, 'declared theme size wins');
		Assert::same(1920, $recommended['width'] ?? null, 'recommended width');
		Assert::same('1920 × 540 px', $recommended['label'] ?? null, 'resolved label');

		$fallback = BannerSizes::resolve(null, $configured);

		Assert::same('configured', $fallback['source'] ?? null, 'module setting is the fallback');
		Assert::same('1000 × 300 px', $fallback['label'] ?? null, 'configured label');
		Assert::same(null, BannerSizes::resolve(null, null), 'no sizes at all resolves to null');
		Assert::same('1000×300', BannerSizes::short(1000, 300), 'compact badge label');
		Assert::same('', BannerSizes::label(0, 300), 'invalid size labels empty');
	},

	'banner sizes: the reference theme declares sizes for the four demo banners' => static function (): void {
		$result = Scheme::read(UPLOAD_DIR . '/catalog/view/theme/dockercart/scheme.json');

		Assert::true($result['ok'], 'reference scheme is valid: ' . implode(' | ', $result['errors']));

		$expected = array(
			'slideshow-on-the-homepage' => array(1920, 540),
			'homepage-featured-category' => array(1000, 300),
			'brand-carousel' => array(130, 100),
			'banner-in-categories' => array(280, 400),
		);

		foreach ($expected as $key => $size) {
			$banner = $result['document']['banners'][$key] ?? array();

			Assert::same($size[0], $banner['width'] ?? null, $key . ' width');
			Assert::same($size[1], $banner['height'] ?? null, $key . ' height');
		}
	},

	'banner sizes: locale labels exist in en-gb, ru-ua and uk-ua' => static function (): void {
		$banner_keys = array(
			'text_banner_sizes_card',
			'text_banner_sizes_help',
			'text_no_banner_sizes',
			'text_recommended_size',
			'text_module_size',
			'text_actual_size',
			'text_used_in',
		);
		$layout_keys = array('text_banner_size', 'text_recommended_size', 'text_module_size');

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$banner = read_language_file(UPLOAD_DIR . '/admin/language/' . $locale . '/design/banner.php');
			$layout = read_language_file(UPLOAD_DIR . '/admin/language/' . $locale . '/design/layout.php');

			foreach ($banner_keys as $key) {
				Assert::true(isset($banner[$key]) && $banner[$key] !== '', $locale . ' design/banner misses ' . $key);
			}

			foreach ($layout_keys as $key) {
				Assert::true(isset($layout[$key]) && $layout[$key] !== '', $locale . ' design/layout misses ' . $key);
			}
		}
	},

	'banner sizes: admin banner form, layout builder and JS are wired to the resolver' => static function (): void {
		$banner_controller = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/design/banner.php');
		$banner_form = (string)file_get_contents(UPLOAD_DIR . '/admin/view/template/design/banner_form.twig');
		$layout_controller = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/design/layout.php');
		$builder = (string)file_get_contents(UPLOAD_DIR . '/admin/view/template/design/layout_builder.twig');
		$builder_js = (string)file_get_contents(UPLOAD_DIR . '/admin/view/javascript/dockercart_layout_builder.js');

		Assert::contains('bannerInfo($banner_id', $banner_controller, 'banner controller loads placement sizes');
		Assert::contains('imageDimensions(', $banner_controller, 'banner controller reads actual image dimensions');
		Assert::contains('text_banner_sizes_card', $banner_form, 'banner form renders the sizes card');
		Assert::contains('data-image-size', $banner_form, 'banner form shows actual image sizes');
		Assert::contains('refreshImageSizes', $banner_form, 'banner form refreshes actual sizes after image changes');

		Assert::contains('->moduleSize(', $layout_controller, 'layout controller resolves module banner sizes');
		Assert::contains('bannerSizeData(', $layout_controller, 'layout controller prepares builder size fields');
		Assert::contains('module-size-badge', $builder, 'builder card shows the size badge');
		Assert::contains('data-palette-banner-size-label', $builder, 'palette carries the size metadata');
		Assert::contains('prop-module-size-block', $builder, 'properties panel has a banner size block');
		Assert::contains('bannerSizeLabel', $builder_js, 'builder JS carries the size badge');
		Assert::contains('prop-module-size-block', $builder_js, 'builder JS fills the size block');
	},
);
