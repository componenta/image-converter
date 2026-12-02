<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Factory;

use Componenta\Config\ContainerValue;
use Componenta\Config\Exception\InvalidContainerValueException;
use Componenta\Image\Converter\Codec\GdJpegConverter;
use Componenta\Image\Processing\ImageProcessingLimits;
use Psr\Container\ContainerExceptionInterface;

final readonly class GdJpegConverterFactory
{
    /**
     * @throws ContainerExceptionInterface
     * @throws InvalidContainerValueException
     */
    public function __invoke(ContainerValue $container): GdJpegConverter
    {
        $limits = $container->has(ImageProcessingLimits::class)
            ? $container->get(ImageProcessingLimits::class, ImageProcessingLimits::class)
            : new ImageProcessingLimits();

        return new GdJpegConverter(limits: $limits);
    }
}
