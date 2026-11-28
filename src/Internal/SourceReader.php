<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Internal;

use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\Exception\ConversionExceptionInterface;
use Componenta\Image\Converter\Exception\ConversionStreamException;
use Componenta\Image\Converter\Exception\ConversionStreamExceptionInterface;
use Componenta\Image\Converter\Exception\ConversionStreamPositionRestoreException;
use Componenta\Stdlib\Exception\StreamExceptionInterface as ReaderExceptionInterface;
use Componenta\Stdlib\Exception\StreamPositionRestoreException as ReaderRestoreException;
use Componenta\Stdlib\Exception\StreamSizeLimitException;
use Componenta\Stdlib\StreamReader;
use Componenta\Stdlib\StreamReadMode;
use Psr\Http\Message\StreamInterface;

/** @internal Translates shared stream acquisition failures to the image processing contract. */
final class SourceReader
{
    /**
     * @throws ConversionExceptionInterface
     * @throws ConversionStreamExceptionInterface
     */
    public static function read(
        string|StreamInterface $source,
        int $maxBytes,
        StreamReadMode $mode = StreamReadMode::Auto,
    ): string
    {
        if (is_string($source)) {
            if (strlen($source) > $maxBytes) {
                throw new ConversionException('Image source exceeds the input byte limit.');
            }
            return $source;
        }

        try {
            return StreamReader::read($source, $maxBytes, $mode);
        } catch (ReaderExceptionInterface|\RuntimeException $error) {
            throw self::translate($error);
        }
    }

    private static function translate(\Throwable $error): \Throwable
    {
        if ($error instanceof ReaderRestoreException) {
            return new ConversionStreamPositionRestoreException(
                $error->getPrevious() ?? $error,
                $error->readFailure === null ? null : self::translate($error->readFailure),
            );
        }
        if ($error instanceof StreamSizeLimitException) {
            return new ConversionException('Image source exceeds the input byte limit.', previous: $error);
        }
        if ($error instanceof ReaderExceptionInterface) {
            $previous = $error->getPrevious();
            if ($previous instanceof ConversionExceptionInterface || $previous instanceof ConversionStreamExceptionInterface) {
                return $previous;
            }
            return new ConversionStreamException($error->getMessage(), previous: $previous ?? $error);
        }
        if ($error instanceof \RuntimeException
            && !$error instanceof ConversionExceptionInterface
            && !$error instanceof ConversionStreamExceptionInterface) {
            return new ConversionStreamException('Unable to read image source.', previous: $error);
        }
        return $error;
    }
}
