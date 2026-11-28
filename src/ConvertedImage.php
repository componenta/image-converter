<?php

declare(strict_types=1);

namespace Componenta\Image\Converter;

use Componenta\Image\Converter\Exception\ConversionException;

use Componenta\Image\Converter\Internal\ResultMetadata;

/** Image bytes with validated, normalized format metadata. */
final class ConvertedImage
{
    public readonly string $mimeType;
    public readonly string $extension;

    /** @throws ConversionException */
    public function __construct(
        public readonly string $content,
        string $mimeType,
        string $extension,
    ) {
        if ($content === '') {
            throw new ConversionException('Invalid image result metadata or empty content.');
        }
        [$this->mimeType, $this->extension] = ResultMetadata::validate($mimeType, $extension);
    }

    public int $size {
        get => strlen($this->content);
    }
}
