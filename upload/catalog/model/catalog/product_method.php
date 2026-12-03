<?php
/**
 * Payment and shipping methods a product page may advertise.
 *
 * The checkout already knows how to ask every installed extension for its
 * methods (address restrictions, order totals, warehouse pickup, ...). The
 * product page needs the same answers, so it asks the same model instead of
 * re-implementing extension loading — the only product-specific rules are:
 *
 *  - a product that is not shipped (`oc_product.shipping = 0`) has no delivery
 *    methods, so the list is simply empty;
 *  - a product that cannot be paid online (`oc_product.no_online_payment = 1`)
 *    hides every method that takes the money online. A universal payment method
 *    says so itself through its `is_online` flag; any other payment extension
 *    is a gateway and therefore always online.
 *
 * The titles come from the checkout model, which applies the admin's display
 * overrides (`Dockercart\Checkout\MethodOverride`) — the product page prints
 * the names the checkout page prints, in the visitor's language.
 *
 * @package    DockerCart
 * @subpackage Model
 */

class ModelCatalogProductMethod extends Model {
	/**
	 * Payment methods valid for the product, in checkout order.
	 *
	 * @param array<string, mixed> $product normalized product row
	 * @return array<int, array{code: string, title: string}>
	 */
	public function getPaymentMethods(array $product) {
		$this->load->model('checkout/dockercart_checkout');

		$methods = $this->model_checkout_dockercart_checkout->getPaymentMethods($this->address(), $this->total($product));
		$online_allowed = empty($product['no_online_payment']);
		$result = array();

		foreach ($methods as $code => $method) {
			if (!$online_allowed && $this->isOnlinePayment((string)$code, $method)) {
				continue;
			}

			$result[] = array(
				'code'  => (string)$code,
				'title' => $this->label($method, (string)$code)
			);
		}

		return $result;
	}

	/**
	 * Shipping methods valid for the product, in checkout order.
	 *
	 * @param array<string, mixed> $product normalized product row
	 * @return array<int, array{code: string, title: string}>
	 */
	public function getShippingMethods(array $product) {
		if (isset($product['shipping']) && (int)$product['shipping'] === 0) {
			return array();
		}

		$this->load->model('checkout/dockercart_checkout');

		$extensions = $this->model_checkout_dockercart_checkout->getShippingMethods($this->address());
		$result = array();

		foreach ($extensions as $extension) {
			if (empty($extension['quote']) || !is_array($extension['quote'])) {
				continue;
			}

			foreach ($extension['quote'] as $code => $quote) {
				$result[] = array(
					'code'  => (string)$code,
					'title' => $this->label($quote, (string)$code, $extension['title'] ?? '')
				);
			}
		}

		return $result;
	}

	/**
	 * A universal method knows whether it charges online; everything else is a
	 * gateway and charges online by definition.
	 *
	 * @param array<string, mixed> $method
	 */
	private function isOnlinePayment(string $code, array $method): bool {
		$parts = explode('.', $code);
		$extension = (string)($method['dockercart_universal_parent_code'] ?? $parts[0]);

		if ($extension !== 'dockercart_universal') {
			return true;
		}

		return !empty($method['is_online']);
	}

	/**
	 * Customer-facing label: the method's own title, the extension title as a
	 * fallback, the code as the last resort.
	 *
	 * @param array<string, mixed> $method
	 */
	private function label(array $method, string $code, string $fallback = ''): string {
		foreach (array($method['title'] ?? '', $fallback) as $candidate) {
			$candidate = trim(preg_replace('/\s+/u', ' ', strip_tags((string)$candidate)) ?? '');

			if ($candidate !== '') {
				return $candidate;
			}
		}

		return $code;
	}

	/**
	 * Address used to ask the extensions for their methods.
	 *
	 * A visitor who has not entered an address yet has no session address; the
	 * store's own country with "any zone" still lets zone-restricted methods
	 * answer instead of hiding the whole list.
	 *
	 * @return array<string, int>
	 */
	private function address(): array {
		foreach (array('shipping_address', 'payment_address') as $key) {
			if (!empty($this->session->data[$key]) && is_array($this->session->data[$key])) {
				return $this->session->data[$key];
			}
		}

		return array(
			'country_id' => (int)$this->config->get('config_country_id'),
			'zone_id'    => 0
		);
	}

	/**
	 * The price the product page shows, used for the extensions' order-total
	 * rules.
	 *
	 * The checkout model recomputes the cart total whenever the total it gets is
	 * falsy — the whole total pipeline (coupons, taxes, shipping quotes, ...) on
	 * every product view of a free/call-for-price item. A zero price therefore
	 * goes in as the smallest billable amount instead.
	 *
	 * @param array<string, mixed> $product
	 */
	private function total(array $product): float {
		$total = 0.0;

		if (isset($product['special']) && $product['special'] !== null && $product['special'] !== '') {
			$total = (float)$product['special'];
		} else {
			$total = (float)($product['price'] ?? 0);
		}

		return $total > 0 ? $total : 0.01;
	}
}
