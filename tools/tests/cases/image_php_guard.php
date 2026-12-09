<?php
/**
 * No executable files may live (or be served) under `upload/image`.
 *
 * `upload/image` is the writable media directory: it is a bind mount shared
 * with the optional FTP server, and `upload/image/cache` is written by the
 * image resizer. A leftover `shelltest.php` (an FTP smoke test) sat there until
 * it was found by the security audit — harmless only because both front ends
 * already refuse to execute PHP below `/image/`. The audit finding is the
 * combination: a writable directory + a leftover executable file + any future
 * config regression.
 *
 * This guards both halves: no PHP anywhere under `upload/image`, and the
 * deny rules that make an accidentally uploaded file inert stay in place.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * Recursively lists files under a directory.
 *
 * @return array<int, string> paths relative to $root
 */
function image_guard_files(string $root, string $prefix = ''): array {
	$files = array();
	$path = $prefix === '' ? $root : $root . '/' . $prefix;

	foreach (scandir($path) ?: array() as $entry) {
		if ($entry === '.' || $entry === '..') {
			continue;
		}

		$relative = $prefix === '' ? $entry : $prefix . '/' . $entry;

		if (is_dir($path . '/' . $entry)) {
			$files = array_merge($files, image_guard_files($root, $relative));
		} else {
			$files[] = $relative;
		}
	}

	return $files;
}

return [
	'image directory: no executable files' => static function (): void {
		$root = UPLOAD_DIR . '/image';

		Assert::true(is_dir($root), 'upload/image must exist');

		$offenders = array();

		foreach (image_guard_files($root) as $file) {
			if (preg_match('/\.(php|phtml|phar|pht|php[3-8])$/i', $file)) {
				$offenders[] = $file;
			}
		}

		Assert::same(array(), $offenders, 'upload/image must not contain executable files (media only)');
	},

	'image directory: both front ends refuse to execute PHP below /image' => static function (): void {
		$nginx = repo_file('docker/nginx/conf.d/dockercart.conf');

		Assert::true(
			preg_match('#location\s+~\s+\^/image/\.\*\\\\\.\(php\|phtml\|phar#', $nginx) === 1,
			'nginx must deny /image/**/*.php|phtml|phar'
		);

		$apache = repo_file('docker/apache.conf');

		Assert::true(strpos($apache, '<Directory /var/www/html/image>') !== false, 'apache must special-case /image');
		Assert::true(
			strpos($apache, 'php_admin_flag engine off') !== false,
			'apache must disable the PHP engine for /image'
		);

		// The nginx deny block must come before the generic PHP location: a
		// location that matches later would hand the file to Apache.
		$deny = strpos($nginx, 'location ~ ^/image/');
		$generic = strpos($nginx, 'location ~ \\.php');

		Assert::true($deny !== false && $generic !== false && $deny < $generic, 'the /image deny must precede the generic PHP location');
	},
];
