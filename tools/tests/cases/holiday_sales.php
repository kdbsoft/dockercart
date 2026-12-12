<?php
/**
 * Holiday sales (Dockercart\Catalog\HolidaySales).
 *
 * Campaigns do not own pricing: they materialise ordinary special rows
 * stamped with `campaign_id`. This suite pins:
 *
 *  - the pure discount maths (percent off the stored price, fixed amount in
 *    the product currency, never zero/negative, never stacked over a
 *    cheaper active manual special);
 *  - the campaign lifecycle state and the DATE-column end conversion;
 *  - badge picking (soonest ending campaign wins);
 *  - materialisation against FakeDb: rows carry the campaign stamp and
 *    `auto_renew = 0`, one row per (product|variant x customer group),
 *    inside a transaction, with cheaper-manual and call-for-price skips;
 *  - the wiring guards other suites rely on: every catalogue controller
 *    that passes `has_gift` to a card also passes `holiday_sale`, the
 *    calculator stays campaign-free, the product form protects campaign
 *    rows, locales stay in parity and the route is in the role templates.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Catalog\HolidaySales;

/**
 * @return array<string, callable>
 */
function holidaySaleLangKeys(string $file): array {
	$keys = array();

	if (is_file($file) && preg_match_all("/\\\$_\\['([^']+)'\\]/", (string)file_get_contents($file), $matches)) {
		foreach ($matches[1] as $key) {
			$keys[$key] = true;
		}
	}

	return $keys;
}

function holidaySaleRegistry(FakeDb $db): Registry {
	$registry = new Registry();
	$registry->set('db', $db);

	return $registry;
}

function holidaySaleSale(): array {
	return array(
		'holiday_sale_id' => 7,
		'date_start'      => '2026-11-27 00:00:00',
		'date_end'        => '2026-11-29 23:59:59',
		'discount_type'   => 'percent',
		'discount_value'  => 30.0,
		'priority'        => 1,
		'status'          => 1,
	);
}

return array(
	'percent is taken off the stored price' => static function (): void {
		Assert::same(700.0, HolidaySales::discountedPrice(1000.0, 'percent', 30.0));
		Assert::same(850.0, HolidaySales::discountedPrice(1000.0, 'percent', 15.0));
		Assert::same(0.01, HolidaySales::discountedPrice(0.02, 'percent', 50.0));
	},

	'fixed is subtracted from the stored price' => static function (): void {
		Assert::same(750.0, HolidaySales::discountedPrice(1000.0, 'fixed', 250.0));
		Assert::same(null, HolidaySales::discountedPrice(100.0, 'fixed', 100.0), 'exactly zero is not a price');
		Assert::same(null, HolidaySales::discountedPrice(100.0, 'fixed', 250.0), 'negative results are skipped');
	},

	'invalid discounts produce no candidate' => static function (): void {
		Assert::same(null, HolidaySales::discountedPrice(1000.0, 'percent', 0.0));
		Assert::same(null, HolidaySales::discountedPrice(1000.0, 'percent', 100.0));
		Assert::same(null, HolidaySales::discountedPrice(1000.0, 'percent', 120.0));
		Assert::same(null, HolidaySales::discountedPrice(1000.0, 'fixed', 0.0));
		Assert::same(null, HolidaySales::discountedPrice(0.0, 'percent', 30.0), 'no price, no discount');
		Assert::same(null, HolidaySales::discountedPrice(1000.0, 'bogus', 30.0));
	},

	'isValidDiscount agrees with the form rules' => static function (): void {
		Assert::true(HolidaySales::isValidDiscount('percent', 30.0));
		Assert::false(HolidaySales::isValidDiscount('percent', 0.0));
		Assert::false(HolidaySales::isValidDiscount('percent', 100.0));
		Assert::true(HolidaySales::isValidDiscount('fixed', 250.0));
		Assert::false(HolidaySales::isValidDiscount('fixed', 0.0));
		Assert::false(HolidaySales::isValidDiscount('bogus', 30.0));
	},

	'a campaign never stacks over a cheaper manual special' => static function (): void {
		Assert::true(HolidaySales::shouldApply(1000.0, 700.0, null), 'no manual special');
		Assert::true(HolidaySales::shouldApply(1000.0, 700.0, 800.0), 'campaign is cheaper');
		Assert::true(HolidaySales::shouldApply(1000.0, 700.0, 700.0), 'equal price still badges');
		Assert::false(HolidaySales::shouldApply(1000.0, 700.0, 600.0), 'manual special is cheaper: skip');
		Assert::false(HolidaySales::shouldApply(1000.0, 1000.0, null), 'not a reduction');
		Assert::false(HolidaySales::shouldApply(1000.0, 0.0, null), 'zero is not a price');
	},

	'campaign state follows status and period' => static function (): void {
		$sale = holidaySaleSale();

		Assert::same('scheduled', HolidaySales::state($sale, strtotime('2026-11-26 12:00:00')));
		Assert::same('active', HolidaySales::state($sale, strtotime('2026-11-27 00:00:00')));
		Assert::same('active', HolidaySales::state($sale, strtotime('2026-11-29 23:59:59')));
		Assert::same('ended', HolidaySales::state($sale, strtotime('2026-11-30 00:00:01')));

		$off = $sale;
		$off['status'] = 0;
		Assert::same('disabled', HolidaySales::state($off, strtotime('2026-11-28 12:00:00')));

		$undated = $sale;
		$undated['date_start'] = '0000-00-00 00:00:00';
		$undated['date_end'] = '0000-00-00 00:00:00';
		Assert::same('disabled', HolidaySales::state($undated, strtotime('2026-11-28 12:00:00')));
	},

	'the stored special end covers the whole last day' => static function (): void {
		Assert::same('2026-11-30', HolidaySales::specialDateEnd('2026-11-29 23:59:59'));
		Assert::same('2026-11-30', HolidaySales::specialDateEnd('2026-11-29 12:00:00'));
		Assert::same('2026-11-29', HolidaySales::specialDateEnd('2026-11-29 00:00:00'), 'a midnight end is literal');
		Assert::same('0000-00-00', HolidaySales::specialDateEnd('0000-00-00 00:00:00'));
		Assert::same('2026-11-27', HolidaySales::specialDateStart('2026-11-27 10:00:00'));
	},

	'badge presets resolve and fall back safely' => static function (): void {
		foreach (HolidaySales::BADGE_STYLES as $key => $class) {
			Assert::same($class, HolidaySales::badgeClass($key), $key);
			Assert::true(strpos($class, 'from-') === 0, $key . ' is a gradient start');
		}

		Assert::same(HolidaySales::BADGE_STYLES[HolidaySales::BADGE_STYLE_DEFAULT], HolidaySales::badgeClass('no-such-style'));
		Assert::true(HolidaySales::BADGE_ICONS !== array());
		Assert::contains('tag', implode(',', HolidaySales::BADGE_ICONS), 'the default icon is offered');
	},

	'the soonest ending campaign wins the badge slot' => static function (): void {
		$rows = array(
			array('holiday_sale_id' => 5, 'date_end' => '2026-12-01 00:00:00'),
			array('holiday_sale_id' => 9, 'date_end' => '2026-11-29 00:00:00'),
			array('holiday_sale_id' => 3, 'date_end' => '2026-11-29 00:00:00'),
		);

		$winner = HolidaySales::pickBadge($rows);
		Assert::same(3, (int)$winner['holiday_sale_id'], 'equal ends go to the older campaign');
		Assert::same(null, HolidaySales::pickBadge(array()));
	},

	'materialize writes stamped rows for every customer group' => static function (): void {
		$db = new FakeDb();
		// getRules: categories, manufacturers, products.
		$db->pushResult(array());
		$db->pushResult(array());
		$db->pushResult(array(array('product_id' => 10, 'variant_id' => 0, 'mode' => 1)));
		// buildPlan: products, configurable, variants, groups, active product, active variant.
		$db->pushResult(array(array('product_id' => 10, 'price' => '1000.0000', 'call_for_price' => 0, 'status' => 1)));
		$db->pushResult(array());
		$db->pushResult(array());
		$db->pushResult(array(array('customer_group_id' => 1), array('customer_group_id' => 2)));
		$db->pushResult(array());
		$db->pushResult(array());

		$counts = (new HolidaySales(holidaySaleRegistry($db)))->materialize(holidaySaleSale());

		Assert::same(2, $counts['applied'], 'one row per customer group');
		Assert::same(1, $counts['products']);
		Assert::same(0, $counts['skipped_cheaper']);
		Assert::true($db->hasTransactionStatement(), 'materialisation is transactional');

		$inserts = array_values(array_filter($db->queries, static function (string $sql): bool {
			return strpos($sql, 'INSERT INTO') === 0 && strpos($sql, 'product_special') !== false;
		}));
		Assert::count(2, $inserts);
		Assert::contains("`campaign_id` = '7'", $inserts[0], 'rows carry the campaign stamp');
		Assert::contains("`auto_renew` = '0'", $inserts[0], 'campaign rows never auto-renew');
		Assert::contains("`price` = '700'", $inserts[0], '30% off 1000');
		Assert::contains("`customer_group_id` = '1'", $inserts[0]);
		Assert::contains("`customer_group_id` = '2'", $inserts[1]);

		$deletes = array_values(array_filter($db->queries, static function (string $sql): bool {
			return strpos($sql, 'DELETE FROM') === 0;
		}));
		Assert::count(2, $deletes, 'previous campaign rows are cleared first');
	},

	'materialize skips a group whose manual special is cheaper' => static function (): void {
		$db = new FakeDb();
		$db->pushResult(array());
		$db->pushResult(array());
		$db->pushResult(array(array('product_id' => 10, 'variant_id' => 0, 'mode' => 1)));
		$db->pushResult(array(array('product_id' => 10, 'price' => '1000.0000', 'call_for_price' => 0, 'status' => 1)));
		$db->pushResult(array());
		$db->pushResult(array());
		$db->pushResult(array(array('customer_group_id' => 1), array('customer_group_id' => 2)));
		// Manual special: group 1 already at 600 (< 700 candidate).
		$db->pushResult(array(array('product_id' => 10, 'customer_group_id' => 1, 'price' => '600.0000')));
		$db->pushResult(array());

		$counts = (new HolidaySales(holidaySaleRegistry($db)))->materialize(holidaySaleSale());

		Assert::same(1, $counts['applied'], 'only group 2 gets a campaign row');
	},

	'materialize prices every variant of a configurable product' => static function (): void {
		$db = new FakeDb();
		$db->pushResult(array());
		$db->pushResult(array());
		$db->pushResult(array(array('product_id' => 11, 'variant_id' => 0, 'mode' => 1)));
		$db->pushResult(array(array('product_id' => 11, 'price' => '0.0000', 'call_for_price' => 0, 'status' => 1)));
		$db->pushResult(array(array('product_id' => 11)));
		$db->pushResult(array(
			array('variant_id' => 101, 'product_id' => 11, 'price' => '2000.0000', 'status' => 1),
			array('variant_id' => 102, 'product_id' => 11, 'price' => '3000.0000', 'status' => 1),
		));
		$db->pushResult(array(array('customer_group_id' => 1)));
		$db->pushResult(array());
		$db->pushResult(array());

		$counts = (new HolidaySales(holidaySaleRegistry($db)))->materialize(holidaySaleSale());

		Assert::same(2, $counts['applied'], 'both variants, one group');
		Assert::same(1, $counts['products']);

		$inserts = array_values(array_filter($db->queries, static function (string $sql): bool {
			return strpos($sql, 'INSERT INTO') === 0 && strpos($sql, 'dockercart_product_variant_special') !== false;
		}));
		Assert::count(2, $inserts);
		Assert::contains("`variant_id` = '101'", $inserts[0]);
		Assert::contains("`price` = '1400'", $inserts[0], '30% off the variant price');
		Assert::contains("`price` = '2100'", $inserts[1]);
	},

	'preview counts call-for-price products as skipped, writing nothing' => static function (): void {
		$db = new FakeDb();
		// buildPlan queries only (previewRules takes the rules directly).
		$db->pushResult(array(array('product_id' => 12, 'price' => '0.0000', 'call_for_price' => 1, 'status' => 1)));
		$db->pushResult(array());
		$db->pushResult(array());
		$db->pushResult(array(array('customer_group_id' => 1)));
		$db->pushResult(array());
		$db->pushResult(array());

		$library = new HolidaySales(holidaySaleRegistry($db));
		$counts = $library->previewRules(holidaySaleSale(), array(
			'category_ids'     => array(),
			'manufacturer_ids' => array(),
			'products'         => array(array('product_id' => 12, 'variant_id' => 0, 'mode' => 1)),
		));

		Assert::same(0, $counts['applied']);
		Assert::same(1, $counts['skipped_no_price']);
		Assert::same(0, count(array_filter($db->queries, static function (string $sql): bool {
			return strpos($sql, 'INSERT') === 0 || strpos($sql, 'DELETE') === 0;
		})), 'preview writes nothing');
	},

	'manual excludes beat rules and includes' => static function (): void {
		$db = new FakeDb();
		$library = new HolidaySales(holidaySaleRegistry($db));

		$resolved = $library->resolveTargets(array(
			'category_ids'     => array(),
			'manufacturer_ids' => array(),
			'products'         => array(
				array('product_id' => 10, 'variant_id' => 0, 'mode' => 1),
				array('product_id' => 11, 'variant_id' => 101, 'mode' => 1),
				array('product_id' => 11, 'variant_id' => 0, 'mode' => 0),
			),
		));

		Assert::same(1, $resolved['excluded'], 'product 11 excluded as a whole');
		Assert::same(array(array('product_id' => 10, 'variant_id' => 0)), $resolved['targets']);
	},

	'every card pass-through also carries the badge' => static function (): void {
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(UPLOAD_DIR . '/catalog/controller'));

		foreach ($files as $file) {
			if (!$file->isFile() || substr($file->getFilename(), -4) !== '.php') {
				continue;
			}

			$content = (string)file_get_contents($file->getPathname());
			$gifts = substr_count($content, "'has_gift'");
			$badges = substr_count($content, "'holiday_sale'");

			if ($gifts > 0) {
				Assert::true($badges >= $gifts, $file->getPathname() . ' passes has_gift ' . $gifts . 'x but holiday_sale ' . $badges . 'x');
			}
		}

		$cards = (string)file_get_contents(UPLOAD_DIR . '/system/library/dockercart/catalog/product_cards.php');
		Assert::contains("'holiday_sale'", $cards, 'ProductCards cards carry the badge');

		$model = (string)file_get_contents(UPLOAD_DIR . '/catalog/model/catalog/product.php');
		Assert::contains('badgesForProducts', $model, 'the catalogue model loads badges in bulk');
		Assert::contains("'holiday_sale'", $model, 'normalised rows carry the badge');
	},

	'card templates stack the campaign badge above the sale badge' => static function (): void {
		$card = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/product_card.twig');
		Assert::same(2, substr_count($card, 'product.holiday_sale.href'), 'product_card: list and grid branches');

		$widget = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/product_card_widget.twig');
		Assert::true(substr_count($widget, 'product.holiday_sale') >= 1, 'widget card badges');

		$page = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/product.twig');
		Assert::contains('holiday_sale.badge_class', $page, 'product page badge');
	},

	'the calculator stays campaign-free' => static function (): void {
		$calculator = (string)file_get_contents(UPLOAD_DIR . '/system/library/product_pricing_calculator.php');
		Assert::notContains('campaign_id', $calculator);
		Assert::notContains('holiday', $calculator);

		$presenter = (string)file_get_contents(UPLOAD_DIR . '/system/library/dockercart/catalog/price_presenter.php');
		Assert::notContains('campaign_id', $presenter);
	},

	'the product form cannot wipe campaign rows' => static function (): void {
		$model = (string)file_get_contents(UPLOAD_DIR . '/admin/model/catalog/product.php');
		Assert::contains("product_special WHERE product_id = '\" . (int)\$product_id . \"' AND campaign_id IS NULL", $model, 'manual save keeps campaign rows');
		Assert::contains('campaign_id IS NULL ORDER BY date_added', $model, 'form getter hides campaign rows');

		$configurable = (string)file_get_contents(UPLOAD_DIR . '/system/library/product_configurable.php');
		Assert::contains('AND campaign_id IS NULL', $configurable, 'variant promo save keeps campaign rows');

		$wrapper = (string)file_get_contents(UPLOAD_DIR . '/admin/model/catalog/product_configurable.php');
		Assert::contains("empty(\$row['campaign_id'])", $wrapper, 'admin variant getter filters campaign rows');
	},

	'the migration creates the campaign tables and stamps' => static function (): void {
		$files = glob(REPO_ROOT . '/docker/mysql/migrations/*holiday_sales.sql') ?: array();
		Assert::true($files !== array(), 'migration exists');

		$migration = (string)file_get_contents($files[0]);
		Assert::contains('CREATE TABLE IF NOT EXISTS `oc_dockercart_holiday_sale`', $migration);
		Assert::contains('CREATE TABLE IF NOT EXISTS `oc_dockercart_holiday_sale_description`', $migration);
		Assert::contains('CREATE TABLE IF NOT EXISTS `oc_dockercart_holiday_sale_category`', $migration);
		Assert::contains('CREATE TABLE IF NOT EXISTS `oc_dockercart_holiday_sale_manufacturer`', $migration);
		Assert::contains('CREATE TABLE IF NOT EXISTS `oc_dockercart_holiday_sale_product`', $migration);
		Assert::true(substr_count($migration, '`campaign_id`') >= 2, 'both special tables are stamped');
		Assert::contains('idx_campaign', $migration);
	},

	'locale files stay in parity' => static function (): void {
		$admin_en = holidaySaleLangKeys(UPLOAD_DIR . '/admin/language/en-gb/marketing/holiday_sale.php');
		Assert::same(array_keys($admin_en), array_keys(holidaySaleLangKeys(UPLOAD_DIR . '/admin/language/ru-ua/marketing/holiday_sale.php')), 'admin ru-ua keys');
		Assert::same(array_keys($admin_en), array_keys(holidaySaleLangKeys(UPLOAD_DIR . '/admin/language/uk-ua/marketing/holiday_sale.php')), 'admin uk-ua keys');
		Assert::true(count($admin_en) > 20, 'the admin strings exist');

		$catalog_en = holidaySaleLangKeys(UPLOAD_DIR . '/catalog/language/en-gb/product/holiday_sale.php');
		Assert::same(array_keys($catalog_en), array_keys(holidaySaleLangKeys(UPLOAD_DIR . '/catalog/language/ru-ua/product/holiday_sale.php')), 'catalog ru-ua keys');
		Assert::same(array_keys($catalog_en), array_keys(holidaySaleLangKeys(UPLOAD_DIR . '/catalog/language/uk-ua/product/holiday_sale.php')), 'catalog uk-ua keys');

		foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
			$column = (string)file_get_contents(UPLOAD_DIR . '/admin/language/' . $locale . '/common/column_left.php');
			Assert::contains('text_holiday_sale', $column, $locale . ' menu label');

			$product = (string)file_get_contents(UPLOAD_DIR . '/admin/language/' . $locale . '/catalog/product.php');
			Assert::contains('text_holiday_sale_notice', $product, $locale . ' product-form notice');
		}
	},

	'occasion presets compute the next period' => static function (): void {
		$now = new \DateTimeImmutable('2026-01-15 12:00:00');

		$black_friday = HolidaySales::presetPeriod('black_friday', $now);
		Assert::same('2026-11-27 00:00:00', $black_friday['start'], 'fourth Friday of November 2026');
		Assert::same('2026-11-29 23:59:59', $black_friday['end'], 'through Sunday');
		Assert::same('5', (new \DateTimeImmutable($black_friday['start']))->format('N'), 'starts on a Friday');

		Assert::same('2026-11-30 00:00:00', HolidaySales::presetPeriod('cyber_monday', $now)['start'], 'the Monday after');
		Assert::same('2026-02-12 00:00:00', HolidaySales::presetPeriod('valentines_day', $now)['start']);
		Assert::same('2026-12-24 00:00:00', HolidaySales::presetPeriod('christmas', $now)['start']);
		Assert::same('2026-12-26 23:59:59', HolidaySales::presetPeriod('christmas', $now)['end']);

		$easter = HolidaySales::presetPeriod('easter', $now);
		Assert::same('2026-04-03 00:00:00', $easter['start'], 'Good Friday 2026');
		Assert::same('2026-04-06 23:59:59', $easter['end'], 'Easter Monday 2026');

		Assert::same('2026-05-10 23:59:59', HolidaySales::presetPeriod('mothers_day', $now)['end'], 'second Sunday of May');
		Assert::same('2026-06-21 23:59:59', HolidaySales::presetPeriod('fathers_day', $now)['end'], 'third Sunday of June');
		Assert::same(null, HolidaySales::presetPeriod('no_such_occasion', $now));
	},

	'an ongoing preset period is kept, not skipped to next year' => static function (): void {
		$period = HolidaySales::presetPeriod('new_year', new \DateTimeImmutable('2027-01-01 12:00:00'));
		Assert::same('2026-12-31 00:00:00', $period['start']);
		Assert::same('2027-01-02 23:59:59', $period['end']);

		$next = HolidaySales::presetPeriod('valentines_day', new \DateTimeImmutable('2026-12-12 12:00:00'));
		Assert::same('2027-02-14 23:59:59', $next['end'], 'after February the next Valentine is next year');
	},

	'every preset has localised names and a valid badge' => static function (): void {
		Assert::true(count(HolidaySales::presetIds()) >= 12, 'more occasions than the classic three');

		foreach (HolidaySales::presetIds() as $preset_id) {
			$names = HolidaySales::PRESET_NAMES[$preset_id];
			Assert::same(array('en-gb', 'ru-ua', 'uk-ua'), array_keys($names), $preset_id . ' names in every locale');

			foreach ($names as $code => $name) {
				Assert::true(trim($name) !== '', $preset_id . ' ' . $code . ' name is filled');
			}

			$badge = HolidaySales::PRESET_BADGES[$preset_id];
			Assert::true(isset(HolidaySales::BADGE_STYLES[$badge['style']]), $preset_id . ' style exists');
			Assert::true(in_array($badge['icon'], HolidaySales::BADGE_ICONS, true), $preset_id . ' icon is offered in the form');
		}
	},

	'the badge icon is optional everywhere it renders' => static function (): void {
		foreach (array('product_card.twig', 'product_card_widget.twig') as $template) {
			$source = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/' . $template);
			Assert::contains('{% if product.holiday_sale.badge_icon %}', $source, $template . ' guards the icon');
		}

		$page = (string)file_get_contents(UPLOAD_DIR . '/catalog/view/theme/dockercart/template/product/product.twig');
		Assert::contains('{% if holiday_sale.badge_icon %}', $page, 'product page guards the icon');

		$form = (string)file_get_contents(UPLOAD_DIR . '/admin/view/template/marketing/holiday_sale_form.twig');
		Assert::contains('text_badge_icon_none', $form, 'the form offers an explicit no-icon choice');
	},

	'form hints are icons, never tooltips on the label text' => static function (): void {
		$form = (string)file_get_contents(UPLOAD_DIR . '/admin/view/template/marketing/holiday_sale_form.twig');
		Assert::same(0, preg_match('~data-toggle="tooltip" title="\{\{ help_\w+ \}\}">\{\{ (entry|text)_\w+ \}\}</span>~', $form), 'no hint hangs on a label');
		Assert::true(substr_count($form, 'circle-question-mark') >= 12, 'every hinted field carries the help icon');
	},

	'the CSV template carries the contract header and example rows' => static function (): void {
		$csv = \Dockercart\Admin\HolidaySaleCsv::templateCsv();
		Assert::same("\xEF\xBB\xBF", substr($csv, 0, 3), 'UTF-8 BOM for Excel');

		$lines = array_values(array_filter(explode("\r\n", str_replace("\xEF\xBB\xBF", '', $csv))));
		Assert::same('"sku","name","variant_sku","variant_label","mode"', $lines[0]);
		Assert::count(3, $lines, 'header plus two example rows');
		Assert::contains('"include"', $lines[1]);
		Assert::contains('"exclude"', $lines[2]);
	},

	'the CSV export quotes cells and neutralises formulas' => static function (): void {
		$csv = \Dockercart\Admin\HolidaySaleCsv::productsCsv(array(
			array('sku' => 'A-1', 'name' => '=HYPERLINK("x")', 'variant_sku' => '', 'variant_label' => '', 'mode' => 1),
			array('sku' => 'B-2', 'name' => 'Name, with comma', 'variant_sku' => 'B-2-L', 'variant_label' => 'Size "L"', 'mode' => 0),
		));

		Assert::contains('"\'=HYPERLINK', $csv, 'formula-leading name is apostrophe-prefixed');
		Assert::contains('"Name, with comma"', $csv);
		Assert::contains('"Size ""L"""', $csv, 'embedded quotes are doubled');
		Assert::contains('"exclude"', $csv);
	},

	'CSV headers accept spreadsheet spellings' => static function (): void {
		$header = \Dockercart\Admin\HolidaySaleCsv::headerMap(array("\xEF\xBB\xBFSKU", 'Название', 'Артикул варіанта', 'Варіант', 'Дія'));
		Assert::true(\Dockercart\Admin\HolidaySaleCsv::hasSkuColumn($header));
		Assert::same(0, $header['sku']);
		Assert::same(2, $header['variant_sku']);
		Assert::same(4, $header['mode']);

		Assert::false(\Dockercart\Admin\HolidaySaleCsv::hasSkuColumn(\Dockercart\Admin\HolidaySaleCsv::headerMap(array('name', 'mode'))));

		// Our own export (BOM + quoted header): fgetcsv hands the first
		// cell over as `BOM"sku"` because the BOM hides the enclosure.
		$exported = \Dockercart\Admin\HolidaySaleCsv::headerMap(array("\xEF\xBB\xBF\"sku\"", 'name', 'variant_sku', 'variant_label', 'mode'));
		Assert::same(0, $exported['sku'] ?? -1, 'BOM-quoted first header still maps to sku');
	},

	'a CSV row parses product sku, variant sku and mode' => static function (): void {
		$header = \Dockercart\Admin\HolidaySaleCsv::headerMap(\Dockercart\Admin\HolidaySaleCsv::HEADER);

		$row = \Dockercart\Admin\HolidaySaleCsv::productRow($header, array('SKU-9', 'Widget', '', '', ''));
		Assert::same(null, $row['error']);
		Assert::same('SKU-9', $row['sku']);
		Assert::same('', $row['variant_sku'], 'empty variant sku means the whole product');
		Assert::same(1, $row['mode'], 'empty mode means include');

		$row = \Dockercart\Admin\HolidaySaleCsv::productRow($header, array('SKU-9', 'Widget', 'SKU-9-L', 'L', 'виключити'));
		Assert::same(null, $row['error']);
		Assert::same('SKU-9-L', $row['variant_sku']);
		Assert::same(0, $row['mode'], 'Ukrainian exclude word');

		$row = \Dockercart\Admin\HolidaySaleCsv::productRow($header, array('', 'Widget', 'SKU-9-L', 'L', 'ослучае'));
		Assert::same('bad_mode', $row['error'], 'a variant-sku-only row still validates the mode');
	},

	'malformed CSV rows report their cell instead of guessing' => static function (): void {
		$header = \Dockercart\Admin\HolidaySaleCsv::headerMap(\Dockercart\Admin\HolidaySaleCsv::HEADER);

		$row = \Dockercart\Admin\HolidaySaleCsv::productRow($header, array('', '', '', '', ''));
		Assert::same('missing_sku', $row['error']);

		$row = \Dockercart\Admin\HolidaySaleCsv::productRow($header, array('SKU-1', '', '', '', 'maybe'));
		Assert::same('bad_mode', $row['error']);
		Assert::same('maybe', $row['value']);
	},

	'the form wires template download and CSV import' => static function (): void {
		$controller = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/marketing/holiday_sale.php');
		Assert::contains('function templateCsv()', $controller);
		Assert::contains('function exportProducts()', $controller);
		Assert::contains('function importProducts()', $controller);
		Assert::contains('HolidaySaleCsv::MAX_ROWS', $controller, 'row ceiling on uploads');
		Assert::contains('function resolveCsvArticles', $controller, 'SKUs are resolved server-side');
		Assert::notContains("parsed['product_id']", $controller, 'the file carries articles only, no product ids');

		$form = (string)file_get_contents(UPLOAD_DIR . '/admin/view/template/marketing/holiday_sale_form.twig');
		Assert::contains('holiday-import-file', $form, 'file input');
		Assert::contains('holiday-import-btn', $form, 'import button');
		Assert::contains('template_csv', $form, 'template download link');
		Assert::contains('marketing/holiday_sale/importProducts', $form, 'AJAX endpoint');

		$model = (string)file_get_contents(UPLOAD_DIR . '/admin/model/marketing/holiday_sale.php');
		Assert::contains('function getProductSkus', $model, 'export carries SKUs');
		Assert::contains('function getVariantSkus', $model, 'export carries variant SKUs');
	},

	'the route is in the role templates' => static function (): void {
		$roles = (string)file_get_contents(UPLOAD_DIR . '/system/library/dockercart/roles.php');
		Assert::true(substr_count($roles, "'marketing/holiday_sale'") >= 3, 'seo routes (marketer) + sales manager access/modify');

		$menu = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/common/column_left.php');
		Assert::contains("'marketing/holiday_sale'", $menu);
		Assert::contains('text_holiday_sale', $menu);
	},
	'the sale page controller passes the listing toolbar labels' => static function (): void {
		// The page template (both themes) prints text_sort/text_limit, the
		// view-toggle titles and the empty-state button — every one of them
		// must be assigned here, or the labels render blank.
		$controller = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/holiday_sale.php');

		foreach (['text_sort', 'text_limit', 'text_view_grid', 'text_view_list', 'text_view_table', 'button_continue'] as $key) {
			Assert::contains("\$data['" . $key . "'] = \$this->language->get('" . $key . "')", $controller, $key . ' is assigned to the view');
		}
	},

	'the sale page loads the category language before its own files' => static function (): void {
		// text_view_* live in product/category; the holiday/special files
		// must load after it so their overlapping keys (heading, empty,
		// products) keep winning.
		$controller = (string)file_get_contents(UPLOAD_DIR . '/catalog/controller/product/holiday_sale.php');

		$category = strpos($controller, "load->language('product/category')");
		$holiday = strpos($controller, "load->language('product/holiday_sale')");
		$special = strpos($controller, "load->language('product/special')");

		Assert::true($category !== false && $holiday !== false && $special !== false, 'all three language files are loaded');
		Assert::true($category < $holiday && $holiday < $special, 'category first, then holiday, then special');
	},
);

