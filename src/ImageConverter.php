<?php

declare(strict_types=1);

namespace Componenta\Image\Converter;

use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\MimeTypeAliases;

use Componenta\Image\Converter\Exception\ConversionStreamPositionRestoreExceptionInterface;
use Componenta\Image\Converter\Exception\ConversionStreamExceptionInterface;
use Componenta\Image\Converter\Exception\ConversionFileExceptionInterface;
use Componenta\Image\Converter\Exception\ConversionFileCloseException;
use Componenta\Stdlib\StreamReadMode;
use Componenta\Image\Converter\Exception\ConversionExceptionInterface;
use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\Exception\ConversionConfigurationException;
use Componenta\Detector\Exception\DetectorExceptionInterface;
use Componenta\Detector\FinfoDetector;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Detector\MimeType;
use Componenta\Image\Converter\Internal\DefaultCodecs;
use Componenta\Image\Converter\Internal\FileReader;
use Componenta\Image\Converter\Internal\SourceReader;
use Psr\Http\Message\StreamInterface;

final class ImageConverter
{
    /** @var array<array-key, array{codec: ImageConverterInterface, format: string}> */
    private array $converters = [];

    /**
     * Registered canonical target MIME types, in registration order.
     * Does not probe codec availability or inspect any source image.
     *
     * @var list<string>
     */
    public array $targetMimeTypes {
        get {
            $types = [];
            foreach ($this->converters as $registration) {
                $types[$registration['format']] = true;
            }

            return array_keys($types);
        }
    }

    /**
     * @param iterable<ImageConverterInterface&ImageConversionTargetProviderInterface> $converters
     * @param ImageProcessingLimits $limits Byte limits for the orchestrator; configure each codec's own geometry and byte limits.
     * @throws ConversionConfigurationException
     */
    public function __construct(
        iterable $converters = [],
        private readonly MimeTypeDetectorInterface $detector = new FinfoDetector(),
        private readonly ImageProcessingLimits $limits = new ImageProcessingLimits(),
    ) {
        foreach ($converters as $converter) {
            $this->addConverter($converter);
        }
    }

    /**
     * Create an instance with all available built-in converters.
     * @throws ConversionConfigurationException
     */
    public static function createDefault(
        MimeTypeDetectorInterface $detector = new FinfoDetector(),
        ImageProcessingLimits $limits = new ImageProcessingLimits(),
    ): self {
        return new self(DefaultCodecs::create($limits), $detector, $limits);
    }

    /** @throws ConversionConfigurationException */
    public function addConverter(
        ImageConverterInterface&ImageConversionTargetProviderInterface $converter,
    ): void {
        $declaredType = $converter->targetMimeType;
        $mime = MimeType::tryCreate($declaredType);
        if (str_contains($declaredType, ';') || $mime === null || !$mime->isImage() || !$mime->parameters->isEmpty()) {
            throw new ConversionConfigurationException('Target must be a concrete image MIME type without parameters.');
        }
        $format = $this->normalizeTargetType($mime->value);
        $name = substr($format, 6);
        $targets = [$format, $name];

        // Implementations can violate PHPDoc element types at runtime.
        /** @var array<array-key, mixed> $aliases */
        $aliases = $converter->targetAliases;
        if (!array_is_list($aliases)) {
            throw new ConversionConfigurationException('Target aliases must be a list of short names.');
        }
        foreach ($aliases as $alias) {
            if (!is_string($alias)) {
                throw new ConversionConfigurationException('Invalid image conversion alias.');
            }
            $target = $this->normalizeTargetType($alias);
            if (!preg_match('/^[a-z0-9][a-z0-9!#$&^_.+-]*$/D', $target)) {
                throw new ConversionConfigurationException('Invalid image conversion alias.');
            }
            if (in_array($target, ['jpeg', 'png', 'webp', 'avif'], true) && $target !== $name) {
                throw new ConversionConfigurationException('Alias conflicts with a built-in image format.');
            }
            $targets[] = $target;
        }

        // Snapshot the declaration; the same instance cannot change its output format.
        foreach ($this->converters as $registration) {
            if ($registration['codec'] === $converter && $registration['format'] !== $format) {
                throw new ConversionConfigurationException('Target format conflicts with the existing converter registration.');
            }
        }
        foreach ($targets as $target) {
            if (isset($this->converters[$target])
                && ($this->converters[$target]['codec'] !== $converter || $this->converters[$target]['format'] !== $format)) {
                throw new ConversionConfigurationException('A different image converter is already registered for this target.');
            }
        }
        foreach ($targets as $target) {
            $this->converters[$target] = ['codec' => $converter, 'format' => $format];
        }
    }

    /**
     * @throws ConversionExceptionInterface
     * @throws ConversionStreamExceptionInterface
     */
    public function convert(string|StreamInterface $source, string $targetType, ?ImageConversionOptions $options = null): ConvertedImage
    {
        $registration = $this->requireTarget($targetType, $options);
        $source = SourceReader::read($source, $this->limits->maxInputBytes);

        return $this->convertBytes($source, $targetType, $options, $registration);
    }

    /**
     * Convert a caller-authorized local file without modifying it.
     * @throws ConversionExceptionInterface
     * @throws ConversionFileExceptionInterface
     */
    public function convertFile(string $path, string $targetType, ?ImageConversionOptions $options = null): ConvertedImage
    {
        $registration = $this->requireTarget($targetType, $options);
        $source = FileReader::read($path, $this->limits->maxInputBytes);

        return $this->convertBytes($source, $targetType, $options, $registration);
    }

    /**
     * @return array{codec: ImageConverterInterface, format: string}
     * @throws ConversionException
     */
    private function requireTarget(string $targetType, ?ImageConversionOptions $options): array
    {
        $registration = $this->findTarget($targetType)
            ?? throw ConversionException::unsupportedTarget($targetType);
        if ($options?->encodingOptions !== null
            && $options->encodingOptions->targetMimeType !== $registration['format']) {
            throw new ConversionException('Encoding options must match the requested target format.');
        }
        return $registration;
    }

    /**
     * @param array{codec: ImageConverterInterface, format: string} $registration
     * @throws ConversionExceptionInterface
     */
    private function convertBytes(
        string $source,
        string $targetType,
        ?ImageConversionOptions $options,
        array $registration,
    ): ConvertedImage {
        $converter = $registration['codec'];
        try {
            $sourceMimeType = $this->detector->detectMimeType($source);
        } catch (DetectorExceptionInterface $error) {
            throw new ConversionException('Unable to detect source image MIME type.', previous: $error);
        }

        if ($sourceMimeType === null) {
            throw ConversionException::undetectableSourceType();
        }

        if (!$this->supportsSource($converter, $sourceMimeType)) {
            throw ConversionException::unsupportedSourceType($sourceMimeType->value, $targetType);
        }

        $image = $converter->convert($source, $options);
        if ($image->size > $this->limits->maxOutputBytes) {
            throw new ConversionException('Encoded image exceeds the output byte limit.');
        }
        if ($this->normalizeTargetType($image->mimeType) !== $registration['format']) {
            throw new ConversionException('Converter returned a different image format.');
        }

        return $image;
    }

    /** Check a source MIME type and registered target without reading image data. */
    public function canConvertFormat(string $sourceMimeType, string $targetType): bool
    {
        $registration = $this->findTarget($targetType);
        if ($registration === null || str_contains($sourceMimeType, ';')) {
            return false;
        }

        $mime = MimeType::tryCreate($sourceMimeType);

        return $mime !== null && $this->supportsSource($registration['codec'], $mime);
    }

    /** @throws ConversionStreamPositionRestoreExceptionInterface */
    public function canConvert(string|StreamInterface $source, string $targetType): bool
    {
        $registration = $this->findTarget($targetType);
        if ($registration === null) {
            return false;
        }

        // The same seekability decision must govern the actual read.
        // PreservePosition rejects a one-shot stream before consuming it.
        try {
            $source = SourceReader::read($source, $this->limits->maxInputBytes, StreamReadMode::PreservePosition);
        } catch (ConversionStreamPositionRestoreExceptionInterface $error) {
            // A failed restoration is a broken ownership guarantee, not a negative capability.
            throw $error;
        } catch (ConversionExceptionInterface|ConversionStreamExceptionInterface) {
            return false;
        }

        return $this->canConvertBytes($source, $registration['codec']);
    }

    /**
     * Check a caller-authorized local file without converting it.
     * @throws ConversionFileCloseException If closing the owned file fails.
     */
    public function canConvertFile(string $path, string $targetType): bool
    {
        $registration = $this->findTarget($targetType);
        if ($registration === null) {
            return false;
        }

        try {
            $source = FileReader::read($path, $this->limits->maxInputBytes);
        } catch (ConversionFileCloseException $error) {
            throw $error;
        } catch (ConversionFileExceptionInterface|ConversionException) {
            return false;
        }

        return $this->canConvertBytes($source, $registration['codec']);
    }

    private function canConvertBytes(string $source, ImageConverterInterface $converter): bool
    {
        try {
            $mime = $this->detector->detectMimeType($source);
        } catch (DetectorExceptionInterface) {
            return false;
        }

        return $mime !== null && $this->supportsSource($converter, $mime);
    }

    private function supportsSource(ImageConverterInterface $converter, MimeType $mime): bool
    {
        return $mime->isImage() && $converter->supports($mime->value);
    }

    /** @return array{codec: ImageConverterInterface, format: string}|null */
    private function findTarget(string $targetType): ?array
    {
        return $this->converters[$this->normalizeTargetType($targetType)] ?? null;
    }

    private function normalizeTargetType(string $targetType): string
    {
        // Only horizontal whitespace is permitted around a MIME type or short alias.
        $targetType = strtolower(trim($targetType, " \t"));
        $isMime = str_starts_with($targetType, 'image/');
        $name = $isMime ? substr($targetType, 6) : $targetType;
        if (!$isMime && str_starts_with($name, '.') && !str_contains($name, '/')) {
            $name = substr($name, 1);
        }
        $mime = MimeTypeAliases::normalize('image/' . $name);

        return $isMime ? $mime : substr($mime, 6);
    }
}
