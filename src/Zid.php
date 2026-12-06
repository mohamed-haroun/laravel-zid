<?php

namespace MohamedHaroun\Zid;

use Illuminate\Http\Client\Factory;
use MohamedHaroun\Zid\Auth\OAuth;
use MohamedHaroun\Zid\Auth\TokenSet;

class Zid
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        protected Factory $http,
        protected array $config,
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
}
