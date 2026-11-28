<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Internal;

use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Processing\Exception\ImageProcessingExceptionInterface;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\ImageProcessingOptions;
use Componenta\Image\Processing\ImageProcessorInterface;
use Componenta\Image\Processing\MimeTypeAliases;
use Psr\Http\Message\StreamInterface;

/** @internal Adapt source ownership and failure contracts without depending on a particular engine. */
final readonly class ProcessorAdapter
{
    public function __construct(private ImageProcessorInterface $processor) {}

    /** @param list<string> $allowed */
    public function supports(string $source, array $allowed, string $target): bool
    {
        $source = MimeTypeAliases::normalize($source);
        return in_array($source, $allowed, true) && $this->processor->supports($source, $target);
    }

    public function process(
        string|StreamInterface $source,
        ImageProcessingOptions $options,
        ImageProcessingLimits $limits,
    ): string {
        $raw = SourceReader::read($source, $limits->maxInputBytes);
        try {
            $encoded = $this->processor->process($raw, $options, $limits);
        } catch (ImageProcessingExceptionInterface $error) {
            throw new ConversionException($error->getMessage(), previous: $error);
        }
        if ($encoded === '') {
            throw new ConversionException('Image processor returned empty content.');
        }
        if (strlen($encoded) > $limits->maxOutputBytes) {
            throw new ConversionException('Encoded image exceeds the output byte limit.');
        }
        return $encoded;
    }
}
