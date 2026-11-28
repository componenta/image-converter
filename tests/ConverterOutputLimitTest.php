<?php

declare(strict_types=1);

use Componenta\Image\Converter\Codec\GdJpegConverter;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\Tests\Support\ImageFixtureEncoder;

test('direct GD codec rejects oversized encoded images', function (): void {
    $image = imagecreatetruecolor(16, 16);
    $source = ImageFixtureEncoder::capture(static fn(): bool => imagepng($image));
    $result = (new GdJpegConverter())->convert($source);
    $exact = new GdJpegConverter(limits: new ImageProcessingLimits(maxOutputBytes: $result->size));
    expect($exact->convert($source)->content)->toBe($result->content);
    $small = new GdJpegConverter(limits: new ImageProcessingLimits(maxOutputBytes: $result->size - 1));
    expect(fn() => $small->convert($source))->toThrow(ConversionException::class, 'output byte limit');
});

test('invalid output limit is rejected', function (): void {
    expect(fn() => new ImageProcessingLimits(maxOutputBytes: 0))->toThrow(InvalidArgumentException::class);
});
