<?php

namespace MohamedHaroun\Zid\Auth;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use MohamedHaroun\Zid\Exceptions\ZidException;

/**
 * Refreshes one store's tokens, one process at a time.
 *
 * Zid rotates the refresh token: the token endpoint returns a new one and
 * revokes the old one. Two processes refreshing the same store at the same
 * moment means the second presents a revoked token, gets an error, and the
 * merchant is logged out of the app. So every refresh goes through here, and
 * here takes a cache lock keyed on the store id before it does anything.
 */
class TokenRefresher
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        protected OAuth $oauth,
        protected TokenStore $store,
        protected LockProvider $locks,
        protected array $config = [],
    ) {
    }

    /**
     * Refresh the store if its token set is due.
     *
     * The set is read again inside the lock. A process that waited for the lock
     * therefore sees the set its predecessor just wrote and sends nothing,
     * instead of spending a refresh token that has already been revoked.
     *
     * A failed refresh throws and stores nothing, so the merchant keeps the
     * tokens they have and the next run can try again.
     */
    public function refresh(string $storeId): RefreshResult
    {
        $lock = $this->locks->lock($this->lockName($storeId), $this->lockSeconds());

        if (! $this->acquire($lock)) {
            return RefreshResult::held($storeId);
        }

        try {
            return $this->refreshWhileLocked($storeId);
        } finally {
            $lock->release();
        }
    }

    protected function refreshWhileLocked(string $storeId): RefreshResult
    {
        $tokens = $this->store->get($storeId);

        if ($tokens === null) {
            return RefreshResult::missing($storeId);
        }

        if (! $tokens->needsRefresh(null, $this->months())) {
            return RefreshResult::notDue($storeId, $tokens);
        }

        if ($tokens->refreshToken === null || $tokens->refreshToken === '') {
            throw new ZidException(
                'Zid store '.$storeId.' has no refresh token stored, so it cannot be refreshed. The merchant has to install the app again.'
            );
        }

        $refreshed = $this->oauth->refresh($tokens->refreshToken);

        $this->store->put($storeId, $refreshed);

        return RefreshResult::refreshed($storeId, $refreshed);
    }

    /**
     * Take the lock, waiting for the process that holds it when the config says
     * to wait. A lock we do not hold is never released by us.
     */
    protected function acquire(Lock $lock): bool
    {
        if ($lock->get()) {
            return true;
        }

        $wait = (int) $this->option('wait');

        if ($wait <= 0) {
            return false;
        }

        try {
            return $lock->block($wait);
        } catch (LockTimeoutException) {
            return false;
        }
    }

    protected function lockName(string $storeId): string
    {
        return rtrim((string) $this->option('lock'), ':').':'.$storeId;
    }

    protected function lockSeconds(): int
    {
        return max(1, (int) $this->option('lock_ttl'));
    }

    protected function months(): int
    {
        return max(1, (int) $this->option('months'));
    }

    protected function option(string $key): mixed
    {
        return $this->config['refresh'][$key] ?? match ($key) {
            'lock' => 'zid:token-refresh',
            'lock_ttl' => 120,
            'wait' => 5,
            'months' => 10,
            default => null,
        };
    }
}
