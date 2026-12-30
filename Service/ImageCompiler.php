<?php

namespace VersoBit\ResponsiveSlider\Service;

class ImageCompiler
{
	const JPEG_QUALITY = 85;
	const WEBP_QUALITY = 88;
	const AVIF_QUALITY = 80;

	const FORMAT_CONFIG = [
		'jpeg' => ['extension' => 'jpg', 'mime' => 'image/jpeg', 'quality' => self::JPEG_QUALITY],
		'webp' => ['extension' => 'webp', 'mime' => 'image/webp', 'quality' => self::WEBP_QUALITY],
		'avif' => ['extension' => 'avif', 'mime' => 'image/avif', 'quality' => self::AVIF_QUALITY]
	];

	public function inspectSource(string $sourceFile): ?array
	{
		$imageInfo = @getimagesize($sourceFile);
		$type = $imageInfo[2] ?? null;
		$format = null;

		if ($type === IMAGETYPE_GIF)
		{
			$format = ['extension' => 'gif', 'mime' => 'image/gif'];
		}
		else if ($type === IMAGETYPE_JPEG)
		{
			$format = ['extension' => 'jpg', 'mime' => 'image/jpeg'];
		}
		else if ($type === IMAGETYPE_PNG)
		{
			$format = ['extension' => 'png', 'mime' => 'image/png'];
		}
		else if (defined('IMAGETYPE_WEBP') && $type === IMAGETYPE_WEBP)
		{
			$format = ['extension' => 'webp', 'mime' => 'image/webp'];
		}
		else if (defined('IMAGETYPE_AVIF') && $type === IMAGETYPE_AVIF)
		{
			$format = ['extension' => 'avif', 'mime' => 'image/avif'];
		}

		if (!$format)
		{
			$modernFormat = $this->detectModernSourceFormat($sourceFile);
			if ($modernFormat === 'webp')
			{
				$format = ['extension' => 'webp', 'mime' => 'image/webp'];
			}
			else if ($modernFormat === 'avif')
			{
				$format = ['extension' => 'avif', 'mime' => 'image/avif'];
			}
		}

		if (!$format)
		{
			return null;
		}

		$width = intval($imageInfo[0] ?? 0);
		$height = intval($imageInfo[1] ?? 0);
		if ($width < 1 || $height < 1)
		{
			$dimensions = $this->readSourceDimensions($sourceFile);
			if (!$dimensions)
			{
				return null;
			}
			$width = $dimensions[0];
			$height = $dimensions[1];
		}

		return [
			'extension' => $format['extension'],
			'mime' => $format['mime'],
			'width' => $width,
			'height' => $height
		];
	}

	public function isFormatSupported(string $format): bool
	{
		if (!isset(self::FORMAT_CONFIG[$format]))
		{
			return false;
		}

		if (class_exists('Imagick') && \Imagick::queryFormats(strtoupper($format)))
		{
			return true;
		}

		switch ($format)
		{
			case 'jpeg':
				return function_exists('imagejpeg');

			case 'webp':
				return function_exists('imagewebp');

			case 'avif':
				return function_exists('imageavif');
		}

		return false;
	}

	public function makeVariant(string $sourceFile, int $targetWidth, string $format): ?array
	{
		if (!$this->isFormatSupported($format) || $targetWidth < 1)
		{
			return null;
		}

		$variant = null;
		// Some ImageMagick/libheif builds drop AVIF alpha. GD preserves it, so
		// transparencies use GD while opaque images retain Imagick's orientation
		// and colour-profile handling.
		if ($format === 'avif' && function_exists('imageavif') && $this->sourceHasAlpha($sourceFile))
		{
			$variant = $this->makeGdVariant($sourceFile, $targetWidth, $format);
		}

		if (!$variant && class_exists('Imagick') && \Imagick::queryFormats(strtoupper($format)))
		{
			$variant = $this->makeImagickVariant($sourceFile, $targetWidth, $format);
		}

		if (!$variant)
		{
			$variant = $this->makeGdVariant($sourceFile, $targetWidth, $format);
		}

		if (!$variant || !is_file($variant['temp_path']))
		{
			return null;
		}

		$imageInfo = @getimagesize($variant['temp_path']);
		// Before PHP 8.2, getimagesize() can identify AVIF without its dimensions.
		if (PHP_VERSION_ID < 80200 && $format === 'avif' && (empty($imageInfo[0]) || empty($imageInfo[1])))
		{
			$imageInfo = $this->readSourceDimensions($variant['temp_path']);
		}
		if (!$imageInfo || empty($imageInfo[0]) || empty($imageInfo[1]))
		{
			@unlink($variant['temp_path']);
			return null;
		}

		$config = self::FORMAT_CONFIG[$format];
		$variant['format'] = $format;
		$variant['extension'] = $config['extension'];
		$variant['mime'] = $config['mime'];
		$variant['width'] = intval($imageInfo[0]);
		$variant['height'] = intval($imageInfo[1]);
		$variant['size'] = filesize($variant['temp_path']) ?: 0;

		return $variant;
	}

	public static function getFormatConfig(string $format): ?array
	{
		return self::FORMAT_CONFIG[$format] ?? null;
	}

	protected function detectModernSourceFormat(string $sourceFile): ?string
	{
		$handle = @fopen($sourceFile, 'rb');
		if (!$handle)
		{
			return null;
		}

		$header = fread($handle, 128);
		fclose($handle);
		if (strlen($header) >= 12 && substr($header, 0, 4) === 'RIFF' && substr($header, 8, 4) === 'WEBP')
		{
			return 'webp';
		}

		if (strlen($header) >= 16 && substr($header, 4, 4) === 'ftyp')
		{
			$brands = substr($header, 8, 4) . substr($header, 16);
			for ($offset = 0, $length = strlen($brands); $offset + 4 <= $length; $offset += 4)
			{
				$brand = substr($brands, $offset, 4);
				if ($brand === 'avif' || $brand === 'avis')
				{
					return 'avif';
				}
			}
		}

		return null;
	}

	protected function readSourceDimensions(string $sourceFile): ?array
	{
		if (class_exists('Imagick'))
		{
			$image = null;
			try
			{
				$image = new \Imagick($sourceFile);
				$image->setFirstIterator();
				$width = intval($image->getImageWidth());
				$height = intval($image->getImageHeight());
				if ($width > 0 && $height > 0)
				{
					return [$width, $height];
				}
			}
			catch (\Throwable $e) {}
			finally
			{
				if ($image instanceof \Imagick)
				{
					$image->clear();
					$image->destroy();
				}
			}
		}

		if (function_exists('imagecreatefromstring'))
		{
			$data = @file_get_contents($sourceFile);
			$image = $data !== false ? @imagecreatefromstring($data) : false;
			if ($image)
			{
				$width = imagesx($image);
				$height = imagesy($image);
				imagedestroy($image);
				if ($width > 0 && $height > 0)
				{
					return [$width, $height];
				}
			}
		}

		return null;
	}

	protected function makeImagickVariant(string $sourceFile, int $targetWidth, string $format): ?array
	{
		$source = null;
		$image = null;
		$tempFile = null;

		try
		{
			$source = new \Imagick($sourceFile);
			$source->setFirstIterator();
			$image = $source->getImage();

			if (method_exists($image, 'autoOrientImage'))
			{
				$image->autoOrientImage();
			}
			else if (method_exists($image, 'autoOrient'))
			{
				$image->autoOrient();
			}

			if ($targetWidth < $image->getImageWidth())
			{
				$image->thumbnailImage($targetWidth, 0, false, true);
			}

			$profiles = method_exists($image, 'getImageProfiles') ? $image->getImageProfiles('icc') : [];
			$image->stripImage();
			if ($profiles && !empty($profiles['icc']))
			{
				$image->setImageProfile('icc', $profiles['icc']);
			}

			if ($format === 'jpeg' && $image->getImageAlphaChannel())
			{
				$image->setImageBackgroundColor(new \ImagickPixel('white'));
				$image->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);
				$image->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
			}

			$config = self::FORMAT_CONFIG[$format];
			$image->setImageFormat($format);
			$image->setImageCompressionQuality($config['quality']);

			if ($format === 'jpeg')
			{
				$image->setImageCompression(\Imagick::COMPRESSION_JPEG);
				$image->setSamplingFactors(['1x1', '1x1', '1x1']);
			}
			else if ($format === 'webp')
			{
				$image->setOption('webp:method', '6');
				$image->setOption('webp:alpha-quality', '100');
			}
			else if ($format === 'avif')
			{
				// Some ImageMagick/libheif builds only honor the wand-level
				// quality setter for AVIF, so set both forms deliberately.
				$image->setCompressionQuality($config['quality']);
				$image->setOption('heic:speed', '4');
			}

			$tempFile = $this->getTempFile($config['extension']);
			if (!$image->writeImage($tempFile))
			{
				@unlink($tempFile);
				return null;
			}

			return ['temp_path' => $tempFile];
		}
		catch (\Throwable $e)
		{
			if ($tempFile)
			{
				@unlink($tempFile);
			}
			return null;
		}
		finally
		{
			if ($image instanceof \Imagick)
			{
				$image->clear();
				$image->destroy();
			}
			if ($source instanceof \Imagick)
			{
				$source->clear();
				$source->destroy();
			}
		}
	}

	protected function makeGdVariant(string $sourceFile, int $targetWidth, string $format): ?array
	{
		if (!function_exists('imagecreatefromstring'))
		{
			return null;
		}

		$sourceData = @file_get_contents($sourceFile);
		$source = $sourceData !== false ? @imagecreatefromstring($sourceData) : false;
		if (!$source)
		{
			return null;
		}
		$source = $this->autoOrientGdImage($source, $sourceFile);

		$sourceWidth = imagesx($source);
		$sourceHeight = imagesy($source);
		$width = min($sourceWidth, $targetWidth);
		$height = max(1, intval(ceil($sourceHeight * ($width / $sourceWidth))));
		$image = imagecreatetruecolor($width, $height);

		if ($format === 'jpeg')
		{
			$white = imagecolorallocate($image, 255, 255, 255);
			imagefill($image, 0, 0, $white);
		}
		else
		{
			imagealphablending($image, false);
			imagesavealpha($image, true);
			$transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
			imagefill($image, 0, 0, $transparent);
		}

		$copied = imagecopyresampled(
			$image,
			$source,
			0,
			0,
			0,
			0,
			$width,
			$height,
			$sourceWidth,
			$sourceHeight
		);
		imagedestroy($source);

		if (!$copied)
		{
			imagedestroy($image);
			return null;
		}

		$config = self::FORMAT_CONFIG[$format];
		$tempFile = $this->getTempFile($config['extension']);
		$success = false;

		switch ($format)
		{
			case 'jpeg':
				$success = imagejpeg($image, $tempFile, $config['quality']);
				break;

			case 'webp':
				$success = function_exists('imagewebp')
					? imagewebp($image, $tempFile, $config['quality'])
					: false;
				break;

			case 'avif':
				$success = function_exists('imageavif')
					? imageavif($image, $tempFile, $config['quality'], 6)
					: false;
				break;
		}

		imagedestroy($image);
		if (!$success)
		{
			@unlink($tempFile);
			return null;
		}

		return ['temp_path' => $tempFile];
	}

	protected function autoOrientGdImage($image, string $sourceFile)
	{
		if (!function_exists('exif_read_data') || !function_exists('imageflip'))
		{
			return $image;
		}

		$imageInfo = @getimagesize($sourceFile);
		if (!$imageInfo || ($imageInfo[2] ?? null) !== IMAGETYPE_JPEG)
		{
			return $image;
		}

		$exif = @exif_read_data($sourceFile, 'IFD0');
		$orientation = intval($exif['Orientation'] ?? 1);

		switch ($orientation)
		{
			case 2:
				imageflip($image, IMG_FLIP_HORIZONTAL);
				break;

			case 3:
				$image = $this->rotateGdImage($image, 180);
				break;

			case 4:
				imageflip($image, IMG_FLIP_VERTICAL);
				break;

			case 5:
				$image = $this->rotateGdImage($image, -90);
				imageflip($image, IMG_FLIP_HORIZONTAL);
				break;

			case 6:
				$image = $this->rotateGdImage($image, -90);
				break;

			case 7:
				$image = $this->rotateGdImage($image, 90);
				imageflip($image, IMG_FLIP_HORIZONTAL);
				break;

			case 8:
				$image = $this->rotateGdImage($image, 90);
				break;
		}

		return $image;
	}

	protected function rotateGdImage($image, int $angle)
	{
		$rotated = imagerotate($image, $angle, 0);
		if (!$rotated)
		{
			return $image;
		}

		imagedestroy($image);
		return $rotated;
	}

	protected function sourceHasAlpha(string $sourceFile): bool
	{
		if (class_exists('Imagick'))
		{
			try
			{
				$image = new \Imagick($sourceFile);
				$image->setFirstIterator();
				$frame = $image->getImage();
				$hasAlpha = (bool)$frame->getImageAlphaChannel();
				$frame->clear();
				$frame->destroy();
				$image->clear();
				$image->destroy();
				return $hasAlpha;
			}
			catch (\Throwable $e)
			{
			}
		}

		$imageInfo = @getimagesize($sourceFile);
		return boolval($imageInfo && ($imageInfo[2] ?? null) === IMAGETYPE_PNG);
	}

	protected function getTempFile(string $extension): string
	{
		$tempFile = tempnam(sys_get_temp_dir(), 'vb-slider-');
		if ($tempFile === false)
		{
			throw new \RuntimeException('Unable to create a temporary image file.');
		}

		$target = $tempFile . '.' . $extension;
		if (!@rename($tempFile, $target))
		{
			@unlink($tempFile);
			throw new \RuntimeException('Unable to prepare a temporary image file.');
		}

		return $target;
	}
}
