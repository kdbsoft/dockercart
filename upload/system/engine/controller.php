<?php
/**
 * @package		OpenCart
 * @author		Daniel Kerr
 * @copyright	Copyright (c) 2005 - 2017, OpenCart, Ltd. (https://www.opencart.com/)
 * @license		https://opensource.org/licenses/GPL-3.0
 * @link		https://www.opencart.com
*/

/**
* Controller class
 *
 * @mixin Registry
*/
abstract class Controller {
	protected $registry;

	public function __construct($registry) {
		$this->registry = $registry;
	}

	public function __get($key) {
		return $this->registry->get($key);
	}

	public function __set($key, $value) {
		$this->registry->set($key, $value);
	}

	/**
	 * Whether the current admin user has the given access permission.
	 *
	 * Safe to call from any context: when no user object is registered
	 * (catalog side) it simply returns false.
	 *
	 * @param string $route route to check, e.g. "extension/dashboard/sale"
	 */
	protected function userHasAccess(string $route): bool {
		$user = $this->registry->get('user');

		return is_object($user) && $user->hasPermission('access', $route);
	}

	/**
	 * Whether the current admin user may modify at least one of the given routes.
	 *
	 * Used for capability checks, where a pseudo route (e.g. "sale/order/status")
	 * grants a single action of a controller that is otherwise modify-gated:
	 *
	 *   $this->userCanModify('sale/order', 'sale/order/status')
	 *
	 * A group holding the parent route keeps working unchanged, while a role such
	 * as Courier can be granted the capability alone.
	 *
	 * @param string ...$routes routes to accept, any of them is enough
	 */
	protected function userCanModify(string ...$routes): bool {
		$user = $this->registry->get('user');

		if (!is_object($user)) {
			return false;
		}

		foreach ($routes as $route) {
			if ($user->hasPermission('modify', $route)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Base URL of the current request, with a trailing slash and the scheme
	 * the visitor actually used.
	 *
	 * `config_url`/`config_ssl` come from config.php for the main store, but
	 * additional stores (and older generated configs) may still carry the http
	 * base there; concatenating it into AJAX URLs emitted `http://…` on HTTPS
	 * pages (the listing load-more button's `data-url`), which the browser blocks
	 * as mixed content. Follow Request::isSecure() so proxy-terminated HTTPS
	 * requests get the https base too.
	 *
	 * @return string
	 */
	protected function storefrontBaseUrl(): string {
		$request = $this->registry->get('request');
		$config = $this->registry->get('config');

		$secure = is_object($request) && method_exists($request, 'isSecure') && $request->isSecure();

		$config_url = '';
		$config_ssl = '';

		if (is_object($config) && method_exists($config, 'get')) {
			$config_url = (string)$config->get('config_url');
			$config_ssl = (string)$config->get('config_ssl');
		}

		$http_fallback = defined('HTTP_CATALOG') ? (string)HTTP_CATALOG : (defined('HTTP_SERVER') ? (string)HTTP_SERVER : '');
		$https_fallback = defined('HTTPS_CATALOG') ? (string)HTTPS_CATALOG : (defined('HTTPS_SERVER') ? (string)HTTPS_SERVER : '');

		return \Dockercart\Catalog\StorefrontUrl::base($secure, $config_url, $config_ssl, $http_fallback, $https_fallback);
	}

	/**
	 * Base URL of the admin panel request, with a trailing slash and the scheme
	 * the visitor actually used (`HTTP_SERVER` / `HTTPS_SERVER` are generated
	 * with the admin path by config.php).
	 *
	 * Used for absolute admin assets (Swagger UI, favicon) so an HTTPS panel
	 * never loads them over http.
	 *
	 * @return string
	 */
	protected function panelBaseUrl(): string {
		$request = $this->registry->get('request');

		$secure = is_object($request) && method_exists($request, 'isSecure') && $request->isSecure();

		$http = defined('HTTP_SERVER') ? (string)HTTP_SERVER : '';
		$https = defined('HTTPS_SERVER') ? (string)HTTPS_SERVER : '';

		return \Dockercart\Catalog\StorefrontUrl::base($secure, $http, $https, $http, $https);
	}

	/**
	 * Configured public storefront base, preferring https whenever the store
	 * has an https URL configured (emails, links that outlive the request).
	 *
	 * @return string
	 */
	protected function publicStorefrontBaseUrl(): string {
		$config = $this->registry->get('config');

		$config_url = '';
		$config_ssl = '';

		if (is_object($config) && method_exists($config, 'get')) {
			$config_url = (string)$config->get('config_url');
			$config_ssl = (string)$config->get('config_ssl');
		}

		$http_fallback = defined('HTTP_CATALOG') ? (string)HTTP_CATALOG : (defined('HTTP_SERVER') ? (string)HTTP_SERVER : '');
		$https_fallback = defined('HTTPS_CATALOG') ? (string)HTTPS_CATALOG : (defined('HTTPS_SERVER') ? (string)HTTPS_SERVER : '');

		return \Dockercart\Seo\StoreUrl::base(
			$config_url !== '' ? $config_url : $http_fallback,
			$config_ssl !== '' ? $config_ssl : $https_fallback
		);
	}

	/**
	 * Shared call-for-price presentation data.
	 *
	 * The store phone, the configured writing channels (messengers first,
	 * e-mail last) and their labels are needed by every template that can
	 * render a call-for-price button — the product page, all card variants,
	 * the quick view JSON and the AJAX card endpoint. Keeping the assembly in
	 * one place stops those surfaces from disagreeing about whether a store
	 * without a phone has a usable contact channel.
	 *
	 * @return array<string, mixed>
	 */
	protected function callForPriceViewData(): array {
		$this->load->language('common/cfp');

		$channels = (new \Dockercart\Catalog\ContactChannels($this->registry))->all();
		$phone = trim((string)$this->config->get('config_telephone'));

		return array(
			'call_for_price_status' => (int)$this->config->get('dockercart_theme_call_for_price_status'),
			'call_for_price_phone' => $phone,
			'call_for_price_mode' => ($this->config->get('dockercart_theme_call_for_price_mode') === 'call') ? 'call' : 'request',
			'call_for_price_channels' => $channels,
			'call_for_price_channels_json' => (string)json_encode($channels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
			'text_cfp_write' => $this->language->get('text_cfp_write'),
			'text_cfp_write_hint' => $this->language->get('text_cfp_write_hint'),
			'text_cfp_write_email' => $this->language->get('text_cfp_write_email'),
			'text_cfp_write_messenger' => $this->language->get('text_cfp_write_messenger'),
		);
	}

	/**
	 * Shared per-admin saved filter support (Shopify-style tabs).
	 *
	 * Builds the tabs (an "All" tab plus the admin's saved filters) for the
	 * given entity and returns the rendered common/user_filter component.
	 *
	 * @param string $entity    entity key ("order", "customer", ...)
	 * @param array  $counts    callable/array resolving tab counts:
	 *                          array('all' => int, custom_id => int, ...)
	 * @param array  $fields    filter builder fields for the add-filter modal
	 * @param string $route     current controller route for tab links
	 */
	protected function renderUserFilter(string $entity, string $route, array $fields, array $tabCounts = array(), string $activeBuiltin = '', array $extraTabs = array(), ?array $search = null, bool $showAdd = true, bool $hideTabs = false): string {
		$this->load->language('common/user_filter');
		$this->load->model('user/user_filter');

		$user_id = (int)$this->user->getId();

		if (isset($this->request->get['filter_id'])) {
			$active_filter_id = (int)$this->request->get['filter_id'];
		} else {
			$active_filter_id = 0;
		}

		$saved_filters = $hideTabs ? array() : $this->model_user_user_filter->getFilters($user_id, $entity);

		// The toolbar search box is a list filter: submitting it reloads the
		// list with &filter_search=<query>. Reflect the active query in the
		// box (and offer the clear link) so the filter stays visible.
		if ($search !== null && isset($this->request->get['filter_search'])) {
			$active_search = trim((string)$this->request->get['filter_search']);

			if ($active_search !== '') {
				$search['value'] = $active_search;
				$search['clear_url'] = $this->url->link($route, 'user_token=' . $this->session->data['user_token'], true);
			}
		}

		$tabs = $hideTabs ? array() : array_merge($extraTabs, array(
			array(
				'id'    => 'all',
				'name'  => $this->language->get('text_filter_all'),
				'href'  => $this->url->link($route, 'user_token=' . $this->session->data['user_token'], true),
				'count' => isset($tabCounts['all']) ? $tabCounts['all'] : null,
				'is_active' => $activeBuiltin === '' && !$active_filter_id && !$this->hasActiveExtraTab($extraTabs)
			)
		));

		foreach ($saved_filters as $saved) {
			$tabs[] = array(
				'id'          => 'custom_' . $saved['filter_id'],
				'filter_id'   => $saved['filter_id'],
				'name'        => $saved['name'],
				'is_custom'   => true,
				'href'        => $this->url->link($route, 'user_token=' . $this->session->data['user_token'] . '&filter_id=' . $saved['filter_id'], true),
				'count'       => isset($tabCounts['custom_' . $saved['filter_id']]) ? $tabCounts['custom_' . $saved['filter_id']] : null,
				'is_active'   => $active_filter_id === $saved['filter_id']
			);
		}

		return $this->load->controller('common/user_filter', array(
			'entity'           => $entity,
			'tabs'             => $tabs,
			'active_builtin'   => $activeBuiltin,
			'active_filter_id' => $active_filter_id,
			'fields'           => $fields,
			'search'           => $search,
			'redirect_url'     => $this->url->link($route, 'user_token=' . $this->session->data['user_token'], true),
			'show_add'         => $showAdd,
			'hide_tabs'        => $hideTabs
		));
	}

	/**
	 * Returns the active saved filter (if any) for the given entity.
	 */
	protected function getActiveUserFilter(string $entity): ?array {
		if (!isset($this->request->get['filter_id'])) {
			return null;
		}

		$this->load->model('user/user_filter');

		return $this->model_user_user_filter->getFilter((int)$this->request->get['filter_id'], (int)$this->user->getId(), $entity);
	}

	/**
	 * Builds the "Back" URL for an extension settings page (e.g. module settings).
	 *
	 * Returns a controller that brings the user back to the same extensions
	 * listing view they came from. When the listing passed its active type
	 * filter via the "filter_type" request param, that tab ("all" = unfiltered,
	 * otherwise the specific type) is restored. Falls back to the given default
	 * type (current behaviour) when no filter was passed.
	 *
	 * @param string $defaultType default extension type to filter by (e.g. "module")
	 * @return string
	 */
	protected function buildExtensionBackUrl(string $defaultType = 'module'): string {
		$user_token = $this->session->data['user_token'];

		if (isset($this->request->get['filter_type'])) {
			$filter_type = (string)$this->request->get['filter_type'];

			if ($filter_type !== '' && $filter_type !== 'all') {
				return $this->url->link('marketplace/extension', 'user_token=' . $user_token . '&type=' . $filter_type, true);
			}

			return $this->url->link('marketplace/extension', 'user_token=' . $user_token, true);
		}

		return $this->url->link('marketplace/extension', 'user_token=' . $user_token . '&type=' . $defaultType, true);
	}

	private function hasActiveExtraTab(array $extraTabs): bool {
		foreach ($extraTabs as $tab) {
			if (!empty($tab['is_active'])) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns the per-session CSRF token, generating it on first use.
	 */
	protected function csrfToken(): string {
		if (empty($this->session->data['csrf_token'])) {
			$this->session->data['csrf_token'] = token(32);
		}

		return (string)$this->session->data['csrf_token'];
	}

	/**
	 * Validates the CSRF token submitted with the current POST request.
	 */
	protected function validateCsrf(): bool {
		return isset($this->session->data['csrf_token'])
			&& isset($this->request->post['csrf_token'])
			&& is_string($this->request->post['csrf_token'])
			&& hash_equals((string)$this->session->data['csrf_token'], $this->request->post['csrf_token']);
	}
}