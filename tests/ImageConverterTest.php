<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Tests;

use Componenta\Detector\MimeType;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Converter\ConvertedImage;
use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\ImageConversionTargetProviderInterface;
use Componenta\Image\Converter\ImageConversionOptions;
use Componenta\Image\Converter\ImageConverter;
use Componenta\Image\Converter\ImageConverterInterface;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;

final class ImageConverterTest extends TestCase
{
    public function testConvertsUsingConverterRegisteredThroughTargetProvider(): void
    {
        $converter = new ImageConverter(
            detector: new FixedMimeTypeDetector('image/png'),
            converters: [$targetConverter = new TargetAwareConverter()],
        );

        $image = $converter->convert('source-bytes', 'image/webp', new ImageConversionOptions(quality: 91));

        self::assertSame('converted-webp', $image->content);
        self::assertSame('image/webp', $image->mimeType);
        self::assertSame('webp', $image->extension);
        self::assertSame('source-bytes', $targetConverter->source);
        self::assertSame(91, $targetConverter->quality);
    }

    public function testCanAddConverterWithDeclaredTarget(): void
    {
        $converter = new ImageConverter(detector: new FixedMimeTypeDetector('image/png'));
        $converter->addConverter(new DeclaredCustomConverter());

        $image = $converter->convert('source-bytes', 'custom');

        self::assertSame('converted-custom', $image->content);
    }

    public function testCanCheckWhetherSourceCanBeConvertedToTarget(): void
    {
        $converter = new ImageConverter(
            detector: new FixedMimeTypeDetector('image/png'),
            converters: [new TargetAwareConverter()],
        );

        self::assertTrue($converter->canConvert('source-bytes', 'webp'));
        self::assertTrue($converter->canConvert('source-bytes', 'image/webp'));
        self::assertFalse($converter->canConvert('source-bytes', 'jpeg'));
    }

    public function testCannotConvertWhenSourceMimeTypeIsNotSupported(): void
    {
        $converter = new ImageConverter(
            detector: new FixedMimeTypeDetector('image/gif'),
            converters: [new TargetAwareConverter()],
        );

        self::assertFalse($converter->canConvert('source-bytes', 'webp'));
    }

    public function testCannotConvertWhenSourceMimeTypeCannotBeDetected(): void
    {
        $converter = new ImageConverter(
            detector: new FixedMimeTypeDetector(null),
            converters: [new TargetAwareConverter()],
        );

        self::assertFalse($converter->canConvert('source-bytes', 'webp'));
    }

    public function testThrowsWhenNoConverterIsRegisteredForTargetType(): void
    {
        $converter = new ImageConverter(detector: new FixedMimeTypeDetector('image/png'));

        $this->expectException(ConversionException::class);
        $this->expectExceptionMessage('No image converter is registered for target type "webp".');

        $converter->convert('source-bytes', 'webp');
    }

    public function testThrowsWhenSourceMimeTypeCannotBeDetected(): void
    {
        $converter = new ImageConverter(
            detector: new FixedMimeTypeDetector(null),
            converters: [new TargetAwareConverter()],
        );

        $this->expectException(ConversionException::class);
        $this->expectExceptionMessage('Unable to detect source image MIME type.');

        $converter->convert('source-bytes', 'webp');
    }

    public function testThrowsWhenConverterDoesNotSupportSourceMimeType(): void
    {
        $converter = new ImageConverter(
            detector: new FixedMimeTypeDetector('image/gif'),
            converters: [new TargetAwareConverter()],
        );

        $this->expectException(ConversionException::class);
        $this->expectExceptionMessage(
            'Image converter for target type "webp" does not support source MIME type "image/gif".',
        );

        $converter->convert('source-bytes', 'webp');
    }

    public function testRejectsConverterWithoutTargetProvider(): void
    {
        $converter = new ImageConverter(detector: new FixedMimeTypeDetector('image/png'));

        $this->expectException(\TypeError::class);

        $converter->addConverter(new DirectOnlyConverter());
    }
}

final readonly class FixedMimeTypeDetector implements MimeTypeDetectorInterface
{
    public function __construct(
        private ?string $mimeType,
    ) {}

    #[\Override]
    public function detectMimeType(string|StreamInterface $content): ?MimeType
    {
        return $this->mimeType === null ? null : new MimeType($this->mimeType);
    }
}

final class TargetAwareConverter implements ImageConverterInterface, ImageConversionTargetProviderInterface
{
    public string|StreamInterface|null $source = null;
    public ?int $quality = null;

    public string $targetMimeType { get => 'image/webp'; }

    /** @var list<string> */
    public array $targetAliases { get => []; }

    #[\Override]
    public function convert(string|StreamInterface $source, ?ImageConversionOptions $options = null): ConvertedImage
    {
        $this->source = $source;
        $this->quality = $options?->quality;

        return new ConvertedImage('converted-webp', 'image/webp', 'webp');
    }

    #[\Override]
    public function supports(string $mimeType): bool
    {
        return $mimeType === 'image/png';
    }
}

final class DeclaredCustomConverter implements ImageConverterInterface, ImageConversionTargetProviderInterface
{
    public string $targetMimeType { get => 'image/custom'; }

    public array $targetAliases { get => []; }

    #[\Override]
    public function convert(string|StreamInterface $source, ?ImageConversionOptions $options = null): ConvertedImage
    {
        return new ConvertedImage('converted-custom', 'image/custom', 'custom');
    }

    #[\Override]
    public function supports(string $mimeType): bool
    {
        return $mimeType === 'image/png';
    }
}

final readonly class DirectOnlyConverter implements ImageConverterInterface
{
    #[\Override]
    public function convert(string|StreamInterface $source, ?ImageConversionOptions $options = null): ConvertedImage
    {
        return new ConvertedImage('converted-custom', 'image/custom', 'custom');
    }

    #[\Override]
    public function supports(string $mimeType): bool
    {
        return $mimeType === 'image/png';
    }
}
