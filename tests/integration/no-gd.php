<?php

declare(strict_types=1);

use Componenta\Mime\MimeType;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Converter\Codec\GdJpegConverter;
use Componenta\Image\Converter\Codec\ProcessorConverter;
use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\Exception\ConversionExceptionInterface;
use Componenta\Image\Converter\ImageConversionOptions;
use Componenta\Image\Converter\ImageConverter;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\Codec\ProcessorCompressor;
use Componenta\Image\Compressor\Exception\CompressionException;
use Componenta\Image\Compressor\Exception\CompressionExceptionInterface;
use Componenta\Image\Compressor\ImageCompressionOptions;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Processing\ImageEncodingOptionsInterface;
use Componenta\Image\Processing\ImageGeometryOptions;
use Componenta\Image\Processing\ImageResize;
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

$unsupported = 'Options are not supported by this image codec.';
$unavailable = 'GD image processor is not installed.';
foreach ([
    [fn() => (new GdJpegConverter())->convert('source'), ConversionException::class, $unavailable],
    [fn() => (new GdJpegCompressor())->compress('source'), CompressionException::class, $unavailable],
    [fn() => (new GdJpegConverter())->convert('source', new ImageConversionOptions(avifSpeed: 0)), ConversionException::class, $unsupported],
    [fn() => (new GdJpegCompressor())->compress('source', new ImageCompressionOptions(compressionLevel: 0)), CompressionException::class, $unsupported],
] as [$operation, $exception, $message]) {
    try {
        $operation();
        throw new RuntimeException('An unavailable codec unexpectedly succeeded.');
    } catch (CompressionExceptionInterface|ConversionExceptionInterface $error) {
        if ($error::class !== $exception || $error->getMessage() !== $message) {
            throw new RuntimeException('Unexpected codec error without GD.', previous: $error);
        }
    }
}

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
$invalidSettings = [
    [['encodingOptions' => $encoding, 'quality' => -1], 'Explicit encoding options cannot be combined with convenience encoding settings.'],
    [['quality' => -1, 'compressionLevel' => 10], 'Image quality must be between 0 and 100, -1 given.'],
    [['compressionLevel' => 10, 'avifSpeed' => 11], 'PNG compression level must be between 0 and 9.'],
    [['compressionLevel' => 0, 'avifSpeed' => 11], 'AVIF speed must be between 0 and 10.'],
    [['compressionLevel' => 0, 'quality' => 0], 'PNG compression level cannot be combined with lossy codec settings.'],
];
foreach ([
    ImageCompressionOptions::class => CompressionException::class,
    ImageConversionOptions::class => ConversionException::class,
] as $options => $exception) {
    foreach ($invalidSettings as [$arguments, $message]) {
        try {
            new $options(...$arguments);
            throw new RuntimeException("Invalid encoding settings accepted by $options.");
        } catch (CompressionException|ConversionException $error) {
            if ($error::class !== $exception || $error->getMessage() !== $message) {
                throw new RuntimeException("Unexpected encoding error for $options.", previous: $error);
            }
        }
    }
}

$geometry = new ImageGeometryOptions(resize: ImageResize::fit(32, 24));
if (!(new ImageCompressionOptions(quality: 0, avifSpeed: 10, onlyIfSmaller: true))->onlyIfSmaller
    || (new ImageConversionOptions(encodingOptions: $encoding, geometry: $geometry))->geometry !== $geometry) {
    throw new RuntimeException('Encoding settings changed the facade-specific options.');
}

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
