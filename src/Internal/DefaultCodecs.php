<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Internal;

use Componenta\Image\Converter\Codec\GdWebPConverter;
use Componenta\Image\Converter\Codec\GdJpegConverter;
use Componenta\Image\Converter\Codec\GdPngConverter;
use Componenta\Image\Converter\Codec\GdAvifConverter;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Converter\ImageConverterInterface;
use Componenta\Image\Converter\ImageConversionTargetProviderInterface;
use Componenta\Config\ContainerValue;
use Componenta\Config\Exception\InvalidContainerValueException;
use Psr\Container\ContainerExceptionInterface;

/** @internal Default codec composition shared by both factory entry points. */
final class DefaultCodecs
{
    /**
     * @return list<ImageConverterInterface&ImageConversionTargetProviderInterface>
     * @throws ContainerExceptionInterface If a supplied container cannot resolve a codec.
     * @throws InvalidContainerValueException If a configured codec has the wrong type.
     */
    public static function create(ImageProcessingLimits $limits, ?ContainerValue $container = null): array
    {
        $codecs = [];
        foreach ([
            GdWebPConverter::class,
            GdJpegConverter::class,
            GdPngConverter::class,
            GdAvifConverter::class,
        ] as $class) {
            $codec = $container !== null && $container->has($class)
                ? $container->get($class, ImageConverterInterface::class)
                : new $class(limits: $limits);

            if (!$codec instanceof ImageConversionTargetProviderInterface) {
                throw InvalidContainerValueException::forService($class, ImageConversionTargetProviderInterface::class, $codec);
            }

            // Preserve explicitly substituted codecs. Only built-in codecs are
            // filtered using their advertised GD capabilities.
            if (!$codec instanceof $class) {
                $codecs[] = $codec;
                continue;
            }
            foreach (['image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/bmp'] as $mimeType) {
                if ($codec->supports($mimeType)) {
                    $codecs[] = $codec;
                    break;
                }
            }
        }

        return $codecs;
    }
}
