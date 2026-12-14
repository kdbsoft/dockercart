<?php
/**
 * DockerCart theme page scheme — validation report.
 *
 * Errors block an apply/build; warnings only tell the operator that a store (or
 * a package) will render less than the theme's demo. Kept as an object so the
 * validator helpers can append to it without long by-reference parameter lists.
 *
 * @package    DockerCart
 * @subpackage Theme
 */

declare(strict_types=1);

namespace Dockercart\Theme;

final class Report {
	/** @var array<int, string> */
	public array $errors = [];

	/** @var array<int, string> */
	public array $warnings = [];

	public function error(string $message): void {
		$this->errors[] = $message;
	}

	public function warning(string $message): void {
		$this->warnings[] = $message;
	}

	public function ok(): bool {
		return $this->errors === array();
	}
}
