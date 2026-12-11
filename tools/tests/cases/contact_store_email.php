<?php
/**
 * Contact page: the store e-mail is shown (only when configured).
 *
 * The contact controller used to pass telephone/fax/address to the template
 * but not config_email, so the store e-mail was only visible in the footer.
 * The variable is named store_email (the footer/header convention) because
 * `email` in this controller is the *visitor's* address for the form —
 * reusing it would pre-fill the form with the store address. The value is
 * validated like Dockercart\Catalog\ContactChannels: trim, then
 * FILTER_VALIDATE_EMAIL; empty/invalid means template renders no block.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * @return array<string, string>
 */
function contact_store_email_language(string $locale): array {
	return read_language_file(REPO_ROOT . '/upload/catalog/language/' . $locale . '/information/contact.php');
}

return [
	'controller: store e-mail comes from config_email, validated, as store_email' => static function (): void {
		$controller = repo_file('upload/catalog/controller/information/contact.php');

		Assert::contains("\$data['store_email']", $controller, 'contact controller must pass store_email');
		Assert::contains("\$this->config->get('config_email')", $controller, 'store_email must come from config_email');
		Assert::contains('filter_var($store_email, FILTER_VALIDATE_EMAIL)', $controller, 'store_email must be validated before display');
	},

	'controller: the visitor e-mail form field is untouched' => static function (): void {
		$controller = repo_file('upload/catalog/controller/information/contact.php');

		Assert::contains("\$data['email'] = \$this->customer->getEmail();", $controller, 'the form still defaults to the visitor e-mail');
		Assert::notContains("\$data['store_email'] = \$this->request->post['email']", $controller, 'store_email must never be the visitor address');
	},

	'template: e-mail block is conditional and a mailto link under the telephone' => static function (): void {
		$template = repo_file('upload/catalog/view/theme/dockercart/template/information/contact.twig');

		Assert::contains('{% if store_email %}', $template, 'the block must render only when a store e-mail is configured');
		Assert::contains('mailto:{{ store_email }}', $template);
		Assert::contains('{{ text_email }}', $template);
		Assert::contains('name="email" value="{{ email }}"', $template, 'the form field keeps the visitor e-mail variable');
	},

	'locales: text_email exists and is non-empty in every locale' => static function (): void {
		$expected = [
			'en-gb' => 'E-Mail',
			'ru-ua' => 'Электронная почта',
			'uk-ua' => 'Електронна пошта',
		];

		foreach (['en-gb', 'ru-ua', 'uk-ua'] as $locale) {
			$language = contact_store_email_language($locale);

			Assert::true(array_key_exists('text_email', $language), $locale . ': text_email is missing');
			Assert::same($expected[$locale], (string)$language['text_email'], $locale . ': text_email drifted');
			Assert::true(trim((string)$language['text_email']) !== '', $locale . ': text_email is empty');
		}
	},
];
