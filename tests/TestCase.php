<?php

namespace MohamedHaroun\Zid\Tests;

use MohamedHaroun\Zid\Facades\Zid;
use MohamedHaroun\Zid\ZidServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        // A test that forgets to fake a URL should fail, not reach Zid.
        \Illuminate\Support\Facades\Http::preventStrayRequests();
    }

    protected function getPackageProviders($app): array
    {
        return [ZidServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['Zid' => Zid::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('zid.client_id', 'client-1');
        $app['config']->set('zid.client_secret', 'secret-1');
        $app['config']->set('zid.redirect_uri', 'https://app.test/callback');
        $app['config']->set('zid.app_id', '2404');
        $app['config']->set('zid.webhook.username', 'user');
        $app['config']->set('zid.webhook.password', 'secret');
    }
}
