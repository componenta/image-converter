<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Factory;

use Componenta\Config\ContainerValue;
use Componenta\Config\Exception\InvalidContainerValueException;
use Componenta\Image\Converter\Codec\GdJpegConverter;
use Componenta\Image\Converter\ImageConversionLimits;
use Psr\Container\ContainerExceptionInterface;

final readonly class GdJpegConverterFactory
{
    /**
     * @throws ContainerExceptionInterface
     * @throws InvalidContainerValueException
     */
    public function __invoke(ContainerValue $container): GdJpegConverter
    {
        $limits = $container->find(ImageConversionLimits::class, type: ImageConversionLimits::class)
            ?? new ImageConversionLimits();

        return new GdJpegConverter(limits: $limits);
    }
}
