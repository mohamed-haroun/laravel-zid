<?php

namespace MohamedHaroun\Zid\Exceptions;

use RuntimeException;

class ZidException extends RuntimeException
{
    /**
     * @param  array<string, mixed>|null  $body  Decoded JSON error body, when there was one.
     */
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly ?array $body = null,
        public readonly ?string $errorCode = null,
    ) {
        parent::__construct($message, $status);
    }

    /**
     * Zid advises branching on message.code, never on the localised description.
     */
    public function errorCode(): ?string
    {
        return $this->errorCode;
    }

    public function isUnauthorized(): bool
    {
        return $this->status === 401;
    }

    public function isValidationError(): bool
    {
        return $this->status === 422;
    }
}
