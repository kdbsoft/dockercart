<?php
/**
 * Local lint parity — every CI job has a `make` target, and `make lint` runs it.
 *
 * `.github/workflows/Lint.yml` grew to seven jobs, but `AGENTS.md` kept
 * documenting the original four and the Makefile grew no target at all, so the
 * level-4 PHPStan gate (`phpstan-strict`, added in 77c6035f) was green-on-GitHub,
 * invisible locally: a `$candidate !== ''` guard that the docs' level-1 command
 * cannot see failed a PR while `make test` and the documented PHPStan run both
 * passed. A gate nobody runs before pushing is a gate that reports after the push.
 *
 * This case keeps the two lists in step: add a job to the workflow without a
 * local mirror and the build fails here instead of on GitHub.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * CI job name → the make target(s) that reproduce it locally.
 *
 * `deploy-config` covers three concerns (shell syntax/shellcheck, compose
 * validation, repo hygiene), hence three targets.
 *
 * @return array<string, array<int, string>>
 */
function lint_gate_map(): array {
	return array(
		'syntax'          => array('lint-syntax'),
		'tests'           => array('lint-tests'),
		'phpstan'         => array('phpstan'),
		'phpstan-strict'  => array('phpstan-strict'),
		'cs-fixer'        => array('cs-fixer'),
		'migration-smoke' => array('lint-migrations'),
		'deploy-config'   => array('lint-shell', 'lint-compose', 'lint-hygiene'),
	);
}

/**
 * Job ids declared under the top-level `jobs:` key of a workflow file.
 *
 * @return array<int, string>
 */
function lint_workflow_jobs(string $workflow): array {
	$jobs = array();
	$in_jobs = false;

	foreach (preg_split('/\R/', $workflow) ?: array() as $line) {
		if (preg_match('/^jobs:\s*$/', $line) === 1) {
			$in_jobs = true;

			continue;
		}

		if (!$in_jobs) {
			continue;
		}

		// Any other top-level key ends the block; the file has none after jobs,
		// but a future insert must not be read as a job name.
		if (preg_match('/^[A-Za-z_]/', $line) === 1) {
			break;
		}

		if (preg_match('/^ {2}([A-Za-z0-9_-]+):\s*$/', $line, $matches) === 1) {
			$jobs[] = $matches[1];
		}
	}

	return $jobs;
}

/**
 * The target list of the `lint` aggregate recipe.
 */
function lint_aggregate_targets(string $makefile): string {
	$found = preg_match('/^lint:.*?\n\t@fail=.*?for t in ([^;]+);/ms', $makefile, $matches);

	if ($found !== 1) {
		throw new TestFailure('the `lint` target must run the gates through a `for t in ...` loop (Makefile)');
	}

	return $matches[1];
}

return [
	'every CI job has a local make target mapped to it' => static function (): void {
		$jobs = lint_workflow_jobs(repo_file('.github/workflows/Lint.yml'));

		Assert::same(
			array('syntax', 'tests', 'phpstan', 'migration-smoke', 'phpstan-strict', 'cs-fixer', 'deploy-config'),
			$jobs,
			'update lint_gate_map() in tools/tests/cases/lint_gates.php when the workflow jobs change'
		);

		Assert::same(
			array(),
			array_diff($jobs, array_keys(lint_gate_map())),
			'a CI job without a local mirror is a gate that only fires after the push'
		);
	},

	'make lint runs every mapped target' => static function (): void {
		$targets = preg_split('/\s+/', trim(lint_aggregate_targets(repo_file('Makefile')))) ?: array();

		foreach (lint_gate_map() as $job => $job_targets) {
			foreach ($job_targets as $target) {
				Assert::contains(
					$target,
					' ' . implode(' ', $targets) . ' ',
					'`make lint` must run ' . $target . ' (mirrors the CI job "' . $job . '")'
				);
			}
		}
	},

	'the aggregate does not fail fast' => static function (): void {
		$makefile = repo_file('Makefile');
		$recipe = '';

		Assert::same(1, preg_match('/^lint:.*?\n\t@fail=.*?for t in .*?\n\n/ms', $makefile, $matches), 'the lint recipe must stay one shell block');
		$recipe = $matches[0];

		// `|| fail="$$fail $$t"` keeps going after a failing gate; `exit 1` at the
		// end reports it. A fail-fast recipe would hide the second finding.
		Assert::contains('|| fail="$$fail $$t"', $recipe, 'a failing gate must not stop the run');
		Assert::contains('exit 1', $recipe, 'the aggregate must exit non-zero when a gate failed');
	},

	'the strict PHPStan gate still targets the namespaced libs at level 4' => static function (): void {
		$config = repo_file('phpstan.dockercart.neon');

		Assert::contains('level: 4', $config, 'the second PHPStan gate is the level-4 one');
		Assert::contains('./upload/system/library/dockercart/', $config, 'it must keep scanning the namespaced libraries');
		Assert::contains('phpstan.dockercart-baseline.neon', $config, 'pre-existing findings stay frozen in the baseline');
	},
];
