<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Factory;

use Componenta\Config\ContainerValue;
use Componenta\Config\Exception\InvalidContainerValueException;
use Componenta\Image\Converter\Codec\GdWebPConverter;
use Componenta\Image\Processing\ImageProcessingLimits;
use Psr\Container\ContainerExceptionInterface;

final readonly class GdWebPConverterFactory
{
    /**
     * @throws ContainerExceptionInterface
     * @throws InvalidContainerValueException
     */
    public function __invoke(ContainerValue $container): GdWebPConverter
    {
        $limits = $container->has(ImageProcessingLimits::class)
            ? $container->get(ImageProcessingLimits::class, ImageProcessingLimits::class)
            : new ImageProcessingLimits();

        return new GdWebPConverter(limits: $limits);
    }
}
