<?php
/**
 * Smart hybrid resize planner + GD integration checks.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Image\Hybrid;

/**
 * Plan a common 300x300 square target from a 1600x1200 scene photo.
 *
 * @param float $focusX
 * @param float $focusY
 * @return array<string, mixed>
 */
function image_hybrid_scene_plan(float $focusX = 0.5, float $focusY = 0.5): array {
	return Hybrid::plan(
		1600,
		1200,
		300,
		300,
		0.0,
		0.58,
		0.30,
		2,
		array(255, 255, 255),
		false,
		$focusX,
		$focusY
	);
}

return [
	'hybrid: plain background is contained and padded with sampled colour' => static function (): void {
		$plan = Hybrid::plan(1600, 1200, 300, 300, 0.0, 0.98, 0.98, 4, array(248, 248, 248), false);

		Assert::same('contain', $plan['mode']);
		Assert::true(abs($plan['scale'] - 0.1875) < 0.0001, 'scale should fit 1600x1200 within 300x300');
		Assert::same(0, $plan['source_x']);
		Assert::same(0, $plan['source_y']);
		Assert::same(1600, $plan['source_width']);
		Assert::same(1200, $plan['source_height']);
		Assert::same(0, $plan['destination_x']);
		Assert::same(37, $plan['destination_y']);
		Assert::same(300, $plan['destination_width']);
		Assert::same(225, $plan['destination_height']);
		Assert::same(array(248, 248, 248, 0), $plan['background'], 'padding must reuse the sampled backdrop colour');
	},

	'hybrid: transparent cut-outs keep transparent padding' => static function (): void {
		$plan = Hybrid::plan(400, 400, 200, 200, 0.9, 0.0, 0.0, 0, array(255, 255, 255), true);

		Assert::same('contain', $plan['mode']);
		Assert::same(array(0, 0, 0, 127), $plan['background']);
	},

	'hybrid: small image is never upscaled or cropped' => static function (): void {
		$plan = Hybrid::plan(100, 60, 200, 200, 0.0, 0.1, 0.1, 0, array(255, 255, 255), false);

		Assert::same('contain', $plan['mode']);
		Assert::same(1.0, $plan['scale']);
		Assert::same(0, $plan['source_x']);
		Assert::same(0, $plan['source_y']);
		Assert::same(100, $plan['source_width']);
		Assert::same(60, $plan['source_height']);
		Assert::same(50, $plan['destination_x']);
		Assert::same(70, $plan['destination_y']);
		Assert::same(100, $plan['destination_width']);
		Assert::same(60, $plan['destination_height']);
		Assert::same(array(255, 255, 255, 0), $plan['background']);
	},

	'hybrid: small plain image keeps its sampled backdrop colour' => static function (): void {
		$plan = Hybrid::plan(100, 60, 200, 200, 0.0, 0.99, 0.99, 4, array(245, 245, 245), false);

		Assert::same('contain', $plan['mode']);
		Assert::same(1.0, $plan['scale']);
		Assert::same(array(245, 245, 245, 0), $plan['background']);
	},

	'hybrid: scene photo with moderate crop uses smart cover' => static function (): void {
		$plan = image_hybrid_scene_plan(0.5, 0.5);

		Assert::same('cover', $plan['mode']);
		Assert::true(abs($plan['scale'] - 0.25) < 0.0001);
		Assert::same(1200, $plan['source_width']);
		Assert::same(1200, $plan['source_height']);
		Assert::same(200, $plan['source_x'], 'centre focus should crop from the horizontal middle');
		Assert::same(0, $plan['source_y']);
		Assert::same(0, $plan['destination_x']);
		Assert::same(0, $plan['destination_y']);
		Assert::same(300, $plan['destination_width']);
		Assert::same(300, $plan['destination_height']);
	},

	'hybrid: cover crop follows the visual focus point' => static function (): void {
		$right = image_hybrid_scene_plan(0.8, 0.5);
		$left = image_hybrid_scene_plan(0.2, 0.5);

		Assert::same('cover', $right['mode']);
		Assert::same('cover', $left['mode']);
		Assert::same(400, $right['source_x'], 'right focus clamps to the right edge of the crop window');
		Assert::same(0, $left['source_x'], 'left focus clamps to the left edge of the crop window');
		Assert::true($right['source_x'] > $left['source_x'], 'focus shift must move the crop window');
	},

	'hybrid: aggressive scene crop falls back to contain' => static function (): void {
		// 16:9 -> 1:1 keeps only 56% of the area, below MIN_CROP_KEEP_RATIO.
		$plan = Hybrid::plan(1600, 900, 300, 300, 0.0, 0.58, 0.30, 2, array(255, 255, 255), false);

		Assert::same('contain', $plan['mode']);
		Assert::same(1600, $plan['source_width']);
		Assert::same(900, $plan['source_height']);
		Assert::same(0, $plan['source_x']);
		Assert::same(0, $plan['source_y']);
		Assert::same(300, $plan['destination_width']);
		Assert::same(169, $plan['destination_height']);
		Assert::same(65, $plan['destination_y']);
	},

	'hybrid: one undersized source side prevents upscaling' => static function (): void {
		$plan = Hybrid::plan(400, 200, 300, 300, 0.0, 0.1, 0.1, 0, array(255, 255, 255), false);

		Assert::same('contain', $plan['mode']);
		Assert::same(300, $plan['destination_width']);
		Assert::same(150, $plan['destination_height']);
		Assert::same(75, $plan['destination_y']);
	},

	'hybrid: crop keep ratio matches aspect change' => static function (): void {
		Assert::same(1.0, Hybrid::cropKeepRatio(1000, 1000, 200, 200));
		Assert::same(0.75, round(Hybrid::cropKeepRatio(1600, 1200, 300, 300), 4));
		Assert::same(0.5625, round(Hybrid::cropKeepRatio(1600, 900, 300, 300), 4));
	},

	'hybrid: models use the versioned cache suffix and Image delegates to the planner' => static function (): void {
		$catalog = repo_file('upload/catalog/model/tool/image.php');
		$admin = repo_file('upload/admin/model/tool/image.php');
		$image = repo_file('upload/system/library/image.php');

		Assert::contains("'-hybrid2'", $catalog, 'catalog model must invalidate old hybrid cache files');
		Assert::contains("'-hybrid2'", $admin, 'admin model must invalidate old hybrid cache files');
		Assert::contains('\\Dockercart\\Image\\Hybrid::plan(', $image, 'Image::resize() must use the smart planner');
		Assert::notContains('detectStrategy', $image, 'old border-average classifier must be gone');
	},

	'hybrid: banner and category hero slots use explicit cover' => static function (): void {
		$banner = repo_file('upload/catalog/controller/extension/module/banner.php');
		Assert::contains("resize(\$result['image'], \$landscape_width, \$setting['height'], 'cover')", $banner, 'banner module must crop its landscape slot instead of letting hybrid letterbox it');
		Assert::contains('BannerSizes::resizeWidth($setting)', $banner, 'banner module must size full-width images for the viewport');
		Assert::contains("convert(\$result['image_portrait'])", $banner, 'banner module keeps the portrait image proportions');
		Assert::notContains('BannerSizes::PORTRAIT_', $banner, 'banner module no longer crops portrait to a fixed 4:5 size');
		Assert::notContains("resize(\$result['image_portrait']", $banner, 'portrait image must not be force-cropped');

		$category = repo_file('upload/catalog/controller/product/category.php');
		Assert::contains("resize(\$category_info['background_image'], 1920, 400, 'cover')", $category, 'category hero must use cover');
		Assert::contains("resize(\$result['image'], 600, 900, 'cover')", $category, 'category banner card must use cover');
		Assert::contains("resize(\$result['image_portrait'], 600, 900, 'cover')", $category, 'category banner card portrait must use cover');
	},

	'hybrid: demo banner assets are sized for their slots' => static function (): void {
		$assets = [
			'upload/image/catalog/demo/demo-seed/banners/hp-products-3.jpg' => 280 / 400,
			'upload/image/catalog/demo/demo-seed/banners/electronics-collection.jpg' => 600 / 900,
			'upload/image/catalog/demo/demo-seed/banners/category-electronics-hero.jpg' => 1920 / 400,
		];

		foreach ($assets as $file => $ratio) {
			$path = REPO_ROOT . '/' . $file;
			$info = @getimagesize($path);

			Assert::true(is_array($info), $file . ' must exist as a valid image');
			$actual = $info[0] / $info[1];
			Assert::true(abs($actual - $ratio) < 0.01, $file . ' aspect ratio ' . round($actual, 3) . ' must match its slot ' . round($ratio, 3));
		}
	},

	'hybrid GD: small plain image is not upscaled and keeps matched padding' => static function (): void {
		if (!extension_loaded('gd')) {
			throw new SkippedTest('GD is not available');
		}

		require_once DIR_SYSTEM . 'library/image.php';

		$source = tempnam(sys_get_temp_dir(), 'dc-hybrid') . '.png';
		$image = imagecreatetruecolor(100, 60);
		imagefilledrectangle($image, 0, 0, 99, 59, imagecolorallocate($image, 245, 245, 245));
		imagefilledrectangle($image, 40, 25, 59, 34, imagecolorallocate($image, 20, 80, 220));
		imagepng($image, $source);
		imagedestroy($image);

		try {
			$resize = new Image($source);
			$resize->resize(200, 200, '', 'hybrid');

			Assert::same(200, $resize->getWidth());
			Assert::same(200, $resize->getHeight());

			$canvas = $resize->getImage();
			$corner = imagecolorsforindex($canvas, imagecolorat($canvas, 0, 0));
			Assert::same(245, $corner['red'], 'padding should use the sampled backdrop colour');

			$blue = imagecolorsforindex($canvas, imagecolorat($canvas, 100, 100));
			Assert::true($blue['blue'] > 180 && $blue['red'] < 60, 'centre object should still be present');

			$outside = imagecolorsforindex($canvas, imagecolorat($canvas, 85, 100));
			Assert::true($outside['red'] > 230 && $outside['blue'] > 230, 'small image object must not be upscaled; pixel outside original size stays background');
		} finally {
			@unlink($source);
		}
	},

	'hybrid GD: white-background product touching the edge is not cropped' => static function (): void {
		if (!extension_loaded('gd')) {
			throw new SkippedTest('GD is not available');
		}

		require_once DIR_SYSTEM . 'library/image.php';

		$source = tempnam(sys_get_temp_dir(), 'dc-hybrid') . '.png';
		$image = imagecreatetruecolor(400, 300);
		imagefilledrectangle($image, 0, 0, 399, 299, imagecolorallocate($image, 255, 255, 255));
		// Product touching the bottom edge — the old classifier called this a scene.
		imagefilledrectangle($image, 150, 150, 249, 299, imagecolorallocate($image, 220, 30, 30));
		imagepng($image, $source);
		imagedestroy($image);

		try {
			$resize = new Image($source);
			$resize->resize(200, 200, '', 'hybrid');

			$canvas = $resize->getImage();
			$top = imagecolorsforindex($canvas, imagecolorat($canvas, 0, 0));
			Assert::same(255, $top['red'], 'contain should leave a white top band');

			// 400x300 contained into 200x200 => 200x150 centered at y=25; source y=299 => canvas y=174.
			$bottom = imagecolorsforindex($canvas, imagecolorat($canvas, 100, 170));
			Assert::true($bottom['red'] > 180 && $bottom['green'] < 80, 'product touching the source bottom must remain visible');
			$band = imagecolorsforindex($canvas, imagecolorat($canvas, 100, 190));
			Assert::same(255, $band['green'], 'contain bottom padding must remain white');
		} finally {
			@unlink($source);
		}
	},
];
