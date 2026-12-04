<?php

namespace Scc\Connector;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Scc\Connector\Client\SccConnectorClient;
use Scc\Connector\Config\SccConnectorConfig;
use Scc\Connector\Tenancy\TenantConnectionResolver;

/**
 * مزود خدمة الحزمة — يسجل عميل scc-connector مفرداً.
 * الإعدادات من config('scc-connector') أو env مباشرة (SCC_BASE_URL/SCC_KEY_ID/SCC_SECRET).
 */
class SccConnectorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/scc-connector.php', 'scc-connector');

        // محلل اتصال المستأجر — M11 (مواصفات البناء §10): آلية اختيار الاتصال حسب
        // التثبيت؛ يُبنى من قسم tenancy في إعدادات الحزمة ويعمل بلا سقوط صامت.
        $this->app->singleton(TenantConnectionResolver::class, function (Application $app): TenantConnectionResolver {
            /** @var array<string, mixed> $tenancy */
            $tenancy = $app->make('config')->get('scc-connector.tenancy', []);

            return TenantConnectionResolver::fromArray($tenancy);
        });

        $this->app->singleton(SccConnectorClient::class, function (Application $app): SccConnectorClient {
            /** @var array<string, mixed> $config */
            $config = $app->make('config')->get('scc-connector', []);

            if (empty($config['key_id']) || empty($config['secret'])) {
                $config = SccConnectorConfig::fromEnv()->toArray();
            }

            return new SccConnectorClient(SccConnectorConfig::fromArray($config));
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/scc-connector.php' => config_path('scc-connector.php'),
            ], 'scc-connector-config');
        }
    }
}
