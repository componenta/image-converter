<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Internal;

use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Processing\Exception\ImageProcessingException;
use Componenta\Image\Processing\Internal\JpegOrientation as Shared;

/** Test-only adapter for existing low-level regression fixtures. */
final class JpegOrientation
{
    public static function read(string $raw): int
    {
        try {
            return Shared::read($raw);
        } catch (ImageProcessingException $error) {
            throw new ConversionException($error->getMessage(), previous: $error->getPrevious() ?? $error);
        }
    }
}
