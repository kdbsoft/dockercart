<?php
/**
 * DockerCart storefront layout resolver.
 *
 * Which layout a storefront route renders used to be duplicated in the four
 * zone controllers (`common/column_left`, `column_right`, `content_top`,
 * `content_bottom`): an explicit layout assigned to a category/product/
 * information page, then the `oc_layout_route` pattern, then the store's
 * default layout (`config_layout_id`).
 *
 * Theme-scoped layouts (a paid theme ships its own page composition, see
 * docs/guide.md) changed the middle step, and it must stay identical in all
 * four places — so it lives here once. This class resolves an id only; the
 * controllers keep rendering their own position.
 *
 * @package    DockerCart
 * @subpackage Library
 */

declare(strict_types=1);

namespace Dockercart\Layout;

/**
 * @property \Config $config
 * @property \Loader $load
 * @property \Request $request
 * @property \Proxy<\ModelCatalogCategory> $model_catalog_category
 * @property \Proxy<\ModelCatalogInformation> $model_catalog_information
 * @property \Proxy<\ModelCatalogProduct> $model_catalog_product
 * @property \Proxy<\ModelDesignLayout> $model_design_layout
 */
final class Resolver {
	/** Theme directory every layout owner defaults to (`catalog/view/theme/dockercart/`). */
	public const DEFAULT_THEME = 'dockercart';

	/** @var \Registry */
	private $registry;

	public function __construct($registry) {
		$this->registry = $registry;
	}

	public function __get($key) {
		return $this->registry->get($key);
	}

	/**
	 * Requested storefront route (`common/home` when the request carries none).
	 *
	 * The fallback mirrors the legacy zone controllers byte for byte: a *missing*
	 * `route` means the homepage, an empty one stays empty (it matches the `''`
	 * pattern of the store's Default layout).
	 */
	public function route(): string {
		if (isset($this->request->get['route'])) {
			return (string)$this->request->get['route'];
		}

		return 'common/home';
	}

	/**
	 * Layout id a route renders for this store and the active theme.
	 *
	 * The explicit per-entity assignment (`oc_product_to_layout`, ...) wins, then
	 * the route pattern, then the store default — exactly the legacy order. An
	 * assignment or default that belongs to a different theme is ignored so a
	 * theme switch never keeps rendering the previous theme's composition; the
	 * row stays in the database and becomes active again if that theme returns.
	 */
	public function layoutId(string $route): int {
		$layout_id = 0;
		$theme = self::themeDirectory($this->config);

		if ($route === 'product/category' && isset($this->request->get['path'])) {
			$this->load->model('catalog/category');

			$path = explode('_', (string)$this->request->get['path']);

			$layout_id = (int)$this->model_catalog_category->getCategoryLayoutId(end($path));
		}

		if ($route === 'product/product' && isset($this->request->get['product_id'])) {
			$this->load->model('catalog/product');

			$layout_id = (int)$this->model_catalog_product->getProductLayoutId($this->request->get['product_id']);
		}

		if ($route === 'information/information' && isset($this->request->get['information_id'])) {
			$this->load->model('catalog/information');

			$layout_id = (int)$this->model_catalog_information->getInformationLayoutId($this->request->get['information_id']);
		}

		if ($layout_id > 0 && !$this->layoutAllowed($layout_id, $theme)) {
			$layout_id = 0;
		}

		if (!$layout_id) {
			$this->load->model('design/layout');

			$layout_id = (int)$this->model_design_layout->getLayout($route);
		}

		if (!$layout_id) {
			$layout_id = (int)$this->config->get('config_layout_id');

			if ($layout_id > 0 && !$this->layoutAllowed($layout_id, $theme)) {
				$layout_id = 0;
			}
		}

		return $layout_id;
	}

	/**
	 * Whether a layout belongs to the store's active theme.
	 */
	private function layoutAllowed(int $layout_id, string $theme): bool {
		$this->load->model('design/layout');

		$layout_theme = (string)$this->model_design_layout->getLayoutTheme($layout_id);

		return $layout_theme === $theme;
	}

	/**
	 * Directory the storefront renders from (`boston`), never ''.
	 *
	 * `template_directory` (`boston/template/`) is what `Loader::view()` actually
	 * prepends, so the directory — not the `config_theme` code — is the theme's
	 * identity for layouts, template fallback and `scheme.json`. A store whose
	 * theme cannot be resolved — a split app that never runs `startup/theme`
	 * (the customer API) or a broken theme config — reads the platform default
	 * theme, which owns what the shared layouts used to cover.
	 *
	 * @param \Config $config
	 */
	public static function themeDirectory($config): string {
		$directory = '';

		$template_directory = (string)$config->get('template_directory');

		if ($template_directory !== '') {
			$stripped = preg_replace('#/template/?$#', '', $template_directory);

			$directory = $stripped === null ? '' : trim((string)$stripped, '/');
		}

		if ($directory === '') {
			$code = (string)$config->get('config_theme');

			if ($code !== '') {
				$directory = trim((string)$config->get('theme_' . $code . '_directory'), '/');
			}
		}

		return $directory !== '' ? $directory : self::DEFAULT_THEME;
	}
}
