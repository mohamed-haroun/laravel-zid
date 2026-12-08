<?php

namespace MohamedHaroun\Zid\Auth;

/**
 * What TokenRefresher::refresh() did.
 *
 * - refreshed: Zid answered with a new set and it is stored
 * - not_due:   the stored set is younger than the refresh window, nothing was sent
 * - held:      another process holds the store's lock, nothing was read or written
 * - missing:   the store has no tokens stored
 *
 * held carries no token set on purpose. The process holding the lock is in the
 * middle of replacing the set, so the set that was there a moment ago is the
 * one that is about to be revoked. Returning it would invite a caller to treat
 * a stale token as a refreshed one. Read the store again when you need the
 * current set, after the other process has finished.
 */
final class RefreshResult
{
    public const REFRESHED = 'refreshed';

    public const NOT_DUE = 'not_due';

    public const HELD = 'held';

    public const MISSING = 'missing';

    private function __construct(
        public readonly string $status,
        public readonly string $storeId,
        public readonly ?TokenSet $tokens = null,
    ) {
    }

    public static function refreshed(string $storeId, TokenSet $tokens): self
    {
        return new self(self::REFRESHED, $storeId, $tokens);
    }

    public static function notDue(string $storeId, TokenSet $tokens): self
    {
        return new self(self::NOT_DUE, $storeId, $tokens);
    }

    public static function held(string $storeId): self
    {
        return new self(self::HELD, $storeId);
    }

    public static function missing(string $storeId): self
    {
        return new self(self::MISSING, $storeId);
    }

    public function wasRefreshed(): bool
    {
        return $this->status === self::REFRESHED;
    }
}
