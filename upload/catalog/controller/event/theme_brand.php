<?php

/**
 * Publishes the theme brand colour on the storefront.
 *
 * Registered statically in `system/config/catalog.php` for
 * `view/common/header/after`, so every theme gets the tokens without forking its
 * header template: the block is injected right before `</head>`.
 *
 * The free bundled theme (`dockercart`) hard-codes its blue palette, so the
 * feature is documented as paid-theme only and `Dockercart\Catalog\BrandColor`
 * skips it — that rule lives in the library, never here.
 */

declare(strict_types=1);

use Dockercart\Catalog\BrandColor;

class ControllerEventThemeBrand extends Controller {
	/**
	 * @param string $route
	 * @param array  $args
	 * @param string $output
	 */
	public function after(&$route, &$args, &$output): void {
		if (!is_string($output) || strpos($output, '</head>') === false) {
			return;
		}

		$directory = BrandColor::resolveDirectory(
			(string)$this->config->get('config_theme'),
			(string)$this->config->get('theme_' . (string)$this->config->get('config_theme') . '_directory')
		);

		if (!BrandColor::isSupportedBy($directory)) {
			return;
		}

		$css = BrandColor::css((string)$this->config->get(BrandColor::SETTING_KEY));

		if ($css === '') {
			return;
		}

		$output = str_replace('</head>', $css . '</head>', $output);
	}
}
