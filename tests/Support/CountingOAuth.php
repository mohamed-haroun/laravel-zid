<?php

namespace MohamedHaroun\Zid\Tests\Support;

use Illuminate\Http\Client\Factory;
use MohamedHaroun\Zid\Auth\OAuth;
use MohamedHaroun\Zid\Auth\TokenSet;

/**
 * The token endpoint, without the network: it appends the refresh token it was
 * handed to a log, holds for a while, and answers with the next set. The log is
 * how a test proves how many refresh tokens were spent.
 */
class CountingOAuth extends OAuth
{
    public function __construct(
        protected string $log,
        protected int $holdMicroseconds = 0,
        protected string $suffix = '2',
    ) {
        parent::__construct(new Factory(), []);
    }

    public function refresh(string $refreshToken, ?string $redirectUri = null): TokenSet
    {
        file_put_contents($this->log, $refreshToken.PHP_EOL, FILE_APPEND | LOCK_EX);

        if ($this->holdMicroseconds > 0) {
            usleep($this->holdMicroseconds);
        }

        return TokenSet::fromResponse([
            'token_type' => 'Bearer',
            'expires_in' => 94608000,
            'authorization' => 'jwt-'.$this->suffix,
            'access_token' => 'manager-'.$this->suffix,
            'refresh_token' => 'refresh-'.$this->suffix,
        ]);
    }
}
