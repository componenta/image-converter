<?php

declare(strict_types=1);

use Componenta\Image\Converter\Codec\GdJpegConverter;
use Componenta\Image\Converter\Codec\ProcessorConverter;
use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\ImageConversionOptions;
use Componenta\Image\Gd\GdEncodingOptions;
use Componenta\Image\Processing\Exception\ImageProcessingException;
use Componenta\Image\Processing\ImageEncodingOptionsInterface;
use Componenta\Image\Processing\ImageGeometryOptions;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\ImageProcessingOptions;
use Componenta\Image\Processing\ImageProcessorInterface;
use Componenta\Image\Processing\ImageResize;

test('generic conversion forwards engine-owned options and geometry in one processing call', function (): void {
    $encoding = new class implements ImageEncodingOptionsInterface {
        public string $targetMimeType { get => 'image/x-other'; }
    };
    $geometry = new ImageGeometryOptions(resize: ImageResize::fit(100, 100));
    $limits = new ImageProcessingLimits(maxOutputBytes: 12);
    $processor = $this->createMock(ImageProcessorInterface::class);
    $processor->expects($this->once())->method('supports')->with('image/x-custom', 'image/x-other')->willReturn(true);
    $processor->expects($this->once())->method('process')->with(
        'original',
        $this->callback(static fn(ImageProcessingOptions $options): bool =>
            $options->encodingOptions === $encoding && $options->geometry === $geometry),
        $this->identicalTo($limits),
    )->willReturn('converted');
    $codec = new ProcessorConverter($processor, new ImageProcessingOptions('image/x-other', ['image/x-custom']), 'other', ['other'], $limits);
    expect($codec->supports('image/png'))->toBeFalse();
    expect($codec->supports('IMAGE/X-CUSTOM'))->toBeTrue();
    expect($codec->targetMimeType)->toBe('image/x-other');
    expect($codec->targetAliases)->toBe(['other']);
    expect($codec->convert('original', new ImageConversionOptions(encodingOptions: $encoding, geometry: $geometry))->content)->toBe('converted');
});

test('generic conversion rejects mismatched target and ambiguous settings', function (): void {
    $processor = $this->createStub(ImageProcessorInterface::class);
    $codec = new ProcessorConverter($processor, new ImageProcessingOptions('image/png', ['image/jpeg']), 'png');
    $foreign = new GdEncodingOptions('image/webp');
    expect(fn() => $codec->convert('raw', new ImageConversionOptions(encodingOptions: $foreign)))
        ->toThrow(ConversionException::class, 'match the codec target');
    expect(fn() => new ImageConversionOptions(quality: 80, encodingOptions: $foreign))->toThrow(ConversionException::class);
    expect(fn() => $codec->convert('raw', new ImageConversionOptions(compressionLevel: 6)))->toThrow(ConversionException::class);
});

test('processor adapters enforce the configured output byte limit even for custom processors', function (): void {
    $processor = $this->createStub(ImageProcessorInterface::class);
    $processor->method('process')->willReturn('longer');
    $codec = new ProcessorConverter($processor, new ImageProcessingOptions('image/png', ['image/jpeg']), 'png', limits: new ImageProcessingLimits(maxOutputBytes: 5));
    expect(fn() => $codec->convert('raw'))->toThrow(ConversionException::class, 'output byte limit');
});

test('built-in GD codec forwards explicit settings and geometry in one processing call', function (): void {
    $encoding = new GdEncodingOptions('image/jpeg', quality: 80);
    $geometry = new ImageGeometryOptions(resize: ImageResize::fit(100, 100));
    $processor = $this->createMock(ImageProcessorInterface::class);
    $processor->expects($this->once())->method('process')->with(
        'raw',
        $this->callback(static fn(ImageProcessingOptions $options): bool =>
            $options->encodingOptions === $encoding && $options->geometry === $geometry),
        $this->isInstanceOf(ImageProcessingLimits::class),
    )->willReturn('out');
    expect((new GdJpegConverter(processor: $processor))->convert('raw', new ImageConversionOptions(encodingOptions: $encoding, geometry: $geometry))->content)->toBe('out');
});

test('generic converter validates aliases and snapshots references', function (): void {
    $processor = $this->createStub(ImageProcessorInterface::class);
    $configuration = new ImageProcessingOptions('image/x-other', ['image/x-custom']);
    expect(fn() => new ProcessorConverter($processor, $configuration, 'other', ['key' => 'alias']))
        ->toThrow(\Componenta\Image\Converter\Exception\ConversionConfigurationException::class);
    expect(fn() => new ProcessorConverter($processor, $configuration, 'other', [123]))
        ->toThrow(\Componenta\Image\Converter\Exception\ConversionConfigurationException::class);
    $alias = 'original';
    $codec = new ProcessorConverter($processor, $configuration, 'other', [&$alias]);
    $alias = 'mutated';
    expect($codec->targetAliases)->toBe(['original']);
});

test('explicit encoding mismatch is rejected before source acquisition or custom codec execution', function (): void {
    $detector = $this->createMock(\Componenta\Detector\MimeTypeDetectorInterface::class);
    $detector->expects($this->never())->method('detectMimeType');
    $processor = $this->createMock(ImageProcessorInterface::class);
    $processor->expects($this->never())->method('process');
    $codec = new ProcessorConverter($processor, new ImageProcessingOptions('image/jpeg', ['image/png']), 'jpg');
    $service = new \Componenta\Image\Converter\ImageConverter([$codec], $detector);
    $stream = $this->createMock(\Psr\Http\Message\StreamInterface::class);
    $stream->expects($this->never())->method('isSeekable');
    $stream->expects($this->never())->method('read');
    $options = new ImageConversionOptions(encodingOptions: new GdEncodingOptions('image/png'));
    expect(fn() => $service->convert($stream, 'image/jpg', $options))->toThrow(ConversionException::class, 'match the requested target format');
    expect(fn() => $service->convertFile('unreadable-source', 'jpeg', $options))->toThrow(ConversionException::class, 'match the requested target format');
});


test('processor converter rejects invalid result metadata at construction', function (string $extension): void {
    $processor = $this->createMock(ImageProcessorInterface::class);
    $processor->expects($this->never())->method('process');
    $processing = new ImageProcessingOptions('image/png', ['image/jpeg']);
    expect(fn() => new ProcessorConverter($processor, $processing, $extension))
        ->toThrow(\Componenta\Image\Converter\Exception\ConversionConfigurationException::class);
})->with(['', '.png', 'jpeg', 'png.php', 'bad/path']);

test('processor converter normalizes valid extension configuration', function (): void {
    $processor = $this->createStub(ImageProcessorInterface::class);
    $processor->method('process')->willReturn('result');
    $codec = new ProcessorConverter($processor, new ImageProcessingOptions('image/png', ['image/jpeg']), 'PNG');
    expect($codec->convert('source')->extension)->toBe('png');
});


test('generic converter rejects invalid and reserved aliases at construction', function (string $alias): void {
    $processor = $this->createStub(ImageProcessorInterface::class);
    $configuration = new ImageProcessingOptions('image/x-other', ['image/x-custom']);
    expect(fn() => new ProcessorConverter($processor, $configuration, 'other', [$alias]))
        ->toThrow(\Componenta\Image\Converter\Exception\ConversionConfigurationException::class);
})->with(['', '.jpg', 'image/x-other', '../other', "..other", "bad\0alias", "other\n", 'webp']);

test('generic converter preserves valid alias declarations and registers them consistently', function (): void {
    $processor = $this->createStub(ImageProcessorInterface::class);
    $processor->method('supports')->willReturn(true);
    $codec = new ProcessorConverter($processor, new ImageProcessingOptions('image/x-other', ['image/x-custom']), 'other', ['.CUSTOM', 'custom']);
    $service = new \Componenta\Image\Converter\ImageConverter([$codec]);
    expect($codec->targetAliases)->toBe(['.CUSTOM', 'custom']);
    expect($service->canConvertFormat('image/x-custom', 'custom'))->toBeTrue();
    expect($service->canConvertFormat('image/x-custom', '.CUSTOM'))->toBeTrue();
});

test('the processor facade chains the original expected engine failure', function (): void {
    $original = new ImageProcessingException('Engine refused the image.', previous: new RuntimeException('Native cause.'));
    $processor = $this->createStub(ImageProcessorInterface::class);
    $processor->method('process')->willThrowException($original);
    $codec = new ProcessorConverter($processor, new ImageProcessingOptions('image/png', ['image/png']), 'png');

    expect(fn() => $codec->convert('raw'))->toThrow(function (ConversionException $failure) use ($original): void {
        expect($failure->getMessage())->toBe('Engine refused the image.')
            ->and($failure->getPrevious())->toBe($original);
    });
});

test('unexpected engine errors propagate through the processor facade unchanged', function (): void {
    $original = new LogicException('A broken integration.');
    $processor = $this->createStub(ImageProcessorInterface::class);
    $processor->method('process')->willThrowException($original);
    $codec = new ProcessorConverter($processor, new ImageProcessingOptions('image/png', ['image/png']), 'png');

    expect(fn() => $codec->convert('raw'))->toThrow(function (LogicException $failure) use ($original): void {
        expect($failure)->toBe($original);
    });
});

test('the processor facade reports invalid output with its own exception and no previous failure', function (
    string $encoded,
    string $message,
): void {
    $processor = $this->createStub(ImageProcessorInterface::class);
    $processor->method('process')->willReturn($encoded);
    $codec = new ProcessorConverter(
        $processor,
        new ImageProcessingOptions('image/png', ['image/png']),
        'png',
        limits: new ImageProcessingLimits(maxOutputBytes: 3),
    );

    expect(fn() => $codec->convert('raw'))->toThrow(function (ConversionException $failure) use ($message): void {
        expect($failure->getMessage())->toBe($message)
            ->and($failure->getPrevious())->toBeNull();
    });
})->with([
    'empty' => ['', 'Image processor returned empty content.'],
    'too large' => ['over', 'Encoded image exceeds the output byte limit.'],
]);

test('the processor facade rejects excess input before invoking the engine', function (): void {
    $processor = $this->createMock(ImageProcessorInterface::class);
    $processor->expects($this->never())->method('process');
    $codec = new ProcessorConverter(
        $processor,
        new ImageProcessingOptions('image/png', ['image/png']),
        'png',
        limits: new ImageProcessingLimits(maxInputBytes: 3),
    );

    expect(fn() => $codec->convert('over'))->toThrow(function (ConversionException $failure): void {
        expect($failure->getMessage())->toBe('Image source exceeds the input byte limit.')
            ->and($failure->getPrevious())->toBeNull();
    });
});

test('generic conversion rejects each convenience option independently', function (array $settings): void {
    $processor = $this->createMock(ImageProcessorInterface::class);
    $processor->expects($this->never())->method('process');
    $codec = new ProcessorConverter($processor, new ImageProcessingOptions('image/png', ['image/jpeg']), 'png');

    expect(fn () => $codec->convert('source', new ImageConversionOptions(...$settings)))
        ->toThrow(ConversionException::class, 'Use engine-specific encodingOptions with a processor codec.');
})->with([
    'quality' => [['quality' => 70]],
    'compression' => [['compressionLevel' => 3]],
    'speed' => [['avifSpeed' => 6]],
]);

test('generic conversion without options stays quiet and preserves configured settings', function (): void {
    $encoding = new GdEncodingOptions('image/png', compressionLevel: 2);
    $processing = new ImageProcessingOptions($encoding, ['image/jpeg']);
    $processor = $this->createMock(ImageProcessorInterface::class);
    $processor->expects($this->once())->method('process')->with('source', $processing)->willReturn('result');
    $codec = new ProcessorConverter($processor, $processing, 'png');

    set_error_handler(static function (int $level, string $message, string $file, int $line): never {
        throw new ErrorException($message, 0, $level, $file, $line);
    });
    try {
        $converted = $codec->convert('source');
    } finally {
        restore_error_handler();
    }

    expect($converted->content)->toBe('result');
});

test('a geometry-only override keeps the generic codec encoding options', function (): void {
    $encoding = new GdEncodingOptions('image/png', compressionLevel: 2);
    $geometry = new ImageGeometryOptions(resize: ImageResize::fit(8, 8));
    $processor = $this->createMock(ImageProcessorInterface::class);
    $processor->expects($this->once())->method('process')->with('source', $this->callback(
        static fn (ImageProcessingOptions $options): bool =>
            $options->encodingOptions === $encoding && $options->geometry === $geometry,
    ))->willReturn('result');
    $codec = new ProcessorConverter($processor, new ImageProcessingOptions($encoding, ['image/jpeg']), 'png');

    expect($codec->convert('source', new ImageConversionOptions(geometry: $geometry))->content)->toBe('result');
});

test('a generic codec accepts a built-in alias for its own canonical format', function (): void {
    $processor = $this->createStub(ImageProcessorInterface::class);
    $processor->method('supports')->willReturn(true);
    $processing = new ImageProcessingOptions('image/jpeg', ['image/png']);
    $codec = new ProcessorConverter($processor, $processing, 'jpg', ['.jpg']);
    $service = new \Componenta\Image\Converter\ImageConverter([$codec]);

    expect($service->canConvertFormat('image/png', 'jpg'))->toBeTrue();
});
