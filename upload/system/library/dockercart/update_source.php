<?php
declare(strict_types=1);

namespace Dockercart;

/**
 * The single source DockerCart updates are downloaded from.
 *
 * The repository is fixed in code: the GUI updater executes code from it, so
 * neither the admin form nor the worker's CLI arguments may choose one. The
 * branch follows the host git checkout recorded by `make update` (the container
 * has no .git directory); `main` is used until that record exists.
 */
final class UpdateSource {
	public const REMOTE = 'https://github.com/kdbsoft/dockercart';
	public const FALLBACK_BRANCH = 'main';

	private const BRANCH_PATTERN = '/^[A-Za-z0-9._-]+(?:\/[A-Za-z0-9._-]+)*$/';

	/**
	 * @return array{remote: string, branch: string}
	 */
	public static function resolve(string $stateDir): array {
		$hostState = self::readJsonFile(rtrim($stateDir, '/') . '/host-git.json');
		$branch = $hostState['branch'] ?? '';
		$branch = is_string($branch) ? trim($branch) : '';

		if (!self::isValidBranch($branch)) {
			$branch = self::FALLBACK_BRANCH;
		}

		return [
			'remote' => self::REMOTE,
			'branch' => $branch
		];
	}

	private static function isValidBranch(string $branch): bool {
		if ($branch === '' || !preg_match(self::BRANCH_PATTERN, $branch)) {
			return false;
		}

		// git check-ref-format: no path traversal, dot-only or empty segments.
		return !preg_match('#(^|/)\.\.?($|/)|//#', $branch);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function readJsonFile(string $file): array {
		if (!is_file($file)) {
			return [];
		}

		$data = json_decode((string)@file_get_contents($file), true);

		return is_array($data) ? $data : [];
	}

	/**
	 * Compare remotes written by different paths (https, ssh, .git suffix).
	 */
	public static function normalizeRemote(string $remote): string {
		$value = trim($remote);
		$value = (string)preg_replace('#^[A-Za-z][A-Za-z0-9+.-]*://#', '', $value);
		$value = (string)preg_replace('#^[^@/]+@#', '', $value);

		// SCP-style git remotes: git@github.com:owner/repo.git
		if (preg_match('#^([^/:]+):(.+)$#', $value, $matches)) {
			$value = $matches[1] . '/' . $matches[2];
		}

		$value = rtrim($value, '/');
		$normalized = preg_replace('/\.git$/i', '', $value);

		return is_string($normalized) ? $normalized : $value;
	}
}
