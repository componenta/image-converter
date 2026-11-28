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
    $container->method('get')->with(ImageProcessingLimits::class)->willReturn($limits);
    $service = (new ImageConverterFactory())(new ContainerValue($container, new Config([], new Environment([]))));
    $image = imagecreatetruecolor(3, 2);
    $source = ImageFixtureEncoder::capture(static fn(): bool => imagepng($image));
    expect(fn() => $service->convert($source, 'jpeg'))->toThrow(ConversionException::class, 'dimensions exceed');
});

test('direct codec factory forwards the configured output limits', function (): void {
    $limits = new ImageProcessingLimits(maxOutputBytes: 1);
    $container = $this->createMock(ContainerInterface::class);
    $container->method('has')->with(ImageProcessingLimits::class)->willReturn(true);
    $container->method('get')->with(ImageProcessingLimits::class)->willReturn($limits);
    $codec = (new \Componenta\Image\Converter\Factory\GdJpegConverterFactory())(new ContainerValue($container, new Config([], new Environment([]))));
    $image = imagecreatetruecolor(3, 2);
    $source = ImageFixtureEncoder::capture(static fn(): bool => imagepng($image));
    expect(fn() => $codec->convert($source))->toThrow(ConversionException::class, 'output byte limit');
});
