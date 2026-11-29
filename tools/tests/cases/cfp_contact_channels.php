<?php
/**
 * Call-for-price fallback: a store without a phone must still be contactable.
 *
 * The "call" button becomes a "write" button when config_telephone is empty.
 * The channels come from Dockercart\Catalog\ContactChannels: configured
 * messengers first (admin order), then the store e-mail. If neither exists,
 * the surfaces fall back to the existing one-click request form — never to
 * an empty tel: link.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Catalog\ContactChannels;

/**
 * @param array<string, mixed> $settings
 */
function cfp_test_registry(array $settings): Registry {
	$config = new Config();

	foreach ($settings as $key => $value) {
		$config->set($key, $value);
	}

	$registry = new Registry();
	$registry->set('config', $config);

	return $registry;
}

/**
 * @return array<string, string>
 */
function cfp_test_language(string $locale): array {
	$_ = array();
	require REPO_ROOT . '/upload/catalog/language/' . $locale . '/common/cfp.php';

	return $_;
}

/**
 * @return array<int, string> repository-relative paths
 */
function cfp_test_button_templates(): array {
	return [
		'upload/catalog/view/theme/dockercart/template/product/product.twig',
		'upload/catalog/view/theme/dockercart/template/product/product_card.twig',
		'upload/catalog/view/theme/dockercart/template/product/product_card_widget.twig',
		'upload/catalog/view/theme/dockercart/template/account/viewed.twig',
		'upload/catalog/view/theme/dockercart/template/blog/post.twig',
	];
}

return [
	'channels: no phone, no messenger and no e-mail means no fallback' => static function (): void {
		$channels = (new ContactChannels(cfp_test_registry([
			'config_telephone' => '',
			'config_email' => '',
		])))->all();

		Assert::same([], $channels);
	},

	'channels: messengers come first, e-mail last' => static function (): void {
		$channels = (new ContactChannels(cfp_test_registry([
			'dockercart_theme_messenger_1_link' => 'https://t.me/dockercart',
			'dockercart_theme_messenger_2_link' => 'https://wa.me/380501112233',
			'config_email' => 'shop@example.com',
		])))->all();

		Assert::count(3, $channels);
		Assert::same(['name' => 'Telegram', 'href' => 'https://t.me/dockercart', 'type' => 'messenger'], $channels[0]);
		Assert::same(['name' => 'WhatsApp', 'href' => 'https://wa.me/380501112233', 'type' => 'messenger'], $channels[1]);
		Assert::same(['name' => 'shop@example.com', 'href' => 'mailto:shop@example.com', 'type' => 'email'], $channels[2]);
	},

	'channels: configured names win over URL guesses' => static function (): void {
		$channels = (new ContactChannels(cfp_test_registry([
			'dockercart_theme_messenger_1_link' => 'https://t.me/dockercart',
			'dockercart_theme_messenger_1_name' => 'Наш Telegram',
		])))->all();

		Assert::count(1, $channels);
		Assert::same('Наш Telegram', $channels[0]['name']);
	},

	'channels: empty, unsafe, duplicate and invalid entries are skipped' => static function (): void {
		$channels = (new ContactChannels(cfp_test_registry([
			'dockercart_theme_messenger_1_link' => '',
			'dockercart_theme_messenger_2_link' => 'javascript:alert(1)',
			'dockercart_theme_messenger_3_link' => 'https://wa.me/380501112233',
			'dockercart_theme_messenger_4_link' => 'https://wa.me/380501112233',
			'config_email' => 'not-an-email',
		])))->all();

		Assert::count(1, $channels);
		Assert::same('WhatsApp', $channels[0]['name']);
	},

	'button: call-for-price visibility no longer depends on a phone number' => static function (): void {
		foreach (cfp_test_button_templates() as $template) {
			$source = repo_file($template);

			Assert::notContains(
				'call_for_price_phone is defined and call_for_price_phone',
				$source,
				$template . ': a zero-price product must stay visible when the store has no phone'
			);
			Assert::contains('and call_for_price_phone', $source, $template . ': the tel: link still needs a phone guard');
			Assert::contains('call_for_price_channels|default([])|length > 0', $source, $template . ': missing write channels');
			Assert::contains('common/partials/cfp_write.twig', $source, $template . ': must use the shared write partial');
		}
	},

	'button: the shared write partial renders every channel and keeps e-mail distinct' => static function (): void {
		$partial = repo_file('upload/catalog/view/theme/dockercart/template/common/partials/cfp_write.twig');

		Assert::contains('{% for cfp_channel in cfp_channels %}', $partial);
		Assert::contains("cfp_channel.type == 'email' ? 'mail' : 'message-circle'", $partial);
		Assert::contains("target=\"_blank\" rel=\"noopener nofollow\"", $partial);
		Assert::contains("|e('html_attr')", $partial);
	},

	'quick view: the same channel list and labels are published to JS' => static function (): void {
		$header = repo_file('upload/catalog/view/theme/dockercart/template/common/header.twig');

		Assert::contains('window.dcLang.call_for_price_channels', $header);
		Assert::contains('window.dcLang.text_cfp_write', $header);
		Assert::contains('window.dcLang.text_cfp_write_hint', $header);

		$quick_view = repo_file('upload/catalog/view/theme/dockercart/javascript/quick-view.js');
		Assert::contains('writeMode', $quick_view);
		Assert::contains("'data-dc-cfp-write-toggle'", $quick_view);

		$cfp_js = repo_file('upload/catalog/view/theme/dockercart/javascript/cfp-request.js');
		Assert::contains('[data-dc-cfp-write-toggle]', $cfp_js);
		Assert::contains('[data-dc-cfp-write-menu]', $cfp_js);
	},

	'locales: write labels exist in en-gb, ru-ua and uk-ua' => static function (): void {
		$english = cfp_test_language('en-gb');
		$keys = array_keys($english);
		sort($keys);

		Assert::same([
			'text_cfp_write',
			'text_cfp_write_email',
			'text_cfp_write_hint',
			'text_cfp_write_messenger',
		], $keys);

		foreach (['ru-ua', 'uk-ua'] as $locale) {
			$translated = cfp_test_language($locale);
			$locale_keys = array_keys($translated);
			sort($locale_keys);

			Assert::same($keys, $locale_keys, $locale . ': cfp label keys differ from en-gb');

			foreach ($keys as $key) {
				Assert::true(trim((string)$translated[$key]) !== '', $locale . ': empty ' . $key);
			}
		}
	},

	'admin: the mode help explains the no-phone fallback in every locale' => static function (): void {
		foreach (['en-gb', 'ru-ua', 'uk-ua'] as $locale) {
			$source = repo_file('upload/admin/language/' . $locale . '/extension/module/dockercart_theme.php');

			Assert::contains('help_call_for_price_mode', $source, $locale . ': missing mode help');
			Assert::true(
				strpos($source, 'e-mail') !== false || strpos($source, 'E-mail') !== false,
				$locale . ': mode help must mention the e-mail fallback'
			);
		}
	},
];
