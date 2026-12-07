<?php

declare(strict_types=1);

namespace Ptuzov\Watermark;

use Illuminate\Support\ServiceProvider;

final class WatermarkServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/watermark.php', 'watermark');

        $this->app->singleton(Watermarker::class, function ($app): Watermarker {
            $config = $app['config']->get('watermark');

            return new Watermarker(
                defaults: new WatermarkOptions(
                    position: Position::from($config['position']),
                    margin: $config['margin'],
                    opacity: $config['opacity'],
                    maxWidthPercent: $config['max_width_percent'],
                    quality: $config['quality'],
                    width: $config['width'] ?? null,
                ),
                maxPixels: $config['max_pixels'],
                maxBytes: $config['max_bytes'],
            );
        });
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/watermark.php' => $this->app->configPath('watermark.php'),
        ], 'watermark-config');
    }
}
