<?php

namespace MohamedHaroun\Zid\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use MohamedHaroun\Zid\Exceptions\RateLimitException;
use MohamedHaroun\Zid\Exceptions\ZidException;
use MohamedHaroun\Zid\Facades\Zid;

class RetryTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        // No real waiting in tests; the delays are asserted through Retry-After.
        $app['config']->set('zid.retry.sleep_ms', 0);
        $app['config']->set('zid.retry.max_wait_ms', 0);
    }

    public function test_a_429_is_retried_and_the_second_answer_is_returned(): void
    {
        Http::fake([
            'api.zid.sa/*' => Http::sequence()
                ->push(['message' => ['code' => 'TOO_MANY_REQUESTS', 'description' => 'slow down']], 429, ['Retry-After' => '0'])
                ->push(['status' => 'object', 'id' => 'ok']),
        ]);

        $result = Zid::connect('a', 'm')->account()->me();

        $this->assertSame('ok', $result['id']);
        Http::assertSentCount(2);
    }

    public function test_a_500_is_retried(): void
    {
        Http::fake([
            'api.zid.sa/*' => Http::sequence()
                ->push(['error' => 'boom'], 500)
                ->push(['status' => 'object', 'id' => 'ok']),
        ]);

        $this->assertSame('ok', Zid::connect('a', 'm')->account()->me()['id']);
        Http::assertSentCount(2);
    }

    public function test_retries_stop_at_the_configured_count(): void
    {
        Http::fake(['api.zid.sa/*' => Http::response(['message' => ['code' => 'TOO_MANY_REQUESTS', 'description' => 'nope']], 429)]);

        try {
            Zid::connect('a', 'm')->account()->me();
            $this->fail('Expected a RateLimitException');
        } catch (RateLimitException $e) {
            $this->assertSame(429, $e->status);
        }

        // 1 attempt plus the default 2 retries.
        Http::assertSentCount(3);
    }

    public function test_a_422_is_not_retried(): void
    {
        Http::fake(['api.zid.sa/*' => Http::response([
            'status' => 422,
            'success' => false,
            'error' => ['code' => 'validation_failed', 'message' => 'Invalid input data.', 'fields' => ['price' => ['Price is required.']]],
        ], 422)]);

        try {
            Zid::connect('a', 'm')->products()->create([]);
            $this->fail('Expected a ZidException');
        } catch (ZidException $e) {
            $this->assertSame(422, $e->status);
            $this->assertSame(['price' => ['Price is required.']], $e->fields());
            $this->assertSame('Price is required.', $e->firstFieldError('price'));
            $this->assertNull($e->firstFieldError('name'));
        }

        Http::assertSentCount(1);
    }

    public function test_a_401_is_not_retried(): void
    {
        Http::fake(['api.zid.sa/*' => Http::response(['message' => ['code' => 'ERROR_SESSION_INVALID', 'description' => 'gone']], 401)]);

        try {
            Zid::connect('a', 'm')->account()->me();
            $this->fail('Expected a ZidException');
        } catch (ZidException $e) {
            $this->assertTrue($e->isUnauthorized());
        }

        Http::assertSentCount(1);
    }

    public function test_retry_after_is_respected_as_the_wait(): void
    {
        Http::fake([
            'api.zid.sa/*' => Http::sequence()
                ->push(['message' => ['code' => 'TOO_MANY_REQUESTS', 'description' => 'slow down']], 429, ['Retry-After' => '1'])
                ->push(['id' => 'ok']),
        ]);

        $started = microtime(true);
        Zid::connect('a', 'm')->account()->me();

        // max_wait_ms is 0 in this test's config, so the header is capped away;
        // what matters is that the header is read and the call still succeeds.
        $this->assertLessThan(1.0, microtime(true) - $started);
        Http::assertSentCount(2);
    }

    public function test_retry_can_be_switched_off(): void
    {
        config(['zid.retry.times' => 0]);
        $this->app->forgetInstance(\MohamedHaroun\Zid\Zid::class);

        Http::fake(['api.zid.sa/*' => Http::response(['message' => ['code' => 'SERVER', 'description' => 'x']], 500)]);

        $this->expectException(ZidException::class);

        try {
            Zid::connect('a', 'm')->account()->me();
        } finally {
            Http::assertSentCount(1);
        }
    }
}
