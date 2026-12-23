<?php
/**
 * Compose project-name and legacy flat-.env guards.
 *
 * Two server-side regressions that broke `make start` on an existing checkout:
 *
 *   1. `sanitize_project_name()` converted every non-alphanumeric character to
 *      '-', so a checkout in `vorota-shop_com_ua` became `vorota-shop-com-ua`
 *      while both docker compose and podman-compose normalize the project to
 *      `vorota-shop_com_ua` (they keep '_' and '-' and drop anything else).
 *      start.sh then looked for `vorota-shop-com-ua_scheduler`, printed
 *      "Missing container(s)" after a successful `up` and exited 1; the wrong
 *      DB volume name also triggered a bogus first-install run.
 *   2. Old .env files still carried `MARIADB_DATABASE=${DB_DATABASE}` /
 *      `MARIADB_USER=${DB_USERNAME}` / `MARIADB_PASSWORD=${DB_PASSWORD}`.
 *      podman-compose does not expand those, and the old validator hard-failed
 *      on an existing store. start.sh now flattens the aliases to the literal
 *      DB_* values before anything reads .env, and the validator heals before
 *      rejecting anything still unresolved.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * Is bash usable for the behavioural checks?
 */
function projenv_bash_available(): bool {
	if (!function_exists('exec')) {
		return false;
	}

	$disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));

	if (in_array('exec', $disabled, true) || !is_file(REPO_ROOT . '/scripts/project-name.sh')) {
		return false;
	}

	exec('command -v bash', $output, $status);

	return $status === 0;
}

/**
 * Run a bash snippet in the repo root with a clean environment.
 *
 * @param array<int, string> $args
 * @return array{0: int, 1: string}
 */
function projenv_run(string $script, array $args = []): array {
	$command = 'cd ' . escapeshellarg(REPO_ROOT) . ' && env -i PATH='
		. escapeshellarg(getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin')
		. ' bash -c ' . escapeshellarg($script) . ' _';

	foreach ($args as $arg) {
		$command .= ' ' . escapeshellarg($arg);
	}

	$output = [];
	$status = 0;
	exec($command . ' 2>&1', $output, $status);

	return [$status, implode("\n", $output)];
}

/**
 * Temporary file that is removed when the process ends.
 */
function projenv_tmpfile(string $content, int $mode = 0600): string {
	$file = sys_get_temp_dir() . '/dc-projenv-' . bin2hex(random_bytes(6)) . '.env';
	file_put_contents($file, $content);
	chmod($file, $mode);

	register_shutdown_function(static function () use ($file): void {
		@unlink($file);
	});

	return $file;
}

return [
	'project-name: underscores/dashes kept, matching Compose normalization' => static function (): void {
		if (!projenv_bash_available()) {
			throw new SkippedTest('bash is not available in this environment');
		}

		$cases = [
			'vorota-shop_com_ua' => 'vorota-shop_com_ua',
			'myshop_2' => 'myshop_2',
			'123shop' => '123shop',
			'Vorota-Shop.com UA' => 'vorota-shopcomua',
			'_leading__name' => 'leading__name',
			'a--b_c' => 'a--b_c',
			'...' => 'dockercart',
		];

		foreach ($cases as $raw => $expected) {
			[$status, $output] = projenv_run(
				'. ./scripts/project-name.sh; sanitize_project_name "$1"',
				[$raw]
			);

			Assert::same(0, $status, 'sanitize_project_name failed: ' . $output);
			Assert::same($expected, $output, 'wrong project name for "' . $raw . '"');
		}
	},

	'start.sh/configure-env.sh/Makefile share the project normalizer' => static function (): void {
		$start = repo_file('start.sh');
		$wizard = repo_file('scripts/configure-env.sh');
		$makefile = repo_file('Makefile');

		Assert::contains('sanitize_project_name', $start, 'start.sh must use the shared sanitizer');
		Assert::contains('scripts/project-name.sh', $start, 'start.sh must source scripts/project-name.sh');
		Assert::contains('sanitize_project_name', $wizard, 'the wizard must use the shared sanitizer');
		Assert::contains('fixed="$(sanitize_project_name "$project")"', $wizard, 'an explicit COMPOSE_PROJECT_NAME must be normalized like Compose');
		Assert::contains('scripts/project-name.sh', $makefile, 'make clean must use the shared sanitizer instead of an inline copy');
		Assert::notContains("tr -c 'a-z0-9' '-'", $makefile, 'the inline sanitizer that turned "_" into "-" must be gone');
	},

	'start.sh: legacy nested DB aliases are flattened before .env is loaded' => static function (): void {
		$start = repo_file('start.sh');

		Assert::contains('heal_flat_env .env', $start, 'start.sh must heal old nested MARIADB_* aliases before load_env');
		Assert::contains('load_env .env', $start, 'start.sh must still load .env');
		Assert::contains('. ./scripts/load-env.sh', $start, 'start.sh must source the shared env helpers');
		Assert::contains('heal_flat_env "$env_file"', repo_file('scripts/configure-env.sh'), 'the validator must heal before rejecting');
	},

	'load-env.sh: heal_flat_env rewrites old aliases to flat DB_* values' => static function (): void {
		if (!projenv_bash_available()) {
			throw new SkippedTest('bash is not available in this environment');
		}

		$file = projenv_tmpfile(implode("\n", [
			'DB_DATABASE=vorota',
			'DB_USERNAME=vorota_user',
			'DB_PASSWORD=s3cr3t',
			'MARIADB_DATABASE=${DB_DATABASE}',
			'MARIADB_USER=${DB_USERNAME:-fallback_user}',
			'MARIADB_PASSWORD=${DB_PASSWORD}',
			'MARIADB_ROOT_PASSWORD=${DB_PASSWORD}',
			'UNRELATED=${DB_DATABASE}',
			'',
		]));

		[$status, $output] = projenv_run(
			'. ./scripts/load-env.sh; heal_flat_env "$1"',
			[$file]
		);

		Assert::same(0, $status, 'heal_flat_env failed: ' . $output);
		Assert::contains('MARIADB_DATABASE=vorota', (string)file_get_contents($file), 'MARIADB_DATABASE must become the flat DB_DATABASE value');
		Assert::contains('MARIADB_USER=vorota_user', (string)file_get_contents($file), 'MARIADB_USER must resolve ${DB_USERNAME}');
		Assert::contains('MARIADB_PASSWORD=s3cr3t', (string)file_get_contents($file), 'MARIADB_PASSWORD must resolve ${DB_PASSWORD}');
		Assert::contains('MARIADB_ROOT_PASSWORD=s3cr3t', (string)file_get_contents($file), 'MARIADB_ROOT_PASSWORD must resolve too');
		Assert::contains('UNRELATED=${DB_DATABASE}', (string)file_get_contents($file), 'only the four MARIADB_* keys are rewritten');
		Assert::false(
			(bool)preg_match('/^MARIADB_(DATABASE|USER|PASSWORD|ROOT_PASSWORD)=.*\$\{/m', (string)file_get_contents($file)),
			'no nested DB alias may remain in the MARIADB_* lines'
		);
		Assert::same('0600', substr(sprintf('%o', fileperms($file)), -4), 'healing must preserve .env permissions');

		// Second run is a no-op (no output, content unchanged).
		$after = (string)file_get_contents($file);
		[$status, $output] = projenv_run('. ./scripts/load-env.sh; heal_flat_env "$1"', [$file]);
		Assert::same(0, $status, 'second heal_flat_env must succeed');
		Assert::same('', $output, 'healed .env must not report changes again');
		Assert::same($after, (string)file_get_contents($file), 'heal_flat_env must be idempotent');
	},

	'.env.example: no nested MARIADB_* aliases' => static function (): void {
		$template = repo_file('.env.example');

		Assert::contains('MARIADB_DATABASE=dockercart', $template, '.env.example must ship a flat MARIADB_DATABASE');
		Assert::contains('MARIADB_USER=dockercart', $template, '.env.example must ship a flat MARIADB_USER');
		Assert::contains('MARIADB_PASSWORD=dockercart_password', $template, '.env.example must ship a flat MARIADB_PASSWORD');

		foreach (['MARIADB_DATABASE', 'MARIADB_USER', 'MARIADB_PASSWORD', 'MARIADB_ROOT_PASSWORD'] as $key) {
			Assert::false(
				(bool)preg_match('/^' . $key . '=.*\$\{/m', $template),
				'.env.example must not contain nested ${...} in ' . $key
			);
		}
	},
];
