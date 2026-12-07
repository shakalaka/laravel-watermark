<?php

declare(strict_types=1);

namespace Ptuzov\Watermark\Tests;

use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use PHPUnit\Framework\TestCase;
use Ptuzov\Watermark\Watermarker;
use Ptuzov\Watermark\WatermarkException;
use Ptuzov\Watermark\WatermarkServiceProvider;

final class WatermarkServiceProviderTest extends TestCase
{
    public function test_it_merges_configuration_and_registers_a_configured_watermarker(): void
    {
        $app = new Application(dirname(__DIR__));
        $app->instance('config', new Repository(['watermark' => ['max_bytes' => 8]]));
        $app->register(WatermarkServiceProvider::class);
        $app->boot();

        self::assertSame('bottom-right', $app['config']->get('watermark.position'));
        self::assertSame(8, $app['config']->get('watermark.max_bytes'));
        self::assertNull($app['config']->get('watermark.width'));
        self::assertContains(
            $app->configPath('watermark.php'),
            ServiceProvider::pathsToPublish(WatermarkServiceProvider::class, 'watermark-config'),
        );

        $service = $app->make(Watermarker::class);
        self::assertSame($service, $app->make(Watermarker::class));
        $this->expectException(WatermarkException::class);
        $this->expectExceptionMessage('byte limit');
        $service->apply(str_repeat('a', 9), '');
    }
}
