<?php

declare(strict_types=1);

use Componenta\Image\Converter\Codec\GdJpegConverter;
use Componenta\Image\Converter\Exception\ConversionException;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$raw = base64_decode($argv[1], true);
if ($raw === false) {
    throw new RuntimeException('Invalid fixture.');
}
$codec = new GdJpegConverter();
$supported = $codec->supports('image/png');
try {
    $codec->convert($raw);
    $outcome = 'success';
} catch (ConversionException) {
    $outcome = 'domain-error';
} catch (Throwable $error) {
    $outcome = $error::class;
}
echo json_encode([$supported, $outcome], JSON_THROW_ON_ERROR);
