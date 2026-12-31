<?php

declare(strict_types=1);

use Componenta\Image\Converter\Factory\ImageConverterFactory;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\Tests\Support\ImageFixtureEncoder;
use GuzzleHttp\Psr7\NoSeekStream;
use GuzzleHttp\Psr7\Utils;
use Psr\Container\ContainerInterface;
use Componenta\Config\Config;
use Componenta\Config\ContainerValue;
use Componenta\Config\Environment;

test('factory integrates the current MIME detector with one-shot PSR-7 input', function (): void {
    $container = $this->createStub(ContainerInterface::class);
    $container->method('has')->willReturn(false);
    $service = (new ImageConverterFactory())(new ContainerValue($container, new Config([], new Environment([]))));
    $image = imagecreatetruecolor(3, 2);
    $source = ImageFixtureEncoder::capture(static fn(): bool => imagepng($image));
    $stream = new NoSeekStream(Utils::streamFor($source));
    expect($service->canConvert($stream, 'jpeg'))->toBeFalse();
    $result = $service->convert($stream, 'jpeg');
    expect($result->mimeType)->toBe('image/jpeg');
    expect(imagecreatefromstring($result->content))->toBeInstanceOf(GdImage::class);
});

test('the standard factory forwards the configured geometry limits to built-in codecs', function (): void {
    $limits = new ImageProcessingLimits(maxPixels: 5);
    $container = $this->createMock(ContainerInterface::class);
    $container->method('has')->willReturnCallback(
        static fn(string $id): bool => $id === ImageProcessingLimits::class,
    );
    $container->expects($this->once())->method('get')->with(ImageProcessingLimits::class)->willReturn($limits);
    $service = (new ImageConverterFactory())(new ContainerValue($container, new Config([], new Environment([]))));
    $image = imagecreatetruecolor(3, 2);
    $source = ImageFixtureEncoder::capture(static fn(): bool => imagepng($image));
    expect(fn() => $service->convert($source, 'jpeg'))->toThrow(ConversionException::class, 'dimensions exceed');
});

test('direct codec factory forwards the configured output limits', function (): void {
    $limits = new ImageProcessingLimits(maxOutputBytes: 1);
    $container = $this->createMock(ContainerInterface::class);
    $container->method('has')->willReturnMap([[ImageProcessingLimits::class, true]]);
    $container->expects($this->once())->method('get')->with(ImageProcessingLimits::class)->willReturn($limits);
    $codec = (new \Componenta\Image\Converter\Factory\GdJpegConverterFactory())(new ContainerValue($container, new Config([], new Environment([]))));
    $image = imagecreatetruecolor(3, 2);
    $source = ImageFixtureEncoder::capture(static fn(): bool => imagepng($image));
    expect(fn() => $codec->convert($source))->toThrow(ConversionException::class, 'output byte limit');
});

test('real one-pass geometry and encoding are identical for bytes, files and seekable streams', function (): void {
    $image = imagecreatetruecolor(24, 16);
    imagefilledrectangle($image, 0, 0, 11, 15, imagecolorallocate($image, 230, 20, 60));
    imagefilledrectangle($image, 12, 0, 23, 15, imagecolorallocate($image, 30, 200, 70));
    $source = ImageFixtureEncoder::capture(static fn(): bool => imagepng($image));
    $encoding = new \Componenta\Image\Gd\GdEncodingOptions('image/webp', lossless: true);
    $geometry = new \Componenta\Image\Processing\ImageGeometryOptions(
        crop: new \Componenta\Image\Processing\ImageCrop(12, 0, 12, 16),
        resize: \Componenta\Image\Processing\ImageResize::exact(6, 8),
    );
    $options = new \Componenta\Image\Converter\ImageConversionOptions(encodingOptions: $encoding, geometry: $geometry);
    $processor = new \Componenta\Image\Gd\GdProcessor();
    if (!$processor->supports('image/png', 'image/webp') || !defined('IMG_WEBP_LOSSLESS')) {
        $this->markTestSkipped('Native lossless WebP unavailable.');
    }
    $expected = $processor->process($source, new \Componenta\Image\Processing\ImageProcessingOptions($encoding, ['image/png'], $geometry));
    $service = \Componenta\Image\Converter\ImageConverter::createDefault();
    $stream = Utils::streamFor($source);
    $stream->seek(5);
    $path = tempnam(sys_get_temp_dir(), 'image-geometry-');
    if ($path === false) {
        throw new RuntimeException('Could not allocate a fixture path.');
    }
    try {
        expect(file_put_contents($path, $source))->toBe(strlen($source));
        expect($service->convert($source, 'webp', $options)->content)->toBe($expected);
        expect($service->convert($stream, 'webp', $options)->content)->toBe($expected);
        expect($stream->tell())->toBe(5);
        expect($service->convertFile($path, 'webp', $options)->content)->toBe($expected);
        expect(file_get_contents($path))->toBe($source);
        $decoded = imagecreatefromstring($expected);
        expect($decoded)->toBeInstanceOf(GdImage::class);
        expect([imagesx($decoded), imagesy($decoded)])->toBe([6, 8]);
        expect(imagecolorat($decoded, 3, 4))->toBe(0x1ec846);
    } finally {
        unlink($path);
    }
});
