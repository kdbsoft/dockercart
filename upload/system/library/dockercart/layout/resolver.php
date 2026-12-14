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
	 * the route pattern, then the store default — exactly the legacy order.
	 */
	public function layoutId(string $route): int {
		$layout_id = 0;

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

		if (!$layout_id) {
			$this->load->model('design/layout');

			$layout_id = (int)$this->model_design_layout->getLayout($route);
		}

		if (!$layout_id) {
			$layout_id = (int)$this->config->get('config_layout_id');
		}

		return $layout_id;
	}

	/**
	 * Directory the storefront renders from (`boston`), '' when none is resolved.
	 *
	 * `template_directory` (`boston/template/`) is what `Loader::view()` actually
	 * prepends, so the directory — not the `config_theme` code — is the theme's
	 * identity for layouts, template fallback and `scheme.json`. Split apps that
	 * never run `startup/theme` (customer API) keep '' and therefore see the
	 * shared layouts, exactly as before.
	 *
	 * @param \Config $config
	 */
	public static function themeDirectory($config): string {
		$template_directory = (string)$config->get('template_directory');

		if ($template_directory !== '') {
			$directory = preg_replace('#/template/?$#', '', $template_directory);

			return $directory === null ? '' : trim((string)$directory, '/');
		}

		$code = (string)$config->get('config_theme');

		if ($code === '') {
			return '';
		}

		return trim((string)$config->get('theme_' . $code . '_directory'), '/');
	}
}
