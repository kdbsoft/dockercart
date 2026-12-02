<?php
/**
 * Scheduler schedules: one preset list for the daemon, the scheduler UI and
 * module forms.
 *
 * The similarity-index task used to be seeded with a raw `0 4 * * *`, which is
 * accurate but unreadable — the module page could only print it back at the
 * operator. Schedules are therefore presets (`DockercartScheduler::SCHEDULES`),
 * shared with System → Scheduler, and a module form writes the choice into the
 * scheduler's own task row instead of keeping a second copy in `oc_setting`.
 *
 * The daemon (`bin/dockercart_scheduler.php`) has its own PREFIX_INTERVALS map
 * and a daily/weekly/monthly branch, so the first test here fails the build when
 * the two lists drift apart.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

require_once DIR_SYSTEM . 'library/dockercart/scheduler.php';

return array(
	'the preset list covers every preset the daemon understands' => static function (): void {
		$daemon = (string)file_get_contents(UPLOAD_DIR . '/bin/dockercart_scheduler.php');

		preg_match('/const PRESET_INTERVALS = \[(.*?)\];/s', $daemon, $block);
		Assert::true(isset($block[1]), 'PRESET_INTERVALS block found in the daemon');

		preg_match_all("/'([a-z0-9_]+)'\s*=>/", $block[1], $intervals);

		foreach ($intervals[1] as $preset) {
			Assert::true(DockercartScheduler::isPreset($preset), 'interval preset "' . $preset . '" must be offered by DockercartScheduler::SCHEDULES');
		}

		// The period presets live in a `=== 'daily' || 'weekly' || 'monthly'` branch.
		preg_match_all("/===\s*'(daily|weekly|monthly)'/", $daemon, $periods);

		foreach (array_unique($periods[1]) as $preset) {
			Assert::true(DockercartScheduler::isPreset($preset), 'period preset "' . $preset . '" must be offered by DockercartScheduler::SCHEDULES');
		}

		Assert::count(count(DockercartScheduler::SCHEDULES), array_unique(DockercartScheduler::SCHEDULES), 'the preset list has no duplicates');
	},

	'every preset has a translation key from the scheduler language file' => static function (): void {
		foreach (DockercartScheduler::SCHEDULES as $preset) {
			Assert::true(isset(DockercartScheduler::SCHEDULE_LABELS[$preset]), $preset . ' has a label key');

			foreach (array('en-gb', 'ru-ua', 'uk-ua') as $locale) {
				$file = UPLOAD_DIR . '/admin/language/' . $locale . '/tool/dockercart_scheduler.php';
				$source = (string)file_get_contents($file);

				Assert::contains("\$_['" . DockercartScheduler::SCHEDULE_LABELS[$preset] . "']", $source, $preset . ' label missing in ' . $locale);			}
		}
	},

	'a posted schedule is normalised to something the daemon can run' => static function (): void {
		Assert::same('daily', DockercartScheduler::DEFAULT_SCHEDULE, 'daily is the default');
		Assert::same('daily', DockercartScheduler::normalizeSchedule('daily'), 'preset passes through');
		Assert::same('every_15m', DockercartScheduler::normalizeSchedule('  every_15m '), 'whitespace is trimmed');
		Assert::same('0 3 * * *', DockercartScheduler::normalizeSchedule('0 3 * * *'), 'a custom cron expression is kept');
		Assert::same('', DockercartScheduler::normalizeSchedule(''), 'empty means disabled');
		Assert::same('', DockercartScheduler::normalizeSchedule('disabled'), 'the UI word for disabled');
		Assert::same('daily', DockercartScheduler::normalizeSchedule('garbage'), 'unknown input never stops a task');
		Assert::same('daily', DockercartScheduler::normalizeSchedule('<script>alert(1)</script>'), 'tampered input falls back to the default');
	},

	'isPreset only accepts the shared list' => static function (): void {
		Assert::true(DockercartScheduler::isPreset('daily'), 'daily');
		Assert::true(DockercartScheduler::isPreset('every_6h'), 'every_6h');
		Assert::false(DockercartScheduler::isPreset('0 4 * * *'), 'a cron expression is not a preset');
		Assert::false(DockercartScheduler::isPreset(''), 'empty is not a preset');
		Assert::false(DockercartScheduler::isPreset('Daily'), 'presets are lower case');
	},

	'describe translates without needing a DB' => static function (): void {
		$translate = static fn(string $key): string => 'translated:' . $key;

		Assert::same('translated:text_daily', DockercartScheduler::describe('daily', $translate), 'preset label');
		Assert::same('translated:text_cron_disabled', DockercartScheduler::describe('', $translate), 'disabled label');
		Assert::same('0 3 * * *', DockercartScheduler::describe('0 3 * * *', $translate), 'a custom cron is shown as-is');
	},

	'the module form offers the shared presets and writes the task row' => static function (): void {
		$controller = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/extension/module/dockercart_compare.php');
		$model = (string)file_get_contents(UPLOAD_DIR . '/admin/model/extension/module/dockercart_compare.php');
		$template = (string)file_get_contents(UPLOAD_DIR . '/admin/view/template/extension/module/dockercart_compare.twig');

		Assert::contains('DockercartScheduler::SCHEDULES', $controller, 'options come from the scheduler list');
		Assert::contains('DockercartScheduler::SCHEDULE_LABELS', $controller, 'labels come from the scheduler translations');
		Assert::contains('tool/dockercart_scheduler', $controller, 'the scheduler language file is loaded');
		Assert::contains('text_custom', $controller, 'a raw cron set in System → Scheduler is kept as an option');
		Assert::contains("\$this->request->post['compare_schedule']", $controller, 'the form field is handled');
		Assert::notContains('module_dockercart_compare_schedule', $controller, 'the schedule must not become a module_* setting (editSetting would store a second copy)');

		Assert::contains('updateTaskSchedule(', $model, 'the model writes through the scheduler API');
		Assert::contains('DockercartScheduler::DEFAULT_SCHEDULE', $model, 'install() seeds the shared default, not a cron string');
		Assert::notContains("'0 4 * * *'", $model, 'no hard-coded cron left in the module');

		Assert::contains('name="compare_schedule"', $template, 'a select, not a read-only string');
		Assert::notContains('name="module_dockercart_compare_schedule"', $template, 'the field must not be a module_* setting');
		Assert::contains('{% for option in compare_schedules %}', $template, 'options are looped');
		Assert::notContains('{{ task.cron_schedule }}', $template, 'the raw cron string is no longer printed');
	},

	'the task is seeded enabled and daily' => static function (): void {
		$seed = (string)file_get_contents(REPO_ROOT . '/docker/mysql/migrations/20261203_product_compare_similar.sql');

		Assert::contains("'dockercart_similar_index'", $seed, 'task is seeded by the migration');
		Assert::true(
			(bool)preg_match("/'dockercart_similar_index'[^\\n]*'daily', 1, 0/", $seed),
			'the seeded row is enabled (cron_enabled = 1) and runs daily'
		);
		Assert::notContains("'0 4 * * *'", $seed, 'the seed no longer carries a raw cron string');

		$normalise = (string)file_get_contents(REPO_ROOT . '/docker/mysql/migrations/20261204_compare_schedule_daily.sql');

		Assert::contains("SET `cron_schedule` = 'daily'", $normalise, 'existing installs are normalised');
		Assert::contains("`cron_enabled`  = 1", $normalise, 'and re-enabled');
		Assert::contains("WHERE `task_type` = 'dockercart_similar_index'", $normalise, 'only this task is touched');
	},
);
