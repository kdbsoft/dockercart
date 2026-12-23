<?php
/**
 * Server-to-server transfer contract (`make transfer`).
 *
 * The transfer script is the one place that copies the whole store to another
 * host: it must pick rsync when both sides have it, fall back to scp, create a
 * database dump through the existing Makefile target, and skip the runtime junk
 * (caches, sessions, logs, node_modules, old backups). It must only transfer —
 * no stack start, database restore or other execution on the target. These
 * checks are static (files only, no SSH/Docker/DB) so they run inside the
 * normal `make test` suite.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

return [
	'Makefile: transfer target, help and docs wiring' => static function (): void {
		$makefile = repo_file('Makefile');
		$guide = repo_file('docs/guide.md');
		$readme = repo_file('README.md');

		Assert::contains('transfer:', $makefile, 'make transfer must exist');
		Assert::contains(' backup restore transfer ', $makefile, 'transfer must be in .PHONY');
		Assert::contains('./scripts/transfer.sh "$(TARGET)"', $makefile, 'the target must pass TARGET to scripts/transfer.sh');
		Assert::contains('TARGET ?= $(firstword $(filter-out transfer,$(MAKECMDGOALS)))', $makefile, 'the positional destination must be accepted as TARGET');
		Assert::contains('No rule to make target', $makefile, 'the positional-argument catch-all must keep real typos failing');
		Assert::contains('export FORCE TRANSPORT DOMAIN HTTP_PORT HTTPS_PORT MODE PROJECT CERTRESOLVER EMAIL ENV_SET', $makefile, 'the transfer options must be exported shell-safely');
		Assert::contains('copy the whole project + db to another server', strtolower($makefile), 'make help must document the transfer goal');

		Assert::contains('make transfer user@host:/srv/dockercart', $guide, 'guide §4 must document make transfer');
		Assert::contains('make transfer TARGET=user@host:/srv/dockercart', $guide, 'guide §4 must document the TARGET= form too');
		Assert::contains('DOMAIN=shop.example.com', $guide, 'guide §4 must document the DOMAIN override');
		Assert::contains('Moving the store to another server (`make transfer`)', $guide, 'guide §4 must have the transfer section');
		Assert::contains('does **not** start the stack or restore the database on the target', $guide, 'guide must state that transfer does not start/restore on the target');
		Assert::contains('make transfer user@host:/srv/dockercart', $readme, 'README must mention make transfer');
		Assert::contains('DOMAIN=shop.example.com', $readme, 'README must mention DOMAIN');
		Assert::contains('does not start the stack on the target or restore the dump', $readme, 'README must state that transfer is copy-only');
	},

	'Makefile: backup/restore follow the active compose mode' => static function (): void {
		$makefile = repo_file('Makefile');
		$backup = '';
		$restore = '';

		if (preg_match('/^backup:.*?(?=\nrestore:)/ms', $makefile, $matches) === 1) {
			$backup = $matches[0];
		}
		if (preg_match('/^restore:.*?(?=\ntransfer:)/ms', $makefile, $matches) === 1) {
			$restore = $matches[0];
		}

		Assert::contains('$(ACTIVE_COMPOSE) exec', $backup, 'make backup must use the active compose file set');
		Assert::notContains('$(COMPOSE) exec', $backup, 'make backup must not fall back to the base compose file');
		Assert::contains('$(ACTIVE_COMPOSE) exec', $restore, 'make restore must use the active compose file set');
		Assert::notContains('$(COMPOSE) exec', $restore, 'make restore must not fall back to the base compose file');
	},

	'transfer.sh: argument validation and rsync/scp fallback' => static function (): void {
		$script = repo_file('scripts/transfer.sh');

		Assert::contains('make transfer TARGET=user@host:/absolute/path', $script, 'the usage must document TARGET');
		Assert::contains('FORCE=1', $script, 'FORCE must be documented/handled');
		Assert::contains('TRANSPORT', $script, 'TRANSPORT must be supported');
		Assert::contains('remote_host="${TARGET%%:*}"', $script, 'TARGET must be split into host and path');
		Assert::contains('remote_path="${TARGET#*:}"', $script, 'TARGET must be split into host and path');
		Assert::contains('Target directory is not empty', $script, 'a non-empty target must be refused without FORCE=1');
		Assert::contains('rsync -rlptDH --info=progress2', $script, 'rsync must be the preferred transport');
		Assert::contains('scp -p -o ConnectTimeout=15', $script, 'scp must be used as the fallback');
		Assert::contains('tar -czf', $script, 'scp fallback must pack a tar archive');
		Assert::contains('command -v rsync', $script, 'rsync availability must be detected');
		Assert::contains('transport=scp', $script, 'the fallback must select scp');
		Assert::contains('command -v bash', $script, 'the target preflight must verify bash');
		Assert::contains('command -v find', $script, 'the target preflight must verify find');
		Assert::notContains('command -v docker', $script, 'the target preflight must not require Docker');
		Assert::notContains('docker info', $script, 'the target preflight must not inspect the Docker daemon');
		Assert::notContains('docker compose version', $script, 'the target preflight must not require Docker Compose');
	},

	'transfer.sh: exclusions match the documented set' => static function (): void {
		$script = repo_file('scripts/transfer.sh');

		foreach (array(
			"--exclude='/node_modules/'",
			"--exclude='/.cache/'",
			"--exclude='/backups/'",
			"--exclude='/.env'",
			"--exclude='/storage/cache/'",
			"--exclude='/storage/session/'",
			"--exclude='/storage/logs/'",
			"--exclude='/docker/nginx/logs/*'",
			"--exclude='/docker/nginx/cache/'",
			"--include='/docker/nginx/logs/.gitkeep'",
		) as $needle) {
			Assert::contains($needle, $script, 'missing rsync exclusion/include: ' . $needle);
		}

		foreach (array(
			"--exclude='./node_modules'",
			"--exclude='./.cache'",
			"--exclude='./backups'",
			"--exclude='./.env'",
			"--exclude='./storage/cache'",
			"--exclude='./storage/session'",
			"--exclude='./storage/logs'",
			"--exclude='./docker/nginx/logs/*'",
			"--exclude='./docker/nginx/cache'",
			"--exclude='./docker/nginx/cache/*'",
		) as $needle) {
			Assert::contains($needle, $script, 'missing tar exclusion: ' . $needle);
		}

		Assert::contains('Copying target .env', $script, '.env must be copied separately after rewriting');
		Assert::contains('chmod 600 -- "$1/.env"', $script, 'the target .env must stay 0600');
	},

	'transfer.sh: copies the dump and never starts or restores on the target' => static function (): void {
		$script = repo_file('scripts/transfer.sh');

		Assert::contains('make --no-print-directory backup', $script, 'the dump must reuse make backup');
		Assert::contains('Copying database dump', $script, 'the dump must be copied to the target');
		Assert::contains('not restored', $script, 'the summary must say the dump is not restored');
		Assert::contains('The target stack was NOT started', $script, 'the summary must say nothing was started');

		Assert::notContains('DOCKERCART_NONINTERACTIVE=1 make start', $script, 'the target must never be started by the transfer');
		Assert::notContains("\nmake restore\n", $script, 'the transfer must never run make restore on the target');
		Assert::notContains("\nmake stop\n", $script, 'the transfer must never stop the target stack');
		Assert::notContains('Starting target stack', $script, 'there must be no remote start/restore phase');
		Assert::notContains('DOCKERCART_LAST_START_MODE:-', $script, 'start flags must not be derived for a remote start');
		Assert::notContains('load_env .env', $script, '.env mode derivation is no longer needed');
	},

	'transfer.sh: server-specific .env overrides are rewritten on the target' => static function (): void {
		$script = repo_file('scripts/transfer.sh');

		Assert::contains('DOMAIN="${DOMAIN:-}"', $script, 'DOMAIN must be read from the environment');
		Assert::contains('HTTP_PORT="${HTTP_PORT:-}"', $script, 'HTTP_PORT must be read from the environment');
		Assert::contains('HTTPS_PORT="${HTTPS_PORT:-}"', $script, 'HTTPS_PORT must be read from the environment');
		Assert::contains('MODE="${MODE:-}"', $script, 'MODE must be read from the environment');
		Assert::contains('PROJECT="${PROJECT:-}"', $script, 'PROJECT must be read from the environment');
		Assert::contains('CERTRESOLVER="${CERTRESOLVER:-}"', $script, 'CERTRESOLVER must be read from the environment');
		Assert::contains('EMAIL="${EMAIL:-}"', $script, 'EMAIL must be read from the environment');
		Assert::contains('ENV_SET="${ENV_SET:-}"', $script, 'ENV_SET must be read from the environment');

		Assert::contains('set_env_value()', $script, 'keys must be rewritten with a helper');
		Assert::contains('drop_env_value()', $script, 'derived URL/SSL keys must be dropped when overridden');
		Assert::contains('cp -- .env "$env_file"', $script, 'overrides must apply to a temporary copy, never the source .env');
		Assert::contains('DOCKERCART_DOMAIN', $script, 'DOMAIN must update DOCKERCART_DOMAIN');
		Assert::contains('DOCKERCART_HTTP_PORT', $script, 'HTTP_PORT must update DOCKERCART_HTTP_PORT');
		Assert::contains('DOCKERCART_HTTPS_PORT', $script, 'HTTPS_PORT must update DOCKERCART_HTTPS_PORT');
		Assert::contains('SSL_DOMAIN', $script, 'DOMAIN must drop the stale SSL_DOMAIN override');
		Assert::contains('DOCKERCART_URL', $script, 'explicit derived URLs must be dropped');
		Assert::contains('DOCKERCART_HTTPS_URL', $script, 'explicit derived URLs must be dropped');
		Assert::contains('DOCKERCART_COMPOSE_FILES', $script, 'MODE must rewrite DOCKERCART_COMPOSE_FILES');
		Assert::contains('DOCKERCART_LAST_START_MODE', $script, 'MODE must rewrite DOCKERCART_LAST_START_MODE');
		Assert::contains('DOCKERCART_SSL_ENABLED', $script, 'MODE must drop the derived SSL flag');
		Assert::contains('COMPOSE_PROJECT_NAME', $script, 'PROJECT must rewrite COMPOSE_PROJECT_NAME');
		Assert::contains('DOCKERCART_NETWORK', $script, 'PROJECT must rewrite DOCKERCART_NETWORK');
		Assert::contains('DOCKERCART_ROUTER_NAME', $script, 'PROJECT must rewrite DOCKERCART_ROUTER_NAME');
		Assert::contains('TRAEFIK_CERTRESOLVER', $script, 'CERTRESOLVER must rewrite TRAEFIK_CERTRESOLVER');
		Assert::contains('ADMIN_EMAIL', $script, 'EMAIL must rewrite ADMIN_EMAIL');
		Assert::contains('SSL_EMAIL', $script, 'EMAIL must rewrite SSL_EMAIL');
		Assert::contains('env_extra_pairs', $script, 'ENV_SET must apply extra KEY=value pairs');
		Assert::contains('target rewritten', $script, 'the summary must report the .env overrides');
	},

	'transfer.sh: shellchecked in Makefile and CI' => static function (): void {
		$makefile = repo_file('Makefile');
		$workflow = repo_file('.github/workflows/Lint.yml');

		Assert::contains('scripts/transfer.sh', $makefile, 'lint-shell must shellcheck scripts/transfer.sh');
		Assert::contains('scripts/transfer.sh', $workflow, 'CI must shellcheck scripts/transfer.sh');
		Assert::contains('scripts/*.sh', $workflow, 'CI bash -n loop must keep globbing scripts/*.sh');
	},
];
