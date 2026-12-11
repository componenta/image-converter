<?php

declare(strict_types=1);

use Componenta\Detector\FinfoDetector;
use Componenta\Image\Converter\Codec\GdJpegConverter;
use Componenta\Image\Converter\Codec\GdPngConverter;
use Componenta\Image\Converter\Codec\GdWebPConverter;
use Componenta\Image\Converter\Codec\GdAvifConverter;
use Componenta\Image\Converter\ImageConverter;
use Componenta\Image\Converter\ImageConversionOptions;

if (($argv[1] ?? '') === 'fixture') {
    [, , $path, $format, $width, $height] = $argv;
    $image = imagecreatetruecolor((int) $width, (int) $height);
    if ($image === false) {
        throw new RuntimeException('Unable to allocate benchmark fixture.');
    }
    for ($y = 0; $y < (int) $height; $y += 32) {
        for ($x = 0; $x < (int) $width; $x += 32) {
            $color = imagecolorallocate($image, $x % 251, $y % 253, ($x + $y) % 255);
            imagefilledrectangle($image, $x, $y, $x + 31, $y + 31, $color);
        }
    }
    $ok = match ($format) {
        'jpeg', 'jpeg-exif' => imagejpeg($image, $path, 90),
        'png' => imagepng($image, $path, 6),
        'webp' => imagewebp($image, $path, 90),
        'avif' => imageavif($image, $path, 90),
        'bmp' => imagebmp($image, $path),
        default => throw new InvalidArgumentException('Unknown fixture format.'),
    };
    if (!$ok || !is_file($path) || filesize($path) === 0) {
        throw new RuntimeException('Unable to encode benchmark fixture.');
    }

    if ($format === 'jpeg-exif') {
        // Orientation 1 preserves the fixture dimensions.
        // A genuine EXIF APP1 segment activates the metadata-reading path.
        $bytes = file_get_contents($path);
        if ($bytes === false) {
            throw new RuntimeException('Unable to read JPEG fixture.');
        }
        $exif = "Exif\0\0II" . pack('vVvvvVv', 42, 8, 1, 0x112, 3, 1, 1)
            . "\0\0" . pack('V', 0);
        $bytes = substr($bytes, 0, 2) . "\xff\xe1" . pack('n', strlen($exif) + 2)
            . $exif . substr($bytes, 2);
        if (file_put_contents($path, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('Unable to write EXIF fixture.');
        }
        $metadata = exif_read_data($path, 'IFD0', true, false);
        if (($metadata['IFD0']['Orientation'] ?? null) !== 1) {
            throw new RuntimeException('EXIF benchmark fixture is invalid.');
        }
    }

    exit(0);
}

if (($argv[1] ?? '') !== 'run' || count($argv) !== 6) {
    throw new InvalidArgumentException('Usage: rss-probe.php run AUTOLOAD FIXTURE TARGET VERSION');
}
[, , $autoload, $path, $target, $version] = $argv;
require $autoload;

$file = (new ReflectionClass(ImageConverter::class))->getFileName();
$actualVersion = is_string($file) && str_contains($file, '/.regression-baseline/')
    ? 'reference'
    : 'v2';
if ($actualVersion !== $version) {
    throw new RuntimeException('Wrong library resolved for RSS measurement: ' . $file);
}

$source = file_get_contents($path);
if ($source === false) {
    throw new RuntimeException('Unable to read fixture.');
}
$service = new ImageConverter(detector: new FinfoDetector(), converters: [
    new GdJpegConverter(), new GdPngConverter(), new GdWebPConverter(), new GdAvifConverter(),
]);
$started = hrtime(true);
$options = $target === 'png'
    ? new ImageConversionOptions(compressionLevel: 6)
    : new ImageConversionOptions(quality: 80);
$result = $service->convert($source, $target, $options);
$elapsed = (hrtime(true) - $started) / 1e6;
$usage = getrusage();
$output = getimagesizefromstring($result->content);
$input = getimagesizefromstring($source);
if ($input === false || $output === false || $output[0] !== $input[0]
    || $output[1] !== $input[1] || $output['mime'] !== 'image/' . $target) {
    throw new RuntimeException('Unexpected image dimensions or format.');
}
echo json_encode([
    'version' => $version,
    'case' => basename($path) . '->' . $target,
    'time_ms' => round($elapsed, 3),
    'peak_rss_kib' => $usage['ru_maxrss'],
    'php_peak_bytes' => memory_get_peak_usage(true),
    'output_bytes' => $result->size,
], JSON_THROW_ON_ERROR), PHP_EOL;
