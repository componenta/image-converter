<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Exception;

/** Opening, reading or closing a regular image file failed. */
final class ConversionFileReadException extends \RuntimeException implements ConversionFileExceptionInterface
{
    public function __construct(
        string $message = '',
        int $code = 0,
        ?\Throwable $previous = null,
        /** An earlier failure, if closing the file also failed. */
        public readonly ?\Throwable $readFailure = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
