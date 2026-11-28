<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Internal;

use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\Exception\ConversionExceptionInterface;
use Componenta\Image\Converter\Exception\ConversionStreamExceptionInterface;
use Componenta\Image\Converter\ImageConversionLimits;
use Componenta\Image\Processing\Exception\ImageProcessingException;
use Componenta\Image\Processing\GdProcessor as SharedProcessor;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\ImageProcessingOptions;
use Componenta\Image\Processing\MimeTypeAliases;
use Psr\Http\Message\StreamInterface;

/** @internal Adapts the conversion contract to the shared byte processor. */
final class GdProcessor
{
    private function __construct() {}

    /** @param list<string> $allowed */
    public static function supports(string $source, array $allowed, string $target): bool
    {
        $source = MimeTypeAliases::normalize($source);
        return in_array($source, $allowed, true) && SharedProcessor::supports($source, $target);
    }

    /**
     * @param list<string> $allowed
     * @throws ConversionExceptionInterface
     * @throws ConversionStreamExceptionInterface
     */
    public static function process(
        string|StreamInterface $source,
        array $allowed,
        string $target,
        int $quality,
        ImageConversionLimits $limits,
        ?int $avifSpeed = null,
    ): string {
        $raw = SourceReader::read($source, $limits->maxInputBytes);
        try {
            return SharedProcessor::process(
                $raw,
                new ImageProcessingOptions(
                    $target,
                    $allowed,
                    quality: $target === 'image/png' ? null : $quality,
                    compressionLevel: $target === 'image/png' ? $quality : null,
                    avifSpeed: $avifSpeed,
                ),
                new ImageProcessingLimits(
                    $limits->maxInputBytes,
                    $limits->maxPixels,
                    $limits->maxWidth,
                    $limits->maxHeight,
                    $limits->maxOutputBytes,
                ),
            );
        } catch (ImageProcessingException $error) {
            throw new ConversionException($error->getMessage(), previous: $error->getPrevious() ?? $error);
        }
    }
}
