<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Codec;

use Componenta\Image\Converter\ImageConverterInterface;
use Componenta\Image\Converter\ImageConversionTargetProviderInterface;
use Componenta\Image\Converter\ImageConversionOptions;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Converter\ConvertedImage;
use Componenta\Image\Converter\Exception\ConversionConfigurationException;
use Componenta\Image\Converter\Internal\GdProcessor;
use Componenta\Image\Processing\ImageProcessorInterface;
use Psr\Http\Message\StreamInterface;

final class GdWebPConverter implements ImageConverterInterface, ImageConversionTargetProviderInterface
{
    private readonly GdProcessor $processor;

    private const string TARGET = 'image/webp';

    /** @var list<string> */
    private const array SUPPORTED = ['image/jpeg', 'image/png', 'image/avif', 'image/bmp'];

    /** @throws ConversionConfigurationException */
    public function __construct(
        int $defaultQuality = 80,
        ImageProcessingLimits $limits = new ImageProcessingLimits(),
        ?ImageProcessorInterface $processor = null,
    ) {
        $this->processor = new GdProcessor(self::SUPPORTED, self::TARGET, $defaultQuality, $limits, $processor);
    }

    public string $targetMimeType {
        get => self::TARGET;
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
        $content = $this->processor->process($source, $options);

        return new ConvertedImage($content, self::TARGET, 'webp');
    }

    #[\Override]
    public function supports(string $mimeType): bool
    {
        return $this->processor->supports($mimeType);
    }
}
