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
	echo "PASS repository variant selection\n";
}
