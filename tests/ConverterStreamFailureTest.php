<?php

declare(strict_types=1);

use Componenta\Detector\MimeType;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Converter\Exception\ConversionExceptionInterface;
use Componenta\Image\Converter\Exception\ConversionStreamExceptionInterface;
use Componenta\Image\Converter\Exception\ConversionStreamPositionRestoreExceptionInterface;
use Componenta\Image\Converter\ImageConverter;
use Componenta\Image\Converter\Codec\GdJpegConverter;
use Psr\Http\Message\StreamInterface;

test('a restoration failure is never hidden by the capability probe', function (bool $probe, bool $readFails): void {
    $restoreError = new RuntimeException('seek failed');
    $readError = new RuntimeException('read failed');
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    $stream->method('isSeekable')->willReturn(true);
    $stream->method('tell')->willReturn(7);
    $stream->expects($this->once())->method('rewind');
    $stream->expects($this->once())->method('seek')->with(7)->willThrowException($restoreError);
    $stream->method('eof')->willReturnOnConsecutiveCalls(false, true);
    if ($readFails) {
        $stream->method('read')->willThrowException($readError);
    } else {
        $stream->method('read')->willReturn('bytes');
    }
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->never())->method('detectMimeType');
    $codec = new GdJpegConverter();
    $service = new ImageConverter(detector: $detector);
    $service->addConverter($codec);
    try {
        if ($probe) {
            $service->canConvert($stream, 'jpeg');
        } else {
            $service->convert($stream, 'jpeg');
        }
        $this->fail('Expected stream restoration failure.');
    } catch (ConversionStreamPositionRestoreExceptionInterface $error) {
        expect($error)->toBeInstanceOf(ConversionStreamExceptionInterface::class);
        expect($error)->not->toBeInstanceOf(ConversionExceptionInterface::class);
        expect($error->getPrevious())->toBe($restoreError);
        if ($readFails) {
            expect($error->readFailure)->toBeInstanceOf(ConversionStreamExceptionInterface::class);
            expect($error->readFailure->getPrevious())->toBe($readError);
        } else {
            expect($error->readFailure)->toBeNull();
        }
    }
})->with([true, false])->with([true, false]);

test('a non-progressing stream is rejected without invoking detection', function (): void {
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    $stream->method('isSeekable')->willReturn(false);
    $stream->method('eof')->willReturn(false);
    $stream->expects($this->once())->method('read')->willReturn('');
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->never())->method('detectMimeType');
    $codec = new GdJpegConverter();
    $service = new ImageConverter(detector: $detector);
    $service->addConverter($codec);
    try {
        $service->convert($stream, 'jpeg');
        $this->fail('Expected a stream failure.');
    } catch (ConversionStreamExceptionInterface $error) {
        expect($error->getMessage())->toContain('no progress');
        expect($error)->not->toBeInstanceOf(ConversionExceptionInterface::class);
    }
});

test('ordinary read failure restores the seekable source', function (): void {
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    $stream->method('isSeekable')->willReturn(true);
    $stream->method('tell')->willReturn(5);
    $stream->method('eof')->willReturn(false);
    $stream->method('read')->willThrowException(new RuntimeException('read failed'));
    $stream->expects($this->once())->method('seek')->with(5);
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->never())->method('detectMimeType');
    $codec = new GdJpegConverter();
    $service = new ImageConverter(detector: $detector);
    $service->addConverter($codec);
    expect($service->canConvert($stream, 'jpeg'))->toBeFalse();
});


test('stream capability probing converts a seekability failure into a negative result', function (): void {
    $stream = $this->createStub(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    $stream->method('isSeekable')->willThrowException(new RuntimeException('seekability unavailable'));
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->never())->method('detectMimeType');
    $service = new ImageConverter([new GdJpegConverter()], $detector);
    expect($service->canConvert($stream, 'jpeg'))->toBeFalse();
});

test('the image source adapter honors the entire shared stream exception contract', function (): void {
    $cause = new class('external stream failure') extends \Exception implements \Componenta\Stdlib\Exception\StreamExceptionInterface {};
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    $stream->method('isSeekable')->willReturn(true);
    $stream->method('tell')->willReturn(2);
    $stream->method('eof')->willReturn(false);
    $stream->method('read')->willThrowException($cause);
    $stream->expects($this->once())->method('seek')->with(2);
    try {
        \Componenta\Image\Converter\Internal\SourceReader::read($stream, 4);
        $this->fail('Expected image stream failure.');
    } catch (ConversionStreamExceptionInterface $error) {
        expect($error->getPrevious())->toBe($cause);
    }
});

test('an input byte limit failure remains a conversion failure when restoration also fails', function (): void {
    $cause = new RuntimeException('restore failed');
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    $stream->method('isSeekable')->willReturn(true);
    $stream->method('tell')->willReturn(2);
    $stream->method('eof')->willReturn(false);
    $stream->method('read')->willReturnCallback(static fn(int $length): string => str_repeat('a', $length));
    $stream->expects($this->once())->method('seek')->with(2)->willThrowException($cause);
    try {
        \Componenta\Image\Converter\Internal\SourceReader::read($stream, 3);
        $this->fail('Expected combined stream failure.');
    } catch (ConversionStreamPositionRestoreExceptionInterface $error) {
        expect($error->getPrevious())->toBe($cause);
        expect($error->readFailure)->toBeInstanceOf(ConversionExceptionInterface::class);
        expect($error->readFailure->getPrevious())->toBeInstanceOf(\Componenta\Stdlib\Exception\StreamSizeLimitException::class);
    }
});

test('a capability probe uses a single seekability decision and restores the caller position', function (): void {
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('isReadable')->willReturn(true);
    $stream->expects($this->once())->method('isSeekable')->willReturn(true);
    $stream->method('tell')->willReturn(2);
    $stream->expects($this->once())->method('rewind');
    $stream->expects($this->once())->method('seek')->with(2);
    $stream->method('eof')->willReturnOnConsecutiveCalls(false, true);
    $stream->expects($this->once())->method('read')->willReturn('bytes');
    $detector = $this->createMock(MimeTypeDetectorInterface::class);
    $detector->expects($this->once())->method('detectMimeType')->with('bytes')->willReturn(new MimeType('image/png'));
    $service = new ImageConverter([new \Componenta\Image\Converter\Codec\GdJpegConverter()], $detector);
    expect($service->canConvert($stream, 'jpeg'))->toBeTrue();
});
