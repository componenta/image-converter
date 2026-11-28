<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Factory;

use Componenta\Config\ContainerValue;
use Componenta\Config\Exception\InvalidContainerValueException;
use Componenta\Image\Converter\Codec\GdWebPConverter;
use Componenta\Image\Converter\ImageConversionLimits;
use Psr\Container\ContainerExceptionInterface;

final readonly class GdWebPConverterFactory
{
    /**
     * @throws ContainerExceptionInterface
     * @throws InvalidContainerValueException
     */
    public function __invoke(ContainerValue $container): GdWebPConverter
    {
        $limits = $container->find(ImageConversionLimits::class, type: ImageConversionLimits::class)
            ?? new ImageConversionLimits();

        return new GdWebPConverter(limits: $limits);
    }
}
