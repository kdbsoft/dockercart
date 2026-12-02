<?php
/**
 * Product comparison engine (Dockercart\Catalog\Comparison).
 *
 * The table is the only place where the storefront compares the viewed product
 * with substitutes, so the honesty rules are worth a test:
 *
 *  - "best" marks the actually best cell and may belong to a competitor;
 *  - a row the viewed product loses is still emitted (only pushed down);
 *  - the ordering puts its advantages first, and rows where every column holds
 *    the same value never crowd them out;
 *  - values are compared numerically only within one measurement family (so
 *    "512 ГБ" and "1 ТБ" are 512 and 1024 of the same thing), and a product
 *    without attributes produces no payload at all.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Catalog\Comparison;

/**
 * Attribute list in the flat shape the worker/fallback passes in.
 *
 * @param array<int, array{0:int,1:string,2:string}> $rows id, name, text
 * @return array<int, array{attribute_id:int,name:string,text:string}>
 */
$dc_attributes = static function (array $rows): array {
	$attributes = array();

	foreach ($rows as $row) {
		$attributes[] = array(
			'attribute_id' => (int)$row[0],
			'name'         => (string)$row[1],
			'text'         => (string)$row[2],
		);
	}

	return $attributes;
};

return array(
	'scalar parsing keeps unit and qualifier' => static function (): void {
		Assert::same(array('value' => 3274.0, 'unit' => 'mah', 'prefix' => ''), Comparison::parseScalar('3274 mAh'), 'battery');
		Assert::same(array('value' => 1.5, 'unit' => 'h', 'prefix' => '~'), Comparison::parseScalar('~1.5 h'), 'charging time');
		Assert::same(array('value' => 23.0, 'unit' => 'h', 'prefix' => 'до'), Comparison::parseScalar('до 23 год'), 'uk "до 23 год" is hours, not years');
		Assert::same(array('value' => 1000.0, 'unit' => '', 'prefix' => ''), Comparison::parseScalar('1 000'), 'thousands separator');
		Assert::same('px', Comparison::parseScalar('2556x1179')['unit'], 'resolution becomes a pixel count');
		Assert::same(null, Comparison::parseScalar('IP68'), 'a code is not a magnitude');
		Assert::same(null, Comparison::parseScalar(''), 'empty value');
	},

	'unit synonyms make plural forms comparable' => static function (): void {
		Assert::same('month', Comparison::normalizeUnit('місяців'), 'uk plural');
		Assert::same('month', Comparison::normalizeUnit('місяці'), 'uk few');
		Assert::same('month', Comparison::normalizeUnit('months'), 'en');
		Assert::same('gb', Comparison::normalizeUnit('ГБ'), 'uk storage');
		Assert::same('gb', Comparison::normalizeUnit('gb'), 'en storage');
		Assert::same('mah', Comparison::normalizeUnit('мАг'), 'cyrillic battery unit');
		Assert::same('%', Comparison::normalizeUnit('%'), 'unknown units stay as they are');
	},

	'storage sizes in different units compare after conversion' => static function () use ($dc_attributes): void {
		// Regression: "512 ГБ" was flagged as the best cell next to "1 ТБ SSD",
		// because a TB value was not comparable with a GB one — it fell into
		// "differs", the extremum was computed over the GB cells only and the
		// viewed product "won" its own worst row.
		$attributes = array(
			1 => $dc_attributes(array(
				array(20, 'Обсяг памʼять', '512 ГБ'),
				array(18, 'Процесор', 'Apple M3'),
			)),
			2 => $dc_attributes(array(
				array(20, 'Обсяг памʼять', '1 ТБ SSD'),
				array(18, 'Процесор', 'Apple M3'),
			)),
			3 => $dc_attributes(array(
				array(20, 'Обсяг памʼять', '512 ГБ'),
				array(18, 'Процесор', 'Intel Core i5'),
			)),
		);

		$payload = Comparison::buildPayload(1, array(2, 3), $attributes, 8);
		$row = null;

		foreach ($payload['rows'] as $candidate) {
			if ($candidate['label'] === 'Обсяг памʼять') {
				$row = $candidate;
			}
		}

		Assert::true($row !== null, 'the memory row is emitted');
		Assert::same('worse', $row['state'], '512 ГБ is not a win over 1 ТБ');
		Assert::false($row['cells'][0]['best'], 'our cell is not the best one');
		Assert::true($row['cells'][1]['best'], 'the 1 ТБ column holds the best value');
		Assert::same('better', $row['cells'][1]['state'], 'the 1 ТБ column beats us');
		Assert::same('equal', $row['cells'][2]['state'], 'the other 512 ГБ column is equal');
		Assert::true((float)$row['cells'][0]['delta'] < 0, 'our delta is negative');
		Assert::same(1.0, (float)$row['cells'][1]['delta'], '1 ТБ is twice 512 ГБ');
	},

	'warranty, mass and duration units cross-convert' => static function () use ($dc_attributes): void {
		$attributes = array(
			1 => $dc_attributes(array(
				array(4, 'Гарантія', '12 місяців'),
				array(14, 'Вага', '1000 г'),
				array(26, 'Час роботи від акумулятора', '1.5 h'),
			)),
			2 => $dc_attributes(array(
				array(4, 'Гарантія', '2 роки'),
				array(14, 'Вага', '1 кг'),
				array(26, 'Час роботи від акумулятора', '90 min'),
			)),
		);

		$payload = Comparison::buildPayload(1, array(2), $attributes, 8);
		$rows = array();

		foreach ($payload['rows'] as $row) {
			$rows[$row['label']] = $row;
		}

		Assert::same('worse', $rows['Гарантія']['state'], '24 months beats 12 months');
		Assert::true($rows['Гарантія']['cells'][1]['best'], 'the 2-year warranty is the best cell');
		Assert::same('equal', $rows['Вага']['cells'][1]['state'], '1000 g and 1 kg are the same weight');
		Assert::true($rows['Вага']['cells'][0]['best'], 'an identical value keeps the star in the first column');
		Assert::same('equal', $rows['Час роботи від акумулятора']['cells'][1]['state'], '1.5 h and 90 min are the same duration');
	},

	'direction dictionary covers en/ru/uk' => static function (): void {
		Assert::same('lower', Comparison::direction('Weight'), 'weight');
		Assert::same('lower', Comparison::direction('Charging time'), 'charging time beats "charging"');
		Assert::same('lower', Comparison::direction('Вага'), 'uk weight');
		Assert::same('lower', Comparison::direction('Расход'), 'ru consumption');
		Assert::same('higher', Comparison::direction('Battery capacity'), 'battery');
		Assert::same('higher', Comparison::direction('Оперативна память'), 'uk ram');
		Assert::same('higher', Comparison::direction('Обсяг памʼять'), 'typographic apostrophe is folded');
		Assert::same('higher', Comparison::direction('Гарантія'), 'uk warranty');
		Assert::same('higher', Comparison::direction('Рік випуску'), 'year of release: newer wins');
		Assert::same('neutral', Comparison::direction('Processor'), 'processor is a name, not a magnitude');
		Assert::same('neutral', Comparison::direction(''), 'empty name');
	},

	'identity attributes never reach the table' => static function (): void {
		foreach (array('Brand', 'Модель', 'Country of origin', 'Країна виробник', 'Color', 'Колір', 'Manufacturer', 'Производитель') as $name) {
			Assert::true(Comparison::isSkippedName($name), $name . ' must be skipped');
		}

		Assert::false(Comparison::isSkippedName('Warranty'), 'warranty is a real comparison row');
	},

	'best cell is factual and the viewed product loses honestly' => static function () use ($dc_attributes): void {
		$attributes = array(
			1 => $dc_attributes(array(
				array(1, 'Battery capacity', '3274 mAh'),
				array(2, 'Warranty', '12 місяців'),
			)),
			2 => $dc_attributes(array(
				array(1, 'Battery capacity', '5000 mAh'),
				array(2, 'Warranty', '24 місяці'),
			)),
		);

		$payload = Comparison::buildPayload(1, array(2), $attributes, 8);

		Assert::same(array(2), $payload['columns'], 'columns');
		Assert::same(2, count($payload['rows']), 'both rows are emitted — a loss is not hidden');
		Assert::same(2, $payload['counts']['worse'], 'both rows are losses');

		foreach ($payload['rows'] as $row) {
			Assert::same('worse', $row['state'], $row['label'] . ' must be a loss');
			Assert::false($row['cells'][0]['best'], $row['label'] . ': the viewed product is not the best');
			Assert::true($row['cells'][1]['best'], $row['label'] . ': the competitor holds the best value');
			Assert::true($row['cells'][0]['delta'] < 0, $row['label'] . ': our delta is negative');
			Assert::true($row['cells'][1]['delta'] > 0, $row['label'] . ': the competitor delta is positive');
		}
	},

	'advantages come first and equal rows fall behind' => static function () use ($dc_attributes): void {
		$attributes = array(
			1 => $dc_attributes(array(
				array(1, 'Weight', '187 g'),              // win
				array(2, 'Water resistance', 'IP68'),     // identical everywhere
				array(3, 'Battery capacity', '3274 mAh'), // loss
				array(4, 'RAM', '12 GB'),                 // equal
				array(5, 'Processor', 'A17 Pro'),         // differs (no direction)
			)),
			2 => $dc_attributes(array(
				array(1, 'Weight', '232 g'),
				array(2, 'Water resistance', 'IP68'),
				array(3, 'Battery capacity', '5000 mAh'),
				array(4, 'RAM', '12 GB'),
				array(5, 'Processor', 'Snapdragon 8 Gen 3'),
			)),
		);

		$payload = Comparison::buildPayload(1, array(2), $attributes, 8);
		$labels = array_column($payload['rows'], 'label');

		Assert::same('Weight', $labels[0], 'the win is the first row');
		Assert::same('Battery capacity', $labels[count($labels) - 1], 'the loss is the last row');
		Assert::true(array_search('Water resistance', $labels, true) > array_search('Processor', $labels, true), 'a row identical in every column is demoted below a row that carries information');
		Assert::same(1, $payload['counts']['better'], 'wins');
		Assert::same(1, $payload['counts']['worse'], 'losses');
	},

	'a competitor without the attribute is a win for us' => static function () use ($dc_attributes): void {
		$attributes = array(
			1 => $dc_attributes(array(
				array(1, 'Warranty', '24 months'),
				array(2, 'RAM', '8 GB'),
			)),
			2 => $dc_attributes(array(
				array(2, 'RAM', '8 GB'),
			)),
		);

		$payload = Comparison::buildPayload(1, array(2), $attributes, 8);
		$row = $payload['rows'][0];

		Assert::same('Warranty', $row['label'], 'only the compared row');
		Assert::same('better', $row['state'], 'missing competitor value is our win');
		Assert::same('missing', $row['cells'][1]['state'], 'the competitor cell is marked missing');
		Assert::true($row['cells'][0]['best'], 'we hold the only value');
	},

	'list values compare as token sets' => static function () use ($dc_attributes): void {
		$attributes = array(
			1 => $dc_attributes(array(
				array(1, 'Connectivity', '5G, Wi-Fi 6E, Bluetooth 5.3'),
				array(2, 'Warranty', '24 months'),
			)),
			2 => $dc_attributes(array(
				array(1, 'Connectivity', '5G, Wi-Fi 6E'),
				array(2, 'Warranty', '24 months'),
			)),
		);

		$payload = Comparison::buildPayload(1, array(2), $attributes, 8);

		Assert::same('better', $payload['rows'][0]['state'], 'a superset of features is a win');
		Assert::same('worse', $payload['rows'][0]['cells'][1]['state'], 'the competitor cell is the weaker one');
	},

	'an admin rule overrides the name dictionary' => static function () use ($dc_attributes): void {
		$attributes = array(
			1 => $dc_attributes(array(
				array(1, 'Місткість', '500 мл'),        // neutral by dictionary
				array(2, 'Тип', 'Смартфон'),             // neutral, and useless in a table
				array(3, 'Матеріал', 'Скло'),
			)),
			2 => $dc_attributes(array(
				array(1, 'Місткість', '750 мл'),
				array(2, 'Тип', 'Смартфон'),
				array(3, 'Матеріал', 'Пластик'),
			)),
		);

		$auto = Comparison::buildPayload(1, array(2), $attributes, 8);
		$labels = array_column($auto['rows'], 'label');

		Assert::true(in_array('Місткість', $labels, true), 'auto keeps a neutral row');
		Assert::same('differs', $auto['rows'][0]['state'], 'a neutral row never claims a winner');

		$rules = array(1 => 'higher', 2 => 'hide');

		$tuned = Comparison::buildPayload(1, array(2), $attributes, 8);
		$labels = array_column($tuned['rows'], 'label');

		Assert::true(in_array('Тип', $labels, true), 'without rules nothing is hidden');

		$tuned = Comparison::buildPayload(1, array(2), $attributes, 8, $rules);
		$labels = array_column($tuned['rows'], 'label');
		$rows = array();

		foreach ($tuned['rows'] as $row) {
			$rows[$row['label']] = $row;
		}

		Assert::false(in_array('Тип', $labels, true), 'hide removes the row');
		Assert::same(2, count($tuned['rows']), 'the other rows stay');
		Assert::same('worse', $rows['Місткість']['state'], 'higher makes 750 мл beat 500 мл');
		Assert::false($rows['Місткість']['cells'][0]['best'], 'our smaller volume is not the best cell');
		Assert::true($rows['Місткість']['cells'][1]['best'], 'the competitor holds the best cell now');
	},

	'a neutral rule suppresses the winner even for a known direction' => static function () use ($dc_attributes): void {
		$attributes = array(
			1 => $dc_attributes(array(
				array(1, 'Вага', '187 g'),
				array(2, 'Гарантія', '12 місяців'),
			)),
			2 => $dc_attributes(array(
				array(1, 'Вага', '232 g'),
				array(2, 'Гарантія', '24 місяці'),
			)),
		);

		$payload = Comparison::buildPayload(1, array(2), $attributes, 8, array(1 => 'neutral'));
		$rows = array();

		foreach ($payload['rows'] as $row) {
			$rows[$row['label']] = $row;
		}

		Assert::same('differs', $rows['Вага']['state'], 'a neutral rule wins over the "weight is lower" dictionary entry');
		Assert::false($rows['Вага']['cells'][0]['best'], 'no cell is marked best');
		Assert::false($rows['Вага']['cells'][1]['best'], 'no cell is marked best');
		Assert::same('worse', $rows['Гарантія']['state'], 'the unaffected row keeps its dictionary direction (12 vs 24 months)');
		Assert::true($rows['Гарантія']['cells'][1]['best'], 'the longer warranty is still the best cell');
	},

	'hiding everything leaves no block' => static function () use ($dc_attributes): void {
		$attributes = array(
			1 => $dc_attributes(array(
				array(1, 'Вага', '187 g'),
				array(2, 'Гарантія', '12 місяців'),
			)),
			2 => $dc_attributes(array(
				array(1, 'Вага', '232 g'),
				array(2, 'Гарантія', '24 місяці'),
			)),
		);

		$payload = Comparison::buildPayload(1, array(2), $attributes, 8, array(1 => 'hide', 2 => 'hide'));

		Assert::same(array(), $payload['rows'], 'no rows');
		Assert::same(0, $payload['visible'], 'nothing visible');
	},

	'visible/hidden split keeps every row in the payload' => static function () use ($dc_attributes): void {
		$own = array();
		$other = array();

		for ($i = 1; $i <= 12; $i++) {
			$own[] = array($i, 'Measure ' . $i, (string)($i * 10) . ' mm');
			$other[] = array($i, 'Measure ' . $i, (string)($i * 5) . ' mm');
		}

		$payload = Comparison::buildPayload(1, array(2), array(1 => $dc_attributes($own), 2 => $dc_attributes($other)), 8);

		Assert::count(12, $payload['rows'], 'the template needs every row to expand without a round trip');
		Assert::same(8, $payload['visible'], 'first 8 rows are visible');
		Assert::same(4, $payload['hidden_count'], 'the rest sits behind the toggle');
	},

	'no attributes means no block' => static function () use ($dc_attributes): void {
		$payload = Comparison::buildPayload(1, array(2), array(1 => array(), 2 => $dc_attributes(array(array(1, 'RAM', '8 GB')))), 8);

		Assert::same(array(), $payload['rows'], 'an attribute-less product has nothing to compare');
		Assert::same(array(), $payload['columns'], 'no columns either');

		$sparse = Comparison::buildPayload(1, array(2), array(
			1 => $dc_attributes(array(array(1, 'Brand', 'Apple'), array(2, 'Country of origin', 'China'))),
			2 => $dc_attributes(array(array(1, 'Brand', 'Samsung'), array(2, 'Country of origin', 'Vietnam'))),
		), 8);

		Assert::same(array(), $sparse['rows'], 'identity-only attributes do not justify a table');
	},

	'payload round-trips through JSON unchanged' => static function () use ($dc_attributes): void {
		$attributes = array(
			1 => $dc_attributes(array(array(1, 'Weight', '187 g'), array(2, 'RAM', '8 GB'))),
			2 => $dc_attributes(array(array(1, 'Weight', '232 g'), array(2, 'RAM', '12 GB'))),
		);

		$payload = Comparison::buildPayload(1, array(2), $attributes, 8);
		$encoded = (string)json_encode($payload, JSON_UNESCAPED_UNICODE);
		$decoded = json_decode($encoded, true);

		// Compare the serialised form: JSON turns a whole float delta (0.0) into
		// an int on the way back, which is irrelevant to the storefront but would
		// make a strict array comparison lie.
		Assert::same($encoded, json_encode($decoded, JSON_UNESCAPED_UNICODE), 'the payload survives a JSON round trip');
		Assert::same(array(2), $decoded['columns'], 'columns survive');
		Assert::same('Weight', $decoded['rows'][0]['label'], 'rows survive');
		Assert::same(2, $decoded['visible'], 'the visible/hidden split survives (everything fits)');
	},

	'N-column rating pivots on the best value' => static function (): void {
		$rows = Comparison::rateCells(array('8 GB', '12 GB', '16 GB'), 'RAM');

		Assert::false($rows[0]['best'], 'the smallest cell is not best');
		Assert::true($rows[2]['best'], 'the largest cell is best');
		Assert::same('worse', $rows[0]['state'], 'the gap is reported on the weaker cell');
		Assert::same(-0.5, (float)$rows[0]['delta'], '8 GB is 50% below the best column');
		Assert::same(0.0, (float)$rows[2]['delta'], 'the best column is the pivot');

		$rows = Comparison::rateCells(array('1.5 h', '~1.2 h'), 'Charging time');

		Assert::true($rows[1]['best'], 'lower is better for charging time');
		Assert::same(-0.25, (float)$rows[0]['delta'], '1.5 h is 25% worse than 1.2 h');

		$rows = Comparison::rateCells(array('512 ГБ', '1 ТБ'), 'Storage');

		Assert::true($rows[1]['best'], 'unit families still cross-convert');
		Assert::same(-0.5, (float)$rows[0]['delta'], '512 ГБ is half of 1 ТБ');
	},

	'unitless numbers are compared numerically too' => static function (): void {
		// "Year of release: 2023 | 2023 | 2024" is a magnitude even though it
		// carries no unit. The comparison page used to require a non-empty unit
		// family, so every unitless row silently fell into the string branch and
		// never named a winner — while the product page's buildRow() compared the
		// very same values numerically.
		$rows = Comparison::rateCells(array('2023', '2023', '2024'), 'Year of release');

		Assert::true($rows[2]['best'], 'the newest year wins a higher-is-better row');
		Assert::false($rows[0]['best'], 'an older year is not best');
		Assert::same('worse', $rows[0]['state'], 'the older value is behind');

		// A lower-is-better unitless row keeps working.
		$rows = Comparison::rateCells(array('12', '8'), 'Noise level', 'lower');

		Assert::true($rows[1]['best'], 'the smaller unitless number wins a lower-is-better row');

		// Mixed families still never compare: a capacity against a bare number.
		$rows = Comparison::rateCells(array('512 GB', '1500'), 'Storage');

		Assert::false($rows[0]['best'], 'a unitless number cannot beat a capacity');
		Assert::false($rows[1]['best'], 'and the capacity cannot beat it either');
	},

	'a competitor-only attribute becomes a row' => static function () use ($dc_attributes): void {
		// The most valuable kind of difference: they have it, we do not. Rows were
		// built from the viewed product's attribute set alone, so "NFC: Yes" next
		// to nothing never reached the table.
		$payload = Comparison::buildPayload(
			1,
			array(2),
			array(
				1 => $dc_attributes(array(
					array(1, 'RAM', '8 GB'),
					array(2, 'Weight', '200 g'),
				)),
				2 => $dc_attributes(array(
					array(1, 'RAM', '16 GB'),
					array(2, 'Weight', '220 g'),
					array(3, 'NFC', 'Yes'),
				)),
			),
			8
		);

		$labels = array();

		foreach ($payload['rows'] as $row) {
			$labels[$row['label']] = $row;
		}

		Assert::true(isset($labels['NFC']), 'the rival-only attribute has a row');
		Assert::same('', $labels['NFC']['cells'][0]['text'], 'our cell stays empty');
		Assert::same('missing', $labels['NFC']['cells'][0]['state'], 'and is marked missing, not equal');
		Assert::false($labels['NFC']['cells'][0]['best'], 'a value we do not have is never our win');
		Assert::same('Yes', $labels['NFC']['cells'][1]['text'], 'the competitor value is shown');
		Assert::true(in_array($labels['NFC']['state'], array('worse', 'differs'), true), 'the row never claims a win for us');

		// The row order still puts our loss last and our advantage first.
		Assert::same('Weight', $payload['rows'][0]['label'], 'our advantage is first');
	},

	'list and neutral rows never invent a winner' => static function (): void {
		$rows = Comparison::rateCells(array('5G, Wi-Fi 6', '5G, Wi-Fi 6, Bluetooth 5.3'), 'Connectivity', 'higher');

		Assert::true($rows[1]['best'], 'the richer feature set wins');
		Assert::same('worse', $rows[0]['state'], 'the smaller set is behind');

		$rows = Comparison::rateCells(array('CE', 'FCC'), 'Certification', 'neutral');

		Assert::false($rows[0]['best'], 'neutral rows have no winner');
		Assert::false($rows[1]['best'], 'neutral rows have no winner');
		Assert::same('differs', $rows[1]['state'], 'values are still shown as different');
	},

	'flattenAttributes understands the grouped model shape' => static function (): void {
		$grouped = array(
			7 => array(
				array(
					'attribute_group_id' => 1,
					'name'               => 'Specs',
					'attribute'          => array(
						array('attribute_id' => 11, 'name' => 'RAM', 'text' => '8 GB'),
						array('attribute_id' => 12, 'name' => 'Weight', 'text' => '187 g'),
					),
				),
			),
		);

		$flat = Comparison::flattenAttributes($grouped);

		Assert::count(2, $flat[7], 'both attributes are flattened');
		Assert::same(11, $flat[7][0]['attribute_id'], 'ids are preserved');

		$map = Comparison::attributeMap($flat[7]);

		Assert::same('8 GB', $map[11]['text'], 'attributeMap reads the flat list too');
	},
);
