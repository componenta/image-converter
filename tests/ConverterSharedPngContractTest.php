<?php

declare(strict_types=1);

use Componenta\Image\Converter\Codec\GdJpegConverter;
use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\Tests\Support\ImageFixtureEncoder;
use GuzzleHttp\Psr7\Utils;

test('shared PNG framing failures preserve the convert exception and stream position', function (bool $useStream): void {
    $image = imagecreatetruecolor(12, 8);
    $png = ImageFixtureEncoder::capture(static fn(): bool => imagepng($image));

    // A misplaced frame-control chunk must not silently turn animation into a still.
    $payload = pack('N5n2C2', 0, 12, 8, 0, 0, 1, 10, 0, 0);
    $chunk = pack('N', strlen($payload)) . 'fcTL' . $payload . hash('crc32b', 'fcTL' . $payload, true);
    $raw = substr_replace($png, $chunk, strlen($png) - 12, 0);
    $stream = Utils::streamFor($raw);
    $stream->seek(3);
    $codec = new GdJpegConverter();

    expect(fn() => $codec->convert($useStream ? $stream : $raw, null))
        ->toThrow(ConversionException::class, 'Animated PNG');
    expect($stream->tell())->toBe(3);
})->with([false, true]);
