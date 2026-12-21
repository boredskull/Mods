<?php

/**
 * Skull Gallery for SMF 2.1 - file pipeline
 *
 * Validates uploads, stores originals outside the theme folders, builds
 * thumbnail / medium / poster variants (WebP, AVIF or JPEG), applies
 * watermarks, reads EXIF, strips GPS from originals, computes exact and
 * perceptual hashes for duplicate detection, and streams files with
 * permission checks, caching headers and byte ranges for video seeking.
 *
 * @package SkullGallery
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

class SkullGalleryImage
{
	protected static $mimes = array(
		'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
		'avif' => 'image/avif', 'bmp' => 'image/bmp',
		'mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime', 'ogv' => 'video/ogg',
		'mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg', 'oga' => 'audio/ogg', 'm4a' => 'audio/mp4', 'wav' => 'audio/wav', 'flac' => 'audio/flac',
	);

	/* ------------------------------------------------------------------
	 * Paths
	 * ---------------------------------------------------------------- */

	public static function dir($file)
	{
		return SkullGallery::storagePath() . '/' . substr($file, 0, 2);
	}

	public static function path(array $media, $variant = 'o')
	{
		$dir = self::dir($media['file']);
		if ($variant === 'o')
			return $dir . '/' . $media['file'] . '.' . $media['ext'];
		return $dir . '/' . $media['file'] . '_' . $variant . '.' . $media['variant_ext'];
	}

	public static function newName()
	{
		return bin2hex(random_bytes(16));
	}

	public static function variantFormat()
	{
		$f = SkullGallery::setting('mg_variant_format', 'webp');
		if ($f === 'avif' && function_exists('imageavif'))
			return 'avif';
		if (in_array($f, array('webp', 'avif'), true) && function_exists('imagewebp'))
			return 'webp';
		return 'jpg';
	}

	public static function extList($key)
	{
		$defaults = array(
			'mg_image_ext' => 'jpg,jpeg,png,gif,webp,avif,bmp',
			'mg_video_ext' => 'mp4,webm,mov,m4v,ogv',
			'mg_audio_ext' => 'mp3,ogg,oga,m4a,wav,flac',
		);
		$list = array();
		foreach (explode(',', strtolower((string) SkullGallery::setting($key, $defaults[$key]))) as $e)
		{
			$e = trim($e, " .\t");
			if ($e !== '' && isset(self::$mimes[$e]))
				$list[] = $e;
		}
		return $list;
	}

	public static function typeForExt($ext)
	{
		$ext = strtolower($ext);
		if (in_array($ext, self::extList('mg_image_ext'), true))
			return 'image';
		if (in_array($ext, self::extList('mg_video_ext'), true))
			return 'video';
		if (in_array($ext, self::extList('mg_audio_ext'), true))
			return 'audio';
		return '';
	}

	public static function acceptList()
	{
		$out = array();
		foreach (array('mg_image_ext', 'mg_video_ext', 'mg_audio_ext') as $k)
			foreach (self::extList($k) as $e)
				$out[] = '.' . $e;
		return implode(',', $out);
	}

	/* ------------------------------------------------------------------
	 * Ingest
	 * ---------------------------------------------------------------- */

	/**
	 * Validate a file and store it with its variants.
	 *
	 * @param string $tmp     Uploaded (or imported) file path
	 * @param string $name    Original file name
	 * @param array  $opts    move (bool), poster (path), width, height, duration (client hints for video)
	 * @return array|string   Column values, or an error language key
	 */
	public static function ingest($tmp, $name, array $opts = array())
	{
		if (!is_file($tmp) || !is_readable($tmp))
			return 'mg_err_upload';

		$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
		if ($ext === 'jpeg')
			$ext = 'jpg';
		$type = self::typeForExt($ext);
		if ($type === '')
			return 'mg_err_type';

		$size = filesize($tmp);
		$max = ($type === 'image' ? (int) SkullGallery::setting('mg_max_filesize', 20480) : (int) SkullGallery::setting('mg_max_video_size', 204800)) * 1024;
		if ($max > 0 && $size > $max)
			return 'mg_err_too_big';
		if ($size <= 0)
			return 'mg_err_upload';

		// Content must match the extension.
		$mime = self::sniff($tmp);
		if (!self::mimeMatches($type, $ext, $mime))
			return 'mg_err_type';

		$file = self::newName();
		$dir = self::dir($file);
		if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir))
			return 'mg_err_storage';

		$data = array(
			'type' => $type,
			'file' => $file,
			'ext' => $ext,
			'variant_ext' => self::variantFormat(),
			'mime' => isset(self::$mimes[$ext]) ? self::$mimes[$ext] : $mime,
			'filesize' => $size,
			'width' => 0,
			'height' => 0,
			'duration' => 0,
			'has_poster' => 0,
			'animated' => 0,
			'sha1' => sha1_file($tmp),
			'phash' => '',
			'exif' => '',
			'taken' => 0,
		);

		$dest = $dir . '/' . $file . '.' . $ext;

		if ($type === 'image')
		{
			$info = @getimagesize($tmp);
			if (empty($info) || $info[0] < 1 || $info[1] < 1)
				return 'mg_err_type';

			$mp = (int) SkullGallery::setting('mg_max_pixels', 40);
			if ($mp > 0 && $info[0] * $info[1] > $mp * 1000000)
				return 'mg_err_pixels';

			$exif = self::readExif($tmp, $ext);
			$data['exif'] = empty($exif['data']) ? '' : json_encode($exif['data']);
			$data['taken'] = $exif['taken'];
			$data['animated'] = self::isAnimated($tmp, $ext) ? 1 : 0;

			if (!self::store($tmp, $dest, !empty($opts['move'])))
				return 'mg_err_storage';

			// Originals: strip GPS (JPEG) and optionally downsize.
			$reencode = SkullGallery::setting('mg_strip_gps', 1) && $ext === 'jpg' && (!$exif['inspected'] || $exif['has_gps']);
			$tooBig = SkullGallery::setting('mg_resize_original', 0) && !$data['animated']
				&& ($info[0] > (int) SkullGallery::setting('mg_max_width', 6000) || $info[1] > (int) SkullGallery::setting('mg_max_height', 6000));

			$img = self::load($dest, $ext, $exif['orientation']);
			if ($img === false)
			{
				@unlink($dest);
				return 'mg_err_process';
			}

			if ($reencode || $tooBig)
			{
				$copy = $img;
				if ($tooBig)
					$copy = self::fit($img, (int) SkullGallery::setting('mg_max_width', 6000), (int) SkullGallery::setting('mg_max_height', 6000));
				$saveExt = in_array($ext, array('jpg', 'png', 'webp'), true) ? $ext : 'jpg';
				if ($saveExt !== $ext)
				{
					@unlink($dest);
					$data['ext'] = $ext = $saveExt;
					$data['mime'] = self::$mimes[$ext];
					$dest = $dir . '/' . $file . '.' . $ext;
				}
				$saved = self::save($copy, $dest, $ext, 95);
				if ($copy !== $img)
					imagedestroy($copy);
				clearstatcache(true, $dest);
				if (!$saved || !is_file($dest) || filesize($dest) === 0)
				{
					imagedestroy($img);
					@unlink($dest);
					return 'mg_err_process';
				}
				$data['filesize'] = (int) filesize($dest);
			}

			$data['width'] = imagesx($img);
			$data['height'] = imagesy($img);
			$data['phash'] = self::dhash($img);

			$ok = self::makeVariants($img, $data);
			imagedestroy($img);
			if (!$ok)
			{
				self::deleteFiles($data);
				return 'mg_err_process';
			}
		}
		else
		{
			if (!self::store($tmp, $dest, !empty($opts['move'])))
				return 'mg_err_storage';

			$data['width'] = isset($opts['width']) ? max(0, min(10000, (int) $opts['width'])) : 0;
			$data['height'] = isset($opts['height']) ? max(0, min(10000, (int) $opts['height'])) : 0;
			$data['duration'] = isset($opts['duration']) ? max(0, min(86400 * 2, (int) round((float) $opts['duration']))) : 0;

			if (!empty($opts['poster']) && is_file($opts['poster']))
				self::addPoster($opts['poster'], $data);
		}

		return $data;
	}

	protected static function store($from, $to, $move)
	{
		if ($move)
			$ok = is_uploaded_file($from) ? @move_uploaded_file($from, $to) : @rename($from, $to);
		else
			$ok = @copy($from, $to);

		if ($ok)
			@chmod($to, 0644);
		return $ok;
	}

	public static function sniff($path)
	{
		if (function_exists('finfo_open'))
		{
			$f = finfo_open(FILEINFO_MIME_TYPE);
			$m = finfo_file($f, $path);
			finfo_close($f);
			if ($m)
				return strtolower($m);
		}
		if (function_exists('mime_content_type'))
			return strtolower((string) @mime_content_type($path));

		$info = @getimagesize($path);
		return !empty($info['mime']) ? $info['mime'] : 'application/octet-stream';
	}

	protected static function mimeMatches($type, $ext, $mime)
	{
		if (!isset(self::$mimes[$ext]) || strpos(self::$mimes[$ext], $type . '/') !== 0)
			return false;
		if ($mime === self::$mimes[$ext])
			return true;

		$aliases = array(
			'jpg' => array('image/pjpeg'), 'png' => array('image/x-png'),
			'bmp' => array('image/x-ms-bmp'), 'mp4' => array('application/mp4'),
			'm4v' => array('video/x-m4v', 'application/mp4'),
			'ogv' => array('application/ogg'), 'ogg' => array('application/ogg'),
			'oga' => array('application/ogg'), 'm4a' => array('audio/x-m4a', 'video/mp4', 'application/mp4'),
			'wav' => array('audio/x-wav', 'audio/vnd.wave'), 'flac' => array('audio/x-flac'),
			'mp3' => array('audio/mp3'),
		);
		return isset($aliases[$ext]) && in_array($mime, $aliases[$ext], true);
	}

	/* ------------------------------------------------------------------
	 * Images
	 * ---------------------------------------------------------------- */

	public static function load($path, $ext, $orientation = 1)
	{
		if (!function_exists('imagecreatefromstring'))
			return false;

		$img = false;
		switch ($ext)
		{
			case 'jpg':
			case 'jpeg':
				$img = function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($path) : false;
				break;
			case 'png':
				$img = function_exists('imagecreatefrompng') ? @imagecreatefrompng($path) : false;
				break;
			case 'gif':
				$img = function_exists('imagecreatefromgif') ? @imagecreatefromgif($path) : false;
				break;
			case 'webp':
				$img = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false;
				break;
			case 'avif':
				$img = function_exists('imagecreatefromavif') ? @imagecreatefromavif($path) : false;
				break;
			case 'bmp':
				$img = function_exists('imagecreatefrombmp') ? @imagecreatefrombmp($path) : false;
				break;
		}
		if ($img === false)
		{
			$raw = @file_get_contents($path);
			$img = $raw !== false ? @imagecreatefromstring($raw) : false;
		}
		if ($img === false)
			return false;

		if (!imageistruecolor($img))
			imagepalettetotruecolor($img);
		imagealphablending($img, true);
		imagesavealpha($img, true);

		return self::orient($img, (int) $orientation);
	}

	protected static function orient($img, $o)
	{
		if ($o <= 1 || $o > 8)
			return $img;

		if (in_array($o, array(2, 4, 5, 7), true) && function_exists('imageflip'))
			imageflip($img, IMG_FLIP_HORIZONTAL);

		$angle = array(3 => 180, 4 => 180, 5 => 270, 6 => 270, 7 => 90, 8 => 90);
		if (isset($angle[$o]))
		{
			$r = imagerotate($img, $angle[$o], 0);
			if ($r !== false)
			{
				imagedestroy($img);
				$img = $r;
			}
		}
		return $img;
	}

	/**
	 * Scale to fit inside $w x $h (never enlarges). Returns a new image, or
	 * the same one if it already fits.
	 */
	public static function fit($img, $w, $h)
	{
		$sw = imagesx($img);
		$sh = imagesy($img);
		if ($sw <= $w && $sh <= $h)
			return $img;

		$scale = min($w / $sw, $h / $sh);
		$nw = max(1, (int) round($sw * $scale));
		$nh = max(1, (int) round($sh * $scale));

		$dst = imagecreatetruecolor($nw, $nh);
		imagealphablending($dst, false);
		imagesavealpha($dst, true);
		imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
		imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $sw, $sh);
		imagealphablending($dst, true);

		return $dst;
	}

	public static function save($img, $path, $format, $quality = null)
	{
		$quality = $quality === null ? max(40, min(100, (int) SkullGallery::setting('mg_quality', 85))) : $quality;

		if ($format === 'jpg' || $format === 'jpeg')
		{
			// Flatten transparency onto white.
			$w = imagesx($img);
			$h = imagesy($img);
			$flat = imagecreatetruecolor($w, $h);
			imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
			imagecopy($flat, $img, 0, 0, 0, 0, $w, $h);
			imageinterlace($flat, true);
			$ok = imagejpeg($flat, $path, $quality);
			imagedestroy($flat);
		}
		elseif ($format === 'png')
		{
			imagesavealpha($img, true);
			$ok = imagepng($img, $path, 6);
		}
		elseif ($format === 'webp')
		{
			imagesavealpha($img, true);
			$ok = imagewebp($img, $path, $quality);
		}
		elseif ($format === 'avif')
		{
			imagesavealpha($img, true);
			$ok = imageavif($img, $path, $quality, 6);
		}
		else
			$ok = false;

		if ($ok)
			@chmod($path, 0644);
		return (bool) $ok;
	}

	/**
	 * Build _t (thumbnail) and _m (medium, watermarked) variants.
	 */
	public static function makeVariants($img, array $data, $medium = true)
	{
		$path = self::dir($data['file']) . '/' . $data['file'];
		$fmt = $data['variant_ext'];

		$t = (int) SkullGallery::setting('mg_thumb_size', 480);
		$thumb = self::fit($img, $t, $t);
		$ok = self::save($thumb, $path . '_t.' . $fmt, $fmt);
		if ($thumb !== $img)
			imagedestroy($thumb);

		if ($ok && $medium)
		{
			$m = (int) SkullGallery::setting('mg_medium_size', 1600);
			$mid = self::fit($img, $m, $m);
			if ($mid === $img)
			{
				// Work on a copy so the caller's image stays clean.
				$mid = imagecreatetruecolor(imagesx($img), imagesy($img));
				imagealphablending($mid, false);
				imagesavealpha($mid, true);
				imagecopy($mid, $img, 0, 0, 0, 0, imagesx($img), imagesy($img));
				imagealphablending($mid, true);
			}
			self::watermark($mid);
			$ok = self::save($mid, $path . '_m.' . $fmt, $fmt);
			imagedestroy($mid);
		}

		return $ok;
	}

	/**
	 * Poster image for a video, audio file or embed (from the browser's frame
	 * grab, or a downloaded thumbnail). Builds _p and _t.
	 */
	public static function addPoster($file, array &$data)
	{
		$info = @getimagesize($file);
		if (empty($info) || !in_array($info[2], array(IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF), true))
			return false;
		if ($info[0] * $info[1] > 40000000)
			return false;

		$ext = image_type_to_extension($info[2], false);
		$img = self::load($file, $ext === 'jpeg' ? 'jpg' : $ext);
		if ($img === false)
			return false;

		$path = self::dir($data['file']) . '/' . $data['file'];
		$fmt = $data['variant_ext'];

		$m = (int) SkullGallery::setting('mg_medium_size', 1600);
		$poster = self::fit($img, $m, $m);
		$ok = self::save($poster, $path . '_p.' . $fmt, $fmt);
		if ($poster !== $img)
			imagedestroy($poster);

		$t = (int) SkullGallery::setting('mg_thumb_size', 480);
		$thumb = self::fit($img, $t, $t);
		$ok = $ok && self::save($thumb, $path . '_t.' . $fmt, $fmt);
		if ($thumb !== $img)
			imagedestroy($thumb);

		if ($ok)
		{
			$data['has_poster'] = 1;
			if (empty($data['width']) || empty($data['height']))
			{
				$data['width'] = imagesx($img);
				$data['height'] = imagesy($img);
			}
			if (empty($data['phash']))
				$data['phash'] = self::dhash($img);
		}
		imagedestroy($img);

		return $ok;
	}

	public static function watermark($img)
	{
		$mode = (int) SkullGallery::setting('mg_watermark', 0);
		if ($mode === 0)
			return;

		$w = imagesx($img);
		$h = imagesy($img);
		if (min($w, $h) < (int) SkullGallery::setting('mg_watermark_min', 400))
			return;

		$opacity = max(5, min(100, (int) SkullGallery::setting('mg_watermark_opacity', 60)));
		$pos = (string) SkullGallery::setting('mg_watermark_pos', 'br');
		$margin = max(8, (int) round(min($w, $h) * 0.02));

		if ($mode === 2)
		{
			$src = (string) SkullGallery::setting('mg_watermark_image', '');
			if ($src === '' || !is_file($src))
				return;
			$mark = self::load($src, strtolower(pathinfo($src, PATHINFO_EXTENSION)));
			if ($mark === false)
				return;
			$target = max(32, (int) round($w * max(5, min(60, (int) SkullGallery::setting('mg_watermark_size', 4) * 4)) / 100));
			$scaled = self::fit($mark, $target, $target);
			$mw = imagesx($scaled);
			$mh = imagesy($scaled);
			list ($x, $y) = self::position($pos, $w, $h, $mw, $mh, $margin);
			self::copyAlpha($img, $scaled, $x, $y, $mw, $mh, $opacity);
			if ($scaled !== $mark)
				imagedestroy($scaled);
			imagedestroy($mark);
			return;
		}

		$text = trim((string) SkullGallery::setting('mg_watermark_text', ''));
		if ($text === '')
		{
			global $mbname;
			$text = (string) $mbname;
		}
		if ($text === '')
			return;

		// Build the text on its own layer, then blend it in.
		$fontSize = max(10, (int) round(min($w, $h) * max(1, min(15, (int) SkullGallery::setting('mg_watermark_size', 4))) / 100));
		$font = self::font();
		if ($font !== '' && function_exists('imagettfbbox'))
		{
			$box = imagettfbbox($fontSize, 0, $font, $text);
			$tw = abs($box[2] - $box[0]) + $fontSize;
			$th = abs($box[7] - $box[1]) + $fontSize;
			$layer = self::blank($tw, $th);
			$shadow = imagecolorallocatealpha($layer, 0, 0, 0, 70);
			$white = imagecolorallocatealpha($layer, 255, 255, 255, 0);
			$bx = (int) ($fontSize / 2);
			$by = (int) ($th - $fontSize / 2 - abs($box[1]));
			imagettftext($layer, $fontSize, 0, $bx + 2, $by + 2, $shadow, $font, $text);
			imagettftext($layer, $fontSize, 0, $bx, $by, $white, $font, $text);
		}
		else
		{
			// Built-in bitmap font, scaled up.
			$small = self::blank(imagefontwidth(5) * strlen($text) + 4, imagefontheight(5) + 4);
			imagestring($small, 5, 3, 3, $text, imagecolorallocatealpha($small, 0, 0, 0, 60));
			imagestring($small, 5, 2, 2, $text, imagecolorallocatealpha($small, 255, 255, 255, 0));
			$scale = max(1, $fontSize / imagefontheight(5));
			$tw = (int) (imagesx($small) * $scale);
			$th = (int) (imagesy($small) * $scale);
			$layer = self::blank($tw, $th);
			imagecopyresampled($layer, $small, 0, 0, 0, 0, $tw, $th, imagesx($small), imagesy($small));
			imagedestroy($small);
		}

		if ($tw > $w - 2 * $margin)
		{
			$scaled = self::fit($layer, $w - 2 * $margin, $h);
			if ($scaled !== $layer)
			{
				imagedestroy($layer);
				$layer = $scaled;
			}
		}
		$tw = imagesx($layer);
		$th = imagesy($layer);

		$faded = self::fade($layer, $opacity);
		imagealphablending($img, true);
		if ($pos === 'tile')
		{
			$row = 0;
			for ($y = $margin; $y < $h; $y += $th * 3, $row++)
				for ($x = $margin + ($row % 2) * (int) ($tw / 2); $x < $w; $x += $tw * 2)
					imagecopy($img, $faded, (int) $x, (int) $y, 0, 0, $tw, $th);
		}
		else
		{
			list ($x, $y) = self::position($pos, $w, $h, $tw, $th, $margin);
			imagecopy($img, $faded, $x, $y, 0, 0, $tw, $th);
		}
		imagedestroy($faded);
		imagedestroy($layer);
	}

	protected static function blank($w, $h)
	{
		$im = imagecreatetruecolor(max(1, (int) $w), max(1, (int) $h));
		imagealphablending($im, false);
		imagesavealpha($im, true);
		imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
		imagealphablending($im, true);
		return $im;
	}

	protected static function font()
	{
		global $settings;

		$f = (string) SkullGallery::setting('mg_watermark_font', '');
		if ($f !== '' && is_file($f))
			return $f;

		$dirs = array();
		if (!empty($settings['default_theme_dir']))
			$dirs[] = $settings['default_theme_dir'] . '/fonts';
		$dirs[] = '/usr/share/fonts/truetype/dejavu';
		foreach ($dirs as $d)
			foreach (array('DejaVuSans-Bold.ttf', 'DejaVuSans.ttf') as $n)
				if (is_file($d . '/' . $n))
					return $d . '/' . $n;
		foreach ($dirs as $d)
			if (is_dir($d) && ($g = glob($d . '/*.ttf')))
				return $g[0];

		return '';
	}

	protected static function position($pos, $w, $h, $mw, $mh, $m)
	{
		$map = array(
			'tl' => array($m, $m), 'tc' => array(($w - $mw) / 2, $m), 'tr' => array($w - $mw - $m, $m),
			'cl' => array($m, ($h - $mh) / 2), 'cc' => array(($w - $mw) / 2, ($h - $mh) / 2), 'cr' => array($w - $mw - $m, ($h - $mh) / 2),
			'bl' => array($m, $h - $mh - $m), 'bc' => array(($w - $mw) / 2, $h - $mh - $m), 'br' => array($w - $mw - $m, $h - $mh - $m),
		);
		$p = isset($map[$pos]) ? $map[$pos] : $map['br'];
		return array((int) max(0, $p[0]), (int) max(0, $p[1]));
	}

	/**
	 * imagecopymerge() loses alpha; this keeps the watermark's own
	 * transparency and applies an overall opacity.
	 */
	protected static function fade($src, $opacity)
	{
		$w = imagesx($src);
		$h = imagesy($src);
		$tmp = self::blank($w, $h);
		imagealphablending($tmp, false);
		for ($i = 0; $i < $w; $i++)
			for ($j = 0; $j < $h; $j++)
			{
				$c = imagecolorat($src, $i, $j);
				$a = ($c >> 24) & 0x7F;
				$na = (int) (127 - (127 - $a) * $opacity / 100);
				imagesetpixel($tmp, $i, $j, ($c & 0xFFFFFF) | ($na << 24));
			}
		return $tmp;
	}

	protected static function copyAlpha($dst, $src, $x, $y, $w, $h, $opacity)
	{
		$faded = self::fade($src, max(0, min(100, $opacity)));
		imagealphablending($dst, true);
		imagecopy($dst, $faded, $x, $y, 0, 0, $w, $h);
		imagedestroy($faded);
	}

	/**
	 * 64-bit difference hash, as 16 hex characters.
	 */
	public static function dhash($img)
	{
		$small = imagecreatetruecolor(9, 8);
		imagecopyresampled($small, $img, 0, 0, 0, 0, 9, 8, imagesx($img), imagesy($img));

		$bits = '';
		for ($y = 0; $y < 8; $y++)
		{
			$prev = null;
			for ($x = 0; $x < 9; $x++)
			{
				$c = imagecolorat($small, $x, $y);
				$l = (($c >> 16) & 0xFF) * 0.299 + (($c >> 8) & 0xFF) * 0.587 + ($c & 0xFF) * 0.114;
				if ($prev !== null)
					$bits .= $l > $prev ? '1' : '0';
				$prev = $l;
			}
		}
		imagedestroy($small);

		$hex = '';
		foreach (str_split($bits, 4) as $nibble)
			$hex .= dechex(bindec($nibble));
		return $hex;
	}

	public static function hamming($a, $b)
	{
		if (strlen($a) !== 16 || strlen($b) !== 16)
			return 64;
		$d = 0;
		for ($i = 0; $i < 16; $i++)
		{
			$x = hexdec($a[$i]) ^ hexdec($b[$i]);
			$d += substr_count(decbin($x), '1');
		}
		return $d;
	}

	public static function isAnimated($path, $ext)
	{
		if (!in_array($ext, array('gif', 'webp'), true))
			return false;

		$fh = @fopen($path, 'rb');
		if (!$fh)
			return false;

		if ($ext === 'webp')
		{
			$head = fread($fh, 64);
			fclose($fh);
			return strpos($head, 'ANIM') !== false || strpos($head, 'ANMF') !== false;
		}

		$frames = 0;
		while (!feof($fh) && $frames < 2)
		{
			$chunk = fread($fh, 1024 * 100);
			$frames += preg_match_all('#\x00\x21\xF9\x04.{4}\x00(\x2C|\x21)#s', $chunk, $m);
		}
		fclose($fh);

		return $frames > 1;
	}

	/**
	 * Selected EXIF fields, the capture time, orientation and whether GPS is present.
	 */
	public static function readExif($path, $ext)
	{
		$out = array('data' => array(), 'taken' => 0, 'orientation' => 1, 'has_gps' => false, 'inspected' => false);
		if ($ext !== 'jpg' || !function_exists('exif_read_data'))
			return $out;

		$e = @exif_read_data($path, 'ANY_TAG', false);
		if (empty($e) || !is_array($e))
			return $out;

		$out['inspected'] = true;
		$out['orientation'] = isset($e['Orientation']) ? (int) $e['Orientation'] : 1;
		$out['has_gps'] = isset($e['GPSLatitude']) || isset($e['GPSLongitude']) || (isset($e['SectionsFound']) && strpos($e['SectionsFound'], 'GPS') !== false);

		if (!SkullGallery::setting('mg_keep_exif', 1))
			return $out;

		$clean = function ($v) {
			return is_string($v) ? trim(preg_replace('~[^\P{C}]+~u', '', mb_convert_encoding($v, 'UTF-8', 'UTF-8'))) : $v;
		};
		$num = function ($v) {
			if (is_array($v))
				$v = count($v) === 2 && is_int(reset($v)) && is_int(end($v)) ? reset($v) . '/' . end($v) : reset($v);
			if (is_string($v) && strpos($v, '/') !== false)
			{
				list ($a, $b) = array_map('floatval', explode('/', $v, 2));
				return $b != 0 ? $a / $b : 0;
			}
			return (float) $v;
		};

		$d = array();
		if (!empty($e['Make']))
			$d['make'] = mb_substr($clean($e['Make']), 0, 60);
		if (!empty($e['Model']))
			$d['model'] = mb_substr($clean($e['Model']), 0, 60);
		$lens = isset($e['UndefinedTag:0xA434']) ? $e['UndefinedTag:0xA434'] : (isset($e['LensModel']) ? $e['LensModel'] : '');
		if (is_string($lens) && $lens !== '')
			$d['lens'] = mb_substr($clean($lens), 0, 80);
		if (!empty($e['FNumber']))
			$d['aperture'] = 'f/' . round($num($e['FNumber']), 1);
		if (!empty($e['ExposureTime']))
		{
			$t = $num($e['ExposureTime']);
			$d['exposure'] = $t > 0 && $t < 1 ? '1/' . round(1 / $t) . 's' : round($t, 1) . 's';
		}
		if (!empty($e['ISOSpeedRatings']))
			$d['iso'] = 'ISO ' . (int) (is_array($e['ISOSpeedRatings']) ? reset($e['ISOSpeedRatings']) : $e['ISOSpeedRatings']);
		if (!empty($e['FocalLength']))
			$d['focal'] = round($num($e['FocalLength'])) . 'mm';
		if (isset($e['Flash']))
			$d['flash'] = ((int) $e['Flash'] & 1) ? 1 : 0;
		if (!empty($e['Software']))
			$d['software'] = mb_substr($clean($e['Software']), 0, 60);

		$taken = !empty($e['DateTimeOriginal']) ? $e['DateTimeOriginal'] : (!empty($e['DateTime']) ? $e['DateTime'] : '');
		if (is_string($taken) && preg_match('~^(\d{4}):(\d\d):(\d\d) (\d\d):(\d\d):(\d\d)~', $taken, $m))
		{
			$ts = gmmktime((int) $m[4], (int) $m[5], (int) $m[6], (int) $m[2], (int) $m[3], (int) $m[1]);
			if ($ts > 0 && $ts < time() + 86400)
				$out['taken'] = $ts;
		}

		if ($out['has_gps'] && SkullGallery::setting('mg_show_gps', 0) && isset($e['GPSLatitude'], $e['GPSLongitude']) && is_array($e['GPSLatitude']) && is_array($e['GPSLongitude']))
		{
			$deg = function ($arr, $ref) use ($num) {
				$v = $num($arr[0]) + (isset($arr[1]) ? $num($arr[1]) / 60 : 0) + (isset($arr[2]) ? $num($arr[2]) / 3600 : 0);
				return in_array($ref, array('S', 'W'), true) ? -$v : $v;
			};
			$d['lat'] = round($deg($e['GPSLatitude'], isset($e['GPSLatitudeRef']) ? $e['GPSLatitudeRef'] : 'N'), 5);
			$d['lng'] = round($deg($e['GPSLongitude'], isset($e['GPSLongitudeRef']) ? $e['GPSLongitudeRef'] : 'E'), 5);
		}

		$out['data'] = $d;
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Maintenance helpers
	 * ---------------------------------------------------------------- */

	public static function deleteFiles(array $media)
	{
		if (empty($media['file']) || !preg_match('~^[a-f0-9]{32}$~', $media['file']))
			return;

		$dir = self::dir($media['file']);
		foreach ((array) glob($dir . '/' . $media['file'] . '*') as $f)
			if (is_file($f))
				@unlink($f);
	}

	/**
	 * Rebuild variants from the original (after settings change or rotation).
	 */
	public static function rebuild(array $media, $rotate = 0)
	{
		if ($media['type'] !== 'image')
			return false;

		$orig = self::path($media, 'o');
		if (!is_file($orig))
			return false;

		$exif = self::readExif($orig, $media['ext']);
		$img = self::load($orig, $media['ext'], $exif['orientation']);
		if ($img === false)
			return false;

		if ($rotate)
		{
			$r = imagerotate($img, -$rotate, 0);
			if ($r !== false)
			{
				imagedestroy($img);
				$img = $r;
			}
			// Store the rotation in the original too (as a re-encode).
			if (in_array($media['ext'], array('jpg', 'png', 'webp'), true) && !$media['animated'])
			{
				self::save($img, $orig, $media['ext'], 95);
				clearstatcache(true, $orig);
			}
		}

		// Remove old variants (the format may have changed).
		foreach ((array) glob(self::dir($media['file']) . '/' . $media['file'] . '_*') as $f)
			@unlink($f);

		$media['variant_ext'] = self::variantFormat();
		$ok = self::makeVariants($img, $media);

		$result = array(
			'variant_ext' => $media['variant_ext'],
			'width' => imagesx($img),
			'height' => imagesy($img),
			'phash' => self::dhash($img),
			'filesize' => (int) filesize($orig),
		);
		imagedestroy($img);

		return $ok ? $result : false;
	}

	/**
	 * Earlier media with the same content (exact) or, on MySQL, a near-identical image.
	 *
	 * @return int[] media ids
	 */
	public static function findDuplicates($sha1, $phash, $excludeId = 0)
	{
		global $smcFunc, $db_type;

		$ids = array();
		$request = $smcFunc['db_query']('', '
			SELECT id_media FROM {db_prefix}mg_media
			WHERE sha1 = {string:sha1} AND id_media != {int:ex}
			LIMIT 5',
			array('sha1' => $sha1, 'ex' => (int) $excludeId)
		);
		while ($row = $smcFunc['db_fetch_row']($request))
			$ids[] = (int) $row[0];
		$smcFunc['db_free_result']($request);

		$distance = (int) SkullGallery::setting('mg_dup_distance', 6);
		if (empty($ids) && $distance > 0 && strlen($phash) === 16 && stripos((string) $db_type, 'mysql') !== false)
		{
			$request = $smcFunc['db_query']('', '
				SELECT id_media FROM {db_prefix}mg_media
				WHERE phash != {string:empty}
					AND id_media != {int:ex}
					AND BIT_COUNT(CAST(CONV(phash, 16, 10) AS UNSIGNED) ^ CAST(CONV({string:hash}, 16, 10) AS UNSIGNED)) <= {int:d}
				LIMIT 5',
				array('empty' => '', 'hash' => $phash, 'ex' => (int) $excludeId, 'd' => $distance, 'db_error_skip' => true)
			);
			if ($request !== false)
			{
				while ($row = $smcFunc['db_fetch_row']($request))
					$ids[] = (int) $row[0];
				$smcFunc['db_free_result']($request);
			}
		}

		return $ids;
	}

	/**
	 * YouTube / Vimeo link to provider + id.
	 */
	public static function parseEmbed($url)
	{
		$url = trim((string) $url);
		if (preg_match('~^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $m))
			return array('provider' => 'youtube', 'id' => $m[1]);
		if (preg_match('~^https?://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d{5,12})~', $url, $m))
			return array('provider' => 'vimeo', 'id' => $m[1]);
		return null;
	}

	/**
	 * Store an embed and download its thumbnail as the poster.
	 *
	 * @return array|string
	 */
	public static function ingestEmbed($provider, $id)
	{
		global $sourcedir;

		require_once($sourcedir . '/Subs-Package.php');

		$data = array(
			'type' => 'embed', 'file' => self::newName(), 'ext' => '', 'variant_ext' => self::variantFormat(), 'mime' => '',
			'filesize' => 0, 'width' => 1280, 'height' => 720, 'duration' => 0, 'has_poster' => 0, 'animated' => 0,
			'sha1' => sha1($provider . ':' . $id), 'phash' => '', 'exif' => '', 'taken' => 0,
			'embed_provider' => $provider, 'embed_id' => $id, 'title' => '',
		);

		$thumb = '';
		if ($provider === 'youtube')
		{
			$thumb = 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg';
			$o = @fetch_web_data('https://www.youtube.com/oembed?format=json&url=' . urlencode('https://www.youtube.com/watch?v=' . $id));
			$o = $o ? json_decode($o, true) : null;
			if (!empty($o['title']))
				$data['title'] = (string) $o['title'];
		}
		else
		{
			$o = @fetch_web_data('https://vimeo.com/api/oembed.json?url=' . urlencode('https://vimeo.com/' . $id));
			$o = $o ? json_decode($o, true) : null;
			if (empty($o))
				return 'mg_err_embed';
			if (!empty($o['thumbnail_url']) && preg_match('~^https://~', $o['thumbnail_url']))
				$thumb = $o['thumbnail_url'];
			if (!empty($o['title']))
				$data['title'] = (string) $o['title'];
			if (!empty($o['width']) && !empty($o['height']))
			{
				$data['width'] = (int) $o['width'];
				$data['height'] = (int) $o['height'];
			}
			if (!empty($o['duration']))
				$data['duration'] = (int) $o['duration'];
		}

		$dir = self::dir($data['file']);
		if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir))
			return 'mg_err_storage';

		if ($thumb !== '')
		{
			$raw = @fetch_web_data($thumb);
			if ($raw)
			{
				$tmp = tempnam(sys_get_temp_dir(), 'mgp');
				file_put_contents($tmp, $raw);
				$data['width'] = $data['height'] = 0;
				self::addPoster($tmp, $data);
				@unlink($tmp);
				if (empty($data['width']))
				{
					$data['width'] = 1280;
					$data['height'] = 720;
				}
			}
		}

		return $data;
	}

	/* ------------------------------------------------------------------
	 * Serving
	 * ---------------------------------------------------------------- */

	public static function serve()
	{
		global $boardurl;

		$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
		$v = isset($_GET['v']) && in_array($_GET['v'], array('t', 'm', 'o', 'p'), true) ? $_GET['v'] : 't';
		$download = !empty($_GET['dl']);

		$media = $id > 0 ? SkullGallery::loadMedia($id) : null;
		if (empty($media))
			self::notFound();

		$canEdit = SkullGallery::canEditMedia($media);
		$canDownload = $canEdit || (allowedTo('mg_download') && $media['allow_download']);

		// Hotlink protection for the larger files.
		if (SkullGallery::setting('mg_hotlink', 0) && $v !== 't' && !empty($_SERVER['HTTP_REFERER']))
		{
			$ref = parse_url($_SERVER['HTTP_REFERER'], PHP_URL_HOST);
			$own = parse_url($boardurl, PHP_URL_HOST);
			if ($ref && $own && strcasecmp($ref, $own) !== 0 && substr(strtolower($ref), -strlen('.' . $own)) !== strtolower('.' . $own))
				self::forbidden();
		}

		if ($media['type'] === 'image')
		{
			if ($v === 'p')
				$v = 'm';
			// Preserve animation for viewers allowed to receive the original.
			if ($v === 'm' && $media['animated'] && $canDownload)
				$v = 'o';
			elseif ($v === 'o' && !$canDownload)
				$v = 'm';
		}
		elseif ($media['type'] === 'embed')
		{
			if (!$media['has_poster'])
				self::placeholder('video');
			$v = $v === 't' ? 't' : 'p';
		}
		else
		{
			if ($v === 'm')
				$v = 'p';
			if (in_array($v, array('t', 'p'), true) && !$media['has_poster'])
				self::placeholder($media['type']);
			if ($download && !$canDownload)
				self::forbidden();
		}

		if ($download && $media['type'] === 'image' && !$canDownload)
			self::forbidden();

		$path = self::path($media, $v);
		if (!is_file($path))
		{
			if ($v !== 'o' && $media['type'] === 'image' && is_file(self::path($media, 'o')))
			{
				// Variant missing (e.g. after a format change): rebuild once.
				$r = self::rebuild($media);
				if ($r)
				{
					global $smcFunc;
					$smcFunc['db_query']('', 'UPDATE {db_prefix}mg_media SET variant_ext = {string:e} WHERE id_media = {int:id}', array('e' => $r['variant_ext'], 'id' => $media['id_media']));
					$media['variant_ext'] = $r['variant_ext'];
					$path = self::path($media, $v);
				}
			}
			if (!is_file($path))
				self::notFound();
		}

		$mime = $v === 'o' ? $media['mime'] : (isset(self::$mimes[$media['variant_ext']]) ? self::$mimes[$media['variant_ext']] : 'image/jpeg');

		// Versioned links (;t=) to approved media in albums anyone can see may be kept by the browser;
		// everything else is rechecked on every request.
		$cacheable = !$download && $v !== 'o' && !empty($_GET['t']) && $media['approved'] && SkullGallery::isPublicAlbum($media['id_album']);

		self::stream($path, $mime, $download ? self::downloadName($media) : '', in_array($media['type'], array('video', 'audio'), true) && $v === 'o', $cacheable);
	}

	protected static function downloadName(array $media)
	{
		$name = $media['original_name'] !== '' ? $media['original_name'] : ($media['title'] !== '' ? $media['title'] : 'media-' . $media['id_media']) . '.' . $media['ext'];
		$name = preg_replace('~[\x00-\x1F\x7F"\\\\/:*?<>|]+~u', '_', $name);
		return $name;
	}

	protected static function endBuffers()
	{
		if (session_status() === PHP_SESSION_ACTIVE)
			@session_write_close();
		while (ob_get_level() > 0 && @ob_end_clean());
		if (function_exists('apache_setenv'))
			@apache_setenv('no-gzip', '1');
		@ini_set('zlib.output_compression', 'Off');
	}

	public static function stream($path, $mime, $downloadName = '', $ranges = false, $cacheable = false)
	{
		self::endBuffers();

		$size = filesize($path);
		$mtime = filemtime($path);
		$etag = '"' . md5($path . $size . $mtime) . '"';

		header('X-Content-Type-Options: nosniff');
		// Recheck the viewer and album permissions before reusing a cached file,
		// unless the file is a versioned link to something anyone may see.
		header('Cache-Control: ' . ($cacheable ? 'private, max-age=604800' : 'private, no-cache'));
		header('ETag: ' . $etag);
		header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');

		if ((isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH']) === $etag)
			|| (!isset($_SERVER['HTTP_IF_NONE_MATCH']) && isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) && strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE']) >= $mtime))
		{
			http_response_code(304);
			exit;
		}

		header('Content-Type: ' . $mime);
		if ($downloadName !== '')
			header('Content-Disposition: attachment; filename="' . rawurlencode($downloadName) . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
		else
			header('Content-Disposition: inline');

		// Let the web server send it if configured.
		$xs = (string) SkullGallery::setting('mg_xsendfile', '');
		if ($xs === 'apache' && !$ranges)
		{
			header('X-Sendfile: ' . $path);
			exit;
		}
		if (strpos($xs, 'nginx:') === 0)
		{
			$prefix = '/' . trim(substr($xs, 6), '/');
			header('X-Accel-Redirect: ' . $prefix . '/' . substr($path, strlen(SkullGallery::storagePath()) + 1));
			exit;
		}

		$start = 0;
		$end = $size - 1;
		if ($ranges)
		{
			header('Accept-Ranges: bytes');
			if (isset($_SERVER['HTTP_RANGE']) && preg_match('~^bytes=(\d*)-(\d*)$~', trim($_SERVER['HTTP_RANGE']), $m))
			{
				if ($m[1] === '' && $m[2] !== '')
				{
					$start = max(0, $size - (int) $m[2]);
				}
				else
				{
					$start = (int) $m[1];
					if ($m[2] !== '')
						$end = min($end, (int) $m[2]);
				}
				if ($start > $end || $start >= $size)
				{
					http_response_code(416);
					header('Content-Range: bytes */' . $size);
					exit;
				}
				http_response_code(206);
				header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
			}
		}

		header('Content-Length: ' . ($end - $start + 1));

		if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'HEAD')
			exit;

		$fh = fopen($path, 'rb');
		if ($start > 0)
			fseek($fh, $start);
		$left = $end - $start + 1;
		@set_time_limit(0);
		while ($left > 0 && !feof($fh) && !connection_aborted())
		{
			$chunk = fread($fh, (int) min(262144, $left));
			echo $chunk;
			$left -= strlen($chunk);
			flush();
		}
		fclose($fh);
		exit;
	}

	public static function placeholder($type)
	{
		self::endBuffers();

		$icons = array(
			'video' => '<path d="M46 38v24l20-12z" fill="#fff"/>',
			'audio' => '<path d="M58 32v26a7 7 0 1 1-4-6.3V40l-14 3v19a7 7 0 1 1-4-6.3V36z" fill="#fff"/>',
		);
		$icon = isset($icons[$type]) ? $icons[$type] : $icons['video'];
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 160 100"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#3b4a6b"/><stop offset="1" stop-color="#6d4c7d"/></linearGradient></defs><rect width="160" height="100" fill="url(#g)"/><g transform="translate(30 0)"><circle cx="50" cy="50" r="26" fill="rgba(255,255,255,.18)"/>' . $icon . '</g></svg>';

		header('Content-Type: image/svg+xml');
		header('Cache-Control: public, max-age=604800');
		header('X-Content-Type-Options: nosniff');
		header('Content-Length: ' . strlen($svg));
		echo $svg;
		exit;
	}

	protected static function notFound()
	{
		self::endBuffers();
		http_response_code(404);
		header('Content-Type: text/plain');
		echo 'Not found';
		exit;
	}

	protected static function forbidden()
	{
		self::endBuffers();
		http_response_code(403);
		header('Content-Type: text/plain');
		echo 'Forbidden';
		exit;
	}
}
