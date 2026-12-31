<?php

declare(strict_types=1);

use Componenta\Image\Converter\Codec\GdAvifConverter;
use Componenta\Image\Converter\Codec\GdJpegConverter;
use Componenta\Image\Converter\Codec\GdPngConverter;
use Componenta\Image\Converter\Codec\GdWebPConverter;
use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\ImageConversionOptions;
use Componenta\Image\Gd\GdEncodingOptions;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\ImageProcessingOptions;
use Componenta\Image\Processing\ImageProcessorInterface;

test('built-in codecs preserve their configured source set, target and native encoding defaults', function (
    string $codecClass,
    string $target,
    array $sources,
    array $aliases,
    ?int $quality,
    ?int $compression,
): void {
    $processor = $this->createStub(ImageProcessorInterface::class);
    $processor->method('supports')->willReturn(true);
    $observed = null;
    $processor->method('process')->willReturnCallback(static function (
        string $bytes,
        ImageProcessingOptions $options,
        ImageProcessingLimits $limits,
    ) use (&$observed): string {
        $observed = [$bytes, $options, $limits];

        return 'encoded';
    });
    $limits = new ImageProcessingLimits(maxOutputBytes: 7);
    $codec = new $codecClass(limits: $limits, processor: $processor);

    foreach ($sources as $source) {
        expect($codec->supports($source))->toBeTrue();
    }
    expect($codec->supports($target))->toBeFalse()
        ->and($codec->supports('image/gif'))->toBeFalse();

    $result = $codec->convert('original');
    /** @var ImageProcessingOptions $settings */
    [$bytes, $settings, $actualLimits] = $observed;
    expect($result->content)->toBe('encoded')
        ->and($result->mimeType)->toBe($target)
        ->and($codec->targetAliases)->toBe($aliases)
        ->and($bytes)->toBe('original')
        ->and($settings->targetMimeType)->toBe($target)
        ->and($settings->allowedSourceMimeTypes)->toEqualCanonicalizing($sources)
        ->and($settings->encodingOptions)->toBeInstanceOf(GdEncodingOptions::class)
        ->and($settings->encodingOptions->quality)->toBe($quality)
        ->and($settings->encodingOptions->compressionLevel)->toBe($compression)
        ->and($actualLimits)->toBe($limits);
})->with([
    'JPEG' => [GdJpegConverter::class, 'image/jpeg', ['image/png', 'image/webp', 'image/avif', 'image/bmp'], ['jpg'], 82, null],
    'PNG' => [GdPngConverter::class, 'image/png', ['image/jpeg', 'image/webp', 'image/avif', 'image/bmp'], [], null, 6],
    'WebP' => [GdWebPConverter::class, 'image/webp', ['image/jpeg', 'image/png', 'image/avif', 'image/bmp'], [], 80, null],
    'AVIF' => [GdAvifConverter::class, 'image/avif', ['image/jpeg', 'image/png', 'image/webp', 'image/bmp'], [], 80, null],
]);

test('a direct GD codec rejects encoding options for another target before calling the processor', function (): void {
    $processor = $this->createMock(ImageProcessorInterface::class);
    $processor->expects($this->never())->method('process');
    $codec = new GdJpegConverter(processor: $processor);
    $options = new ImageConversionOptions(encodingOptions: new GdEncodingOptions('image/png'));

    expect(fn () => $codec->convert('source', $options))
        ->toThrow(ConversionException::class, 'Encoding options must match the codec target format.');
});
