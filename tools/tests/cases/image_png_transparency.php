<?php
/**
 * PNG transparency is decided from chunk headers, not a full GD decode, and
 * Image::getCacheHash() is persisted by file metadata while keeping the same
 * content-derived hash.
 *
 * @package    DockerCart
 * @subpackage Tests
 */

declare(strict_types=1);

use Dockercart\Image\Png;

/**
 * Build one PNG chunk (CRC included; the probe deliberately ignores it).
 */
function dc_image_png_chunk(string $type, string $data = ''): string {
	return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
}

/**
 * Minimal PNG with the requested IHDR color type and optional tRNS / IDAT.
 */
function dc_image_png_bytes(int $colorType, bool $withTrns = false, bool $trnsBeforeIdat = true): string {
	$ihdr = pack('NNCCCCC', 1, 1, 8, $colorType, 0, 0, 0);

	if ($colorType === 4 || $colorType === 6) {
		$trnsLength = 0;
	} elseif ($colorType === 0) {
		$trnsLength = 2;
	} elseif ($colorType === 2) {
		$trnsLength = 6;
	} else {
		$trnsLength = 1;
	}

	$png = "\x89PNG\r\n\x1a\n" . dc_image_png_chunk('IHDR', $ihdr);

	if ($withTrns && $trnsBeforeIdat) {
		$png .= dc_image_png_chunk('tRNS', str_repeat("\0", $trnsLength));
	}

	$png .= dc_image_png_chunk('IDAT', '');

	if ($withTrns && !$trnsBeforeIdat) {
		$png .= dc_image_png_chunk('tRNS', str_repeat("\0", $trnsLength));
	}

	return $png . dc_image_png_chunk('IEND', '');
}

function dc_image_png_temp(string $bytes): string {
	$file = tempnam(sys_get_temp_dir(), 'dc-png-');

	if ($file === false) {
		throw new RuntimeException('Could not create a temporary PNG file');
	}

	file_put_contents($file, $bytes);

	return $file;
}

return [
	'png: color types without alpha and without tRNS are opaque' => static function (): void {
		foreach (array(0, 2, 3) as $colorType) {
			$file = dc_image_png_temp(dc_image_png_bytes($colorType));

			try {
				Assert::false(Png::hasTransparency($file), 'color type ' . $colorType . ' without tRNS must be opaque');
			} finally {
				@unlink($file);
			}
		}
	},

	'png: tRNS marks grayscale, truecolor and indexed PNGs transparent' => static function (): void {
		foreach (array(0, 2, 3) as $colorType) {
			$file = dc_image_png_temp(dc_image_png_bytes($colorType, true));

			try {
				Assert::true(Png::hasTransparency($file), 'color type ' . $colorType . ' with tRNS must be transparent');
			} finally {
				@unlink($file);
			}
		}
	},

	'png: alpha-capable color types are conservatively transparent' => static function (): void {
		foreach (array(4, 6) as $colorType) {
			$file = dc_image_png_temp(dc_image_png_bytes($colorType));

			try {
				Assert::true(Png::hasTransparency($file), 'color type ' . $colorType . ' declares an alpha channel');
			} finally {
				@unlink($file);
			}
		}
	},

	'png: tRNS after IDAT is ignored (IDAT stops the scan)' => static function (): void {
		$file = dc_image_png_temp(dc_image_png_bytes(2, true, false));

		try {
			Assert::false(Png::hasTransparency($file), 'chunks after IDAT must not count');
		} finally {
			@unlink($file);
		}
	},

	'png: missing, non-PNG, truncated and unknown color types are opaque' => static function (): void {
		Assert::false(Png::hasTransparency(sys_get_temp_dir() . '/dc-png-does-not-exist.png'));

		$files = array(
			dc_image_png_temp('not a png at all'),
			dc_image_png_temp("\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . "\0\0\0\1"),
			dc_image_png_temp(dc_image_png_bytes(5)),
		);

		try {
			foreach ($files as $file) {
				Assert::false(Png::hasTransparency($file));
			}
		} finally {
			foreach ($files as $file) {
				@unlink($file);
			}
		}
	},

	'image: hasTransparency delegates to the chunk probe without GD decoding' => static function (): void {
		require_once DIR_SYSTEM . 'library/image.php';

		$opaque = dc_image_png_temp(dc_image_png_bytes(2));
		$alpha  = dc_image_png_temp(dc_image_png_bytes(6));

		try {
			Assert::false(Image::hasTransparency($opaque));
			Assert::true(Image::hasTransparency($alpha));
		} finally {
			@unlink($opaque);
			@unlink($alpha);
		}
	},

	'image: transparency probe has no GD decode or pixel walk' => static function (): void {
		$source = repo_file('upload/system/library/image.php');
		$start = strpos($source, 'public static function hasTransparency(');
		$end = $start === false ? false : strpos($source, "\n\t}", $start);

		Assert::true($start !== false && $end !== false, 'hasTransparency() must exist');

		$method = substr($source, $start, $end - $start);

		Assert::contains('\\Dockercart\\Image\\Png::hasTransparency', $method, 'must delegate to the PNG chunk probe');
		Assert::notContains('imagecreatefrompng', $method, 'must not decode the PNG');
		Assert::notContains('imagecolorat', $method, 'must not walk pixels');

		$probe = repo_file('upload/system/library/dockercart/image/png.php');
		Assert::notContains('imagecreatefrom', $probe);
		Assert::notContains('imagecolorat', $probe);
	},

	'image: getCacheHash keeps the content hash and invalidates by metadata' => static function (): void {
		require_once DIR_SYSTEM . 'library/image.php';

		$ownsRoot = !defined('DIR_IMAGE');
		$root = rtrim(sys_get_temp_dir(), '/') . '/dc-image-meta-' . getmypid();

		if ($ownsRoot) {
			if (!is_dir($root . '/cache') && !mkdir($root . '/cache', 0777, true) && !is_dir($root . '/cache')) {
				throw new RuntimeException('Could not create the temporary image root');
			}

			define('DIR_IMAGE', $root . '/');
		}

		$file = rtrim(DIR_IMAGE, '/') . '/source-' . getmypid() . '.png';
		$replacement = $file . '.new';
		$real = realpath(dirname($file)) . '/' . basename($file);
		$key = sha1($real);
		$marker = rtrim(DIR_IMAGE, '/') . '/cache/meta/hash/' . substr($key, 0, 2) . '/' . $key . '.txt';

		try {
			file_put_contents($file, str_repeat('A', 1024));

			$first = Image::getCacheHash($file);
			Assert::same(substr(md5(str_repeat('A', 1024)), 0, 8), $first, 'must preserve the md5-based cache hash');
			Assert::same($first, Image::getCacheHash($file), 'repeat call must return the same hash');
			Assert::true(is_file($marker), 'metadata marker must be written');

			$markerText = (string)@file_get_contents($marker);
			Assert::contains($first, $markerText, 'marker must store the hash');

			// Same size and potentially same mtime second, but a new inode.
			file_put_contents($replacement, str_repeat('B', 1024));
			rename($replacement, $file);

			$second = Image::getCacheHash($file);
			Assert::notSame($first, $second, 'replacing the source must change the URL hash');
			Assert::same(substr(md5(str_repeat('B', 1024)), 0, 8), $second, 'replacement must be hashed from its new content');
			Assert::contains($second, (string)@file_get_contents($marker), 'marker must be refreshed');

			Assert::same('00000000', Image::getCacheHash(sys_get_temp_dir() . '/dc-image-missing-' . getmypid() . '.png'));
		} finally {
			@unlink($file);
			@unlink($replacement);
			@unlink($marker);
			@rmdir(dirname($marker));
			@rmdir(dirname($marker, 2));
			@rmdir(dirname($marker, 3));

			if ($ownsRoot) {
				@rmdir($root . '/cache');
				@rmdir($root);
			}
		}
	},
];
