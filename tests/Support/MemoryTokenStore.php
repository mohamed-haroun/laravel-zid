<?php

namespace MohamedHaroun\Zid\Tests\Support;

use MohamedHaroun\Zid\Auth\TokenSet;
use MohamedHaroun\Zid\Auth\TokenStore;

class MemoryTokenStore implements TokenStore
{
    /** @var array<string, TokenSet> */
    protected array $sets = [];

    /** @var list<string> */
    public array $writes = [];

    public function seed(string $storeId, TokenSet $tokens): void
    {
        $this->sets[$storeId] = $tokens;
    }

    public function storeIds(): array
    {
        return array_keys($this->sets);
    }

    public function get(string $storeId): ?TokenSet
    {
        return $this->sets[$storeId] ?? null;
    }

    public function put(string $storeId, TokenSet $tokens): void
    {
        $this->sets[$storeId] = $tokens;
        $this->writes[] = $storeId;
    }

    public function writeCount(): int
    {
        return count($this->writes);
    }
}
