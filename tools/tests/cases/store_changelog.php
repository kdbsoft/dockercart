<?php
/**
 * Add-ons Store changelogs — rich text rendering and version listing.
 *
 * "What's new in version X" used to be escaped, so a vendor changelog written in
 * HTML showed the markup as literal text. It is now rendered as sanitized HTML
 * (`DockercartExtensionStore::sanitizeHtml()` — store allowlist + event handler
 * and javascript: scrubbing) and the block sits below the description with its
 * own top offset.
 *
 * The portal stores changelogs as plain text (one change per line), which dropped
 * into a <div> collapsed into one run-on paragraph; `changelogHtml()` turns the
 * lines into paragraphs and list items and leaves legacy HTML rows to the
 * sanitizer.
 *
 * The store modal used to print two blocks: the feed changelog (the latest
 * release) and a second list built by walking the newest-first versions array —
 * which, once it met the installed version, kept going and listed the *older*
 * releases as "what's new". The block now shows exactly the target version and
 * the intermediate ones, ordered newest first.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

if (!defined('DIR_STORAGE')) {
	define('DIR_STORAGE', sys_get_temp_dir() . '/dockercart-store-tests/');
}

if (!class_exists('DockercartExtensionStore')) {
	require_once DIR_SYSTEM . 'library/dockercart/extension_store.php';
}

function changelog_store(): DockercartExtensionStore {
	$registry = new Registry();
	$registry->set('db', new FakeDb());

	return new DockercartExtensionStore($registry);
}

/**
 * @return array<int, array<string, string>>
 */
function changelog_versions(): array {
	return [
		['version' => '1.0.0', 'changelog' => '<p>Old release notes</p>'],
		['version' => '1.1.0', 'changelog' => '<p>Added <strong>new block</strong></p><ul><li>one</li></ul>'],
		['version' => '1.2.0', 'changelog' => '<ol><li>first</li></ol>'],
	];
}

return [
	'html: formatting tags survive the sanitizer' => static function (): void {
		$html = DockercartExtensionStore::sanitizeHtml('<p>Added <strong>new</strong> block</p><ul><li>one</li></ul>');

		Assert::contains('<strong>new</strong>', $html);
		Assert::contains('<ul><li>one</li></ul>', $html);
		Assert::notContains('&lt;strong&gt;', $html, 'markup must not be entity-escaped');
	},

	'html: scripts, event handlers and javascript: URLs are removed' => static function (): void {
		$html = DockercartExtensionStore::sanitizeHtml(
			'<script>alert(1)</script><p onclick="evil()">ok</p><a href="javascript:evil()">x</a><img src=x onerror=evil()>'
		);

		Assert::notContains('<script', $html);
		Assert::notContains('alert(1)', $html, 'script contents must not leak as visible text');
		Assert::notContains('onclick', $html);
		Assert::notContains('onerror', $html);
		Assert::notContains('javascript:', $html);
		Assert::contains('ok', $html);
		Assert::contains('href="#"', $html, 'the dangerous URL is neutralized, the link kept');
	},

	'changelog: only versions newer than the installed one are listed' => static function (): void {
		$html = changelog_store()->getChangelogHtml(changelog_versions(), '1.0.0');

		Assert::notContains('v1.0.0', $html, 'the installed version is not "what\'s new"');
		Assert::contains('v1.1.0', $html);
		Assert::contains('v1.2.0', $html);
	},

	'changelog: the installed version itself is skipped as a boundary' => static function (): void {
		$html = changelog_store()->getChangelogHtml(changelog_versions(), '1.1.0');

		Assert::notContains('v1.0.0', $html);
		Assert::notContains('v1.1.0', $html);
		Assert::contains('v1.2.0', $html);
	},

	'changelog: the newest-first API order lists newer releases, not older ones' => static function (): void {
		// The catalog returns versions newest-first. The old walk stopped at the
		// installed version and then kept emitting *older* releases.
		$versions = array_reverse(changelog_versions());

		$html = changelog_store()->getChangelogHtml($versions, '1.0.0');

		Assert::contains('v1.1.0', $html, 'newer releases are still listed');
		Assert::contains('v1.2.0', $html);
		Assert::notContains('v1.0.0', $html, 'the installed release is not "what\'s new"');

		$html = changelog_store()->getChangelogHtml($versions, '1.1.0');

		Assert::notContains('v1.0.0', $html, 'releases older than the installed one must not appear');
		Assert::contains('v1.2.0', $html);
	},

	'changelog: the target version and the intermediate ones, newest first' => static function (): void {
		$html = changelog_store()->getChangelogHtml(changelog_versions(), '1.0.0', '1.2.0');

		Assert::contains('v1.1.0', $html);
		Assert::contains('v1.2.0', $html);
		Assert::notContains('v1.0.0', $html);
		Assert::true(
			strpos($html, 'v1.2.0') < strpos($html, 'v1.1.0'),
			'the version being installed comes before the intermediate ones'
		);
	},

	'changelog: releases above the target are not listed' => static function (): void {
		$html = changelog_store()->getChangelogHtml(changelog_versions(), '1.0.0', '1.1.0');

		Assert::contains('v1.1.0', $html);
		Assert::notContains('v1.2.0', $html, 'a version newer than the target is not part of this update');
	},

	'changelog: a fresh install shows only the target release' => static function (): void {
		$html = changelog_store()->getChangelogHtml(changelog_versions(), '', '1.2.0');

		Assert::contains('v1.2.0', $html);
		Assert::notContains('v1.1.0', $html);
		Assert::notContains('v1.0.0', $html);
	},

	'changelog: the target is the isCurrent row, else the highest version' => static function (): void {
		$store = changelog_store();

		Assert::same('1.2.0', $store->getCurrentVersion(array_reverse(changelog_versions())), 'no flag means the highest version');
		Assert::same('1.1.0', $store->getCurrentVersion([
			['version' => '1.2.0', 'isCurrent' => false],
			['version' => '1.1.0', 'isCurrent' => true],
			['version' => '1.0.0', 'isCurrent' => false],
		]), 'the API flag wins even when the list is not sorted');
		Assert::same('', $store->getCurrentVersion([]));
	},

	'changelog: the body is rendered as HTML, not as escaped text' => static function (): void {
		$html = changelog_store()->getChangelogHtml(changelog_versions(), '1.0.0');

		Assert::contains('<div class="store-changelog-content"><p>Added <strong>new block</strong></p><ul><li>one</li></ul></div>', $html);
		Assert::notContains('&lt;strong&gt;', $html);
		Assert::contains('<ol><li>first</li></ol>', $html, 'ordered lists are part of the allowlist');
	},

	'changelog: an empty changelog produces no version block' => static function (): void {
		$html = changelog_store()->getChangelogHtml([
			['version' => '1.0.0', 'changelog' => ''],
			['version' => '1.1.0', 'changelog' => ''],
		], '1.0.0');

		Assert::same('', $html);
	},

	'changelog: plain text lines become a list, not one run-on paragraph' => static function (): void {
		$html = changelog_store()->getChangelogHtml([
			['version' => '1.0.0', 'changelog' => 'seed'],
			['version' => '1.1.0', 'changelog' => "- First change.\n- Second change."],
		], '1.0.0');

		Assert::contains('<ul><li>First change.</li><li>Second change.</li></ul>', $html, 'each line is its own item');
		Assert::notContains("First change.\n- Second", $html, 'the raw newlines must not reach the page');
	},

	'changelog: paragraphs and bullets render side by side' => static function (): void {
		$html = DockercartExtensionStore::changelogHtml("Intro line.\n\n- one\n- two\n\nClosing line.");

		Assert::same(
			'<p>Intro line.</p><ul><li>one</li><li>two</li></ul><p>Closing line.</p>',
			$html,
			'a list closes on the first non-bullet line'
		);
	},

	'changelog: plain text is escaped, never rendered as markup' => static function (): void {
		$html = DockercartExtensionStore::changelogHtml("- a <script>alert(1)</script>\n- b & c");

		Assert::contains('&lt;script&gt;', $html, 'the tag shows as text');
		Assert::notContains('<script>', $html);
		Assert::contains('b &amp; c', $html, 'ampersands are escaped too');
	},

	'changelog: legacy HTML keeps the sanitizer, no extra wrapping' => static function (): void {
		$html = DockercartExtensionStore::changelogHtml('<p>Old <strong>notes</strong></p><ul><li>one</li></ul>');

		Assert::same('<p>Old <strong>notes</strong></p><ul><li>one</li></ul>', $html);
	},

	'changelog: CRLF bodies and empty bodies' => static function (): void {
		Assert::same('<ul><li>a</li><li>b</li></ul>', DockercartExtensionStore::changelogHtml("- a\r\n- b\r\n"));
		Assert::same('', DockercartExtensionStore::changelogHtml("  \n  "));
	},

	'template: one "what\'s new" block renders the version list' => static function (): void {
		$template = repo_file('upload/admin/view/template/extension/store.twig');

		Assert::contains('$modalChangelog.html(changelogHtml).show();', $template, 'the block must accept markup');
		Assert::contains("text_changelog|escape('js')", $template);
		Assert::notContains('store-modal-update-changelog', $template, 'the second, duplicate changelog block is gone');
		Assert::notContains('text_whats_new', $template);

		$css = repo_file('upload/admin/view/stylesheet/dockercart_store.css');

		Assert::contains(".store-modal-changelog {\n\tmargin-top: 16px;", $css, 'the block needs a top offset');
		Assert::contains('.store-changelog-version {', $css);
		Assert::notContains('.store-modal-update-changelog', $css);
	},

	'controller: rich text from the catalog goes through the shared sanitizer' => static function (): void {
		$controller = repo_file('upload/admin/controller/extension/store.php');

		Assert::contains('DockercartExtensionStore::changelogHtml((string) $offer->changelog)', $controller, 'plain-text changelogs are rendered, not pasted');
		Assert::contains('DockercartExtensionStore::sanitizeHtml((string) $offer->description)', $controller);
		Assert::notContains("strip_tags((string) \$offer->description", $controller, 'the allowlist lives in the library');
		Assert::contains("getChangelogHtml(\$versions, '', \$target_version)", $controller, 'no installed version = the current release only');
		Assert::contains("getChangelogHtml(\$versions, (string) \$offer_data['installed_version'], \$target_version)", $controller, 'an update lists the target and the intermediate releases');
	},
];
