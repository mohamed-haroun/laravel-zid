<?php

namespace MohamedHaroun\Zid\Http;

use Closure;
use Illuminate\Http\Request;
use MohamedHaroun\Zid\Webhooks\WebhookVerifier;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware: rejects webhook requests whose Basic Authentication header
 * does not match zid.webhook.username / zid.webhook.password.
 * Registered under the alias "zid.webhook".
 */
class VerifyZidWebhook
{
    public function __construct(protected WebhookVerifier $verifier)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->verifier->verify($request->header('Authorization'))) {
            abort(401, 'Invalid Zid webhook credentials.');
        }

        return $next($request);
    }
}
