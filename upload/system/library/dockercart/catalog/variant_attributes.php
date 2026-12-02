<?php
/**
 * Variant-specific attribute values, without any configuration in the admin.
 *
 * Configurable products carry their concrete specification in option values
 * ("16 GB", "512 GB") while `oc_product_attribute` usually holds the value of
 * the default variant. When the option and the attribute describe the same
 * characteristic (their localised names are exactly the same), the variant
 * value is the one the customer is actually looking at and must win in the
 * comparison. Everything else is left alone: identity options (colour, model)
 * are skipped by the comparison engine anyway, and an option with no matching
 * attribute does not invent a new row.
 *
 * Pure functions: no DB, no registry, no config. Callers pass already-loaded
 * localised names/values, so the worker, the live fallback and both storefront
 * surfaces get the same result.
 *
 * @package    DockerCart
 * @subpackage Library
 */

declare(strict_types=1);

namespace Dockercart\Catalog;

final class VariantAttributes {
	/**
	 * Localised name -> comparable key. Deliberately conservative: only exact
	 * matches after decoding entities and folding case/whitespace/apostrophes.
	 *
	 * @param string $name
	 * @return string
	 */
	public static function normalize(string $name): string {
		$name = html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$name = str_replace(array("\u{02BC}", "\u{2019}", "\u{2018}", '`'), "'", $name);
		$name = (string)preg_replace('/\s+/u', ' ', $name);

		return mb_strtolower(trim($name), 'UTF-8');
	}

	/**
	 * option_id => attribute_id for exactly matching localised names.
	 *
	 * @param array<int, array<string, mixed>> $options    ['option_id' => int, 'name' => string]
	 * @param array<int, array<string, mixed>> $attributes ['attribute_id' => int, 'name' => string]
	 * @return array<int, int>
	 */
	public static function mapByName(array $options, array $attributes): array {
		$by_name = array();

		foreach ($attributes as $attribute) {
			$name = self::normalize((string)($attribute['name'] ?? ''));

			if ($name === '' || Comparison::isSkippedName($name)) {
				continue;
			}

			$by_name[$name] = (int)($attribute['attribute_id'] ?? 0);
		}

		$map = array();

		foreach ($options as $option) {
			$name = self::normalize((string)($option['name'] ?? ''));
			$option_id = (int)($option['option_id'] ?? 0);

			if ($option_id > 0 && $name !== '' && isset($by_name[$name])) {
				$map[$option_id] = $by_name[$name];
			}
		}

		return $map;
	}

	/**
	 * Replace attribute texts with the selected variant's option values.
	 *
	 * @param array<int, array<string, mixed>> $flatAttributes [['attribute_id'=>int,'name'=>string,'text'=>string], ...]
	 * @param array<int, array<string, mixed>> $variantValues  [['option_id'=>int,'name'=>string], ...]
	 * @param array<int, int>                  $map            option_id => attribute_id
	 * @return array{attributes:array<int,array<string,mixed>>,changed:bool}
	 */
	public static function overlay(array $flatAttributes, array $variantValues, array $map): array {
		$replacements = array();

		foreach ($variantValues as $value) {
			$option_id = (int)($value['option_id'] ?? 0);

			if ($option_id <= 0 || !isset($map[$option_id])) {
				continue;
			}

			$text = trim(strip_tags((string)($value['name'] ?? '')));

			if ($text !== '') {
				$replacements[(int)$map[$option_id]] = $text;
			}
		}

		if (!$replacements) {
			return array('attributes' => $flatAttributes, 'changed' => false);
		}

		$changed = false;
		$attributes = array();

		foreach ($flatAttributes as $attribute) {
			$attribute_id = (int)($attribute['attribute_id'] ?? 0);

			if (isset($replacements[$attribute_id]) && $replacements[$attribute_id] !== (string)($attribute['text'] ?? '')) {
				$attribute['text'] = $replacements[$attribute_id];
				$changed = true;
			}

			$attributes[] = $attribute;
		}

		return array('attributes' => $attributes, 'changed' => $changed);
	}
}
