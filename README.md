# Componenta Image Converter

[Русский](README.ru.md)

Convert still raster images to a selected format. For same-format recompression, use [Image Compressor](https://github.com/componenta/image-compressor).

## Installation

```sh
composer require componenta/image-converter componenta/gd-image-processor
```

Requires PHP 8.4 or later within PHP 8.x. GD and EXIF are required only when the optional GD implementation is installed. Dependencies: Componenta Config 4, [Componenta File Reader 1](https://github.com/componenta/file-reader), [Componenta Stream Reader 1](https://github.com/componenta/stream-reader) and MIME Type Detector 3.

Documentation for version 2.x. [Upgrade guide](UPGRADE.md).

Namespace: `Componenta\Image\Converter`.

The built-in GD codecs use [componenta/gd-image-processor](https://github.com/componenta/gd-image-processor), installed explicitly when using the built-in codecs. Install only `componenta/image-converter` for custom codecs without GD. Without the GD implementation, the default factory registers no built-in codecs and their direct operations fail with a conversion exception. The independent processing contract is provided by [componenta/image-processing](https://github.com/componenta/image-processing).

## Quick start

```php
use Componenta\Image\Converter\ImageConverter;
use Componenta\Image\Converter\ImageConversionOptions;

$converter = ImageConverter::createDefault();

$image = $converter->convertFile(
    'photo.png',
    'webp',
    new ImageConversionOptions(quality: 85),
);

file_put_contents('photo.webp', $image->content);
```

`convertFile()` accepts a local file path; `convert()` accepts image bytes or a PSR-7 stream. The orchestrator detects the MIME type from the content and selects a registered codec.

## Supported formats

| Target | Sources | Codec | Default |
| --- | --- | --- | --- |
| JPEG | PNG, WebP, AVIF, BMP | `GdJpegConverter` | `quality: 82` |
| PNG | JPEG, WebP, AVIF, BMP | `GdPngConverter` | `compressionLevel: 6` |
| WebP | JPEG, PNG, AVIF, BMP | `GdWebPConverter` | `quality: 80` |
| AVIF | JPEG, PNG, WebP, BMP | `GdAvifConverter` | `quality: 80` |

Specify the target using its MIME type, short name or registered extension: `image/jpeg`, `jpeg`, `jpg`, `.jpg`. Matching is case-insensitive. Built-in converters do not perform same-format operations.

## Public API

### [`ImageConverter`](src/ImageConverter.php)

Selects the registered converter for the target format.

#### `__construct()`

`__construct(iterable $converters = [], MimeTypeDetectorInterface $detector = new FinfoDetector(), ImageProcessingLimits $limits = new ImageProcessingLimits())`

Creates the service with the supplied codecs.

| Argument | Description |
| --- | --- |
| `$converters` | Codecs implementing both converter contracts. Empty by default. |
| `$detector` | Detects the source image MIME type. Defaults to `FinfoDetector`. |
| `$limits` | Input and output byte limits; defaults to the standard limits. |

**Exceptions:** `ConversionConfigurationException`.

#### `createDefault()`

`createDefault(MimeTypeDetectorInterface $detector = new FinfoDetector(), ImageProcessingLimits $limits = new ImageProcessingLimits()): self`

Static factory creates an instance with all built-in codecs available in the installed GD build. The ordinary constructor defaults to an empty registry.

| Argument | Description |
| --- | --- |
| `$detector` | MIME detector; defaults to `FinfoDetector`. |
| `$limits` | Limits shared by the orchestrator and all created codecs. |

**Returns:** `ImageConverter`.

**Exceptions:** `ConversionConfigurationException`.

#### `convert()`

`convert(string|StreamInterface $source, string $targetType, ?ImageConversionOptions $options = null): ConvertedImage`

Converts an image to the specified format.

| Argument | Description |
| --- | --- |
| `$source` | Image bytes or a PSR-7 stream. Not a file path. |
| `$targetType` | Target MIME type, short name or extension, e.g. `webp`, `image/webp`, `.webp`. |
| `$options` | Operation settings. `null` uses codec defaults. |

**Returns:** `ConvertedImage` — result bytes and metadata.

**Exceptions:** `ConversionExceptionInterface`, `ConversionStreamExceptionInterface`.

#### `convertFile()`

`convertFile(string $path, string $targetType, ?ImageConversionOptions $options = null): ConvertedImage`

Converts an image from a local file without modifying it.

| Argument | Description |
| --- | --- |
| `$path` | Path to a regular local file. URLs and stream wrappers are unsupported. |
| `$targetType` | Target MIME type, short name or extension, e.g. `webp`, `image/webp`, `.webp`. |
| `$options` | Operation settings. `null` uses codec defaults. |

**Returns:** `ConvertedImage` — result bytes and metadata.

**Exceptions:** `ConversionExceptionInterface`, `ConversionFileExceptionInterface`.

Reading is bounded by `maxInputBytes`. Symlinks to regular files are allowed. The application must authorize the path.

#### `canConvertFormat()`

`canConvertFormat(string $sourceMimeType, string $targetType): bool`

Checks whether the source MIME type can be converted to the target format. Does not read image data, invoke the MIME detector or process an image.

| Argument | Description |
| --- | --- |
| `$sourceMimeType` | Source image MIME type without parameters, e.g. `image/jpeg`. Case-insensitive; known aliases are supported by codecs. |
| `$targetType` | Target MIME type, short name or extension, e.g. `webp`, `image/webp`, `.webp`. |

**Returns:** `true` if a suitable registered codec supports the source format; otherwise `false`. Invalid MIME types, MIME wildcards and parameterized values return `false`.

With built-in codecs, the check also reflects native codec availability. Use it to select formats without reading image data.

#### `canConvert()`

`canConvert(string|StreamInterface $source, string $targetType): bool`

Checks whether conversion to the selected format is available.

| Argument | Description |
| --- | --- |
| `$source` | Image bytes or a PSR-7 stream. Not a file path. |
| `$targetType` | Target MIME type, short name or extension, e.g. `webp`, `image/webp`, `.webp`. |

**Returns:** `true` if the source MIME type is detected and a suitable converter is registered. `false` for unavailable formats, read or detection failures, excessive input size, or non-seekable streams.

**Exceptions:** `ConversionStreamPositionRestoreExceptionInterface`.

A positive result does not guarantee successful processing. Do not call this before every operation: `convert()` performs its own checks.

#### `canConvertFile()`

`canConvertFile(string $path, string $targetType): bool`

Checks whether an image from a local file can be converted. Does not modify the file or process the image.

| Argument | Description |
| --- | --- |
| `$path` | Path to a regular local file. URLs and stream wrappers are unsupported. |
| `$targetType` | Target image format. |

**Returns:** `true` if the file can be read within `maxInputBytes`, its MIME type detected, and a suitable codec found; otherwise `false`. Missing or inaccessible files, invalid paths, ordinary read failures, excessive input size and unsupported formats return `false`.

**Exceptions:** `ConversionFileCloseException` if closing the owned file handle fails.

Symlinks to regular files are allowed. The application must authorize the path. A positive result does not guarantee successful processing: image content, dimensions and options are checked during processing.

#### `addConverter()`

`addConverter(ImageConverterInterface&ImageConversionTargetProviderInterface $converter): void`

Registers a target codec. Conflicting MIME types or aliases are rejected without changing the registry.

| Argument | Description |
| --- | --- |
| `$converter` | A converter implementing `ImageConverterInterface` and `ImageConversionTargetProviderInterface`. |

**Exceptions:** `ConversionConfigurationException`.

#### Properties

| Property | Type | Description |
| --- | --- | --- |
| `targetMimeTypes` | `list<string>` | Unique registered MIME types in registration order, without aliases. Read-only; an empty registry returns `[]`. Does not check GD encoder availability. |

### Codecs

Built-in codecs are in `Componenta\Image\Converter\Codec`. Use a converter directly when the target format is known.

```php
use Componenta\Image\Converter\Codec\GdWebPConverter;

$codec = new GdWebPConverter(defaultQuality: 85);
$image = $codec->convert($source);
```

Here, `$source` is image bytes or a PSR-7 stream.

Built-in codec constructor arguments:

| Argument | Type | Description |
| --- | --- | --- |
| `defaultQuality` | `int` | JPEG, WebP, AVIF: quality from 0 to 100. Defaults are listed in the format table. |
| `defaultCompressionLevel` | `int` | PNG: compression level from 0 to 9, default 6. |
| `limits` | `ImageProcessingLimits` | Resource limits; defaults to the standard limits. |
| `processor` | `?ImageProcessorInterface` | Optional processor compatible with GD encoding options; defaults to the installed GD implementation. |

**Exceptions:** `ConversionConfigurationException`.

### [`ImageConverterInterface`](src/ImageConverterInterface.php)

Codec contract. Implement it to add a custom format or processing strategy.

#### `convert()`

`convert(string|StreamInterface $source, ?ImageConversionOptions $options = null): ConvertedImage`

Converts an image to the codec's fixed target format.

| Argument | Description |
| --- | --- |
| `$source` | Image bytes or a PSR-7 stream. Not a file path. |
| `$options` | Operation settings. `null` uses codec defaults. |

**Returns:** `ConvertedImage` — result bytes and metadata.

**Exceptions:** `ConversionExceptionInterface`, `ConversionStreamExceptionInterface`.

#### `supports()`

`supports(string $mimeType): bool`

Checks support for a known source MIME type without reading the image. Built-in codecs also check the availability of required GD codecs.

| Argument | Description |
| --- | --- |
| `$mimeType` | Source MIME type, e.g. `image/jpeg`. |

**Returns:** `true` if the format is supported; otherwise `false`.

The orchestrator calls this method itself. It does not validate image content or size limits.

### [`ImageConversionTargetProviderInterface`](src/ImageConversionTargetProviderInterface.php)

Additional contract required to register a converter with the orchestrator.

| Property | Type | Description |
| --- | --- | --- |
| `targetMimeType` | `string` | One fixed image MIME type without parameters, e.g. `image/x-special`. |
| `targetAliases` | `list<string>` | Additional short names or extensions, e.g. `['special']`. |

The canonical MIME type and its subtype are available automatically: `image/x-special` and `x-special`. The alias `special` does not register `image/special`. The result must match the declared format.

Pass a custom codec to the constructor or register it with `addConverter()`. When called by the orchestrator it receives image bytes and is responsible for valid output, supported options and processing limits.

### [`ImageConversionOptions`](src/ImageConversionOptions.php)

Immutable operation settings.

| Parameter | Formats | Type / default | Description |
| --- | --- | --- | --- |
| `quality` | JPEG, WebP, AVIF | `?int` / `null` | Quality from 0 to 100. |
| `compressionLevel` | PNG | `?int` / `null` | Compression level from 0 to 9; does not change PNG encoding quality. |
| `avifSpeed` | AVIF | `?int` / `null` | Speed from 0 to 10; lower favors compression over speed. |

`null` uses codec defaults; GD selects the default AVIF speed. Invalid combinations and values are rejected.

**Exceptions:** `ConversionException`.

### [`ConvertedImage`](src/ConvertedImage.php)

Operation result. All properties are read-only.

| Property | Type | Description |
| --- | --- | --- |
| `content` | `string` | Image bytes. |
| `mimeType` | `string` | MIME type, e.g. `image/webp`. |
| `extension` | `string` | Extension without a leading dot, e.g. `webp`. |
| `size` | `int` | Size in bytes. |

Construct a custom result: `new ConvertedImage($content, $mimeType, $extension)`. Content must be nonempty; the image MIME type must have no parameters; the extension must be valid and match known formats. MIME type and extension are lowercased. Metadata validation does not validate image bytes.

**Exceptions:** `ConversionException`.

### [`ImageProcessingLimits`](https://github.com/componenta/image-processing/blob/main/src/ImageProcessingLimits.php)

Immutable resource limits. All values must be positive.

| Parameter | Type | Default | Description |
| --- | --- | --- | --- |
| `maxInputBytes` | `int` | `33554432` | Maximum input size (32 MiB). |
| `maxPixels` | `int` | `16000000` | Maximum pixel count. |
| `maxWidth` | `int` | `8192` | Maximum width. |
| `maxHeight` | `int` | `8192` | Maximum height. |
| `maxOutputBytes` | `int` | `67108864` | Maximum output size (64 MiB). |

Invalid limit values throw `InvalidArgumentException`.

When configuring manually, pass the same limits to the orchestrator and codecs:

```php
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Converter\ImageConverter;
use Componenta\Image\Converter\Codec\GdWebPConverter;

$limits = new ImageProcessingLimits(maxInputBytes: 8 * 1024 * 1024);
$converter = new ImageConverter(
    [new GdWebPConverter(limits: $limits)],
    limits: $limits,
);
```

The orchestrator limits byte size; codecs also enforce image geometry limits. These limits are not absolute memory or time bounds. Untrusted uploads require additional resource limits and input validation.

## Streams

Seekable streams are read from the beginning, and their original position is restored on success or failure. Non-seekable streams are consumed once from their current position; preflight checks do not consume them.

## Exceptions

Exceptions are in `Componenta\Image\Converter\Exception`. Catch the relevant category by its interface.

| Interface | Description |
| --- | --- |
| `ConversionExceptionInterface` | Processing errors, unsupported formats or options, exceeded limits and invalid configuration. |
| `ConversionFileExceptionInterface` | Path and file I/O failures. |
| `ConversionStreamExceptionInterface` | Stream reading and positioning failures. |
| `ConversionStreamPositionRestoreExceptionInterface` | Failed to restore stream position. Extends the stream exception interface. |

| Concrete exception | Description |
| --- | --- |
| `ConversionException` | Operation, option or result failure. |
| `ConversionConfigurationException` | Invalid configuration. Extends `InvalidArgumentException`. |
| `ConversionFileUnavailableException` | File is missing or the path is inaccessible. |
| `ConversionInvalidFileException` | Invalid path or file type. |
| `ConversionFileReadException` | Failure opening, reading or closing a file. |
| `ConversionFileCloseException` | Closing the owned file failed; extends `ConversionFileReadException`. |
| `ConversionStreamException` | Stream read failure. |
| `ConversionStreamPositionRestoreException` | Stream position restoration failure. |

Exceeding the file size limit is a processing error, not a file I/O error. A preserved underlying cause is available through `getPrevious()`. On stream restoration or file closing failure, an earlier read failure is available in `readFailure`.

```php
use Componenta\Image\Converter\Exception\ConversionExceptionInterface;
use Componenta\Image\Converter\Exception\ConversionFileExceptionInterface;

try {
    $image = $converter->convertFile('photo.png', 'webp');
} catch (ConversionFileExceptionInterface $error) {
    // Source access failure.
} catch (ConversionExceptionInterface $error) {
    // Image processing failure.
}
```

## Format limitations

- Still images only. GIF, APNG, animated WebP and AVIF sequences are unsupported.
- JPEG EXIF orientation is applied during processing. When converting to JPEG, transparency is composited onto white.
- Metadata, ICC profiles, HDR and original bit depth are not guaranteed to be preserved. Trailing data outside JPEG or WebP containers is discarded on re-encoding.
- 16-bit PNGs with a transparency color key are unsupported; others are converted with reduced precision. Alpha preservation for 32-bit BMP is not guaranteed. Indexed Windows V4/V5 BMP with RGB or RLE4/RLE8 data is supported by adapting its validated header to GD; additional metadata and profiles are not preserved. Top-down RLE and incomplete or invalid uncompressed BMP rasters are rejected. RLE4/RLE8 commands are checked for raster, palette and data bounds and a complete end marker; sparse RLE BMP uses RGB PNG output to retain its background.
- PNG alpha values can differ by one; low AVIF quality may also affect alpha precision.
- AVIF with non-identity primary-image display transforms (rotation, reflection, cropping or non-square pixels) is rejected. AVIF with movie tracks requires the `avif` major brand.

For long-lived workers, use a GD build with the [AVIF encoding memory leak fix](https://github.com/libgd/libgd/pull/832), or isolate AVIF encoding in separate bounded-lifetime processes.

## Container integration

The `Componenta\Image\Converter\ConfigProvider` config provider registers `ImageConverter` and the four built-in codecs. The orchestrator uses available built-in codecs and preserves custom replacements. After loading the configuration, resolve the service from a PSR-11 container:

```php
$converter = $container->get(ImageConverter::class);
```

Register `ImageProcessingLimits::class` to configure default factory limits, and `MimeTypeDetectorInterface::class` to replace the default `FinfoDetector`. Overridden codecs retain their own settings. All five invokable container factories accept Config 4's `ContainerValue`, compatible with the DI 6 factory ABI. Missing bindings use defaults; present bindings are checked against the expected contract, and invalid bindings (including `null` or a codec without a target provider) raise `Componenta\Config\Exception\InvalidContainerValueException`. The standalone `createDefault()` method does not require a container. The default configuration does not bind `ImageConverterInterface` to any particular codec. Resolve `ImageConverter` for orchestration or an explicit codec class for a fixed format.

## License

[MIT](LICENSE).

### Engine-independent codecs and geometry

`Codec\ProcessorConverter::__construct(ImageProcessorInterface $processor, ImageProcessingOptions $processing, string $extension, array $targetAliases = [], ImageProcessingLimits $limits = new ImageProcessingLimits())` adapts any processor to the conversion registry. Invalid or incompatible output extensions are rejected at construction, before processing any source. Register it with `ImageConverter::addConverter()` or pass it to the constructor. Its per-call options accept `encodingOptions: ImageEncodingOptionsInterface` and `geometry: ImageGeometryOptions`; explicit encoding settings must use the same target MIME type. The generic codec rejects convenience quality/level/speed settings because their meaning belongs to the engine. Built-in GD codecs also accept explicit encoding options and geometry, so crop, resize and conversion can run in one decoding/encoding pass.

Explicit engine encoding options must match the requested target format. The orchestrator rejects a mismatch before acquiring a source stream or file, including when a custom codec is registered.
