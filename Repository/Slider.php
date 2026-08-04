<?php

namespace VersoBit\ResponsiveSlider\Repository;

use VersoBit\ResponsiveSlider\Entity\Slide;
use VersoBit\ResponsiveSlider\Service\ImageCompiler;
use XF\Http\Upload;
use XF\Mvc\Entity\Repository;
use XF\Util\File;

class Slider extends Repository
{
	const CDN_PATH = 'pub-data/slider';
	const VARIANT_WIDTHS = [640, 960, 1280, 1920, 2560, 3200];
	const VARIANT_FORMATS = ['jpeg', 'webp', 'avif'];
	const HEIGHT_MODE_FIXED = 'fixed';
	const HEIGHT_MODE_AVERAGE = 'average';
	const DEFAULT_FIXED_HEIGHT = 450;
	const MIN_FIXED_HEIGHT = 120;
	const MAX_FIXED_HEIGHT = 1200;
	const AVERAGE_HEIGHT_BASE_WIDTH = 1000;

	public function findSlides()
	{
		return $this->finder('VersoBit\ResponsiveSlider:Slide')
			->order(['display_order', 'slide_id']);
	}

	public function getActiveSlides()
	{
		return $this->findSlides()
			->where('active', 1)
			->fetch();
	}

	public function getSlideImageUrl(Slide $slide, ?array $variant = null): string
	{
		$path = $variant['path'] ?? $slide->image_path;
		if ($path)
		{
			return \XF::app()->applyExternalDataUrl($path);
		}

		return $slide->image_url;
	}

	public function getSlideSrcset(Slide $slide, string $mime = 'image/jpeg'): string
	{
		$srcset = [];
		foreach ($slide->image_variants AS $variant)
		{
			if (
				empty($variant['path'])
				|| empty($variant['width'])
				|| !empty($variant['original'])
				|| ($variant['mime'] ?? 'image/jpeg') !== $mime
			)
			{
				continue;
			}

			$srcset[] = $this->getSlideImageUrl($slide, $variant) . ' ' . intval($variant['width']) . 'w';
		}

		return implode(', ', $srcset);
	}

	public function getSlideSizes(): string
	{
		return '(max-width: 1200px) 100vw, 1200px';
	}

	public function getHeightSettings(): array
	{
		$options = \XF::options();

		$mode = $options->offsetExists('vbResponsiveSliderHeightMode')
			? $options->vbResponsiveSliderHeightMode
			: self::HEIGHT_MODE_FIXED;

		$fixedHeight = $options->offsetExists('vbResponsiveSliderFixedHeight')
			? intval($options->vbResponsiveSliderFixedHeight)
			: self::DEFAULT_FIXED_HEIGHT;

		return [
			'mode' => $this->normalizeHeightMode($mode),
			'fixed_height' => $this->normalizeFixedHeight($fixedHeight)
		];
	}

	public function getHeightData($slides = null): array
	{
		$settings = $this->getHeightSettings();
		$fixedHeight = $settings['fixed_height'];
		$heightData = [
			'mode' => $settings['mode'],
			'effective_mode' => self::HEIGHT_MODE_FIXED,
			'fixed_height' => $fixedHeight,
			'average_height' => 0,
			'average_base_width' => self::AVERAGE_HEIGHT_BASE_WIDTH,
			'average_slide_count' => 0,
			'style' => '--vbRespSlider-slideHeight: ' . $fixedHeight . 'px;'
		];

		if ($settings['mode'] !== self::HEIGHT_MODE_AVERAGE)
		{
			return $heightData;
		}

		$average = $this->getAverageSlideHeight($slides ?: $this->getActiveSlides());
		if (!$average)
		{
			return $heightData;
		}

		$heightData['effective_mode'] = self::HEIGHT_MODE_AVERAGE;
		$heightData['average_height'] = $average['height'];
		$heightData['average_slide_count'] = $average['count'];
		$heightData['style'] = '--vbRespSlider-slideHeight: auto; --vbRespSlider-slideAspectRatio: '
			. self::AVERAGE_HEIGHT_BASE_WIDTH . ' / ' . $average['height'] . ';';

		return $heightData;
	}

	public function normalizeHeightMode(string $mode): string
	{
		return in_array($mode, [self::HEIGHT_MODE_FIXED, self::HEIGHT_MODE_AVERAGE], true)
			? $mode
			: self::HEIGHT_MODE_FIXED;
	}

	public function normalizeFixedHeight(int $height): int
	{
		if ($height <= 0)
		{
			$height = self::DEFAULT_FIXED_HEIGHT;
		}

		return min(self::MAX_FIXED_HEIGHT, max(self::MIN_FIXED_HEIGHT, $height));
	}

	public function saveImageFromUpload(Slide $slide, Upload $upload): void
	{
		$errors = [];
		if (!$upload->isValid($errors))
		{
			throw new \RuntimeException(implode(' ', $errors) ?: 'Uploaded image is not valid.');
		}

		$this->saveImageFromFile($slide, $upload->getTempFile());
	}

	public function saveImageFromFile(Slide $slide, string $sourceFile): void
	{
		$image = \XF::app()->imageManager()->imageFromFile($sourceFile);
		if (!$image)
		{
			throw new \RuntimeException('Uploaded file is not a valid image.');
		}

		$baseName = $this->getRandomBaseName();
		$variants = [];
		$largest = null;
		$newPaths = [];
		$compiler = new ImageCompiler();
		$imageInfo = @getimagesize($sourceFile);
		$original = $this->getOriginalImageMetadata($sourceFile, $imageInfo ?: []);

		try
		{
			$originalPath = self::CDN_PATH . '/' . $baseName . '-original.' . $original['extension'];
			$newPaths[] = $originalPath;
			File::copyFileToAbstractedPath($sourceFile, 'data://' . $originalPath);
			$variants[] = [
				'path' => $originalPath,
				'width' => $original['width'],
				'height' => $original['height'],
				'size' => filesize($sourceFile) ?: 0,
				'mime' => $original['mime'],
				'original' => true
			];

			foreach (self::VARIANT_FORMATS AS $format)
			{
				$seenWidths = [];
				$config = ImageCompiler::getFormatConfig($format);
				if (!$config || !$compiler->isFormatSupported($format))
				{
					continue;
				}

				foreach (self::VARIANT_WIDTHS AS $width)
				{
					$variant = $compiler->makeVariant($sourceFile, $width, $format);
					if (!$variant)
					{
						continue;
					}

					if (isset($seenWidths[$variant['width']]))
					{
						@unlink($variant['temp_path']);
						continue;
					}
					$seenWidths[$variant['width']] = true;

					$targetPath = self::CDN_PATH . '/' . $baseName . '-' . $variant['width'] . '.' . $config['extension'];
					$newPaths[] = $targetPath;
					try
					{
						File::copyFileToAbstractedPath($variant['temp_path'], 'data://' . $targetPath);
					}
					finally
					{
						@unlink($variant['temp_path']);
					}

					$storedVariant = [
						'path' => $targetPath,
						'width' => $variant['width'],
						'height' => $variant['height'],
						'size' => $variant['size'],
						'mime' => $variant['mime']
					];
					$variants[] = $storedVariant;

					if ($format === 'jpeg')
					{
						$largest = $storedVariant;
					}
				}
			}
		}
		catch (\Throwable $e)
		{
			$this->deleteImagePaths($newPaths);
			throw new \RuntimeException('Unable to compile the uploaded image.');
		}

		if (!$largest)
		{
			$this->deleteImagePaths($newPaths);
			throw new \RuntimeException('Unable to generate the required JPEG fallback.');
		}

		$slide->image_path = $largest['path'];
		$slide->image_url = '';
		$slide->image_variants = $variants;
		$slide->width = $largest['width'];
		$slide->height = $largest['height'];
		$slide->file_size = $largest['size'];
		$slide->upload_date = \XF::$time;
	}

	public function deleteSlideImages(Slide $slide): void
	{
		$this->deleteImagePaths($this->getSlideImagePaths($slide));
	}

	public function getSlideImagePaths(Slide $slide): array
	{
		$paths = [];
		if ($slide->image_path)
		{
			$paths[] = $slide->image_path;
		}

		foreach ($slide->image_variants AS $variant)
		{
			if (!empty($variant['path']))
			{
				$paths[] = $variant['path'];
			}
		}

		return array_values(array_unique($paths));
	}

	public function deleteImagePaths(array $paths): void
	{
		foreach (array_unique($paths) AS $path)
		{
			try
			{
				\XF::fs()->delete('data://' . $path);
			}
			catch (\Throwable $e) {}
		}
	}

	protected function getOriginalImageMetadata(string $sourceFile, array $imageInfo): array
	{
		$type = $imageInfo[2] ?? null;
		switch ($type)
		{
			case IMAGETYPE_GIF:
				$extension = 'gif';
				$mime = 'image/gif';
				break;

			case IMAGETYPE_PNG:
				$extension = 'png';
				$mime = 'image/png';
				break;

			case IMAGETYPE_JPEG:
				$extension = 'jpg';
				$mime = 'image/jpeg';
				break;

			default:
				throw new \RuntimeException('Uploaded file is not a supported image type.');
		}

		return [
			'extension' => $extension,
			'mime' => $mime,
			'width' => intval($imageInfo[0] ?? 0),
			'height' => intval($imageInfo[1] ?? 0)
		];
	}

	protected function getRandomBaseName(): string
	{
		return bin2hex(random_bytes(16));
	}

	protected function getAverageSlideHeight($slides): ?array
	{
		$totalHeightRatio = 0;
		$count = 0;

		foreach ($slides AS $slide)
		{
			if (!$slide->width || !$slide->height)
			{
				continue;
			}

			$totalHeightRatio += $slide->height / $slide->width;
			$count++;
		}

		if (!$count)
		{
			return null;
		}

		return [
			'height' => max(1, intval(round(($totalHeightRatio / $count) * self::AVERAGE_HEIGHT_BASE_WIDTH))),
			'count' => $count
		];
	}
}
