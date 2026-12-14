<?php
/**
 * DockerCart thin themes — template loader with a base layer.
 *
 * A theme that ships only what it changes (design tokens + a handful of
 * overrides + a page scheme) still has to render every page. `Template\Twig`
 * resolves exactly one directory (`boston/template/...`), so a missing file was
 * a blank 500 — which is why every theme used to be a 171-file fork.
 *
 * This loader gives a theme a **base layer**: the same template name is looked up
 * in the active theme first and in the base theme (`dockercart` by default)
 * second. It applies to the page template *and* to `{% include %}`/`{% extends %}`
 * targets, in both directions:
 *
 *   - `boston/template/product/category.twig` that Boston does not ship falls
 *     back to `dockercart/template/product/category.twig`;
 *   - a base template that includes `dockercart/template/common/partials/x.twig`
 *     picks up `boston/template/common/partials/x.twig` when the theme overrides
 *     it (the include convention in this repository is a full theme path).
 *
 * The OCMOD modification tree is consulted before the real file on every step,
 * exactly like `Template\Twig` does for the main template.
 *
 * @package    DockerCart
 * @subpackage Template
 */

declare(strict_types=1);

namespace Dockercart\Template;

use Twig\Error\LoaderError;
use Twig\Loader\LoaderInterface;
use Twig\Source;

final class ThemeLoader implements LoaderInterface {
	private string $root;

	private string $active;

	private string $base;

	private string $modification;

	/** @var array<string, string|null> resolved name => file (null = not found) */
	private array $resolved = [];

	/**
	 * @param string $root         `DIR_TEMPLATE` (`catalog/view/theme/`)
	 * @param string $active       active theme directory (`boston`)
	 * @param string $base         base theme directory (`dockercart`)
	 * @param string $modification `DIR_MODIFICATION . 'catalog/view/theme/'` or ''
	 */
	public function __construct(string $root, string $active, string $base, string $modification = '') {
		$this->root = rtrim($root, '/\\') . '/';
		$this->active = trim($active, '/');
		$this->base = trim($base, '/');
		$this->modification = $modification === '' ? '' : rtrim($modification, '/\\') . '/';
	}

	public function getSourceContext(string $name): Source {
		$file = $this->resolve($name);

		if ($file === null) {
			throw new LoaderError(sprintf('Unable to find template "%s" (looked into "%s" and "%s").', $name, $this->active, $this->base));
		}

		$code = file_get_contents($file);

		if ($code === false) {
			throw new LoaderError(sprintf('Unable to read template "%s" at "%s".', $name, $file));
		}

		return new Source($code, $name, $file);
	}

	/**
	 * The real file the name resolves to, so Twig's compiled cache follows the
	 * theme/base decision (an override added later must invalidate it).
	 */
	public function getCacheKey(string $name): string {
		$file = $this->resolve($name);

		return $file === null ? $name : $file . ':' . (string)@filemtime($file);
	}

	public function isFresh(string $name, int $time): bool {
		$file = $this->resolve($name);

		if ($file === null) {
			return false;
		}

		$mtime = @filemtime($file);

		return $mtime !== false && $mtime <= $time;
	}

	public function exists(string $name): bool {
		return $this->resolve($name) !== null;
	}

	/**
	 * Resolves both theme prefixes against [active, base]; other names are taken
	 * as theme-relative (the fallback `FilesystemLoader(DIR_TEMPLATE)` sees the
	 * active directory first anyway).
	 */
	private function resolve(string $name): ?string {
		if (array_key_exists($name, $this->resolved)) {
			return $this->resolved[$name];
		}

		$name = ltrim(str_replace('\\', '/', $name), '/');

		if ($name === '' || str_contains($name, '..')) {
			return $this->resolved[$name] = null;
		}

		$suffix = $name;

		foreach (array($this->active, $this->base) as $directory) {
			if ($directory !== '' && str_starts_with($name, $directory . '/')) {
				$suffix = substr($name, strlen($directory) + 1);
				break;
			}
		}

		foreach (array($this->active, $this->base) as $directory) {
			if ($directory === '') {
				continue;
			}

			$candidate = $directory . '/' . $suffix;

			if ($this->modification !== '' && is_file($this->modification . $candidate)) {
				return $this->resolved[$name] = $this->modification . $candidate;
			}

			if (is_file($this->root . $candidate)) {
				return $this->resolved[$name] = $this->root . $candidate;
			}
		}

		return $this->resolved[$name] = null;
	}
}
