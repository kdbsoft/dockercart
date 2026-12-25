<?php
/**
 * @package		OpenCart
 * @author		Daniel Kerr
 * @copyright	Copyright (c) 2005 - 2017, OpenCart, Ltd. (https://www.opencart.com/)
 * @license		https://opensource.org/licenses/GPL-3.0
 * @link		https://www.opencart.com
*/

/**
* Image class
*/
class Image {
	private $file;
	private $image;
	private $width;
	private $height;
	private $bits;
	private $mime;

	/** @var array<string, array{string, string}> Request-local cache hash by real path: [fingerprint, hash] */
	private static $cacheHashMemo = array();

	/**
	 * Constructor
	 *
	 * @param	string	$file
	 *
 	*/
	public function __construct($file) {
		if (!extension_loaded('gd')) {
			exit('Error: PHP GD is not installed!');
		}
		
		if (is_file($file)) {
			$this->file = $file;

			$info = getimagesize($file);

			$this->width  = $info[0];
			$this->height = $info[1];
			$this->bits = isset($info['bits']) ? $info['bits'] : '';
			$this->mime = isset($info['mime']) ? $info['mime'] : '';

			if ($this->mime == 'image/gif') {
				$this->image = imagecreatefromgif($file);
			} elseif ($this->mime == 'image/png') {
				$this->image = imagecreatefrompng($file);
			} elseif ($this->mime == 'image/jpeg') {
				$this->image = imagecreatefromjpeg($file);
			} elseif ($this->mime == 'image/webp') {
				if (function_exists('imagecreatefromwebp')) {
					$this->image = imagecreatefromwebp($file);
				} else {
					$this->image = false;
					error_log('Warning: GD WebP support is not available (imagecreatefromwebp missing): ' . $file);
				}
			}

			if (!$this->image) {
				error_log('Error: Could not create GD image resource for ' . $file . ' (mime: ' . $this->mime . ')');
			}
		} else {
			error_log('Error: Could not load image ' . $file . '!');
		}
	}
	
	/**
     * 
	 * 
	 * @return	string
     */
	public function getFile() {
		return $this->file;
	}

	/**
     * 
	 * 
	 * @return	array
     */
	public function getImage() {
		return $this->image;
	}
	
	/**
     * 
	 * 
	 * @return	string
     */
	public function getWidth() {
		return $this->width;
	}
	
	/**
     * 
	 * 
	 * @return	string
     */
	public function getHeight() {
		return $this->height;
	}
	
	/**
     * 
	 * 
	 * @return	string
     */
	public function getBits() {
		return $this->bits;
	}
	
	/**
     * 
	 * 
	 * @return	string
     */
	public function getMime() {
		return $this->mime;
	}
	
	/**
     * 
     *
     * @param	string	$file
	 * @param	int		$quality
     */
	public function save($file, int $quality = 90) {
		$info = pathinfo($file);

		$extension = strtolower($info['extension']);
		$directory = dirname($file);

		if (!is_dir($directory) && !@mkdir($directory, 0777, true) && !is_dir($directory)) {
			error_log('Error: Could not create image cache directory: ' . $directory);
			return;
		}

		if (is_object($this->image) || is_resource($this->image)) {
			if ($extension == 'jpeg' || $extension == 'jpg') {
				if (!imagejpeg($this->image, $file, $quality)) {
					error_log('Error: Failed to write JPEG image: ' . $file);
				}
			} elseif ($extension == 'png') {
				imagealphablending($this->image, false);
				imagesavealpha($this->image, true);
				if (!imagepng($this->image, $file)) {
					error_log('Error: Failed to write PNG image: ' . $file);
				}
			} elseif ($extension == 'gif') {
				if (!imagegif($this->image, $file)) {
					error_log('Error: Failed to write GIF image: ' . $file);
				}
			} elseif ($extension == 'webp') {
				if (function_exists('imagewebp')) {
					if (!imagewebp($this->image, $file, $quality)) {
						error_log('Error: Failed to write WebP image: ' . $file);
					}
				} else {
					error_log('Warning: GD WebP support is not available (imagewebp missing), fallback to JPEG: ' . $file);
					$fallback_file = preg_replace('/\.webp$/i', '.jpg', $file);
					if (!imagejpeg($this->image, $fallback_file, $quality)) {
						error_log('Error: Failed to write fallback JPEG image: ' . $fallback_file);
					}
				}
			}

		}
	}
	
	/**
	 * Optimize image at upload time: shrink oversized dimensions and recompress.
	 *
	 * If the longest side exceeds $maxDimension, the image is proportionally
	 * resized down to $maxDimension.  In addition, every supported image is
	 * re-saved with optimised encoder settings:
	 *   - JPEG:  quality 95, implicit EXIF strip
	 *   - PNG:   maximum lossless compression (level 9)
	 *   - WebP:  quality 95
	 *   - GIF:   left untouched (preserves animation)
	 *
	 * The original file is overwritten in-place.
	 *
	 * @param string $file         Absolute path to the image file
	 * @param int    $maxDimension Longest side limit in pixels; 0 = skip optimisation
	 * @return bool                True if the file was modified
	 */
	public static function optimize(string $file, int $maxDimension): bool {
		if (!extension_loaded('gd') || !is_file($file) || $maxDimension <= 0) {
			return false;
		}

		$info = getimagesize($file);

		if (!$info || empty($info[0]) || empty($info[1])) {
			return false;
		}

		$width   = (int)$info[0];
		$height  = (int)$info[1];
		$mime    = isset($info['mime']) ? $info['mime'] : '';
		$ext     = strtolower(pathinfo($file, PATHINFO_EXTENSION));

		$needs_resize  = max($width, $height) > $maxDimension;
		$needs_reencode = in_array($mime, array('image/jpeg', 'image/png', 'image/webp'), true);

		if (!$needs_resize && !$needs_reencode) {
			return false;
		}

		$image = null;

		if ($mime == 'image/gif') {
			$image = imagecreatefromgif($file);
		} elseif ($mime == 'image/png') {
			$image = imagecreatefrompng($file);
		} elseif ($mime == 'image/jpeg') {
			$image = imagecreatefromjpeg($file);
		} elseif ($mime == 'image/webp' && function_exists('imagecreatefromwebp')) {
			$image = imagecreatefromwebp($file);
		}

		if (!$image) {
			error_log('Image::optimize: Could not open image ' . $file);
			return false;
		}

		if ($needs_resize) {
			$scale = $maxDimension / max($width, $height);
			$new_w = (int)round($width  * $scale);
			$new_h = (int)round($height * $scale);

			$resized = imagecreatetruecolor($new_w, $new_h);

			if ($mime == 'image/png' || $mime == 'image/webp') {
				imagealphablending($resized, false);
				imagesavealpha($resized, true);
			}

			imagecopyresampled($resized, $image, 0, 0, 0, 0, $new_w, $new_h, $width, $height);
			imagedestroy($image);
			$image = $resized;
		}

		$success = false;

		if ($ext === 'jpeg' || $ext === 'jpg') {
			$success = imagejpeg($image, $file, 95);
		} elseif ($ext === 'png') {
			imagealphablending($image, false);
			imagesavealpha($image, true);
			$success = imagepng($image, $file, 9);
		} elseif ($ext === 'gif') {
			$success = imagegif($image, $file);
		} elseif ($ext === 'webp') {
			if (function_exists('imagewebp')) {
				$success = imagewebp($image, $file, 95);
			} else {
				$fallback = preg_replace('/\.webp$/i', '.jpg', $file);
				$success  = imagejpeg($image, $fallback, 95);
				if ($success) {
					@unlink($file);
				}
			}
		}

		imagedestroy($image);

		if (!$success) {
			error_log('Image::optimize: Failed to save ' . $file);
		}

		return (bool)$success;
	}

	/**
	 * Check whether a PNG file declares or allows transparency.
	 *
	 * Reads the PNG signature, IHDR and chunk headers up to IDAT (see
	 * Png::hasTransparency()) without decoding pixel data, so an opaque PNG
	 * costs a few header reads rather than a full image decode. Color types 4/6
	 * and any tRNS chunk are treated conservatively as transparent.
	 *
	 * @param  string $file  Absolute path to the PNG file.
	 * @return bool          True if the image may contain transparency.
	 */
	public static function hasTransparency(string $file): bool {
		return \Dockercart\Image\Png::hasTransparency($file);
	}

	/**
	 * Convert an image to a different format without resizing.
	 *
	 * Supported source MIME types: JPEG, PNG, GIF, WebP.
	 * Supported target formats: WebP (and JPEG as fallback).
	 *
	 * Alpha channel is preserved when the source is a PNG with transparency.
	 *
	 * @param  string $sourceFile  Absolute path to the source image.
	 * @param  string $targetFile  Absolute path for the output file.
	 * @param  int    $quality     WebP quality (1–100, default 90).
	 * @return bool                True on success.
	 */
	public static function convertToFormat(string $sourceFile, string $targetFile, int $quality = 90): bool {
		if (!is_file($sourceFile)) {
			return false;
		}

		$info = @getimagesize($sourceFile);

		if (!$info || empty($info[0]) || empty($info[1])) {
			return false;
		}

		$mime  = $info['mime'] ?? '';
		$image = null;

		if ($mime === 'image/gif') {
			$image = @imagecreatefromgif($sourceFile);
		} elseif ($mime === 'image/png') {
			$image = @imagecreatefrompng($sourceFile);
		} elseif ($mime === 'image/jpeg') {
			$image = @imagecreatefromjpeg($sourceFile);
		} elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
			$image = @imagecreatefromwebp($sourceFile);
		}

		if (!$image) {
			return false;
		}

		$targetDir = dirname($targetFile);

		if (!is_dir($targetDir) && !@mkdir($targetDir, 0777, true) && !is_dir($targetDir)) {
			imagedestroy($image);
			return false;
		}

		$ext     = strtolower(pathinfo($targetFile, PATHINFO_EXTENSION));
		$success = false;

		if ($ext === 'webp' && function_exists('imagewebp')) {
			if ($mime === 'image/png') {
				imagealphablending($image, false);
				imagesavealpha($image, true);
			} elseif ($mime === 'image/webp') {
				imagealphablending($image, false);
				imagesavealpha($image, true);
			}

			if (!imagewebp($image, $targetFile, $quality)) {
				error_log('Image::convertToFormat: Failed to write WebP: ' . $targetFile);
			} else {
				$success = true;
			}
		} elseif ($ext === 'jpeg' || $ext === 'jpg') {
			if (!imagejpeg($image, $targetFile, $quality)) {
				error_log('Image::convertToFormat: Failed to write JPEG: ' . $targetFile);
			} else {
				$success = true;
			}
		}

		imagedestroy($image);
		return $success;
	}

	/**
	 * Return a short content-based hash for cache-busting.
	 *
	 * The hash is still derived from the file content, so existing cache names
	 * remain valid. The result is cached by the source metadata (real path,
	 * device, inode, mtime, ctime, size) in image/cache/meta/hash/, with a
	 * request-local memo in front of it. A replaced or modified source gets a
	 * new fingerprint and recomputes the hash; write failures fall back to
	 * md5_file() so a hash is always returned.
	 *
	 * @param  string $file  Absolute path to the source image.
	 * @return string        8-character hex hash.
	 */
	public static function getCacheHash(string $file): string {
		clearstatcache(true, $file);
		$stat = @stat($file);

		if ($stat === false || !is_file($file)) {
			return '00000000';
		}

		$real = realpath($file);

		if ($real === false) {
			$real = $file;
		}

		$fingerprint = $stat['dev'] . ':' . $stat['ino'] . ':' . $stat['mtime'] . ':' . $stat['ctime'] . ':' . $stat['size'];

		if (isset(self::$cacheHashMemo[$real]) && self::$cacheHashMemo[$real][0] === $fingerprint) {
			return self::$cacheHashMemo[$real][1];
		}

		$marker = self::cacheHashMarker($real);

		if ($marker !== null) {
			$cached = @file_get_contents($marker);

			if (is_string($cached)) {
				$lines = explode("\n", trim($cached));

				if (count($lines) === 2 && $lines[0] === $fingerprint && preg_match('/^[0-9a-f]{8}$/', $lines[1]) === 1) {
					self::$cacheHashMemo[$real] = array($fingerprint, $lines[1]);

					return $lines[1];
				}
			}
		}

		$hash = @md5_file($file);

		if (!is_string($hash) || strlen($hash) < 8) {
			return '00000000';
		}

		$hash = substr($hash, 0, 8);
		self::$cacheHashMemo[$real] = array($fingerprint, $hash);

		if ($marker !== null) {
			self::writeCacheHashMarker($marker, $fingerprint, $hash);
		}

		return $hash;
	}

	/**
	 * Marker path for a source file under image/cache/meta/hash/.
	 */
	private static function cacheHashMarker(string $real): ?string {
		if (!defined('DIR_IMAGE')) {
			return null;
		}

		$root = rtrim((string)DIR_IMAGE, '/\\');

		if ($root === '') {
			return null;
		}

		$key = sha1($real);

		return $root . '/cache/meta/hash/' . substr($key, 0, 2) . '/' . $key . '.txt';
	}

	/**
	 * Persist a metadata fingerprint and its content hash atomically.
	 */
	private static function writeCacheHashMarker(string $marker, string $fingerprint, string $hash): void {
		$directory = dirname($marker);

		if (!is_dir($directory) && !@mkdir($directory, 0777, true) && !is_dir($directory)) {
			return;
		}

		$temporary = @tempnam($directory, 'hash');

		if ($temporary === false) {
			return;
		}

		$written = @file_put_contents($temporary, $fingerprint . "\n" . $hash . "\n", LOCK_EX);

		if ($written === false || !@rename($temporary, $marker)) {
			@unlink($temporary);
		}
	}

	/**
	 * Collect border/background and focus signals for the hybrid resize mode.
	 *
	 * Border pixels are grouped into colour buckets and the dominant cluster is
	 * matched against all four corners. That keeps product photos on light or
	 * tinted studio backdrops classified as plain even when the product touches
	 * an edge (the old average/stddev check classified them as scenes and
	 * cropped them). A coarse luminance-gradient grid supplies the visual focus
	 * point used by the smart cover crop.
	 *
	 * @return array{transparent_ratio: float, dominant_ratio: float, light_ratio: float, corner_matches: int, background: array{int, int, int}, focus_x: float, focus_y: float}
	 */
	private function analyzeForHybrid(): array {
		$w = $this->width;
		$h = $this->height;

		$points = array();
		$per_edge = 24;

		for ($i = 0; $i < $per_edge; $i++) {
			$ratio = $per_edge > 1 ? $i / ($per_edge - 1) : 0.5;
			$x = (int)round($ratio * ($w - 1));
			$y = (int)round($ratio * ($h - 1));

			$points[] = array($x, 0);
			$points[] = array($x, $h - 1);

			if ($i > 0 && $i < $per_edge - 1) {
				$points[] = array(0, $y);
				$points[] = array($w - 1, $y);
			}
		}

		$total = count($points);
		$transparent = 0;
		$lights = 0;
		$opaque = array();

		foreach ($points as $point) {
			$rgba = imagecolorsforindex($this->image, imagecolorat($this->image, $point[0], $point[1]));

			if (($rgba['alpha'] ?? 0) >= 96) {
				$transparent++;
				continue;
			}

			$rgb = array((int)$rgba['red'], (int)$rgba['green'], (int)$rgba['blue']);
			$opaque[] = $rgb;

			if (min($rgb) >= 215 && max($rgb) - min($rgb) <= 24) {
				$lights++;
			}
		}

		$transparentRatio = $total > 0 ? $transparent / $total : 0.0;
		$lightRatio = $total > 0 ? $lights / $total : 0.0;
		$opaqueCount = count($opaque);
		$dominantRatio = 0.0;
		$background = array(255, 255, 255);

		if ($opaqueCount > 0) {
			$buckets = array();

			foreach ($opaque as $rgb) {
				$key = intdiv($rgb[0], 16) . ':' . intdiv($rgb[1], 16) . ':' . intdiv($rgb[2], 16);
				$buckets[$key] = ($buckets[$key] ?? 0) + 1;
			}

			arsort($buckets);
			$topKey = (string)array_key_first($buckets);
			$top = array_map(static function ($value): int {
				return (int)$value * 16 + 8;
			}, explode(':', $topKey));

			$sum = array(0, 0, 0);
			$count = 0;

			foreach ($opaque as $rgb) {
				if ($this->maxChannelDistance($rgb, $top) <= 32) {
					$sum[0] += $rgb[0];
					$sum[1] += $rgb[1];
					$sum[2] += $rgb[2];
					$count++;
				}
			}

			if ($count > 0) {
				$background = array(
					(int)round($sum[0] / $count),
					(int)round($sum[1] / $count),
					(int)round($sum[2] / $count),
				);
			} else {
				$background = $top;
			}

			$near = 0;

			foreach ($opaque as $rgb) {
				if ($this->maxChannelDistance($rgb, $background) <= 32) {
					$near++;
				}
			}

			$dominantRatio = $total > 0 ? $near / $total : 0.0;
		}

		$cornerMatches = 0;
		$inset = min(2, intdiv(min($w, $h), 4));
		$corners = array(
			array($inset, $inset),
			array($w - 1 - $inset, $inset),
			array($inset, $h - 1 - $inset),
			array($w - 1 - $inset, $h - 1 - $inset),
		);

		foreach ($corners as $corner) {
			$sum = array(0, 0, 0);
			$alphaSum = 0;
			$count = 0;

			for ($dy = -1; $dy <= 1; $dy++) {
				for ($dx = -1; $dx <= 1; $dx++) {
					$cx = max(0, min($w - 1, $corner[0] + $dx));
					$cy = max(0, min($h - 1, $corner[1] + $dy));
					$rgba = imagecolorsforindex($this->image, imagecolorat($this->image, $cx, $cy));

					$sum[0] += (int)$rgba['red'];
					$sum[1] += (int)$rgba['green'];
					$sum[2] += (int)$rgba['blue'];
					$alphaSum += (int)($rgba['alpha'] ?? 0);
					$count++;
				}
			}

			if ($count === 0 || $alphaSum / $count >= 64) {
				continue;
			}

			$patch = array(
				(int)round($sum[0] / $count),
				(int)round($sum[1] / $count),
				(int)round($sum[2] / $count),
			);

			if ($this->maxChannelDistance($patch, $background) <= 48) {
				$cornerMatches++;
			}
		}

		$focusX = 0.5;
		$focusY = 0.5;
		$grid = 24;
		$luma = array();

		for ($gy = 0; $gy < $grid; $gy++) {
			$sy = (int)min($h - 1, floor(($gy + 0.5) * $h / $grid));

			for ($gx = 0; $gx < $grid; $gx++) {
				$sx = (int)min($w - 1, floor(($gx + 0.5) * $w / $grid));
				$rgba = imagecolorsforindex($this->image, imagecolorat($this->image, $sx, $sy));

				if (($rgba['alpha'] ?? 0) >= 96) {
					$luma[$gy][$gx] = null;
				} else {
					$luma[$gy][$gx] = 0.299 * (int)$rgba['red'] + 0.587 * (int)$rgba['green'] + 0.114 * (int)$rgba['blue'];
				}
			}
		}

		$weightSum = 0.0;
		$weightedX = 0.0;
		$weightedY = 0.0;
		$neighbours = array(array(-1, 0), array(1, 0), array(0, -1), array(0, 1));

		for ($gy = 1; $gy < $grid - 1; $gy++) {
			for ($gx = 1; $gx < $grid - 1; $gx++) {
				$current = $luma[$gy][$gx];

				if ($current === null) {
					continue;
				}

				$energy = 0.0;

				foreach ($neighbours as $offset) {
					$neighbour = $luma[$gy + $offset[1]][$gx + $offset[0]];

					if ($neighbour !== null) {
						$energy += abs($current - $neighbour);
					}
				}

				if ($energy <= 0) {
					continue;
				}

				$weightSum += $energy;
				$weightedX += $energy * (($gx + 0.5) / $grid);
				$weightedY += $energy * (($gy + 0.5) / $grid);
			}
		}

		if ($weightSum > 0) {
			$focusX = max(0.05, min(0.95, $weightedX / $weightSum));
			$focusY = max(0.05, min(0.95, $weightedY / $weightSum));
		}

		return array(
			'transparent_ratio' => $transparentRatio,
			'dominant_ratio' => $dominantRatio,
			'light_ratio' => $lightRatio,
			'corner_matches' => $cornerMatches,
			'background' => $background,
			'focus_x' => $focusX,
			'focus_y' => $focusY,
		);
	}

	/**
	 * Maximum per-channel difference between two RGB triples.
	 *
	 * @param array<int, int> $a
	 * @param array<int, int> $b
	 */
	private function maxChannelDistance(array $a, array $b): int {
		return max(
			abs($a[0] - $b[0]),
			abs($a[1] - $b[1]),
			abs($a[2] - $b[2])
		);
	}

	/**
     * Resize image using the specified strategy.
     *
     * Strategy 'contain' (default): scales the image to fit within the target
     * rectangle, padding with a white/transparent background.
     *
     * Strategy 'cover': scales the image so it fully fills the target rectangle
     * and crops from the center — no padding, no distortion, minimal quality loss.
     *
     * Strategy 'hybrid': analyzes the image and its target:
     *   - plain/transparent backdrop (product photo) → contain, padding uses
     *     the sampled backdrop colour so the product is never cropped;
     *   - image smaller than the target → contain at 1:1, never upscaled/cropped;
     *   - scene photo → cover only when the crop keeps at least 70% of the area,
     *     otherwise contain; crop follows the detected visual focus point.
     *
     * @param	int		$width
	 * @param	int		$height
	 * @param	string	$default  'w' | 'h' | '' — axis hint (used by contain only)
	 * @param	string	$strategy 'contain' | 'cover' | 'hybrid'
     */
	public function resize(int $width = 0, int $height = 0, $default = '', string $strategy = 'contain') {
		if (!$this->width || !$this->height) {
			return;
		}

		// ── HYBRID strategy — smart plan: no upscaling, no product cropping ────
		if ($strategy === 'hybrid') {
			$analysis = $this->analyzeForHybrid();
			$supportsAlpha = ($this->mime === 'image/png' || $this->mime === 'image/webp');

			$plan = \Dockercart\Image\Hybrid::plan(
				$this->width,
				$this->height,
				$width,
				$height,
				$analysis['transparent_ratio'],
				$analysis['dominant_ratio'],
				$analysis['light_ratio'],
				$analysis['corner_matches'],
				$analysis['background'],
				$supportsAlpha,
				$analysis['focus_x'],
				$analysis['focus_y']
			);

			$image_old = $this->image;
			$this->image = imagecreatetruecolor($width, $height);

			if ($supportsAlpha) {
				imagealphablending($this->image, false);
				imagesavealpha($this->image, true);
			}

			$fill = $plan['background'];
			$background = imagecolorallocatealpha($this->image, $fill[0], $fill[1], $fill[2], $fill[3]);
			imagefilledrectangle($this->image, 0, 0, $width, $height, $background);

			imagecopyresampled(
				$this->image,
				$image_old,
				$plan['destination_x'],
				$plan['destination_y'],
				$plan['source_x'],
				$plan['source_y'],
				$plan['destination_width'],
				$plan['destination_height'],
				$plan['source_width'],
				$plan['source_height']
			);

			$this->width = $width;
			$this->height = $height;

			return;
		}

		$scale_w = $width / $this->width;
		$scale_h = $height / $this->height;

		// ── COVER strategy ─────────────────────────────────────────────────────
		// Scale so the image fills the entire target area, then crop the excess
		// from the center. Result has exactly the requested dimensions.
		if ($strategy === 'cover') {
			$scale = max($scale_w, $scale_h);

			// How many source pixels we actually need
			$src_w = (int)round($width  / $scale);
			$src_h = (int)round($height / $scale);

			// Crop from center of the source image
			$src_x = (int)(($this->width  - $src_w) / 2);
			$src_y = (int)(($this->height - $src_h) / 2);

			// Clamp to source boundaries (edge case: target is larger than source)
			$src_x = max(0, $src_x);
			$src_y = max(0, $src_y);
			$src_w = min($src_w, $this->width);
			$src_h = min($src_h, $this->height);

			$image_old = $this->image;
			$this->image = imagecreatetruecolor($width, $height);

			if ($this->mime == 'image/png' || $this->mime == 'image/webp') {
				imagealphablending($this->image, false);
				imagesavealpha($this->image, true);
			}

		imagecopyresampled($this->image, $image_old, 0, 0, $src_x, $src_y, $width, $height, $src_w, $src_h);

		$this->width  = $width;
			$this->height = $height;
			return;
		}

		// ── CONTAIN strategy (original behaviour) ──────────────────────────────
		$scale = 1;

		if ($default == 'w') {
			$scale = $scale_w;
		} elseif ($default == 'h') {
			$scale = $scale_h;
		} else {
			$scale = min($scale_w, $scale_h);
		}

		if ($scale == 1 && $scale_h == $scale_w && ($this->mime != 'image/png' && $this->mime != 'image/webp')) {
			return;
		}

		$new_width  = (int)($this->width  * $scale);
		$new_height = (int)($this->height * $scale);
		$xpos = (int)(($width  - $new_width)  / 2);
		$ypos = (int)(($height - $new_height) / 2);

		$image_old = $this->image;
		$this->image = imagecreatetruecolor($width, $height);

		if ($this->mime == 'image/png' || $this->mime == 'image/webp') {
			imagealphablending($this->image, false);
			imagesavealpha($this->image, true);
			// Fully transparent background
			$background = imagecolorallocatealpha($this->image, 0, 0, 0, 127);
		} else {
			$background = imagecolorallocate($this->image, 255, 255, 255);
		}

		imagefilledrectangle($this->image, 0, 0, $width, $height, $background);

		imagecopyresampled($this->image, $image_old, $xpos, $ypos, 0, 0, $new_width, $new_height, $this->width, $this->height);

		$this->width  = $width;
		$this->height = $height;
	}
	
	/**
     * 
     *
     * @param	string	$watermark
	 * @param	string	$position
     */
	public function watermark($watermark, $position = 'bottomright') {
		switch($position) {
			case 'topleft':
				$watermark_pos_x = 0;
				$watermark_pos_y = 0;
				break;
			case 'topcenter':
				$watermark_pos_x = intval(($this->width - $watermark->getWidth()) / 2);
				$watermark_pos_y = 0;
				break;
			case 'topright':
				$watermark_pos_x = $this->width - $watermark->getWidth();
				$watermark_pos_y = 0;
				break;
			case 'middleleft':
				$watermark_pos_x = 0;
				$watermark_pos_y = intval(($this->height - $watermark->getHeight()) / 2);
				break;
			case 'middlecenter':
				$watermark_pos_x = intval(($this->width - $watermark->getWidth()) / 2);
				$watermark_pos_y = intval(($this->height - $watermark->getHeight()) / 2);
				break;
			case 'middleright':
				$watermark_pos_x = $this->width - $watermark->getWidth();
				$watermark_pos_y = intval(($this->height - $watermark->getHeight()) / 2);
				break;
			case 'bottomleft':
				$watermark_pos_x = 0;
				$watermark_pos_y = $this->height - $watermark->getHeight();
				break;
			case 'bottomcenter':
				$watermark_pos_x = intval(($this->width - $watermark->getWidth()) / 2);
				$watermark_pos_y = $this->height - $watermark->getHeight();
				break;
			case 'bottomright':
				$watermark_pos_x = $this->width - $watermark->getWidth();
				$watermark_pos_y = $this->height - $watermark->getHeight();
				break;
		}
		
		imagealphablending( $this->image, true);
		imagesavealpha( $this->image, true);
		imagecopy($this->image, $watermark->getImage(), $watermark_pos_x, $watermark_pos_y, 0, 0, $watermark->getWidth(), $watermark->getHeight());
	}
	
	/**
     * 
     *
     * @param	int		$top_x
	 * @param	int		$top_y
	 * @param	int		$bottom_x
	 * @param	int		$bottom_y
     */
	public function crop($top_x, $top_y, $bottom_x, $bottom_y) {
		$image_old = $this->image;
		$this->image = imagecreatetruecolor($bottom_x - $top_x, $bottom_y - $top_y);

		if ($this->mime == 'image/png' || $this->mime == 'image/webp') {
			imagealphablending($this->image, false);
			imagesavealpha($this->image, true);
		}

		imagecopy($this->image, $image_old, 0, 0, $top_x, $top_y, $this->width, $this->height);

		$this->width = $bottom_x - $top_x;
		$this->height = $bottom_y - $top_y;
	}
	
	/**
     * 
     *
     * @param	int		$degree
	 * @param	string	$color
     */
	public function rotate($degree, $color = 'FFFFFF') {
		$rgb = $this->html2rgb($color);

		$this->image = imagerotate($this->image, $degree, imagecolorallocate($this->image, $rgb[0], $rgb[1], $rgb[2]));

		$this->width = imagesx($this->image);
		$this->height = imagesy($this->image);
	}
	
	/**
     * 
     *
     */
	private function filter() {
        $args = func_get_args();

        call_user_func_array('imagefilter', $args);
	}
	
	/**
     * 
     *
     * @param	string	$text
	 * @param	int		$x
	 * @param	int		$y 
	 * @param	int		$size
	 * @param	string	$color
     */
	private function text($text, $x = 0, $y = 0, $size = 5, $color = '000000') {
		$rgb = $this->html2rgb($color);

		imagestring($this->image, $size, $x, $y, $text, imagecolorallocate($this->image, $rgb[0], $rgb[1], $rgb[2]));
	}
	
	/**
     * 
     *
     * @param	object	$merge
	 * @param	object	$x
	 * @param	object	$y
	 * @param	object	$opacity
     */
	private function merge($merge, $x = 0, $y = 0, $opacity = 100) {
		imagecopymerge($this->image, $merge->getImage(), $x, $y, 0, 0, $merge->getWidth(), $merge->getHeight(), $opacity);
	}
	
	/**
     * 
     *
     * @param	string	$color
	 * 
	 * @return	array
     */
	private function html2rgb($color) {
		if ($color[0] == '#') {
			$color = substr($color, 1);
		}

		if (strlen($color) == 6) {
			list($r, $g, $b) = [$color[0] . $color[1], $color[2] . $color[3], $color[4] . $color[5]];
		} elseif (strlen($color) == 3) {
			list($r, $g, $b) = [$color[0] . $color[0], $color[1] . $color[1], $color[2] . $color[2]];
		} else {
			return false;
		}

		$r = hexdec($r);
		$g = hexdec($g);
		$b = hexdec($b);

		return [$r, $g, $b];
	}
}
