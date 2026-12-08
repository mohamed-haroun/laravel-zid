<?php

namespace MohamedHaroun\Zid;

use Illuminate\Http\Client\Factory;
use MohamedHaroun\Zid\Auth\OAuth;
use MohamedHaroun\Zid\Auth\TokenSet;
use MohamedHaroun\Zid\Auth\TokenStore;
use MohamedHaroun\Zid\Exceptions\ZidException;

class Zid
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        protected Factory $http,
        protected array $config,
        protected ?TokenStore $store = null,
    ) {
    }

    public function oauth(): OAuth
    {
        return new OAuth($this->http, $this->config);
    }

    /**
     * A client for one merchant's store.
     */
    public function connect(string $authorization, string $managerToken, ?string $storeId = null): ZidClient
    {
        return new ZidClient(
            $this->http,
            $this->config,
            $authorization,
            $managerToken,
            $storeId ?? ($this->config['store_id'] ?? null),
        );
    }

    public function connectWith(TokenSet $tokens, ?string $storeId = null): ZidClient
    {
        return $this->connect($tokens->authorization, $tokens->managerToken, $storeId);
    }

    /**
     * A client for one store, from the tokens your TokenStore holds.
     *
     * This never refreshes. The scheduled zid:refresh-tokens command owns the
     * refresh, so a queue worker that calls this only reads the stored set.
     */
    public function forStore(string $storeId): ZidClient
    {
        if ($this->store === null) {
            throw new ZidException(
                'No TokenStore is bound. Bind '.TokenStore::class.' to read tokens by store id.'
            );
        }

        $tokens = $this->store->get($storeId);

        if ($tokens === null) {
            throw new ZidException('No Zid tokens are stored for store '.$storeId.'.');
        }

        return $this->connectWith($tokens, $storeId);
    }
}
