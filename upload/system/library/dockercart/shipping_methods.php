<?php
declare(strict_types=1);

namespace Dockercart;

/**
 * The core's only knowledge of grouped shipping methods.
 *
 * A shipping extension may offer several quotes (one module split into
 * Standard / Express / pickup points) by returning `quote[]` from its catalog
 * model. The admin side learns the same list from an optional public
 * `getCheckoutQuotes()` on the extension's admin model, and recomputes a quote
 * for an existing order through an optional public `getQuoteForOrder()` — this
 * class is the single place that calls both, so the order editor, the display
 * overrides, the order localizer and the order-total recalculation cannot
 * drift.
 *
 * No extension is named here: an extension without the hooks is listed exactly
 * as before, one row with its `heading_title`, and the core never recomputes
 * its quote.
 */
final class ShippingMethods {
	private \Registry $registry;

	/** @var array<string, array<string, array{code: string, title: string, description: string, delivery_time: string}>> */
	private array $cache = [];

	public function __construct(\Registry $registry) {
		$this->registry = $registry;
	}

	/**
	 * Quotes of one shipping extension, keyed by the full checkout code.
	 *
	 * @return array<string, array{code: string, title: string, description: string, delivery_time: string}>
	 */
	public function quotes(string $extension, string $default_title = '', int $language_id = 0): array {
		$cache_key = 'quotes|' . $extension . '|' . $default_title . '|' . $language_id;

		if (isset($this->cache[$cache_key])) {
			return $this->cache[$cache_key];
		}

		$model = $this->model($extension);

		if ($model === null || !property_exists($model, 'getCheckoutQuotes')) {
			return $this->cache[$cache_key] = [];
		}

		$rows = $model->getCheckoutQuotes($language_id > 0 ? $language_id : (int)$this->registry->get('config')->get('config_language_id'));

		$quotes = [];

		foreach ((array)$rows as $row) {
			if (!is_array($row)) {
				continue;
			}

			$code = trim((string)($row['code'] ?? ''));

			if ($code === '' || ($code !== $extension && strpos($code, $extension . '.') !== 0) || isset($quotes[$code])) {
				continue;
			}

			$title = trim((string)($row['title'] ?? ''));

			$quotes[$code] = [
				'code'          => $code,
				'title'         => $title !== '' ? $title : $default_title,
				'description'   => trim((string)($row['description'] ?? '')),
				'delivery_time' => trim((string)($row['delivery_time'] ?? '')),
			];
		}

		return $this->cache[$cache_key] = $quotes;
	}

	/**
	 * One quote row by its stored code, or null when the extension does not
	 * declare it (the caller then falls back to the stored order snapshot).
	 *
	 * @return array{code: string, title: string, description: string, delivery_time: string}|null
	 */
	public function quote(string $code, int $language_id = 0): ?array {
		$parts = explode('.', $code);
		$extension = (string)($parts[0] ?? '');

		if ($extension === '' || $extension === $code) {
			return null;
		}

		return $this->quotes($extension, '', $language_id)[$code] ?? null;
	}

	/**
	 * Recompute the selected quote for an existing order.
	 *
	 * `getQuoteForOrder()` is optional: an extension that does not implement it
	 * keeps today's behaviour (the admin cannot recalculate its shipping line).
	 * The returned cost is in the store default currency, exactly like the
	 * catalog quote.
	 *
	 * @param array<string, mixed> $order_info order row, `shipping_code` already set
	 * @return array{cost: float|null, title: string}|null
	 */
	public function quoteForOrder(string $code, array $order_info, float $subtotal, float $weight): ?array {
		$parts = explode('.', $code);
		$extension = (string)($parts[0] ?? '');

		if ($extension === '') {
			return null;
		}

		$model = $this->model($extension);

		if ($model === null || !property_exists($model, 'getQuoteForOrder')) {
			return null;
		}

		$quote = $model->getQuoteForOrder($order_info, $subtotal, $weight);

		if (!is_array($quote) || !array_key_exists('title', $quote)) {
			return null;
		}

		$cost = $quote['cost'] ?? null;

		return [
			'cost'  => ($cost === null || $cost === '') ? null : (float)$cost,
			'title' => (string)$quote['title'],
		];
	}

	/**
	 * The extension's admin model, or null when it is not installed/loadable.
	 */
	private function model(string $extension): ?object {
		try {
			$this->registry->get('load')->model('extension/shipping/' . $extension);
		} catch (\Throwable $exception) {
			return null;
		}

		$model = $this->registry->get('model_extension_shipping_' . $extension);

		return is_object($model) ? $model : null;
	}
}
