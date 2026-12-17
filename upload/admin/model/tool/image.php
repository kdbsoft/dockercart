<?php
class ModelToolImage extends Model {
	/**
	 * Resize an image (admin side) and return its public URL.
	 *
	 * Strategy is read from the active theme's `theme_<theme>_image_resize_mode`
	 * setting, falling back to `theme_dockercart_image_resize_mode` for themes
	 * that do not declare it.
	 * 'contain' (default) — pad with background.
	 * 'cover'             — fill and crop from center.
	 *
	 * @param  string $filename  Relative path inside DIR_IMAGE.
	 * @param  int    $width
	 * @param  int    $height
	 * @param  string $strategy  Override strategy; empty = read from config.
	 * @return string|null
	 */
	public function resize($filename, $width, $height, $strategy = '') {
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

		$extension = pathinfo($filename, PATHINFO_EXTENSION);

		$image_old = $filename;
		// The hybrid suffix is versioned so cached results from the old classifier
		// are regenerated with the smart planner.
		if ($strategy === 'cover') {
			$suffix = '-cover';
		} elseif ($strategy === 'hybrid') {
			$suffix = '-hybrid2';
		} else {
			$suffix = '';
		}

		// Content hash for CDN cache-busting
		$hash = Image::getCacheHash(DIR_IMAGE . $image_old);

		$cache_base = 'cache/' . utf8_substr($filename, 0, utf8_strrpos($filename, '.')) . '-' . $width . 'x' . $height . $suffix;
		$image_new = $cache_base . '-' . $hash . '.' . $extension;

		if (!is_file(DIR_IMAGE . $image_new) || (filemtime(DIR_IMAGE . $image_old) > filemtime(DIR_IMAGE . $image_new))) {
			$video_exts = array('mp4', 'webm', 'ogv');

			if (in_array(strtolower($extension), $video_exts)) {
				if ($this->request->server['HTTPS']) {
					return HTTPS_CATALOG . 'image/' . $image_old;
				} else {
					return HTTP_CATALOG . 'image/' . $image_old;
				}
			}

			if (strtolower($extension) === 'svg') {
				if ($this->request->server['HTTPS']) {
					return HTTPS_CATALOG . 'image/' . $image_old;
				} else {
					return HTTP_CATALOG . 'image/' . $image_old;
				}
			}

			list($width_orig, $height_orig, $image_type) = getimagesize(DIR_IMAGE . $image_old);

			if (!in_array($image_type, array(IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP))) {
				if ($this->request->server['HTTPS']) {
					return HTTPS_CATALOG . 'image/' . $image_old;
				} else {
					return HTTP_CATALOG . 'image/' . $image_old;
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

			if ($cache_path_ready && ($width_orig != $width || $height_orig != $height)) {
				$image = new Image(DIR_IMAGE . $image_old);
				$image->resize($width, $height, '', $strategy);
				$image->save(DIR_IMAGE . $image_new);
			} elseif ($cache_path_ready) {
				copy(DIR_IMAGE . $image_old, DIR_IMAGE . $image_new);
			}

			// Cleanup: remove stale cache files for this dimension (old hash + legacy no-hash)
			if ($image_new !== $image_old) {
				$cleanup_base = DIR_IMAGE . $cache_base;
				$legacy = $cleanup_base . '.' . $extension;
				if (is_file($legacy)) {
					@unlink($legacy);
				}
				foreach (glob($cleanup_base . '-*.' . $extension) as $old_path) {
					if (is_file($old_path) && $old_path !== DIR_IMAGE . $image_new) {
						@unlink($old_path);
					}
				}
			}
		}

		if ($this->request->server['HTTPS']) {
			return HTTPS_CATALOG . 'image/' . $image_new;
		} else {
			return HTTP_CATALOG . 'image/' . $image_new;
		}
	}

	/**
	 * Read a theme image setting for the active theme (`config_theme`).
	 *
	 * Themes declare their own `theme_<code>_image_*` settings; reading
	 * `theme_dockercart_*` hardcoded made the resize-mode forms of other themes
	 * no-ops. Unknown/legacy themes keep the dockercart value as fallback.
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
