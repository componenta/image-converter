<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Internal;

use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Processing\Exception\ImageProcessingException;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\ImageProcessingOptions;
use Componenta\Image\Processing\ImageProcessorInterface;
use Componenta\Image\Processing\ImageProcessorRunner;
use Psr\Http\Message\StreamInterface;

/** @internal Adapt source ownership and failure contracts without depending on a particular engine. */
final readonly class ProcessorAdapter
{
    public function __construct(private ImageProcessorInterface $processor) {}

    /** @param list<string> $allowed */
    public function supports(string $source, array $allowed, string $target): bool
    {
        return ImageProcessorRunner::supports($this->processor, $source, $allowed, $target);
    }

    public function process(
        string|StreamInterface $source,
        ImageProcessingOptions $options,
        ImageProcessingLimits $limits,
    ): string {
        $raw = SourceReader::read($source, $limits->maxInputBytes);
        try {
            return ImageProcessorRunner::process($this->processor, $raw, $options, $limits);
        } catch (ImageProcessingException $error) {
            throw new ConversionException($error->getMessage(), previous: $error->getPrevious());
        }
    }
}
