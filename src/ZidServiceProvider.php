<?php

namespace MohamedHaroun\Zid;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Http\Client\Factory;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use MohamedHaroun\Zid\Auth\OAuth;
use MohamedHaroun\Zid\Auth\TokenRefresher;
use MohamedHaroun\Zid\Auth\TokenStore;
use MohamedHaroun\Zid\Console\RefreshTokensCommand;
use MohamedHaroun\Zid\Http\VerifyZidWebhook;
use MohamedHaroun\Zid\Webhooks\WebhookVerifier;
use RuntimeException;

class ZidServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/zid.php', 'zid');

        $this->app->singleton(Zid::class, fn ($app) => new Zid(
            $app->make(Factory::class),
            $app['config']->get('zid', []),
            $app->bound(TokenStore::class) ? $app->make(TokenStore::class) : null,
        ));

        $this->app->alias(Zid::class, 'zid');

        $this->app->bind(OAuth::class, fn ($app) => new OAuth(
            $app->make(Factory::class),
            $app['config']->get('zid', []),
        ));

        $this->app->bind(TokenRefresher::class, function ($app) {
            if (! $app->bound(TokenStore::class)) {
                throw new RuntimeException(
                    'Bind '.TokenStore::class.' to refresh Zid tokens. See "Refreshing under a lock" in the README.'
                );
            }

            $locks = $app->make(CacheFactory::class)
                ->store($app['config']->get('zid.refresh.store'))
                ->getStore();

            if (! $locks instanceof LockProvider) {
                throw new RuntimeException(
                    'The cache store holding the Zid refresh lock cannot lock. Use redis, database, file or memcached.'
                );
            }

            return new TokenRefresher(
                $app->make(OAuth::class),
                $app->make(TokenStore::class),
                $locks,
                $app['config']->get('zid', []),
            );
        });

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

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([RefreshTokensCommand::class]);

        if (filter_var($this->app['config']->get('zid.refresh.schedule', false), FILTER_VALIDATE_BOOLEAN)) {
            // Daily, because a store only does any work on the day it passes
            // its ten month mark. The lock makes the extra runs free.
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->command('zid:refresh-tokens')->daily();
            });
        }
    }
}
