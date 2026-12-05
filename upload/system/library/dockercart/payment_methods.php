<?php
declare(strict_types=1);

namespace Dockercart;

/**
 * The core's only knowledge of grouped payment methods.
 *
 * A payment extension may offer several checkout methods (one gateway split into
 * Card / Apple Pay / …) by returning `quote[]` from its catalog model. The admin
 * side learns the same list from an optional public `getCheckoutMethods()` on the
 * extension's admin model — this class is the single place that calls it, so the
 * order editor, the display overrides and the order localizer cannot drift.
 *
 * No extension is named here: an extension without the hook is listed exactly as
 * before, one row with its `heading_title`.
 */
final class PaymentMethods {
	private \Registry $registry;

	/** @var array<string, array<string, array{code: string, title: string, description: string}>> */
	private array $cache = [];

	public function __construct(\Registry $registry) {
		$this->registry = $registry;
	}

	/**
	 * Methods of one payment extension, keyed by the full checkout code.
	 *
	 * @return array<string, array{code: string, title: string, description: string}>
	 */
	public function methods(string $extension, string $default_title = '', int $language_id = 0): array {
		$cache_key = $extension . '|' . $default_title . '|' . $language_id;

		if (isset($this->cache[$cache_key])) {
			return $this->cache[$cache_key];
		}

		$model = $this->model($extension);

		if ($model === null || !property_exists($model, 'getCheckoutMethods')) {
			return $this->cache[$cache_key] = [];
		}

		$rows = $model->getCheckoutMethods($language_id > 0 ? $language_id : (int)$this->registry->get('config')->get('config_language_id'));

		$methods = [];

		foreach ((array)$rows as $row) {
			if (!is_array($row)) {
				continue;
			}

			$code = trim((string)($row['code'] ?? ''));

			if ($code === '' || ($code !== $extension && strpos($code, $extension . '.') !== 0) || isset($methods[$code])) {
				continue;
			}

			$title = trim((string)($row['title'] ?? ''));

			$methods[$code] = [
				'code'        => $code,
				'title'       => $title !== '' ? $title : $default_title,
				'description' => trim((string)($row['description'] ?? '')),
			];
		}

		return $this->cache[$cache_key] = $methods;
	}

	/**
	 * One method row by its stored code, or null when the extension does not
	 * declare it (the caller then falls back to the stored order snapshot).
	 *
	 * @return array{code: string, title: string, description: string}|null
	 */
	public function method(string $code, int $language_id = 0): ?array {
		$parts = explode('.', $code);
		$extension = (string)($parts[0] ?? '');

		if ($extension === '' || $extension === $code) {
			return null;
		}

		return $this->methods($extension, '', $language_id)[$code] ?? null;
	}

	/**
	 * The extension's admin model, or null when it is not installed/loadable.
	 */
	private function model(string $extension): ?object {
		try {
			$this->registry->get('load')->model('extension/payment/' . $extension);
		} catch (\Throwable $exception) {
			return null;
		}

		$model = $this->registry->get('model_extension_payment_' . $extension);

		return is_object($model) ? $model : null;
	}
}
