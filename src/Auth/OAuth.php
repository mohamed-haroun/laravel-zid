<?php

namespace MohamedHaroun\Zid\Auth;

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Str;
use MohamedHaroun\Zid\Exceptions\ZidException;

/**
 * Zid's OAuth 2.0 authorization code flow (confidential clients only, no PKCE).
 *
 * @see https://docs.zid.sa/authorization.md
 */
class OAuth
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        protected Factory $http,
        protected array $config,
    ) {
    }

    /**
     * A random value to store in the session and compare in your callback.
     */
    public function newState(): string
    {
        return Str::random(32);
    }

    /**
     * The URL to send the merchant to. Zid returns "state" unchanged.
     */
    public function authorizationUrl(string $state, ?string $redirectUri = null): string
    {
        $query = http_build_query([
            'client_id' => $this->config['client_id'] ?? null,
            'redirect_uri' => $redirectUri ?? $this->config['redirect_uri'] ?? null,
            'response_type' => 'code',
            'state' => $state,
        ]);

        return rtrim((string) $this->config['oauth_url'], '/').'/oauth/authorize?'.$query;
    }

    /**
     * Exchange the authorization code. It is valid for 10 minutes and works once,
     * so call this directly in your callback request, not from a queued job.
     */
    public function exchangeCode(string $code, ?string $redirectUri = null): TokenSet
    {
        return $this->requestTokens([
            'grant_type' => 'authorization_code',
            'client_id' => $this->config['client_id'] ?? null,
            'client_secret' => $this->config['client_secret'] ?? null,
            'redirect_uri' => $redirectUri ?? $this->config['redirect_uri'] ?? null,
            'code' => $code,
        ]);
    }

    /**
     * Refresh a token set. The response carries a new refresh token and a new
     * manager token and revokes the old refresh token: persist the whole set.
     *
     * Zid's docs say to refresh on a schedule (roughly every 10 months), not
     * after a 401, because the refresh token expires two years before the
     * access token.
     */
    public function refresh(string $refreshToken, ?string $redirectUri = null): TokenSet
    {
        return $this->requestTokens([
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id' => $this->config['client_id'] ?? null,
            'client_secret' => $this->config['client_secret'] ?? null,
            'redirect_uri' => $redirectUri ?? $this->config['redirect_uri'] ?? null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function requestTokens(array $form): TokenSet
    {
        $response = $this->http
            ->asForm()
            ->acceptJson()
            ->timeout((int) ($this->config['timeout'] ?? 30))
            ->post(rtrim((string) $this->config['oauth_url'], '/').'/oauth/token', $form);

        if ($response->failed()) {
            $body = $response->json();
            $body = is_array($body) ? $body : null;

            throw new ZidException(
                'Zid token request failed (HTTP '.$response->status().'): '.$this->describe($body, $response->body()),
                $response->status(),
                $body,
            );
        }

        $payload = $response->json();

        if (! is_array($payload) || empty($payload['authorization']) || empty($payload['access_token'])) {
            throw new ZidException('Zid token response did not contain the expected tokens.', $response->status());
        }

        return TokenSet::fromResponse($payload);
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    protected function describe(?array $body, string $raw): string
    {
        if ($body === null) {
            return Str::limit($raw, 200);
        }

        foreach (['error_description', 'message', 'error'] as $key) {
            if (isset($body[$key]) && is_string($body[$key])) {
                return $body[$key];
            }
        }

        return Str::limit(json_encode($body) ?: $raw, 200);
    }
}
