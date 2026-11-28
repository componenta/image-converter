<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Internal;

use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Processing\Exception\ImageProcessingException;
use Componenta\Image\Processing\Internal\WebpStructure as Shared;

/** Test-only adapter for existing low-level regression fixtures. */
final class WebpStructure
{
    public static function assertStatic(string $raw): void
    {
        try {
            Shared::assertStatic($raw);
        } catch (ImageProcessingException $error) {
            throw new ConversionException($error->getMessage(), previous: $error->getPrevious() ?? $error);
        }
    }
}
