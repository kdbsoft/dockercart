<?php
/**
 * Wishlist/compare store toggles (`config_wishlist_status`,
 * `config_compare_status`, Settings -> Store -> Option).
 *
 * Both features are core OpenCart with no module switch of their own, so the
 * toggle is a `config_*` setting like `config_review_status`. The contract
 * pinned here:
 *
 *  - both default ON (the 20261216 migration seeds `1`; a missing key is
 *    treated as on — existing stores must not lose the features);
 *  - the admin form exists in BOTH setting screens (main + per-store) with
 *    the hidden-0 pattern, because `editSetting('config', …)` rebuilds the
 *    whole code from POST and a missing field would silently drop the key;
 *  - when off, the catalog controllers block every action (page redirect,
 *    JSON error on the AJAX actions) — hiding buttons alone is not enough,
 *    a direct URL must not reach the feature;
 *  - every UI surface is gated on the flag (`|default(1)` keeps surfaces
 *    that do not pass the flag working, the listing controllers are listed
 *    here so a new one cannot forget);
 *  - stored data is never touched by the toggle (this suite cannot run the
 *    controllers, but the gates sit before any mutation — see the ordering
 *    assertions);
 *  - the classic compare toggle does NOT touch the "compare with similar"
 *    block, which keeps its own module switch.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

return array(
	'the migration seeds both toggles on, idempotently' => static function (): void {
		$migration = repo_file('docker/mysql/migrations/20261216_wishlist_compare_status.sql');

		Assert::contains("'config_wishlist_status', '1'", $migration, 'wishlist seeded on');
		Assert::contains("'config_compare_status', '1'", $migration, 'compare seeded on');
		Assert::contains('WHERE NOT EXISTS', $migration, 'the seed is re-runnable');

		foreach (array('config_wishlist_status', 'config_compare_status') as $key) {
			Assert::same(1, substr_count($migration, "`key` = '" . $key . "'"), $key . ': one guarded insert');
		}
	},

	'both admin setting screens carry both toggles with a default-on fallback' => static function (): void {
		foreach (array('setting', 'store') as $controller) {
			$source = repo_file('upload/admin/controller/setting/' . $controller . '.php');

			foreach (array('config_wishlist_status', 'config_compare_status') as $key) {
				$var = $key === 'config_wishlist_status' ? '$wishlist_status' : '$compare_status';

				Assert::contains("\$this->request->post['" . $key . "']", $source, $controller . ': reads POST for ' . $key);
				Assert::contains($var . ' === null ? 1', $source, $controller . ': defaults ' . $key . ' to on before the migration');
			}
		}

		foreach (array('setting/setting.twig', 'setting/store_form.twig') as $template) {
			$source = repo_file('upload/admin/view/template/' . $template);

			foreach (array('config_wishlist_status', 'config_compare_status') as $key) {
				Assert::contains('<input type="hidden" name="' . $key . '" value="0" />', $source, $template . ': hidden 0 for ' . $key);
				Assert::contains('name="' . $key . '" value="1"', $source, $template . ': checkbox for ' . $key);
			}

			// The toggles live in their own section, not inside Reviews (the
			// review precedent only decided the settings screen, not the group).
			$review_at = strpos($source, '{{ text_review }}');
			$own_at = strpos($source, '{{ text_wishlist_compare }}');
			$field_at = strpos($source, 'name="config_wishlist_status"');

			Assert::true($review_at !== false && $own_at !== false && $field_at !== false && $review_at < $own_at && $own_at < $field_at, $template . ': toggles sit in their own section after Reviews');
		}

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			// The per-store form loads its own language file, not setting.php.
			foreach (array('setting', 'store') as $screen) {
				$source = repo_file('upload/admin/language/' . $locale . '/setting/' . $screen . '.php');

				Assert::contains("\$_['entry_wishlist']", $source, $locale . '/' . $screen . ': entry_wishlist label');
				Assert::contains("\$_['entry_compare']", $source, $locale . '/' . $screen . ': entry_compare label');
			}
		}
	},

	'the wishlist controller blocks every action when switched off' => static function (): void {
		$source = repo_file('upload/catalog/controller/account/wishlist.php');

		Assert::contains("\$this->config->get('config_wishlist_status')", $source, 'reads the toggle');
		Assert::same(3, substr_count($source, 'if (!$this->wishlistEnabled())'), 'index, add and remove are all gated');
		Assert::contains("\$this->language->get('error_disabled')", $source, 'AJAX says why it refused');

		// The gate must sit before the first write in add(): the toggle is a
		// shopfront switch, never a data operation.
		$add_at = strpos($source, 'public function add()');
		$gate_at = strpos($source, 'if (!$this->wishlistEnabled())', $add_at);
		$write_at = strpos($source, 'addWishlist(', $add_at);

		Assert::true($gate_at !== false && $write_at !== false && $gate_at < $write_at, 'the add() gate precedes the write');
	},

	'the compare controller blocks every action when switched off' => static function (): void {
		$source = repo_file('upload/catalog/controller/product/compare.php');

		Assert::contains("\$this->config->get('config_compare_status')", $source, 'reads the toggle');
		Assert::same(4, substr_count($source, 'if (!$this->compareEnabled())'), 'index, add, replace and remove are all gated');
		Assert::contains("\$this->language->get('error_disabled')", $source, 'AJAX says why it refused');
	},

	'the disabled message exists in every catalog locale' => static function (): void {
		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			foreach (array('account/wishlist', 'product/compare') as $route) {
				$source = repo_file('upload/catalog/language/' . $locale . '/' . $route . '.php');

				Assert::contains("\$_['error_disabled']", $source, $locale . '/' . $route . ': error_disabled');
			}
		}
	},

	'every storefront surface is gated on the flags' => static function (): void {
		$theme = 'upload/catalog/view/theme/dockercart/template/';

		$header = repo_file($theme . 'common/header.twig');
		Assert::contains('wishlist_status|default(1)', $header, 'header wishlist badge');
		Assert::contains('compare_status|default(1)', $header, 'header compare badge');
		Assert::contains('window.dcWishlistEnabled', $header, 'header publishes the wishlist flag to JS');
		Assert::contains('window.dcCompareEnabled', $header, 'header publishes the compare flag to JS');

		$footer = repo_file($theme . 'common/footer.twig');
		Assert::contains('wishlist_status|default(1)', $footer, 'footer wishlist link');
		Assert::contains('compare_status|default(1)', $footer, 'footer compare link');

		Assert::contains('wishlist_status|default(1)', repo_file($theme . 'account/account.twig'), 'cabinet wishlist tile');
		Assert::contains('wishlist_status|default(1)', repo_file($theme . 'extension/module/account.twig'), 'account module menu link');
		Assert::contains('wishlist_status|default(1)', repo_file($theme . 'common/cart.twig'), 'cart template wishlist JS');

		$product = repo_file($theme . 'product/product.twig');
		Assert::contains('wishlist_status|default(1)', $product, 'product page wishlist button');
		Assert::contains('compare_status|default(1)', $product, 'product page compare button and window.compare');

		foreach (array('product/product_card.twig', 'product/product_card_widget.twig') as $card) {
			$source = repo_file($theme . $card);

			Assert::contains('wishlist_status|default(1)', $source, $card . ': card wishlist button');
			Assert::contains('data-card-actions', $source, $card . ': card actions anchor for JS-injected compare buttons');
		}

		// The "compare with similar" block keeps its own module switch; only
		// its "Compare all" link (into the classic page) follows the toggle.
		$similar = repo_file($theme . 'product/partials/compare_similar.twig');
		Assert::contains('compare_status|default(1)', $similar, 'compare-all button follows the classic toggle');
		Assert::contains('id="dc-compare-all"', $similar, 'the button still exists when the toggle is on');
	},

	'listing controllers pass the wishlist flag and skip the read when off' => static function (): void {
		$controllers = array(
			'upload/catalog/controller/product/category.php',
			'upload/catalog/controller/product/search.php',
			'upload/catalog/controller/product/special.php',
			'upload/catalog/controller/product/manufacturer.php',
			'upload/catalog/controller/product/new_arrivals.php',
			'upload/catalog/controller/product/product.php',
			'upload/catalog/controller/extension/module/featured.php',
			'upload/catalog/controller/extension/module/latest.php',
			'upload/catalog/controller/extension/module/bestseller.php',
			'upload/catalog/controller/extension/module/special.php',
		);

		foreach ($controllers as $controller) {
			$source = repo_file($controller);

			Assert::contains("\$data['wishlist_status']", $source, $controller . ': exposes the flag');
			Assert::contains("!empty(\$data['wishlist_status'])", $source, $controller . ': skips the wishlist read when off');
		}
	},

	'quick-view JS honours both toggles and anchors compare without wishlist' => static function (): void {
		$source = repo_file('upload/catalog/view/theme/dockercart/javascript/quick-view.js');

		Assert::contains('window.dcWishlistEnabled === false', $source, 'wishlist entry points bail out');
		Assert::contains('window.dcCompareEnabled === false', $source, 'compare entry points bail out');
		Assert::contains("[data-card-actions]", $source, 'compare buttons anchor on the wrapper, not the wishlist button');
	},
);
