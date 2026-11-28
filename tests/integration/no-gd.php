<?php

declare(strict_types=1);

use Componenta\Detector\MimeType;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Converter\Codec\GdJpegConverter;
use Componenta\Image\Converter\ConvertedImage;
use Componenta\Image\Converter\Exception\ConversionExceptionInterface;
use Componenta\Image\Converter\ImageConversionOptions;
use Componenta\Image\Converter\ImageConversionTargetProviderInterface;
use Componenta\Image\Converter\ImageConverter;
use Componenta\Image\Converter\ImageConverterInterface;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\CompressedImage;
use Componenta\Image\Compressor\Exception\CompressionExceptionInterface;
use Componenta\Image\Compressor\ImageCompressionOptions;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\ImageCompressorInterface;
use Psr\Http\Message\StreamInterface;

require $argv[1];
if (class_exists(\Componenta\Image\Gd\GdProcessor::class)) {
    throw new RuntimeException('Optional GD implementation was installed transitively.');
}
if (ImageConverter::createDefault()->targetMimeTypes !== []
    || ImageCompressor::createDefault()->canCompressFormat('image/jpeg')
    || (new GdJpegConverter())->supports('image/png')
    || (new GdJpegCompressor())->supports('image/jpeg')) {
    throw new RuntimeException('Built-in codecs must not report support without the GD package.');
}
try {
    (new GdJpegConverter())->convert('source');
    throw new RuntimeException('Unavailable converter unexpectedly succeeded.');
} catch (ConversionExceptionInterface) {}
try {
    (new GdJpegCompressor())->compress('source');
    throw new RuntimeException('Unavailable compressor unexpectedly succeeded.');
} catch (CompressionExceptionInterface) {}

$detector = new class implements MimeTypeDetectorInterface {
    public function detectMimeType(string|StreamInterface $content): ?MimeType
    {
        return new MimeType('image/x-custom');
    }
};
$converter = new class implements ImageConverterInterface, ImageConversionTargetProviderInterface {
    public string $targetMimeType { get => 'image/x-other'; }
    public array $targetAliases { get => []; }
    public function supports(string $mimeType): bool { return $mimeType === 'image/x-custom'; }
    public function convert(string|StreamInterface $source, ?ImageConversionOptions $options = null): ConvertedImage
    {
        return new ConvertedImage('converted', 'image/x-other', 'other');
    }
};
$compressor = new class implements ImageCompressorInterface {
    public function supports(string $mimeType): bool { return $mimeType === 'image/x-custom'; }
    public function compress(string|StreamInterface $source, ?ImageCompressionOptions $options = null): CompressedImage
    {
        return new CompressedImage('small', 'image/x-custom', 'custom');
    }
};
if ((new ImageConverter([$converter], $detector))->convert('source', 'image/x-other')->content !== 'converted'
    || (new ImageCompressor([$compressor], $detector))->compress('source')->content !== 'small') {
    throw new RuntimeException('Custom codecs failed without the GD implementation.');
}
echo "Custom-only consumer passed without the GD package.\n";
