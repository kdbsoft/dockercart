<?php
/**
 * Theme page scheme — activation policy and lifecycle hooks.
 *
 * `Dockercart\Theme\Activation::shouldApply()` is a truth table; the rest pins
 * the wiring that runs it: the hooks call `applyForTheme()` after and around
 * settings saves (never blocking the save), and the checkbox flag gates the
 * automatic path while manual panel actions stay available.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Theme\Activation;

return array(
	'scheme lifecycle: shouldApply follows the activation/update truth table' => static function (): void {
		$invalid = array('ok' => false);
		$fresh = array('ok' => true, 'applied' => null, 'up_to_date' => false);
		$stale = array('ok' => true, 'applied' => array('version' => 'old'), 'up_to_date' => false);
		$current = array('ok' => true, 'applied' => array('version' => 'new'), 'up_to_date' => true);

		// no / invalid document → never.
		Assert::false(Activation::shouldApply($invalid, true, true), 'invalid never applies');
		Assert::false(Activation::shouldApply(array('ok' => false, 'applied' => null, 'up_to_date' => false), true, true), 'missing file never applies');

		// up to date → never.
		Assert::false(Activation::shouldApply($current, true, true), 'up to date never applies');

		// valid, never applied → only on activation.
		Assert::true(Activation::shouldApply($fresh, true, false), 'fresh applies on activation');
		Assert::true(Activation::shouldApply($fresh, true, true), 'fresh applies on activation + update');
		Assert::false(Activation::shouldApply($fresh, false, true), 'fresh does not apply on a package update alone');
		Assert::false(Activation::shouldApply($fresh, false, false), 'fresh does not apply on a plain settings save');

		// valid, stale → activation or package update.
		Assert::true(Activation::shouldApply($stale, true, false), 'stale applies on activation');
		Assert::true(Activation::shouldApply($stale, false, true), 'stale applies on package update');
		Assert::true(Activation::shouldApply($stale, true, true), 'stale applies on both');
		Assert::false(Activation::shouldApply($stale, false, false), 'stale stays alone on a plain settings save');
	},

	'scheme lifecycle: the activation rule lives in the theme library' => static function (): void {
		$file = UPLOAD_DIR . '/system/library/dockercart/theme/activation.php';

		Assert::true(is_file($file), 'activation.php exists');
		Assert::contains('public static function shouldApply(array $state, bool $activated, bool $updated = false): bool', (string)file_get_contents($file), 'documented signature');
	},

	'scheme lifecycle: settings controllers hook auto-apply after the save' => static function (): void {
		foreach (array('setting/setting.php', 'setting/store.php') as $controller) {
			$source = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/' . $controller);

			Assert::contains('applyForTheme(', $source, $controller . ' calls applyForTheme');
			Assert::contains('config_theme_scheme_auto', $source, $controller . ' normalizes the auto checkbox');

			// The hook runs after the settings were written.
			$save = strpos($source, "updateSetting('config'");
			$apply = strpos($source, 'applyForTheme(');
			Assert::true($save !== false && $apply !== false && $apply > $save, $controller . ' applies after updateSetting');
		}

		$setting = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/setting/setting.php');
		Assert::contains("session->data['error_warning']", $setting, 'setting/setting reads the flash error');
		Assert::contains('unset($this->session->data[\'error_warning\'])', $setting, 'setting/setting consumes the flash error');

		$store = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/setting/store.php');
		Assert::contains('unset($this->session->data[\'error_warning\'])', $store, 'setting/store consumes the flash error');
	},

	'scheme lifecycle: a theme package update applies stale schemes after COMMIT' => static function (): void {
		$source = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/extension/store.php');

		$commit = strpos($source, '$this->db->query("COMMIT");', strpos($source, 'public function update()'));
		$theme = strpos($source, "=== 'theme'", (int)$commit);
		$apply = strpos($source, 'applyForTheme(', (int)$commit);

		Assert::true($commit !== false, 'update commits');
		Assert::true($theme !== false && $theme > $commit, 'theme packages are handled after COMMIT');
		Assert::true($apply !== false && $apply > $commit, 'applyForTheme runs after COMMIT');
		Assert::contains("applyForTheme(\$code, \$theme_store_id, false, true)", $source, 'update passes updated=true and activated=false');
		Assert::contains('sync_warning', $source, 'failures are reported via sync_warning');
	},

	'scheme lifecycle: the auto checkbox is rendered with a hidden zero' => static function (): void {
		foreach (array('setting/setting.twig', 'setting/store_form.twig') as $template) {
			$source = (string)file_get_contents(UPLOAD_DIR . '/admin/view/template/' . $template);

			Assert::contains('name="config_theme_scheme_auto" value="0"', $source, $template . ' has the hidden zero fallback');
			Assert::contains('type="checkbox" name="config_theme_scheme_auto" value="1"', $source, $template . ' has the checkbox');
			Assert::contains('entry_theme_scheme_auto', $source, $template . ' uses the entry label');
			Assert::contains('help_theme_scheme_auto', $source, $template . ' uses the help tooltip');
		}
	},
);
