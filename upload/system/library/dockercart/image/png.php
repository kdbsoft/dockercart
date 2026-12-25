<?php
/**
 * PNG transparency probe driven by chunk structure, not pixel decoding.
 *
 * The image resizer only needs a conservative answer: should a PNG stay PNG
 * instead of being converted to WebP? Reading the PNG signature, IHDR and the
 * chunk headers up to IDAT is enough:
 *
 *  - color type 4/6 declare an alpha channel — treated as transparent;
 *  - any tRNS chunk declares transparency for color types 0/2/3;
 *  - color types 0/2/3 without tRNS are provably opaque.
 *
 * No GD decoding and no full-file read, so the probe costs a couple of header
 * reads even for a multi-megapixel source.
 *
 * @package    DockerCart
 * @subpackage Image
 */

declare(strict_types=1);

namespace Dockercart\Image;

final class Png {
	private const SIGNATURE = "\x89PNG\r\n\x1a\n";

	private const COLOR_GRAYSCALE = 0;
	private const COLOR_TRUECOLOR = 2;
	private const COLOR_INDEXED = 3;
	private const COLOR_GRAYSCALE_ALPHA = 4;
	private const COLOR_TRUECOLOR_ALPHA = 6;

	/**
	 * Does the PNG declare or allow transparency?
	 *
	 * Missing, unreadable, truncated or malformed files return false, matching
	 * the previous decoder-based probe which failed closed on unreadable PNGs.
	 * A valid alpha-channel PNG is reported as transparent even if all of its
	 * pixels happen to be opaque: inspecting actual alpha values would require
	 * decoding the image, which is exactly what this probe avoids.
	 *
	 * @param string $file Absolute path to the file.
	 */
	public static function hasTransparency(string $file): bool {
		if (!is_file($file) || !is_readable($file)) {
			return false;
		}

		$handle = @fopen($file, 'rb');

		if ($handle === false) {
			return false;
		}

		try {
			$signature = fread($handle, strlen(self::SIGNATURE));

			if (!is_string($signature) || $signature !== self::SIGNATURE) {
				return false;
			}

			$header = self::readChunkHeader($handle);

			if ($header === null || $header[1] !== 'IHDR' || $header[0] !== 13) {
				return false;
			}

			$ihdr = fread($handle, 13);

			if (!is_string($ihdr) || strlen($ihdr) !== 13) {
				return false;
			}

			// Skip the IHDR CRC.
			if (fseek($handle, 4, SEEK_CUR) !== 0) {
				return false;
			}

			$color_type = ord($ihdr[9]);

			if ($color_type === self::COLOR_GRAYSCALE_ALPHA || $color_type === self::COLOR_TRUECOLOR_ALPHA) {
				return true;
			}

			if ($color_type !== self::COLOR_GRAYSCALE && $color_type !== self::COLOR_TRUECOLOR && $color_type !== self::COLOR_INDEXED) {
				return false;
			}

			while (true) {
				$chunk = self::readChunkHeader($handle);

				if ($chunk === null) {
					return false;
				}

				[$length, $type] = $chunk;

				if ($type === 'tRNS') {
					return true;
				}

				if ($type === 'IDAT' || $type === 'IEND') {
					return false;
				}

				// Chunk data plus its 4-byte CRC.
				if ($length > 0x7FFFFFFF || fseek($handle, $length + 4, SEEK_CUR) !== 0) {
					return false;
				}
			}
		} finally {
			fclose($handle);
		}
	}

	/**
	 * Read a PNG chunk length and type.
	 *
	 * @param resource $handle
	 * @return array{int, string}|null
	 */
	private static function readChunkHeader($handle): ?array {
		$bytes = fread($handle, 8);

		if (!is_string($bytes) || strlen($bytes) !== 8) {
			return null;
		}

		$header = unpack('Nlength/a4type', $bytes);

		if ($header === false) {
			return null;
		}

		$length = (int)$header['length'];

		// PNG limits chunk lengths to 2^31-1 bytes.
		if ($length > 0x7FFFFFFF) {
			return null;
		}

		return [$length, (string)$header['type']];
	}
}
