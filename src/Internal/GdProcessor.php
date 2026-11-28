<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Internal;

use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\Exception\ConversionExceptionInterface;
use Componenta\Image\Converter\Exception\ConversionStreamExceptionInterface;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\Exception\ImageProcessingExceptionInterface;
use Componenta\Image\Processing\ImageProcessorInterface;
use Componenta\Image\Gd\GdEncodingOptions;
use Componenta\Image\Gd\GdProcessor as SharedProcessor;
use Componenta\Image\Processing\ImageProcessingOptions;
use Componenta\Image\Processing\MimeTypeAliases;
use Psr\Http\Message\StreamInterface;

/** @internal Adapts the conversion contract to the shared byte processor. */
final readonly class GdProcessor
{
    private ?ImageProcessorInterface $processor;

    public function __construct(?ImageProcessorInterface $processor = null)
    {
        $this->processor = class_exists(GdEncodingOptions::class)
            ? ($processor ?? new SharedProcessor())
            : null;
    }

    /** @param list<string> $allowed */
    public function supports(string $source, array $allowed, string $target): bool
    {
        $source = MimeTypeAliases::normalize($source);
        return in_array($source, $allowed, true) && $this->processor?->supports($source, $target) === true;
    }

    /**
     * @param list<string> $allowed
     * @throws ConversionExceptionInterface
     * @throws ConversionStreamExceptionInterface
     */
    public function process(
        string|StreamInterface $source,
        array $allowed,
        string $target,
        int $quality,
        ImageProcessingLimits $limits,
        ?int $avifSpeed = null,
    ): string {
        if ($this->processor === null) {
            throw new ConversionException('GD image processor is not installed.');
        }
        $raw = SourceReader::read($source, $limits->maxInputBytes);
        try {
            return $this->processor->process(
                $raw,
                new ImageProcessingOptions(
                    new GdEncodingOptions(
                        $target,
                        quality: $target === 'image/png' ? null : $quality,
                        compressionLevel: $target === 'image/png' ? $quality : null,
                        avifSpeed: $avifSpeed,
                    ),
                    $allowed,
                ),
                $limits,
            );
        } catch (ImageProcessingExceptionInterface $error) {
            throw new ConversionException($error->getMessage(), previous: $error);
        }
    }
}
