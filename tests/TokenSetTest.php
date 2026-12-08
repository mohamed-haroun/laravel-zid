<?php

namespace MohamedHaroun\Zid\Tests;

use Carbon\CarbonImmutable;
use MohamedHaroun\Zid\Auth\TokenSet;

class TokenSetTest extends TestCase
{
    public function test_from_response_reads_the_documented_fields(): void
    {
        CarbonImmutable::setTestNow('2026-01-01 00:00:00');

        $tokens = TokenSet::fromResponse([
            'token_type' => 'Bearer',
            'expires_in' => 94608000,
            'authorization' => 'jwt',
            'access_token' => 'manager',
            'refresh_token' => 'refresh',
        ]);

        $this->assertSame('jwt', $tokens->authorization);
        $this->assertSame('manager', $tokens->managerToken);
        $this->assertSame('refresh', $tokens->refreshToken);
        $this->assertSame('Bearer', $tokens->tokenType);
        $this->assertSame('2026-01-01 00:00:00', $tokens->issuedAt->toDateTimeString());
        // expires_in is seconds, not calendar years: 94608000s from 2026-01-01 lands on 2028-12-31.
        $this->assertSame('2028-12-31 00:00:00', $tokens->expiresAt->toDateTimeString());
        $this->assertFalse($tokens->isExpired());

        CarbonImmutable::setTestNow();
    }

    public function test_refresh_is_due_after_ten_months_not_at_expiry(): void
    {
        CarbonImmutable::setTestNow('2026-01-01 00:00:00');

        $tokens = TokenSet::fromResponse(['authorization' => 'a', 'access_token' => 'm', 'refresh_token' => 'r', 'expires_in' => 94608000]);

        $this->assertFalse($tokens->needsRefresh(CarbonImmutable::parse('2026-09-01')));
        $this->assertTrue($tokens->needsRefresh(CarbonImmutable::parse('2026-11-02')));
        $this->assertSame('2026-11-01 00:00:00', $tokens->refreshDueAt()->toDateTimeString());

        // The authorization token is still valid long after the refresh token
        // must be rotated. This is the trap the docs warn about.
        $this->assertFalse($tokens->isExpired(CarbonImmutable::parse('2026-11-02')));

        CarbonImmutable::setTestNow();
    }

    public function test_a_token_set_without_issue_time_has_no_schedule(): void
    {
        $tokens = new TokenSet('a', 'm', 'r', null);

        $this->assertNull($tokens->refreshDueAt());
        $this->assertFalse($tokens->needsRefresh());
        $this->assertFalse($tokens->isExpired());
    }

    public function test_from_array_reads_what_to_array_wrote(): void
    {
        CarbonImmutable::setTestNow('2026-01-01 00:00:00');

        $stored = TokenSet::fromResponse([
            'authorization' => 'a', 'access_token' => 'm', 'refresh_token' => 'r', 'expires_in' => 60,
        ])->toArray();

        $tokens = TokenSet::fromArray($stored);

        $this->assertSame('a', $tokens->authorization);
        $this->assertSame('m', $tokens->managerToken);
        $this->assertSame('r', $tokens->refreshToken);
        $this->assertSame('Bearer', $tokens->tokenType);
        $this->assertTrue($tokens->issuedAt->equalTo(CarbonImmutable::parse($stored['issued_at'])));
        $this->assertTrue($tokens->expiresAt->equalTo(CarbonImmutable::parse($stored['expires_at'])));
        $this->assertSame('2026-11-01', $tokens->refreshDueAt()->toDateString());

        CarbonImmutable::setTestNow();
    }

    public function test_to_array_round_trips_the_fields(): void
    {
        CarbonImmutable::setTestNow('2026-01-01 00:00:00');

        $array = TokenSet::fromResponse([
            'authorization' => 'a', 'access_token' => 'm', 'refresh_token' => 'r', 'expires_in' => 60,
        ])->toArray();

        $this->assertSame('a', $array['authorization']);
        $this->assertSame('m', $array['access_token']);
        $this->assertSame('r', $array['refresh_token']);
        $this->assertNotNull($array['expires_at']);
        $this->assertNotNull($array['issued_at']);

        CarbonImmutable::setTestNow();
    }
}
