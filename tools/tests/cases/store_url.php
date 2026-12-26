<?php
/**
 * Store URL derivation guards (docker/store-url.sh and its consumers).
 *
 * A store was deployed with a real domain but `.env` still carried the
 * `.env.example` placeholder (`DOCKERCART_URL=http://dockercart.local`,
 * `DOCKERCART_SSL_ENABLED=false`). The certificate was valid, yet the storefront
 * emitted 62 `http://dockercart.local` images on an HTTPS page (mixed content →
 * "Not secure"), CSS from `https://dockercart.local` and links to a host no
 * visitor can resolve: the app URL, `config.php` and the Traefik labels
 * disagreed about the store.
 *
 * Three things had to be true for that to happen, and each is guarded here:
 *
 *   1. `.env.example` shipped concrete URL/SSL values, so the wizard's domain
 *      never reached the URL ("explicit wins" kept the placeholder);
 *   2. `DOCKERCART_SSL_ENABLED` was never derived from the start mode, so a
 *      `--traefik --le` deployment kept generating http URLs;
 *   3. the main store URL was duplicated into `oc_setting.config_url/config_ssl`
 *      and synced from `ensure_store_url()`, so it could disagree with config.php.
 *      It now comes only from the generated config.php constants.
 *
 * The resolver itself is exercised through bash when the interpreter is
 * available (the suite is otherwise pure PHP); a sandbox without bash skips that
 * case instead of failing.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * Run `docker/store-url.sh` with the given environment and return the resolved
 * values as an associative array.
 *
 * `env -i` on purpose: the process environment is not empty (the Makefile
 * exports .env, which carries DOCKERCART_HTTP_PORT etc.), so a test that
 * inherited it would silently test the developer's own configuration.
 *
 * @param array<string, string> $env KEY=value pairs, everything else unset
 * @return array<string, string>
 */
function store_url_run(array $env): array {
	$assignments = '';
	foreach ($env as $key => $value) {
		$assignments .= $key . '=' . escapeshellarg($value) . ' ';
	}

	$path = getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin';

	$script = 'env -i PATH=' . escapeshellarg($path) . ' ' . $assignments
		. ' bash -c \'. ./docker/store-url.sh; resolve_store_urls; printf "%s\\n%s\\n%s\\n%s" '
		. '"$STORE_HTTP_URL" "$STORE_HTTPS_URL" "$STORE_SSL_ENABLED" "$STORE_URLS_DERIVED"\'';

	$output = [];
	$status = 0;
	exec('cd ' . escapeshellarg(REPO_ROOT) . ' && ' . $script . ' 2>&1', $output, $status);

	if ($status !== 0) {
		throw new TestFailure('docker/store-url.sh failed: ' . implode("\n", $output));
	}

	$lines = array_pad($output, 4, '');

	return [
		'http' => $lines[0],
		'https' => $lines[1],
		'ssl' => $lines[2],
		'derived' => $lines[3],
	];
}

/**
 * Run `apply_store_url()` extracted from docker/entrypoint.sh on a config
 * fixture and return the resulting file contents.
 *
 * @param array<string, string> $env KEY=value pairs, everything else unset
 * @return string
 */
function store_url_apply_config(array $env): string {
	$entrypoint = repo_file('docker/entrypoint.sh');

	if (preg_match('/^apply_store_url\(\) \{.*?^\}$/ms', $entrypoint, $matches) !== 1) {
		throw new TestFailure('apply_store_url() not found in docker/entrypoint.sh');
	}

	$dir = sys_get_temp_dir() . '/dc-store-url-' . bin2hex(random_bytes(6));

	if (!mkdir($dir, 0777, true) && !is_dir($dir)) {
		throw new TestFailure('cannot create a temp dir');
	}

	register_shutdown_function(static function () use ($dir): void {
		exec('rm -rf ' . escapeshellarg($dir));
	});

	$source = $dir . '/apply_store_url.sh';
	file_put_contents($source, $matches[0] . "\n");

	$config = $dir . '/config.php';
	file_put_contents(
		$config,
		"define('HTTP_SERVER', '__DC_STORE_URL__');\n"
		. "define('HTTPS_SERVER', '__DC_STORE_SSL_URL__');\n"
		. "define('HTTP_SERVER', '__DC_STORE_URL__admin/');\n"
		. "define('HTTP_CATALOG', '__DC_STORE_URL__');\n"
		. "define('HTTPS_SERVER', '__DC_STORE_SSL_URL__admin/');\n"
		. "define('HTTPS_CATALOG', '__DC_STORE_SSL_URL__');\n"
	);

	$assignments = '';
	foreach ($env as $key => $value) {
		$assignments .= $key . '=' . escapeshellarg($value) . ' ';
	}

	$path = getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin';

	$script = 'env -i PATH=' . escapeshellarg($path) . ' ' . $assignments
		. ' bash -c \'set -e; . ./docker/store-url.sh; . "$1"; apply_store_url "$2"\' -- '
		. escapeshellarg($source) . ' ' . escapeshellarg($config);

	$output = [];
	$status = 0;
	exec('cd ' . escapeshellarg(REPO_ROOT) . ' && ' . $script . ' 2>&1', $output, $status);

	if ($status !== 0) {
		throw new TestFailure('apply_store_url() failed: ' . implode("\n", $output));
	}

	return (string)file_get_contents($config);
}

/**
 * Is bash usable for the behavioural checks?
 */
function store_url_bash_available(): bool {
	if (!function_exists('exec')) {
		return false;
	}

	$disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));

	if (in_array('exec', $disabled, true) || is_file(REPO_ROOT . '/docker/store-url.sh') === false) {
		return false;
	}

	exec('command -v bash', $output, $status);

	return $status === 0;
}

return [
	'.env.example: the URL and SSL flag are not pre-filled' => static function (): void {
		$template = repo_file('.env.example');

		foreach (['DOCKERCART_URL', 'DOCKERCART_HTTPS_URL', 'DOCKERCART_SSL_ENABLED'] as $key) {
			// A concrete value here is what pinned every fresh install to
			// http://dockercart.local regardless of the domain the wizard asked for.
			Assert::false(
				(bool)preg_match('/^' . $key . '=/m', $template),
				$key . ' must stay commented out in .env.example — it is derived (see docker/store-url.sh)'
			);
		}

		Assert::contains('DOCKERCART_DOMAIN=dockercart.local', $template, '.env.example must still ship the domain default');
	},

	'compose: URLs are derived in the app, domain and ports are passed in' => static function (): void {
		foreach (['docker-compose.yml', 'docker-compose.traefik.yml'] as $file) {
			$compose = repo_file($file);

			Assert::contains('DOCKERCART_URL=${DOCKERCART_URL:-}', $compose, $file . ' must not default the URL to a placeholder host');
			Assert::contains('DOCKERCART_HTTPS_URL=${DOCKERCART_HTTPS_URL:-}', $compose, $file . ' must not default the https URL to a placeholder host');
			Assert::contains('DOCKERCART_DOMAIN=${DOCKERCART_DOMAIN:-', $compose, $file . ' must pass the domain');
			Assert::contains('DOCKERCART_HTTP_PORT=${DOCKERCART_HTTP_PORT:-', $compose, $file . ' must pass the public http port');
			Assert::contains('DOCKERCART_HTTPS_PORT=${DOCKERCART_HTTPS_PORT:-', $compose, $file . ' must pass the public https port');

			// Every role that regenerates config.php inside the shared ./upload
			// bind mount needs the same inputs, or it writes its own host into it.
			$scheduler_starts = substr_count($compose, 'DOCKERCART_ROLE=scheduler');
			Assert::true($scheduler_starts >= 1, $file . ' lost the scheduler role');

			$backup_starts = substr_count($compose, 'DOCKERCART_ROLE=backup');
			if ($backup_starts > 0) {
				Assert::true(
					substr_count($compose, 'DOCKERCART_DOMAIN=${DOCKERCART_DOMAIN:-') >= 3,
					$file . ': apache, scheduler and backup-worker must all receive DOCKERCART_DOMAIN'
				);
			}
		}
	},

	'compose: TLS overrides force the app into https URL generation' => static function (): void {
		$checked = 0;

		foreach (glob(REPO_ROOT . '/docker-compose*.yml') ?: [] as $path) {
			$name = basename($path);
			$contents = (string)file_get_contents($path);

			$is_tls = strpos($contents, 'tls=true') !== false
				|| strpos($contents, 'dockercart.selfsigned.conf') !== false
				|| strpos($contents, 'dockercart.ssl.conf') !== false
				|| strpos($name, 'traefik.le') !== false
				|| strpos($name, 'traefik.ssl') !== false;

			if (!$is_tls) {
				continue;
			}

			$checked++;

			// Literal on purpose: the mode is authoritative, so a stale
			// DOCKERCART_SSL_ENABLED=false in an existing .env cannot turn
			// https URL generation off again.
			Assert::contains('DOCKERCART_SSL_ENABLED=true', $contents, $name . ' must set DOCKERCART_SSL_ENABLED=true for the app');
			Assert::notContains('DOCKERCART_SSL_ENABLED=${DOCKERCART_SSL_ENABLED', $contents, $name . ' must not let .env override the TLS mode');
		}

		Assert::true($checked >= 4, 'expected the four TLS compose overrides (ssl, le, traefik.ssl, traefik.le)');
	},

	'entrypoint: resolves the URL once, injects it, and does not store it in oc_setting' => static function (): void {
		$entrypoint = repo_file('docker/entrypoint.sh');

		Assert::contains('. /usr/local/bin/store-url.sh', $entrypoint, 'the entrypoint must source the shared resolver');
		Assert::contains('COPY docker/store-url.sh /usr/local/bin/store-url.sh', repo_file('Dockerfile'), 'the resolver must ship in the image');
		Assert::contains('apply_store_url "$root_config" "$admin_config"', $entrypoint, 'generated configs must receive the resolved URL');

		// Guard the regression directly: reading the URL from the environment in
		// the generated config is what let config.php disagree with the entrypoint.
		Assert::notContains("env('DOCKERCART_URL'", $entrypoint, 'config.php must carry the resolved URL, not re-read a possibly stale env var');
		Assert::notContains("env('DOCKERCART_SSL_ENABLED'", $entrypoint, 'the SSL flag must come from the resolver');

		// Main-store URLs are no longer persisted in oc_setting; the seed cleanup
		// may still delete legacy rows, but nothing may insert them back.
		Assert::notContains('ensure_store_url', $entrypoint, 'the entrypoint must not sync URL rows into oc_setting');
		Assert::notContains("(0, 'config', 'config_url'", $entrypoint, 'config_url must not be seeded into oc_setting');
		Assert::notContains("(0, 'config', 'config_ssl'", $entrypoint, 'config_ssl must not be seeded into oc_setting');
	},

	'entrypoint: HTTP_* constants mirror the effective URL (https with TLS, http without)' => static function (): void {
		if (!store_url_bash_available()) {
			throw new SkippedTest('bash is not available in this environment');
		}

		$http = store_url_apply_config([
			'DOCKERCART_DOMAIN' => 'shop.example.com',
			'DOCKERCART_HTTP_PORT' => '8080',
			'DOCKERCART_HTTPS_PORT' => '8443',
			'DOCKERCART_SSL_ENABLED' => 'false',
		]);

		foreach ([
			"define('HTTP_SERVER', 'http://shop.example.com:8080/');",
			"define('HTTPS_SERVER', 'http://shop.example.com:8080/');",
			"define('HTTP_SERVER', 'http://shop.example.com:8080/admin/');",
			"define('HTTP_CATALOG', 'http://shop.example.com:8080/');",
			"define('HTTPS_SERVER', 'http://shop.example.com:8080/admin/');",
			"define('HTTPS_CATALOG', 'http://shop.example.com:8080/');",
		] as $expected) {
			Assert::contains($expected, $http, 'without TLS every generated config URL must stay http');
		}

		$https = store_url_apply_config([
			'DOCKERCART_DOMAIN' => 'shop.example.com',
			'DOCKERCART_HTTP_PORT' => '8080',
			'DOCKERCART_HTTPS_PORT' => '8443',
			'DOCKERCART_SSL_ENABLED' => 'true',
		]);

		foreach ([
			"define('HTTP_SERVER', 'https://shop.example.com:8443/');",
			"define('HTTPS_SERVER', 'https://shop.example.com:8443/');",
			"define('HTTP_SERVER', 'https://shop.example.com:8443/admin/');",
			"define('HTTP_CATALOG', 'https://shop.example.com:8443/');",
			"define('HTTPS_SERVER', 'https://shop.example.com:8443/admin/');",
			"define('HTTPS_CATALOG', 'https://shop.example.com:8443/');",
		] as $expected) {
			Assert::contains($expected, $https, 'with TLS HTTP_* must mirror the https URL');
		}

		Assert::notContains('__DC_STORE', $https, 'no marker may survive injection');
	},

	'start.sh and health-check.sh use the same resolver' => static function (): void {
		$start = repo_file('start.sh');

		Assert::contains('. ./docker/store-url.sh', $start, 'start.sh must source the shared resolver');
		Assert::contains('resolve_store_urls', $start, 'start.sh must resolve the URL instead of re-implementing it');
		Assert::contains('export DOCKERCART_SSL_ENABLED=true', $start, 'a TLS start mode must export the SSL flag');

		// The old inline derivation is what silently lost the port suffix and the
		// placeholder rule; it must not come back.
		Assert::notContains('DOCKERCART_URL_PORT_SUFFIX', $start, 'start.sh must not carry its own URL derivation');

		$health = repo_file('health-check.sh');
		Assert::contains('. ./docker/store-url.sh', $health, 'health-check.sh must probe the URL the store is configured with');
		Assert::contains('$(store_effective_url)', $health, 'health-check.sh must use the resolved URL');
	},

	'resolver: a leftover placeholder never wins over a real domain' => static function (): void {
		if (!store_url_bash_available()) {
			throw new SkippedTest('bash is not available in this environment');
		}

		// Exactly the broken deployment: real domain, placeholder URL + SSL off.
		$broken = store_url_run([
			'DOCKERCART_DOMAIN' => 'store.dockercart.net',
			'DOCKERCART_URL' => 'http://dockercart.local',
			'DOCKERCART_HTTPS_URL' => 'https://dockercart.local',
			'DOCKERCART_SSL_ENABLED' => 'false',
		]);

		Assert::same('http://store.dockercart.net/', $broken['http'], 'the placeholder http URL must be dropped');
		Assert::same('https://store.dockercart.net/', $broken['https'], 'the placeholder https URL must be dropped');
		Assert::same('1', $broken['derived'], 'the result must be reported as derived');

		// Local development: domain and placeholder agree, so the URL stays as is.
		$local = store_url_run([
			'DOCKERCART_DOMAIN' => 'dockercart.local',
			'DOCKERCART_URL' => 'http://dockercart.local:8080',
			'DOCKERCART_HTTPS_URL' => 'https://dockercart.local',
			'DOCKERCART_HTTP_PORT' => '8080',
		]);

		Assert::same('http://dockercart.local:8080/', $local['http'], 'an explicit local URL must be kept');
		Assert::same('0', $local['derived'], 'explicit URLs must not be reported as derived');

		// Derivation from the domain + public ports.
		$derived = store_url_run([
			'DOCKERCART_DOMAIN' => 'shop.example.com',
			'DOCKERCART_HTTP_PORT' => '8080',
			'DOCKERCART_HTTPS_PORT' => '8443',
			'DOCKERCART_SSL_ENABLED' => 'TRUE',
		]);

		Assert::same('http://shop.example.com:8080/', $derived['http'], 'http URL must carry the public port');
		Assert::same('https://shop.example.com:8443/', $derived['https'], 'https URL must carry the public port');
		Assert::same('true', $derived['ssl'], 'the SSL flag must be normalised');

		// Defaults omit the standard ports.
		$defaults = store_url_run(['DOCKERCART_DOMAIN' => 'shop.example.com']);

		Assert::same('http://shop.example.com/', $defaults['http'], 'port 80 must be omitted from the URL');
		Assert::same('https://shop.example.com/', $defaults['https'], 'port 443 must be omitted from the URL');
		Assert::same('false', $defaults['ssl'], 'the SSL flag must default to false');
	},

	'defaults: config_url/config_ssl come from config.php constants, not oc_setting' => static function (): void {
		$default = repo_file('upload/system/config/default.php');

		Assert::contains("\$_['config_url']", $default, 'default config must seed config_url');
		Assert::contains("\$_['config_ssl']", $default, 'default config must seed config_ssl');
		Assert::contains('HTTP_CATALOG', $default, 'admin/API main-store URL must prefer HTTP_CATALOG');
		Assert::contains('HTTP_SERVER', $default, 'catalog main-store URL must fall back to HTTP_SERVER');
		Assert::contains('HTTPS_CATALOG', $default, 'admin/API main-store SSL URL must prefer HTTPS_CATALOG');
		Assert::contains('HTTPS_SERVER', $default, 'catalog main-store SSL URL must fall back to HTTPS_SERVER');

		$catalog = repo_file('upload/catalog/controller/startup/startup.php');
		Assert::contains("(int)\$result['store_id'] === 0", $catalog, 'catalog startup must ignore legacy URL rows for store 0');
		Assert::contains("\$result['key'] === 'config_url'", $catalog);
		Assert::contains("\$result['key'] === 'config_ssl'", $catalog);

		$admin = repo_file('upload/admin/controller/startup/startup.php');
		Assert::contains("\$setting['key'] === 'config_url'", $admin, 'admin startup must ignore legacy URL rows for store 0');
		Assert::contains("\$setting['key'] === 'config_ssl'", $admin);
	},

	'storage: store-0 URL rows are blocked in the model and removed by a migration' => static function (): void {
		$model = repo_file('upload/admin/model/setting/setting.php');

		Assert::contains('isMainStoreUrlKey($key, $store_id)', $model, 'all setting writers must guard the main-store URL keys');
		Assert::contains("array('config_url', 'config_ssl')", $model, 'only the two URL keys are computed for store 0');

		require_once UPLOAD_DIR . '/admin/model/setting/setting.php';

		$db = new FakeDb();
		$registry = new \Registry();
		$registry->set('db', $db);
		$settings = new ModelSettingSetting($registry);

		$settings->updateSetting('config', ['config_url' => 'http://stale/', 'config_ssl' => 'https://stale/', 'config_name' => 'Shop'], 0);
		$main_sql = implode("\n", $db->queries);

		Assert::notContains("'config_url'", $main_sql, 'store 0 must not persist config_url');
		Assert::notContains("'config_ssl'", $main_sql, 'store 0 must not persist config_ssl');
		Assert::contains("'config_name'", $main_sql, 'other main-store settings still save');

		$before = count($db->queries);
		$settings->editSettingValue('config', 'config_url', 'http://stale/', 0);
		$settings->editSettingValue('config', 'config_ssl', 'https://stale/', 0);
		Assert::count($before, $db->queries, 'editSettingValue must ignore the main-store URL keys');

		$db_extra = new FakeDb();
		$registry_extra = new \Registry();
		$registry_extra->set('db', $db_extra);
		$settings_extra = new ModelSettingSetting($registry_extra);
		$settings_extra->updateSetting('config', ['config_url' => 'http://extra/', 'config_ssl' => 'https://extra/'], 5);
		$extra_sql = implode("\n", $db_extra->queries);

		Assert::contains("'config_url'", $extra_sql, 'additional stores keep their config_url rows');
		Assert::contains("'config_ssl'", $extra_sql, 'additional stores keep their config_ssl rows');

		$migration = repo_file('docker/mysql/migrations/20261226_remove_store_url_settings.sql');

		Assert::contains('DELETE FROM `oc_setting`', $migration, 'the migration must remove legacy URL rows');
		Assert::contains('`store_id` = 0', $migration, 'only the main store is cleaned');
		Assert::contains("('config_url', 'config_ssl')", $migration, 'both URL keys are removed');
	},
];
