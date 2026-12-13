<?php

declare(strict_types=1);

use Componenta\Image\Converter\Codec\GdAvifConverter;
use Componenta\Image\Converter\Codec\GdJpegConverter;
use Componenta\Image\Converter\Codec\GdPngConverter;
use Componenta\Image\Converter\Codec\GdWebPConverter;
use Componenta\Image\Converter\Exception\ConversionConfigurationException;
use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\Exception\ConversionExceptionInterface;
use Componenta\Image\Converter\Exception\ConversionFileExceptionInterface;
use Componenta\Image\Converter\Exception\ConversionStreamExceptionInterface;
use Componenta\Image\Converter\ImageConversionOptions;

test('invalid codec defaults preserve configuration exceptions and messages', function (): void {
    $below = 'Default quality must be between 0 and 100, -1 given.';
    foreach ([
        [fn() => new GdJpegConverter(defaultQuality: -1), $below],
        [fn() => new GdWebPConverter(defaultQuality: 101), 'Default quality must be between 0 and 100, 101 given.'],
        [fn() => new GdAvifConverter(defaultQuality: -1), $below],
        [fn() => new GdPngConverter(defaultCompressionLevel: 10), 'PNG compression level must be between 0 and 9.'],
    ] as [$operation, $message]) {
        try {
            $operation();
            $this->fail('Expected invalid configuration.');
        } catch (ConversionExceptionInterface $error) {
            expect($error)->toBeInstanceOf(ConversionConfigurationException::class);
            expect($error->getMessage())->toBe($message);
            expect($error)->toBeInstanceOf(InvalidArgumentException::class);
            expect($error)->not->toBeInstanceOf(ConversionFileExceptionInterface::class);
            expect($error)->not->toBeInstanceOf(ConversionStreamExceptionInterface::class);
        }
    }
});

test('built-in codecs reject unsupported settings before reading the image', function (): void {
    $png = 'PNG supports compressionLevel, not quality or avifSpeed.';
    $unsupported = 'Options are not supported by this image codec.';
    $level = new ImageConversionOptions(compressionLevel: 0);
    $speed = new ImageConversionOptions(avifSpeed: 0);

    foreach ([
        [new GdJpegConverter(), $level, $unsupported],
        [new GdJpegConverter(), $speed, $unsupported],
        [new GdWebPConverter(), $level, $unsupported],
        [new GdWebPConverter(), $speed, $unsupported],
        [new GdPngConverter(), new ImageConversionOptions(quality: 0), $png],
        [new GdPngConverter(), $speed, $png],
        [new GdAvifConverter(), $level, $unsupported],
    ] as [$codec, $options, $message]) {
        expect(fn() => $codec->convert('invalid image', $options))->toThrow(ConversionException::class, $message);
    }
});

test('shared resource limits reject invalid configuration', function (): void {
    expect(fn() => new \Componenta\Image\Processing\ImageProcessingLimits(maxPixels: 0))->toThrow(InvalidArgumentException::class);
});
