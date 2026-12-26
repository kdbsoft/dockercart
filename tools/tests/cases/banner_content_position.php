<?php
/**
 * Banner content position — the admin radio group must reflect the saved value.
 *
 * The controller builds its own slide array for the form and used to omit
 * `content_position`, so no radio was ever checked and the segmented control
 * looked like nothing was selected. The shared radio styling also owns the
 * group; the stale module-local block must stay removed.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

return [
	'content position: controller passes the normalised position to the form' => static function (): void {
		$controller = (string)file_get_contents(UPLOAD_DIR . '/admin/controller/design/banner.php');

		Assert::contains("array('left', 'center', 'right')", $controller, 'unknown values fall back to left');
		Assert::contains("'content_position'   => \$content_position,", $controller, 'getForm passes content_position to the template');
	},

	'content position: model normalises empty/unknown values to left' => static function (): void {
		$model = (string)file_get_contents(UPLOAD_DIR . '/admin/model/design/banner.php');

		Assert::contains("in_array(\$banner_image['content_position'], array('left', 'center', 'right'), true)", $model, 'getBannerImages only returns known positions');
	},

	'content position: radios reflect the saved value in both slide paths' => static function (): void {
		$form = (string)file_get_contents(UPLOAD_DIR . '/admin/view/template/design/banner_form.twig');

		foreach (array('left', 'center', 'right') as $value) {
			Assert::contains("value=\"{$value}\" {% if banner_image.content_position == '{$value}' %}checked{% endif %}", $form, 'static slide ' . $value);
		}

		Assert::contains("value=\"left\" checked /><i data-lucide=\"align-start-vertical\"", $form, 'addSlide defaults to left');
	},

	'content position: shared segmented-control CSS owns the group' => static function (): void {
		$form = (string)file_get_contents(UPLOAD_DIR . '/admin/view/template/design/banner_form.twig');
		$shared = (string)file_get_contents(UPLOAD_DIR . '/admin/view/stylesheet/dockercart_dcx_ui.css');

		Assert::notContains('    .position-radio-group {', $form, 'no conflicting module-local group CSS');
		Assert::notContains('.position-radio-group input[type="radio"] { display: none; }', $form, 'shared CSS hides the native input without display:none');
		Assert::contains('body .position-radio-group > label:has(> input[type="radio"]:checked)', $shared, 'shared CSS highlights the checked segment');
	},
];
