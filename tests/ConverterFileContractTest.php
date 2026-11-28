<?php

declare(strict_types=1);

use Componenta\Detector\FinfoDetector;
use Componenta\Detector\MimeType;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Converter\Exception\ConversionExceptionInterface;
use Componenta\Image\Converter\Exception\ConversionFileExceptionInterface;
use Componenta\Image\Converter\Exception\ConversionFileUnavailableException;
use Componenta\Image\Converter\Exception\ConversionInvalidFileException;
use Componenta\Image\Converter\Exception\ConversionFileReadException;
use Componenta\Image\Converter\Exception\ConversionStreamExceptionInterface;
use Componenta\Image\Converter\ConvertedImage;
use Componenta\Image\Converter\Tests\Support\ImageFixtureEncoder;
use Componenta\Image\Converter\Codec\GdJpegConverter;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Converter\ImageConversionOptions;
use Componenta\Image\Converter\ImageConversionTargetProviderInterface;
use Componenta\Image\Converter\ImageConverter;
use Componenta\Image\Converter\ImageConverterInterface;
use Psr\Http\Message\StreamInterface;

function converterFileFixture(string $bytes): string
{
    $path = tempnam(sys_get_temp_dir(), 'image-convert-');
    if ($path === false) {
        throw new RuntimeException('Unable to create temporary fixture.');
    }
    if (file_put_contents($path, $bytes) !== strlen($bytes)) {
        unlink($path);
        throw new RuntimeException('Unable to write temporary fixture.');
    }

    return $path;
}

function expectConverterDomainFailure(callable $operation, ?string $message = null): void
{
    try {
        $operation();
    } catch (ConversionExceptionInterface $error) {
        expect($error)->not->toBeInstanceOf(ConversionFileExceptionInterface::class);
        expect($error)->not->toBeInstanceOf(ConversionStreamExceptionInterface::class);
        if ($message !== null) {
            expect($error->getMessage())->toContain($message);
        }

        return;
    }

    throw new LogicException('Expected a conversion domain failure.');
}

test('file conversion uses the same format detection, options and bytes as ordinary conversion', function (): void {
    $image = imagecreatetruecolor(17, 13);
    imagefilledrectangle($image, 0, 0, 7, 12, imagecolorallocate($image, 80, 120, 200));
    $source = ImageFixtureEncoder::capture(static fn(): bool => imagepng($image));
    $path = converterFileFixture($source);
    try {
        $limits = new ImageProcessingLimits(maxInputBytes: strlen($source));
        $service = new ImageConverter([new GdJpegConverter(limits: $limits)], new FinfoDetector(), $limits);
        $options = new ImageConversionOptions(quality: 92);
        $expected = $service->convert($source, 'image/jpeg', $options);
        $actual = $service->convertFile($path, '.jpg', $options);
        expect($actual->content)->toBe($expected->content);
        expect($actual->mimeType)->toBe('image/jpeg');
        expect($actual->extension)->toBe('jpg');
        expect(file_get_contents($path))->toBe($source);
        $decoded = imagecreatefromstring($actual->content);
        expect($decoded)->toBeInstanceOf(GdImage::class);
        expect([imagesx($decoded), imagesy($decoded)])->toBe([17, 13]);
    } finally {
        unlink($path);
    }
});

test('file conversion passes one exact bounded byte snapshot to detection and custom conversion', function (int $size): void {
    $bytes = str_repeat('x', $size - 1) . "\0";
    $path = converterFileFixture($bytes);
    try {
        $detector = $this->createMock(MimeTypeDetectorInterface::class);
        $detector->expects($this->once())->method('detectMimeType')->with($bytes)->willReturn(new MimeType('image/png'));
        $options = new ImageConversionOptions(quality: 83);
        $codec = new class($bytes, $options) implements ImageConverterInterface, ImageConversionTargetProviderInterface {
            public string $targetMimeType { get => 'image/webp'; }
            public array $targetAliases { get => []; }

            public function __construct(private readonly string $expected, private readonly ImageConversionOptions $options) {}

            public function supports(string $mimeType): bool { return $mimeType === 'image/png'; }

            public function convert(string|StreamInterface $source, ?ImageConversionOptions $options = null): ConvertedImage
            {
                if ($source !== $this->expected || $options !== $this->options) {
                    throw new LogicException('File conversion changed the source or options.');
                }

                return new ConvertedImage('result', 'image/webp', 'webp');
            }
        };
        $service = new ImageConverter([$codec], $detector, new ImageProcessingLimits(maxInputBytes: $size));
        expect($service->convertFile($path, 'webp', $options)->content)->toBe('result');
    } finally {
        unlink($path);
    }
})->with([1, 65535, 65536, 65537, 131072]);

test('file input limits are enforced before detection', function (): void {
    $path = converterFileFixture(str_repeat('x', 65537));
    try {
        $detector = $this->createMock(MimeTypeDetectorInterface::class);
        $detector->expects($this->never())->method('detectMimeType');
        $service = new ImageConverter([new GdJpegConverter()], $detector, new ImageProcessingLimits(maxInputBytes: 65536));
        expectConverterDomainFailure(fn() => $service->convertFile($path, 'jpeg'), 'input byte limit');
        expect(filesize($path))->toBe(65537);
    } finally {
        unlink($path);
    }
});

test('file conversion rejects wrappers, malformed paths and non-files before detection', function (string $kind): void {
    $fixture = converterFileFixture('bytes');
    try {
        $path = match ($kind) {
            'empty' => '',
            'null byte' => $fixture . "\0",
            'directory' => dirname($fixture),
            'missing' => $fixture . '.missing',
            'file wrapper' => 'file://' . $fixture,
            'php wrapper' => 'php://memory',
            'data wrapper' => 'data:text/plain,bytes',
            'data wrapper uppercase' => 'DATA://text/plain,bytes',
            'remote' => 'https://example.invalid/image.png',
        };
        $detector = $this->createMock(MimeTypeDetectorInterface::class);
        $detector->expects($this->never())->method('detectMimeType');
        $service = new ImageConverter([new GdJpegConverter()], $detector);
        $handler = static function (): never {
            throw new LogicException('File errors must not escape to the application error handler.');
        };
        set_error_handler($handler);
        try {
            $expected = $kind === 'missing' ? ConversionFileUnavailableException::class : ConversionInvalidFileException::class;
            try {
                $service->convertFile($path, 'jpeg');
                $this->fail('Expected file failure.');
            } catch (ConversionFileExceptionInterface $error) {
                expect($error)->toBeInstanceOf($expected);
                expect($error)->not->toBeInstanceOf(ConversionExceptionInterface::class);
                expect($error)->not->toBeInstanceOf(ConversionStreamExceptionInterface::class);
            }
            $installed = set_error_handler(static fn(): bool => true);
            restore_error_handler();
            expect($installed)->toBe($handler);
        } finally {
            restore_error_handler();
        }
    } finally {
        unlink($fixture);
    }
})->with(['empty', 'null byte', 'directory', 'missing', 'file wrapper', 'php wrapper', 'data wrapper', 'data wrapper uppercase', 'remote']);

test('unknown targets fail before opening a file', function (): void {
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->never())->method('detectMimeType');
    $service = new ImageConverter([new GdJpegConverter()], $detector);
    expectConverterDomainFailure(fn() => $service->convertFile('', 'unregistered'), 'No image converter is registered');
});

test('file conversion rejects a FIFO without blocking', function (): void {
    if (!function_exists('posix_mkfifo')) {
        $this->markTestSkipped('POSIX FIFOs are unavailable.');
    }
    $path = converterFileFixture('');
    unlink($path);
    if (!posix_mkfifo($path, 0600)) {
        $this->markTestSkipped('Unable to create FIFO.');
    }
    try {
        $detector = $this->createMock(MimeTypeDetectorInterface::class);
        $detector->expects($this->never())->method('detectMimeType');
        $service = new ImageConverter([new GdJpegConverter()], $detector);
        expect(fn() => $service->convertFile($path, 'jpeg'))->toThrow(ConversionInvalidFileException::class, 'regular file');
    } finally {
        unlink($path);
    }
});

test('file conversion accepts a symlink to a regular image and leaves the source unchanged', function (): void {
    if (PHP_OS_FAMILY === 'Windows' || !function_exists('symlink')) {
        $this->markTestSkipped('Symlinks are unavailable.');
    }
    $image = imagecreatetruecolor(3, 2);
    $bytes = ImageFixtureEncoder::capture(static fn(): bool => imagepng($image));
    $path = converterFileFixture($bytes);
    $link = $path . '.link';
    try {
        if (!symlink($path, $link)) {
            $this->markTestSkipped('Unable to create symbolic link.');
        }
        $service = new ImageConverter([new GdJpegConverter()], new FinfoDetector());
        expect($service->convertFile($link, 'jpeg')->content)->toBe($service->convert($bytes, 'jpeg')->content);
        expect(file_get_contents($path))->toBe($bytes);
    } finally {
        if (is_link($link)) {
            unlink($link);
        }
        unlink($path);
    }
});

test('file conversion enforces codec geometry and output limits', function (): void {
    $image = imagecreatetruecolor(3, 2);
    $path = converterFileFixture(ImageFixtureEncoder::capture(static fn(): bool => imagepng($image)));
    try {
        foreach ([new ImageProcessingLimits(maxPixels: 5), new ImageProcessingLimits(maxOutputBytes: 1)] as $limits) {
            $service = new ImageConverter([new GdJpegConverter(limits: $limits)], new FinfoDetector(), $limits);
            expectConverterDomainFailure(fn() => $service->convertFile($path, 'jpeg'));
        }
    } finally {
        unlink($path);
    }
});


test('an unreadable regular file has a file-read exception rather than a conversion error', function (): void {
    if (PHP_OS_FAMILY === 'Windows') {
        $this->markTestSkipped('POSIX file permissions required.');
    }
    $path = converterFileFixture('bytes');
    try {
        chmod($path, 0000);
        clearstatcache(true, $path);
        if (is_readable($path)) {
            $this->markTestSkipped('The current user can read files regardless of mode.');
        }
        $detector = $this->createMock(MimeTypeDetectorInterface::class);
        $detector->expects($this->never())->method('detectMimeType');
        $service = new ImageConverter([new GdJpegConverter()], $detector);
        try {
            $service->convertFile($path, 'jpeg');
            $this->fail('Expected a file read failure.');
        } catch (ConversionFileReadException $error) {
            expect($error)->toBeInstanceOf(ConversionFileExceptionInterface::class);
            expect($error)->not->toBeInstanceOf(ConversionExceptionInterface::class);
            expect($error->getPrevious())->toBeInstanceOf(ErrorException::class);
        }
    } finally {
        chmod($path, 0600);
        unlink($path);
    }
});

test('file probes distinguish ordinary read failure from failed cleanup', function (string $mode): void {
    if (!function_exists('proc_open')) {
        $this->markTestSkipped('Subprocess support required.');
    }
    $path = converterFileFixture('bytes');
    try {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/fixtures/file-probe-cleanup.php', $path, $mode],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        expect(is_resource($process))->toBeTrue();
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0) {
            throw new RuntimeException((string) $errors . (string) $output);
        }
        expect($output)->toBe("File probe cleanup verified.\n");
    } finally {
        unlink($path);
    }
})->with(['read-failure', 'close-only', 'dual-failure']);
