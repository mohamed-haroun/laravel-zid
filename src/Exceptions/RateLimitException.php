<?php

namespace MohamedHaroun\Zid\Exceptions;

class RateLimitException extends ZidException
{
    /**
     * @param  array<string, mixed>|null  $body
     */
    public function __construct(
        string $message,
        ?array $body = null,
        public readonly ?int $retryAfter = null,
        ?string $errorCode = null,
    ) {
        parent::__construct($message, 429, $body, $errorCode);
    }
}
