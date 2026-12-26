<?php
/**
 * Named logo variants exposed by the common header, footer and checkout.
 *
 * `$data['logo']` is the legacy, theme-agnostic logo consumed by meta tags and
 * old templates: it always resolves to the theme light logo. `logo_light` is
 * the same value, `logo_dark` is the theme dark logo and never falls back to
 * the light artwork (that would show a dark/light logo on the wrong surface).
 * The favicon comes from the theme favicon master through the same resolver.
 *
 * All three files must read `Dockercart\Theme\Branding`; the removed per-store
 * `config_logo` / `config_icon` settings must not come back.
 *
 * The admin form mirrors this: the dark-background logo previews on dark only
 * and the light-background logo on light only, inline with the image picker —
 * showing each artwork on the opposite background only proves it vanishes.
 *
 * Static scan only: no DB, no image files, no HTTP.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

const LOGO_HEADER_CONTROLLER = 'upload/catalog/controller/common/header.php';
const LOGO_FOOTER_CONTROLLER = 'upload/catalog/controller/common/footer.php';
const LOGO_CHECKOUT_CONTROLLER = 'upload/catalog/controller/checkout/dockercart_checkout.php';

return [
	'header: logos and favicon come from the theme branding resolver' => static function (): void {
		$source = repo_file(LOGO_HEADER_CONTROLLER);

		Assert::contains('use Dockercart\\Theme\\Branding;', $source);
		Assert::contains("\$data['logo'] = Branding::url(\$server, Branding::lightLogo(\$this->config));", $source);
		Assert::contains("\$data['logo_light'] = \$data['logo'];", $source);
		Assert::contains("\$data['logo_dark'] = Branding::url(\$server, Branding::darkLogo(\$this->config));", $source);
		Assert::contains('$favicon_source = Branding::favicon($this->config);', $source);
		Assert::notContains('config_logo', $source);
		Assert::notContains('config_icon', $source);
		Assert::notContains('dockercart_theme_logo_', $source);
	},

	'header: the dark variant never falls back to the light logo' => static function (): void {
		$source = repo_file(LOGO_HEADER_CONTROLLER);

		Assert::notContains("\$data['logo_dark'] = \$data['logo']", $source);
	},

	'footer: logo variants come from the theme branding resolver' => static function (): void {
		$source = repo_file(LOGO_FOOTER_CONTROLLER);

		Assert::contains('Branding::lightLogo($this->config)', $source);
		Assert::contains("\$data['logo_light'] = \$data['logo'];", $source);
		Assert::contains('Branding::darkLogo($this->config)', $source);
		Assert::notContains('config_logo', $source);
		Assert::notContains('config_icon', $source);
		Assert::notContains('dockercart_theme_logo_', $source);
	},

	'footer: the dark variant never falls back to the light logo' => static function (): void {
		$source = repo_file(LOGO_FOOTER_CONTROLLER);

		Assert::notContains("\$data['logo_dark'] = \$data['logo']", $source);
	},

	'checkout: logo and favicon come from the theme branding resolver' => static function (): void {
		$source = repo_file(LOGO_CHECKOUT_CONTROLLER);

		Assert::contains('Branding::lightLogo($this->config)', $source);
		Assert::contains('Branding::favicon($this->config)', $source);
		Assert::notContains('config_logo', $source);
		Assert::notContains('config_icon', $source);
		Assert::notContains('dockercart_theme_logo_', $source);
	},

	'admin form: each logo previews only on its own background, in the picker row' => static function (): void {
		$twig = repo_file('upload/admin/view/template/extension/module/dockercart_theme.twig');

		Assert::contains('id="preview-logo-dark-dark"', $twig, 'the dark logo must preview on dark');
		Assert::contains('id="preview-logo-light-light"', $twig, 'the light logo must preview on light');
		Assert::notContains('preview-logo-dark-light', $twig, 'the dark logo must not preview on light');
		Assert::notContains('preview-logo-light-dark', $twig, 'the light logo must not preview on dark');
		Assert::notContains('dc-logo-previews', $twig, 'there is one inline preview per card, not a previews row');
		Assert::same(2, substr_count($twig, 'class="dc-logo-preview dc-logo-preview--'), 'exactly one preview per logo card');

		foreach (array('dark' => 'dark', 'light' => 'light') as $variant => $background) {
			$thumb = strpos($twig, 'id="thumb-logo-' . $variant . '"');
			$preview = strpos($twig, 'id="preview-logo-' . $variant . '-' . $background . '"');
			$help = strpos($twig, '{{ help_logo_' . $variant . ' }}');

			Assert::true(
				$thumb !== false && $preview !== false && $help !== false && $thumb < $preview && $preview < $help,
				$variant . ' preview must sit in the picker row, between the thumbnail and the help text'
			);
		}
	},
];
