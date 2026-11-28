<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Internal;

use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Processing\Exception\ImageProcessingException;
use Componenta\Image\Processing\Internal\EncodedOutput as Shared;

/** Test-only adapter for existing low-level regression fixtures. */
final class EncodedOutput
{
    public static function capture(callable $encode, int $maxBytes = PHP_INT_MAX): string
    {
        try {
            return Shared::capture($encode, $maxBytes);
        } catch (ImageProcessingException $error) {
            throw new ConversionException($error->getMessage(), previous: $error->getPrevious() ?? $error);
        }
    }
}
