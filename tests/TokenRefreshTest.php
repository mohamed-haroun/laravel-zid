<?php

namespace MohamedHaroun\Zid\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use MohamedHaroun\Zid\Auth\RefreshResult;
use MohamedHaroun\Zid\Auth\TokenRefresher;
use MohamedHaroun\Zid\Auth\TokenSet;
use MohamedHaroun\Zid\Auth\TokenStore;
use MohamedHaroun\Zid\Exceptions\ZidException;
use MohamedHaroun\Zid\Tests\Support\FileTokenStore;
use MohamedHaroun\Zid\Tests\Support\MemoryTokenStore;
use MohamedHaroun\Zid\Zid;
use MohamedHaroun\Zid\ZidClient;

class TokenRefreshTest extends TestCase
{
    protected MemoryTokenStore $store;

    /** @var list<string> */
    protected array $tempDirectories = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = new MemoryTokenStore();
        $this->app->instance(TokenStore::class, $this->store);

        // The tests that check the held case hold the lock themselves, so they
        // must not sit waiting for a lock nobody is going to release.
        config(['zid.refresh.wait' => 0]);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempDirectories as $directory) {
            $this->removeDirectory($directory);
        }

        parent::tearDown();
    }

    public function test_a_due_store_is_refreshed_and_the_new_set_is_stored(): void
    {
        $this->store->seed('store-1', $this->tokensIssuedMonthsAgo(11));
        $this->fakeTokenEndpoint();

        $result = $this->refresher()->refresh('store-1');

        $this->assertSame(RefreshResult::REFRESHED, $result->status);
        $this->assertTrue($result->wasRefreshed());
        $this->assertSame('refresh-2', $result->tokens->refreshToken);

        Http::assertSent(fn (Request $request) => $request['grant_type'] === 'refresh_token'
            && $request['refresh_token'] === 'refresh-1'
            && $request['client_id'] === 'client-1');

        $stored = $this->store->get('store-1');
        $this->assertSame('jwt-2', $stored->authorization);
        $this->assertSame('manager-2', $stored->managerToken);
        $this->assertSame('refresh-2', $stored->refreshToken);
        $this->assertSame(['store-1'], $this->store->writes);
    }

    public function test_a_store_that_is_not_due_sends_nothing(): void
    {
        $this->store->seed('store-1', $this->tokensIssuedMonthsAgo(2));

        $result = $this->refresher()->refresh('store-1');

        $this->assertSame(RefreshResult::NOT_DUE, $result->status);
        $this->assertSame('refresh-1', $result->tokens->refreshToken);
        $this->assertSame(0, $this->store->writeCount());
        Http::assertNothingSent();
    }

    public function test_a_held_lock_returns_no_tokens_and_writes_nothing(): void
    {
        $this->store->seed('store-1', $this->tokensIssuedMonthsAgo(11));
        $this->fakeTokenEndpoint();

        $lock = Cache::lock('zid:token-refresh:store-1', 60);
        $this->assertTrue($lock->get(), 'The test could not take the lock it is supposed to hold.');

        $result = $this->refresher()->refresh('store-1');

        $this->assertSame(RefreshResult::HELD, $result->status);
        $this->assertFalse($result->wasRefreshed());
        $this->assertNull($result->tokens, 'A held refresh must not hand back a token set that is about to be revoked.');
        $this->assertSame(0, $this->store->writeCount());
        Http::assertNothingSent();

        // The stored set is untouched, so the merchant is still logged in.
        $this->assertSame('refresh-1', $this->store->get('store-1')->refreshToken);

        // Once the other process is done, the same call refreshes.
        $lock->release();
        $this->assertTrue($this->refresher()->refresh('store-1')->wasRefreshed());
    }

    public function test_a_refresh_waits_for_the_process_that_holds_the_lock(): void
    {
        $directory = $this->tempDirectory();
        $this->store->seed('store-1', $this->tokensIssuedMonthsAgo(11));
        $this->fakeTokenEndpoint();

        config(['cache.stores.zid-refresh-test' => ['driver' => 'file', 'path' => $directory.'/cache']]);

        $process = proc_open(
            [PHP_BINARY, __DIR__.'/Support/lock-holder.php', $directory, 'zid:token-refresh:store-1', '400'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );

        $this->assertIsResource($process, 'Could not start the lock holder.');

        // Wait until the other process really holds the lock.
        $deadline = microtime(true) + 10;
        while (! is_file($directory.'/held') && microtime(true) < $deadline) {
            usleep(5000);
        }
        $this->assertFileExists($directory.'/held', 'The lock holder never took the lock.');

        $refresher = new TokenRefresher(
            $this->app->make(\MohamedHaroun\Zid\Auth\OAuth::class),
            $this->store,
            Cache::store('zid-refresh-test')->getStore(),
            ['refresh' => ['lock' => 'zid:token-refresh', 'lock_ttl' => 30, 'wait' => 5, 'months' => 10]],
        );

        $started = microtime(true);
        $result = $refresher->refresh('store-1');
        $waited = microtime(true) - $started;

        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        $this->assertSame(RefreshResult::REFRESHED, $result->status);
        $this->assertGreaterThan(0.2, $waited, 'The refresh did not wait for the lock holder to finish.');
        $this->assertSame('refresh-2', $this->store->get('store-1')->refreshToken);
    }

    public function test_a_failed_refresh_keeps_the_stored_set_and_releases_the_lock(): void
    {
        $this->store->seed('store-1', $this->tokensIssuedMonthsAgo(11));

        Http::fakeSequence('oauth.zid.sa/oauth/token')
            ->push(['error' => 'invalid_grant', 'error_description' => 'The refresh token is invalid.'], 401)
            ->push([
                'token_type' => 'Bearer',
                'expires_in' => 94608000,
                'authorization' => 'jwt-2',
                'access_token' => 'manager-2',
                'refresh_token' => 'refresh-2',
            ]);

        try {
            $this->refresher()->refresh('store-1');
            $this->fail('A failed refresh should throw.');
        } catch (ZidException $e) {
            $this->assertStringContainsString('The refresh token is invalid.', $e->getMessage());
            $this->assertTrue($e->isUnauthorized());
        }

        $this->assertSame('refresh-1', $this->store->get('store-1')->refreshToken);
        $this->assertSame(0, $this->store->writeCount());

        // Nothing was left locked: the next run gets to try again.
        $this->assertTrue($this->refresher()->refresh('store-1')->wasRefreshed());
    }

    public function test_a_store_without_a_refresh_token_is_not_sent_to_zid(): void
    {
        $this->store->seed('store-1', new TokenSet('jwt-1', 'manager-1', null, null, 'Bearer', CarbonImmutable::now()->subMonths(11)));

        $this->expectException(ZidException::class);
        $this->expectExceptionMessage('has no refresh token stored');

        try {
            $this->refresher()->refresh('store-1');
        } finally {
            Http::assertNothingSent();
            $this->assertSame(0, $this->store->writeCount());
        }
    }

    public function test_a_store_with_no_tokens_is_reported_as_missing(): void
    {
        $result = $this->refresher()->refresh('store-unknown');

        $this->assertSame(RefreshResult::MISSING, $result->status);
        $this->assertNull($result->tokens);
        Http::assertNothingSent();
    }

    public function test_the_lock_is_keyed_on_the_store_id(): void
    {
        $this->store->seed('store-1', $this->tokensIssuedMonthsAgo(11, '1'));
        $this->store->seed('store-2', $this->tokensIssuedMonthsAgo(11, '3'));
        $this->fakeTokenEndpoint();

        $lock = Cache::lock('zid:token-refresh:store-1', 60);
        $this->assertTrue($lock->get());

        // One store being refreshed says nothing about the next one.
        $this->assertSame(RefreshResult::HELD, $this->refresher()->refresh('store-1')->status);
        $this->assertTrue($this->refresher()->refresh('store-2')->wasRefreshed());

        $lock->release();
    }

    public function test_the_command_refreshes_only_the_stores_that_are_due(): void
    {
        $this->store->seed('store-1', $this->tokensIssuedMonthsAgo(11, '1'));
        $this->store->seed('store-2', $this->tokensIssuedMonthsAgo(2, '3'));
        $this->fakeTokenEndpoint();

        $this->artisan('zid:refresh-tokens')
            ->expectsOutputToContain('Refreshed store-1')
            ->expectsOutputToContain('store-2 is not due')
            ->assertExitCode(0);

        Http::assertSentCount(1);
        $this->assertSame('refresh-2', $this->store->get('store-1')->refreshToken);
        $this->assertSame('refresh-3', $this->store->get('store-2')->refreshToken);
    }

    public function test_the_command_can_be_pointed_at_one_store(): void
    {
        $this->store->seed('store-1', $this->tokensIssuedMonthsAgo(11, '1'));
        $this->store->seed('store-2', $this->tokensIssuedMonthsAgo(11, '3'));
        $this->fakeTokenEndpoint();

        $this->artisan('zid:refresh-tokens', ['--store' => ['store-2']])
            ->expectsOutputToContain('Refreshed store-2')
            ->assertExitCode(0);

        Http::assertSentCount(1);
        $this->assertSame('refresh-1', $this->store->get('store-1')->refreshToken);
        $this->assertSame('refresh-2', $this->store->get('store-2')->refreshToken);
    }

    public function test_a_held_store_is_not_a_command_failure(): void
    {
        $this->store->seed('store-1', $this->tokensIssuedMonthsAgo(11));

        $lock = Cache::lock('zid:token-refresh:store-1', 60);
        $this->assertTrue($lock->get());

        $this->artisan('zid:refresh-tokens')
            ->expectsOutputToContain('another process is refreshing it')
            ->assertExitCode(0);

        $lock->release();
        Http::assertNothingSent();
    }

    public function test_a_failed_refresh_is_a_command_failure(): void
    {
        $this->store->seed('store-1', $this->tokensIssuedMonthsAgo(11));

        Http::fake(['oauth.zid.sa/oauth/token' => Http::response(['error' => 'invalid_grant'], 401)]);

        $this->artisan('zid:refresh-tokens')
            ->expectsOutputToContain('Zid store store-1')
            ->assertExitCode(1);
    }

    public function test_for_store_reads_the_stored_set_and_never_refreshes(): void
    {
        $this->store->seed('store-1', $this->tokensIssuedMonthsAgo(11));

        $client = $this->app->make(Zid::class)->forStore('store-1');

        $this->assertInstanceOf(ZidClient::class, $client);
        Http::assertNothingSent();
        $this->assertSame(0, $this->store->writeCount());
        $this->assertSame('refresh-1', $this->store->get('store-1')->refreshToken);
    }

    public function test_for_store_needs_a_token_store(): void
    {
        $zid = new Zid(new Factory(), []);

        $this->expectException(ZidException::class);
        $this->expectExceptionMessage('No TokenStore is bound');

        $zid->forStore('store-1');
    }

    public function test_two_processes_refreshing_the_same_store_spend_one_refresh_token(): void
    {
        $directory = $this->tempDirectory();
        $store = new FileTokenStore($directory.'/tokens.json');
        $store->put('store-1', $this->tokensIssuedMonthsAgo(11));

        $script = __DIR__.'/Support/refresh-worker.php';
        $processes = [];
        $pipes = [];

        foreach (['a', 'b'] as $tag) {
            $process = proc_open(
                [PHP_BINARY, $script, $directory, 'store-1', $tag],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes[$tag],
            );

            $this->assertIsResource($process, 'Could not start a refresh worker.');
            $processes[$tag] = $process;
        }

        // Both workers are waiting on this file, so they reach the lock together.
        usleep(400000);
        touch($directory.'/start');

        foreach ($processes as $tag => $process) {
            $stdout = (string) stream_get_contents($pipes[$tag][1]);
            $stderr = (string) stream_get_contents($pipes[$tag][2]);
            fclose($pipes[$tag][1]);
            fclose($pipes[$tag][2]);
            proc_close($process);

            $this->assertSame('', trim($stdout), 'Worker '.$tag.' wrote to stdout.');
            $this->assertSame('', trim($stderr), 'Worker '.$tag.' wrote to stderr.');
        }

        $results = [];

        foreach (['a', 'b'] as $tag) {
            $path = $directory.'/result-'.$tag.'.json';
            $this->assertFileExists($path, 'Worker '.$tag.' did not finish.');
            $result = json_decode((string) file_get_contents($path), true);
            $this->assertIsArray($result);
            $this->assertArrayNotHasKey('error', $result, 'Worker '.$tag.' failed: '.($result['error'] ?? ''));
            $results[$tag] = $result['status'];
        }

        $spent = is_file($directory.'/refreshes.log')
            ? file($directory.'/refreshes.log', FILE_IGNORE_NEW_LINES)
            : [];

        $this->assertSame(['refresh-1'], $spent, 'Both processes spent a refresh token. Zid revokes the old one, so the second call logs the merchant out.');

        $statuses = array_values($results);
        sort($statuses);
        $this->assertSame([RefreshResult::NOT_DUE, RefreshResult::REFRESHED], $statuses);

        // The one set that survived is the one the refresh wrote.
        $stored = $store->get('store-1');
        $this->assertSame('refresh-2', $stored->refreshToken);
        $this->assertSame('manager-2', $stored->managerToken);
    }

    protected function refresher(): TokenRefresher
    {
        return $this->app->make(TokenRefresher::class);
    }

    protected function fakeTokenEndpoint(): void
    {
        Http::fake(['oauth.zid.sa/oauth/token' => Http::response([
            'token_type' => 'Bearer',
            'expires_in' => 94608000,
            'authorization' => 'jwt-2',
            'access_token' => 'manager-2',
            'refresh_token' => 'refresh-2',
        ])]);
    }

    protected function tokensIssuedMonthsAgo(int $months, string $suffix = '1'): TokenSet
    {
        return new TokenSet(
            'jwt-'.$suffix,
            'manager-'.$suffix,
            'refresh-'.$suffix,
            CarbonImmutable::now()->addYears(3),
            'Bearer',
            CarbonImmutable::now()->subMonthsNoOverflow($months),
        );
    }

    protected function tempDirectory(): string
    {
        $directory = sys_get_temp_dir().'/zid-refresh-'.bin2hex(random_bytes(6));
        mkdir($directory.'/cache', 0777, true);
        $this->tempDirectories[] = $directory;

        return $directory;
    }

    protected function removeDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        ) as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($directory);
    }
}
