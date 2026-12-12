<?php
/**
 * Banner slide copy — the old "Subtitle" field is paragraph text, and the
 * accent is a separate short line above the title.
 *
 * The DB column keeps its legacy name (`subtitle`), but nothing user-facing
 * may call it a subtitle any more: the admin form labels it "Text" (a
 * textarea), the storefront controllers expose it as `text` (`subtitle`
 * stays as an alias), and `accent_text` renders as an eyebrow line above
 * the title with a theme-fixed style — no per-slide colour.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * @return string file contents, failing the case when unreadable
 */
function banner_text_accent_source(string $relative_path): string {
	$source = @file_get_contents(REPO_ROOT . '/' . $relative_path);

	Assert::true(is_string($source), $relative_path . ' must be readable');

	return (string)$source;
}

/**
 * Offset of $needle in $haystack, failing the case when absent.
 */
function banner_text_accent_pos(string $needle, string $haystack, string $message): int {
	$pos = strpos($haystack, $needle);

	Assert::true($pos !== false, $message);

	return (int)$pos;
}

return [
	'locales: the slide paragraph is labelled Text, not Subtitle' => static function (): void {
		$expected = [
			'en-gb' => 'Text',
			'ru-ua' => 'Текст',
			'uk-ua' => 'Текст',
		];

		foreach ($expected as $locale => $label) {
			$language = read_language_file(UPLOAD_DIR . '/admin/language/' . $locale . '/design/banner.php');

			Assert::same($label, $language['entry_text'] ?? null, $locale . ': entry_text');
			Assert::false(isset($language['entry_subtitle']), $locale . ': no entry_subtitle key left');
			Assert::true(!empty($language['entry_accent_text']), $locale . ': accent label present');
			Assert::true(!empty($language['help_text']), $locale . ': text help present');
			Assert::true(!empty($language['help_accent_text']), $locale . ': accent help present');
		}
	},

	'form: accent input above a Text textarea, in the static slide and in addSlide()' => static function (): void {
		$form = banner_text_accent_source('upload/admin/view/template/design/banner_form.twig');

		Assert::notContains('entry_subtitle', $form, 'the form must not label the field as a subtitle');
		Assert::notContains('[subtitle]', $form, 'the form must post [text], not the legacy [subtitle]');
		Assert::same(2, substr_count($form, '[accent_text]'), 'accent input in the slide markup and in addSlide()');
		Assert::same(2, substr_count($form, '[text]'), 'text textarea in the slide markup and in addSlide()');

		$accent = banner_text_accent_pos('name="banner_image[{{ language.language_id }}][{{ image_row }}][accent_text]"', $form, 'static accent input');
		$title = banner_text_accent_pos('name="banner_image[{{ language.language_id }}][{{ image_row }}][title]"', $form, 'static title input');
		Assert::true($accent < $title, 'accent field comes before the title field');
	},

	'admin model: accent_text is persisted, text is read back (subtitle column aliased)' => static function (): void {
		$model = banner_text_accent_source('upload/admin/model/design/banner.php');

		Assert::contains("accent_text = '\"", $model, 'insertBannerImage writes accent_text');
		Assert::contains("'accent_text'        =>", $model, 'getBannerImages returns accent_text');
		Assert::contains("'text'               =>", $model, 'getBannerImages exposes the paragraph as text');
		Assert::contains('$banner_image[\'text\']', $model, 'insertBannerImage accepts the text form field');
	},

	'admin controller: the form receives text and accent_text per slide' => static function (): void {
		$controller = banner_text_accent_source('upload/admin/controller/design/banner.php');

		Assert::contains("'accent_text'        =>", $controller, 'getForm passes accent_text to the template');
		Assert::contains("'text'               =>", $controller, 'getForm passes text to the template');
	},

	'catalog controllers: banners expose text + accent_text (subtitle kept as alias)' => static function (): void {
		$files = [
			'upload/catalog/controller/extension/module/banner.php',
			'upload/catalog/controller/extension/module/slideshow.php',
			'upload/catalog/controller/product/category.php',
			'upload/catalog/controller/landing/page.php',
		];

		foreach ($files as $file) {
			$source = banner_text_accent_source($file);

			Assert::contains("'accent_text'", $source, $file . ' exposes accent_text');
			Assert::contains("'text'", $source, $file . ' exposes text');
		}
	},

	'storefront templates: accent renders above the title, text below it' => static function (): void {
		$banner = banner_text_accent_source('upload/catalog/view/theme/dockercart/template/extension/module/banner.twig');
		Assert::true(
			banner_text_accent_pos('<p class="banner-slide__accent">{{ banner.accent_text }}</p>', $banner, 'banner accent') < banner_text_accent_pos('<h2 class="banner-slide__title">', $banner, 'banner title'),
			'banner module: accent above title'
		);
		Assert::contains('banner-slide__accent', $banner, 'banner module: accent class styled in the template');

		$slideshow = banner_text_accent_source('upload/catalog/view/theme/dockercart/template/extension/module/slideshow.twig');
		Assert::true(
			banner_text_accent_pos('{{ banner.accent_text }}', $slideshow, 'slideshow accent') < banner_text_accent_pos('{{ banner.title_html|raw }}', $slideshow, 'slideshow title'),
			'slideshow: accent above title'
		);

		$category = banner_text_accent_source('upload/catalog/view/theme/dockercart/template/product/category.twig');
		Assert::true(
			banner_text_accent_pos('<p class="category-banner__accent">{{ category_banner.accent_text }}</p>', $category, 'category accent') < banner_text_accent_pos('<h2 class="category-banner__title">', $category, 'category title'),
			'category banner: accent above title'
		);
		Assert::contains('category-banner__accent', $category, 'category banner: accent class styled in the template');

		$landing = banner_text_accent_source('upload/catalog/view/theme/dockercart/template/landing/blocks/banner.twig');
		Assert::true(
			banner_text_accent_pos('{{ slide.accent_text }}', $landing, 'landing accent') < banner_text_accent_pos('<h2 class="text-2xl sm:text-4xl', $landing, 'landing title'),
			'landing banner block: accent above title'
		);
	},

	'category AJAX banner HTML mirrors the Twig order (accent, title, text)' => static function (): void {
		$controller = banner_text_accent_source('upload/catalog/controller/product/category.php');

		$start = banner_text_accent_pos('function buildCategoryBannerCardHtml', $controller, 'AJAX banner builder');
		$builder = substr($controller, $start);

		$accent = banner_text_accent_pos('category-banner__accent', $builder, 'AJAX accent');
		$title = banner_text_accent_pos('category-banner__title', $builder, 'AJAX title');
		$text = banner_text_accent_pos('category-banner__text', $builder, 'AJAX text');

		Assert::true($accent < $title && $title < $text, 'AJAX HTML order must match the Twig template');
	},
];
