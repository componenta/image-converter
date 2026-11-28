<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Factory;

use Componenta\Detector\FinfoDetector;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Converter\ImageConverter;
use Componenta\Image\Converter\ImageConversionLimits;
use Componenta\Image\Converter\Internal\DefaultCodecs;
use Componenta\Image\Converter\Exception\ConversionConfigurationException;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;

final readonly class ImageConverterFactory
{
    /**
     * @throws ConversionConfigurationException
     * @throws ContainerExceptionInterface
     */
    public function __invoke(ContainerInterface $container): ImageConverter
    {
        $detector = $container->has(MimeTypeDetectorInterface::class)
            ? $container->get(MimeTypeDetectorInterface::class)
            : new FinfoDetector();
        $limits = $container->has(ImageConversionLimits::class)
            ? $container->get(ImageConversionLimits::class)
            : new ImageConversionLimits();

        return new ImageConverter(
            converters: DefaultCodecs::create($limits, $container),
            detector: $detector,
            limits: $limits,
        );
    }
}
