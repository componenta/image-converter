<?php

declare(strict_types=1);

namespace Componenta\Image\Converter\Benchmarks;

use Componenta\Detector\FinfoDetector;
use Componenta\Image\Converter\Codec\GdJpegConverter;
use Componenta\Image\Converter\Codec\GdPngConverter;
use Componenta\Image\Converter\Codec\GdWebPConverter;
use Componenta\Image\Converter\Codec\GdAvifConverter;
use Componenta\Image\Converter\ConvertedImage;
use Componenta\Image\Converter\ImageConverter;
use Componenta\Image\Converter\ImageConversionOptions;
use GuzzleHttp\Psr7\Utils;
use PhpBench\Attributes as Bench;

#[Bench\BeforeMethods('setUp')]
#[Bench\ParamProviders('cases')]
#[Bench\Revs(1)]
#[Bench\Iterations(3)]
final class ImageConverterBench
{
    private ImageConverter $service;
    private string $source;

    /** @param array{source: string, target: string, width: int, height: int, stream: bool} $params */
    public function setUp(array $params): void
    {
        $image = imagecreatetruecolor($params['width'], $params['height']);
        if ($image === false) {
            throw new \RuntimeException('Unable to allocate fixture.');
        }
        for ($y = 0; $y < $params['height']; $y += 32) {
            for ($x = 0; $x < $params['width']; $x += 32) {
                $color = imagecolorallocate($image, $x % 251, $y % 253, ($x + $y) % 255);
                imagefilledrectangle($image, $x, $y, $x + 31, $y + 31, $color);
            }
        }
        ob_start();
        try {
            $ok = match ($params['source']) {
                'jpeg' => imagejpeg($image, null, 90),
                'png' => imagepng($image, null, 6),
                'webp' => imagewebp($image, null, 90),
                'avif' => imageavif($image, null, 90),
                'bmp' => imagebmp($image),
            };
            $source = ob_get_contents();
            if (!$ok || !is_string($source) || $source === '') {
                throw new \RuntimeException('Unable to encode fixture.');
            }
            $this->source = $source;
        } finally {
            ob_end_clean();
        }
        unset($image);
        $this->service = new ImageConverter(detector: new FinfoDetector(), converters: [
            new GdJpegConverter(), new GdPngConverter(), new GdWebPConverter(), new GdAvifConverter(),
        ]);
        $result = $this->convert($params);
        $expectedMime = 'image/' . $params['target'];
        $header = getimagesizefromstring($result->content);
        if ($result->mimeType !== $expectedMime || $header === false || $header['mime'] !== $expectedMime
            || [$header[0], $header[1]] !== [$params['width'], $params['height']]) {
            throw new \RuntimeException('Conversion returned an unexpected format or dimensions.');
        }
        $decoded = imagecreatefromstring($result->content);
        if ($decoded === false) {
            throw new \RuntimeException('Conversion did not produce a decodable image.');
        }
        foreach ([[16, 16, [0, 0, 0]], [144, 80, [128, 64, 192]]] as [$x, $y, $expected]) {
            $color = imagecolorsforindex($decoded, imagecolorat($decoded, $x, $y));
            foreach (['red', 'green', 'blue'] as $channel => $name) {
                if (abs($color[$name] - $expected[$channel]) > 32) {
                    throw new \RuntimeException("Conversion altered the benchmark color at $x, $y.");
                }
            }
        }
    }

    /** @param array{source: string, target: string, width: int, height: int, stream: bool} $params */
    public function benchProcess(array $params): void
    {
        $this->convert($params);
    }

    /** @param array{source: string, target: string, width: int, height: int, stream: bool} $params */
    private function convert(array $params): ConvertedImage
    {
        $source = $params['stream'] ? Utils::streamFor($this->source) : $this->source;
        $options = $params['target'] === 'png'
            ? new ImageConversionOptions(compressionLevel: 6)
            : new ImageConversionOptions(quality: 80);
        return $this->service->convert($source, $params['target'], $options);
    }

    /** @return iterable<string, array{source: string, target: string, width: int, height: int, stream: bool}> */
    public function cases(): iterable
    {
        $pairs = [['jpeg', 'webp'], ['png', 'jpeg'], ['jpeg', 'png'], ['png', 'webp'], ['webp', 'avif'], ['avif', 'webp'], ['bmp', 'png']];
        foreach ($pairs as [$source, $target]) {
            foreach ([[1000, 1000], [2000, 2000], [4000, 3000]] as [$width, $height]) {
                // A 12 MP uncompressed BMP exceeds the default 32 MiB input limit.
                if ($source === 'bmp' && $width * $height > 10000000) {
                    continue;
                }
                foreach ([false, true] as $stream) {
                    yield sprintf('%s-%s-%dx%d-%s', $source, $target, $width, $height, $stream ? 'stream' : 'bytes') => [
                        'source' => $source, 'target' => $target,
                        'width' => $width, 'height' => $height, 'stream' => $stream,
                    ];
                }
            }
        }
    }
}
