<?php
declare(strict_types=1);

class ControllerStartupTheme extends Controller {
	public function index(): void {
		if (!$this->config->get('config_theme')) {
			return;
		}

		$code = (string)$this->config->get('config_theme');
		$directory = (string)$this->config->get('theme_' . $code . '_directory');

		if ($directory === '') {
			return;
		}

		$this->config->set('template_directory', $directory . '/template/');

		// Thin themes render every page they do not ship from a base layer
		// (Template\Twig → Dockercart\Template\ThemeLoader). The theme's install()
		// writes the setting from its scheme.json; the file is the fallback for a
		// theme that was copied without running it.
		$base = trim((string)$this->config->get('theme_' . $code . '_base'), '/');

		if ($base === '') {
			$base = $this->schemeBase($directory);
		}

		if ($base !== '' && $base !== $directory) {
			$this->config->set('template_base_directory', $base);
		}
	}

	/**
	 * `base` declared by the theme's scheme file ('' when it has none).
	 */
	private function schemeBase(string $directory): string {
		// DIR_APPLICATION is catalog/ here: this controller is registered by
		// system/config/catalog.php and runs with the catalog app's constants,
		// where DIR_CATALOG (an admin-only constant) does not exist.
		$file = DIR_APPLICATION . 'view/theme/' . $directory . '/' . \Dockercart\Theme\Scheme::FILE;

		if (!is_file($file)) {
			return '';
		}

		$result = \Dockercart\Theme\Scheme::read($file);

		return $result['ok'] ? (string)$result['document']['base'] : '';
	}
}
