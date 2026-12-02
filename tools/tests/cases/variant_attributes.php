<?php
/**
 * Variant option values may stand in for identically named product attributes.
 *
 * The storefront must stay configuration-free: no mapping field in the admin,
 * no extra choice for the customer. Only an exact localised name match is
 * trusted, identity data is left to the comparison engine's skip list, and an
 * option without a matching attribute never creates a new row.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Catalog\VariantAttributes;

return array(
	'exact localised names map an option to an attribute' => static function (): void {
		$options = array(
			array('option_id' => 4, 'name' => 'RAM'),
			array('option_id' => 1, 'name' => 'Color'),
			array('option_id' => 3, 'name' => 'Память'),
		);

		$attributes = array(
			array('attribute_id' => 19, 'name' => 'RAM'),
			array('attribute_id' => 3, 'name' => 'Color'),
			array('attribute_id' => 15, 'name' => 'Screen diagonal'),
		);

		$map = VariantAttributes::mapByName($options, $attributes);

		Assert::same(array(4 => 19), $map, 'only the exact, non-identity name is mapped');
		Assert::same(array(4 => 19), VariantAttributes::mapByName($options, array(
			array('attribute_id' => 19, 'name' => '  ram '),
			array('attribute_id' => 3, 'name' => 'Color'),
		)), 'case and whitespace folding is the whole tolerance');
	},

	'overlay is opt-in by data, never by settings' => static function (): void {
		$attributes = array(
			array('attribute_id' => 19, 'name' => 'RAM', 'text' => '12 GB'),
			array('attribute_id' => 15, 'name' => 'Screen diagonal', 'text' => '6.8"'),
		);

		$same = VariantAttributes::overlay($attributes, array(
			array('option_id' => 4, 'name' => '12 GB'),
		), array(4 => 19));

		Assert::false($same['changed'], 'an identical variant value changes nothing');
		Assert::same('12 GB', $same['attributes'][0]['text'], 'the value is preserved');

		$changed = VariantAttributes::overlay($attributes, array(
			array('option_id' => 4, 'name' => '16 GB'),
			array('option_id' => 3, 'name' => 'Silver'),
		), array(4 => 19));

		Assert::true($changed['changed'], 'a different variant value is reported');
		Assert::same('16 GB', $changed['attributes'][0]['text'], 'the concrete variant wins');
		Assert::same('6.8"', $changed['attributes'][1]['text'], 'unrelated rows keep their value');
		Assert::count(2, $changed['attributes'], 'no row is invented for an unmatched option');

		$unmapped = VariantAttributes::overlay($attributes, array(
			array('option_id' => 3, 'name' => 'Silver'),
		), array(4 => 19));

		Assert::false($unmapped['changed'], 'an option without a mapping is ignored');
	},
);
