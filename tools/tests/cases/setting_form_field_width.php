<?php
/**
 * Store settings form field width: a lone field capped at max-width: 50%
 * renders as a truncated column with the whole right half of the panel empty
 * (the i18n store-name/owner/address stack after the language grouping in
 * particular). The cap is only legitimate inside a dcx-fields--row that
 * actually holds a pair, where the two capped fields share the row.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * Return the offending lines: fields carrying an inline max-width: 50% cap
 * whose parent is not a dcx-fields--row holding at least two fields.
 *
 * @return array<int, string>
 */
function setting_width_offenders(string $relative): array {
	$lines = explode("\n", repo_file($relative));
	$stack = [];
	$siblings = [];
	$caps = [];
	$seq = 0;

	foreach ($lines as $index => $line) {
		if (!preg_match_all('~<div\b[^>]*>|</div>~', $line, $matches)) {
			continue;
		}

		foreach ($matches[0] as $token) {
			if ($token === '</div>') {
				array_pop($stack);
				continue;
			}

			$class = '';
			if (preg_match('~class="([^"]*)"~', $token, $cm)) {
				$class = $cm[1];
			}

			$node = [
				'id' => $seq++,
				'class' => $class,
				'line' => $index + 1,
				'parent' => $stack === [] ? null : $stack[count($stack) - 1],
			];

			if ($node['parent'] !== null && in_array('dcx-field', explode(' ', $class), true)) {
				$parent_id = $node['parent']['id'];
				$siblings[$parent_id] = ($siblings[$parent_id] ?? 0) + 1;
			}

			if (strpos($token, 'max-width: 50%') !== false) {
				$caps[] = $node;
			}

			$stack[] = $node;
		}
	}

	$offenders = [];

	foreach ($caps as $cap) {
		$parent = $cap['parent'];
		$paired_row = $parent !== null
			&& in_array('dcx-fields--row', explode(' ', $parent['class']), true)
			&& ($siblings[$parent['id']] ?? 0) >= 2;

		if (!$paired_row) {
			$offenders[] = $relative . ':' . $cap['line'];
		}
	}

	return $offenders;
}

/**
 * Source slices of every language pane div (component tab panes and legacy
 * stacked panes), cut by div balance (same shape as
 * admin_language_pane_segments, duplicated so this case also runs when
 * the runner filter selects it alone).
 *
 * @return array<int, string>
 */
function setting_width_pane_segments(string $source): array {
	$segments = [];
	$lines = explode("\n", $source);
	$count = count($lines);

	for ($i = 0; $i < $count; $i++) {
		if ((strpos($lines[$i], 'dc-lang-pane') === false && strpos($lines[$i], 'dc-lang-tabs__pane') === false) || strpos($lines[$i], '<div') === false) {
			continue;
		}

		$depth = 0;
		$segment = [];

		for ($j = $i; $j < $count; $j++) {
			$segment[] = $lines[$j];
			$depth += substr_count($lines[$j], '<div');
			$depth -= substr_count($lines[$j], '</div>');

			if ($j > $i && $depth <= 0) {
				break;
			}
		}

		$segments[] = implode("\n", $segment);
		$i = $j;
	}

	return $segments;
}

return [
	'store settings fields are not capped outside paired rows' => static function (): void {
		$offenders = [];

		foreach (['setting/setting.twig', 'setting/store_form.twig'] as $template) {
			$offenders = array_merge($offenders, setting_width_offenders('upload/admin/view/template/' . $template));
		}

		Assert::same([], $offenders, 'lone fields capped at 50% leave an empty right half: ' . implode(', ', $offenders));
	},

	'language pane fields carry no width cap (tab and legacy panes are full width)' => static function (): void {
		foreach (['setting/setting.twig', 'setting/store_form.twig'] as $template) {
			$relative = 'upload/admin/view/template/' . $template;
			$source = repo_file($relative);

			foreach (setting_width_pane_segments($source) as $segment) {
				Assert::notContains('max-width: 50%', $segment, $template . ' caps a grouped language variant');
			}
		}
	},

	'paired row fields keep their half-width cap' => static function (): void {
		foreach (['setting/setting.twig', 'setting/store_form.twig'] as $template) {
			$source = repo_file('upload/admin/view/template/' . $template);

			Assert::true(substr_count($source, 'max-width: 50%') >= 1, $template . ' must keep the cap on fields paired in a row');
			Assert::contains('class="dcx-field dcx-field--half"', $source, $template . ' single-field rows grow full width via dcx-field--half');
		}
	},
];
