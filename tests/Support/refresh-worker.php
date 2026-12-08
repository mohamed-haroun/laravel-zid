<?php

/*
 * One contender for the lock, run as its own process by TokenRefreshTest.
 *
 * It waits on a barrier file, then tries to refresh the store through the same
 * TokenRefresher the package ships, against a file cache and a file store, so
 * the lock is a real cross-process lock and not an in-memory fake. Not a test
 * class, so PHPUnit leaves it alone.
 */

require __DIR__.'/../../vendor/autoload.php';

use Illuminate\Cache\FileStore;
use Illuminate\Filesystem\Filesystem;
use MohamedHaroun\Zid\Auth\TokenRefresher;
use MohamedHaroun\Zid\Tests\Support\CountingOAuth;
use MohamedHaroun\Zid\Tests\Support\FileTokenStore;

[$script, $dir, $storeId, $tag] = $argv;

$deadline = microtime(true) + 10;

while (! is_file($dir.'/start') && microtime(true) < $deadline) {
    usleep(1000);
}

$refresher = new TokenRefresher(
    // Slow on purpose: the other process must be inside the refresh when this
    // one asks for the lock, which is the case the lock exists for.
    new CountingOAuth($dir.'/refreshes.log', 300000),
    new FileTokenStore($dir.'/tokens.json'),
    new FileStore(new Filesystem(), $dir.'/cache'),
    ['refresh' => ['lock' => 'zid:token-refresh', 'lock_ttl' => 30, 'wait' => 5, 'months' => 10]],
);

try {
    $result = $refresher->refresh($storeId);
    $payload = ['status' => $result->status, 'tokens' => $result->tokens?->toArray()];
} catch (Throwable $e) {
    $payload = ['error' => $e->getMessage()];
}

file_put_contents($dir.'/result-'.$tag.'.json', json_encode($payload));
