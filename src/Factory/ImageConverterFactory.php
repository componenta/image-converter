<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Factory;

use Componenta\Config\ContainerValue;
use Componenta\Config\Exception\InvalidContainerValueException;
use Componenta\Detector\FinfoDetector;
use Componenta\Detector\Exception\DetectorConfigurationException;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Converter\Exception\ConversionConfigurationException;
use Componenta\Image\Converter\ImageConverter;
use Componenta\Image\Converter\Internal\DefaultCodecs;
use Componenta\Image\Processing\ImageProcessingLimits;
use Psr\Container\ContainerExceptionInterface;

final readonly class ImageConverterFactory
{
    /**
     * @throws ConversionConfigurationException
     * @throws ContainerExceptionInterface
     * @throws InvalidContainerValueException
     * @throws DetectorConfigurationException
     */
    public function __invoke(ContainerValue $container): ImageConverter
    {
        $detector = $container->has(MimeTypeDetectorInterface::class)
            ? $container->get(MimeTypeDetectorInterface::class, MimeTypeDetectorInterface::class)
            : new FinfoDetector();
        $limits = $container->has(ImageProcessingLimits::class)
            ? $container->get(ImageProcessingLimits::class, ImageProcessingLimits::class)
            : new ImageProcessingLimits();

        return new ImageConverter(
            converters: DefaultCodecs::create($limits, $container),
            detector: $detector,
            limits: $limits,
        );
    }
}
