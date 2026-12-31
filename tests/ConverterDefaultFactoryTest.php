<?php

declare(strict_types=1);

use Componenta\Mime\MimeType;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Converter\Codec\GdWebPConverter;
use Componenta\Image\Converter\Codec\GdJpegConverter;
use Componenta\Image\Converter\Codec\GdPngConverter;
use Componenta\Image\Converter\Codec\GdAvifConverter;
use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\Factory\ImageConverterFactory;
use Componenta\Image\Converter\Tests\Support\ImageFixtureEncoder;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\ImageProcessorInterface;
use Componenta\Image\Converter\ImageConverter;
use Componenta\Image\Converter\ImageConverterInterface;
use Componenta\Image\Converter\ImageConversionOptions;
use Componenta\Image\Converter\ConvertedImage;
use Componenta\Image\Converter\ImageConversionTargetProviderInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Container\ContainerInterface;
use Componenta\Config\Config;
use Componenta\Config\ContainerValue;
use Componenta\Config\Environment;

test('empty construction uses no registered codecs and positional codecs use the default detector', function (): void {
    $image = imagecreatetruecolor(8, 8);
    $source = ImageFixtureEncoder::capture(static fn(): bool => imagepng($image));
    $empty = new ImageConverter();
    expect($empty->canConvert($source, 'jpeg'))->toBeFalse();
    $service = new ImageConverter([new GdJpegConverter()]);
    expect($service->canConvert($source, 'jpeg'))->toBe((new GdJpegConverter())->supports('image/png'));
    if ((new GdJpegConverter())->supports('image/png')) {
        expect($service->convert($source, 'jpeg')->mimeType)->toBe('image/jpeg');
    }
});

test('default factory registers exactly the available built-in codecs and matches container defaults', function (): void {
    $service = ImageConverter::createDefault();
    $container = $this->createStub(ContainerInterface::class);
    $container->method('has')->willReturn(false);
    $fromContainer = (new ImageConverterFactory())(new ContainerValue($container, new Config([], new Environment([]))));
    $codecs = [
        'image/webp' => new GdWebPConverter(),
        'image/jpeg' => new GdJpegConverter(),
        'image/png' => new GdPngConverter(),
        'image/avif' => new GdAvifConverter(),
    ];
    $available = [];
    foreach ($codecs as $target => $codec) {
        foreach (['image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/bmp'] as $source) {
            $expected = $codec->supports($source);
            expect($service->canConvertFormat($source, $target))->toBe($expected);
            expect($fromContainer->canConvertFormat($source, $target))->toBe($expected);
            if ($expected && !in_array($target, $available, true)) {
                $available[] = $target;
            }
        }
    }
    expect($service->targetMimeTypes)->toBe($available);
    expect($fromContainer->targetMimeTypes)->toBe($available);
});

test('container composition includes a built-in codec with only one supported input', function (
    string $codecClass,
    string $target,
    ?string $input,
    array $expectedProbes,
): void {
    $unsupported = $this->createStub(ImageProcessorInterface::class);
    $unsupported->method('supports')->willReturn(false);
    $probes = [];
    $selected = $this->createStub(ImageProcessorInterface::class);
    $selected->method('supports')->willReturnCallback(static function (string $source, string $actualTarget) use (
        &$probes,
        $input,
        $target,
    ): bool {
        $probes[] = $source;

        return $source === $input && $actualTarget === $target;
    });
    $services = [];
    foreach ([GdWebPConverter::class, GdJpegConverter::class, GdPngConverter::class, GdAvifConverter::class] as $class) {
        $services[$class] = new $class(processor: $class === $codecClass ? $selected : $unsupported);
    }
    $container = $this->createStub(ContainerInterface::class);
    $container->method('has')->willReturnCallback(static fn (string $id): bool => isset($services[$id]));
    $container->method('get')->willReturnCallback(static fn (string $id): object => $services[$id]);
    $service = (new ImageConverterFactory())(new ContainerValue($container, new Config([], new Environment([]))));

    expect($service->targetMimeTypes)->toBe($input === null ? [] : [$target])
        ->and($probes)->toBe($expectedProbes);
})->with([
    'JPEG source' => [GdPngConverter::class, 'image/png', 'image/jpeg', ['image/jpeg']],
    'PNG source' => [GdJpegConverter::class, 'image/jpeg', 'image/png', ['image/png']],
    'WebP source' => [GdJpegConverter::class, 'image/jpeg', 'image/webp', ['image/png', 'image/webp']],
    'AVIF source' => [GdJpegConverter::class, 'image/jpeg', 'image/avif', ['image/png', 'image/webp', 'image/avif']],
    'BMP source' => [GdJpegConverter::class, 'image/jpeg', 'image/bmp', ['image/png', 'image/webp', 'image/avif', 'image/bmp']],
    'no supported sources' => [GdJpegConverter::class, 'image/jpeg', null, ['image/png', 'image/webp', 'image/avif', 'image/bmp']],
]);

test('static factory forwards the supplied detector and shared limits', function (): void {
    $image = imagecreatetruecolor(3, 2);
    $source = ImageFixtureEncoder::capture(static fn(): bool => imagepng($image));
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->exactly(2))->method('detectMimeType')->with($source)->willReturn(new MimeType('image/png'));
    $limits = new ImageProcessingLimits(maxPixels: 5);
    $service = ImageConverter::createDefault(detector: $detector, limits: $limits);
    expect($service->canConvert($source, 'jpeg'))->toBeTrue();
    expect(fn() => $service->convert($source, 'jpeg'))->toThrow(ConversionException::class, 'dimensions exceed');
});

test('positional constructor accepts codecs then detector and limits', function (): void {
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->once())->method('detectMimeType')->with('bytes')->willReturn(new MimeType('image/png'));
    $service = new ImageConverter([new GdJpegConverter()], $detector, new ImageProcessingLimits(maxInputBytes: 5));
    expect($service->canConvert('bytes', 'jpeg'))->toBe((new GdJpegConverter())->supports('image/png'));
    expect($service->canConvert('longer', 'jpeg'))->toBeFalse();
});

test('container factory preserves a custom replacement even when it supports a different source format', function (): void {
    $replacement = new class implements ImageConverterInterface, ImageConversionTargetProviderInterface {
        public string $targetMimeType { get => 'image/jpeg'; }
        public array $targetAliases { get => ['custom-jpeg']; }

        public function supports(string $mimeType): bool
        {
            return $mimeType === 'image/gif';
        }

        public function convert(string|StreamInterface $source, ?ImageConversionOptions $options = null): ConvertedImage
        {
            return new ConvertedImage('custom', 'image/jpeg', 'jpg');
        }
    };
    $container = $this->createMock(ContainerInterface::class);
    $container->method('has')->willReturnCallback(static fn(string $id): bool => $id === GdJpegConverter::class);
    $container->expects($this->once())->method('get')->with(GdJpegConverter::class)->willReturn($replacement);
    $service = (new ImageConverterFactory())(new ContainerValue($container, new Config([], new Environment([]))));

    expect($service->canConvertFormat('image/gif', 'jpeg'))->toBeTrue();
    expect($service->canConvertFormat('image/gif', 'custom-jpeg'))->toBeTrue();
});

test('default composition omits an unavailable native encoder', function (): void {
    if (!function_exists('proc_open')) {
        $this->markTestSkipped('Process execution is unavailable.');
    }
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    $script = 'require ' . var_export($autoload, true) . '; '
        . 'if (function_exists("imageavif")) { exit(3); } '
        . '$service = \\Componenta\Image\Converter\ImageConverter::createDefault(); '
        . 'if ($service->canConvertFormat("image/png", "avif")) { exit(4); } '
        . 'if (in_array("image/avif", $service->targetMimeTypes, true)) { exit(5); } '
        . 'echo "ok";';
    $process = proc_open(
        [PHP_BINARY, '-d', 'disable_functions=imageavif', '-r', $script],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );
    expect(is_resource($process))->toBeTrue();
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);

    expect($stderr)->toBe('')
        ->and($status)->toBe(0)
        ->and($stdout)->toBe('ok');
});
