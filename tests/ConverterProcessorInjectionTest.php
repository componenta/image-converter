<?php

declare(strict_types=1);

use Componenta\Image\Converter\Codec\GdJpegConverter;
use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\ImageConversionOptions;
use Componenta\Image\Gd\GdEncodingOptions;
use Componenta\Image\Processing\Exception\ImageProcessingExceptionInterface;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\ImageProcessingOptions;
use Componenta\Image\Processing\ImageProcessorInterface;

test('GD converter uses the supplied processor contract and the same limits', function (): void {
    $limits = new ImageProcessingLimits(maxInputBytes: 12);
    $processor = $this->createMock(ImageProcessorInterface::class);
    $processor->expects($this->once())->method('supports')->with('image/png', 'image/jpeg')->willReturn(true);
    $processor->expects($this->once())->method('process')->with(
        'original',
        $this->callback(static fn(ImageProcessingOptions $options): bool =>
            $options->encodingOptions instanceof GdEncodingOptions
            && $options->encodingOptions->quality === 73
            && in_array('image/png', $options->allowedSourceMimeTypes, true)),
        $this->identicalTo($limits),
    )->willReturn('result');
    $codec = new GdJpegConverter(limits: $limits, processor: $processor);
    expect($codec->supports('image/png'))->toBeTrue();
    expect($codec->convert('original', new ImageConversionOptions(quality: 73))->content)->toBe('result');
});

test('GD converter translates custom processing failures through the exception interface', function (): void {
    $failure = new class('codec failure') extends RuntimeException implements ImageProcessingExceptionInterface {};
    $processor = $this->createMock(ImageProcessorInterface::class);
    $processor->expects($this->once())->method('process')->willThrowException($failure);
    try {
        (new GdJpegConverter(processor: $processor))->convert('original');
        $this->fail('Expected conversion failure.');
    } catch (ConversionException $error) {
        expect($error->getPrevious())->toBe($failure);
    }
});
