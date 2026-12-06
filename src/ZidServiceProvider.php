<?php

namespace MohamedHaroun\Zid;

use Illuminate\Http\Client\Factory;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use MohamedHaroun\Zid\Http\VerifyZidWebhook;
use MohamedHaroun\Zid\Webhooks\WebhookVerifier;

class ZidServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/zid.php', 'zid');

        $this->app->singleton(Zid::class, fn ($app) => new Zid(
            $app->make(Factory::class),
            $app['config']->get('zid', []),
        ));

        $this->app->alias(Zid::class, 'zid');

        $this->app->bind(WebhookVerifier::class, fn ($app) => new WebhookVerifier(
            $app['config']->get('zid.webhook.username'),
            $app['config']->get('zid.webhook.password'),
        ));
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/zid.php' => config_path('zid.php'),
        ], 'zid-config');

        $this->app->make(Router::class)->aliasMiddleware('zid.webhook', VerifyZidWebhook::class);
    }
}
