<?php
/**
 * Theme page scheme — settings panel, embedding and overview wiring.
 *
 * The panel lives in the theme settings page (its actions post back to the
 * theme controller), is rendered by `design/theme_scheme/panel`, and has its
 * own locale file so it never overwrites the theme's own language keys.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

/**
 * @return array<int, string>
 */
function theme_scheme_panel_keys(string $source): array {
	preg_match_all('/panel_[a-z0-9_]+/', $source, $matches);

	return array_values(array_unique($matches[0]));
}

return array(
	'theme scheme panel: the template and controller keys exist in all three locales' => static function (): void {
		$sources = array(
			(string)file_get_contents(UPLOAD_DIR . '/admin/view/template/design/theme_scheme_panel.twig'),
			(string)file_get_contents(UPLOAD_DIR . '/admin/controller/design/theme_scheme.php'),
			(string)file_get_contents(UPLOAD_DIR . '/admin/model/design/theme_scheme.php'),
		);

		$used = array();

		foreach ($sources as $source) {
			foreach (theme_scheme_panel_keys($source) as $key) {
				if ($key === 'panel_' || str_ends_with($key, '_')) {
					continue;
				}

				// Template variables (not translated labels).
				if (in_array($key, array('panel_action', 'panel_download', 'panel_success', 'panel_error', 'panel_report'), true)) {
					continue;
				}

				$used[$key] = true;
			}
		}

		// Dynamic prefixes resolve to concrete keys.
		foreach (array('theme', 'store') as $source) {
			$used['panel_source_' . $source] = true;
		}

		foreach (array('create', 'update', 'adopt', 'unchanged', 'keep', 'delete', 'unbind') as $action) {
			$used['panel_action_' . $action] = true;
		}

		foreach (array('module_not_installed', 'missing_banner', 'local_changes', 'still_placed') as $reason) {
			$used['panel_reason_' . $reason] = true;
		}

		Assert::true($used !== array(), 'panel keys are referenced');

		$locales = array('en-gb', 'ru-ua', 'uk-ua');
		$reference = null;

		foreach ($locales as $locale) {
			$file = UPLOAD_DIR . '/admin/language/' . $locale . '/design/theme_scheme_panel.php';

			Assert::true(is_file($file), $locale . ' panel language file exists');

			$source = (string)file_get_contents($file);

			foreach (array_keys($used) as $key) {
				Assert::contains('$_[' . "'" . $key . "'" . ']', $source, $locale . ' defines ' . $key);
			}

			preg_match_all('/\\$_\\[\'(panel_[a-z0-9_]+)\'\\]/', $source, $matches);
			$defined = $matches[1];
			sort($defined);

			if ($reference === null) {
				$reference = $defined;
			} else {
				Assert::same($reference, $defined, $locale . ' defines the same panel keys as en-gb');
			}
		}
	},

	'theme scheme panel: the renderer and model expose every action' => static function (): void {
		$controller = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/design/theme_scheme.php');
		$model = (string)file_get_contents(UPLOAD_DIR . '/admin/model/design/theme_scheme.php');

		Assert::contains('public function panel(array $args = array()): string', $controller, 'panel renderer action');
		Assert::contains("load->view('design/theme_scheme_panel'", $controller, 'panel template rendered');
		Assert::contains('new \\Dockercart\\Theme\\Importer($repository)', $controller, 'panel preview uses the importer');

		foreach (array('build', 'download', 'upload', 'preview', 'apply', 'revert') as $action) {
			Assert::contains("case '" . $action . "':", $model, 'panelAction handles ' . $action);
		}

		Assert::contains('public function exportDocument(string $directory, int $store_id): array', $model, 'exportDocument exists');
		Assert::contains('public function saveSchemeDocument(string $directory, string $raw): array', $model, 'saveSchemeDocument exists');
		Assert::contains('public function applyForTheme(string $code, int $store_id, bool $activation, bool $updated = false): array', $model, 'applyForTheme exists');
		Assert::contains('public function installedThemeCode(string $directory, int $store_id): string', $model, 'installedThemeCode exists');
		Assert::contains('public function panelAction(string $action, string $directory, int $store_id, array $post = array(), array $files = array()): array', $model, 'panelAction exists');

		// Validation, size limit, atomic write and the download fallback.
		Assert::contains('Scheme::validate($data, $this->validationContext($directory))', $model, 'upload/build validate before writing');
		Assert::contains('2 * 1024 * 1024', $model, 'upload size limit');
		Assert::contains('is_uploaded_file($tmp)', $model, 'upload checks is_uploaded_file');
		Assert::contains("rename(\$tmp, \$path)", $model, 'atomic rename');
		Assert::contains("\$path . '.tmp'", $model, 'temporary file next to scheme.json');
		Assert::contains('use Download to save the file manually', $model, 'read-only directory offers Download');

		// Banner references are always keys.
		Assert::contains("'\$banner:'", (string)file_get_contents(UPLOAD_DIR . '/system/library/dockercart/theme/exporter.php'), 'exporter keys banners');
	},

	'theme scheme panel: the theme page handles panel actions before saving settings' => static function (): void {
		$controller = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/extension/theme/dockercart.php');
		$template = (string)file_get_contents(UPLOAD_DIR . '/admin/view/template/extension/theme/dockercart.twig');

		$index = substr($controller, (int)strpos($controller, 'public function index()'));
		$action = strpos($index, "theme_scheme_action");
		$edit = strpos($index, "editSetting('theme_dockercart'");

		Assert::true($action !== false, 'panel action detected');
		Assert::true($edit !== false, 'settings save still calls editSetting');
		Assert::true($action < $edit, 'panel action is intercepted before the settings save');

		Assert::contains("hasPermission('modify', 'extension/theme/dockercart')", $index, 'panel actions require the theme modify permission');
		Assert::contains("panelAction(\$panel_action, \$directory, \$store_id", $index, 'panel actions go through panelAction()');
		Assert::contains("theme_scheme_panel_success", $index, 'panel flashes success');
		Assert::contains("theme_scheme_panel_error", $index, 'panel flashes errors');
		Assert::contains("Content-Disposition: attachment", $index, 'download streams a file');
		Assert::contains("theme_scheme_preview=1", $index, 'preview redirects with a PRG flag');

		Assert::contains("load->controller('design/theme_scheme/panel'", $controller, 'panel rendered via load->controller');
		Assert::contains("'preview' => !empty(\$this->request->get['theme_scheme_preview'])", $controller, 'preview flag passed to the panel');

		$form_end = strpos($template, '</form>');
		$panel = strpos($template, '{{ theme_scheme_panel }}');

		Assert::true($form_end !== false && $panel !== false && $panel > $form_end, 'panel is placed after the settings form');
	},

	'theme scheme panel: the read-only overview is gone, preview fallback stays, panel is styled' => static function (): void {
		$controller = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/design/theme_scheme.php');
		$model = (string)file_get_contents(UPLOAD_DIR . '/admin/model/design/theme_scheme.php');
		$preview = (string)file_get_contents(UPLOAD_DIR . '/admin/view/template/design/theme_scheme_preview.twig');
		$panel = (string)file_get_contents(UPLOAD_DIR . '/admin/view/template/design/theme_scheme_panel.twig');
		$layout_list = (string)file_get_contents(UPLOAD_DIR . '/admin/view/template/design/layout_list.twig');

		Assert::false(is_file(UPLOAD_DIR . '/admin/view/template/design/theme_scheme_list.twig'), 'read-only overview template removed');
		Assert::notContains('theme_scheme', $layout_list, 'Layouts page has no link to the overview anymore');
		Assert::contains('public function index()', $controller, 'old overview URL still redirects');
		Assert::contains("design/layout", $controller, 'old overview URL redirects to Layouts');

		Assert::contains('public function installedThemeCode(string $directory, int $store_id): string', $model, 'theme directory -> installed code mapping kept for preview');
		Assert::contains("\$data['manage']", $controller, 'preview builds the manage link');
		Assert::contains('button_manage', $preview, 'preview links back to the theme settings');
		Assert::contains('action="{{ revert }}"', $preview, 'preview keeps revert as a fallback action');
		Assert::contains('help_fallback', $preview, 'preview renders the fallback hint');
		Assert::contains('$data[\'revert\']', $controller, 'preview controller provides the revert URL');
		Assert::contains('$data[\'manage\']', $controller, 'preview controller provides the manage URL');

		Assert::true(is_file(UPLOAD_DIR . '/admin/view/stylesheet/dockercart_theme_scheme.css'), 'panel stylesheet exists');
		Assert::contains("addStyle('view/stylesheet/dockercart_theme_scheme.css')", $controller, 'panel loads its stylesheet');
		Assert::contains('class="dc-theme-scheme"', $panel, 'panel uses the scoped style wrapper');

		Assert::true(is_file(UPLOAD_DIR . '/admin/view/javascript/dockercart_theme_scheme.js'), 'panel scroll script exists');
		Assert::contains("addScript('view/javascript/dockercart_theme_scheme.js')", $controller, 'panel loads its scroll script');
		$script = (string)file_get_contents(UPLOAD_DIR . '/admin/view/javascript/dockercart_theme_scheme.js');
		Assert::contains('sessionStorage', $script, 'scroll position is remembered across redirects');
		Assert::contains('window.scrollTo', $script, 'scroll position is restored');
		Assert::contains('.dc-theme-scheme, .theme-scheme-preview', $script, 'only scheme forms remember scroll');
		$css = (string)file_get_contents(UPLOAD_DIR . '/admin/view/stylesheet/dockercart_theme_scheme.css');
		Assert::notContains('height: 30px', $css, 'banner selects keep the standard form-control height');
	},

	'theme scheme panel: revert accepts the auto-apply undo link' => static function (): void {
		$source = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/design/theme_scheme.php');
		$start = strpos($source, 'public function revert()');
		$end = strpos($source, 'public function banner()');

		Assert::true($start !== false && $end !== false && $end > $start, 'revert method located');
		$method = substr($source, (int)$start, (int)$end - (int)$start);

		Assert::notContains("REQUEST_METHOD'] !== 'POST'", $method, 'revert no longer refuses GET');
		Assert::contains("hasPermission('modify', 'design/theme_scheme')", $method, 'revert is still permission-gated');
		Assert::contains("\$importer->revert(\$theme, \$store_id)", $method, 'revert reverts the store');
	},
);
