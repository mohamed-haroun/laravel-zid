<?php

namespace MohamedHaroun\Zid\Auth;

use Carbon\CarbonImmutable;

/**
 * The token response from https://oauth.zid.sa/oauth/token.
 *
 * - authorization: sent as "Authorization: Bearer <authorization>"
 * - managerToken:  the response's access_token, sent as "X-Manager-Token"
 * - refreshToken:  only for refreshing; a refresh returns a new one and revokes the old one
 */
final class TokenSet
{
    public function __construct(
        public readonly string $authorization,
        public readonly string $managerToken,
        public readonly ?string $refreshToken,
        public readonly ?CarbonImmutable $expiresAt,
        public readonly string $tokenType = 'Bearer',
    ) {
    }

    /**
     * @param  array<string, mixed>  $payload  Decoded token endpoint response.
     */
    public static function fromResponse(array $payload): self
    {
        $expiresIn = isset($payload['expires_in']) ? (int) $payload['expires_in'] : null;

        return new self(
            authorization: (string) ($payload['authorization'] ?? ''),
            managerToken: (string) ($payload['access_token'] ?? ''),
            refreshToken: isset($payload['refresh_token']) ? (string) $payload['refresh_token'] : null,
            expiresAt: $expiresIn !== null ? CarbonImmutable::now()->addSeconds($expiresIn) : null,
            tokenType: (string) ($payload['token_type'] ?? 'Bearer'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'token_type' => $this->tokenType,
            'authorization' => $this->authorization,
            'access_token' => $this->managerToken,
            'refresh_token' => $this->refreshToken,
            'expires_at' => $this->expiresAt?->toIso8601String(),
        ];
    }
}
