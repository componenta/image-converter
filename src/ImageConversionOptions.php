<?php

declare(strict_types=1);

namespace Componenta\Image\Converter;

use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Processing\ImageEncodingOptionsInterface;
use Componenta\Image\Processing\ImageEncodingValidator;
use Componenta\Image\Processing\ImageGeometryOptions;

final readonly class ImageConversionOptions
{
    /** @throws ConversionException */
    public function __construct(
        public ?int $quality = null,
        public ?int $compressionLevel = null,
        public ?int $avifSpeed = null,
        public ?ImageEncodingOptionsInterface $encodingOptions = null,
        public ?ImageGeometryOptions $geometry = null,
    ) {
        $error = ImageEncodingValidator::firstError($quality, $compressionLevel, $avifSpeed, $encodingOptions);
        if ($error !== null) {
            throw new ConversionException($error);
        }
    }
}
