<?php

namespace MohamedHaroun\Zid\Tests\Support;

use MohamedHaroun\Zid\Auth\TokenSet;
use MohamedHaroun\Zid\Auth\TokenStore;

/**
 * A store on disk, so two processes can share one set of tokens.
 */
class FileTokenStore implements TokenStore
{
    public function __construct(protected string $path)
    {
    }

    public function storeIds(): array
    {
        return array_keys($this->read());
    }

    public function get(string $storeId): ?TokenSet
    {
        $data = $this->read()[$storeId] ?? null;

        return is_array($data) ? TokenSet::fromArray($data) : null;
    }

    public function put(string $storeId, TokenSet $tokens): void
    {
        $all = $this->read();
        $all[$storeId] = $tokens->toArray();

        file_put_contents($this->path, json_encode($all), LOCK_EX);
    }

    /**
     * @return array<string, mixed>
     */
    protected function read(): array
    {
        if (! is_file($this->path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($this->path), true);

        return is_array($decoded) ? $decoded : [];
    }
}
