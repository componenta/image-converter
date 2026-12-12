<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Internal;

use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\Exception\ConversionExceptionInterface;
use Componenta\Image\Converter\Exception\ConversionStreamException;
use Componenta\Image\Converter\Exception\ConversionStreamExceptionInterface;
use Componenta\Image\Converter\Exception\ConversionStreamPositionRestoreException;
use Componenta\Image\Processing\Internal\ImageSourceAdapter;
use Throwable;

/** @internal */
final class SourceReader extends ImageSourceAdapter
{
    protected static function isFacadeFailure(Throwable $error): bool
    {
        return $error instanceof ConversionExceptionInterface || $error instanceof ConversionStreamExceptionInterface;
    }

    protected static function inputFailure(string $message, ?Throwable $previous): ConversionException
    {
        return new ConversionException($message, previous: $previous);
    }

    protected static function streamFailure(string $message, Throwable $previous): ConversionStreamException
    {
        return new ConversionStreamException($message, previous: $previous);
    }

    protected static function restorationFailure(
        Throwable $previous,
        ?Throwable $readFailure,
    ): ConversionStreamPositionRestoreException {
        return new ConversionStreamPositionRestoreException($previous, $readFailure);
    }
}
