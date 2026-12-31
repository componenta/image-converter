<?php

declare(strict_types=1);

use Componenta\Image\Processing\ImageProcessingLimits;

test('direct codecs report unavailability when the optional GD package is absent', function (): void {
    if (!function_exists('proc_open')) {
        $this->markTestSkipped('Process execution is unavailable.');
    }
    $processing = dirname((new ReflectionClass(ImageProcessingLimits::class))->getFileName());
    $process = proc_open(
        [PHP_BINARY, __DIR__ . '/fixtures/no-optional-gd.php', $processing],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );
    expect(is_resource($process))->toBeTrue();
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    expect(proc_close($process))->toBe(0)
        ->and(trim($stdout))->toBe('ok')
        ->and($stderr)->toBe('');
});
