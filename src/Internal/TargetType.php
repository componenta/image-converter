<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Internal;

use Componenta\Image\Converter\Exception\ConversionConfigurationException;
use Componenta\Image\Processing\MimeTypeAliases;

use function in_array;
use function is_string;
use function preg_match;
use function str_contains;
use function str_starts_with;
use function strtolower;
use function substr;
use function trim;

/** Target routing and alias validation shared by the registry and processor codec. @internal */
final class TargetType
{
    private function __construct() {}

    public static function normalize(string $targetType): string
    {
        // Only horizontal whitespace is permitted around a MIME type or short alias.
        $targetType = strtolower(trim($targetType, " \t"));
        $isMime = str_starts_with($targetType, 'image/');
        $name = $isMime ? substr($targetType, 6) : $targetType;
        if (!$isMime && str_starts_with($name, '.') && !str_contains($name, '/')) {
            $name = substr($name, 1);
        }
        $mime = MimeTypeAliases::normalize('image/' . $name);

        return $isMime ? $mime : substr($mime, 6);
    }

    /** @throws ConversionConfigurationException */
    public static function alias(mixed $alias, string $canonicalSubtype): string
    {
        if (!is_string($alias)) {
            throw new ConversionConfigurationException('Invalid image conversion alias.');
        }
        $target = self::normalize($alias);
        if (!preg_match('/^[a-z0-9][a-z0-9!#$&^_.+-]*$/D', $target)) {
            throw new ConversionConfigurationException('Invalid image conversion alias.');
        }
        if (in_array($target, ['jpeg', 'png', 'webp', 'avif'], true) && $target !== $canonicalSubtype) {
            throw new ConversionConfigurationException('Alias conflicts with a built-in image format.');
        }
        return $target;
    }
}
