<?php
/**
 * DockerCart theme page scheme — storage ports.
 *
 * `Dockercart\Theme\Importer` decides *what* changes (create/update/keep/delete
 * per layout, module instance and route). It never touches a table: everything
 * it needs from the store is behind this interface.
 *
 * Two implementations exist:
 *   - `ModelDesignThemeScheme` (upload/admin/model/design/theme_scheme.php) —
 *     the admin adapter; it composes the existing `design/layout` and
 *     `setting/module` models, so the cache prefixes stay invalidated by the
 *     models that own those tables;
 *   - an in-memory fake in the test suite, which is what makes idempotency and
 *     the 3-way merge testable without a database.
 *
 * @package    DockerCart
 * @subpackage Theme
 */

declare(strict_types=1);

namespace Dockercart\Theme;

interface Repository {
	/**
	 * Language code => language id, in store order.
	 *
	 * @return array<string, int>
	 */
	public function languages(): array;

	/**
	 * Module codes that can be rendered (installed extensions).
	 *
	 * @return array<int, string>
	 */
	public function installedModules(): array;

	/**
	 * Store ids the scheme can be applied to, `0` (default) first.
	 *
	 * @return array<int, int>
	 */
	public function stores(): array;

	/**
	 * Layout a theme's scheme owns under a key (`theme` + `scheme_key`).
	 *
	 * @return array<string, mixed>|null
	 */
	public function layoutByScheme(string $theme, string $scheme_key): ?array;

	/**
	 * Layouts of one theme no scheme owns yet (`scheme_key = ''`).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function unclaimedLayouts(string $theme): array;

	/**
	 * Module instances of one theme no scheme owns yet
	 * (`scheme_theme = $theme`, `scheme_key = ''`), with decoded `setting`.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function unclaimedModules(string $theme): array;

	/**
	 * Assigns a scheme identity to an existing unclaimed layout (adoption).
	 */
	public function claimLayout(int $layout_id, string $scheme_key): void;

	/**
	 * Assigns a scheme identity to an existing unclaimed module instance.
	 */
	public function claimModule(int $module_id, string $scheme_key): void;

	/**
	 * Every route row of a layout, all stores.
	 *
	 * @return array<int, array{store_id: int, route: string}>
	 */
	public function layoutRoutes(int $layout_id): array;

	/**
	 * Assigned modules of a layout, in render order.
	 *
	 * @return array<int, array{code: string, position: string, sort_order: int}>
	 */
	public function layoutModules(int $layout_id): array;

	/**
	 * Layout descriptions: language id => name.
	 *
	 * @return array<int, string>
	 */
	public function layoutNames(int $layout_id): array;

	/**
	 * Creates a layout with its descriptions, route rows and module rows.
	 *
	 * @param array{
	 *   name: string,
	 *   theme: string,
	 *   scheme_key: string,
	 *   names: array<int, string>,
	 *   routes: array<int, array{store_id: int, route: string}>,
	 *   modules: array<int, array{code: string, position: string, sort_order: int}>
	 * } $data
	 */
	public function createLayout(array $data): int;

	/**
	 * Rewrites a layout's descriptions, route rows and module rows.
	 *
	 * @param array{
	 *   name: string,
	 *   names: array<int, string>,
	 *   routes: array<int, array{store_id: int, route: string}>,
	 *   modules: array<int, array{code: string, position: string, sort_order: int}>
	 * } $data
	 */
	public function updateLayout(int $layout_id, array $data): void;

	public function deleteLayout(int $layout_id): void;

	/**
	 * Replaces one store's route rows of a layout (other stores untouched).
	 *
	 * @param array<int, string> $routes
	 */
	public function saveRoutes(int $layout_id, int $store_id, array $routes): void;

	public function deleteRoutes(int $layout_id, int $store_id): void;

	/**
	 * Store ids the layout is bound to.
	 *
	 * @return array<int, int>
	 */
	public function routeStores(int $layout_id): array;

	/**
	 * Module instance a scheme owns under a key, with decoded `setting`.
	 *
	 * @return array<string, mixed>|null
	 */
	public function moduleByScheme(string $theme, string $scheme_key): ?array;

	/**
	 * Every instance this theme's scheme owns: module id => scheme key.
	 *
	 * Authoritative inverse of the identity lookup — the snapshot of one store
	 * only knows the instances *that store* applied.
	 *
	 * @return array<int, string>
	 */
	public function schemeInstances(string $theme): array;

	/**
	 * One instance row with decoded `setting`.
	 *
	 * @return array<string, mixed>|null
	 */
	public function module(int $module_id): ?array;

	/**
	 * @param array<string, mixed> $data name + name_translation + settings
	 */
	public function createModule(string $code, array $data, string $theme, string $scheme_key): int;

	/**
	 * Rewrites an instance's name and setting; the scheme identity is kept.
	 *
	 * @param array<string, mixed> $data
	 */
	public function updateModule(int $module_id, array $data): void;

	/**
	 * Deletes an instance and its `layout_module` rows (existing model).
	 */
	public function deleteModule(int $module_id): void;

	/**
	 * One banner row (id + raw name), null when it no longer exists.
	 *
	 * @return array<string, mixed>|null
	 */
	public function banner(int $banner_id): ?array;

	/**
	 * Banner ids whose localized name matches one of the given names
	 * (case-insensitive, trimmed, any installed language), lowest id first.
	 *
	 * @param array<int, string> $names
	 *
	 * @return array<int, int>
	 */
	public function bannersByName(array $names): array;

	/**
	 * Applied scheme row of a store: version, applied_at and the decoded
	 * snapshot (`document`, `layouts`, `instances`, `banners`).
	 *
	 * @return array<string, mixed>|null
	 */
	public function applied(int $store_id, string $theme, string $scheme_key): ?array;

	/**
	 * @param array<string, mixed> $snapshot
	 */
	public function saveApplied(int $store_id, string $theme, string $scheme_key, string $version, array $snapshot): void;

	public function deleteApplied(int $store_id, string $theme, string $scheme_key): void;

	/**
	 * Transaction control. The importer owns the boundaries; the repository
	 * executes them, because only it knows the connection.
	 */
	public function begin(): void;

	public function commit(): void;

	public function rollback(): void;
}
