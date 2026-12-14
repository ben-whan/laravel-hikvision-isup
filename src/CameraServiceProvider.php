<?php

declare(strict_types=1);

namespace BenWhan\Camera;

use GuzzleHttp\Client;
use Illuminate\Support\ServiceProvider;

final class CameraServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/cameras.php', 'hikvision-cameras');
        $this->app->singleton(Cameras::class, fn ($app) => new Cameras(
            $app['config']->get('hikvision-cameras.devices', []),
            new Client(),
        ));
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/../config/cameras.php' => config_path('hikvision-cameras.php')], 'hikvision-cameras');
    }
}
