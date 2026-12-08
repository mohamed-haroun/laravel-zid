<?php

namespace MohamedHaroun\Zid\Auth;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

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
        public readonly ?CarbonImmutable $issuedAt = null,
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
            issuedAt: CarbonImmutable::now(),
        );
    }

    /**
     * Rebuild a set you stored with toArray(). The other half of that round trip.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            authorization: (string) ($data['authorization'] ?? ''),
            managerToken: (string) ($data['access_token'] ?? ''),
            refreshToken: isset($data['refresh_token']) ? (string) $data['refresh_token'] : null,
            expiresAt: isset($data['expires_at']) ? CarbonImmutable::parse((string) $data['expires_at']) : null,
            tokenType: (string) ($data['token_type'] ?? 'Bearer'),
            issuedAt: isset($data['issued_at']) ? CarbonImmutable::parse((string) $data['issued_at']) : null,
        );
    }

    /**
     * The refresh token lives one year, two years less than the authorization
     * token, so refreshing when a request fails with 401 never happens: the
     * authorization token is still valid at month 12. Zid's advice is to refresh
     * on a calendar, around every 10 months. This is the date to schedule on.
     */
    public function refreshDueAt(int $months = 10): ?CarbonImmutable
    {
        return $this->issuedAt?->addMonthsNoOverflow($months);
    }

    public function needsRefresh(?CarbonInterface $now = null, int $months = 10): bool
    {
        $due = $this->refreshDueAt($months);

        return $due !== null && ($now ?? CarbonImmutable::now())->greaterThanOrEqualTo($due);
    }

    public function isExpired(?CarbonInterface $now = null): bool
    {
        return $this->expiresAt !== null && ($now ?? CarbonImmutable::now())->greaterThanOrEqualTo($this->expiresAt);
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
            'issued_at' => $this->issuedAt?->toIso8601String(),
        ];
    }
}
