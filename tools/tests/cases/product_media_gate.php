<?php
/**
 * Product media tiles and modals are gated on the resolved file URL.
 *
 * `buildMediaBlock()` only fills `model_3d_url` / `image_360_url` when the file
 * exists under `image/` (`is_file()`), while `model_3d` / `image_360` carry the
 * raw `oc_product` value. Gating the template on the raw column renders a dead
 * "3D" (or "360°") tile whose modal opens empty — the GLB and spin images live
 * in the gitignored image library, so a store that loses a file sees a blank
 * white viewer instead of a missing feature. The URL is the only reliable gate.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

const PRODUCT_MEDIA_TEMPLATE = '/upload/catalog/view/theme/dockercart/template/product/product.twig';

return [
	'product media: the 3D tile and modal wait for a resolved model file' => static function (): void {
		$template = (string)file_get_contents(REPO_ROOT . PRODUCT_MEDIA_TEMPLATE);

		Assert::contains(
			'or model_3d_url or (video_type and video_url)',
			$template,
			'the thumbnail strip must not render for a missing model file'
		);

		Assert::true(
			(bool)preg_match('/\{% if model_3d_url %\}\s*\n\s*<button type="button" class="dc-thumb dc-thumb-media/', $template),
			'the 3D tile must be gated on model_3d_url'
		);

		Assert::contains(
			"<!-- 3D Model Modal -->\n      {% if model_3d_url %}",
			$template,
			'the 3D modal (and its import map) must be gated on model_3d_url'
		);

		Assert::false(
			(bool)preg_match('/\{% if model_3d %\}/', $template),
			'the raw oc_product.model_3d column must not gate a viewer'
		);
	},

	'product media: the 360° tile keeps the same URL gate' => static function (): void {
		$template = (string)file_get_contents(REPO_ROOT . PRODUCT_MEDIA_TEMPLATE);

		Assert::contains('{% if image_360_enabled and image_360_url %}', $template, '360° tile gate');
		Assert::false(
			(bool)preg_match('/\{% if image_360 %\}/', $template),
			'the raw oc_product.image_360 column must not gate the viewer'
		);
	},
];
