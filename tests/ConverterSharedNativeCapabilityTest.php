<?php

declare(strict_types=1);

use Componenta\Image\Converter\Tests\Support\ImageFixtureEncoder;

test('shared native capability failures are translated at the public convert boundary', function (): void {
    if (!function_exists('proc_open')) {
        $this->markTestSkipped('Process creation is unavailable.');
    }
    $image = imagecreatetruecolor(12, 8);
    $raw = ImageFixtureEncoder::capture(static fn(): bool => imagepng($image));
    $process = proc_open([
        PHP_BINARY, '-d', 'disable_functions=getimagesizefromstring',
        __DIR__ . '/fixtures/shared-native-capability.php', base64_encode($raw),
    ], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    expect(is_resource($process))->toBeTrue();
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    expect($stderr)->toBe('');
    expect(proc_close($process))->toBe(0);
    expect(json_decode($stdout, true, flags: JSON_THROW_ON_ERROR))->toBe([false, 'domain-error']);
});
