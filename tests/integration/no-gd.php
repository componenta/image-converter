<?php

declare(strict_types=1);

use Componenta\Detector\MimeType;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Converter\Codec\GdJpegConverter;
use Componenta\Image\Converter\Codec\ProcessorConverter;
use Componenta\Image\Converter\Exception\ConversionExceptionInterface;
use Componenta\Image\Converter\ImageConversionOptions;
use Componenta\Image\Converter\ImageConverter;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\Codec\ProcessorCompressor;
use Componenta\Image\Compressor\Exception\CompressionExceptionInterface;
use Componenta\Image\Compressor\ImageCompressionOptions;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Processing\ImageEncodingOptionsInterface;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\ImageProcessingOptions;
use Componenta\Image\Processing\ImageProcessorInterface;
use Psr\Http\Message\StreamInterface;

if (extension_loaded('gd') || extension_loaded('exif')) {
    throw new RuntimeException('Custom-only integration must run without GD and EXIF extensions.');
}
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
$container = new class implements \Psr\Container\ContainerInterface {
    public function has(string $id): bool { return false; }
    public function get(string $id): mixed { throw new RuntimeException('Unexpected service lookup: ' . $id); }
};
$context = new \Componenta\Config\ContainerValue($container, new \Componenta\Config\Config([], new \Componenta\Config\Environment([])));
$defaultConverter = (new \Componenta\Image\Converter\Factory\ImageConverterFactory())($context);
$defaultCompressor = (new \Componenta\Image\Compressor\Factory\ImageCompressorFactory())($context);
if ($defaultConverter->targetMimeTypes !== [] || $defaultCompressor->canCompressFormat('image/jpeg')) {
    throw new RuntimeException('Container factories registered unavailable GD codecs.');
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
$processor = new class implements ImageProcessorInterface {
    public int $calls = 0;

    public function supports(string $sourceMimeType, string $targetMimeType): bool
    {
        return $sourceMimeType === 'image/x-custom'
            && in_array($targetMimeType, ['image/x-custom', 'image/x-other'], true);
    }

    public function process(string $raw, ImageProcessingOptions $options, ImageProcessingLimits $limits = new ImageProcessingLimits()): string
    {
        ++$this->calls;
        if ($options->targetMimeType === 'image/x-custom') {
            return 'small';
        }
        if ($options->encodingOptions === null) {
            throw new RuntimeException('Custom encoding options were not forwarded.');
        }
        return 'converted';
    }
};
$encoding = new class implements ImageEncodingOptionsInterface {
    public string $targetMimeType { get => 'image/x-other'; }
};
$converter = new ProcessorConverter($processor, new ImageProcessingOptions('image/x-other', ['image/x-custom']), 'other');
$compressor = new ProcessorCompressor($processor, new ImageProcessingOptions('image/x-custom', ['image/x-custom']), 'custom');
if ((new ImageConverter([$converter], $detector))->convert('source', 'image/x-other', new ImageConversionOptions(encodingOptions: $encoding))->content !== 'converted'
    || (new ImageCompressor([$compressor], $detector))->compress('source', new ImageCompressionOptions(onlyIfSmaller: true))->content !== 'small'
    || $processor->calls !== 2) {
    throw new RuntimeException('Processor codecs failed without the GD implementation.');
}
foreach ([
    static fn() => new ProcessorConverter($processor, new ImageProcessingOptions('image/x-other', ['image/x-custom']), '.other'),
    static fn() => new ProcessorCompressor($processor, new ImageProcessingOptions('image/x-custom', ['image/x-custom']), 'bad/path'),
] as $invalid) {
    try {
        $invalid();
        throw new RuntimeException('Invalid processor metadata was accepted without GD.');
    } catch (\Componenta\Image\Converter\Exception\ConversionConfigurationException|\Componenta\Image\Compressor\Exception\CompressionConfigurationException) {}
}
if ($processor->calls !== 2) {
    throw new RuntimeException('Invalid codec construction invoked the processor.');
}
echo "Engine-independent processor and container factories passed without the GD package or GD/EXIF extensions.\n";
