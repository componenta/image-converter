<?php

declare(strict_types=1);

use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\Codec\GdPngConverter;
use Componenta\Image\Converter\Tests\Support\ImageFixtureEncoder;

function converterAvifBox(string $type, string $payload): string
{
    return pack('N', strlen($payload) + 8) . $type . $payload;
}

function converterAvifMetadata(string $properties): string
{
    return converterAvifBox('meta', pack('N', 0)
        . converterAvifBox('iprp', converterAvifBox('ipco', $properties)));
}

test('AVIF rejects duplicate metadata before reading its properties', function (): void {
    $codec = new GdPngConverter();
    if (!$codec->supports('image/avif')) {
        $this->markTestSkipped('AVIF codec unavailable.');
    }
    $image = imagecreatetruecolor(16, 8);
    $valid = ImageFixtureEncoder::capture(static fn(): bool => imageavif($image, null, 80));
    $property = converterAvifBox('ispe', pack('N3', 0, 16, 8));
    $source = $valid . converterAvifMetadata(str_repeat($property, 100000));
    expect(getimagesizefromstring($source)['mime'])->toBe('image/avif');
    expect(strlen($source))->toBeLessThan(33554432);
    expect(fn() => $codec->convert($source))->toThrow(ConversionException::class, 'Duplicate AVIF metadata box');
});
