<?php
/**
 * Theme brand colour (Dockercart\Catalog\BrandColor).
 *
 * One hex colour chosen in the theme settings is published to the storefront as
 * four CSS custom properties, and — per the feature promise in the admin form —
 * only on paid themes: the bundled free `dockercart` theme hard-codes Tailwind's
 * blue palette and must keep ignoring it.
 *
 * The suite pins
 *  - the accepted spellings (a value that reaches `<head>` is always `#rrggbb`),
 *  - the derivation of hover/soft/contrast, because the admin preview mirrors it
 *    in JavaScript,
 *  - the free-theme rule and the theme directory resolution,
 *  - the wiring: the static catalog event, the admin field with its PRO note and
 *    the three language files.
 *
 * Static + pure checks only: no DB, no HTTP, no framework.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Catalog\BrandColor;

const BRAND_COLOR_TWIG = 'upload/admin/view/template/extension/module/dockercart_theme.twig';
const BRAND_COLOR_CATALOG_CONFIG = 'upload/system/config/catalog.php';
const BRAND_COLOR_EVENT = 'upload/catalog/controller/event/theme_brand.php';
const BRAND_COLOR_THEME_CONTROLLER = 'upload/admin/controller/extension/theme/dockercart.php';

/**
 * Load an admin language file and return its `$_` map.
 *
 * @return array<string, string>
 */
function brand_color_language(string $locale): array {
	$file = REPO_ROOT . '/upload/admin/language/' . $locale . '/extension/module/dockercart_theme.php';

	if (!is_file($file)) {
		throw new TestFailure('missing language file: ' . $locale);
	}

	$language = static function (string $path): array {
		// phpcs:ignore
		$_ = array();
		require $path;

		return $_;
	};

	return $language($file);
}

return array(
	'brand colour: accepted spellings normalise to #rrggbb' => static function (): void {
		Assert::same('#2563eb', BrandColor::normalise('#2563EB'));
		Assert::same('#2563eb', BrandColor::normalise('2563eb'));
		Assert::same('#2563eb', BrandColor::normalise('  #2563eb  '));
		Assert::same('#aabbcc', BrandColor::normalise('#ABC'));
		Assert::same('#aabbcc', BrandColor::normalise('abc'));
	},

	'brand colour: anything that is not hex is rejected' => static function (): void {
		foreach (array('', '   ', null, '#', 'red', 'rgb(37,99,235)', '#12345', '#1234567', '#2563eg', '#2563eb80', 'blue;') as $invalid) {
			Assert::same(null, BrandColor::normalise($invalid), 'must reject ' . json_encode($invalid));
		}
	},

	'brand colour: palette derives hover, soft and contrast from the base' => static function (): void {
		$palette = BrandColor::palette('#2563eb');

		Assert::same('#2563eb', $palette['brand']);
		Assert::same('#2157cf', $palette['hover'], 'hover is the base moved 12% towards black');
		Assert::same('#e9effd', $palette['soft'], 'soft is 10% of the base mixed into white');
		Assert::same('#ffffff', $palette['contrast'], 'a dark base gets white text');
	},

	'brand colour: a light base gets dark text' => static function (): void {
		Assert::same('#111827', BrandColor::palette('#fde047')['contrast']);
		Assert::same('#111827', BrandColor::palette('#ffffff')['contrast']);
		Assert::same('#ffffff', BrandColor::palette('#000000')['contrast']);
	},

	'brand colour: an empty or invalid value falls back to the preview default' => static function (): void {
		Assert::same(BrandColor::DEFAULT_BRAND, BrandColor::palette(null)['brand']);
		Assert::same(BrandColor::DEFAULT_BRAND, BrandColor::palette('')['brand']);
		Assert::same(BrandColor::DEFAULT_BRAND, BrandColor::palette('nonsense')['brand']);
	},

	'brand colour: no colour means no markup on the storefront' => static function (): void {
		Assert::same('', BrandColor::css(null));
		Assert::same('', BrandColor::css(''));
		Assert::same('', BrandColor::css('red'));
	},

	'brand colour: the style block carries exactly the four tokens' => static function (): void {
		$css = BrandColor::css('#2563eb');

		Assert::same(1, substr_count($css, '<style'), 'exactly one <style> element');
		Assert::same(1, substr_count($css, '</style>'), 'the style element must be closed');
		Assert::same(0, substr_count($css, '<script'), 'the colour is CSS only — never script');

		foreach (array('--dc-brand:#2563eb', '--dc-brand-hover:#2157cf', '--dc-brand-soft:#e9effd', '--dc-brand-contrast:#ffffff') as $token) {
			Assert::same(1, substr_count($css, $token), 'missing token ' . $token);
		}

		Assert::same(4, substr_count($css, '--dc-brand'), 'no extra --dc-brand* tokens without a documented consumer');
	},

	'brand colour: the bundled free theme is the only excluded directory' => static function (): void {
		Assert::false(BrandColor::isSupportedBy('dockercart'));
		Assert::false(BrandColor::isSupportedBy(' DockerCart '), 'the exclusion is case- and whitespace-insensitive');
		Assert::false(BrandColor::isSupportedBy(''), 'an unknown theme never receives tokens');
		Assert::true(BrandColor::isSupportedBy('boston'));
	},

	'brand colour: the excluded directory really is the bundled theme directory' => static function (): void {
		$source = repo_file(BRAND_COLOR_THEME_CONTROLLER);
		preg_match("/'theme_dockercart_directory'\\s*=>\\s*'([^']+)'/", $source, $match);

		Assert::same(
			BrandColor::FREE_THEME_DIRECTORY,
			strtolower($match[1] ?? ''),
			'the theme installer must keep pointing at the directory BrandColor excludes'
		);
	},

	'brand colour: theme directory resolution mirrors startup/theme' => static function (): void {
		Assert::same('boston', BrandColor::resolveDirectory('boston', 'boston'));
		Assert::same('boston', BrandColor::resolveDirectory('boston', '  Boston '), 'the configured directory wins, lowercased');
		Assert::same('boston', BrandColor::resolveDirectory('boston', ''), 'the theme code is the fallback');
		Assert::same('', BrandColor::resolveDirectory('', ''));
	},

	'brand colour: the storefront event is registered statically for every theme header' => static function (): void {
		$config = repo_file(BRAND_COLOR_CATALOG_CONFIG);

		Assert::contains("'view/common/header/after' => array(", $config);
		Assert::contains("'event/theme_brand/after'", $config);

		$event = repo_file(BRAND_COLOR_EVENT);

		Assert::contains('BrandColor::isSupportedBy', $event, 'the free-theme rule must be enforced on the storefront path');
		Assert::contains('BrandColor::css', $event, 'the event must publish the tokens');
		Assert::contains("'</head>'", $event, 'the block belongs in <head>');
	},

	'brand colour: the admin form keeps the field, the PRO note and the live preview' => static function (): void {
		$twig = repo_file(BRAND_COLOR_TWIG);

		Assert::contains('name="dockercart_theme_brand_color"', $twig, 'the field must post the setting key');
		Assert::contains('text_brand_color_pro', $twig, 'the "paid themes only" badge must stay');
		Assert::contains('help_brand_color_pro', $twig, 'the badge needs its explanation');
		Assert::contains('data-toggle="tooltip"', $twig, 'the note is a Bootstrap tooltip, not a native title');
		Assert::contains('dc-brand-card__preview', $twig, 'the palette preview must stay');
		Assert::contains('Preview mirror of Dockercart\\Catalog\\BrandColor::palette()', $twig, 'the JS preview must stay documented as a mirror of the PHP palette');
	},

	'brand colour: the admin controller normalises on save and rejects bad input' => static function (): void {
		$source = repo_file('upload/admin/controller/extension/module/dockercart_theme.php');

		Assert::contains("'dockercart_theme_brand_color'         => BrandColor::normalise(", $source, 'the saved value must be normalised');
		Assert::contains("BrandColor::normalise(\$brand_color) === null", $source, 'invalid input must fail validation instead of being dropped');
		Assert::contains("\$this->error['brand_color']", $source);
	},

	'brand colour: every locale ships the same new strings' => static function (): void {
		$keys = array(
			'entry_brand_color',
			'help_brand_color',
			'help_brand_color_pro',
			'text_brand_color_pro',
			'text_brand_color_placeholder',
			'text_brand_color_state_paid',
			'text_brand_color_state_free',
			'text_brand_color_token_brand',
			'text_brand_color_token_hover',
			'text_brand_color_token_soft',
			'text_brand_color_token_contrast',
			'button_brand_color_reset',
			'error_brand_color',
		);

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$language = brand_color_language($locale);

			foreach ($keys as $key) {
				Assert::true(
					isset($language[$key]) && trim((string)$language[$key]) !== '',
					$locale . ' is missing ' . $key
				);
			}

			Assert::contains('%s', $language['text_brand_color_state_paid'], $locale . ' must name the active theme');
			Assert::contains('%s', $language['text_brand_color_state_free'], $locale . ' must name the active theme');
		}
	},
);
