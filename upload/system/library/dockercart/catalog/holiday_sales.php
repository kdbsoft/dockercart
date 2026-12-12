<?php
/**
 * Holiday sales: named marketing campaigns ("Black Friday", "Cyber Monday",
 * Valentine's Day, ...) that materialise a percentage/fixed discount into
 * the existing special-price tables and surface a badge on the storefront.
 *
 * The campaign owns no pricing rules of its own. Applying one writes
 * ordinary rows into `oc_product_special` /
 * `oc_dockercart_product_variant_special` stamped with `campaign_id`, so
 * `ProductPricingCalculator`, `PricePresenter`, the cart and multi-currency
 * keep working unchanged; the stamp is what lets a campaign be re-applied
 * or removed without touching hand-written specials, and the product form
 * filters campaign rows out of its manual promo panel.
 *
 * Discount semantics (pure, unit-tested below the fold):
 *  - percent is taken off the stored base price (product or variant);
 *  - fixed is subtracted in the product's own currency, because stored special
 *    prices are denominated in `oc_product.currency_id`;
 *  - a candidate that is not below the current price, below/equal zero, or
 *    not below an already active manual special is skipped — a campaign may
 *    never raise a price or stack on top of a cheaper manual special.
 *
 * @package    DockerCart
 * @subpackage Library
 */

declare(strict_types=1);

namespace Dockercart\Catalog;

final class HolidaySales {
	public const TABLE_SALE = 'dockercart_holiday_sale';
	public const TABLE_DESCRIPTION = 'dockercart_holiday_sale_description';
	public const TABLE_CATEGORY = 'dockercart_holiday_sale_category';
	public const TABLE_MANUFACTURER = 'dockercart_holiday_sale_manufacturer';
	public const TABLE_PRODUCT = 'dockercart_holiday_sale_product';

	public const TYPE_PERCENT = 'percent';
	public const TYPE_FIXED = 'fixed';

	public const STATE_DISABLED = 'disabled';
	public const STATE_SCHEDULED = 'scheduled';
	public const STATE_ACTIVE = 'active';
	public const STATE_ENDED = 'ended';

	/**
	 * Priority written on generated special rows when the campaign does not
	 * set one. Same as the aggregates' default so that, at equal priority,
	 * the catalogue picks the cheaper price (a manual special that is
	 * cheaper still wins).
	 */
	public const SPECIAL_PRIORITY = 1;

	/**
	 * Badge gradient presets: style key (stored on the campaign) => the
	 * Tailwind gradient classes rendered on the card. The classes live in
	 * PHP on purpose — Tailwind scans PHP/Twig, so they land in the built
	 * stylesheet, unlike a free-text class stored in the database.
	 *
	 * @var array<string, string>
	 */
	public const BADGE_STYLES = array(
		'black'   => 'from-gray-900 to-black',
		'red'     => 'from-red-600 to-rose-600',
		'pink'    => 'from-pink-500 to-rose-500',
		'violet'  => 'from-violet-600 to-purple-600',
		'emerald' => 'from-emerald-600 to-teal-600',
		'amber'   => 'from-amber-500 to-orange-600',
	);

	public const BADGE_STYLE_DEFAULT = 'black';

	/**
	 * Lucide icon names offered for the badge (verified against the bundled
	 * lucide.min.js icon set).
	 *
	 * @var array<int, string>
	 */
	public const BADGE_ICONS = array(
		'tag',
		'zap',
		'heart',
		'sparkles',
		'party-popper',
		'gift',
		'snowflake',
		'flame',
		'egg',
		'flower-2',
		'graduation-cap',
		'ghost',
		'sun',
		'flag',
		'laptop',
	);

	public const BADGE_ICON_DEFAULT = 'tag';

	/** @var \Registry */
	private $registry;

	/** @var object */
	private $db;

	/**
	 * @param \Registry|\stdClass $registry anything with a `get($key)`
	 */
	public function __construct($registry) {
		$this->registry = $registry;
		$this->db = $registry->get('db');
	}

	// ────────────────────────────────────────────────────────────
	//  Pure rules (unit-tested, no framework)
	// ────────────────────────────────────────────────────────────

	/**
	 * The price a campaign would write for one stored base price, or null
	 * when there is nothing worth writing (no discount, zero/negative
	 * result).
	 *
	 * @param float  $base_price    stored price, product currency
	 * @param string $discount_type self::TYPE_PERCENT|self::TYPE_FIXED
	 * @param float  $discount_value percent 0..100 or fixed amount
	 */
	public static function discountedPrice(float $base_price, string $discount_type, float $discount_value): ?float {
		if ($base_price <= 0 || $discount_value <= 0) {
			return null;
		}

		if ($discount_type === self::TYPE_PERCENT) {
			if ($discount_value >= 100) {
				return null;
			}

			$candidate = round($base_price * (1 - ($discount_value / 100)), 4);
		} elseif ($discount_type === self::TYPE_FIXED) {
			$candidate = round($base_price - $discount_value, 4);
		} else {
			return null;
		}

		return $candidate > 0 ? $candidate : null;
	}

	/**
	 * May a campaign row be written over this base price?
	 *
	 * The candidate must be a real reduction and must not lose against the
	 * price of an already active manual special (equal is allowed: same
	 * price, but the badge is the point of the campaign).
	 *
	 * @param float   $base_price       stored base price
	 * @param float   $candidate        result of discountedPrice()
	 * @param mixed   $active_special   active manual special price or null
	 */
	public static function shouldApply(float $base_price, float $candidate, $active_special): bool {
		if ($candidate <= 0 || $candidate >= $base_price) {
			return false;
		}

		if ($active_special === null || $active_special === '') {
			return true;
		}

		return $candidate <= (float)$active_special;
	}

	/**
	 * Campaign lifecycle state for admin lists and storefront gating.
	 *
	 * @param array<string, mixed> $sale campaign row (`status`, `date_start`, `date_end`)
	 * @param int                  $now  unix timestamp
	 */
	public static function state(array $sale, int $now): string {
		if (empty($sale['status'])) {
			return self::STATE_DISABLED;
		}

		$start = self::timestamp($sale['date_start'] ?? '');
		$end = self::timestamp($sale['date_end'] ?? '');

		if ($start <= 0 && $end <= 0) {
			return self::STATE_DISABLED;
		}

		if ($start > 0 && $now < $start) {
			return self::STATE_SCHEDULED;
		}

		if ($end > 0 && $now > $end) {
			return self::STATE_ENDED;
		}

		return self::STATE_ACTIVE;
	}

	/**
	 * Stored special-table `date_end` for a campaign end datetime.
	 *
	 * The special tables keep DATE columns and the calculator treats the
	 * price as active while `date_end > NOW()`, so a plain DATE of the last
	 * campaign day would switch the discount off at its midnight. The
	 * stored value is therefore the day after the campaign's last day
	 * (a campaign ending exactly at midnight is taken literally).
	 */
	public static function specialDateEnd(string $date_end): string {
		$ts = self::timestamp($date_end);

		if ($ts <= 0) {
			return '0000-00-00';
		}

		if ((int)date('H', $ts) === 0 && (int)date('i', $ts) === 0 && (int)date('s', $ts) === 0) {
			return date('Y-m-d', $ts);
		}

		return date('Y-m-d', $ts + 86400);
	}

	public static function specialDateStart(string $date_start): string {
		$ts = self::timestamp($date_start);

		return $ts > 0 ? date('Y-m-d', $ts) : '0000-00-00';
	}

	/**
	 * Gradient classes for a stored badge style key.
	 */
	public static function badgeClass(string $style): string {
		return self::BADGE_STYLES[$style] ?? self::BADGE_STYLES[self::BADGE_STYLE_DEFAULT];
	}

	/**
	 * Pick the badge to show when a product sits in several active
	 * campaigns: the one ending soonest (shortest promotion) wins, ties go
	 * to the older campaign (lower id).
	 *
	 * @param array<int, array<string, mixed>> $rows badge rows with `holiday_sale_id`, `date_end`
	 * @return array<string, mixed>|null
	 */
	public static function pickBadge(array $rows): ?array {
		$winner = null;
		$winner_end = null;

		foreach ($rows as $row) {
			$end = self::timestamp((string)($row['date_end'] ?? ''));

			if ($winner === null
				|| $end < $winner_end
				|| ($end === $winner_end && (int)$row['holiday_sale_id'] < (int)$winner['holiday_sale_id'])) {
				$winner = $row;
				$winner_end = $end;
			}
		}

		return $winner;
	}

	/**
	 * Occasion presets for the campaign form: a starting point (localised
	 * name, next period, badge), never a rule — the operator edits every
	 * field afterwards. Keys are stable ids; names are keyed by language
	 * code and fall back to en-gb downstream.
	 *
	 * @var array<string, array<string, string>>
	 */
	public const PRESET_NAMES = array(
		'black_friday'      => array('en-gb' => 'Black Friday', 'ru-ua' => 'Чёрная пятница', 'uk-ua' => 'Чорна пʼятниця'),
		'cyber_monday'      => array('en-gb' => 'Cyber Monday', 'ru-ua' => 'Киберпонедельник', 'uk-ua' => 'Кіберпонеділок'),
		'christmas'         => array('en-gb' => 'Christmas Sale', 'ru-ua' => 'Рождественская распродажа', 'uk-ua' => 'Різдвяний розпродаж'),
		'new_year'          => array('en-gb' => 'New Year Sale', 'ru-ua' => 'Новогодняя распродажа', 'uk-ua' => 'Новорічний розпродаж'),
		'valentines_day'    => array('en-gb' => 'Valentine\'s Day', 'ru-ua' => 'День святого Валентина', 'uk-ua' => 'День святого Валентина'),
		'womens_day'        => array('en-gb' => 'Women\'s Day Sale', 'ru-ua' => 'Распродажа к 8 марта', 'uk-ua' => 'Розпродаж до 8 березня'),
		'easter'            => array('en-gb' => 'Easter Sale', 'ru-ua' => 'Пасхальная распродажа', 'uk-ua' => 'Великодній розпродаж'),
		'halloween'         => array('en-gb' => 'Halloween Sale', 'ru-ua' => 'Хэллоуин', 'uk-ua' => 'Гелловін'),
		'mothers_day'       => array('en-gb' => 'Mother\'s Day', 'ru-ua' => 'День матери', 'uk-ua' => 'День матері'),
		'fathers_day'       => array('en-gb' => 'Father\'s Day', 'ru-ua' => 'День отца', 'uk-ua' => 'День батька'),
		'singles_day'       => array('en-gb' => 'Singles\' Day (11.11)', 'ru-ua' => 'День холостяка (11.11)', 'uk-ua' => 'День одинака (11.11)'),
		'back_to_school'    => array('en-gb' => 'Back to School', 'ru-ua' => 'К школе', 'uk-ua' => 'До школи'),
		'independence_day'  => array('en-gb' => 'Independence Day Sale', 'ru-ua' => 'Распродажа ко Дню независимости', 'uk-ua' => 'Розпродаж до Дня незалежності'),
		'st_nicholas'       => array('en-gb' => 'St. Nicholas Day', 'ru-ua' => 'День святого Николая', 'uk-ua' => 'День святого Миколая'),
		'summer_sale'       => array('en-gb' => 'Summer Sale', 'ru-ua' => 'Летняя распродажа', 'uk-ua' => 'Літній розпродаж'),
		'winter_sale'       => array('en-gb' => 'Winter Sale', 'ru-ua' => 'Зимняя распродажа', 'uk-ua' => 'Зимовий розпродаж'),
	);

	/**
	 * Suggested badge per preset id (style key + Lucide icon).
	 *
	 * @var array<string, array{style: string, icon: string}>
	 */
	public const PRESET_BADGES = array(
		'black_friday'     => array('style' => 'black', 'icon' => 'zap'),
		'cyber_monday'     => array('style' => 'violet', 'icon' => 'laptop'),
		'christmas'        => array('style' => 'red', 'icon' => 'gift'),
		'new_year'         => array('style' => 'emerald', 'icon' => 'party-popper'),
		'valentines_day'   => array('style' => 'pink', 'icon' => 'heart'),
		'womens_day'       => array('style' => 'pink', 'icon' => 'flower-2'),
		'easter'           => array('style' => 'emerald', 'icon' => 'egg'),
		'halloween'        => array('style' => 'black', 'icon' => 'ghost'),
		'mothers_day'      => array('style' => 'pink', 'icon' => 'flower-2'),
		'fathers_day'      => array('style' => 'amber', 'icon' => 'gift'),
		'singles_day'      => array('style' => 'red', 'icon' => 'flame'),
		'back_to_school'   => array('style' => 'amber', 'icon' => 'graduation-cap'),
		'independence_day' => array('style' => 'emerald', 'icon' => 'flag'),
		'st_nicholas'      => array('style' => 'red', 'icon' => 'gift'),
		'summer_sale'      => array('style' => 'amber', 'icon' => 'sun'),
		'winter_sale'      => array('style' => 'emerald', 'icon' => 'snowflake'),
	);

	/**
	 * @return array<int, string>
	 */
	public static function presetIds(): array {
		return array_keys(self::PRESET_NAMES);
	}

	/**
	 * Next period of an occasion preset (the ongoing one when today is
	 * inside it), as `Y-m-d H:i:s` strings with the end at 23:59:59.
	 *
	 * @return array{start: string, end: string}|null
	 */
	public static function presetPeriod(string $preset_id, \DateTimeImmutable $now): ?array {
		if (!isset(self::PRESET_NAMES[$preset_id])) {
			return null;
		}

		$year = (int)$now->format('Y');
		$fallback = null;

		for ($candidate = $year - 1; $candidate <= $year + 2; $candidate++) {
			$period = self::presetPeriodForYear($preset_id, $candidate);

			if ($period === null) {
				continue;
			}

			$fallback = $period;
			$end = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $period['end']);

			if ($end !== false && $end >= $now) {
				return $period;
			}
		}

		return $fallback;
	}

	/**
	 * Period anchored in a given calendar year (the New Year sale starts in
	 * December and ends in January of the next one).
	 *
	 * @return array{start: string, end: string}|null
	 */
	private static function presetPeriodForYear(string $preset_id, int $year): ?array {
		$base = null;
		$start_offset = 0;
		$end_offset = 0;

		switch ($preset_id) {
			case 'black_friday':
				$base = self::nthWeekdayOfMonth($year, 11, 5, 4);
				$end_offset = 2;
				break;
			case 'cyber_monday':
				$base = self::nthWeekdayOfMonth($year, 11, 5, 4)->modify('+3 days');
				break;
			case 'christmas':
				$base = self::fixedDate($year, 12, 25);
				$start_offset = -1;
				$end_offset = 1;
				break;
			case 'new_year':
				$base = self::fixedDate($year, 12, 31);
				$end_offset = 2;
				break;
			case 'valentines_day':
				$base = self::fixedDate($year, 2, 14);
				$start_offset = -2;
				break;
			case 'womens_day':
				$base = self::fixedDate($year, 3, 8);
				$start_offset = -2;
				break;
			case 'easter':
				$base = self::easterSunday($year);
				$start_offset = -2;
				$end_offset = 1;
				break;
			case 'halloween':
				$base = self::fixedDate($year, 10, 31);
				$start_offset = -2;
				break;
			case 'mothers_day':
				$base = self::nthWeekdayOfMonth($year, 5, 7, 2);
				$start_offset = -3;
				break;
			case 'fathers_day':
				$base = self::nthWeekdayOfMonth($year, 6, 7, 3);
				$start_offset = -3;
				break;
			case 'singles_day':
				$base = self::fixedDate($year, 11, 11);
				break;
			case 'back_to_school':
				$base = self::fixedDate($year, 9, 1);
				$start_offset = -4;
				break;
			case 'independence_day':
				$base = self::fixedDate($year, 8, 24);
				$start_offset = -1;
				break;
			case 'st_nicholas':
				$base = self::fixedDate($year, 12, 19);
				$start_offset = -2;
				break;
			case 'summer_sale':
				$base = self::fixedDate($year, 6, 1);
				$end_offset = 6;
				break;
			case 'winter_sale':
				$base = self::fixedDate($year, 1, 2);
				$end_offset = 7;
				break;
			default:
				return null;
		}

		$start = $base->modify(sprintf('%+d days', $start_offset));
		$end = $base->modify(sprintf('%+d days', $end_offset));

		return array(
			'start' => $start->format('Y-m-d') . ' 00:00:00',
			'end'   => $end->format('Y-m-d') . ' 23:59:59',
		);
	}

	private static function fixedDate(int $year, int $month, int $day): \DateTimeImmutable {
		$date = \DateTimeImmutable::createFromFormat('!Y-m-d', sprintf('%04d-%02d-%02d', $year, $month, $day));

		return $date === false ? new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day)) : $date;
	}

	/**
	 * Nth weekday of a month; ISO weekday (1 = Monday .. 7 = Sunday).
	 */
	private static function nthWeekdayOfMonth(int $year, int $month, int $iso_weekday, int $nth): \DateTimeImmutable {
		$first = self::fixedDate($year, $month, 1);
		$offset = ($iso_weekday - (int)$first->format('N') + 7) % 7;

		return $first->modify('+' . ($offset + ($nth - 1) * 7) . ' days');
	}

	/**
	 * Western (Gregorian) Easter Sunday via the Anonymous Gregorian computus.
	 */
	private static function easterSunday(int $year): \DateTimeImmutable {
		$a = $year % 19;
		$b = intdiv($year, 100);
		$c = $year % 100;
		$d = intdiv($b, 4);
		$e = $b % 4;
		$f = intdiv($b + 8, 25);
		$g = intdiv($b - $f + 1, 3);
		$h = (19 * $a + $b - $d - $g + 15) % 30;
		$i = intdiv($c, 4);
		$k = $c % 4;
		$l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
		$m = intdiv($a + 11 * $h + 22 * $l, 451);
		$month = intdiv($h + $l - 7 * $m + 114, 31);
		$day = (($h + $l - 7 * $m + 114) % 31) + 1;

		return self::fixedDate($year, $month, $day);
	}

	/**
	 * Is the discount definition itself valid? Shared by admin validation
	 * and preview so the form and the materialiser agree.
	 */
	public static function isValidDiscount(string $type, float $value): bool {
		if ($type === self::TYPE_PERCENT) {
			return $value > 0 && $value < 100;
		}

		if ($type === self::TYPE_FIXED) {
			return $value > 0;
		}

		return false;
	}

	/**
	 * @param mixed $value
	 */
	private static function timestamp($value): int {
		if ($value === null || $value === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') {
			return 0;
		}

		$ts = strtotime((string)$value);

		return $ts === false ? 0 : $ts;
	}

	// ────────────────────────────────────────────────────────────
	//  Database layer
	// ────────────────────────────────────────────────────────────

	/**
	 * @return array<string, mixed>|null
	 */
	public function getSale(int $holiday_sale_id): ?array {
		$query = $this->db->query(
			"SELECT * FROM `" . DB_PREFIX . self::TABLE_SALE . "`"
			. " WHERE `holiday_sale_id` = '" . (int)$holiday_sale_id . "' LIMIT 1"
		);

		return $query->row ? (array)$query->row : null;
	}

	/**
	 * Per-language name/description of one campaign.
	 *
	 * @return array<int, array{name: string, description: string}>
	 */
	public function getDescriptions(int $holiday_sale_id): array {
		$result = array();

		foreach ($this->rows(
			"SELECT `language_id`, `name`, `description` FROM `" . DB_PREFIX . self::TABLE_DESCRIPTION . "`"
			. " WHERE `holiday_sale_id` = '" . (int)$holiday_sale_id . "'"
		) as $row) {
			$result[(int)$row['language_id']] = array(
				'name'        => (string)($row['name'] ?? ''),
				'description' => (string)($row['description'] ?? ''),
			);
		}

		return $result;
	}

	/**
	 * Rules of one campaign as plain id lists.
	 *
	 * @return array{category_ids: array<int, int>, manufacturer_ids: array<int, int>, products: array<int, array{product_id: int, variant_id: int, mode: int}>}
	 */
	public function getRules(int $holiday_sale_id): array {
		$categories = $this->idList(
			"SELECT `category_id` FROM `" . DB_PREFIX . self::TABLE_CATEGORY . "` WHERE `holiday_sale_id` = '" . (int)$holiday_sale_id . "' ORDER BY `category_id` ASC"
		);
		$manufacturers = $this->idList(
			"SELECT `manufacturer_id` FROM `" . DB_PREFIX . self::TABLE_MANUFACTURER . "` WHERE `holiday_sale_id` = '" . (int)$holiday_sale_id . "' ORDER BY `manufacturer_id` ASC"
		);

		$products = array();
		$query = $this->db->query(
			"SELECT `product_id`, `variant_id`, `mode` FROM `" . DB_PREFIX . self::TABLE_PRODUCT . "`"
			. " WHERE `holiday_sale_id` = '" . (int)$holiday_sale_id . "' ORDER BY `product_id` ASC, `variant_id` ASC, `mode` DESC"
		);

		foreach ((array)$query->rows as $row) {
			$products[] = array(
				'product_id' => (int)$row['product_id'],
				'variant_id' => (int)$row['variant_id'],
				'mode'       => (int)$row['mode'],
			);
		}

		return array(
			'category_ids'     => $categories,
			'manufacturer_ids' => $manufacturers,
			'products'         => $products,
		);
	}

	/**
	 * Resolve selection rules to concrete targets.
	 *
	 * Categories match with their descendants (`oc_category_path`, the same
	 * reach the category page uses). A manual variant include narrows a
	 * configurable product to that variant; a manual exclude (whole product
	 * or single variant) always wins over rules and includes.
	 *
	 * @param array{category_ids?: array<int, int>, manufacturer_ids?: array<int, int>, products?: array<int, array<string, mixed>>} $rules
	 * @return array{targets: array<int, array{product_id: int, variant_id: int}>, excluded: int}
	 */
	public function resolveTargets(array $rules): array {
		$included = array();
		$variant_includes = array();
		$excluded_products = array();
		$excluded_variants = array();

		foreach ((array)($rules['products'] ?? array()) as $row) {
			$product_id = (int)($row['product_id'] ?? 0);
			$variant_id = (int)($row['variant_id'] ?? 0);
			$mode = (int)($row['mode'] ?? 1);

			if ($product_id <= 0) {
				continue;
			}

			if ($mode === 0) {
				if ($variant_id > 0) {
					$excluded_variants[$product_id][$variant_id] = true;
				} else {
					$excluded_products[$product_id] = true;
				}
			} elseif ($variant_id > 0) {
				$variant_includes[$product_id][$variant_id] = true;
				$included[$product_id] = true;
			} else {
				$included[$product_id] = true;
			}
		}

		$category_ids = array_values(array_unique(array_map('intval', (array)($rules['category_ids'] ?? array()))));

		if ($category_ids) {
			foreach ($this->idList(
				"SELECT DISTINCT ptc.`product_id` FROM `" . DB_PREFIX . "product_to_category` ptc"
				. " INNER JOIN `" . DB_PREFIX . "category_path` cp ON (cp.`category_id` = ptc.`category_id`)"
				. " WHERE cp.`path_id` IN (" . implode(',', $category_ids) . ")"
			) as $product_id) {
				$included[$product_id] = true;
			}
		}

		$manufacturer_ids = array_values(array_unique(array_map('intval', (array)($rules['manufacturer_ids'] ?? array()))));

		if ($manufacturer_ids) {
			foreach ($this->idList(
				"SELECT `product_id` FROM `" . DB_PREFIX . "product` WHERE `manufacturer_id` IN (" . implode(',', $manufacturer_ids) . ")"
			) as $product_id) {
				$included[$product_id] = true;
			}
		}

		$targets = array();
		$excluded = 0;

		foreach (array_keys($included) as $product_id) {
			if (isset($excluded_products[$product_id])) {
				$excluded++;
				continue;
			}

			if (!empty($variant_includes[$product_id])) {
				foreach (array_keys($variant_includes[$product_id]) as $variant_id) {
					if (empty($excluded_variants[$product_id][$variant_id])) {
						$targets[] = array('product_id' => (int)$product_id, 'variant_id' => (int)$variant_id);
					}
				}
			} else {
				$targets[] = array('product_id' => (int)$product_id, 'variant_id' => 0);
			}
		}

		return array('targets' => $targets, 'excluded' => $excluded);
	}

	/**
	 * Dry-run the materialisation: same plan, no writes. Returns the
	 * counters the admin preview shows.
	 *
	 * @param array<string, mixed> $sale
	 * @return array{applied: int, skipped_cheaper: int, skipped_no_price: int, excluded: int, products: int}
	 */
	public function preview(array $sale): array {
		$holiday_sale_id = (int)($sale['holiday_sale_id'] ?? 0);

		return $this->previewRules($sale, $this->getRules($holiday_sale_id));
	}

	/**
	 * Dry-run against posted (not yet saved) rules — the admin form's live
	 * preview, for a campaign that may not have an id yet.
	 *
	 * @param array<string, mixed> $sale
	 * @param array<string, mixed> $rules
	 * @return array{applied: int, skipped_cheaper: int, skipped_no_price: int, excluded: int, products: int}
	 */
	public function previewRules(array $sale, array $rules): array {
		$resolved = $this->resolveTargets($rules);
		$plan = $this->buildPlan($sale, $resolved['targets']);

		return array(
			'applied'           => $plan['applied'],
			'skipped_cheaper'   => $plan['skipped_cheaper'],
			'skipped_no_price'  => $plan['skipped_no_price'],
			'excluded'          => $resolved['excluded'],
			'products'          => $plan['products'],
		);
	}

	/**
	 * (Re)write this campaign's special rows from the current prices and
	 * rules, in one transaction. Manual specials (`campaign_id IS NULL`)
	 * are never touched; generated rows always carry `auto_renew = 0`.
	 *
	 * @param array<string, mixed> $sale
	 * @return array{applied: int, skipped_cheaper: int, skipped_no_price: int, excluded: int, products: int}
	 */
	public function materialize(array $sale): array {
		$holiday_sale_id = (int)($sale['holiday_sale_id'] ?? 0);
		$resolved = $this->resolveTargets($this->getRules($holiday_sale_id));
		$plan = $this->buildPlan($sale, $resolved['targets']);

		$this->db->query("START TRANSACTION");

		try {
			$this->deleteGeneratedRows($holiday_sale_id);

			foreach ($plan['rows'] as $row) {
				if ($row['type'] === 'variant') {
					$this->db->query(
						"INSERT INTO `" . DB_PREFIX . "dockercart_product_variant_special`"
						. " SET `variant_id` = '" . (int)$row['variant_id'] . "'"
						. ", `customer_group_id` = '" . (int)$row['customer_group_id'] . "'"
						. ", `priority` = '" . (int)$row['priority'] . "'"
						. ", `price` = '" . (float)$row['price'] . "'"
						. ", `date_start` = '" . $this->db->escape((string)$row['date_start']) . "'"
						. ", `date_end` = '" . $this->db->escape((string)$row['date_end']) . "'"
						. ", `auto_renew` = '0'"
						. ", `campaign_id` = '" . $holiday_sale_id . "'"
						. ", `date_added` = NOW()"
					);
				} else {
					$this->db->query(
						"INSERT INTO `" . DB_PREFIX . "product_special`"
						. " SET `product_id` = '" . (int)$row['product_id'] . "'"
						. ", `customer_group_id` = '" . (int)$row['customer_group_id'] . "'"
						. ", `priority` = '" . (int)$row['priority'] . "'"
						. ", `price` = '" . (float)$row['price'] . "'"
						. ", `date_start` = '" . $this->db->escape((string)$row['date_start']) . "'"
						. ", `date_end` = '" . $this->db->escape((string)$row['date_end']) . "'"
						. ", `auto_renew` = '0'"
						. ", `campaign_id` = '" . $holiday_sale_id . "'"
						. ", `date_added` = NOW()"
					);
				}
			}

			$this->db->query("COMMIT");
		} catch (\Throwable $e) {
			$this->db->query("ROLLBACK");
			throw $e;
		}

		$this->flushMemo();

		return array(
			'applied'           => $plan['applied'],
			'skipped_cheaper'   => $plan['skipped_cheaper'],
			'skipped_no_price'  => $plan['skipped_no_price'],
			'excluded'          => $resolved['excluded'],
			'products'          => $plan['products'],
		);
	}

	/**
	 * Delete every special row this campaign generated (both tables).
	 */
	public function removeGenerated(int $holiday_sale_id): void {
		$this->deleteGeneratedRows($holiday_sale_id);
		$this->flushMemo();
	}

	/**
	 * Number of distinct products a campaign currently prices (any group),
	 * for the admin list. Counts generated rows inside the campaign period
	 * window only — stale rows of an ended campaign do not inflate it on
	 * reactivation day one... they are rewritten by materialize() anyway.
	 */
	public function productCount(int $holiday_sale_id): int {
		$query = $this->db->query(
			"SELECT COUNT(DISTINCT `product_id`) AS `total` FROM `" . DB_PREFIX . "product_special`"
			. " WHERE `campaign_id` = '" . (int)$holiday_sale_id . "'"
		);
		$total = (int)($query->row['total'] ?? 0);

		$query = $this->db->query(
			"SELECT COUNT(DISTINCT pv.`product_id`) AS `total`"
			. " FROM `" . DB_PREFIX . "dockercart_product_variant_special` vs"
			. " INNER JOIN `" . DB_PREFIX . "product_variant` pv ON (pv.`variant_id` = vs.`variant_id`)"
			. " WHERE vs.`campaign_id` = '" . (int)$holiday_sale_id . "'"
		);

		// A configurable product has only variant rows, a plain one only
		// product rows, so the two counts never double-count a product.
		$total += (int)($query->row['total'] ?? 0);

		return $total;
	}

	/**
	 * Product ids a campaign currently prices — the sale page's selection.
	 * (Generated rows exist for the whole period-named window; the caller
	 * additionally gates on the campaign state.)
	 *
	 * @return array<int, int>
	 */
	public function pricedProductIds(int $holiday_sale_id): array {
		$ids = $this->idList(
			"SELECT DISTINCT `product_id` FROM `" . DB_PREFIX . "product_special` WHERE `campaign_id` = '" . (int)$holiday_sale_id . "'"
		);

		$variant_ids = $this->idList(
			"SELECT DISTINCT pv.`product_id` FROM `" . DB_PREFIX . "dockercart_product_variant_special` vs"
			. " INNER JOIN `" . DB_PREFIX . "product_variant` pv ON (pv.`variant_id` = vs.`variant_id`)"
			. " WHERE vs.`campaign_id` = '" . (int)$holiday_sale_id . "'"
		);

		$merged = array_values(array_unique(array_merge($ids, $variant_ids)));
		sort($merged);

		return $merged;
	}

	/**
	 * Active campaign badge per product, one bulk read for a listing page.
	 *
	 * A badge exists only where a campaign special row exists (so the
	 * "manual special is cheaper" skip also means no badge) and the
	 * campaign is enabled and inside its period.
	 *
	 * @param array<int, int> $product_ids
	 * @return array<int, array{holiday_sale_id: int, name: string, badge_icon: string, badge_class: string, date_end: string, href: string}>
	 */
	/**
	 * Store default language id (for badge-name fallback), or the given one.
	 */
	private function defaultLanguageId(int $fallback): int {
		$config = $this->registry->get('config');
		$default = $config ? (int)$config->get('config_language_id') : 0;

		return $default > 0 ? $default : $fallback;
	}

	public function badgesForProducts(array $product_ids, int $language_id): array {
		$ids = array_values(array_unique(array_map('intval', $product_ids)));
		$ids = array_filter($ids, static function (int $id): bool {
			return $id > 0;
		});

		if (!$ids || !$language_id) {
			return array();
		}

		$in = implode(',', $ids);
		$default_language_id = $this->defaultLanguageId($language_id);
		$by_product = array();

		$product_query = $this->db->query(
			"SELECT ps.`product_id`, hs.`holiday_sale_id`, hs.`date_end`, hs.`badge_style`, hs.`badge_icon`, COALESCE(NULLIF(hsd.`name`, ''), hsd_def.`name`, '') AS `name`"
			. " FROM `" . DB_PREFIX . "product_special` ps"
			. " INNER JOIN `" . DB_PREFIX . self::TABLE_SALE . "` hs ON (hs.`holiday_sale_id` = ps.`campaign_id` AND hs.`status` = '1')"
			. " LEFT JOIN `" . DB_PREFIX . self::TABLE_DESCRIPTION . "` hsd ON (hsd.`holiday_sale_id` = hs.`holiday_sale_id` AND hsd.`language_id` = '" . (int)$language_id . "')"
			. " LEFT JOIN `" . DB_PREFIX . self::TABLE_DESCRIPTION . "` hsd_def ON (hsd_def.`holiday_sale_id` = hs.`holiday_sale_id` AND hsd_def.`language_id` = '" . $default_language_id . "')"
			. " WHERE ps.`campaign_id` IS NOT NULL AND ps.`product_id` IN (" . $in . ")"
			. " AND (hsd.`holiday_sale_id` IS NOT NULL OR hsd_def.`holiday_sale_id` IS NOT NULL)"
			. " AND hs.`date_start` <= NOW() AND hs.`date_end` >= NOW()"
		);

		foreach ((array)$product_query->rows as $row) {
			$by_product[(int)$row['product_id']][] = (array)$row;
		}

		$variant_query = $this->db->query(
			"SELECT pv.`product_id`, hs.`holiday_sale_id`, hs.`date_end`, hs.`badge_style`, hs.`badge_icon`, COALESCE(NULLIF(hsd.`name`, ''), hsd_def.`name`, '') AS `name`"
			. " FROM `" . DB_PREFIX . "dockercart_product_variant_special` vs"
			. " INNER JOIN `" . DB_PREFIX . "product_variant` pv ON (pv.`variant_id` = vs.`variant_id`)"
			. " INNER JOIN `" . DB_PREFIX . self::TABLE_SALE . "` hs ON (hs.`holiday_sale_id` = vs.`campaign_id` AND hs.`status` = '1')"
			. " LEFT JOIN `" . DB_PREFIX . self::TABLE_DESCRIPTION . "` hsd ON (hsd.`holiday_sale_id` = hs.`holiday_sale_id` AND hsd.`language_id` = '" . (int)$language_id . "')"
			. " LEFT JOIN `" . DB_PREFIX . self::TABLE_DESCRIPTION . "` hsd_def ON (hsd_def.`holiday_sale_id` = hs.`holiday_sale_id` AND hsd_def.`language_id` = '" . $default_language_id . "')"
			. " WHERE vs.`campaign_id` IS NOT NULL AND pv.`product_id` IN (" . $in . ")"
			. " AND (hsd.`holiday_sale_id` IS NOT NULL OR hsd_def.`holiday_sale_id` IS NOT NULL)"
			. " AND hs.`date_start` <= NOW() AND hs.`date_end` >= NOW()"
		);

		foreach ((array)$variant_query->rows as $row) {
			$by_product[(int)$row['product_id']][] = (array)$row;
		}

		$badges = array();
		$url = $this->registry->get('url');

		foreach ($by_product as $product_id => $rows) {
			$winner = self::pickBadge($rows);

			if ($winner === null) {
				continue;
			}

			$href = '';

			if ($url) {
				$href = (string)$url->link('product/holiday_sale', 'holiday_sale_id=' . (int)$winner['holiday_sale_id']);
			}

			$badges[$product_id] = array(
				'holiday_sale_id' => (int)$winner['holiday_sale_id'],
				'name'            => (string)($winner['name'] ?? ''),
				'badge_icon'      => (string)($winner['badge_icon'] ?? self::BADGE_ICON_DEFAULT),
				'badge_class'     => self::badgeClass((string)($winner['badge_style'] ?? self::BADGE_STYLE_DEFAULT)),
				'date_end'        => (string)($winner['date_end'] ?? ''),
				'href'            => $href,
			);
		}

		return $badges;
	}

	/**
	 * Campaigns currently pricing one product — for the product form's
	 * read-only notice. Any state counts: the operator should learn the
	 * product belongs to a campaign even while it is only scheduled.
	 *
	 * @return array<int, array{holiday_sale_id: int, name: string, date_end: string, status: int}>
	 */
	public function campaignsForProduct(int $product_id, int $language_id): array {
		if ($product_id <= 0 || !$language_id) {
			return array();
		}

		$default_language_id = $this->defaultLanguageId($language_id);

		$rows = $this->rows(
			"SELECT DISTINCT hs.`holiday_sale_id`, COALESCE(NULLIF(hsd.`name`, ''), hsd_def.`name`, '') AS `name`, hs.`date_end`, hs.`status`"
			. " FROM `" . DB_PREFIX . "product_special` ps"
			. " INNER JOIN `" . DB_PREFIX . self::TABLE_SALE . "` hs ON (hs.`holiday_sale_id` = ps.`campaign_id`)"
			. " LEFT JOIN `" . DB_PREFIX . self::TABLE_DESCRIPTION . "` hsd ON (hsd.`holiday_sale_id` = hs.`holiday_sale_id` AND hsd.`language_id` = '" . (int)$language_id . "')"
			. " LEFT JOIN `" . DB_PREFIX . self::TABLE_DESCRIPTION . "` hsd_def ON (hsd_def.`holiday_sale_id` = hs.`holiday_sale_id` AND hsd_def.`language_id` = '" . $default_language_id . "')"
			. " WHERE ps.`campaign_id` IS NOT NULL AND ps.`product_id` = '" . $product_id . "'"
			. " AND (hsd.`holiday_sale_id` IS NOT NULL OR hsd_def.`holiday_sale_id` IS NOT NULL)"
		);

		$variant_rows = $this->rows(
			"SELECT DISTINCT hs.`holiday_sale_id`, COALESCE(NULLIF(hsd.`name`, ''), hsd_def.`name`, '') AS `name`, hs.`date_end`, hs.`status`"
			. " FROM `" . DB_PREFIX . "dockercart_product_variant_special` vs"
			. " INNER JOIN `" . DB_PREFIX . "product_variant` pv ON (pv.`variant_id` = vs.`variant_id`)"
			. " INNER JOIN `" . DB_PREFIX . self::TABLE_SALE . "` hs ON (hs.`holiday_sale_id` = vs.`campaign_id`)"
			. " LEFT JOIN `" . DB_PREFIX . self::TABLE_DESCRIPTION . "` hsd ON (hsd.`holiday_sale_id` = hs.`holiday_sale_id` AND hsd.`language_id` = '" . (int)$language_id . "')"
			. " LEFT JOIN `" . DB_PREFIX . self::TABLE_DESCRIPTION . "` hsd_def ON (hsd_def.`holiday_sale_id` = hs.`holiday_sale_id` AND hsd_def.`language_id` = '" . $default_language_id . "')"
			. " WHERE vs.`campaign_id` IS NOT NULL AND pv.`product_id` = '" . $product_id . "'"
			. " AND (hsd.`holiday_sale_id` IS NOT NULL OR hsd_def.`holiday_sale_id` IS NOT NULL)"
		);

		$by_id = array();

		foreach (array_merge($rows, $variant_rows) as $row) {
			$by_id[(int)$row['holiday_sale_id']] = array(
				'holiday_sale_id' => (int)$row['holiday_sale_id'],
				'name'            => (string)($row['name'] ?? ''),
				'date_end'        => (string)($row['date_end'] ?? ''),
				'status'          => (int)($row['status'] ?? 0),
			);
		}

		return array_values($by_id);
	}

	/**
	 * The writes materialize() would perform, plus skip counters. Kept
	 * separate so preview() and materialize() can never disagree.
	 *
	 * @param array<string, mixed> $sale
	 * @param array<int, array{product_id: int, variant_id: int}> $targets
	 * @return array{rows: array<int, array<string, mixed>>, applied: int, skipped_cheaper: int, skipped_no_price: int, products: int}
	 */
	private function buildPlan(array $sale, array $targets): array {
		$plan = array(
			'rows'             => array(),
			'applied'          => 0,
			'skipped_cheaper'  => 0,
			'skipped_no_price' => 0,
			'products'         => 0,
		);

		if (!$targets) {
			return $plan;
		}

		$type = (string)($sale['discount_type'] ?? self::TYPE_PERCENT);
		$value = (float)($sale['discount_value'] ?? 0);
		$priority = (int)($sale['priority'] ?? self::SPECIAL_PRIORITY);

		if ($priority <= 0) {
			$priority = self::SPECIAL_PRIORITY;
		}

		$date_start = self::specialDateStart((string)($sale['date_start'] ?? ''));
		$date_end = self::specialDateEnd((string)($sale['date_end'] ?? ''));

		$product_ids = array_values(array_unique(array_map(static function (array $t): int {
			return (int)$t['product_id'];
		}, $targets)));

		$products = array();

		foreach ($this->rows("SELECT `product_id`, `price`, `call_for_price`, `status` FROM `" . DB_PREFIX . "product` WHERE `product_id` IN (" . implode(',', $product_ids) . ")") as $row) {
			$products[(int)$row['product_id']] = $row;
		}

		$configurable = array();

		foreach ($this->idList("SELECT `product_id` FROM `" . DB_PREFIX . "product_configurable` WHERE `product_id` IN (" . implode(',', $product_ids) . ")") as $product_id) {
			$configurable[$product_id] = true;
		}

		$variants = array();

		foreach ($this->rows("SELECT `variant_id`, `product_id`, `price`, `status` FROM `" . DB_PREFIX . "product_variant` WHERE `product_id` IN (" . implode(',', $product_ids) . ")") as $row) {
			$variants[(int)$row['product_id']][(int)$row['variant_id']] = $row;
		}

		$groups = $this->idList("SELECT `customer_group_id` FROM `" . DB_PREFIX . "customer_group` ORDER BY `customer_group_id` ASC");

		if (!$groups) {
			$groups = array(1);
		}

		$active_product_special = $this->activeSpecialMap($product_ids, false);
		$active_variant_special = $this->activeSpecialMap($product_ids, true);

		$priced_products = array();

		foreach ($targets as $target) {
			$product_id = (int)$target['product_id'];
			$variant_id = (int)$target['variant_id'];
			$product = $products[$product_id] ?? null;

			if ($product === null || empty($product['status'])) {
				continue;
			}

			// "Price on request" has no price to discount.
			if (!empty($product['call_for_price'])) {
				$plan['skipped_no_price']++;
				continue;
			}

			if (!empty($configurable[$product_id])) {
				$variant_rows = array();

				if ($variant_id > 0) {
					if (isset($variants[$product_id][$variant_id])) {
						$variant_rows[] = $variants[$product_id][$variant_id];
					}
				} else {
					$variant_rows = array_values($variants[$product_id] ?? array());
				}

				foreach ($variant_rows as $variant_row) {
					if (empty($variant_row['status'])) {
						continue;
					}

					$this->planPrice(
						$plan,
						$priced_products,
						'variant',
						$product_id,
						(int)$variant_row['variant_id'],
						(float)$variant_row['price'],
						$active_variant_special[(int)$variant_row['variant_id']] ?? array(),
						$groups,
						$type,
						$value,
						$priority,
						$date_start,
						$date_end
					);
				}
			} else {
				$this->planPrice(
					$plan,
					$priced_products,
					'product',
					$product_id,
					0,
					(float)$product['price'],
					$active_product_special[$product_id] ?? array(),
					$groups,
					$type,
					$value,
					$priority,
					$date_start,
					$date_end
				);
			}
		}

		$plan['products'] = count($priced_products);

		return $plan;
	}

	/**
	 * @param array<string, mixed> $plan
	 * @param array<int, bool>     $priced_products
	 * @param array<int, float>    $active_by_group
	 * @param array<int, int>      $groups
	 */
	private function planPrice(
		array &$plan,
		array &$priced_products,
		string $row_type,
		int $product_id,
		int $variant_id,
		float $base_price,
		array $active_by_group,
		array $groups,
		string $discount_type,
		float $discount_value,
		int $priority,
		string $date_start,
		string $date_end
	): void {
		$candidate = self::discountedPrice($base_price, $discount_type, $discount_value);

		if ($candidate === null || $candidate >= $base_price) {
			$plan['skipped_no_price']++;
			return;
		}

		$wrote = false;

		foreach ($groups as $customer_group_id) {
			$active = $active_by_group[(int)$customer_group_id] ?? null;

			if (!self::shouldApply($base_price, $candidate, $active)) {
				continue;
			}

			$plan['rows'][] = array(
				'type'              => $row_type,
				'product_id'        => $product_id,
				'variant_id'        => $variant_id,
				'customer_group_id' => (int)$customer_group_id,
				'priority'          => $priority,
				'price'             => $candidate,
				'date_start'        => $date_start,
				'date_end'          => $date_end,
			);
			$plan['applied']++;
			$wrote = true;
		}

		if (!$wrote) {
			$plan['skipped_cheaper']++;
			return;
		}

		$priced_products[$product_id] = true;
	}

	/**
	 * Currently active MANUAL special price per (product|variant) and
	 * customer group — the bar a campaign candidate must beat. Campaign
	 * rows of other campaigns deliberately do not count: the catalogue
	 * ordering (priority, then price) resolves those.
	 *
	 * @param array<int, int> $product_ids
	 * @return array<int, array<int, float>>
	 */
	private function activeSpecialMap(array $product_ids, bool $variant): array {
		$in = implode(',', array_map('intval', $product_ids));
		$map = array();

		if ($variant) {
			$rows = $this->rows(
				"SELECT vs.`variant_id`, vs.`customer_group_id`, vs.`price`"
				. " FROM `" . DB_PREFIX . "dockercart_product_variant_special` vs"
				. " INNER JOIN `" . DB_PREFIX . "product_variant` pv ON (pv.`variant_id` = vs.`variant_id`)"
				. " WHERE pv.`product_id` IN (" . $in . ") AND vs.`campaign_id` IS NULL"
				. " AND ((vs.`date_start` = '0000-00-00' OR vs.`date_start` <= NOW()) AND (vs.`date_end` = '0000-00-00' OR vs.`date_end` > NOW()))"
			);

			foreach ($rows as $row) {
				$key = (int)$row['variant_id'];
				$group = (int)$row['customer_group_id'];
				$price = (float)$row['price'];

				if (!isset($map[$key][$group]) || $price < $map[$key][$group]) {
					$map[$key][$group] = $price;
				}
			}
		} else {
			$rows = $this->rows(
				"SELECT `product_id`, `customer_group_id`, `price` FROM `" . DB_PREFIX . "product_special`"
				. " WHERE `product_id` IN (" . $in . ") AND `campaign_id` IS NULL"
				. " AND ((`date_start` = '0000-00-00' OR `date_start` <= NOW()) AND (`date_end` = '0000-00-00' OR `date_end` > NOW()))"
			);

			foreach ($rows as $row) {
				$key = (int)$row['product_id'];
				$group = (int)$row['customer_group_id'];
				$price = (float)$row['price'];

				if (!isset($map[$key][$group]) || $price < $map[$key][$group]) {
					$map[$key][$group] = $price;
				}
			}
		}

		return $map;
	}

	private function deleteGeneratedRows(int $holiday_sale_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "product_special` WHERE `campaign_id` = '" . (int)$holiday_sale_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "dockercart_product_variant_special` WHERE `campaign_id` = '" . (int)$holiday_sale_id . "'");
	}

	private function flushMemo(): void {
		if (class_exists('ProductConfigurable', false)) {
			\ProductConfigurable::flushRequestMemo();
		}
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(string $sql): array {
		$query = $this->db->query($sql);

		return array_map(static function ($row): array {
			return (array)$row;
		}, (array)($query->rows ?? array()));
	}

	/**
	 * First column of a SELECT as int list; the column name is the first
	 * key of each row (every caller selects exactly one column).
	 *
	 * @return array<int, int>
	 */
	private function idList(string $sql): array {
		$ids = array();

		foreach ($this->rows($sql) as $row) {
			$values = array_values($row);
			$ids[] = (int)($values[0] ?? 0);
		}

		return array_values(array_filter($ids, static function (int $id): bool {
			return $id > 0;
		}));
	}
}
