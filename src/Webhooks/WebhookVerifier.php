<?php

namespace MohamedHaroun\Zid\Webhooks;

/**
 * Zid sends "Authorization: Basic base64(username:password)" on webhook
 * requests when you created the webhook with a username and password.
 */
class WebhookVerifier
{
    public function __construct(
        protected ?string $username,
        protected ?string $password,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->username !== null && $this->username !== ''
            && $this->password !== null && $this->password !== '';
    }

    public function verify(?string $authorizationHeader): bool
    {
        if (! $this->isConfigured() || $authorizationHeader === null) {
            return false;
        }

        if (stripos($authorizationHeader, 'Basic ') !== 0) {
            return false;
        }

        $expected = base64_encode($this->username.':'.$this->password);
        $given = trim(substr($authorizationHeader, 6));

        return hash_equals($expected, $given);
    }
}
