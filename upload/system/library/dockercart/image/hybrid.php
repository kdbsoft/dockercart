<?php
/**
 * Smart planner for the hybrid image resize mode.
 *
 * The planner is pure PHP (no GD) so the decision rules stay unit-testable
 * without the extension:
 *
 *  - a plain/transparent background (product photo) always uses contain, so
 *    the subject is never cropped; padding is filled with the sampled
 *    background colour (or transparency);
 *  - an image smaller than the target never gets upscaled or cropped;
 *  - a scene photo only uses cover when at least MIN_CROP_KEEP_RATIO of its
 *    area survives; otherwise contain avoids destroying a large part of it;
 *  - the cover crop window follows the visual focus point instead of always
 *    cutting from the centre.
 *
 * @package    DockerCart
 * @subpackage Image
 */

declare(strict_types=1);

namespace Dockercart\Image;

final class Hybrid {
	/** Share of transparent border pixels that marks a cut-out image. */
	public const TRANSPARENT_BORDER_RATIO = 0.50;

	/** Share of border pixels matching one colour that marks a plain backdrop. */
	public const DOMINANT_BACKGROUND_RATIO = 0.60;

	/** Share of light neutral border pixels that marks a white studio backdrop. */
	public const LIGHT_BACKGROUND_RATIO = 0.45;

	/** Minimum share of the source area left visible by a hybrid cover crop. */
	public const MIN_CROP_KEEP_RATIO = 0.70;

	/**
	 * Is the image an isolated subject on a plain or transparent backdrop?
	 *
	 * Requiring at least three matching corners prevents a landscape photo
	 * with a bright sky (top corners only) from being treated as a cut-out.
	 *
	 * @param float $transparentRatio Share of transparent border samples.
	 * @param float $dominantRatio    Share of border samples near the dominant colour.
	 * @param float $lightRatio       Share of light neutral border samples.
	 * @param int   $cornerMatches    Number of corner patches matching the background.
	 */
	public static function isPlainBackground(float $transparentRatio, float $dominantRatio, float $lightRatio, int $cornerMatches): bool {
		if ($transparentRatio >= self::TRANSPARENT_BORDER_RATIO) {
			return true;
		}

		if ($cornerMatches < 3) {
			return false;
		}

		return $dominantRatio >= self::DOMINANT_BACKGROUND_RATIO
			|| $lightRatio >= self::LIGHT_BACKGROUND_RATIO;
	}

	/**
	 * Share of the source area a cover crop would keep for this aspect change.
	 *
	 * @return float 0..1
	 */
	public static function cropKeepRatio(int $sourceWidth, int $sourceHeight, int $targetWidth, int $targetHeight): float {
		$sourceAspect = max(1, $sourceWidth) / max(1, $sourceHeight);
		$targetAspect = max(1, $targetWidth) / max(1, $targetHeight);

		return min(1.0, min($sourceAspect, $targetAspect) / max($sourceAspect, $targetAspect));
	}

	/**
	 * Build a concrete draw plan for the target canvas.
	 *
	 * The plan always outputs a canvas of exactly targetWidth x targetHeight
	 * and never scales the source above 1:1.
	 *
	 * @param array{int, int, int} $background Dominant background RGB.
	 * @return array{
	 *     mode: string,
	 *     scale: float,
	 *     source_x: int,
	 *     source_y: int,
	 *     source_width: int,
	 *     source_height: int,
	 *     destination_x: int,
	 *     destination_y: int,
	 *     destination_width: int,
	 *     destination_height: int,
	 *     background: array{int, int, int, int}
	 * }
	 */
	public static function plan(
		int $sourceWidth,
		int $sourceHeight,
		int $targetWidth,
		int $targetHeight,
		float $transparentRatio,
		float $dominantRatio,
		float $lightRatio,
		int $cornerMatches,
		array $background,
		bool $supportsAlpha,
		float $focusX = 0.5,
		float $focusY = 0.5
	): array {
		$sourceWidth = max(1, $sourceWidth);
		$sourceHeight = max(1, $sourceHeight);
		$targetWidth = max(1, $targetWidth);
		$targetHeight = max(1, $targetHeight);

		$plain = self::isPlainBackground($transparentRatio, $dominantRatio, $lightRatio, $cornerMatches);
		$small = $sourceWidth < $targetWidth || $sourceHeight < $targetHeight;
		$keep = self::cropKeepRatio($sourceWidth, $sourceHeight, $targetWidth, $targetHeight);

		$transparentBackground = $transparentRatio >= self::TRANSPARENT_BORDER_RATIO;

		if ($transparentBackground) {
			$fill = [0, 0, 0, 127];
		} elseif ($plain) {
			$fill = [self::channel($background, 0), self::channel($background, 1), self::channel($background, 2), 0];
		} elseif ($supportsAlpha) {
			$fill = [0, 0, 0, 127];
		} else {
			$fill = [255, 255, 255, 0];
		}

		$useCover = !$plain && !$small && $keep >= self::MIN_CROP_KEEP_RATIO;

		if ($useCover) {
			$scale = max($targetWidth / $sourceWidth, $targetHeight / $sourceHeight);
			$scale = min(1.0, $scale);

			$cropWidth = min($sourceWidth, max(1, (int)round($targetWidth / $scale)));
			$cropHeight = min($sourceHeight, max(1, (int)round($targetHeight / $scale)));

			$focusX = max(0.0, min(1.0, $focusX));
			$focusY = max(0.0, min(1.0, $focusY));

			$sourceX = (int)round($focusX * $sourceWidth - $cropWidth / 2);
			$sourceY = (int)round($focusY * $sourceHeight - $cropHeight / 2);
			$sourceX = max(0, min($sourceWidth - $cropWidth, $sourceX));
			$sourceY = max(0, min($sourceHeight - $cropHeight, $sourceY));

			return [
				'mode' => 'cover',
				'scale' => $scale,
				'source_x' => $sourceX,
				'source_y' => $sourceY,
				'source_width' => $cropWidth,
				'source_height' => $cropHeight,
				'destination_x' => 0,
				'destination_y' => 0,
				'destination_width' => $targetWidth,
				'destination_height' => $targetHeight,
				'background' => $fill,
			];
		}

		$scale = min($targetWidth / $sourceWidth, $targetHeight / $sourceHeight, 1.0);
		$destinationWidth = min($targetWidth, max(1, (int)round($sourceWidth * $scale)));
		$destinationHeight = min($targetHeight, max(1, (int)round($sourceHeight * $scale)));
		$destinationX = intdiv($targetWidth - $destinationWidth, 2);
		$destinationY = intdiv($targetHeight - $destinationHeight, 2);

		return [
			'mode' => 'contain',
			'scale' => $scale,
			'source_x' => 0,
			'source_y' => 0,
			'source_width' => $sourceWidth,
			'source_height' => $sourceHeight,
			'destination_x' => $destinationX,
			'destination_y' => $destinationY,
			'destination_width' => $destinationWidth,
			'destination_height' => $destinationHeight,
			'background' => $fill,
		];
	}

	/**
	 * @param array<int, int> $background
	 */
	private static function channel(array $background, int $index): int {
		return max(0, min(255, (int)($background[$index] ?? 255)));
	}
}
