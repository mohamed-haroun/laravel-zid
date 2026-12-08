<?php

/*
 * Takes the refresh lock for one store, says so on disk, holds it, then lets go.
 * TokenRefreshTest uses it to prove the waiting path: the refresh that runs
 * while another process holds the lock waits for it instead of giving up.
 */

require __DIR__.'/../../vendor/autoload.php';

use Illuminate\Cache\FileStore;
use Illuminate\Filesystem\Filesystem;

[$script, $dir, $name, $holdMs] = $argv;

$store = new FileStore(new Filesystem(), $dir.'/cache');
$lock = $store->lock($name, 30);

if (! $lock->get()) {
    fwrite(STDERR, 'The lock holder could not take the lock.');
    exit(1);
}

touch($dir.'/held');
usleep(((int) $holdMs) * 1000);
$lock->release();
