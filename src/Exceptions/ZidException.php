<?php

namespace MohamedHaroun\Zid\Exceptions;

use RuntimeException;

class ZidException extends RuntimeException
{
    /**
     * @param  array<string, mixed>|null  $body  Decoded JSON error body, when there was one.
     * @param  array<string, list<string>>  $fields  Per-field messages from a 422.
     */
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly ?array $body = null,
        public readonly ?string $errorCode = null,
        public readonly array $fields = [],
    ) {
        parent::__construct($message, $status);
    }

    /**
     * Per-field messages from a validation failure, keyed by Zid's field name.
     *
     * @return array<string, list<string>>
     */
    public function fields(): array
    {
        return $this->fields;
    }

    /** The first message for a field, or null. */
    public function firstFieldError(string $field): ?string
    {
        return $this->fields[$field][0] ?? null;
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
