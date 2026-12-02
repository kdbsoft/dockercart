<?php
/**
 * Editable unit catalogue for product comparison.
 *
 * The storefront never adopts a unit spelling on faith: raw values are folded
 * onto a canonical unit, then onto a measurement family with a factor to that
 * family's base unit. Presets in this class are the factory defaults; an admin
 * can add/rename synonyms or change a factor in Extensions → Compare with
 * similar products, and every comparison surface reads the same rows.
 *
 * The catalogue is a value object: callers load it once per request/run and
 * hand it to Dockercart\Catalog\Comparison. Nothing here touches the DB except
 * the static load() factory.
 *
 * @package    DockerCart
 * @subpackage Library
 */

declare(strict_types=1);

namespace Dockercart\Catalog;

final class UnitCatalog {
	/**
	 * Family vocabulary. A family is a comparable group ("bytes", "mass"),
	 * never a display label: the admin panel renders a localized name per code
	 * from the language files, so a family is never shown as an English word in
	 * a translated panel. Units from different families never compete, so adding
	 * a family is only needed when a new kind of measurement appears.
	 *
	 * @var array<int,string>
	 */
	public const FAMILIES = array('bytes', 'mah', 'power', 'mass', 'volume', 'length', 'duration', 'warranty', 'frequency');

	/** @var array<string,string> raw spelling (lower-cased) => canonical unit */
	private $synonyms = array();

	/**
	 * The same keys, longest first. `normalize()` must try the longest spelling
	 * first ("г. " must not be swallowed by a shorter "г"), and it runs once per
	 * cell of every parsed row — sorting inside that method made the hot path
	 * O(n log n) per value. The order is a property of the catalogue, so it is
	 * computed once here.
	 *
	 * @var array<int,string>
	 */
	private $needles = array();

	/** @var array<string,array{0:string,1:float}> canonical unit => [family, factor] */
	private $units = array();

	/** @var array<int,array<string,mixed>> rows for the admin form */
	private $rows = array();

	/**
	 * @param array<int,array<string,mixed>> $rows
	 */
	public function __construct(array $rows = array()) {
		foreach ($rows as $row) {
			$unit = self::cleanCode((string)($row['unit_code'] ?? ''));
			$family = self::cleanCode((string)($row['family_code'] ?? ''));
			$factor = (float)($row['factor'] ?? 0);

			if ($unit === '' || $family === '' || $factor <= 0) {
				continue;
			}

			$synonyms = $row['synonyms'] ?? array();

			if (is_string($synonyms)) {
				$decoded = json_decode($synonyms, true);
				$synonyms = is_array($decoded) ? $decoded : array();
			}

			$names = array($unit);

			foreach ((array)$synonyms as $synonym) {
				$synonym = trim((string)$synonym);

				if ($synonym !== '') {
					$names[] = $synonym;
				}
			}

			foreach ($names as $name) {
				$this->synonyms[mb_strtolower($name, 'UTF-8')] = $unit;
			}

			$this->units[$unit] = array($family, $factor);
			$this->rows[] = array(
				'unit_id'    => (int)($row['unit_id'] ?? 0),
				'unit_code'  => $unit,
				'family_code'=> $family,
				'factor'     => $factor,
				'synonyms'   => array_values(array_unique($names)),
				'status'     => (int)($row['status'] ?? 1) === 1,
				'sort_order' => (int)($row['sort_order'] ?? 0),
			);
		}

		uasort($this->rows, static function (array $a, array $b): int {
			return ($a['sort_order'] <=> $b['sort_order']) ?: strcmp($a['unit_code'], $b['unit_code']);
		});

		// Longest first, computed once (see $needles).
		$this->needles = array_keys($this->synonyms);

		usort($this->needles, static function ($a, $b): int {
			return mb_strlen($b, 'UTF-8') <=> mb_strlen($a, 'UTF-8');
		});
	}

	/**
	 * Factory defaults, also used to seed a new installation.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function defaultRows(): array {
		$rows = array();
		$sort = 0;
		$add = static function (string $family, string $unit, float $factor, array $synonyms) use (&$rows, &$sort): void {
			$rows[] = array(
				'unit_code'  => $unit,
				'family_code'=> $family,
				'factor'     => $factor,
				'synonyms'   => $synonyms,
				'status'     => true,
				'sort_order' => $sort++,
			);
		};

		$add('bytes', 'mb', 1.0, array('мб', 'mb'));
		$add('bytes', 'gb', 1024.0, array('кгб', 'gigabyte', 'гб', 'gb'));
		$add('bytes', 'tb', 1048576.0, array('тб', 'tb'));
		$add('bytes', 'kb', 0.0009765625, array('кб', 'kb', 'kilobyte'));

		$add('mah', 'mah', 1.0, array('мвтч', 'mah', 'мач', 'маг', 'мАг'));

		$add('power', 'w', 1.0, array('мвт', 'вт', 'w', 'watt'));
		$add('power', 'kw', 1000.0, array('квт', 'kw'));

		$add('mass', 'g', 1.0, array('гр', 'г', 'g', 'gram'));
		$add('mass', 'kg', 1000.0, array('кг', 'kg'));
		$add('mass', 'mg', 0.001, array('мг', 'mg'));

		$add('volume', 'ml', 1.0, array('мл', 'ml'));
		$add('volume', 'l', 1000.0, array('л', 'l', 'liter', 'litre'));

		$add('length', 'cm', 1.0, array('см', 'cm'));
		$add('length', 'mm', 0.1, array('мм', 'mm'));
		$add('length', 'in', 2.54, array('дюйм', 'inch', 'in'));

		$add('duration', 's', 1.0, array('сек', 'sec', 'с', 's'));
		$add('duration', 'min', 60.0, array('хв', 'мин', 'min', 'minute'));
		$add('duration', 'h', 3600.0, array('час', 'hour', 'hr', 'год', 'h'));

		$add('warranty', 'month', 1.0, array('місяц', 'месяц', 'month', 'мон', 'mo'));
		$add('warranty', 'year', 12.0, array('років', 'роки', 'рік', 'year', 'лет', 'г. '));

		$add('frequency', 'hz', 1.0, array('гц', 'hz'));
		$add('frequency', 'khz', 1000.0, array('кгц', 'khz'));
		$add('frequency', 'mhz', 1000000.0, array('мгц', 'mhz'));
		$add('frequency', 'ghz', 1000000000.0, array('ггц', 'ghz'));

		return $rows;
	}

	/**
	 * Read the catalogue once per request/index run.
	 *
	 * Disabled rows are dropped (they stay in the admin table, so they can be
	 * switched back on). Only a completely empty table falls back to the factory
	 * presets — that is the "never seeded" case, not "everything switched off":
	 * an operator who disables every unit gets comparisons on raw strings.
	 *
	 * @param \DB $db
	 * @return self
	 */
	public static function load($db): self {
		$all = self::allRows($db);

		if (!$all) {
			return new self(self::defaultRows());
		}

		$rows = array();

		foreach ($all as $row) {
			if ((int)$row['status'] === 1) {
				$rows[] = $row;
			}
		}

		return new self($rows);
	}

	/**
	 * Every stored row, disabled ones included — what the admin table edits.
	 *
	 * @param \DB $db
	 * @return array<int,array<string,mixed>>
	 */
	public static function allRows($db): array {
		if (!$db) {
			return array();
		}

		$query = $db->query("SELECT unit_id, unit_code, family_code, factor, synonyms, status, sort_order FROM `" . DB_PREFIX . "dockercart_compare_unit` ORDER BY sort_order, unit_code");

		return (array)$query->rows;
	}

	/**
	 * Factory catalogue, used when a caller does not pass a loaded one.
	 *
	 * @return self
	 */
	public static function defaults(): self {
		return new self(self::defaultRows());
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public function rows(): array {
		return $this->rows;
	}

	/**
	 * Canonical unit for a raw spelling. Longest synonym wins, so "г. " cannot
	 * be swallowed by a shorter "г".
	 *
	 * @param string $unit
	 * @return string
	 */
	public function normalize(string $unit): string {
		$unit = mb_strtolower(trim($unit), 'UTF-8');

		if ($unit === '') {
			return '';
		}

		foreach ($this->needles as $needle) {
			if ($unit === $needle || str_starts_with($unit, $needle)) {
				return $this->synonyms[$needle];
			}
		}

		return $unit;
	}

	/**
	 * @param string $unit canonical unit
	 * @return array{0:string,1:float}|null [family, factor]
	 */
	public function family(string $unit): ?array {
		return $this->units[$unit] ?? null;
	}

	/**
	 * @param mixed $code
	 * @return string
	 */
	public static function cleanCode($code): string {
		$code = mb_strtolower(trim((string)$code), 'UTF-8');

		return (string)preg_replace('/[^a-z0-9а-яіїєґ_]+/u', '', $code);
	}
}
