<?php

declare(strict_types=1);

use Componenta\Image\Converter\Codec\GdJpegConverter;
use Componenta\Image\Converter\Exception\ConversionException;

$root = dirname(__DIR__, 2);
require $root . '/vendor/composer/ClassLoader.php';
$loader = new Composer\Autoload\ClassLoader();
$loader->addPsr4('Componenta\\Image\\Converter\\', $root . '/src');
$loader->addPsr4('Componenta\\Image\\Processing\\', $argv[1]);
$loader->register();

if (class_exists(Componenta\Image\Gd\GdCodecOptions::class)) {
    throw new RuntimeException('The optional GD package is not isolated.');
}

$codec = new GdJpegConverter();
if ($codec->supports('image/png')) {
    throw new RuntimeException('Codec support must be false without the optional GD package.');
}
try {
    $codec->convert('source');
    throw new RuntimeException('Conversion must fail without the optional GD package.');
} catch (ConversionException $error) {
    if ($error->getMessage() !== 'GD image processor is not installed.') {
        throw $error;
    }
}

echo "ok\n";
