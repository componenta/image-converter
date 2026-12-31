<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Internal;

use Componenta\Image\Converter\Exception\ConversionConfigurationException;
use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\ImageConversionOptions;
use Componenta\Image\Gd\GdCodecOptions;
use Componenta\Image\Gd\GdProcessor as SharedProcessor;
use Componenta\Image\Processing\ImageEncodingValidator;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\ImageProcessorInterface;
use Psr\Http\Message\StreamInterface;

use function class_exists;

/** @internal Connect the optional GD codecs to the package adapter. */
final readonly class GdProcessor
{
    private ?ProcessorAdapter $adapter;

    /**
     * @param list<string> $allowed
     * @throws ConversionConfigurationException
     */
    public function __construct(
        private array $allowed,
        private string $target,
        private int $defaultLevel,
        private ImageProcessingLimits $limits,
        ?ImageProcessorInterface $processor = null,
    ) {
        $error = ImageEncodingValidator::defaultError($target, $defaultLevel);
        if ($error !== null) {
            throw new ConversionConfigurationException($error);
        }

        $this->adapter = class_exists(GdCodecOptions::class)
            ? new ProcessorAdapter($processor ?? new SharedProcessor())
            : null;
    }

    public function supports(string $source): bool
    {
        return $this->adapter?->supports($source, $this->allowed, $this->target) === true;
    }

    /** @throws ConversionException */
    public function process(string|StreamInterface $source, ?ImageConversionOptions $options): string
    {
        $error = ImageEncodingValidator::targetError(
            $this->target,
            $options?->quality,
            $options?->compressionLevel,
            $options?->avifSpeed,
        );
        if ($error !== null) {
            throw new ConversionException($error);
        }
        if ($this->adapter === null) {
            throw new ConversionException('GD image processor is not installed.');
        }

        $processing = GdCodecOptions::create(
            $this->allowed,
            $this->target,
            $options->quality ?? $options->compressionLevel ?? $this->defaultLevel,
            $options?->avifSpeed,
            $options?->encodingOptions,
            $options?->geometry,
        );
        if ($processing === null) {
            throw new ConversionException('Encoding options must match the codec target format.');
        }

        return $this->adapter->process($source, $processing, $this->limits);
    }
}
