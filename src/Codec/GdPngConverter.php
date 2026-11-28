<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Codec;

use Componenta\Image\Converter\ImageConverterInterface;
use Componenta\Image\Converter\ImageConversionTargetProviderInterface;
use Componenta\Image\Converter\ImageConversionOptions;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Converter\ConvertedImage;
use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\Exception\ConversionConfigurationException;
use Componenta\Image\Converter\Internal\GdProcessor;
use Componenta\Image\Processing\ImageProcessorInterface;
use Psr\Http\Message\StreamInterface;

final class GdPngConverter implements ImageConverterInterface, ImageConversionTargetProviderInterface
{
    private readonly GdProcessor $processor;

    /** @var list<string> */
    private const array SUPPORTED = ['image/jpeg', 'image/webp', 'image/avif', 'image/bmp'];

    /** @throws ConversionConfigurationException */
    public function __construct(
        private readonly int $defaultCompressionLevel = 6,
        private readonly ImageProcessingLimits $limits = new ImageProcessingLimits(),
        ?ImageProcessorInterface $processor = null,
    ) {
        if ($defaultCompressionLevel < 0 || $defaultCompressionLevel > 9) {
            throw new ConversionConfigurationException('PNG compression level must be between 0 and 9.');
        }
        $this->processor = new GdProcessor($processor);
    }

    public string $targetMimeType {
        get => 'image/png';
    }

    /** @var list<string> */
    public array $targetAliases {
        get => [];
    }

    /** @inheritDoc */
    #[\Override]
    public function convert(
        string|StreamInterface $source,
        ?ImageConversionOptions $options = null,
    ): ConvertedImage {
        if ($options?->quality !== null || $options?->avifSpeed !== null) {
            throw new ConversionException('PNG supports compressionLevel, not quality or avifSpeed.');
        }
        $level = $options->compressionLevel ?? $this->defaultCompressionLevel;
        $content = $this->processor->process($source, self::SUPPORTED, 'image/png', $level, $this->limits, encodingOptions: $options?->encodingOptions, geometry: $options?->geometry);

        return new ConvertedImage($content, 'image/png', 'png');
    }

    #[\Override]
    public function supports(string $mimeType): bool
    {
        return $this->processor->supports($mimeType, self::SUPPORTED, 'image/png');
    }
}
