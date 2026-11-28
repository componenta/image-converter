<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Internal;

use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Gd\GdEncodingOptions;
use Componenta\Image\Gd\GdProcessor as SharedProcessor;
use Componenta\Image\Processing\ImageEncodingOptionsInterface;
use Componenta\Image\Processing\ImageGeometryOptions;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\ImageProcessingOptions;
use Componenta\Image\Processing\ImageProcessorInterface;
use Psr\Http\Message\StreamInterface;

/** @internal Composition of GD encoding settings and the engine-neutral adapter. */
final readonly class GdProcessor
{
    private ?ProcessorAdapter $adapter;

    public function __construct(?ImageProcessorInterface $processor = null)
    {
        $this->adapter = class_exists(GdEncodingOptions::class)
            ? new ProcessorAdapter($processor ?? new SharedProcessor())
            : null;
    }

    /** @param list<string> $allowed */
    public function supports(string $source, array $allowed, string $target): bool
    {
        return $this->adapter?->supports($source, $allowed, $target) === true;
    }

    /** @param list<string> $allowed */
    public function process(
        string|StreamInterface $source,
        array $allowed,
        string $target,
        int $quality,
        ImageProcessingLimits $limits,
        ?int $avifSpeed = null,
        ?ImageEncodingOptionsInterface $encodingOptions = null,
        ?ImageGeometryOptions $geometry = null,
    ): string {
        if ($this->adapter === null) {
            throw new ConversionException('GD image processor is not installed.');
        }
        if ($encodingOptions !== null && $encodingOptions->targetMimeType !== $target) {
            throw new ConversionException('Encoding options must match the codec target format.');
        }
        $encoding = $encodingOptions ?? new GdEncodingOptions(
            $target,
            quality: $target === 'image/png' ? null : $quality,
            compressionLevel: $target === 'image/png' ? $quality : null,
            avifSpeed: $avifSpeed,
        );
        return $this->adapter->process(
            $source,
            new ImageProcessingOptions($encoding, $allowed, $geometry),
            $limits,
        );
    }
}
