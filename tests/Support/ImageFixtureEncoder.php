<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Tests\Support;

/** Generates test fixtures with native GD; does not depend on the processor implementation. */
final class ImageFixtureEncoder
{
    private function __construct() {}

    /** @param callable(): bool $encode */
    public static function capture(callable $encode): string
    {
        ob_start();
        try {
            $ok = $encode();
            $content = ob_get_contents();
            if (!$ok || !is_string($content) || $content === '') {
                throw new \RuntimeException('Unable to encode test fixture.');
            }
            return $content;
        } finally {
            ob_end_clean();
        }
    }
}
