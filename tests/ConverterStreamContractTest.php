<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Tests;

use Componenta\Mime\MimeType;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\Exception\ConversionStreamException;
use Componenta\Image\Converter\Exception\ConversionStreamPositionRestoreException;
use Componenta\Image\Converter\ConvertedImage;
use Componenta\Image\Converter\ImageConverter;
use Componenta\Image\Converter\ImageConverterInterface;
use Componenta\Image\Converter\ImageConversionTargetProviderInterface;
use Componenta\Image\Converter\ImageConversionOptions;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Stdlib\Exception\StreamSizeLimitException;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;

final class ConverterStreamContractTest extends TestCase
{
    public function testOneShotStreamIsReadOnlyOnceAndProbeDoesNotConsumeIt(): void
    {
        $stream = $this->stream('image-bytes', false, 0);
        $service = $this->service('image-bytes', detections: 1);
        self::assertFalse($service->canConvert($stream, 'webp'));
        self::assertSame('result', $service->convert($stream, 'webp')->content);
        self::assertTrue($stream->eof());
    }

    public function testSeekableStreamIsReadFromStartAndPositionIsPreserved(): void
    {
        $stream = $this->stream('image-bytes', true, 3);
        $service = $this->service('image-bytes', detections: 2);
        self::assertTrue($service->canConvert($stream, 'webp'));
        self::assertSame(3, $stream->tell());
        self::assertSame('result', $service->convert($stream, 'webp')->content);
        self::assertSame(3, $stream->tell());
    }

    public function testExactInputLimitPreservesTheBorrowedStream(): void
    {
        $bytes = "a\0bcd";
        $stream = Utils::streamFor($bytes);
        $stream->seek(2);
        $service = $this->service($bytes, 1, new ImageProcessingLimits(maxInputBytes: strlen($bytes)));

        self::assertSame('result', $service->convert($stream, 'webp')->content);
        self::assertSame(2, $stream->tell());
        self::assertSame('bcd', $stream->read(3));
    }

    public function testByteLimitIsEnforcedAndPositionRestoredOnFailure(): void
    {
        $stream = $this->stream('too-large', true, 2);
        $service = $this->service('unused', 0, new ImageProcessingLimits(maxInputBytes: 3));
        self::assertFalse($service->canConvert($stream, 'webp'));
        try {
            $service->convert($stream, 'webp');
            self::fail('Expected input limit failure.');
        } catch (ConversionException $error) {
            self::assertSame('Image source exceeds the input byte limit.', $error->getMessage());
            self::assertInstanceOf(StreamSizeLimitException::class, $error->getPrevious());
            self::assertSame(2, $stream->tell());
        }
    }

    public function testInputLimitAndPositionFailureRetainBothCauses(): void
    {
        $service = $this->service('unused', 0, new ImageProcessingLimits(maxInputBytes: 3));
        $body = Utils::streamFor('too-large');
        $body->seek(2);
        $restore = new \RuntimeException('Seek failed');
        $stream = FnStream::decorate($body, [
            'seek' => static function (int $offset) use ($restore): never {
                self::assertSame(2, $offset);
                throw $restore;
            },
        ]);

        try {
            $service->convert($stream, 'webp');
            self::fail('Expected both reading and restoration to fail.');
        } catch (ConversionStreamPositionRestoreException $failure) {
            self::assertSame($restore, $failure->getPrevious());
            self::assertInstanceOf(ConversionException::class, $failure->readFailure);
            self::assertSame('Image source exceeds the input byte limit.', $failure->readFailure->getMessage());
            self::assertInstanceOf(StreamSizeLimitException::class, $failure->readFailure->getPrevious());
        }
    }

    public function testTheOriginalFacadeFailureIsNotWrappedAgain(): void
    {
        $service = $this->service('unused', 0);
        foreach ([new ConversionException('source'), new ConversionStreamException('read')] as $cause) {
            $stream = FnStream::decorate(Utils::streamFor('bytes'), [
                'read' => static fn (): never => throw $cause,
            ]);

            try {
                $service->convert($stream, 'webp');
                self::fail('Expected the original image exception.');
            } catch (\RuntimeException $failure) {
                self::assertSame($cause, $failure);
            }
        }
    }

    public function testOversizedStringIsRejectedBeforeDetection(): void
    {
        $service = $this->service('unused', 0, new ImageProcessingLimits(maxInputBytes: 3));
        try {
            $service->convert('too-large', 'webp');
            self::fail('Expected input limit failure.');
        } catch (ConversionException $error) {
            self::assertSame('Image source exceeds the input byte limit.', $error->getMessage());
            self::assertNull($error->getPrevious());
        }
    }

    private function service(
        string $expected,
        int $detections,
        ImageProcessingLimits $limits = new ImageProcessingLimits(),
    ): ImageConverter {
        $detector = $this->createMock(MimeTypeDetectorInterface::class);
        $detector->expects($this->exactly($detections))->method('detectMimeType')->willReturnCallback(
            static function (string|StreamInterface $content) use ($expected): MimeType {
                self::assertSame($expected, $content);

                return new MimeType('image/png');
            },
        );
        $handler = new class($expected) implements ImageConverterInterface, ImageConversionTargetProviderInterface {
            public string $targetMimeType { get => 'image/webp'; }
            public array $targetAliases { get => []; }

            public function __construct(private readonly string $expected) {}

            public function supports(string $mimeType): bool
            {
                TestCase::assertSame('image/png', $mimeType);
                return true;
            }

            public function convert(string|StreamInterface $source, ?ImageConversionOptions $options = null): ConvertedImage
            {
                TestCase::assertSame($this->expected, $source);
                return new ConvertedImage('result', 'image/webp', 'webp');
            }
        };
        $service = new ImageConverter(detector: $detector, limits: $limits);
        $service->addConverter($handler);

        return $service;
    }

    private function stream(string $bytes, bool $seekable, int $position): StreamInterface
    {
        $stream = $this->createStub(StreamInterface::class);
        $stream->method('isReadable')->willReturn(true);
        $stream->method('isSeekable')->willReturn($seekable);
        $stream->method('tell')->willReturnCallback(static function () use (&$position): int {
            return $position;
        });
        $stream->method('rewind')->willReturnCallback(static function () use (&$position): void {
            $position = 0;
        });
        $stream->method('seek')->willReturnCallback(static function (int $offset) use (&$position): void {
            $position = $offset;
        });
        $stream->method('eof')->willReturnCallback(static function () use (&$position, $bytes): bool {
            return $position >= strlen($bytes);
        });
        $stream->method('read')->willReturnCallback(static function (int $length) use (&$position, $bytes): string {
            $chunk = substr($bytes, $position, $length);
            $position += strlen($chunk);

            return $chunk;
        });
        return $stream;
    }
}
