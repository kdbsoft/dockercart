<?php
/**
 * System Update source — fixed repository, host-tracked branch.
 *
 * The GUI updater executes code from the archive it downloads, so the source
 * must not be a form field or a worker argument. The repository is a constant
 * shared by the admin model, the scheduler and the CLI worker; the branch is
 * taken from `host-git.json` (written by `make update`) with a `main` fallback,
 * so the GUI and git paths do not silently deploy different code.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\UpdateSource;

const UPDATE_SOURCE_LOCALES = ['en-gb', 'ru-ua', 'uk-ua'];

/**
 * @return string an empty, private state directory
 */
function update_source_state_dir(): string {
	$dir = sys_get_temp_dir() . '/dockercart-update-source-' . bin2hex(random_bytes(6));

	if (!mkdir($dir, 0775, true)) {
		throw new RuntimeException('Cannot create test state directory: ' . $dir);
	}

	return $dir;
}

function update_source_write_state(string $dir, string $json): void {
	file_put_contents($dir . '/host-git.json', $json);
}

function update_source_remove_dir(string $dir): void {
	@unlink($dir . '/host-git.json');
	@rmdir($dir);
}

function update_source_remove_tree(string $dir): void {
	exec('rm -rf ' . escapeshellarg($dir));
}

return [
	'fixed remote is never read from host-git.json' => static function (): void {
		$dir = update_source_state_dir();

		try {
			update_source_write_state($dir, '{"origin":"https://evil.example/attacker","branch":"main"}');
			$config = UpdateSource::resolve($dir);

			Assert::same('https://github.com/kdbsoft/dockercart', UpdateSource::REMOTE);
			Assert::same(UpdateSource::REMOTE, $config['remote']);
			Assert::same('main', $config['branch']);
		} finally {
			update_source_remove_dir($dir);
		}
	},

	'branch follows the host git checkout' => static function (): void {
		$dir = update_source_state_dir();

		try {
			update_source_write_state($dir, json_encode(['origin' => 'git@github.com:kdbsoft/dockercart.git', 'branch' => 'dev']));
			Assert::same('dev', UpdateSource::resolve($dir)['branch']);

			update_source_write_state($dir, json_encode(['branch' => '  release/1.0  ']));
			Assert::same('release/1.0', UpdateSource::resolve($dir)['branch']);
		} finally {
			update_source_remove_dir($dir);
		}
	},

	'missing or invalid state falls back to main' => static function (): void {
		$dir = update_source_state_dir();

		try {
			Assert::same('main', UpdateSource::resolve($dir)['branch']);

			foreach (['', '{', '{"branch":"../etc"}', '{"branch":"main; rm -rf /"}', '{"branch":42}'] as $state) {
				update_source_write_state($dir, $state);
				Assert::same('main', UpdateSource::resolve($dir)['branch'], 'bad state: ' . $state);
			}
		} finally {
			update_source_remove_dir($dir);
		}
	},

	'https and ssh origins identify the same repository' => static function (): void {
		$canonical = UpdateSource::normalizeRemote(UpdateSource::REMOTE);

		Assert::same($canonical, UpdateSource::normalizeRemote('https://github.com/kdbsoft/dockercart.git'));
		Assert::same($canonical, UpdateSource::normalizeRemote('git@github.com:kdbsoft/dockercart.git'));
		Assert::same($canonical, UpdateSource::normalizeRemote('ssh://git@github.com/kdbsoft/dockercart/'));
		Assert::notSame($canonical, UpdateSource::normalizeRemote('https://github.com/other/dockercart'));
	},

	'admin model resolves the source instead of persisting one' => static function (): void {
		$model = repo_file('upload/admin/model/tool/update.php');

		Assert::contains('UpdateSource::resolve($this->updateDir())', $model);
		Assert::contains('UpdateSource::normalizeRemote', $model);
		Assert::notContains('saveConfig', $model);
		Assert::notContains("get('dockercart_update_remote')", $model);
		Assert::notContains("get('dockercart_update_branch')", $model);
	},

	'controller has no settings form and starts the worker without source arguments' => static function (): void {
		$controller = repo_file('upload/admin/controller/tool/update.php');

		Assert::notContains("request->post['remote']", $controller);
		Assert::notContains("request->post['branch']", $controller);
		Assert::notContains('saveConfig', $controller);
		Assert::notContains('escapeshellarg($remote)', $controller);
		Assert::notContains('escapeshellarg($branch)', $controller);
		Assert::contains("escapeshellarg(\$script)\n\t\t\t\t. ' > '", $controller);
		Assert::contains("'update_source'", $controller);
	},

	'worker derives the source and ignores argv' => static function (): void {
		$worker = repo_file('upload/admin/cli/dockercart_update.php');

		Assert::notContains('$argv', $worker);
		Assert::contains('UpdateSource::resolve($updateDir)', $worker);
	},

	'template shows the source read-only' => static function (): void {
		$template = repo_file('upload/admin/view/template/tool/update.twig');

		Assert::notContains('<form', $template);
		Assert::notContains('name="remote"', $template);
		Assert::notContains('name="branch"', $template);
		Assert::contains("{{ update_source|escape('html') }}", $template);
	},

	'start.sh and update.sh share the same host-git state writer' => static function (): void {
		$start = repo_file('start.sh');
		$update = repo_file('update.sh');
		$script = repo_file('scripts/write-host-git-state.sh');

		Assert::contains('scripts/write-host-git-state.sh', $start);
		Assert::contains('scripts/write-host-git-state.sh', $update);
		Assert::contains('git symbolic-ref --quiet --short HEAD', $script);
		Assert::contains('host-git.json', $script);

		// Must be available before the containers (and the admin page) start.
		$writer = strpos($start, 'scripts/write-host-git-state.sh');
		$up = strpos($start, 'docker compose "${COMPOSE_FILES[@]}" up -d --build --remove-orphans');
		Assert::true($writer !== false && $up !== false && $writer < $up, 'host state must be written before `up`');
	},

	'host-git writer produces the document the resolver reads' => static function (): void {
		exec('command -v git 2>/dev/null', $found, $rc);

		if ($rc !== 0) {
			throw new SkippedTest('git is not installed');
		}

		$dir = sys_get_temp_dir() . '/dockercart-host-git-' . bin2hex(random_bytes(6));
		$stateDir = $dir . '/state';
		mkdir($dir . '/upload', 0775, true);
		file_put_contents($dir . '/upload/VERSION', "9.9.9\n");

		try {
			$quoted = escapeshellarg($dir);
			exec('git init -q ' . $quoted . ' 2>&1', $out, $rc);
			Assert::same(0, $rc, implode("\n", $out));
			exec('git -C ' . $quoted . ' config user.email test@dockercart.local 2>&1', $out, $rc);
			Assert::same(0, $rc);
			exec('git -C ' . $quoted . ' config user.name test 2>&1', $out, $rc);
			Assert::same(0, $rc);
			exec('git -C ' . $quoted . ' remote add origin https://github.com/kdbsoft/dockercart.git 2>&1', $out, $rc);
			Assert::same(0, $rc);
			exec('git -C ' . $quoted . ' add upload/VERSION 2>&1', $out, $rc);
			Assert::same(0, $rc);
			exec('git -C ' . $quoted . ' commit -qm init 2>&1', $out, $rc);
			Assert::same(0, $rc, implode("\n", $out));

			$writer = escapeshellarg(REPO_ROOT . '/scripts/write-host-git-state.sh');
			exec($writer . ' ' . $quoted . ' ' . escapeshellarg($stateDir) . ' 2>&1', $out, $rc);
			Assert::same(0, $rc, implode("\n", $out));

			$state = json_decode((string)file_get_contents($stateDir . '/host-git.json'), true);
			Assert::true(is_array($state));
			Assert::same('https://github.com/kdbsoft/dockercart.git', $state['origin']);
			Assert::true($state['branch'] !== '', 'the writer must record the checked-out branch');
			Assert::same('9.9.9', $state['version']);
			Assert::same($state['branch'], UpdateSource::resolve($stateDir)['branch']);
		} finally {
			update_source_remove_tree($dir);
		}
	},

	'locale files expose the new labels and drop the old form strings' => static function (): void {
		foreach (UPDATE_SOURCE_LOCALES as $locale) {
			$strings = read_language_file(REPO_ROOT . '/upload/admin/language/' . $locale . '/tool/update.php');

			foreach (['text_source', 'text_source_hint', 'text_source_match', 'text_source_mismatch', 'error_fetch'] as $key) {
				Assert::true(isset($strings[$key]) && $strings[$key] !== '', $locale . ' missing ' . $key);
			}

			foreach (['text_success', 'entry_remote', 'entry_branch', 'help_remote', 'help_branch', 'button_save', 'error_required', 'error_remote', 'error_branch'] as $key) {
				Assert::false(isset($strings[$key]), $locale . ' still has obsolete ' . $key);
			}
		}
	},
];
