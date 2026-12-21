<?php

declare(strict_types=1);

namespace Kikko\Paysera\Laravel;

use Illuminate\Support\ServiceProvider;
use Kikko\Paysera\PayseraClient;

/**
 * Laravel otomatik keşif sağlayıcısı.
 * composer.json extra.laravel.providers kaydı paketi elle eklemeden bağlar.
 */
final class PayseraServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom($this->configFile(), 'paysera');

        $this->app->singleton(PayseraClient::class, function ($app): PayseraClient {
            /** @var array<string, mixed> $config */
            $config = $app['config']->get('paysera', []);

            return PayseraClient::fromConfig($config);
        });

        $this->app->alias(PayseraClient::class, 'paysera');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                $this->configFile() => config_path('paysera.php'),
            ], 'paysera-config');
        }
    }

    private function configFile(): string
    {
        return dirname(__DIR__, 2) . '/config/paysera.php';
    }
}
