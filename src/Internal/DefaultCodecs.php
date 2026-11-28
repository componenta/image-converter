<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Internal;

use Componenta\Image\Converter\Codec\GdWebPConverter;
use Componenta\Image\Converter\Codec\GdJpegConverter;
use Componenta\Image\Converter\Codec\GdPngConverter;
use Componenta\Image\Converter\Codec\GdAvifConverter;
use Componenta\Image\Converter\ImageConversionLimits;
use Componenta\Image\Converter\ImageConverterInterface;
use Componenta\Image\Converter\ImageConversionTargetProviderInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\ContainerExceptionInterface;

/** @internal Default codec composition shared by both factory entry points. */
final class DefaultCodecs
{
    /**
     * @return list<ImageConverterInterface&ImageConversionTargetProviderInterface>
     * @throws ContainerExceptionInterface If a supplied container cannot resolve a codec.
     */
    public static function create(ImageConversionLimits $limits, ?ContainerInterface $container = null): array
    {
        $codecs = [];
        foreach ([
            GdWebPConverter::class,
            GdJpegConverter::class,
            GdPngConverter::class,
            GdAvifConverter::class,
        ] as $class) {
            $codec = $container !== null && $container->has($class)
                ? $container->get($class)
                : new $class(limits: $limits);

            if (!$codec instanceof ImageConverterInterface || !$codec instanceof ImageConversionTargetProviderInterface) {
                throw new \TypeError('Invalid configured image converter: ' . $class);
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
