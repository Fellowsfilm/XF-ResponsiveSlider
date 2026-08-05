<?php

namespace XF\Mvc\Entity
{
	class Repository
	{
	}
}

namespace XF\Http
{
	class Upload
	{
	}
}

namespace XF\Util
{
	class File
	{
		public static $copies = [];
		public static $copyResult = true;

		public static function copyFileToAbstractedPath($source, $target, array $config = [])
		{
			self::$copies[] = [$source, $target, $config];
			return self::$copyResult;
		}
	}
}

namespace VersoBit\ResponsiveSlider\Entity
{
	class Slide
	{
		public $image_url = '';
		public $image_path = '';
		public $image_variants = [];
	}
}

namespace
{
	class XF
	{
		public static function app()
		{
			return new SliderTestApp();
		}
	}

	class SliderTestApp
	{
		public function applyExternalDataUrl($path, $canonical = false)
		{
			return 'https://cdn.example.test/' . $path;
		}
	}

	require dirname(__DIR__) . '/Service/ImageCompiler.php';
	require dirname(__DIR__) . '/Repository/Slider.php';

	class StorageTestSliderRepository extends \VersoBit\ResponsiveSlider\Repository\Slider
	{
		public function storeTestImage($source, $path, $mime)
		{
			$this->storeImageFile($source, $path, $mime);
		}
	}

	function assertRepository($condition, $message)
	{
		if (!$condition)
		{
			throw new RuntimeException($message);
		}
	}

	$slide = new \VersoBit\ResponsiveSlider\Entity\Slide();
	$slide->image_path = 'pub-data/slider/example-1920.jpg';
	$slide->image_variants = [
		['path' => 'pub-data/slider/example-original.png', 'width' => 3000, 'height' => 1600, 'mime' => 'image/png', 'original' => true],
		['path' => 'pub-data/slider/example-640.jpg', 'width' => 640, 'height' => 341, 'mime' => 'image/jpeg'],
		['path' => 'pub-data/slider/example-1920.jpg', 'width' => 1920, 'height' => 1024, 'mime' => 'image/jpeg'],
		['path' => 'pub-data/slider/example-640.webp', 'width' => 640, 'height' => 341, 'mime' => 'image/webp'],
		['path' => 'pub-data/slider/example-640.avif', 'width' => 640, 'height' => 341, 'mime' => 'image/avif']
	];

	$repository = new \VersoBit\ResponsiveSlider\Repository\Slider();
	$jpeg = $repository->getSlideSrcset($slide, 'image/jpeg');
	$webp = $repository->getSlideSrcset($slide, 'image/webp');
	$avif = $repository->getSlideSrcset($slide, 'image/avif');
	assertRepository(strpos($jpeg, 'example-640.jpg 640w') !== false, 'JPEG srcset omitted the small fallback.');
	assertRepository(strpos($jpeg, 'example-1920.jpg 1920w') !== false, 'JPEG srcset omitted the large fallback.');
	assertRepository(strpos($jpeg, 'original') === false, 'The preserved original leaked into a responsive srcset.');
	assertRepository(strpos($webp, 'example-640.webp 640w') !== false && strpos($webp, '.jpg') === false, 'WebP srcset mixed formats.');
	assertRepository(strpos($avif, 'example-640.avif 640w') !== false && strpos($avif, '.webp') === false, 'AVIF srcset mixed formats.');
	assertRepository($repository->getSlideSizes() === '(max-width: 1200px) 100vw, 1200px', 'Responsive sizes hint regressed.');

	$paths = $repository->getSlideImagePaths($slide);
	assertRepository(count($paths) === 5, 'Cleanup paths did not include every original and generated file.');
	assertRepository(in_array('pub-data/slider/example-original.png', $paths, true), 'Cleanup paths omitted the preserved original.');

	$storageRepository = new StorageTestSliderRepository();
	$storageRepository->storeTestImage('/tmp/source.avif', 'pub-data/slider/example.avif', 'image/avif');
	$storageRepository->storeTestImage('/tmp/source.webp', 'pub-data/slider/example.webp', 'image/webp');
	$avifCopy = \XF\Util\File::$copies[0] ?? null;
	$webpCopy = \XF\Util\File::$copies[1] ?? null;
	assertRepository($avifCopy !== null, 'Storage helper did not copy the AVIF image.');
	assertRepository($avifCopy[1] === 'data://pub-data/slider/example.avif', 'Storage helper used the wrong AVIF abstracted path.');
	assertRepository(($avifCopy[2]['ContentType'] ?? null) === 'image/avif', 'Storage helper omitted the explicit AVIF Content-Type.');
	assertRepository($webpCopy !== null, 'Storage helper did not copy the WebP image.');
	assertRepository($webpCopy[1] === 'data://pub-data/slider/example.webp', 'Storage helper used the wrong WebP abstracted path.');
	assertRepository(($webpCopy[2]['ContentType'] ?? null) === 'image/webp', 'Storage helper omitted the explicit WebP Content-Type.');

	\XF\Util\File::$copyResult = false;
	foreach ([
		['/tmp/original.avif', 'pub-data/slider/example-original.avif', 'image/avif'],
		['/tmp/variant.webp', 'pub-data/slider/example-640.webp', 'image/webp']
	] AS $failedCopy)
	{
		$copyFailed = false;
		try
		{
			$storageRepository->storeTestImage($failedCopy[0], $failedCopy[1], $failedCopy[2]);
		}
		catch (RuntimeException $e)
		{
			$copyFailed = true;
		}
		assertRepository($copyFailed, 'Failed abstracted-storage copy was not surfaced.');
	}
	\XF\Util\File::$copyResult = true;

	$manageTemplate = file_get_contents(dirname(__DIR__) . '/_output/templates/public/vb_responsive_slider_manage.html');
	assertRepository(strpos($manageTemplate, '.webp') !== false, 'WebP source uploads are not advertised by the form.');
	assertRepository(strpos($manageTemplate, '.avif') !== false, 'AVIF source uploads are not advertised by the form.');
	echo "PASS repository variant selection\n";
}
