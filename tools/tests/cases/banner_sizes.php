<?php
/**
 * Banner dimensions — theme-declared sizes and admin display wiring.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Theme\BannerSizes;
use Dockercart\Theme\Scheme;

return array(
	'banner sizes: declarations expose primary size and explicit portrait pair only' => static function (): void {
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
		Assert::same(0, $declared['hero']['portrait_width'], 'missing portrait width stays 0');
		Assert::same(0, $declared['hero']['portrait_height'], 'missing portrait height stays 0');

		$explicit = BannerSizes::declared(array(
			'banners' => array(
				'promo' => array(
					'name' => array('en-gb' => 'Promo'),
					'width' => 800,
					'height' => 200,
					'portrait_width' => 900,
					'portrait_height' => 1600,
				),
			),
		));

		Assert::same(900, $explicit['promo']['portrait_width'], 'explicit portrait width is kept');
		Assert::same(1600, $explicit['promo']['portrait_height'], 'explicit portrait height is kept');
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

		Assert::same(
			array('width' => 1000, 'height' => 300, 'portrait_width' => 0, 'portrait_height' => 0),
			$configured,
			'numeric strings from oc_module setting are accepted and no portrait size is invented'
		);
		Assert::same(null, BannerSizes::fromSetting(array('width' => '0', 'height' => '300')), 'zero dimensions are unusable');

		$recommended = BannerSizes::resolve(array('width' => 1920, 'height' => 540), $configured);

		Assert::same('recommended', $recommended['source'] ?? null, 'declared theme size wins');
		Assert::same(1920, $recommended['width'] ?? null, 'recommended width');
		Assert::same(0, $recommended['portrait_width'] ?? null, 'recommended portrait width stays 0 without a declaration');
		Assert::same(0, $recommended['portrait_height'] ?? null, 'recommended portrait height stays 0 without a declaration');
		Assert::same('1920 × 540 px', $recommended['label'] ?? null, 'resolved label');
		Assert::same('', $recommended['portrait_label'] ?? null, 'resolved portrait label stays empty without a declaration');

		$with_portrait = BannerSizes::resolve(array(
			'width' => 1920,
			'height' => 540,
			'portrait_width' => 900,
			'portrait_height' => 1600,
		), $configured);

		Assert::same(900, $with_portrait['portrait_width'] ?? null, 'explicit portrait width is kept');
		Assert::same(1600, $with_portrait['portrait_height'] ?? null, 'explicit portrait height is kept');
		Assert::same('900 × 1600 px', $with_portrait['portrait_label'] ?? null, 'explicit portrait label');

		$fallback = BannerSizes::resolve(null, $configured);

		Assert::same('configured', $fallback['source'] ?? null, 'module setting is the fallback');
		Assert::same('1000 × 300 px', $fallback['label'] ?? null, 'configured label');
		Assert::same('', $fallback['portrait_label'] ?? null, 'configured portrait label stays empty');
		Assert::same(null, BannerSizes::resolve(null, null), 'no sizes at all resolves to null');
		Assert::same('1000×300', BannerSizes::short(1000, 300), 'compact badge label');
		Assert::same('', BannerSizes::label(0, 300), 'invalid size labels empty');
	},

	'banner sizes: orientation is derived from proportions and labels follow the pair' => static function (): void {
		Assert::same('landscape', BannerSizes::orientation(1920, 540), 'wide pair is landscape');
		Assert::same('portrait', BannerSizes::orientation(280, 400), 'tall pair is portrait');
		Assert::same('square', BannerSizes::orientation(500, 500), 'equal pair is square');
		Assert::same('', BannerSizes::orientation(0, 400), 'invalid pair has no orientation');

		$landscape = BannerSizes::labels(array('width' => 1920, 'height' => 540));
		Assert::same('1920 × 540 px', $landscape['primary'], 'primary label');
		Assert::same('landscape', $landscape['orientation'], 'primary orientation');
		Assert::same('', $landscape['portrait'], 'no implicit portrait label');

		$vertical = BannerSizes::labels(array('width' => 280, 'height' => 400));
		Assert::same('280 × 400 px', $vertical['primary'], 'vertical primary label');
		Assert::same('portrait', $vertical['orientation'], 'vertical primary is portrait');
		Assert::same('', $vertical['portrait'], 'vertical primary gets no fabricated second pair');

		$explicit = BannerSizes::labels(array(
			'width' => 1920,
			'height' => 540,
			'portrait_width' => 1080,
			'portrait_height' => 1350,
		));
		Assert::same('1080 × 1350 px', $explicit['portrait'], 'explicit portrait label');

		$empty = BannerSizes::labels(null);
		Assert::same(array('primary' => '', 'orientation' => '', 'portrait' => ''), $empty, 'empty size labels');
	},

	'banner sizes: full-width banners resize images at least to desktop width' => static function (): void {
		Assert::same(1000, BannerSizes::resizeWidth(array('width' => '1000', 'height' => '300')), 'configured width without full width');
		Assert::same(0, BannerSizes::resizeWidth(array('height' => '300')), 'missing width stays zero');
		Assert::same(1920, BannerSizes::resizeWidth(array('width' => '1000', 'height' => '300', 'full_width' => '1')), 'full width lifts the resize width to the desktop minimum');
		Assert::same(BannerSizes::FULL_WIDTH_MIN_WIDTH, BannerSizes::resizeWidth(array('width' => '400', 'height' => '300', 'full_width' => '1')), 'small configured width is lifted');
		Assert::same(2560, BannerSizes::resizeWidth(array('width' => '2560', 'height' => '300', 'full_width' => '1')), 'larger configured width is kept');
		Assert::same(1920, BannerSizes::resizeWidth(array('height' => '300', 'full_width' => '1')), 'missing width still gets the desktop minimum');
	},

	'banner sizes: the reference theme declares explicit portrait pairs only where used' => static function (): void {
		$result = Scheme::read(UPLOAD_DIR . '/catalog/view/theme/dockercart/scheme.json');

		Assert::true($result['ok'], 'reference scheme is valid: ' . implode(' | ', $result['errors']));

		$expected = array(
			'slideshow-on-the-homepage' => array(1920, 540),
			'homepage-featured-category' => array(1920, 300),
			'brand-carousel' => array(130, 100),
			'banner-in-categories' => array(280, 400),
		);

		$expected_portrait = array(
			'slideshow-on-the-homepage' => array(1080, 1200),
			'homepage-featured-category' => array(1080, 831),
			'brand-carousel' => array(0, 0),
			'banner-in-categories' => array(0, 0),
		);

		foreach ($expected as $key => $size) {
			$banner = $result['document']['banners'][$key] ?? array();
			$portrait = $expected_portrait[$key];

			Assert::same($size[0], $banner['width'] ?? null, $key . ' width');
			Assert::same($size[1], $banner['height'] ?? null, $key . ' height');
			Assert::same($portrait[0], $banner['portrait_width'] ?? null, $key . ' portrait width');
			Assert::same($portrait[1], $banner['portrait_height'] ?? null, $key . ' portrait height');
		}

		$raw = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/scheme.json');
		Assert::same(2, substr_count($raw, '"portrait_width"'), 'reference scheme declares portrait widths only for slideshow and featured banner');
		Assert::same(2, substr_count($raw, '"portrait_height"'), 'reference scheme declares portrait heights only for slideshow and featured banner');

		$homepage_setting = array();

		foreach ($result['document']['layout'] ?? array() as $layout) {
			if (($layout['key'] ?? '') !== 'homepage') {
				continue;
			}

			foreach ($layout['modules'] ?? array() as $module) {
				$instance = $module['instance'] ?? array();

				if (($instance['key'] ?? '') === 'banner-homepage-featured-category') {
					$homepage_setting = $instance['setting'] ?? array();
				}
			}
		}

		Assert::same('1920', (string)($homepage_setting['width'] ?? ''), 'homepage banner module width matches its declared size');
		Assert::same('300', (string)($homepage_setting['height'] ?? ''), 'homepage banner module height matches its declared size');
		Assert::same('1', (string)($homepage_setting['full_width'] ?? ''), 'homepage featured banner stays full width');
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
			'text_landscape',
			'text_portrait',
		);
		$layout_keys = array('text_banner_size', 'text_recommended_size', 'text_module_size', 'text_landscape', 'text_portrait');

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$banner = read_language_file(UPLOAD_DIR . '/admin/language/' . $locale . '/design/banner.php');
			$layout = read_language_file(UPLOAD_DIR . '/admin/language/' . $locale . '/design/layout.php');
			$module = read_language_file(UPLOAD_DIR . '/admin/language/' . $locale . '/extension/module/banner.php');

			foreach ($banner_keys as $key) {
				Assert::true(isset($banner[$key]) && $banner[$key] !== '', $locale . ' design/banner misses ' . $key);
			}

			foreach ($layout_keys as $key) {
				Assert::true(isset($layout[$key]) && $layout[$key] !== '', $locale . ' design/layout misses ' . $key);
			}

			foreach (array('help_width', 'help_full_width') as $key) {
				Assert::true(isset($module[$key]) && $module[$key] !== '', $locale . ' extension/module/banner misses ' . $key);
			}

			Assert::notContains('1080', $module['help_width'], $locale . ' help_width no longer promises a 1080 crop');
			Assert::notContains('4:5', $module['help_width'], $locale . ' help_width no longer promises 4:5');
		}
	},

	'banner sizes: admin banner form, layout builder and JS are wired to the resolver' => static function (): void {
		$banner_controller = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/design/banner.php');
		$banner_form = (string)file_get_contents(UPLOAD_DIR . '/admin/view/template/design/banner_form.twig');
		$layout_controller = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/design/layout.php');
		$builder = (string)file_get_contents(UPLOAD_DIR . '/admin/view/template/design/layout_builder.twig');
		$builder_js = (string)file_get_contents(UPLOAD_DIR . '/admin/view/javascript/dockercart_layout_builder.js');
		$module_form = (string)file_get_contents(UPLOAD_DIR . '/admin/view/template/extension/module/banner.twig');

		Assert::contains('bannerInfo($banner_id', $banner_controller, 'banner controller loads placement sizes');
		Assert::contains('imageDimensions(', $banner_controller, 'banner controller reads actual image dimensions');
		Assert::contains('text_banner_sizes_card', $banner_form, 'banner form renders the sizes card');
		Assert::contains('data-image-size', $banner_form, 'banner form shows actual image sizes');
		Assert::contains('refreshImageSizes', $banner_form, 'banner form refreshes actual sizes after image changes');

		Assert::contains('->moduleSize(', $layout_controller, 'layout controller resolves module banner sizes');
		Assert::contains('bannerSizeData(', $layout_controller, 'layout controller prepares builder size fields');
		Assert::contains('banner_recommended_orientation', $layout_controller, 'layout controller exposes the recommended orientation');
		Assert::contains('BannerSizes::labels(', $layout_controller, 'layout controller uses the shared label helper');
		Assert::contains('module-size-badge', $builder, 'builder card shows the size badge');
		Assert::contains('data-palette-banner-size-label', $builder, 'palette carries the size metadata');
		Assert::contains('data-palette-banner-orientation', $builder, 'palette carries the primary orientation metadata');
		Assert::contains('data-palette-banner-recommended-orientation', $builder, 'palette carries the recommended orientation metadata');
		Assert::contains('prop-module-size-block', $builder, 'properties panel has a banner size block');
		Assert::contains('bannerSizeLabel', $builder_js, 'builder JS carries the size badge');
		Assert::contains('bannerOrientation', $builder_js, 'builder JS carries the primary orientation');
		Assert::contains('prop-module-size-block', $builder_js, 'builder JS fills the size block');
		Assert::contains('recommended_label', $banner_form, 'banner form shows the recommended size');
		Assert::contains('recommended_orientation', $banner_form, 'banner form labels the recommended orientation by proportion');
		Assert::contains('recommended_portrait_label', $banner_form, 'banner form shows an explicit portrait recommendation');
		Assert::contains('configured_label', $banner_form, 'banner form shows the configured size');
		Assert::contains('configured_orientation', $banner_form, 'banner form labels the configured orientation by proportion');
		Assert::contains('configured_portrait_label', $banner_form, 'banner form shows an explicit portrait module size');
		Assert::notContains('recommended_landscape_label', $banner_form, 'banner form no longer assumes the primary pair is landscape');
		Assert::contains('data-palette-banner-portrait-size-label', $builder, 'palette carries the explicit portrait size metadata');
		Assert::contains('data-module-banner-portrait-size-label', $builder, 'builder card carries the explicit portrait size metadata');
		Assert::contains('data-module-banner-orientation', $builder, 'builder card carries the primary orientation metadata');
		Assert::contains('data-size-primary', $builder, 'badge carries the primary size label');
		Assert::contains('data-size-portrait', $builder, 'badge carries the explicit portrait label');
		Assert::contains('bannerPortraitSizeLabel', $builder_js, 'builder JS carries the portrait badge');
		Assert::contains('updateViewportSizeLabels', $builder_js, 'viewport switch refreshes the size badges');
		Assert::contains('formatOrientationSizes', $builder_js, 'builder JS formats orientation labels');
		Assert::contains('title="{{ help_width }}"', $module_form, 'module form explains the width field');
		Assert::contains('title="{{ help_full_width }}"', $module_form, 'module form explains the full width field');
	},
);
