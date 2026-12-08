<?php

namespace MohamedHaroun\Zid\Auth;

/**
 * Where the package reads and writes the tokens of a store.
 *
 * Bind an implementation of this against your merchant table. Nothing in the
 * package stores tokens itself: the table, the columns and the encryption are
 * yours. TokenRefresher reads through get() and writes through put(), and it
 * only calls put() after Zid has answered with a new set, so a failed refresh
 * leaves the stored set exactly as it was.
 */
interface TokenStore
{
    /**
     * Every store whose tokens should be considered for a refresh.
     *
     * @return list<string>
     */
    public function storeIds(): array;

    public function get(string $storeId): ?TokenSet;

    public function put(string $storeId, TokenSet $tokens): void;
}
