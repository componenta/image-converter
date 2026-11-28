<?php

declare(strict_types=1);

use Componenta\Detector\Exception\DetectorExceptionInterface;
use Componenta\Detector\FinfoDetector;
use Componenta\Detector\MimeType;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Converter\Codec\GdJpegConverter;
use Componenta\Image\Converter\ConvertedImage;
use Componenta\Image\Converter\Exception\ConversionExceptionInterface;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Converter\ImageConversionOptions;
use Componenta\Image\Converter\ImageConverter;
use Componenta\Image\Converter\ImageConverterInterface;
use Componenta\Image\Converter\ImageConversionTargetProviderInterface;
use GuzzleHttp\Psr7\NoSeekStream;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\StreamInterface;

final class ConverterCapabilityCodec implements ImageConverterInterface, ImageConversionTargetProviderInterface
{
    /** @var list<string> */
    public array $checked = [];

    public string $targetMimeType { get => 'image/jpeg'; }
    public array $targetAliases { get => ['custom-jpeg']; }

    public function __construct(private readonly bool $available = true) {}

    public function supports(string $mimeType): bool
    {
        $this->checked[] = $mimeType;

        // A deliberately permissive codec ensures non-image types are rejected
        // by the orchestrator, not merely by GD's built-in MIME allowlist.
        return $this->available && in_array($mimeType, ['image/png', 'image/x-png', 'text/plain'], true);
    }

    public function convert(string|StreamInterface $source, ?ImageConversionOptions $options = null): ConvertedImage
    {
        throw new LogicException('A capability check must not invoke image processing.');
    }
}

function converterCapabilityFixture(string $bytes): string
{
    $path = tempnam(sys_get_temp_dir(), 'image-capability-');
    if ($path === false || file_put_contents($path, $bytes) !== strlen($bytes)) {
        if ($path !== false) {
            unlink($path);
        }
        throw new RuntimeException('Unable to create capability fixture.');
    }

    return $path;
}

test('format checks use normalized MIME types without detection or processing', function (): void {
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->never())->method('detectMimeType');
    $codec = new ConverterCapabilityCodec();
    $service = new ImageConverter([$codec], $detector);

    expect($service->canConvertFormat('image/png', 'jpeg'))->toBeTrue();
    expect($service->canConvertFormat(" \t" . strtoupper('image/png') . "\t ", 'jpeg'))->toBeTrue();
    expect($service->canConvertFormat('image/x-png', 'jpeg'))->toBeTrue();
    expect($service->canConvertFormat('image/gif', 'jpeg'))->toBeFalse();
    expect($codec->checked)->toBe(['image/png', 'image/png', 'image/x-png', 'image/gif']);
});

test('format checks reject non-image, malformed and parameterized source MIME types', function (string $mime): void {
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->never())->method('detectMimeType');
    $codec = new ConverterCapabilityCodec();
    $service = new ImageConverter([$codec], $detector);

    expect($service->canConvertFormat($mime, 'jpeg'))->toBeFalse();
    expect($codec->checked)->toBe([]);
})->with([
    '', 'text/plain', 'application/octet-stream', 'jpg', '.png', 'image/*',
    'image/png; charset=utf-8', 'image/png;', 'image/png/extra',
    "image/png\0", "\nimage/png", "image/png\r\n",
]);

test('capability checks reflect codec registration and availability', function (): void {
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->never())->method('detectMimeType');
    $service = new ImageConverter(detector: $detector);
    expect($service->canConvertFormat('image/png', 'jpeg'))->toBeFalse();
    $service->addConverter(new ConverterCapabilityCodec());
    expect($service->canConvertFormat('image/png', 'jpeg'))->toBeTrue();

    $unavailable = new ImageConverter([new ConverterCapabilityCodec(false)], $detector);
    expect($unavailable->canConvertFormat('image/png', 'jpeg'))->toBeFalse();
});

test('file, byte and seekable stream checks agree and use the exact bounded bytes', function (): void {
    $bytes = "source\0bytes";
    $path = converterCapabilityFixture($bytes);
    try {
        $detector = $this->createMock(MimeTypeDetectorInterface::class);
        $detector->expects($this->exactly(3))->method('detectMimeType')->with($bytes)->willReturn(new MimeType('image/png'));
        $codec = new ConverterCapabilityCodec();
        $service = new ImageConverter([$codec], $detector, new ImageProcessingLimits(maxInputBytes: strlen($bytes)));
        $stream = Utils::streamFor($bytes);
        $stream->seek(3);
        $oneShot = new NoSeekStream(Utils::streamFor($bytes));

        expect($service->canConvertFile($path, 'jpeg'))->toBeTrue();
        expect($service->canConvert($bytes, 'jpeg'))->toBeTrue();
        expect($service->canConvert($stream, 'jpeg'))->toBeTrue();
        expect($stream->tell())->toBe(3);
        expect($service->canConvert($oneShot, 'jpeg'))->toBeFalse();
        expect($oneShot->tell())->toBe(0);
        expect($codec->checked)->toBe(['image/png', 'image/png', 'image/png']);
        expect(file_get_contents($path))->toBe($bytes);
    } finally {
        unlink($path);
    }
});

test('file checks return false for invalid paths and input byte limits without detection', function (string $kind): void {
    $fixture = converterCapabilityFixture('oversize');
    try {
        $path = match ($kind) {
            'missing' => $fixture . '.missing',
            'directory' => dirname($fixture),
            'empty' => '',
            'null byte' => $fixture . "\0",
            'wrapper' => 'php://memory',
            'file wrapper' => 'file://' . $fixture,
            'remote' => 'https://example.invalid/image.jpg',
            'oversize' => $fixture,
        };
        $detector = $this->createMock(MimeTypeDetectorInterface::class);
        $detector->expects($this->never())->method('detectMimeType');
        $service = new ImageConverter([new ConverterCapabilityCodec()], $detector, new ImageProcessingLimits(maxInputBytes: 7));

        expect($service->canConvertFile($path, 'jpeg'))->toBeFalse();
    } finally {
        unlink($fixture);
    }
})->with(['missing', 'directory', 'empty', 'null byte', 'wrapper', 'file wrapper', 'remote', 'oversize']);

test('file and byte probes agree on detection failure and unsupported detected formats', function (?string $detected): void {
    $bytes = 'fixture';
    $path = converterCapabilityFixture($bytes);
    try {
        $detector = $this->createMock(MimeTypeDetectorInterface::class);
        $detector->expects($this->exactly(2))->method('detectMimeType')->with($bytes)->willReturnCallback(
            static fn(): ?MimeType => match ($detected) {
                null => null,
                'failure' => throw new class('Detection failed.') extends RuntimeException implements DetectorExceptionInterface {},
                default => new MimeType($detected),
            },
        );
        $codec = new ConverterCapabilityCodec();
        $service = new ImageConverter([$codec], $detector);
        expect($service->canConvert($bytes, 'jpeg'))->toBeFalse();
        expect($service->canConvertFile($path, 'jpeg'))->toBeFalse();
        expect($codec->checked)->toBe($detected === 'image/gif' ? ['image/gif', 'image/gif'] : []);
    } finally {
        unlink($path);
    }
})->with([[null], ['failure'], ['image/gif'], ['text/plain']]);

test('actual operations reject non-image MIME types before invoking even permissive codecs', function (): void {
    $detector = $this->createStub(MimeTypeDetectorInterface::class);
    $detector->method('detectMimeType')->willReturn(new MimeType('text/plain'));
    $codec = new ConverterCapabilityCodec();
    $service = new ImageConverter([$codec], $detector);

    try {
        $service->convert('source', 'jpeg');
        $this->fail('Expected a domain failure.');
    } catch (ConversionExceptionInterface) {
        expect($codec->checked)->toBe([]);
    }
});

test('file probes use real MIME detection and built-in codec availability regardless of extension', function (): void {
    $image = imagecreatetruecolor(8, 8);
    ob_start();
    try {
        imagepng($image);
        $source = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    if (!is_string($source) || $source === '') {
        throw new RuntimeException('Unable to encode image fixture.');
    }
    $path = converterCapabilityFixture($source);
    try {
        $codec = new GdJpegConverter();
        $service = new ImageConverter([$codec], new FinfoDetector());
        $expected = $codec->supports('image/png');
        expect($service->canConvertFormat('image/png', 'jpeg'))->toBe($expected);
        expect($service->canConvertFile($path, 'jpeg'))->toBe($expected);
        expect($service->canConvert($source, 'jpeg'))->toBe($expected);
    } finally {
        unlink($path);
    }
});


test('converter format checks preserve all target aliases and reject unknown targets early', function (): void {
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->never())->method('detectMimeType');
    $codec = new ConverterCapabilityCodec();
    $service = new ImageConverter([$codec], $detector);

    foreach (['jpeg', 'jpg', '.jpg', 'image/jpeg', 'image/pjpeg', 'custom-jpeg', ' IMAGE/JPEG '] as $target) {
        expect($service->canConvertFormat('image/png', $target))->toBeTrue();
    }
    $codec->checked = [];
    foreach (['png', '..jpg', ".image/jpeg", "jpeg\0", "image/jpeg\n"] as $target) {
        expect($service->canConvertFormat('image/png', $target))->toBeFalse();
        expect($service->canConvertFile('unreadable-source', $target))->toBeFalse();
    }
    expect($codec->checked)->toBe([]);
});

test('a custom detector domain failure is translated without losing its cause', function (): void {
    $cause = new class('Detection failed.') extends RuntimeException implements DetectorExceptionInterface {};
    $detector = $this->createStub(MimeTypeDetectorInterface::class);
    $detector->method('detectMimeType')->willThrowException($cause);
    $service = new ImageConverter([new ConverterCapabilityCodec()], $detector);
    try {
        $service->convert('source', 'jpeg');
        $this->fail('Expected a conversion failure.');
    } catch (ConversionExceptionInterface $error) {
        expect($error->getPrevious())->toBe($cause);
    }
});

test('unexpected detector defects are not treated as negative capabilities', function (): void {
    $cause = new LogicException('Unexpected detector defect.');
    $detector = $this->createStub(MimeTypeDetectorInterface::class);
    $detector->method('detectMimeType')->willThrowException($cause);
    $service = new ImageConverter([new ConverterCapabilityCodec()], $detector);
    try {
        $service->canConvert('source', 'jpeg');
        $this->fail('Expected the original detector defect.');
    } catch (LogicException $error) {
        expect($error)->toBe($cause);
    }
});
