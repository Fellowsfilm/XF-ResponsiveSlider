<?php

require dirname(__DIR__) . '/Service/ImageCompiler.php';

use VersoBit\ResponsiveSlider\Service\ImageCompiler;

function assertTrue($condition, $message)
{
	if (!$condition)
	{
		throw new RuntimeException($message);
	}
}

class GdOnlyImageCompiler extends ImageCompiler
{
	public function makeGdTestVariant($sourceFile, $targetWidth, $format)
	{
		return $this->makeGdVariant($sourceFile, $targetWidth, $format);
	}
}

function getTempTestPath($suffix)
{
	$path = tempnam(sys_get_temp_dir(), 'vb-slider-test-');
	if ($path === false)
	{
		throw new RuntimeException('Unable to create a test fixture path.');
	}
	@unlink($path);
	return $path . $suffix;
}

function createFixture($path)
{
	$image = imagecreatetruecolor(1600, 900);
	for ($y = 0; $y < 900; $y++)
	{
		$color = imagecolorallocate($image, intval(255 * $y / 899), 90, 255 - intval(255 * $y / 899));
		imageline($image, 0, $y, 1599, $y, $color);
	}
	$white = imagecolorallocate($image, 255, 255, 255);
	$black = imagecolorallocate($image, 0, 0, 0);
	imagefilledrectangle($image, 130, 180, 1470, 720, $white);
	imagestring($image, 5, 180, 230, 'Responsive slider image quality fixture', $black);
	imagepng($image, $path, 6);
	imagedestroy($image);
}

function createTransparentFixture($path)
{
	$image = imagecreatetruecolor(400, 200);
	imagealphablending($image, false);
	imagesavealpha($image, true);
	$transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
	imagefill($image, 0, 0, $transparent);
	$red = imagecolorallocatealpha($image, 255, 0, 0, 0);
	imagefilledellipse($image, 200, 100, 180, 180, $red);
	imagepng($image, $path, 6);
	imagedestroy($image);
}

$compiler = new ImageCompiler();
assertTrue(ImageCompiler::JPEG_QUALITY === 85, 'JPEG fallback quality must remain 85.');
assertTrue(ImageCompiler::WEBP_QUALITY >= 85, 'WebP must use a visually lossless quality target.');
assertTrue(ImageCompiler::AVIF_QUALITY >= 70, 'AVIF must use a visually lossless quality target.');

$fixture = getTempTestPath('.png');
createFixture($fixture);
$transparentFixture = getTempTestPath('-alpha.png');
createTransparentFixture($transparentFixture);
$orientedFixture = getTempTestPath('-orient.jpg');
file_put_contents($orientedFixture, base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/4QAiRXhpZgAATU0AKgAAAAgAAQESAAMAAAABAAYAAAAAAAD/2wBDAAMCAgMCAgMDAwMEAwMEBQgFBQQEBQoHBwYIDAoMDAsKCwsNDhIQDQ4RDgsLEBYQERMUFRUVDA8XGBYUGBIUFRT/2wBDAQMEBAUEBQkFBQkUDQsNFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBT/wAARCAABAAIDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwD50ooor8MP9Uz/2Q=='));
$invalidAvif = getTempTestPath('-invalid.avif');
file_put_contents($invalidAvif, "\x00\x00\x00\x18ftypavif\x00\x00\x00\x00avif");
$invalidWebp = getTempTestPath('-invalid.webp');
file_put_contents($invalidWebp, "RIFF\x10\x00\x00\x00WEBPnot-an-image");
$generated = [];

try
{
	foreach (['jpeg', 'webp', 'avif'] AS $format)
	{
		if (!$compiler->isFormatSupported($format))
		{
			echo "SKIP {$format}: encoder unavailable\n";
			continue;
		}

		$variant = $compiler->makeVariant($fixture, 960, $format);
		assertTrue($variant !== null, "{$format} variant was not generated.");
		$generated[] = $variant['temp_path'];
		assertTrue($variant['width'] === 960, "{$format} width was not 960 pixels.");
		assertTrue($variant['height'] === 540, "{$format} aspect ratio changed.");
		assertTrue($variant['mime'] === ImageCompiler::getFormatConfig($format)['mime'], "{$format} MIME metadata is wrong.");
		assertTrue($variant['size'] > 0, "{$format} variant is empty.");
		assertTrue(getimagesize($variant['temp_path']) !== false, "{$format} output is not decodable.");

		$sourceInfo = $compiler->inspectSource($variant['temp_path']);
		assertTrue($sourceInfo !== null, "{$format} was not accepted as a genuine source image.");
		assertTrue($sourceInfo['mime'] === ImageCompiler::getFormatConfig($format)['mime'], "{$format} source MIME was not detected.");
		assertTrue($sourceInfo['extension'] === ImageCompiler::getFormatConfig($format)['extension'], "{$format} source extension was not normalized.");
		assertTrue($sourceInfo['width'] === 960 && $sourceInfo['height'] === 540, "{$format} source dimensions were not detected.");
	}

	$small = $compiler->makeVariant($fixture, 3200, 'jpeg');
	assertTrue($small !== null, 'No-upscale JPEG variant was not generated.');
	$generated[] = $small['temp_path'];
	assertTrue($small['width'] === 1600 && $small['height'] === 900, 'Source was unexpectedly upscaled.');

	assertTrue($compiler->makeVariant($fixture, 960, 'unsupported') === null, 'Unsupported format did not fail closed.');
	assertTrue($compiler->inspectSource($invalidAvif) === null, 'Invalid AVIF-shaped data was accepted as a source image.');
	assertTrue($compiler->inspectSource($invalidWebp) === null, 'Invalid WebP-shaped data was accepted as a source image.');

	foreach (['webp', 'avif'] AS $format)
	{
		if (!$compiler->isFormatSupported($format))
		{
			continue;
		}

		$variant = $compiler->makeVariant($transparentFixture, 400, $format);
		assertTrue($variant !== null, "{$format} alpha test variant was not generated.");
		$generated[] = $variant['temp_path'];
		$decoded = imagecreatefromstring(file_get_contents($variant['temp_path']));
		$alpha = (imagecolorat($decoded, 0, 0) >> 24) & 0x7F;
		imagedestroy($decoded);
		assertTrue($alpha > 100, "{$format} did not preserve transparent pixels.");
	}

	if (function_exists('exif_read_data') && function_exists('imagejpeg'))
	{
		$gdCompiler = new GdOnlyImageCompiler();
		$oriented = $gdCompiler->makeGdTestVariant($orientedFixture, 2, 'jpeg');
		assertTrue($oriented !== null, 'GD EXIF orientation variant was not generated.');
		$generated[] = $oriented['temp_path'];
		$orientedInfo = getimagesize($oriented['temp_path']);
		assertTrue($orientedInfo[0] === 1 && $orientedInfo[1] === 2, 'GD did not apply EXIF orientation 6.');
	}
	echo "PASS image compiler\n";
}
finally
{
	@unlink($fixture);
	@unlink($transparentFixture);
	@unlink($orientedFixture);
	@unlink($invalidAvif);
	@unlink($invalidWebp);
	foreach ($generated AS $path)
	{
		@unlink($path);
	}
}
