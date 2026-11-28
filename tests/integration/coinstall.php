<?php

declare(strict_types=1);

use Componenta\Config\ConfigKey;
use Componenta\Image\Converter\ConfigProvider;
use Componenta\Image\Compressor\Exception\CompressionExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionFileExceptionInterface;
use Componenta\Image\Converter\Exception\ConversionExceptionInterface;
use Componenta\Image\Converter\Exception\ConversionFileExceptionInterface;
use Componenta\Image\Compressor\Factory\ImageCompressorFactory;
use Componenta\Image\Converter\Factory\ImageConverterFactory;
use Componenta\Image\Compressor\ImageCompressionOptions;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\ImageCompressorConfigProvider;
use Componenta\Image\Converter\ImageConversionOptions;
use Componenta\Image\Converter\ImageConverter;
use Psr\Container\ContainerInterface;
use Componenta\Config\Config;
use Componenta\Config\ContainerValue;
use Componenta\Config\Environment;

if (!isset($argv[1])) {
    throw new RuntimeException('Pass the consumer autoload path.');
}
require $argv[1];

$processor = new \Componenta\Image\Gd\GdProcessor();
if (!$processor instanceof \Componenta\Image\Processing\ImageProcessorInterface
    || !$processor->supports('image/png', 'image/webp')
    || class_exists('Componenta\\Image\\Processing\\GdProcessor')
    || class_exists('Componenta\\Image\\Processing\\GdEncodingOptions')) {
    throw new RuntimeException('Independent GD processor package boundary is inconsistent.');
}
echo "Independent processor contract and GD implementation passed.", PHP_EOL;

$providers = [
    ImageCompressor::class => new ImageCompressorConfigProvider(),
    ImageConverter::class => new ConfigProvider(),
];
foreach ($providers as $service => $provider) {
    $configuration = $provider();
    if (!isset($configuration[ConfigKey::DEPENDENCIES][ConfigKey::FACTORIES][$service])) {
        throw new RuntimeException('Missing provider registration for ' . $service);
    }
}

$container = new class implements ContainerInterface {
    public function has(string $id): bool
    {
        return false;
    }

    public function get(string $id): mixed
    {
        throw new RuntimeException('Unexpected container lookup: ' . $id);
    }
};

$source = imagecreatetruecolor(24, 8);
if ($source === false) {
    throw new RuntimeException('Could not allocate fixture.');
}
imagealphablending($source, false);
imagesavealpha($source, true);
imagefill($source, 0, 0, imagecolorallocatealpha($source, 0, 0, 0, 127));
imagefilledrectangle($source, 12, 0, 23, 7, imagecolorallocate($source, 20, 180, 90));

ob_start();
try {
    if (!imagepng($source)) {
        throw new RuntimeException('Could not encode fixture.');
    }
    $png = ob_get_contents();
} finally {
    ob_end_clean();
}
if (!is_string($png) || $png === '') {
    throw new RuntimeException('Empty fixture.');
}

$context = new ContainerValue($container, new Config([], new Environment([])));
$converter = (new ImageConverterFactory())($context);
$compressor = (new ImageCompressorFactory())($context);

// Confirm that the public discovery contract reflects the actual factory registry.
$expectedTargets = ['image/webp', 'image/jpeg', 'image/png', 'image/avif'];
$defaultConverter = ImageConverter::createDefault();
$defaultCompressor = ImageCompressor::createDefault();
if ($defaultConverter->targetMimeTypes !== $converter->targetMimeTypes
    || !$defaultConverter->canConvertFormat('image/png', 'webp')
    || !$defaultCompressor->canCompressFormat('image/png')) {
    throw new RuntimeException('Default service factories disagree with container defaults.');
}
echo "Default factories and container composition passed.", PHP_EOL;

if ($converter->targetMimeTypes !== $expectedTargets) {
    throw new RuntimeException('Unexpected registered target MIME types.');
}
if (!$converter->canConvert($png, '.jpg') || !$converter->canConvert($png, 'image/jpeg')
    || $converter->canConvert($png, ".image/jpeg") || $converter->canConvert($png, "jpeg\0")) {
    throw new RuntimeException('Target lookup disagrees with its public registration contract.');
}
echo "Factory target discovery and strict target routing passed.", PHP_EOL;
$converted = $converter->convert($png, 'webp', new ImageConversionOptions(quality: 85));
$compressed = $compressor->compress($converted->content, new ImageCompressionOptions(quality: 80));
$decoded = imagecreatefromstring($compressed->content);
if ($compressed->mimeType !== 'image/webp' || $decoded === false || imagesx($decoded) !== 24
    || imagesy($decoded) !== 8 || ((imagecolorat($decoded, 4, 4) >> 24) & 127) !== 127
    || ((imagecolorat($decoded, 20, 4) >> 24) & 127) !== 0) {
    throw new RuntimeException('Combined image pipeline did not preserve format, dimensions or alpha.');
}

echo "Co-installation, providers and PNG -> WebP -> WebP pipeline passed.", PHP_EOL;

// Compare the facade to a direct processor call for real one-pass geometry
// and engine-owned encoding options, then exercise same-format compression.
$encoding = new \Componenta\Image\Gd\GdEncodingOptions('image/webp', lossless: true);
$geometry = new \Componenta\Image\Processing\ImageGeometryOptions(
    crop: new \Componenta\Image\Processing\ImageCrop(12, 0, 12, 8),
    resize: \Componenta\Image\Processing\ImageResize::exact(6, 4),
);
$onePass = $converter->convert($png, 'webp', new ImageConversionOptions(encodingOptions: $encoding, geometry: $geometry));
$expected = $processor->process($png, new \Componenta\Image\Processing\ImageProcessingOptions($encoding, ['image/png'], $geometry));
$decodedOnePass = imagecreatefromstring($onePass->content);
$compressedOnePass = $compressor->compress($onePass->content, new ImageCompressionOptions(encodingOptions: $encoding));
$decodedCompressed = imagecreatefromstring($compressedOnePass->content);
if ($onePass->content !== $expected || $decodedOnePass === false || $decodedCompressed === false
    || imagesx($decodedOnePass) !== 6 || imagesy($decodedOnePass) !== 4
    || imagesx($decodedCompressed) !== 6 || imagesy($decodedCompressed) !== 4
    || imagecolorat($decodedOnePass, 3, 2) !== 0x14b45a
    || imagecolorat($decodedCompressed, 3, 2) !== 0x14b45a) {
    throw new RuntimeException('One-pass geometry, encoding or lossless compression diverged from direct processing.');
}
echo "One-pass geometry and explicit encoding options passed.", PHP_EOL;


$jpeg = $converter->convert($png, 'jpeg', new ImageConversionOptions(quality: 95));
$jpegPixels = imagecreatefromstring($jpeg->content);
$opaquePng = $converter->convert($jpeg->content, 'png', new ImageConversionOptions(compressionLevel: 6));
$recompressed = $compressor->compress($opaquePng->content, new ImageCompressionOptions(compressionLevel: 9));
$pngPixels = imagecreatefromstring($recompressed->content);
if ($jpegPixels === false || $pngPixels === false || ord($opaquePng->content[25]) !== 2
    || $recompressed->mimeType !== 'image/png' || ord($recompressed->content[25]) !== 2
    || imagesx($pngPixels) !== 24 || imagesy($pngPixels) !== 8) {
    throw new RuntimeException('Opaque JPEG-to-PNG integration failed.');
}
for ($y = 0; $y < 8; ++$y) {
    for ($x = 0; $x < 24; ++$x) {
        if (imagecolorat($jpegPixels, $x, $y) !== imagecolorat($pngPixels, $x, $y)) {
            throw new RuntimeException('Lossless PNG round-trip changed decoded JPEG pixels.');
        }
    }
}
echo "PNG -> JPEG -> RGB PNG -> compressed PNG pipeline passed.", PHP_EOL;

// Same-format processing keeps the opaque RGB representation after geometry;
// passing it through compression must not reintroduce an alpha channel.
$resizeOpaque = new \Componenta\Image\Processing\ImageGeometryOptions(
    resize: \Componenta\Image\Processing\ImageResize::exact(12, 4),
);
$scaled = $processor->process($opaquePng->content, new \Componenta\Image\Processing\ImageProcessingOptions('image/png', ['image/png'], $resizeOpaque));
$scaledCompressed = $compressor->compress($scaled);
$scaledPixels = imagecreatefromstring($scaled);
$scaledCompressedPixels = imagecreatefromstring($scaledCompressed->content);
if ($scaledPixels === false || $scaledCompressedPixels === false
    || ord($scaled[25]) !== 2 || ord($scaledCompressed->content[25]) !== 2
    || imagesx($scaledCompressedPixels) !== 12 || imagesy($scaledCompressedPixels) !== 4) {
    throw new RuntimeException('Opaque PNG geometry or compression introduced an unexpected representation.');
}
for ($y = 0; $y < 4; ++$y) {
    for ($x = 0; $x < 12; ++$x) {
        if (imagecolorat($scaledPixels, $x, $y) !== imagecolorat($scaledCompressedPixels, $x, $y)) {
            throw new RuntimeException('Compression changed the resized opaque PNG pixels.');
        }
    }
}
echo "Opaque RGB PNG geometry and compression passed.", PHP_EOL;

// Verify orientation 3 through both facade paths against the previous native
// 180-degree rotation, with exactly the same decoded pixels.
$exif3 = "Exif\0\0II" . pack('vVvvvVv', 42, 8, 1, 0x112, 3, 1, 3) . "\0\0" . pack('V', 0);
$jpeg3 = substr($jpeg->content, 0, 2) . "\xff\xe1" . pack('n', strlen($exif3) + 2) . $exif3 . substr($jpeg->content, 2);
$native3 = imagerotate($jpegPixels, 180, 0);
if ($native3 === false) {
    throw new RuntimeException('Native rotation reference failed.');
}
$png3 = $converter->convert($jpeg3, 'png');
$png3Pixels = imagecreatefromstring($png3->content);
ob_start();
try {
    imagejpeg($native3, null, 82);
    $jpeg3Reference = ob_get_contents();
} finally {
    ob_end_clean();
}
if ($png3Pixels === false || $compressor->compress($jpeg3)->content !== $jpeg3Reference) {
    throw new RuntimeException('Orientation 3 compression diverges from the native reference.');
}
for ($y = 0; $y < 8; ++$y) {
    for ($x = 0; $x < 24; ++$x) {
        if (imagecolorat($native3, $x, $y) !== imagecolorat($png3Pixels, $x, $y)) {
            throw new RuntimeException('Orientation 3 conversion changed the reference pixels.');
        }
    }
}
echo "In-place orientation 3 is equivalent through both facades.", PHP_EOL;


// Verify alpha through AVIF decoding, re-encoding and conversion in the same
// consumer process. At maximum AVIF quality the endpoint alpha samples
// should remain distinct.
$avif = $converter->convert($png, 'avif', new ImageConversionOptions(quality: 100, avifSpeed: 10));
$avifCompressed = $compressor->compress($avif->content, new ImageCompressionOptions(quality: 100, avifSpeed: 10));
$avifPng = $converter->convert($avifCompressed->content, 'png');
foreach ([$avif, $avifCompressed, $avifPng] as $index => $result) {
    $expectedMime = $index === 2 ? 'image/png' : 'image/avif';
    $decoded = imagecreatefromstring($result->content);
    if ($result->mimeType !== $expectedMime || $decoded === false
        || imagesx($decoded) !== 24 || imagesy($decoded) !== 8
        || ((imagecolorat($decoded, 4, 4) >> 24) & 127) < 125
        || ((imagecolorat($decoded, 20, 4) >> 24) & 127) > 2) {
        throw new RuntimeException('Combined AVIF pipeline lost format, dimensions or transparency.');
    }
}
echo "PNG -> AVIF -> AVIF -> PNG pipeline passed.", PHP_EOL;

// JPEG orientation must be applied exactly once even with unrelated APP1
// metadata preceding EXIF. The two-stage pipeline also verifies distinct
// internal classes from both co-installed libraries.
$xmp = "http://ns.adobe.com/xap/1.0/\0" . '<x:xmpmeta xmlns:x="adobe:ns:meta/"/>';
$exif = "Exif\0\0II" . pack('vVvvvVv', 42, 8, 1, 0x112, 3, 1, 6) . "\0\0" . pack('V', 0);
$orientedJpeg = substr($jpeg->content, 0, 2)
    . "\xff\xe1" . pack('n', strlen($xmp) + 2) . $xmp
    . "\xff\xe1" . pack('n', strlen($exif) + 2) . $exif
    . substr($jpeg->content, 2);
$rotated = $compressor->compress($orientedJpeg, new ImageCompressionOptions(quality: 100));
$rotatedPng = $converter->convert($rotated->content, 'png');
$rotatedPixels = imagecreatefromstring($rotated->content);
$finalPixels = imagecreatefromstring($rotatedPng->content);
if ($rotated->mimeType !== 'image/jpeg' || $rotatedPng->mimeType !== 'image/png'
    || $rotatedPixels === false || $finalPixels === false
    || imagesx($rotatedPixels) !== 8 || imagesy($rotatedPixels) !== 24
    || imagesx($finalPixels) !== 8 || imagesy($finalPixels) !== 24) {
    throw new RuntimeException('EXIF pipeline did not apply orientation exactly once.');
}
$white = imagecolorsforindex($finalPixels, imagecolorat($finalPixels, 4, 4));
$green = imagecolorsforindex($finalPixels, imagecolorat($finalPixels, 4, 20));
if (min($white['red'], $white['green'], $white['blue']) < 220
    || $green['green'] < 140 || $green['green'] <= $green['red'] || $green['green'] <= $green['blue']) {
    throw new RuntimeException('EXIF pipeline did not preserve oriented color regions.');
}
for ($y = 0; $y < 24; ++$y) {
    for ($x = 0; $x < 8; ++$x) {
        if (imagecolorat($rotatedPixels, $x, $y) !== imagecolorat($finalPixels, $x, $y)) {
            throw new RuntimeException('PNG conversion changed rotated JPEG pixels.');
        }
    }
}
echo "JPEG with XMP and EXIF -> JPEG -> PNG pipeline passed.", PHP_EOL;

// Both public orchestration paths must reject a truncated JPEG with a
// valid header, rather than returning GD's repaired image.
$truncated = substr($jpeg->content, 0, -2);
try {
    $compressor->compress($truncated);
    throw new RuntimeException('Compressor accepted a truncated JPEG.');
} catch (CompressionExceptionInterface $error) {
    if (!str_contains($error->getMessage(), 'end marker')) {
        throw $error;
    }
}
try {
    $converter->convert($truncated, 'png');
    throw new RuntimeException('Converter accepted a truncated JPEG.');
} catch (ConversionExceptionInterface $error) {
    if (!str_contains($error->getMessage(), 'end marker')) {
        throw $error;
    }
}
echo "Both packages rejected a truncated JPEG.", PHP_EOL;


// Exercise both file APIs and their disjoint exception contracts in the
// same consumer, using the actual pair of candidate package versions.
$path = tempnam(sys_get_temp_dir(), 'image-coinstall-');
if ($path === false) {
    throw new RuntimeException('Unable to create a fixture file.');
}
try {
    if (file_put_contents($path, $png) !== strlen($png)) {
        throw new RuntimeException('Unable to write the fixture file.');
    }
    if (!$converter->canConvertFormat('image/png', 'webp')
        || !$converter->canConvertFile($path, 'webp')
        || !$compressor->canCompressFormat('image/png')
        || !$compressor->canCompressFile($path)
        || $converter->canConvertFormat('image/png', 'png')
        || $compressor->canCompressFormat('text/plain')
        || $converter->canConvertFile($path . '.missing', 'webp')
        || $compressor->canCompressFile($path . '.missing')) {
        throw new RuntimeException('File and format capability checks are inconsistent.');
    }
    echo "File and format capability checks passed.", PHP_EOL;
    $convertedFromFile = $converter->convertFile($path, 'webp', new ImageConversionOptions(quality: 85));
    $compressedFromFile = $compressor->compressFile($path, new ImageCompressionOptions(compressionLevel: 6));
    if ($convertedFromFile->content !== $converted->content
        || $compressedFromFile->content !== $compressor->compress($png, new ImageCompressionOptions(compressionLevel: 6))->content
        || file_get_contents($path) !== $png) {
        throw new RuntimeException('File methods disagree with byte methods or modified their source.');
    }
    try {
        $converter->convertFile($path . '.missing', 'webp');
        throw new RuntimeException('Converter accepted a missing file.');
    } catch (ConversionFileExceptionInterface $error) {
        if ($error instanceof ConversionExceptionInterface || $error instanceof CompressionFileExceptionInterface) {
            throw new RuntimeException('Conversion file exception leaked into another exception category.');
        }
    }
    try {
        $compressor->compressFile($path . '.missing');
        throw new RuntimeException('Compressor accepted a missing file.');
    } catch (CompressionFileExceptionInterface $error) {
        if ($error instanceof CompressionExceptionInterface || $error instanceof ConversionFileExceptionInterface) {
            throw new RuntimeException('Compression file exception leaked into another exception category.');
        }
    }
} finally {
    unlink($path);
}
echo "File APIs and independent exception contracts passed.", PHP_EOL;


// A PNG with conflicting transparency metadata is not an acceptable static
// image even if the native decoder can recover a raster from its first key.
$chunk = static fn(string $type, string $data): string => pack('N', strlen($data)) . $type . $data . hash('crc32b', $type . $data, true);
$ambiguousPng = "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('N2C5', 2, 1, 8, 2, 0, 0, 0))
    . $chunk('tRNS', pack('n3', 255, 0, 0))
    . $chunk('tRNS', pack('n3', 0, 255, 0))
    . $chunk('IDAT', gzcompress("\0\xff\0\0\0\xff\0")) . $chunk('IEND', '');
foreach ([
    static fn() => $converter->convert($ambiguousPng, 'webp'),
    static fn() => $compressor->compress($ambiguousPng),
] as $operation) {
    try {
        $operation();
        throw new RuntimeException('Image facade accepted conflicting PNG transparency.');
    } catch (ConversionExceptionInterface|CompressionExceptionInterface $error) {
        if (!str_contains($error->getMessage(), 'Invalid or duplicate PNG transparency chunk')
            || !$error->getPrevious() instanceof \Componenta\Image\Processing\Exception\ImageProcessingExceptionInterface) {
            throw $error;
        }
    }
}
echo "PNG reconstruction checks are preserved through both image facades.", PHP_EOL;


// A sparse 8-bit BMP leaves a nonblack background palette entry implicit.
// The PNG encoder must preserve it rather than dropping the unused entry.
$palette = "\x11\x22\x33\0\0\0\xff\0";
$packets = "\0\x02\x02\0\x03\x01\0\0\x05\x01\0\0\0\x01";
$offset = 54 + strlen($palette);
$bmp = 'BM' . pack('VvvV', $offset + strlen($packets), 0, 0, $offset)
    . pack('V3v2V6', 40, 5, 2, 1, 8, 1, strlen($packets), 0, 0, 2, 0)
    . $palette . $packets;
$bmpResult = $converter->convert($bmp, 'png');
$bmpPixels = imagecreatefromstring($bmpResult->content);
if ($bmpPixels === false || ord($bmpResult->content[25]) !== 2
    || imagecolorat($bmpPixels, 0, 1) !== 0x332211 || imagecolorat($bmpPixels, 4, 1) !== 0xff0000) {
    throw new RuntimeException('Sparse BMP conversion lost the implicit background palette entry.');
}
if ($compressor->canCompressFormat('image/bmp')) {
    throw new RuntimeException('BMP must remain a decode-only GD format.');
}
// Rebuild declared sizes so only the missing end marker makes it invalid.
$truncatedPackets = substr($packets, 0, -2);
$truncatedBmp = 'BM' . pack('VvvV', $offset + strlen($truncatedPackets), 0, 0, $offset)
    . pack('V3v2V6', 40, 5, 2, 1, 8, 1, strlen($truncatedPackets), 0, 0, 2, 0)
    . $palette . $truncatedPackets;
try {
    $converter->convert($truncatedBmp, 'png');
    throw new RuntimeException('Conversion accepted BMP RLE without EOB.');
} catch (ConversionExceptionInterface $error) {
    if (!str_contains($error->getMessage(), 'BMP RLE image is missing its end marker')
        || !$error->getPrevious() instanceof \Componenta\Image\Processing\Exception\ImageProcessingExceptionInterface) {
        throw $error;
    }
}
echo "Sparse BMP conversion and RLE framing passed.", PHP_EOL;


// Reject an out-of-range index in an otherwise complete uncompressed BMP.
$invalidRow = "\x01\x02\x01\x02\x01\xff\xff\xff";
$uncompressedBmp = 'BM' . pack('VvvV', $offset + 16, 0, 0, $offset)
    . pack('V3v2V6', 40, 5, 2, 1, 8, 0, 16, 0, 0, 2, 0)
    . $palette . $invalidRow . $invalidRow;
try {
    $converter->convert($uncompressedBmp, 'png');
    throw new RuntimeException('Conversion accepted an unavailable BMP palette entry.');
} catch (ConversionExceptionInterface $error) {
    if (!str_contains($error->getMessage(), 'unavailable palette entry')
        || !$error->getPrevious() instanceof \Componenta\Image\Processing\Exception\ImageProcessingExceptionInterface) {
        throw $error;
    }
}
echo "BMP uncompressed palette guard passed through conversion facade.", PHP_EOL;


// Indexed BMP V4/V5 must use their real palette rather than the additional
// color metadata that GD 2.3.x mistakes for palette entries.
foreach ([108, 124] as $headerSize) {
    $palette = "\x11\x22\x33\0\0\0\xff\0";
    $row = "\0\x01\0\x01\0\0\0\0";
    $pixels = $row . $row;
    $offset = 14 + $headerSize + strlen($palette);
    $extended = 'BM' . pack('VvvV', $offset + strlen($pixels), 0, 0, $offset)
        . pack('V3v2V6', $headerSize, 5, 2, 1, 8, 0, strlen($pixels), 0, 0, 2, 0)
        . str_repeat("\x99", $headerSize - 40) . $palette . $pixels;
    $referenceOffset = 54 + strlen($palette);
    $reference = 'BM' . pack('VvvV', $referenceOffset + strlen($pixels), 0, 0, $referenceOffset)
        . pack('V3v2V6', 40, 5, 2, 1, 8, 0, strlen($pixels), 0, 0, 2, 0)
        . $palette . $pixels;
    foreach (['png', 'webp'] as $target) {
        $actual = $converter->convert($extended, $target);
        $expected = $converter->convert($reference, $target);
        if ($actual->content !== $expected->content) {
            throw new RuntimeException('Extended BMP palette conversion differs from the compatible V3 raster.');
        }
        $compressed = $compressor->compress($actual->content);
        $decoded = imagecreatefromstring($compressed->content);
        if ($decoded === false || imagesx($decoded) !== 5 || imagesy($decoded) !== 2) {
            throw new RuntimeException('Extended BMP pipeline produced an invalid image.');
        }
    }
}
echo "Indexed Windows V4/V5 BMP conversion and subsequent compression passed.", PHP_EOL;


// The AVIF decoder uses the first associated ispe; the clean-aperture
// check must not be misled by a conflicting second spatial extent.
$ambiguousAvif = base64_decode('AAAAIGZ0eXBhdmlmAAAAAGF2aWZtaWYxbWlhZk1BMUEAAAEpbWV0YQAAAAAAAAAhaGRscgAAAAAAAAAAcGljdAAAAAAAAAAAAAAAAAAAAAAOcGl0bQAAAAAAAQAAAB5pbG9jAAAAAEQAAAEAAQAAAAEAAAFRAAAATwAAAChpaW5mAAAAAAABAAAAGmluZmUCAAAAAAEAAGF2MDFDb2xvcgAAAACoaXBycAAAAIdpcGNvAAAAFGlzcGUAAAAAAAAAEAAAAAgAAAAQcGl4aQAAAAADCAgIAAAADGF2MUOBIAAAAAAAE2NvbHJuY2x4AAEADQAGgAAAAChjbGFwAAAACAAAAAEAAAAIAAAAAQAAAAAAAAABAAAAAAAAAAEAAAAUaXNwZQAAAAAAAAAIAAAACAAAABlpcG1hAAAAAAAAAAEAAQYBAoMEhQYAAABXbWRhdBIACgg4DL+wgIaDSDJBEAAAtvwyikVH7+0AB73AnNxypFImajXPS+umIIyk8TKWPYbPDkNJ04dHSgtoF34/iWgREYmq8uH/Zv/8rnpVgPg=', true);
if ($ambiguousAvif === false) {
    throw new RuntimeException('Invalid AVIF fixture.');
}
foreach ([
    static fn() => $converter->convert($ambiguousAvif, 'png'),
    static fn() => $compressor->compress($ambiguousAvif),
] as $operation) {
    try {
        $operation();
        throw new RuntimeException('Image facade accepted ambiguous AVIF geometry.');
    } catch (ConversionExceptionInterface|CompressionExceptionInterface $error) {
        if (!str_contains($error->getMessage(), 'Duplicate AVIF primary item spatial extent')
            || !$error->getPrevious() instanceof \Componenta\Image\Processing\Exception\ImageProcessingExceptionInterface) {
            throw $error;
        }
    }
}
echo "Ambiguous AVIF primary extent rejected through both image facades.", PHP_EOL;
