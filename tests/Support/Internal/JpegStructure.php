<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Internal;

use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Processing\Exception\ImageProcessingException;
use Componenta\Image\Processing\Internal\JpegStructure as Shared;

/** Test-only adapter for existing low-level regression fixtures. */
final class JpegStructure
{
    public static function assertComplete(string $raw): void
    {
        try {
            Shared::assertComplete($raw);
        } catch (ImageProcessingException $error) {
            throw new ConversionException($error->getMessage(), previous: $error->getPrevious() ?? $error);
        }
    }
}
