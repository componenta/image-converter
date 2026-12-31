<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Codec;

use Componenta\Image\Converter\ConvertedImage;
use Componenta\Image\Converter\Exception\ConversionConfigurationException;
use Componenta\Image\Converter\Exception\ConversionException;
use Componenta\Image\Converter\ImageConversionOptions;
use Componenta\Image\Converter\ImageConversionTargetProviderInterface;
use Componenta\Image\Converter\ImageConverterInterface;
use Componenta\Image\Converter\Internal\ProcessorAdapter;
use Componenta\Image\Converter\Internal\ResultMetadata;
use Componenta\Image\Converter\Internal\TargetType;
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Processing\ImageProcessingOptions;
use Componenta\Image\Processing\ImageProcessorInterface;
use Psr\Http\Message\StreamInterface;

use function array_is_list;
use function is_string;
use function substr;

/** Fixed-target conversion using any implementation of the byte processing contract. */
final class ProcessorConverter implements ImageConverterInterface, ImageConversionTargetProviderInterface
{
    private readonly ProcessorAdapter $adapter;
    private readonly string $extension;

    public string $targetMimeType {
        get => $this->processing->targetMimeType;
    }

    /** @var list<string> */
    public readonly array $targetAliases;

    /**
     * @param array<array-key, mixed> $targetAliases
     * @throws ConversionConfigurationException
     */
    public function __construct(
        ImageProcessorInterface $processor,
        private readonly ImageProcessingOptions $processing,
        string $extension,
        array $targetAliases = [],
        private readonly ImageProcessingLimits $limits = new ImageProcessingLimits(),
    ) {
        if (!array_is_list($targetAliases)) {
            throw new ConversionConfigurationException('Target aliases must be a list.');
        }
        $aliases = [];
        foreach ($targetAliases as $alias) {
            if (!is_string($alias)) {
                throw new ConversionConfigurationException('Target aliases must be strings.');
            }
            TargetType::alias($alias, substr($processing->targetMimeType, 6));
            $aliases[] = $alias;
        }
        $this->targetAliases = $aliases;
        try {
            [, $this->extension] = ResultMetadata::validate($processing->targetMimeType, $extension);
        } catch (ConversionException $error) {
            throw new ConversionConfigurationException($error->getMessage(), previous: $error);
        }
        $this->adapter = new ProcessorAdapter($processor);
    }

    #[\Override]
    public function supports(string $mimeType): bool
    {
        return $this->adapter->supports($mimeType, $this->processing->allowedSourceMimeTypes, $this->targetMimeType);
    }

    #[\Override]
    public function convert(string|StreamInterface $source, ?ImageConversionOptions $options = null): ConvertedImage
    {
        if ($options?->quality !== null || $options?->compressionLevel !== null || $options?->avifSpeed !== null) {
            throw new ConversionException('Use engine-specific encodingOptions with a processor codec.');
        }
        $processing = $this->processing;
        if ($options?->encodingOptions !== null || $options?->geometry !== null) {
            $encoding = $options->encodingOptions ?? $processing->encodingOptions;
            if ($encoding !== null && $encoding->targetMimeType !== $this->targetMimeType) {
                throw new ConversionException('Encoding options must match the codec target format.');
            }
            $processing = new ImageProcessingOptions(
                $encoding ?? $this->targetMimeType,
                $processing->allowedSourceMimeTypes,
                $options->geometry ?? $processing->geometry,
            );
        }
        return new ConvertedImage(
            $this->adapter->process($source, $processing, $this->limits),
            $this->targetMimeType,
            $this->extension,
        );
    }
}
