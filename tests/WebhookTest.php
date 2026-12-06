<?php

namespace MohamedHaroun\Zid\Tests;

use Illuminate\Support\Facades\Route;
use MohamedHaroun\Zid\Webhooks\WebhookVerifier;

class WebhookTest extends TestCase
{
    public function test_verifier_accepts_matching_basic_header(): void
    {
        $v = new WebhookVerifier('user', 'secret');

        $this->assertTrue($v->verify('Basic dXNlcjpzZWNyZXQ='));
        $this->assertTrue($v->verify('basic dXNlcjpzZWNyZXQ='));
    }

    public function test_verifier_rejects_everything_else(): void
    {
        $v = new WebhookVerifier('user', 'secret');

        $this->assertFalse($v->verify(null));
        $this->assertFalse($v->verify('Basic '.base64_encode('user:wrong')));
        $this->assertFalse($v->verify('Bearer dXNlcjpzZWNyZXQ='));
        $this->assertFalse($v->verify(''));
    }

    public function test_unconfigured_verifier_rejects_all(): void
    {
        $v = new WebhookVerifier(null, null);

        $this->assertFalse($v->isConfigured());
        $this->assertFalse($v->verify('Basic '.base64_encode(':')));
    }

    public function test_middleware_alias_protects_a_route(): void
    {
        Route::post('/zid/hook', fn () => response()->json(['ok' => true]))->middleware('zid.webhook');

        $this->postJson('/zid/hook', ['event' => 'order.create'])->assertStatus(401);
        $this->postJson('/zid/hook', [], ['Authorization' => 'Basic '.base64_encode('user:nope')])->assertStatus(401);
        $this->postJson('/zid/hook', [], ['Authorization' => 'Basic '.base64_encode('user:secret')])
            ->assertOk()->assertJson(['ok' => true]);
    }

    public function test_config_is_publishable_and_merged(): void
    {
        $this->assertSame('https://api.zid.sa/v1', config('zid.base_url'));
        $this->assertSame('https://oauth.zid.sa', config('zid.oauth_url'));
        $this->assertArrayHasKey('zid-config', \Illuminate\Support\ServiceProvider::$publishGroups);
    }
}
