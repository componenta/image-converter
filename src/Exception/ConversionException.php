<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Exception;

use Componenta\Image\Processing\ImageEncodingValidator;

use function json_encode;
use function preg_match;
use function sprintf;
use function strlen;

/**
 * Thrown when image conversion fails.
 */
class ConversionException extends \RuntimeException implements ConversionExceptionInterface
{
    public static function unsupportedTarget(string $targetType): self
    {
        return new self(sprintf('No image converter is registered for target type %s.', self::describeTarget($targetType)));
    }

    public static function undetectableSourceType(): self
    {
        return new self('Unable to detect source image MIME type.');
    }

    public static function unsupportedSourceType(string $sourceMimeType, string $targetType): self
    {
        return new self(sprintf(
            'Image converter for target type %s does not support source MIME type "%s".',
            self::describeTarget($targetType),
            $sourceMimeType,
        ));
    }

    /** Avoid reflecting control characters or unbounded caller input into diagnostics. */
    private static function describeTarget(string $targetType): string
    {
        if (strlen($targetType) > 256 || preg_match('/[^\x20-\x7e]/', $targetType) === 1) {
            return '[invalid or oversized target]';
        }
        return json_encode($targetType, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function invalidQuality(int $quality): self
    {
        return new self(ImageEncodingValidator::invalidQualityMessage($quality));
    }
}
