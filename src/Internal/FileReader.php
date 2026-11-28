<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Internal;

use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\Exception\ConversionFileExceptionInterface;
use Componenta\Image\Converter\Exception\ConversionFileReadException;
use Componenta\Image\Converter\Exception\ConversionFileCloseException;
use Componenta\Image\Converter\Exception\ConversionFileUnavailableException;
use Componenta\Image\Converter\Exception\ConversionInvalidFileException;
use Componenta\Stdlib\Exception\FileExceptionInterface as ReaderExceptionInterface;
use Componenta\Stdlib\Exception\FileReadException;
use Componenta\Stdlib\Exception\FileCloseException;
use Componenta\Stdlib\Exception\FileSizeLimitException;
use Componenta\Stdlib\Exception\FileUnavailableException;
use Componenta\Stdlib\Exception\InvalidFileException;
use Componenta\Stdlib\FileReader as LocalFileReader;

/** @internal Adapts shared file acquisition failures to the image processing contract. */
final class FileReader
{
    /**
     * @throws ConversionFileExceptionInterface
     * @throws ConversionException If the input byte limit is exceeded.
     */
    public static function read(string $path, int $maxBytes): string
    {
        try {
            return LocalFileReader::read($path, $maxBytes);
        } catch (FileSizeLimitException $error) {
            throw new ConversionException('Image source exceeds the input byte limit.', previous: $error);
        } catch (InvalidFileException $error) {
            throw new ConversionInvalidFileException($error->getMessage(), previous: $error);
        } catch (FileUnavailableException $error) {
            throw new ConversionFileUnavailableException($error->getMessage(), previous: $error->getPrevious() ?? $error);
        } catch (FileCloseException $error) {
            throw new ConversionFileCloseException(
                $error->getMessage(),
                previous: $error->getPrevious() ?? $error,
                readFailure: $error->readFailure,
            );
        } catch (FileReadException $error) {
            throw new ConversionFileReadException(
                $error->getMessage(),
                previous: $error->getPrevious() ?? $error,
                readFailure: $error->readFailure,
            );
        } catch (ReaderExceptionInterface $error) {
            throw new ConversionFileReadException($error->getMessage(), previous: $error);
        }
    }
}
