<?php

declare(strict_types=1);

use Componenta\Config\ConfigFactory;
use Componenta\Config\Environment;
use Componenta\DI\ContainerFactory;
use Componenta\Detector\ConfigProvider as DetectorProvider;
use Componenta\Detector\MimeType;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Converter\Codec\{GdAvifConverter, GdJpegConverter, GdPngConverter, GdWebPConverter};
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Converter\ImageConverter;
use Componenta\Image\Converter\ConfigProvider;
use Componenta\Image\Converter\ImageConverterInterface;
use Componenta\Image\Converter\ImageConversionTargetProviderInterface;
use Componenta\Image\Converter\ImageConversionOptions;
use Componenta\Image\Converter\ConvertedImage;
use Psr\Http\Message\StreamInterface;

require $argv[1];

$composition = (new ConfigFactory())->create(new Environment([]), new DetectorProvider(), new ConfigProvider());
$container = (new ContainerFactory())->create($composition->config, $composition->dependencies)->container;
$service = $container->get(ImageConverter::class);
if (!$service instanceof ImageConverter || $container->make(ImageConverter::class) === $service
    || $container->get(ImageConverter::class) !== $service
    || $container->get(ImageConverterInterface::class) !== $container->get(GdWebPConverter::class)) {
    throw new RuntimeException('DI 6 must resolve shared and fresh converter services and preserve the default alias.');
}
foreach ([GdAvifConverter::class, GdJpegConverter::class, GdPngConverter::class, GdWebPConverter::class] as $codec) {
    if (!$container->get($codec) instanceof $codec) {
        throw new RuntimeException('Unexpected codec registration: ' . $codec);
    }
}

$detector = new class implements MimeTypeDetectorInterface {
    public function detectMimeType(string|StreamInterface $content): ?MimeType
    {
        return new MimeType('image/gif');
    }
};
$replacement = new class implements ImageConverterInterface, ImageConversionTargetProviderInterface {
    public string $targetMimeType { get => 'image/jpeg'; }
    public array $targetAliases { get => ['custom-jpeg']; }
    public function supports(string $mimeType): bool { return $mimeType === 'image/gif'; }
    public function convert(string|StreamInterface $source, ?ImageConversionOptions $options = null): ConvertedImage
    {
        return new ConvertedImage('custom', 'image/jpeg', 'jpg');
    }
};
$override = new class($detector, $replacement) extends \Componenta\Config\ConfigProvider {
    public function __construct(private MimeTypeDetectorInterface $detector, private ImageConverterInterface $codec) {}
    protected function getServices(): array
    {
        return ['test.detector' => $this->detector, ImageProcessingLimits::class => new ImageProcessingLimits(maxInputBytes: 5)];
    }
    protected function getAliases(): array { return [MimeTypeDetectorInterface::class => 'test.detector']; }
    protected function getFactories(): array { return [GdJpegConverter::class => fn() => $this->codec]; }
};
$composition = (new ConfigFactory())->create(new Environment([]), new DetectorProvider(), new ConfigProvider(), $override);
$container = (new ContainerFactory())->create($composition->config, $composition->dependencies)->container;
$service = $container->get(ImageConverter::class);
if ($container->get(GdJpegConverter::class) !== $replacement || !$service->canConvertFormat('image/gif', 'custom-jpeg')
    || $service->convert('bytes', 'jpeg')->content !== 'custom' || $service->canConvert('longer', 'jpeg')) {
    throw new RuntimeException('DI 6 overrides must preserve custom detector, codec and limits.');
}
echo "Config 4 + DI 6 converter factories passed.\n";
