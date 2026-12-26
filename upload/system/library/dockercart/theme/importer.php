<?php
/**
 * DockerCart theme page scheme — importer.
 *
 * Turns a theme's `scheme.json` into the store it describes, and keeps doing so
 * on every re-apply:
 *
 *   - **identity, not ids**: a layout is found by (`theme`, `scheme_key`) and a
 *     module instance by (`scheme_theme`, `scheme_key`). Both tables are shared
 *     by stores, so applying the same scheme to a second store reuses the rows
 *     and only adds that store's route rows.
 *   - **3-way merge**: the applied snapshot records what the scheme wrote last
 *     time. An object the operator has not touched since is updated from the
 *     file; an object with local edits is kept, reported, and never silently
 *     overwritten ("Reset to the scheme" is the explicit override).
 *   - **content is the operator's**: banners are referenced by a logical key,
 *     resolved to an existing banner (a previous manual binding, then a
 *     localized name match), never created or deleted here. A missing banner
 *     skips its module with a report line instead of an error.
 *   - **never install-blocking**: an unknown module code, a zone the theme does
 *     not draw or an unresolved banner degrade the demo, they do not stop the
 *     apply — a paid theme has to install on a bare store.
 *
 * The importer owns no SQL. `Dockercart\Theme\Repository` is the store port: the
 * admin adapter writes through the existing design/layout and setting/module
 * models (so the storefront caches keep being invalidated by their owners), and
 * the test suite substitutes an in-memory implementation.
 *
 * @package    DockerCart
 * @subpackage Theme
 */

declare(strict_types=1);

namespace Dockercart\Theme;

final class Importer {
	/** One scheme file per theme for now; the column exists for future variants. */
	public const SCHEME_KEY = 'default';

	private Repository $repository;

	public function __construct(Repository $repository) {
		$this->repository = $repository;
	}

	/**
	 * What the store currently has, without changing anything.
	 *
	 * @param array<string, mixed> $options see apply()
	 *
	 * @return array<string, mixed>
	 */
	public function state(string $file, int $store_id, array $options = array()): array {
		$theme = self::theme($file, $options);
		$loaded = $this->load($file, $theme, $options);

		if (!$loaded['result']['ok']) {
			return array(
				'ok' => false,
				'errors' => $loaded['result']['errors'],
				'warnings' => $loaded['result']['warnings'],
				'theme' => $theme,
				'file' => $file,
			);
		}

		$document = $loaded['result']['document'];
		$revision = self::revision($document);
		$applied = $this->repository->applied($store_id, $theme, self::SCHEME_KEY);
		$resolved = $this->resolveBanners($document, $applied, $options, $this->defaultLanguageCode($options));

		return array(
			'ok' => true,
			'errors' => array(),
			'warnings' => $loaded['result']['warnings'],
			'theme' => $theme,
			'file' => $file,
			'name' => $document['name'],
			'base' => $document['base'],
			'revision' => $revision,
			'applied' => $applied === null ? null : array(
				'version' => $applied['version'],
				'applied_at' => $applied['applied_at'],
			),
			'up_to_date' => $applied !== null && (string)$applied['version'] === $revision,
			'layouts' => count($document['layout']),
			'instances' => $this->instanceCount($document),
			'banners' => $resolved['banners'],
			'unresolved' => $resolved['unresolved'],
		);
	}

	/**
	 * Diff between the file and the store: what an apply would change.
	 *
	 * @param array<string, mixed> $options see apply()
	 *
	 * @return array<string, mixed>
	 */
	public function preview(string $file, int $store_id, array $options = array()): array {
		$theme = self::theme($file, $options);
		$loaded = $this->load($file, $theme, $options);

		if (!$loaded['result']['ok']) {
			return array(
				'ok' => false,
				'errors' => $loaded['result']['errors'],
				'warnings' => $loaded['result']['warnings'],
				'theme' => $theme,
				'file' => $file,
				'store_id' => $store_id,
			);
		}

		$plan = $this->plan($store_id, $theme, $loaded['result'], $options);

		return $this->publicPlan($plan, $loaded['result'], $store_id, $theme);
	}

	/**
	 * Applies the scheme to one store inside a transaction.
	 *
	 * Options: `theme`, `themes`, `templates`, `banners` (key => banner_id),
	 * `reset` (overwrite local edits), `default_language_id`.
	 *
	 * @param array<string, mixed> $options
	 *
	 * @return array<string, mixed> the preview structure + `applied` flag
	 */
	public function apply(string $file, int $store_id, array $options = array()): array {
		$theme = self::theme($file, $options);
		$loaded = $this->load($file, $theme, $options);

		if (!$loaded['result']['ok']) {
			return array(
				'ok' => false,
				'errors' => $loaded['result']['errors'],
				'warnings' => $loaded['result']['warnings'],
				'theme' => $theme,
				'file' => $file,
				'store_id' => $store_id,
			);
		}

		$plan = $this->plan($store_id, $theme, $loaded['result'], $options);

		$this->repository->begin();

		try {
			$this->execute($plan, $store_id, $theme, $loaded['result']['document']);
			$this->repository->commit();
		} catch (\Throwable $exception) {
			$this->repository->rollback();

			return array(
				'ok' => false,
				'errors' => array('apply failed: ' . $exception->getMessage()),
				'warnings' => $plan['warnings'],
				'theme' => $theme,
				'file' => $file,
				'store_id' => $store_id,
			);
		}

		return $this->publicPlan($plan, $loaded['result'], $store_id, $theme, true);
	}

	/**
	 * Removes what the scheme created for this store.
	 *
	 * Layouts the scheme does not own and the operator's own objects stay
	 * untouched: only this store's route rows go, and a scheme layout itself is
	 * deleted once no store is bound to it any more. Banners are never touched
	 * (operator content).
	 *
	 * @return array<string, mixed>
	 */
	public function revert(string $theme, int $store_id): array {
		$applied = $this->repository->applied($store_id, $theme, self::SCHEME_KEY);

		if ($applied === null) {
			return array(
				'ok' => true,
				'errors' => array(),
				'warnings' => array(),
				'theme' => $theme,
				'store_id' => $store_id,
				'reverted' => false,
			);
		}

		$snapshot = is_array($applied['snapshot'] ?? null) ? $applied['snapshot'] : array();
		$layouts = is_array($snapshot['layouts'] ?? null) ? $snapshot['layouts'] : array();
		$instances = is_array($snapshot['instances'] ?? null) ? $snapshot['instances'] : array();
		$inverse = $this->repository->schemeInstances($theme);

		$actions = array();
		$warnings = array();
		$kept_instances = array();

		$this->repository->begin();

		try {
			foreach ($layouts as $key => $entry) {
				$layout_id = (int)($entry['id'] ?? 0);

				if ($layout_id <= 0) {
					continue;
				}

				$current = $this->currentLayoutState($layout_id, $store_id, $inverse);
				$previous = is_array($entry['state'] ?? null) ? $entry['state'] : array();

				if ($current !== $previous) {
					$actions['layout:' . $key] = array('action' => 'keep', 'id' => $layout_id, 'reason' => 'local_changes');
					$warnings[] = 'layout "' . $key . '" has local changes and was kept';

					continue;
				}

				$this->repository->deleteRoutes($layout_id, $store_id);

				$stores = $this->repository->routeStores($layout_id);

				if ($stores === array()) {
					$this->repository->deleteLayout($layout_id);
					$actions['layout:' . $key] = array('action' => 'delete', 'id' => $layout_id);
				} else {
					$actions['layout:' . $key] = array('action' => 'unbind', 'id' => $layout_id);
				}
			}

			// Instances still placed by a layout that stays behind are the
			// operator's: deleting them would strip its module rows.
			foreach ($layouts as $entry) {
				$layout_id = (int)($entry['id'] ?? 0);

				if ($layout_id <= 0) {
					continue;
				}

				foreach ($this->currentLayoutState($layout_id, $store_id, $inverse)['modules'] as $module) {
					if (isset($module['instance'])) {
						$kept_instances[$module['instance']] = true;
					}
				}
			}

			foreach ($instances as $key => $entry) {
				$module_id = (int)($entry['id'] ?? 0);

				if ($module_id <= 0) {
					continue;
				}

				if (isset($kept_instances[$key])) {
					$actions['instance:' . $key] = array('action' => 'keep', 'id' => $module_id, 'reason' => 'still_placed');
					$warnings[] = 'instance "' . $key . '" is still placed by a layout and was kept';

					continue;
				}

				$current = $this->repository->module($module_id);
				$previous = is_array($entry['state'] ?? null) ? $entry['state'] : array();

				if ($current === null) {
					continue;
				}

				if (is_array($current['setting'] ?? null) && $current['setting'] === $previous) {
					$this->repository->deleteModule($module_id);
					$actions['instance:' . $key] = array('action' => 'delete', 'id' => $module_id);
				} else {
					$actions['instance:' . $key] = array('action' => 'keep', 'id' => $module_id, 'reason' => 'local_changes');
					$warnings[] = 'instance "' . $key . '" has local changes and was kept';
				}
			}

			$this->repository->deleteApplied($store_id, $theme, self::SCHEME_KEY);
			$this->repository->commit();
		} catch (\Throwable $exception) {
			$this->repository->rollback();

			return array(
				'ok' => false,
				'errors' => array('revert failed: ' . $exception->getMessage()),
				'warnings' => $warnings,
				'theme' => $theme,
				'store_id' => $store_id,
			);
		}

		return array(
			'ok' => true,
			'errors' => array(),
			'warnings' => array_values($warnings),
			'theme' => $theme,
			'store_id' => $store_id,
			'reverted' => true,
			'actions' => $actions,
		);
	}

	/**
	 * Reads and validates the theme's scheme file.
	 *
	 * @param array<string, mixed> $options
	 *
	 * @return array{result: array<string, mixed>}
	 */
	private function load(string $file, string $theme, array $options): array {
		$result = Scheme::read($file, array(
			'theme' => $theme,
			'themes' => $this->listOption($options, 'themes'),
			'languages' => array_keys($this->repository->languages()),
			'modules' => $this->repository->installedModules(),
			'templates' => $this->listOption($options, 'templates'),
		));

		return array('result' => $result);
	}

	/**
	 * Decides every object's fate. Reads the store, writes nothing.
	 *
	 * @param array<string, mixed> $result validated `Scheme::read()` result
	 * @param array<string, mixed> $options
	 *
	 * @return array<string, mixed>
	 */
	private function plan(int $store_id, string $theme, array $result, array $options): array {
		$document = $result['document'];
		$applied = $this->repository->applied($store_id, $theme, self::SCHEME_KEY);
		$snapshot = is_array($applied['snapshot'] ?? null) ? $applied['snapshot'] : array();

		$language_ids = $this->repository->languages();
		$default_language_id = $this->defaultLanguageId($language_ids, $options);
		$default_language_code = (string)(array_search($default_language_id, $language_ids, true) ?: '');

		$layout_map = is_array($snapshot['layouts'] ?? null) ? $snapshot['layouts'] : array();
		$instance_map = is_array($snapshot['instances'] ?? null) ? $snapshot['instances'] : array();
		$universal = $this->repository->schemeInstances($theme);

		// Legacy theme rows (a shared layout re-homed by migration, or a theme
		// instance created before schemes existed) carry scheme_key = ''. Match
		// them to the document before planning so the first scheme apply adopts
		// and claims them instead of creating a duplicate set.
		$legacy = $this->legacyClaims($theme, $document);

		foreach ($legacy['instances'] as $key => $module_id) {
			$universal[(int)$module_id] = (string)$key;
		}

		$banners = $this->resolveBanners($document, $applied, $options, $default_language_code);
		$banner_ids = array();

		foreach ($banners['banners'] as $key => $banner) {
			if ($banner['id'] !== null) {
				$banner_ids[$key] = (int)$banner['id'];
			}
		}

		$installed = $this->repository->installedModules();
		$plan = array(
			'store_id' => $store_id,
			'theme' => $theme,
			'revision' => self::revision($document),
			'document' => $document,
			'layout_map' => $layout_map,
			'instance_map' => $instance_map,
			'legacy_layouts' => $legacy['layouts'],
			'legacy_instances' => $legacy['instances'],
			'inverse' => $universal,
			'layouts' => array(),
			'instances' => array(),
			'banners' => $banners['banners'],
			'unresolved' => $banners['unresolved'],
			'removed_layouts' => array(),
			'removed_instances' => array(),
			'skipped' => array(),
			'warnings' => $result['warnings'],
			'reset' => !empty($options['reset']),
			'language_ids' => $language_ids,
			'default_language_id' => $default_language_id,
			'default_language_code' => $default_language_code,
			'banner_ids' => $banner_ids,
		);

		foreach ($document['layout'] as $layout) {
			$key = $layout['key'];
			$previous = is_array($layout_map[$key]['state'] ?? null) ? $layout_map[$key]['state'] : null;
			$existing = $this->repository->layoutByScheme($theme, $key);
			$legacy_id = (int)($legacy['layouts'][$key] ?? 0);
			$layout_id = $existing !== null ? (int)$existing['layout_id'] : ($legacy_id > 0 ? $legacy_id : (int)($layout_map[$key]['id'] ?? 0));
			$claim = $existing === null && $legacy_id > 0 && $layout_id === $legacy_id;

			$modules = $this->planModules($plan, $layout, $installed);

			if ($layout_id <= 0) {
				$plan['layouts'][$key] = array(
					'action' => 'create',
					'id' => null,
					'label' => self::label($layout['name'], $default_language_code),
					'layout' => $layout,
					'modules' => $modules,
					'state' => $this->nextLayoutState($layout, $modules, $language_ids, $layout_id),
				);

				continue;
			}

			$current = $this->currentLayoutState($layout_id, $store_id, $universal);
			$next = $this->nextLayoutState($layout, $modules, $language_ids, $layout_id);

			if ($previous === null) {
				$action = 'adopt';
			} elseif ($plan['reset'] || $current === $previous) {
				$action = $next === $current ? 'unchanged' : 'update';
			} else {
				$action = 'keep';
			}

			$plan['layouts'][$key] = array(
				'action' => $action,
				'id' => $layout_id,
				'claim' => $claim,
				'label' => self::label($layout['name'], $default_language_code),
				'layout' => $layout,
				'modules' => $modules,
				'current' => $current,
				// A kept layout is the operator's edit, not a new base: the
				// snapshot keeps what the scheme last wrote so the next apply
				// still sees the local change. `adopt` does re-base (we added
				// the missing routes ourselves).
				'state' => $action === 'adopt' ? $current : ($action === 'keep' ? (array)$previous : $next),
			);
		}

		foreach (array_keys($layout_map) as $key) {
			if (isset($plan['layouts'][$key])) {
				continue;
			}

			$layout_id = (int)($layout_map[$key]['id'] ?? 0);

			if ($layout_id <= 0) {
				continue;
			}

			$current = $this->currentLayoutState($layout_id, $store_id, $universal);
			$previous = is_array($layout_map[$key]['state'] ?? null) ? $layout_map[$key]['state'] : array();
			$untouched = $plan['reset'] || $current === $previous;

			$plan['removed_layouts'][$key] = array(
				'action' => $untouched ? 'delete' : 'keep',
				'id' => $layout_id,
				'label' => isset($layout_map[$key]['label']) ? (string)$layout_map[$key]['label'] : $key,
				'state' => $current,
				'modules' => $current['modules'],
			);
		}

		// Instances the scheme owns but the new document dropped: only delete
		// untouched ones, and never one a kept layout still places.
		$still_placed = array();

		foreach ($plan['layouts'] as $entry) {
			if ($entry['action'] === 'keep' && isset($entry['current']['modules'])) {
				foreach ($entry['current']['modules'] as $module) {
					if (isset($module['instance'])) {
						$still_placed[$module['instance']] = true;
					}
				}
			}
		}

		foreach (array_keys($instance_map) as $key) {
			if (isset($plan['instances'][$key]) || isset($still_placed[$key])) {
				if (isset($still_placed[$key])) {
					$plan['removed_instances'][$key] = array(
						'action' => 'keep',
						'id' => (int)($instance_map[$key]['id'] ?? 0),
						'code' => (string)($instance_map[$key]['code'] ?? ''),
						'label' => (string)($instance_map[$key]['label'] ?? $key),
						'state' => is_array($instance_map[$key]['state'] ?? null) ? $instance_map[$key]['state'] : array(),
						'reason' => 'still_placed',
					);
				}

				continue;
			}

			$module_id = (int)($instance_map[$key]['id'] ?? 0);
			$previous = is_array($instance_map[$key]['state'] ?? null) ? $instance_map[$key]['state'] : array();
			$current = $this->repository->module($module_id);

			if ($module_id <= 0 || $current === null) {
				continue;
			}

			$setting = is_array($current['setting'] ?? null) ? $current['setting'] : array();

			$plan['removed_instances'][$key] = array(
				'action' => ($plan['reset'] || $setting === $previous) ? 'delete' : 'keep',
				'id' => $module_id,
				'code' => (string)($instance_map[$key]['code'] ?? ''),
				'label' => (string)($instance_map[$key]['label'] ?? $key),
				'state' => $setting,
			);
		}

		return $plan;
	}

	/**
	 * Unclaimed theme rows that match the scheme document.
	 *
	 * Layouts match by their distinct route patterns (unique across a valid
	 * document); module instances match by code and placement inside a matched
	 * legacy layout, preferring identical localized names, then position/sort.
	 * A claimed row gets the document key on apply instead of a duplicate row.
	 *
	 * @param array<string, mixed> $document
	 *
	 * @return array{layouts: array<string, int>, instances: array<string, int>}
	 */
	private function legacyClaims(string $theme, array $document): array {
		$layout_candidates = array();

		foreach ($this->repository->unclaimedLayouts($theme) as $layout) {
			$layout_id = (int)($layout['layout_id'] ?? 0);

			if ($layout_id <= 0) {
				continue;
			}

			$routes = array();

			foreach ($this->repository->layoutRoutes($layout_id) as $row) {
				$routes[(string)$row['route']] = true;
			}

			$routes = array_keys($routes);
			sort($routes);

			$layout_candidates[$layout_id] = $routes;
		}

		$layout_claims = array();
		$used_layouts = array();

		foreach ($document['layout'] as $layout) {
			$key = (string)$layout['key'];

			if ($this->repository->layoutByScheme($theme, $key) !== null) {
				continue;
			}

			$routes = array_values(array_unique(array_map('strval', $layout['routes'])));
			sort($routes);

			$best = 0;

			foreach ($layout_candidates as $layout_id => $candidate_routes) {
				if (isset($used_layouts[$layout_id]) || $candidate_routes !== $routes) {
					continue;
				}

				if ($best === 0 || $layout_id < $best) {
					$best = (int)$layout_id;
				}
			}

			if ($best > 0) {
				$layout_claims[$key] = $best;
				$used_layouts[$best] = true;
			}
		}

		if ($layout_claims === array()) {
			return array('layouts' => array(), 'instances' => array());
		}

		$module_candidates = array();

		foreach ($this->repository->unclaimedModules($theme) as $module) {
			$module_id = (int)($module['module_id'] ?? 0);

			if ($module_id > 0) {
				$module_candidates[$module_id] = $module;
			}
		}

		$instance_claims = array();
		$claimed_modules = array();

		foreach ($document['layout'] as $layout) {
			$layout_key = (string)$layout['key'];
			$legacy_layout_id = (int)($layout_claims[$layout_key] ?? 0);

			if ($legacy_layout_id <= 0) {
				continue;
			}

			$placed = array();

			foreach ($this->repository->layoutModules($legacy_layout_id) as $row) {
				$parsed = self::parsePlacedCode((string)$row['code']);
				$module_id = $parsed['module_id'];

				if ($module_id === null || !isset($module_candidates[$module_id]) || isset($claimed_modules[$module_id])) {
					continue;
				}

				$placed[$module_id] = array(
					'code' => $parsed['code'],
					'position' => (string)$row['position'],
					'sort' => (int)$row['sort_order'],
				);
			}

			foreach ($layout['modules'] as $module) {
				$instance = $module['instance'];

				if (!is_array($instance) || $placed === array()) {
					continue;
				}

				$key = (string)($instance['key'] ?? '');

				if ($key === '' || isset($instance_claims[$key]) || $this->repository->moduleByScheme($theme, $key) !== null) {
					continue;
				}

				$doc_code = (string)$module['code'];
				$doc_names = self::nameSet($instance['name'] ?? array());

				$best = 0;
				$best_score = -1;

				foreach ($placed as $module_id => $placement) {
					if (isset($claimed_modules[$module_id]) || $placement['code'] !== $doc_code) {
						continue;
					}

					if ((string)($module_candidates[$module_id]['code'] ?? '') !== $doc_code) {
						continue;
					}

					$score = 0;

					if (array_intersect_key($doc_names, self::moduleNameSet($module_candidates[$module_id])) !== array()) {
						$score += 4;
					}

					if ($placement['position'] === (string)$module['position']) {
						$score += 2;
					}

					if ($placement['sort'] === (int)$module['sort']) {
						$score += 1;
					}

					if ($score > $best_score || ($score === $best_score && ($best === 0 || $module_id < $best))) {
						$best = (int)$module_id;
						$best_score = $score;
					}
				}

				if ($best > 0) {
					$instance_claims[$key] = $best;
					$claimed_modules[$best] = true;
				}
			}
		}

		return array('layouts' => $layout_claims, 'instances' => $instance_claims);
	}

	/**
	 * Parses `layout_module.code` into base module code and instance id.
	 *
	 * @return array{code: string, module_id: int|null}
	 */
	private static function parsePlacedCode(string $code): array {
		$dot = strrpos($code, '.');

		if ($dot !== false) {
			$suffix = substr($code, $dot + 1);

			if ($suffix !== '' && ctype_digit($suffix) && (int)$suffix > 0) {
				return array('code' => substr($code, 0, $dot), 'module_id' => (int)$suffix);
			}
		}

		return array('code' => $code, 'module_id' => null);
	}

	/**
	 * Lower-cased localized names of a document value (`code => name`).
	 *
	 * @param mixed $names
	 *
	 * @return array<string, true>
	 */
	private static function nameSet($names): array {
		$set = array();

		if (!is_array($names)) {
			return $set;
		}

		foreach ($names as $name) {
			$name = mb_strtolower(trim((string)$name));

			if ($name !== '') {
				$set[$name] = true;
			}
		}

		return $set;
	}

	/**
	 * Lower-cased names an `oc_module` row carries (row name, setting name and
	 * `name_translation` of any installed language stored in the setting).
	 *
	 * @param array<string, mixed> $module
	 *
	 * @return array<string, true>
	 */
	private static function moduleNameSet(array $module): array {
		$names = array((string)($module['name'] ?? ''));
		$setting = is_array($module['setting'] ?? null) ? $module['setting'] : array();

		if (isset($setting['name'])) {
			$names[] = (string)$setting['name'];
		}

		if (isset($setting['name_translation']) && is_array($setting['name_translation'])) {
			foreach ($setting['name_translation'] as $name) {
				if (is_scalar($name)) {
					$names[] = (string)$name;
				}
			}
		}

		return self::nameSet($names);
	}

	/**
	 * Plans a layout's modules and their instances.
	 *
	 * @param array<string, mixed>  $plan      the running plan (language/banner context)
	 * @param array<string, mixed>  $layout    normalized document layout
	 * @param array<int, string>    $installed module codes that can render
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function planModules(array &$plan, array $layout, array $installed): array {
		$modules = array();

		foreach ($layout['modules'] as $module) {
			$code = (string)$module['code'];

			if (!in_array($code, $installed, true)) {
				$plan['skipped'][] = array(
					'code' => $code,
					'position' => $module['position'],
					'reason' => 'module_not_installed',
				);

				continue;
			}

			$instance = $module['instance'];

			if ($instance === null) {
				$modules[] = array(
					'code' => $code,
					'instance' => null,
					'position' => $module['position'],
					'sort' => $module['sort'],
				);

				continue;
			}

			$data = $this->instanceData($instance, $plan['language_ids'], $plan['default_language_id'], $plan['banner_ids'], $plan['banners']);

			if ($data === null) {
				$plan['skipped'][] = array(
					'code' => $code,
					'position' => $module['position'],
					'reason' => 'missing_banner',
					'instance' => $instance['key'],
				);

				continue;
			}

			$key = $instance['key'];
			$previous = is_array($plan['instance_map'][$key] ?? null) ? $plan['instance_map'][$key] : null;
			$existing = $this->repository->moduleByScheme($plan['theme'], $key);
			$legacy_id = (int)($plan['legacy_instances'][$key] ?? 0);
			$module_id = $existing !== null ? (int)$existing['module_id'] : ($legacy_id > 0 ? $legacy_id : (int)($previous['id'] ?? 0));

			$entry = array(
				'id' => $module_id > 0 ? $module_id : null,
				'claim' => $existing === null && $legacy_id > 0 && $module_id === $legacy_id,
				'code' => $code,
				'label' => self::label($instance['name'], (string)$plan['default_language_code']),
				'data' => $data,
				'setting' => $data,
				'state' => $data,
			);

			if ($module_id <= 0) {
				$entry['action'] = 'create';
			} else {
				$current = $this->repository->module($module_id);
				$current_setting = is_array($current['setting'] ?? null) ? $current['setting'] : array();

				if ($previous === null) {
					$entry['action'] = 'adopt';
					$entry['setting'] = $current_setting;
					$entry['state'] = $current_setting;
				} elseif ($plan['reset'] || $current_setting === ($previous['state'] ?? array())) {
					$entry['action'] = $current_setting === $data ? 'unchanged' : 'update';
					$entry['setting'] = $entry['action'] === 'unchanged' ? $current_setting : $data;
					$entry['state'] = $entry['setting'];
				} else {
					$entry['action'] = 'keep';
					$entry['setting'] = $current_setting;
					$entry['state'] = is_array($previous['state'] ?? null) ? $previous['state'] : $current_setting;
				}
			}

			$plan['instances'][$key] = $entry;

			$modules[] = array(
				'code' => $code,
				'instance' => $key,
				'position' => $module['position'],
				'sort' => $module['sort'],
			);
		}

		return $modules;
	}

	/**
	 * Writes the plan. Runs inside the caller's transaction.
	 *
	 * @param array<string, mixed> $plan
	 * @param array<string, mixed> $document
	 */
	private function execute(array &$plan, int $store_id, string $theme, array $document): void {
		$instance_ids = array();

		foreach ($plan['instances'] as $key => &$entry) {
			if (!empty($entry['claim']) && (int)$entry['id'] > 0) {
				$this->repository->claimModule((int)$entry['id'], (string)$key);
			}

			if ($entry['action'] === 'create') {
				$entry['id'] = $this->repository->createModule($entry['code'], $entry['data'], $theme, $key);
			} elseif ($entry['action'] === 'update') {
				$this->repository->updateModule((int)$entry['id'], $entry['data']);
			}

			if ($entry['id'] !== null) {
				$instance_ids[$key] = (int)$entry['id'];
			}
		}

		unset($entry);

		// Existing mappings stay valid even when the instance was adopted.
		foreach ($plan['instance_map'] as $key => $entry) {
			if (!isset($instance_ids[$key]) && (int)($entry['id'] ?? 0) > 0) {
				$instance_ids[$key] = (int)$entry['id'];
			}
		}

		foreach ($plan['layouts'] as $key => &$entry) {
			$modules = $this->resolveModuleCodes($entry['modules'], $instance_ids);
			$routes = $this->layoutRoutesFor($store_id, $entry);

			if (!empty($entry['claim']) && (int)$entry['id'] > 0) {
				$this->repository->claimLayout((int)$entry['id'], (string)$key);
			}

			if ($entry['action'] === 'create') {
				$names = $this->layoutNames($entry['layout'], $plan['language_ids']);
				$entry['id'] = $this->repository->createLayout(array(
					'name' => self::label($entry['layout']['name'], (string)$plan['default_language_code']),
					'theme' => $theme,
					'scheme_key' => $key,
					'names' => $names,
					'routes' => $routes,
					'modules' => $modules,
				));
			} elseif ($entry['action'] === 'update') {
				$this->repository->updateLayout((int)$entry['id'], array(
					'name' => self::label($entry['layout']['name'], (string)$plan['default_language_code']),
					'names' => $this->layoutNames($entry['layout'], $plan['language_ids']),
					'routes' => $routes,
					'modules' => $modules,
				));
			} elseif ($entry['action'] === 'adopt') {
				// Keep whatever the store already had; only add this store's
				// missing bindings (never remove an existing one).
				$existing = array();

				foreach ($this->repository->layoutRoutes((int)$entry['id']) as $row) {
					if ((int)$row['store_id'] === $store_id) {
						$existing[] = (string)$row['route'];
					}
				}

				$missing = array_values(array_diff($entry['layout']['routes'], $existing));

				if ($missing !== array()) {
					$this->repository->saveRoutes((int)$entry['id'], $store_id, array_merge($existing, $missing));
				}

				// The snapshot must describe what the store holds *after* the
				// adoption, otherwise the next run sees our own binding as an
				// operator edit and refuses to touch the layout again.
				$routes = array();

				foreach (array_merge($existing, $missing) as $route) {
					$routes[] = (string)$route;
				}

				sort($routes);

				$entry['state']['routes'] = $routes;
			}

			$entry['resolved_modules'] = $modules;
		}

		unset($entry);

		foreach ($plan['removed_layouts'] as $key => $entry) {
			if ($entry['action'] !== 'delete') {
				continue;
			}

			$this->repository->deleteRoutes((int)$entry['id'], $store_id);

			if ($this->repository->routeStores((int)$entry['id']) === array()) {
				$this->repository->deleteLayout((int)$entry['id']);
			}
		}

		foreach ($plan['removed_instances'] as $key => $entry) {
			if ($entry['action'] === 'delete' && (int)$entry['id'] > 0) {
				$this->repository->deleteModule((int)$entry['id']);
			}
		}

		$this->repository->saveApplied($store_id, $theme, self::SCHEME_KEY, $plan['revision'], $this->snapshot($plan, $instance_ids));
	}

	/**
	 * Snapshot the next apply diffs against.
	 *
	 * Stores the *written* state (logical instance keys, language-keyed names),
	 * so "did the operator touch it?" is a plain array comparison.
	 *
	 * @param array<string, mixed> $plan
	 * @param array<int, int>      $instance_ids
	 *
	 * @return array<string, mixed>
	 */
	private function snapshot(array $plan, array $instance_ids): array {
		$layouts = array();

		foreach ($plan['layouts'] as $key => $entry) {
			$layouts[$key] = array(
				'id' => (int)$entry['id'],
				'label' => $entry['label'],
				'state' => $entry['state'],
			);
		}

		$instances = array();

		foreach ($plan['instances'] as $key => $entry) {
			if (!isset($instance_ids[$key])) {
				continue;
			}

			$instances[$key] = array(
				'id' => (int)$instance_ids[$key],
				'code' => $entry['code'],
				'label' => $entry['label'],
				'state' => $entry['state'],
			);
		}

		foreach ($plan['removed_instances'] as $key => $entry) {
			if ($entry['action'] === 'keep') {
				$instances[$key] = array(
					'id' => (int)$entry['id'],
					'code' => $entry['code'],
					'label' => $entry['label'],
					'state' => $entry['state'],
				);
			}
		}

		$banners = array();

		foreach ($plan['banners'] as $key => $banner) {
			if ($banner['id'] !== null) {
				$banners[$key] = array('id' => (int)$banner['id']);
			}
		}

		return array(
			'revision' => $plan['revision'],
			'document' => $plan['document'],
			'layouts' => $layouts,
			'instances' => $instances,
			'banners' => $banners,
		);
	}

	/**
	 * Final `layout_module.code` values: instances carry `code.<module_id>`.
	 *
	 * @param array<int, array<string, mixed>> $modules
	 * @param array<int, int>                  $instance_ids
	 *
	 * @return array<int, array{code: string, position: string, sort_order: int}>
	 */
	private function resolveModuleCodes(array $modules, array $instance_ids): array {
		$resolved = array();

		foreach ($modules as $module) {
			if ($module['instance'] !== null) {
				$key = (string)$module['instance'];

				if (!isset($instance_ids[$key])) {
					continue;
				}

				$code = $module['code'] . '.' . $instance_ids[$key];
			} else {
				$code = (string)$module['code'];
			}

			$resolved[] = array(
				'code' => $code,
				'position' => (string)$module['position'],
				'sort_order' => (int)$module['sort'],
			);
		}

		return $resolved;
	}

	/**
	 * Route rows an update writes: this store's document routes plus the other
	 * stores' existing bindings (layouts are shared, route rows are per store).
	 *
	 * @param array<string, mixed> $entry
	 *
	 * @return array<int, array{store_id: int, route: string}>
	 */
	private function layoutRoutesFor(int $store_id, array $entry): array {
		$routes = array();

		if ($entry['id'] !== null && (int)$entry['id'] > 0) {
			foreach ($this->repository->layoutRoutes((int)$entry['id']) as $row) {
				if ((int)$row['store_id'] !== $store_id) {
					$routes[] = array('store_id' => (int)$row['store_id'], 'route' => (string)$row['route']);
				}
			}
		}

		foreach ($entry['layout']['routes'] as $route) {
			$routes[] = array('store_id' => $store_id, 'route' => (string)$route);
		}

		return $routes;
	}

	/**
	 * Current state of a layout in the same logical shape as the document.
	 *
	 * `layout_module.code` is `code.<module_id>` for an instance; the snapshot
	 * mapping translates it back to the instance key, so an operator-added
	 * instance (unknown id) stays visible as a difference.
	 *
	 * @param array<int, string> $inverse instance id => key
	 *
	 * @return array<string, mixed>
	 */
	private function currentLayoutState(int $layout_id, int $store_id, array $inverse): array {
		$routes = array();

		foreach ($this->repository->layoutRoutes($layout_id) as $row) {
			if ((int)$row['store_id'] === $store_id) {
				$routes[] = (string)$row['route'];
			}
		}

		sort($routes);

		$modules = array();

		foreach ($this->repository->layoutModules($layout_id) as $row) {
			$code = (string)$row['code'];
			$instance = null;
			$base = $code;

			$dot = strrpos($code, '.');

			if ($dot !== false) {
				$id = (int)substr($code, $dot + 1);
				$base = substr($code, 0, $dot);

				if (isset($inverse[$id])) {
					$instance = $inverse[$id];
				}
			}

			$modules[] = array(
				'code' => $instance === null ? $code : $base,
				'instance' => $instance,
				'position' => (string)$row['position'],
				'sort' => (int)$row['sort_order'],
			);
		}

		return array(
			'routes' => $routes,
			'modules' => $modules,
			'names' => $this->repository->layoutNames($layout_id),
		);
	}

	/**
	 * The state the document describes (logical instance keys, language ids).
	 *
	 * @param array<string, mixed>             $layout
	 * @param array<int, array<string, mixed>> $modules
	 * @param array<int, string>               $language_ids
	 *
	 * @return array<string, mixed>
	 */
	private function nextLayoutState(array $layout, array $modules, array $language_ids, int $layout_id): array {
		$routes = array();

		foreach ($layout['routes'] as $route) {
			$routes[] = (string)$route;
		}

		sort($routes);

		$logical = array();

		foreach ($modules as $module) {
			$logical[] = array(
				'code' => (string)$module['code'],
				'instance' => $module['instance'],
				'position' => (string)$module['position'],
				'sort' => (int)$module['sort'],
			);
		}

		$names = $this->layoutNames($layout, $language_ids);

		// Compare against what the store would hold: an unchanged layout keeps
		// its descriptions for languages the document does not mention.
		if ($layout_id > 0) {
			foreach ($this->repository->layoutNames($layout_id) as $language_id => $name) {
				if (!isset($names[$language_id])) {
					$names[$language_id] = (string)$name;
				}
			}
		}

		ksort($names);

		return array(
			'routes' => $routes,
			'modules' => $logical,
			'names' => $names,
		);
	}

	/**
	 * Layout descriptions mapped to language ids (unknown codes are dropped).
	 *
	 * @param array<string, mixed> $layout
	 * @param array<string, int>   $language_ids
	 *
	 * @return array<int, string>
	 */
	private function layoutNames(array $layout, array $language_ids): array {
		$names = array();

		foreach ($layout['name'] as $code => $text) {
			if (isset($language_ids[$code])) {
				$names[(int)$language_ids[$code]] = (string)$text;
			}
		}

		ksort($names);

		return $names;
	}

	/**
	 * Instance settings in the shape `oc_module.setting` stores.
	 *
	 * Localized values arrive keyed by language *code* and are mapped to ids;
	 * `$banner:<key>` becomes the resolved id. Returns null when a referenced
	 * banner is unresolved (the module is then skipped, not half-written).
	 *
	 * @param array<string, mixed>          $instance
	 * @param array<string, int>            $language_ids
	 * @param array<string, int>            $banner_ids
	 * @param array<string, array<string, mixed>> $banners
	 *
	 * @return array<string, mixed>|null
	 */
	private function instanceData(array $instance, array $language_ids, int $default_language_id, array $banner_ids, array $banners): ?array {
		$names = array();

		foreach ($instance['name'] as $code => $text) {
			if (isset($language_ids[$code])) {
				$names[(int)$language_ids[$code]] = (string)$text;
			}
		}

		ksort($names);

		$name = $names[$default_language_id] ?? (string)reset($names);

		$data = array(
			'name' => $name,
			'name_translation' => $names,
		);

		foreach ($instance['setting'] as $key => $value) {
			$banner = self::bannerReference($value);

			if ($banner !== null) {
				if (!isset($banner_ids[$banner])) {
					return null;
				}

				$data[$key] = (string)$banner_ids[$banner];

				continue;
			}

			$data[$key] = self::mapLanguageKeys($value, $language_ids);
		}

		if (!isset($data['status'])) {
			// The storefront renders an instance only when its status is truthy.
			$data['status'] = '1';
		}

		return $data;
	}

	/**
	 * Resolves the document's banner keys: manual binding, previous binding,
	 * then a localized name match. Never creates a banner.
	 *
	 * @param array<string, mixed>      $document
	 * @param array<string, mixed>|null $applied
	 * @param array<string, mixed>      $options
	 *
	 * @return array{banners: array<string, array<string, mixed>>, unresolved: array<string, array<string, mixed>>}
	 */
	private function resolveBanners(array $document, ?array $applied, array $options, string $default_language_code): array {
		$manual = array();
		$previous = array();

		if (isset($options['banners']) && is_array($options['banners'])) {
			foreach ($options['banners'] as $key => $banner_id) {
				$banner_id = (int)$banner_id;

				if ($banner_id > 0) {
					$manual[(string)$key] = $banner_id;
				}
			}
		}

		if ($applied !== null && is_array($applied['snapshot'] ?? null) && is_array($applied['snapshot']['banners'] ?? null)) {
			foreach ($applied['snapshot']['banners'] as $key => $entry) {
				$previous[(string)$key] = (int)($entry['id'] ?? 0);
			}
		}

		$banners = array();
		$unresolved = array();

		foreach ($document['banners'] as $key => $banner) {
			$banner_id = null;

			foreach (array($manual[$key] ?? 0, $previous[$key] ?? 0) as $candidate) {
				if ($candidate > 0 && $this->repository->banner($candidate) !== null) {
					$banner_id = $candidate;
					break;
				}
			}

			if ($banner_id === null) {
				$matches = $this->repository->bannersByName(array_values($banner['name']));

				if ($matches !== array()) {
					$banner_id = (int)$matches[0];
				}
			}

			$entry = array(
				'id' => $banner_id,
				'name' => self::label($banner['name'], $default_language_code),
				'names' => $banner['name'],
				'required' => (bool)$banner['required'],
				'width' => (int)($banner['width'] ?? 0),
				'height' => (int)($banner['height'] ?? 0),
				'portrait_width' => (int)($banner['portrait_width'] ?? 0),
				'portrait_height' => (int)($banner['portrait_height'] ?? 0),
			);

			if ($banner_id === null) {
				$unresolved[$key] = $entry;
			}

			$banners[$key] = $entry;
		}

		return array('banners' => $banners, 'unresolved' => $unresolved);
	}

	/**
	 * @param array<string, mixed> $plan
	 * @param array<string, mixed> $result
	 *
	 * @return array<string, mixed>
	 */
	private function publicPlan(array $plan, array $result, int $store_id, string $theme, bool $applied = false): array {
		$layouts = array();
		$instances = array();
		$counts = array('layouts' => array(), 'instances' => array());

		foreach ($plan['layouts'] as $key => $entry) {
			$layouts[$key] = array(
				'action' => $entry['action'],
				'id' => $entry['id'],
				'label' => $entry['label'],
			);

			$counts['layouts'][$entry['action']] = ($counts['layouts'][$entry['action']] ?? 0) + 1;
		}

		foreach ($plan['removed_layouts'] as $key => $entry) {
			$layouts[$key] = array(
				'action' => $entry['action'],
				'id' => $entry['id'],
				'label' => $entry['label'],
			);

			$counts['layouts'][$entry['action']] = ($counts['layouts'][$entry['action']] ?? 0) + 1;
		}

		foreach ($plan['instances'] as $key => $entry) {
			$instances[$key] = array(
				'action' => $entry['action'],
				'id' => $entry['id'],
				'code' => $entry['code'],
				'label' => $entry['label'],
			);

			$counts['instances'][$entry['action']] = ($counts['instances'][$entry['action']] ?? 0) + 1;
		}

		foreach ($plan['removed_instances'] as $key => $entry) {
			$instances[$key] = array(
				'action' => $entry['action'],
				'id' => $entry['id'],
				'code' => $entry['code'] ?? '',
				'label' => $key,
			);

			$counts['instances'][$entry['action']] = ($counts['instances'][$entry['action']] ?? 0) + 1;
		}

		return array(
			'ok' => true,
			'errors' => array(),
			'warnings' => array_values($plan['warnings']),
			'theme' => $theme,
			'store_id' => $store_id,
			'revision' => $plan['revision'],
			'applied' => $applied,
			'layouts' => $layouts,
			'instances' => $instances,
			'banners' => $plan['banners'],
			'unresolved' => $plan['unresolved'],
			'skipped' => $plan['skipped'],
			'counts' => $counts,
			'reset' => $plan['reset'],
		);
	}

	/**
	 * Localized setting values arrive keyed by language code; other arrays pass
	 * through untouched (module-specific shape, e.g. a features repeater).
	 *
	 * A localized map may mention languages this store does not have (`en-gb` in
	 * a scheme applied on a `uk-ua`/`ru-ua` store). Known installed codes are
	 * mapped to their ids and everything else is dropped; keys stay sorted by
	 * language id. When no string key matches an installed language the value is
	 * not a localized map (numeric language-id maps, repeaters, arbitrary
	 * associative settings) and is returned unchanged.
	 *
	 * @param mixed             $value
	 * @param array<string, int> $language_ids
	 *
	 * @return mixed
	 */
	private static function mapLanguageKeys($value, array $language_ids) {
		if (!is_array($value) || $value === array()) {
			return $value;
		}

		$mapped = array();
		$matched = false;

		foreach ($value as $key => $entry) {
			if (!is_string($key) || !isset($language_ids[$key])) {
				continue;
			}

			$matched = true;
			$mapped[(int)$language_ids[$key]] = $entry;
		}

		if (!$matched) {
			return $value;
		}

		ksort($mapped, SORT_NUMERIC);

		return $mapped;
	}

	/**
	 * Banner key of a `$banner:<key>` setting value, null for anything else.
	 *
	 * @param mixed $value
	 */
	private static function bannerReference($value): ?string {
		if (!is_string($value) || !str_starts_with($value, '$banner:')) {
			return null;
		}

		return substr($value, strlen('$banner:'));
	}

	/**
	 * Content hash that identifies one revision of the document.
	 *
	 * The document's `version` is the *format* version; the scheme's own revision
	 * is what the UI compares to say "an update is available".
	 *
	 * @param array<string, mixed> $document
	 */
	private static function revision(array $document): string {
		return substr(sha1((string)json_encode($document)), 0, 12);
	}

	/**
	 * Code of the store's default language (document names are keyed by code).
	 *
	 * @param array<string, mixed> $options
	 */
	private function defaultLanguageCode(array $options): string {
		$language_ids = $this->repository->languages();
		$default = $this->defaultLanguageId($language_ids, $options);
		$code = array_search($default, $language_ids, true);

		return $code === false ? '' : (string)$code;
	}

	/**
	 * @param array<string, int>   $language_ids
	 * @param array<string, mixed> $options
	 */
	private function defaultLanguageId(array $language_ids, array $options): int {
		$configured = (int)($options['default_language_id'] ?? 0);

		if ($configured > 0 && in_array($configured, array_map('intval', array_values($language_ids)), true)) {
			return $configured;
		}

		$first = reset($language_ids);

		return $first === false ? 0 : (int)$first;
	}

	/**
	 * @param array<string, mixed> $options
	 */
	private static function theme(string $file, array $options): string {
		if (isset($options['theme']) && is_string($options['theme']) && $options['theme'] !== '') {
			return $options['theme'];
		}

		return basename(dirname($file));
	}

	/**
	 * @param array<string, mixed> $options
	 *
	 * @return array<int, string>
	 */
	private function listOption(array $options, string $name): array {
		if (!isset($options[$name]) || !is_array($options[$name])) {
			return array();
		}

		$list = array();

		foreach ($options[$name] as $entry) {
			if (is_string($entry) && $entry !== '') {
				$list[] = $entry;
			}
		}

		return array_values(array_unique($list));
	}

	/**
	 * Label in the store's default language (first available fallback).
	 *
	 * @param array<string, string> $names language code => text
	 */
	private static function label(array $names, string $default_language_code): string {
		if ($names === array()) {
			return '';
		}

		if ($default_language_code !== '' && isset($names[$default_language_code])) {
			return (string)$names[$default_language_code];
		}

		return (string)reset($names);
	}

	/**
	 * @param array<string, mixed> $document
	 */
	private function instanceCount(array $document): int {
		$count = 0;

		foreach ($document['layout'] as $layout) {
			foreach ($layout['modules'] as $module) {
				if ($module['instance'] !== null) {
					$count++;
				}
			}
		}

		return $count;
	}
}
