<?php
class ModelToolImage extends Model {
	/**
	 * Resize an image and return its public URL.
	 *
	 * The resize strategy is controlled by the active theme setting
	 * `theme_<theme>_image_resize_mode` (values: 'contain' | 'cover' | 'hybrid'),
	 * with the dockercart key as a fallback for themes that do not declare it.
	 *
	 * 'contain' (default) — fit inside the rectangle, pad with background.
	 * 'cover'             — fill and crop from center, no padding.
	 *
	 * @param  string $filename  Relative path inside DIR_IMAGE.
	 * @param  int    $width
	 * @param  int    $height
	 * @param  string $strategy  Override strategy; empty = read from config.
	 * @param  bool   $skip_webp  Skip WebP conversion for this image.
	 * @return string|null
	 */
	public function resize($filename, $width, $height, $strategy = '', $skip_webp = false) {
		// Theme image sizes are admin-editable and a theme may legitimately not
		// define one. Image::resize() declares int parameters, so a null/0 setting
		// would throw a TypeError (or build a 0x0 canvas) and take the whole page
		// down - normalise here and fall back to a sane default instead.
		$width = (int)$width;
		$height = (int)$height;

		if ($width < 1 || $height < 1) {
			$width = 200;
			$height = 200;
		}

		if (!is_file(DIR_IMAGE . $filename) || substr(str_replace('\\', '/', realpath(DIR_IMAGE . $filename)), 0, strlen(DIR_IMAGE)) != str_replace('\\', '/', DIR_IMAGE)) {
			return;
		}

		// Determine strategy: caller can override, otherwise use theme setting.
		if ($strategy === '') {
			$strategy = $this->themeSetting('image_resize_mode', 'contain');
		}
		$strategy = ($strategy === 'cover' || $strategy === 'hybrid') ? $strategy : 'contain';

		$source_extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
		$webp_enabled = (bool)$this->themeSetting('image_webp_status', false);
		$webp_quality = (int)$this->themeSetting('image_webp_quality', 90);

		if ($webp_quality < 1 || $webp_quality > 100) {
			$webp_quality = 90;
		}

		$webp_supported = function_exists('imagewebp') && function_exists('imagecreatefromwebp');

		// Keep PNGs that declare alpha or tRNS (checked from PNG chunks, without
		// decoding) as the original format; convert only provably opaque PNGs to WebP.
		if ($source_extension === 'png' && !$skip_webp && $webp_enabled && $webp_supported) {
			$skip_webp = Image::hasTransparency(DIR_IMAGE . $filename);
		}

		$target_extension = ($webp_enabled && $webp_supported && !$skip_webp) ? 'webp' : $source_extension;

		$image_old = $filename;
		// Cover/hybrid images get a distinct cache filename to avoid collisions with contain.
		// The hybrid suffix is versioned so cached results from the old border-average
		// classifier are regenerated with the smart planner.
		if ($strategy === 'cover') {
			$suffix = '-cover';
		} elseif ($strategy === 'hybrid') {
			$suffix = '-hybrid2';
		} else {
			$suffix = '';
		}
		if ($target_extension === 'webp') {
			$suffix .= '-webp-q' . $webp_quality;
		}

		// Content hash for CDN cache-busting: URL changes when source changes.
		$hash = Image::getCacheHash(DIR_IMAGE . $image_old);

		$cache_base = 'cache/' . utf8_substr($filename, 0, utf8_strrpos($filename, '.')) . '-' . (int)$width . 'x' . (int)$height . $suffix;
		$image_new = $cache_base . '-' . $hash . '.' . $target_extension;

		if (!is_file(DIR_IMAGE . $image_new) || (filemtime(DIR_IMAGE . $image_old) > filemtime(DIR_IMAGE . $image_new))) {
			if ($source_extension === 'svg') {
				if ($this->request->server['HTTPS']) {
					return $this->config->get('config_ssl') . 'image/' . $image_old;
				} else {
					return $this->config->get('config_url') . 'image/' . $image_old;
				}
			}

			$image_info = getimagesize(DIR_IMAGE . $image_old);
			if ($image_info === false) {
				if ($this->request->server['HTTPS']) {
					return $this->config->get('config_ssl') . 'image/' . $image_old;
				} else {
					return $this->config->get('config_url') . 'image/' . $image_old;
				}
			}
			list($width_orig, $height_orig, $image_type) = $image_info;

			if (!in_array($image_type, array(IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP))) {
				if ($this->request->server['HTTPS']) {
					return $this->config->get('config_ssl') . 'image/' . $image_old;
				} else {
					return $this->config->get('config_url') . 'image/' . $image_old;
				}
			}

			$path = '';
			$cache_path_ready = true;

			$directories = explode('/', dirname($image_new));

			foreach ($directories as $directory) {
				$path = $path . '/' . $directory;

				if (!is_dir(DIR_IMAGE . $path)) {
					if (!@mkdir(DIR_IMAGE . $path, 0777) && !is_dir(DIR_IMAGE . $path)) {
						error_log('Error: Could not create image cache directory: ' . DIR_IMAGE . $path);
						$cache_path_ready = false;
						break;
					}
				}
			}

			if (!$cache_path_ready) {
				$image_new = $image_old;
			}

			if ($cache_path_ready && $image_type == IMAGETYPE_WEBP && !$webp_supported) {
				// Server GD has no WebP decode support: don't crash, return original image URL.
				$image_new = $image_old;
			} elseif ($cache_path_ready && ($width_orig != $width || $height_orig != $height || $target_extension != $source_extension)) {
				$image = new Image(DIR_IMAGE . $image_old);

				if (!$image->getImage()) {
					$image_new = $image_old;
				} else {
					$image->resize($width, $height, '', $strategy);
					$image->save(DIR_IMAGE . $image_new, $webp_quality);
				}
			} elseif ($cache_path_ready) {
				copy(DIR_IMAGE . $image_old, DIR_IMAGE . $image_new);
			}

			// Cleanup: remove stale cache files for this dimension (old hash + legacy no-hash)
			if ($image_new !== $image_old) {
				$cleanup_base = DIR_IMAGE . $cache_base;
				$legacy = $cleanup_base . '.' . $target_extension;
				if (is_file($legacy)) {
					@unlink($legacy);
				}
				foreach (glob($cleanup_base . '-*.' . $target_extension) as $old_path) {
					if (is_file($old_path) && $old_path !== DIR_IMAGE . $image_new) {
						@unlink($old_path);
					}
				}
			}
		}

		$image_new = str_replace(' ', '%20', $image_new);  // fix bug when attach image on email (gmail.com). it is automatic changing space " " to +

		if ($this->request->server['HTTPS']) {
			return $this->config->get('config_ssl') . 'image/' . $image_new;
		} else {
			return $this->config->get('config_url') . 'image/' . $image_new;
		}
	}

	/**
	 * Convert an image to WebP without changing its dimensions.
	 *
	 * Returns the URL of the converted (cache) file when WebP conversion is
	 * enabled and the source is a candidate; falls back to the original image
	 * URL otherwise.
	 *
	 * @param  string $filename  Relative path inside DIR_IMAGE.
	 * @return string            Public URL of the (converted) image.
	 */
	public function convert(string $filename): string {
		if (!is_file(DIR_IMAGE . $filename) || substr(str_replace('\\', '/', realpath(DIR_IMAGE . $filename)), 0, strlen(DIR_IMAGE)) != str_replace('\\', '/', DIR_IMAGE)) {
			// Fallback: return original URL (file doesn't exist or is outside image dir)
			if ($this->request->server['HTTPS']) {
				return $this->config->get('config_ssl') . 'image/' . $filename;
			}

			return $this->config->get('config_url') . 'image/' . $filename;
		}

		$source_extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

		// Check whether WebP conversion is enabled
		$webp_enabled  = (bool)$this->themeSetting('image_webp_status', false);
		$webp_quality  = (int)$this->themeSetting('image_webp_quality', 90);

		if ($webp_quality < 1 || $webp_quality > 100) {
			$webp_quality = 90;
		}

		$webp_supported = function_exists('imagewebp') && function_exists('imagecreatefromwebp');

		// Decide whether we should actually convert to WebP
		$should_convert = $webp_enabled
			&& $webp_supported
			&& $source_extension !== 'webp'
			&& !($source_extension === 'png' && Image::hasTransparency(DIR_IMAGE . $filename));

		if (!$should_convert) {
			if ($this->request->server['HTTPS']) {
				return $this->config->get('config_ssl') . 'image/' . $filename;
			}

			return $this->config->get('config_url') . 'image/' . $filename;
		}

		// Build target cache path (with content hash for cache-busting)
		$cache_base = 'cache/' . utf8_substr($filename, 0, utf8_strrpos($filename, '.')) . '-webp-q' . $webp_quality;
		$hash = Image::getCacheHash(DIR_IMAGE . $filename);
		$target_file = $cache_base . '-' . $hash . '.webp';

		// Regenerate if source is newer than cached version
		if (!is_file(DIR_IMAGE . $target_file) || filemtime(DIR_IMAGE . $filename) > filemtime(DIR_IMAGE . $target_file)) {
			$dir = dirname(DIR_IMAGE . $target_file);

			if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
				error_log('ModelToolImage::convert: Could not create cache directory: ' . $dir);

				if ($this->request->server['HTTPS']) {
					return $this->config->get('config_ssl') . 'image/' . $filename;
				}

				return $this->config->get('config_url') . 'image/' . $filename;
			}

			Image::convertToFormat(DIR_IMAGE . $filename, DIR_IMAGE . $target_file, $webp_quality);

			// Cleanup: remove stale cache files for this dimension
			$cleanup_base = DIR_IMAGE . $cache_base;
			$legacy = $cleanup_base . '.webp';
			if (is_file($legacy)) {
				@unlink($legacy);
			}
			foreach (glob($cleanup_base . '-*.webp') as $old_path) {
				if (is_file($old_path) && $old_path !== DIR_IMAGE . $target_file) {
					@unlink($old_path);
				}
			}
		}

		// If the cache file exists, serve it; otherwise fall back to original
		if (is_file(DIR_IMAGE . $target_file)) {
			$image_new = str_replace(' ', '%20', $target_file);

			if ($this->request->server['HTTPS']) {
				return $this->config->get('config_ssl') . 'image/' . $image_new;
			}

			return $this->config->get('config_url') . 'image/' . $image_new;
		}

		if ($this->request->server['HTTPS']) {
			return $this->config->get('config_ssl') . 'image/' . $filename;
		}

		return $this->config->get('config_url') . 'image/' . $filename;
	}

	/**
	 * Read a theme image setting for the active theme (`config_theme`).
	 *
	 * Themes declare their own `theme_<code>_image_*` settings; reading
	 * `theme_dockercart_*` hardcoded made the resize-mode/WebP forms of other
	 * themes no-ops. Unknown/legacy themes keep the dockercart value as fallback.
	 *
	 * @param  string $suffix  Setting suffix after `theme_<code>_`.
	 * @param  mixed  $default Used when neither key has a non-empty value.
	 * @return mixed
	 */
	private function themeSetting(string $suffix, $default = null) {
		$theme = (string)$this->config->get('config_theme');

		if ($theme !== '') {
			$value = $this->config->get('theme_' . $theme . '_' . $suffix);

			if ($value !== null && $value !== '') {
				return $value;
			}
		}

		$value = $this->config->get('theme_dockercart_' . $suffix);

		if ($value !== null && $value !== '') {
			return $value;
		}

		return $default;
	}
}
