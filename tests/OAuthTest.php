<?php

namespace MohamedHaroun\Zid\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use MohamedHaroun\Zid\Exceptions\ZidException;
use MohamedHaroun\Zid\Facades\Zid;

class OAuthTest extends TestCase
{
    public function test_authorization_url_has_documented_parameters(): void
    {
        $url = Zid::oauth()->authorizationUrl('abc');

        $this->assertStringStartsWith('https://oauth.zid.sa/oauth/authorize?', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $this->assertSame([
            'client_id' => 'client-1',
            'redirect_uri' => 'https://app.test/callback',
            'response_type' => 'code',
            'state' => 'abc',
        ], $q);
    }

    public function test_new_state_is_random(): void
    {
        $this->assertNotSame(Zid::oauth()->newState(), Zid::oauth()->newState());
    }

    public function test_exchange_code_posts_form_and_maps_tokens(): void
    {
        Http::fake(['oauth.zid.sa/oauth/token' => Http::response([
            'token_type' => 'Bearer',
            'expires_in' => 94608000,
            'authorization' => 'jwt-token',
            'access_token' => 'manager-token',
            'refresh_token' => 'refresh-1',
        ])]);

        $tokens = Zid::oauth()->exchangeCode('the-code');

        Http::assertSent(function (Request $r) {
            return $r->method() === 'POST'
                && $r->url() === 'https://oauth.zid.sa/oauth/token'
                && $r['grant_type'] === 'authorization_code'
                && $r['code'] === 'the-code'
                && $r['client_id'] === 'client-1'
                && $r['client_secret'] === 'secret-1'
                && $r['redirect_uri'] === 'https://app.test/callback'
                && str_contains($r->header('Content-Type')[0], 'application/x-www-form-urlencoded');
        });

        $this->assertSame('jwt-token', $tokens->authorization);
        $this->assertSame('manager-token', $tokens->managerToken);
        $this->assertSame('refresh-1', $tokens->refreshToken);
        $this->assertNotNull($tokens->expiresAt);
        $this->assertTrue($tokens->expiresAt->isFuture());
    }

    public function test_refresh_sends_refresh_grant(): void
    {
        Http::fake(['oauth.zid.sa/oauth/token' => Http::response([
            'authorization' => 'a2', 'access_token' => 'm2', 'refresh_token' => 'r2', 'expires_in' => 100,
        ])]);

        $tokens = Zid::oauth()->refresh('r1');

        Http::assertSent(fn (Request $r) => $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'r1');
        $this->assertSame('r2', $tokens->refreshToken);
    }

    public function test_failed_token_request_throws(): void
    {
        Http::fake(['oauth.zid.sa/oauth/token' => Http::response(['error' => 'invalid_client', 'error_description' => 'Client authentication failed'], 401)]);

        $this->expectException(ZidException::class);
        $this->expectExceptionMessage('Client authentication failed');

        Zid::oauth()->exchangeCode('x');
    }

    public function test_response_without_tokens_throws(): void
    {
        Http::fake(['oauth.zid.sa/oauth/token' => Http::response(['foo' => 'bar'])]);

        $this->expectException(ZidException::class);

        Zid::oauth()->exchangeCode('x');
    }
}
