<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Internal;

use Componenta\Detector\Ext;
use Componenta\Detector\MimeMap;
use Componenta\Detector\MimeType;
use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Processing\MimeTypeAliases;

/** Shared validation for this package's output metadata and fixed codec configuration. @internal */
final class ResultMetadata
{
    private function __construct() {}

    /**
     * @return array{string, string} Normalized MIME type and extension.
     * @throws ConversionException
     */
    public static function validate(string $mimeType, string $extension): array
    {
        $mime = MimeType::tryCreate($mimeType);
        $ext = Ext::tryCreate($extension);
        if ($mime === null || !$mime->isImage() || str_contains($mimeType, ';')
            || !$mime->parameters->isEmpty() || $ext === null || str_starts_with($extension, '.')) {
            throw new ConversionException('Invalid image result metadata or empty content.');
        }
        $extensions = MimeMap::getDefaultMap()[MimeTypeAliases::normalize($mime->value)] ?? [];
        if ($extensions !== [] && !in_array($ext->value, $extensions, true)) {
            throw new ConversionException('Image result extension does not match its MIME type.');
        }
        return [$mime->value, $ext->value];
    }
}
