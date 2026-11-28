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

final class GdJpegConverter implements ImageConverterInterface, ImageConversionTargetProviderInterface
{
    private readonly GdProcessor $processor;

    /** @var list<string> */
    private const array SUPPORTED = ['image/png', 'image/webp', 'image/avif', 'image/bmp'];

    /** @throws ConversionConfigurationException */
    public function __construct(
        private readonly int $defaultQuality = 82,
        private readonly ImageProcessingLimits $limits = new ImageProcessingLimits(),
        ?ImageProcessorInterface $processor = null,
    ) {
        if ($defaultQuality < 0 || $defaultQuality > 100) {
            throw new ConversionConfigurationException(sprintf('Default quality must be between 0 and 100, %d given.', $defaultQuality));
        }
        $this->processor = new GdProcessor($processor);
    }

    public string $targetMimeType {
        get => 'image/jpeg';
    }

    /** @var list<string> */
    public array $targetAliases {
        get => ['jpg'];
    }

    /** @inheritDoc */
    #[\Override]
    public function convert(
        string|StreamInterface $source,
        ?ImageConversionOptions $options = null,
    ): ConvertedImage {
        if ($options?->compressionLevel !== null || $options?->avifSpeed !== null) {
            throw new ConversionException('Options are not supported by this image codec.');
        }
        $level = $options->quality ?? $this->defaultQuality;
        $content = $this->processor->process($source, self::SUPPORTED, 'image/jpeg', $level, $this->limits, encodingOptions: $options?->encodingOptions, geometry: $options?->geometry);

        return new ConvertedImage($content, 'image/jpeg', 'jpg');
    }

    #[\Override]
    public function supports(string $mimeType): bool
    {
        return $this->processor->supports($mimeType, self::SUPPORTED, 'image/jpeg');
    }
}
