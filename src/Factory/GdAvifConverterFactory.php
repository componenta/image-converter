<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Factory;

use Componenta\Config\ContainerValue;
use Componenta\Config\Exception\InvalidContainerValueException;
use Componenta\Image\Converter\Codec\GdAvifConverter;
use Componenta\Image\Processing\ImageProcessingLimits;
use Psr\Container\ContainerExceptionInterface;

final readonly class GdAvifConverterFactory
{
    /**
     * @throws ContainerExceptionInterface
     * @throws InvalidContainerValueException
     */
    public function __invoke(ContainerValue $container): GdAvifConverter
    {
        $limits = $container->find(ImageProcessingLimits::class, type: ImageProcessingLimits::class)
            ?? new ImageProcessingLimits();

        return new GdAvifConverter(limits: $limits);
    }
}
