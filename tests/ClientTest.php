<?php

namespace MohamedHaroun\Zid\Tests;

use Generator;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use MohamedHaroun\Zid\Exceptions\RateLimitException;
use MohamedHaroun\Zid\Exceptions\ZidException;
use MohamedHaroun\Zid\Facades\Zid;

class ClientTest extends TestCase
{
    protected function client(?string $storeId = null)
    {
        return Zid::connect('auth-jwt', 'mgr-token', $storeId);
    }

    public function test_every_request_carries_auth_headers(): void
    {
        Http::fake(['api.zid.sa/*' => Http::response(['status' => 'object'])]);

        $this->client()->account()->store();

        Http::assertSent(function (Request $r) {
            return $r->method() === 'GET'
                && $r->url() === 'https://api.zid.sa/v1/managers/account/store'
                && $r->header('Authorization') === ['Bearer auth-jwt']
                && $r->header('X-Manager-Token') === ['mgr-token']
                && $r->header('Accept-Language') === ['en']
                && ! $r->hasHeader('Access-Token');
        });
    }

    public function test_me_endpoint_is_the_profile_path(): void
    {
        Http::fake(['api.zid.sa/*' => Http::response(['status' => 'object'])]);
        $this->client()->account()->me();
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.zid.sa/v1/managers/account/profile');
    }

    public function test_invalid_locale_falls_back_to_en(): void
    {
        config(['zid.locale' => 'fr']);
        Http::fake(['api.zid.sa/*' => Http::response([])]);
        $this->app->forgetInstance(\MohamedHaroun\Zid\Zid::class);

        $this->client()->account()->me();

        Http::assertSent(fn (Request $r) => $r->header('Accept-Language') === ['en']);
    }

    public function test_product_calls_add_product_headers(): void
    {
        Http::fake(['api.zid.sa/*' => Http::response(['results' => [], 'next' => null])]);

        $this->client('store-9')->products()->list(['search' => 'bag', 'page' => 2]);

        Http::assertSent(function (Request $r) {
            return $r->url() === 'https://api.zid.sa/v1/products/?search=bag&page=2'
                && $r->header('Access-Token') === ['mgr-token']
                && $r->header('X-Manager-Token') === ['mgr-token']
                && $r->header('Role') === ['Manager']
                && $r->header('Store-Id') === ['store-9'];
        });
    }

    public function test_store_id_comes_from_config_when_not_given(): void
    {
        config(['zid.store_id' => '77']);
        $this->app->forgetInstance(\MohamedHaroun\Zid\Zid::class);
        Http::fake(['api.zid.sa/*' => Http::response([])]);

        $this->client()->products()->find('abc');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.zid.sa/v1/products/abc/' && $r->header('Store-Id') === ['77']);
    }

    public function test_product_crud_methods_and_paths(): void
    {
        Http::fake(['api.zid.sa/*' => Http::response([])]);
        $p = $this->client()->products();

        $p->create(['name' => ['en' => 'x']]);
        $p->update('abc', ['price' => 5]);
        $p->delete('abc');

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === 'https://api.zid.sa/v1/products/' && $r['name'] === ['en' => 'x']);
        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && $r->url() === 'https://api.zid.sa/v1/products/abc/' && $r['price'] === 5);
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && $r->url() === 'https://api.zid.sa/v1/products/abc/');
    }

    public function test_products_each_walks_pages_until_next_is_empty(): void
    {
        Http::fake([
            'api.zid.sa/v1/products/*' => Http::sequence()
                ->push(['results' => [['id' => 'a'], ['id' => 'b']], 'next' => 'https://api.zid.sa/v1/products/?page=2'])
                ->push(['results' => [['id' => 'c']], 'next' => null]),
        ]);

        $gen = $this->client()->products()->each([], 2);
        $this->assertInstanceOf(Generator::class, $gen);
        $ids = array_column(iterator_to_array($gen, false), 'id');

        $this->assertSame(['a', 'b', 'c'], $ids);
        Http::assertSentCount(2);
    }

    public function test_orders_list_defaults_and_find(): void
    {
        Http::fake(['api.zid.sa/*' => Http::response([])]);
        $o = $this->client()->orders();

        $o->list(['payload_type' => 'default']);
        $o->find(123, 'Store');

        Http::assertSent(function (Request $r) {
            return str_starts_with($r->url(), 'https://api.zid.sa/v1/managers/store/orders?')
                && str_contains($r->url(), 'page=1')
                && str_contains($r->url(), 'per_page=15')
                && str_contains($r->url(), 'payload_type=default');
        });
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.zid.sa/v1/managers/store/orders/123/view?source=Store');
    }

    public function test_change_order_status(): void
    {
        Http::fake(['api.zid.sa/*' => Http::response([])]);

        $this->client()->orders()->changeStatus(55, 'ready', ['inventory_address_id' => 'uuid-1']);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r->url() === 'https://api.zid.sa/v1/managers/store/orders/55/change-order-status'
            && $r['order_status'] === 'ready'
            && $r['inventory_address_id'] === 'uuid-1');
    }

    public function test_customers_crud_paths(): void
    {
        Http::fake(['api.zid.sa/*' => Http::response([])]);
        $c = $this->client()->customers();

        $c->list(['search_term' => 'john']);
        $c->find(9);
        $c->create(['name' => 'A']);
        $c->update(9, ['name' => 'B']);
        $c->delete(9);

        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && str_contains($r->url(), '/managers/store/customers?search_term=john'));
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === 'https://api.zid.sa/v1/managers/store/customers/9');
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === 'https://api.zid.sa/v1/managers/store/customers');
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === 'https://api.zid.sa/v1/managers/store/customers/9');
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && $r->url() === 'https://api.zid.sa/v1/managers/store/customers/9');
    }

    public function test_customers_each_follows_cursor(): void
    {
        Http::fake([
            'api.zid.sa/v1/managers/store/customers*' => Http::sequence()
                ->push(['customers' => [['id' => 1], ['id' => 2]], 'next_cursor' => '2'])
                ->push(['customers' => [['id' => 3]], 'next_cursor' => null]),
        ]);

        $ids = array_column(iterator_to_array($this->client()->customers()->each([], 2), false), 'id');

        $this->assertSame([1, 2, 3], $ids);
        $sent = Http::recorded();
        $this->assertStringContainsString('after=0', $sent[0][0]->url());
        $this->assertStringContainsString('after=2', $sent[1][0]->url());
        $this->assertStringContainsString('per_page=2', $sent[0][0]->url());
    }

    public function test_webhooks_create_list_delete(): void
    {
        Http::fake(['api.zid.sa/*' => Http::response([])]);
        $w = $this->client()->webhooks();

        $w->create('order.create', 'https://me.test/hook', null, ['status' => 'new'], 'user', 'secret');
        $w->create('product.update', 'https://me.test/hook2', '999');
        $w->list();
        $w->delete();

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r->url() === 'https://api.zid.sa/v1/managers/webhooks'
            && $r['event'] === 'order.create'
            && $r['original_id'] === '2404'
            && $r['conditions'] === ['status' => 'new']
            && $r['username'] === 'user'
            && $r['password'] === 'secret');
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['original_id'] === '999' && ! isset($r['conditions']) && ! isset($r['username']));
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === 'https://api.zid.sa/v1/managers/webhooks');
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && $r->url() === 'https://api.zid.sa/v1/managers/webhooks?original_id=2404');
    }

    public function test_webhook_without_original_id_throws(): void
    {
        config(['zid.app_id' => null]);
        $this->app->forgetInstance(\MohamedHaroun\Zid\Zid::class);
        Http::fake();

        $this->expectException(InvalidArgumentException::class);
        $this->client()->webhooks()->create('order.create', 'https://x.test');
    }

    public function test_error_response_maps_to_exception_with_code(): void
    {
        Http::fake(['api.zid.sa/*' => Http::response([
            'status' => 'error',
            'message' => ['code' => 'ERROR_SESSION_INVALID', 'description' => 'Session invalid'],
        ], 401)]);

        try {
            $this->client()->account()->me();
            $this->fail('Expected exception');
        } catch (ZidException $e) {
            $this->assertSame(401, $e->status);
            $this->assertSame('ERROR_SESSION_INVALID', $e->errorCode());
            $this->assertTrue($e->isUnauthorized());
            $this->assertStringContainsString('Session invalid', $e->getMessage());
        }
    }

    public function test_validation_error_envelope(): void
    {
        Http::fake(['api.zid.sa/*' => Http::response([
            'status' => 422, 'success' => false,
            'error' => ['code' => 'validation_failed', 'message' => 'Invalid input data.', 'fields' => ['email' => ['bad']]],
        ], 422)]);

        try {
            $this->client()->customers()->create([]);
            $this->fail('Expected exception');
        } catch (ZidException $e) {
            $this->assertTrue($e->isValidationError());
            $this->assertSame('validation_failed', $e->errorCode());
            $this->assertSame(['email' => ['bad']], $e->body['error']['fields']);
        }
    }

    public function test_429_throws_rate_limit_with_retry_after(): void
    {
        Http::fake(['api.zid.sa/*' => Http::response('', 429, ['Retry-After' => '12'])]);

        try {
            $this->client()->account()->me();
            $this->fail('Expected exception');
        } catch (RateLimitException $e) {
            $this->assertSame(12, $e->retryAfter);
            $this->assertSame(429, $e->status);
        }
    }

    public function test_non_json_error_body_is_handled(): void
    {
        Http::fake(['api.zid.sa/*' => Http::response('<html>Bad gateway</html>', 502)]);

        $this->expectException(ZidException::class);
        $this->expectExceptionMessage('Bad gateway');

        $this->client()->account()->me();
    }

    public function test_connect_with_token_set(): void
    {
        Http::fake([
            'oauth.zid.sa/*' => Http::response(['authorization' => 'A', 'access_token' => 'M', 'refresh_token' => 'R', 'expires_in' => 10]),
            'api.zid.sa/*' => Http::response([]),
        ]);

        $client = Zid::connectWith(Zid::oauth()->exchangeCode('c'));
        $client->account()->me();

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'api.zid.sa') && $r->header('Authorization') === ['Bearer A'] && $r->header('X-Manager-Token') === ['M']);
    }
}
