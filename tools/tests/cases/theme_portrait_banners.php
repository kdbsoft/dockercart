<?php
/**
 * Platform theme mobile portrait banner layout.
 *
 * The banner controller ships an explicit portrait image (`image_portrait`)
 * for phones and keeps its own aspect ratio. The base theme's banner module
 * must let that image set the mobile height instead of the fixed landscape
 * pixel height (which the module-id selector used to win with), and the hero
 * slideshow must drop its viewport-height band for portrait slides. Both keep
 * the copy overlay in the same grid cell so a taller copy block grows the
 * slide instead of being clipped.
 *
 * Static checks only: no DB, no HTTP, no framework.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

return array(
	'platform theme: mobile banner image slides keep their natural ratio' => static function (): void {
		$banner = repo_file('upload/catalog/view/theme/dockercart/template/extension/module/banner.twig');

		Assert::contains('{% set has_portrait = banner.image_portrait and not has_video %}', $banner, 'the template marks slides that actually render portrait art');
		Assert::contains('banner-slide--portrait', $banner, 'portrait slides carry the mobile natural-height hook');
		Assert::contains('@media (max-width: 767px) and (orientation: portrait)', $banner, 'natural height only applies while the portrait source is selected');
		Assert::true(
			(bool)preg_match(
				'/#banner-\{\{ module \}\} \.banner-slide--portrait \.banner-slide__media,\s*#banner-\{\{ module \}\} \.banner-slide--portrait \.banner-slide__media \.banner-slide__link\s*\{[^}]*display:\s*grid;[^}]*height:\s*auto;/s',
				$banner
			),
			'portrait slide media stacks image and overlay at natural height'
		);
		Assert::true(
			(bool)preg_match(
				'/#banner-\{\{ module \}\} \.banner-slide--portrait \.banner-slide__media img\s*\{[^}]*width:\s*100%;[^}]*height:\s*auto;[^}]*object-fit:\s*contain;/s',
				$banner
			),
			'portrait image keeps its natural ratio and beats the fixed-height module rule'
		);
		Assert::true(
			(bool)preg_match(
				'/#banner-\{\{ module \}\} \.banner-slide--portrait \.banner-slide__overlay\s*\{[^}]*position:\s*relative;[^}]*align-self:\s*stretch;/s',
				$banner
			),
			'banner overlay stays full-height in the grid cell'
		);
	},

	'platform theme: mobile portrait hero slides keep their natural ratio' => static function (): void {
		$slideshow = repo_file('upload/catalog/view/theme/dockercart/template/extension/module/slideshow.twig');

		Assert::contains('{% set has_portrait = banner.image_portrait and not has_video %}', $slideshow, 'the template marks slides that actually render portrait art');
		Assert::contains('hero-slide--portrait', $slideshow, 'portrait hero slides carry the mobile natural-height hook');
		Assert::contains('@media (max-width: 767px) and (orientation: portrait)', $slideshow, 'natural height only applies while the portrait source is selected');
		Assert::contains('class="hero-copy absolute', $slideshow, 'the copy block is addressable by the portrait grid rule');
		Assert::true(
			(bool)preg_match(
				'/\.hero-root:has\(\.hero-slide--portrait\)\s*\{[^}]*height:\s*auto;[^}]*min-height:\s*0;[^}]*max-height:\s*none;/s',
				$slideshow
			),
			'the hero band switches to natural height when a portrait slide is present'
		);
		Assert::true(
			(bool)preg_match(
				'/\.hero-slide--portrait\s*\{[^}]*display:\s*grid;[^}]*align-items:\s*center;/s',
				$slideshow
			),
			'portrait hero slide stacks media and copy in one grid cell'
		);
		Assert::true(
			(bool)preg_match(
				'/\.hero-slide--portrait > picture img\s*\{[^}]*width:\s*100%;[^}]*height:\s*auto;[^}]*object-fit:\s*contain;/s',
				$slideshow
			),
			'portrait hero image keeps its natural ratio instead of cover-cropping'
		);
		Assert::true(
			(bool)preg_match(
				'/\.hero-slide--portrait > \.hero-copy\s*\{[^}]*position:\s*relative;[^}]*inset:\s*auto;[^}]*align-self:\s*stretch;/s',
				$slideshow
			),
			'hero copy overlays the photo and stretches to the slide cell'
		);
	},
);
