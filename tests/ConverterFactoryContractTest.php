<?php

declare(strict_types=1);

use Componenta\Config\Config;
use Componenta\Config\ContainerValue;
use Componenta\Config\Environment;
use Componenta\Config\Exception\InvalidContainerValueException;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Converter\Codec\{GdAvifConverter, GdJpegConverter, GdPngConverter, GdWebPConverter};
use Componenta\Image\Converter\Factory\{GdAvifConverterFactory, GdJpegConverterFactory, GdPngConverterFactory, GdWebPConverterFactory, ImageConverterFactory};
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Converter\ImageConverterInterface;
use Componenta\Image\Converter\ImageConversionOptions;
use Componenta\Image\Converter\ConvertedImage;
use Componenta\Image\Converter\ConfigProvider;
use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\Tests\Support\ImageFixtureEncoder;
use Componenta\Config\ConfigKey;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\StreamInterface;

dataset('converter codec factories', [
    [GdAvifConverterFactory::class, GdAvifConverter::class, 'image/png'],
    [GdJpegConverterFactory::class, GdJpegConverter::class, 'image/png'],
    [GdPngConverterFactory::class, GdPngConverter::class, 'image/jpeg'],
    [GdWebPConverterFactory::class, GdWebPConverter::class, 'image/png'],
]);

test('each codec factory registers correctly and validates configured limits', function (string $factory, string $codec, string $mime): void {
    $registrations = (new ConfigProvider())()[ConfigKey::DEPENDENCIES][ConfigKey::FACTORIES];
    expect($registrations[$codec])->toBe($factory);
    $unbound = $this->createMock(ContainerInterface::class);
    $unbound->method('has')->willReturn(false);
    $unbound->expects($this->never())->method('get');
    $defaultContext = new ContainerValue($unbound, new Config([], new Environment([])));
    expect((new $factory())($defaultContext))->toBeInstanceOf($codec);

    $container = $this->createMock(ContainerInterface::class);
    $container->method('has')->willReturnMap([[ImageProcessingLimits::class, true]]);
    $container->expects($this->once())->method('get')->with(ImageProcessingLimits::class)->willReturn(new ImageProcessingLimits(maxOutputBytes: 1));
    $context = new ContainerValue($container, new Config([], new Environment([])));
    $instance = (new $factory())($context);
    expect($instance)->toBeInstanceOf($codec);
    if ($instance->supports($mime)) {
        $image = imagecreatetruecolor(3, 2);
        $source = ImageFixtureEncoder::capture(static fn(): bool => $mime === 'image/jpeg' ? imagejpeg($image) : imagepng($image));
        expect(fn() => $instance->convert($source))->toThrow(ConversionException::class, 'output byte limit');
    }
    $invalid = $this->createMock(ContainerInterface::class);
    $invalid->method('has')->willReturn(true);
    $invalid->expects($this->once())->method('get')->with(ImageProcessingLimits::class)->willReturn(null);
    expect(fn() => (new $factory())(new ContainerValue($invalid, new Config([], new Environment([])))))
        ->toThrow(InvalidContainerValueException::class);
})->with('converter codec factories');

test('main factory rejects present invalid dependencies instead of using defaults', function (string $id, mixed $value): void {
    $container = $this->createMock(ContainerInterface::class);
    $container->method('has')->willReturnCallback(static fn(string $key): bool => $key === $id);
    $container->expects($this->once())->method('get')->with($id)->willReturn($value);
    expect(fn() => (new ImageConverterFactory())(new ContainerValue($container, new Config([], new Environment([])))))
        ->toThrow(InvalidContainerValueException::class);
})->with([
    [MimeTypeDetectorInterface::class, null],
    [MimeTypeDetectorInterface::class, false],
    [MimeTypeDetectorInterface::class, new stdClass()],
    [ImageProcessingLimits::class, null],
    [ImageProcessingLimits::class, new stdClass()],
    [GdJpegConverter::class, null],
    [GdPngConverter::class, new stdClass()],
    [GdWebPConverter::class, false],
    [GdAvifConverter::class, 'invalid'],
]);

test('a replacement converter must declare a target format', function (): void {
    $replacement = new class implements ImageConverterInterface {
        public function supports(string $mimeType): bool { return true; }
        public function convert(string|StreamInterface $source, ?ImageConversionOptions $options = null): ConvertedImage
        {
            return new ConvertedImage('custom', 'image/jpeg', 'jpg');
        }
    };
    $container = $this->createMock(ContainerInterface::class);
    $container->method('has')->willReturnCallback(static fn(string $id): bool => $id === GdJpegConverter::class);
    $container->expects($this->once())->method('get')->with(GdJpegConverter::class)->willReturn($replacement);
    expect(fn() => (new ImageConverterFactory())(new ContainerValue($container, new Config([], new Environment([])))))
        ->toThrow(InvalidContainerValueException::class, 'ImageConversionTargetProviderInterface');
});

test('factory does not swallow a configured service lookup failure', function (): void {
    $error = new class('unavailable') extends RuntimeException implements \Psr\Container\NotFoundExceptionInterface {};
    $container = $this->createMock(ContainerInterface::class);
    $container->method('has')->willReturn(true);
    $container->expects($this->once())->method('get')->with(MimeTypeDetectorInterface::class)->willThrowException($error);
    try {
        (new ImageConverterFactory())(new ContainerValue($container, new Config([], new Environment([]))));
        $this->fail('Expected the original container error.');
    } catch (\Psr\Container\NotFoundExceptionInterface $caught) {
        expect($caught)->toBe($error);
    }
});
