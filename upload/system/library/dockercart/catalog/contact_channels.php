<?php
/**
 * Store contact channels for the call-for-price fallback.
 *
 * When the store has no telephone, the "call" call-to-action becomes a
 * "write" one: configured messengers come first (in admin order), the store
 * e-mail is appended last. A messenger without a valid http(s) link and an
 * invalid e-mail are ignored — an unusable channel must never produce an
 * empty button.
 *
 * The same list is consumed by server-rendered templates and by the quick
 * view (via the JSON published in common/header), so there is one ordering
 * rule for the whole storefront.
 *
 * @package    DockerCart
 * @subpackage Library
 */

declare(strict_types=1);

namespace Dockercart\Catalog;

final class ContactChannels {
	/** Theme settings hold ten messenger rows. */
	private const LIMIT = 10;

	/** @var \Registry */
	private $registry;

	public function __construct(\Registry $registry) {
		$this->registry = $registry;
	}

	/**
	 * Ordered, de-duplicated contact channels.
	 *
	 * @return array<int, array{name: string, href: string, type: string}>
	 */
	public function all(): array {
		$config = $this->registry->get('config');
		$channels = array();
		$seen = array();

		if ($config) {
			for ($i = 1; $i <= self::LIMIT; $i++) {
				$link = trim((string)$config->get('dockercart_theme_messenger_' . $i . '_link'));

				if ($link === '' || isset($seen[$link]) || !$this->isHttpUrl($link)) {
					continue;
				}

				$seen[$link] = true;

				$name = trim((string)$config->get('dockercart_theme_messenger_' . $i . '_name'));

				if ($name === '') {
					$name = $this->guessName($link);
				}

				$channels[] = array(
					'name' => $name,
					'href' => $link,
					'type' => 'messenger',
				);
			}

			$email = trim((string)$config->get('config_email'));

			if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && !isset($seen['mailto:' . $email])) {
				$channels[] = array(
					'name' => $email,
					'href' => 'mailto:' . $email,
					'type' => 'email',
				);
			}
		}

		return $channels;
	}

	private function isHttpUrl(string $link): bool {
		$parts = parse_url($link);

		return is_array($parts)
			&& isset($parts['scheme'], $parts['host'])
			&& in_array(strtolower((string)$parts['scheme']), array('http', 'https'), true);
	}

	/**
	 * Best-effort label for a messenger row left unnamed in the admin form.
	 * Brand names are intentionally language-neutral.
	 */
	private function guessName(string $link): string {
		$host = strtolower((string)(parse_url($link, PHP_URL_HOST) ?: ''));

		$brands = array(
			'telegram' => 'Telegram',
			't.me'     => 'Telegram',
			'whatsapp' => 'WhatsApp',
			'wa.me'    => 'WhatsApp',
			'viber'    => 'Viber',
			'vb.me'    => 'Viber',
			'messenger' => 'Messenger',
			'm.me'     => 'Messenger',
			'skype'    => 'Skype',
		);

		foreach ($brands as $needle => $label) {
			if (str_contains($host, $needle)) {
				return $label;
			}
		}

		return '';
	}
}
